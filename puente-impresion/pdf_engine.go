package main

import (
	"bufio"
	"bytes"
	"context"
	"crypto/rand"
	"encoding/base64"
	"encoding/binary"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"sync"
	"syscall"
	"time"
)

// ============================================================================
// MOTOR PDF PERSISTENTE EN CALIENTE (Chrome DevTools Protocol - CDP) + COLA FIFO
// Convierte HTML -> PDF en ~80-180ms reutilizando una instancia headless ya
// iniciada (0ms de arranque de proceso y 0ms de creación de perfil por factura).
// ============================================================================

type cdpEngine struct {
	mu      sync.Mutex
	cmd     *exec.Cmd
	port    int
	browser string
}

type trabajoSpoolDoc struct {
	titulo          string
	destino         string
	nombreImpresora string
	pdfPath         string
	tmpDir          string
	copias          int
	t0              time.Time
	done            chan error
}

var (
	motorPDFGlobal    cdpEngine
	colaImpresionDocs = make(chan *trabajoSpoolDoc, 64)
	iniciarColaOnce   sync.Once
)

func iniciarMotorImpresionDocumentos() {
	iniciarColaOnce.Do(func() {
		go workerColaDocumentos()
		go precalentarMotorPDF()
	})
}

func precalentarMotorPDF() {
	browser := buscarNavegadorHeadless()
	if browser == "" {
		return
	}
	motorPDFGlobal.mu.Lock()
	defer motorPDFGlobal.mu.Unlock()
	_ = motorPDFGlobal.asegurarActivoLocked(browser)
}

func workerColaDocumentos() {
	for job := range colaImpresionDocs {
		err := enviarPDFaImpresoraWindows(job.nombreImpresora, job.pdfPath, job.copias)
		_ = os.RemoveAll(job.tmpDir)
		dur := time.Since(job.t0).Milliseconds()

		// Intentar notificar al handler HTTP si aún está aguardando la ventana rápida
		select {
		case job.done <- err:
		default:
			if err != nil {
				registrarLog("documentos", "error", job.titulo, job.destino, err.Error(), "", dur)
			} else {
				registrarLog("documentos", "ok", job.titulo, job.destino,
					fmt.Sprintf("Impresión completada en spooler (%d copia/s) -> %s.", job.copias, job.destino), "", dur)
			}
		}
	}
}

func obtenerPuertoLibreLocal() (int, error) {
	ln, err := net.Listen("tcp", "127.0.0.1:0")
	if err != nil {
		return 0, err
	}
	defer ln.Close()
	return ln.Addr().(*net.TCPAddr).Port, nil
}

func directorioPerfilPersistente(sufijo string) string {
	base := os.Getenv("LocalAppData")
	if base == "" {
		base = os.TempDir()
	}
	dir := filepath.Join(base, "LaMarinaPrintMonitor", sufijo)
	_ = os.MkdirAll(dir, 0755)
	return dir
}

func (e *cdpEngine) estaVivo() bool {
	if e.cmd == nil || e.cmd.Process == nil || e.port <= 0 {
		return false
	}
	client := &http.Client{Timeout: 450 * time.Millisecond}
	resp, err := client.Get(fmt.Sprintf("http://127.0.0.1:%d/json/version", e.port))
	if err != nil {
		return false
	}
	_ = resp.Body.Close()
	return resp.StatusCode == http.StatusOK
}

func (e *cdpEngine) detenerLocked() {
	if e.cmd != nil && e.cmd.Process != nil {
		_ = e.cmd.Process.Kill()
		_, _ = e.cmd.Process.Wait()
	}
	e.cmd = nil
	e.port = 0
}

func (e *cdpEngine) asegurarActivoLocked(browser string) error {
	if e.estaVivo() {
		return nil
	}
	e.detenerLocked()

	profileDir := directorioPerfilPersistente("cdp-engine-profile")
	// Limpiar posibles bloqueos huérfanos si el proceso anterior terminó abruptamente
	_ = os.Remove(filepath.Join(profileDir, "SingletonLock"))
	_ = os.Remove(filepath.Join(profileDir, "SingletonCookie"))
	_ = os.Remove(filepath.Join(profileDir, "SingletonSocket"))

	// Probar primero --headless=old (4x-8x más liviano en Windows) y luego --headless clásico
	for _, flagHeadless := range []string{"--headless=old", "--headless"} {
		port, err := obtenerPuertoLibreLocal()
		if err != nil {
			return err
		}
		args := []string{
			flagHeadless,
			fmt.Sprintf("--remote-debugging-port=%d", port),
			"--remote-debugging-address=127.0.0.1",
			"--remote-allow-origins=*",
			"--user-data-dir=" + profileDir,
			"--disable-gpu",
			"--no-first-run",
			"--no-default-browser-check",
			"--disable-extensions",
			"--disable-background-networking",
			"--disable-sync",
			"--disable-component-update",
			"--disable-default-apps",
			"--disable-popup-blocking",
			"--disable-prompt-on-repost",
			"--disable-features=Translate,OptimizationHints,MediaRouter,DialMediaRouteProvider",
			"--metrics-recording-only",
			"--safebrowsing-disable-auto-update",
			"--mute-audio",
			"--bwsi",
			"about:blank",
		}
		cmd := exec.Command(browser, args...)
		cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
		if err := cmd.Start(); err != nil {
			continue
		}

		exited := make(chan struct{})
		go func(c *exec.Cmd) {
			_ = c.Wait()
			close(exited)
		}(cmd)

		client := &http.Client{Timeout: 350 * time.Millisecond}
		versionURL := fmt.Sprintf("http://127.0.0.1:%d/json/version", port)
		deadline := time.Now().Add(6 * time.Second)
		ok := false
		for time.Now().Before(deadline) {
			select {
			case <-exited:
				goto siguienteModo
			default:
			}
			resp, err := client.Get(versionURL)
			if err == nil {
				_ = resp.Body.Close()
				if resp.StatusCode == http.StatusOK {
					ok = true
					break
				}
			}
			time.Sleep(60 * time.Millisecond)
		}
		if ok {
			e.cmd = cmd
			e.port = port
			e.browser = browser
			return nil
		}

	siguienteModo:
		if cmd.Process != nil {
			_ = cmd.Process.Kill()
		}
	}
	return fmt.Errorf("no se pudo iniciar motor CDP en %s", filepath.Base(browser))
}

type cdpTargetInfo struct {
	ID                   string `json:"id"`
	WebSocketDebuggerURL string `json:"webSocketDebuggerUrl"`
}

func abrirTabCDP(port int) (*cdpTargetInfo, error) {
	client := &http.Client{Timeout: 2 * time.Second}
	endpoint := fmt.Sprintf("http://127.0.0.1:%d/json/new?about:blank", port)

	// Chromium moderno exige PUT; versiones antiguas en Windows 7 aceptan GET
	for _, method := range []string{http.MethodPut, http.MethodGet} {
		req, err := http.NewRequest(method, endpoint, nil)
		if err != nil {
			continue
		}
		resp, err := client.Do(req)
		if err != nil {
			continue
		}
		body, _ := io.ReadAll(resp.Body)
		_ = resp.Body.Close()
		if resp.StatusCode == http.StatusOK {
			var info cdpTargetInfo
			if err := json.Unmarshal(body, &info); err == nil && info.WebSocketDebuggerURL != "" {
				return &info, nil
			}
		}
	}
	return nil, fmt.Errorf("no se pudo abrir pestaña CDP en puerto %d", port)
}

func cerrarTabCDP(port int, targetID string) {
	if targetID == "" || port <= 0 {
		return
	}
	client := &http.Client{Timeout: 800 * time.Millisecond}
	resp, err := client.Get(fmt.Sprintf("http://127.0.0.1:%d/json/close/%s", port, targetID))
	if err == nil && resp != nil {
		_ = resp.Body.Close()
	}
}

// ============================================================================
// CLIENTE WEBSOCKET RFC 6455 MINIMALISTA (100% stdlib, compatible Win7 32-bit)
// ============================================================================

type cdpWS struct {
	conn net.Conn
	br   *bufio.Reader
}

func conectarCDPWebSocket(wsURL string, timeout time.Duration) (*cdpWS, error) {
	u, err := url.Parse(wsURL)
	if err != nil {
		return nil, err
	}
	conn, err := net.DialTimeout("tcp", u.Host, timeout)
	if err != nil {
		return nil, err
	}
	_ = conn.SetDeadline(time.Now().Add(timeout))

	keyBytes := make([]byte, 16)
	_, _ = rand.Read(keyBytes)
	wsKey := base64.StdEncoding.EncodeToString(keyBytes)

	path := u.RequestURI()
	if path == "" {
		path = "/"
	}
	handshake := fmt.Sprintf(
		"GET %s HTTP/1.1\r\nHost: %s\r\nUpgrade: websocket\r\nConnection: Upgrade\r\nSec-WebSocket-Key: %s\r\nSec-WebSocket-Version: 13\r\n\r\n",
		path, u.Host, wsKey,
	)
	if _, err := conn.Write([]byte(handshake)); err != nil {
		_ = conn.Close()
		return nil, err
	}

	br := bufio.NewReaderSize(conn, 64*1024)
	statusLine, err := br.ReadString('\n')
	if err != nil || !strings.Contains(statusLine, "101") {
		_ = conn.Close()
		return nil, fmt.Errorf("handshake WS falló: %v (%s)", err, strings.TrimSpace(statusLine))
	}
	for {
		line, err := br.ReadString('\n')
		if err != nil {
			_ = conn.Close()
			return nil, err
		}
		if line == "\r\n" || line == "\n" {
			break
		}
	}
	return &cdpWS{conn: conn, br: br}, nil
}

func (ws *cdpWS) Close() {
	if ws != nil && ws.conn != nil {
		_ = ws.conn.Close()
	}
}

func (ws *cdpWS) escribirJSON(v interface{}) error {
	payload, err := json.Marshal(v)
	if err != nil {
		return err
	}
	return ws.escribirFrame(0x1, payload)
}

func (ws *cdpWS) escribirFrame(opcode byte, payload []byte) error {
	var buf bytes.Buffer
	buf.WriteByte(0x80 | (opcode & 0x0F)) // FIN + opcode

	n := len(payload)
	switch {
	case n < 126:
		buf.WriteByte(0x80 | byte(n)) // Mask bit = 1
	case n <= 65535:
		buf.WriteByte(0x80 | 126)
		var ext [2]byte
		binary.BigEndian.PutUint16(ext[:], uint16(n))
		buf.Write(ext[:])
	default:
		buf.WriteByte(0x80 | 127)
		var ext [8]byte
		binary.BigEndian.PutUint64(ext[:], uint64(n))
		buf.Write(ext[:])
	}

	var mask [4]byte
	_, _ = rand.Read(mask[:])
	buf.Write(mask[:])

	masked := make([]byte, n)
	for i := 0; i < n; i++ {
		masked[i] = payload[i] ^ mask[i&3]
	}
	buf.Write(masked)
	_, err := ws.conn.Write(buf.Bytes())
	return err
}

func (ws *cdpWS) leerMensaje() ([]byte, error) {
	var mensaje bytes.Buffer
	for {
		var hdr [2]byte
		if _, err := io.ReadFull(ws.br, hdr[:]); err != nil {
			return nil, err
		}
		fin := (hdr[0] & 0x80) != 0
		opcode := hdr[0] & 0x0F
		masked := (hdr[1] & 0x80) != 0
		length := uint64(hdr[1] & 0x7F)

		if length == 126 {
			var ext [2]byte
			if _, err := io.ReadFull(ws.br, ext[:]); err != nil {
				return nil, err
			}
			length = uint64(binary.BigEndian.Uint16(ext[:]))
		} else if length == 127 {
			var ext [8]byte
			if _, err := io.ReadFull(ws.br, ext[:]); err != nil {
				return nil, err
			}
			length = binary.BigEndian.Uint64(ext[:])
		}

		if length > 64*1024*1024 {
			return nil, fmt.Errorf("frame WS excede límite (len=%d)", length)
		}

		var mask [4]byte
		if masked {
			if _, err := io.ReadFull(ws.br, mask[:]); err != nil {
				return nil, err
			}
		}

		data := make([]byte, int(length))
		if length > 0 {
			if _, err := io.ReadFull(ws.br, data); err != nil {
				return nil, err
			}
			if masked {
				for i := range data {
					data[i] ^= mask[i&3]
				}
			}
		}

		switch opcode {
		case 0x8: // Close
			return nil, io.EOF
		case 0x9: // Ping -> responder Pong
			_ = ws.escribirFrame(0xA, data)
			continue
		case 0xA: // Pong
			continue
		case 0x0, 0x1, 0x2:
			mensaje.Write(data)
			if fin {
				return mensaje.Bytes(), nil
			}
		}
	}
}

type cdpMsg struct {
	ID     int             `json:"id,omitempty"`
	Method string          `json:"method,omitempty"`
	Result json.RawMessage `json:"result,omitempty"`
	Error  *struct {
		Code    int    `json:"code"`
		Message string `json:"message"`
	} `json:"error,omitempty"`
}

func (e *cdpEngine) renderizarPDF(browser, targetInput, pdfPath string) error {
	e.mu.Lock()
	defer e.mu.Unlock()

	if err := e.asegurarActivoLocked(browser); err != nil {
		return err
	}

	tab, err := abrirTabCDP(e.port)
	if err != nil {
		// Reintentar una vez reiniciando el proceso por si quedó colgado
		e.detenerLocked()
		if err2 := e.asegurarActivoLocked(browser); err2 != nil {
			return err2
		}
		tab, err = abrirTabCDP(e.port)
		if err != nil {
			return err
		}
	}
	defer cerrarTabCDP(e.port, tab.ID)

	ws, err := conectarCDPWebSocket(tab.WebSocketDebuggerURL, 10*time.Second)
	if err != nil {
		return err
	}
	defer ws.Close()

	// 1. Habilitar eventos de página
	if err := ws.escribirJSON(map[string]interface{}{"id": 1, "method": "Page.enable"}); err != nil {
		return err
	}

	// 2. Navegar al documento HTML local (o URL)
	if err := ws.escribirJSON(map[string]interface{}{
		"id":     2,
		"method": "Page.navigate",
		"params": map[string]interface{}{"url": targetInput},
	}); err != nil {
		return err
	}

	// Esperar carga completa de DOM/recursos (con tope ágil de 3.5s por si algún recurso remoto tardara)
	_ = ws.conn.SetDeadline(time.Now().Add(3500 * time.Millisecond))
	navRespOK := false
	loadFired := false
	for !(navRespOK && loadFired) {
		raw, err := ws.leerMensaje()
		if err != nil {
			// Si ya respondió Page.navigate y sólo expiró algún subrecurso externo lento, continuamos igual a imprimir
			if navRespOK {
				break
			}
			return fmt.Errorf("esperando carga de página CDP: %w", err)
		}
		var m cdpMsg
		if json.Unmarshal(raw, &m) != nil {
			continue
		}
		if m.ID == 2 {
			if m.Error != nil {
				return fmt.Errorf("CDP Page.navigate: %s", m.Error.Message)
			}
			navRespOK = true
		}
		if m.Method == "Page.loadEventFired" {
			loadFired = true
		}
	}

	// 3. Generar PDF vectorial respetando exactamente las reglas CSS @page (A4 / Media A4)
	_ = ws.conn.SetDeadline(time.Now().Add(8 * time.Second))
	if err := ws.escribirJSON(map[string]interface{}{
		"id":     3,
		"method": "Page.printToPDF",
		"params": map[string]interface{}{
			"printBackground":     true,
			"preferCSSPageSize":   true,
			"displayHeaderFooter": false,
		},
	}); err != nil {
		return err
	}

	for {
		raw, err := ws.leerMensaje()
		if err != nil {
			return fmt.Errorf("esperando Page.printToPDF: %w", err)
		}
		var m cdpMsg
		if json.Unmarshal(raw, &m) != nil {
			continue
		}
		if m.ID == 3 {
			if m.Error != nil {
				return fmt.Errorf("CDP Page.printToPDF: %s", m.Error.Message)
			}
			var res struct {
				Data string `json:"data"`
			}
			if err := json.Unmarshal(m.Result, &res); err != nil || res.Data == "" {
				return fmt.Errorf("respuesta PDF vacía de CDP")
			}
			pdfBytes, err := base64.StdEncoding.DecodeString(res.Data)
			if err != nil || len(pdfBytes) == 0 {
				return fmt.Errorf("error decodificando PDF de CDP: %v", err)
			}
			return os.WriteFile(pdfPath, pdfBytes, 0644)
		}
	}
}

// renderizarConCLIFallback usa un perfil persistente y prioriza --headless=old (4x-8x más rápido que --headless=new)
func renderizarConCLIFallback(browser, targetInput, pdfPath string) error {
	profileDir := directorioPerfilPersistente("cli-fallback-profile")
	modos := []string{"--headless=old", "--headless", "--headless=new"}
	var ultimoErr error
	for idx, modo := range modos {
		pDir := filepath.Join(profileDir, fmt.Sprintf("m%d", idx))
		_ = os.MkdirAll(pDir, 0755)
		args := []string{
			modo,
			"--disable-gpu",
			"--no-first-run",
			"--no-default-browser-check",
			"--no-pdf-header-footer",
			"--disable-extensions",
			"--disable-background-networking",
			"--disable-sync",
			"--disable-component-update",
			"--disable-features=Translate",
			"--user-data-dir=" + pDir,
			"--print-to-pdf=" + pdfPath,
			targetInput,
		}
		ctx, cancel := context.WithTimeout(context.Background(), 14*time.Second)
		cmdRender := exec.CommandContext(ctx, browser, args...)
		cmdRender.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
		var renderErr bytes.Buffer
		cmdRender.Stderr = &renderErr
		err := cmdRender.Run()
		cancel()
		if st, statErr := os.Stat(pdfPath); statErr == nil && st.Size() > 0 {
			return nil
		}
		if ctx.Err() == context.DeadlineExceeded {
			ultimoErr = fmt.Errorf("tiempo agotado (>14s) generando PDF (%s)", modo)
		} else if err != nil {
			ultimoErr = fmt.Errorf("error generando PDF (%s): %v (%s)", modo, err, strings.TrimSpace(renderErr.String()))
		} else {
			ultimoErr = fmt.Errorf("PDF vacío (%s)", modo)
		}
	}
	return ultimoErr
}
