package main

import (
	"bytes"
	"context"
	"fmt"
	"net"
	"os"
	"os/exec"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

// ImpresoraWindows describe una impresora instalada en Windows y su estado en tiempo real
type ImpresoraWindows struct {
	Nombre         string `json:"nombre"`
	Driver         string `json:"driver"`
	Puerto         string `json:"puerto"`
	EstadoCodigo   string `json:"estado_codigo"`
	EstadoTexto    string `json:"estado_texto"`
	Disponible     bool   `json:"disponible"`
	Predeterminada bool   `json:"predeterminada"`
	Compartida     bool   `json:"compartida"`
	TipoSugerido   string `json:"tipo_sugerido"` // etiquetas | comandera | documentos | otro
}

var (
	printersCache   []ImpresoraWindows
	printersCacheAt time.Time
	printersMu      sync.Mutex
)

// Win32 winspool.drv + kernel32.dll nativo (compatible 100% con Windows 7 / 8 / 10 / 11 en 32 y 64 bits, sin PowerShell)
var (
	winspool               = syscall.NewLazyDLL("winspool.drv")
	procOpenPrinterW       = winspool.NewProc("OpenPrinterW")
	procClosePrinter       = winspool.NewProc("ClosePrinter")
	procGetPrinterW        = winspool.NewProc("GetPrinterW")
	procStartDocPrinterW   = winspool.NewProc("StartDocPrinterW")
	procEndDocPrinter      = winspool.NewProc("EndDocPrinter")
	procStartPagePrinter   = winspool.NewProc("StartPagePrinter")
	procEndPagePrinter     = winspool.NewProc("EndPagePrinter")
	procWritePrinter       = winspool.NewProc("WritePrinter")
	procEnumPrintersW      = winspool.NewProc("EnumPrintersW")
	procGetDefaultPrinterW = winspool.NewProc("GetDefaultPrinterW")

	kernel32           = syscall.NewLazyDLL("kernel32.dll")
	procGetStdHandle   = kernel32.NewProc("GetStdHandle")
	procGetConsoleMode = kernel32.NewProc("GetConsoleMode")
	procSetConsoleMode = kernel32.NewProc("SetConsoleMode")
)

// deshabilitarQuickEditConsola desactiva el modo QuickEdit de cmd.exe en Windows 10/11
// para que hacer clic dentro de la ventana negra NUNCA congele los envíos de impresión ni el servidor HTTP.
func deshabilitarQuickEditConsola() {
	const (
		stdInputHandle      = ^uintptr(10 - 1) // STD_INPUT_HANDLE = -10 (0xFFFFFFF6)
		enableQuickEditMode = uint32(0x0040)
		enableExtendedFlags = uint32(0x0080)
	)
	hIn, _, _ := procGetStdHandle.Call(stdInputHandle)
	if hIn == 0 || hIn == ^uintptr(0) {
		return
	}
	var mode uint32
	r1, _, _ := procGetConsoleMode.Call(hIn, uintptr(unsafe.Pointer(&mode)))
	if r1 == 0 {
		return
	}
	newMode := (mode &^ enableQuickEditMode) | enableExtendedFlags
	procSetConsoleMode.Call(hIn, uintptr(newMode))
}

// consultarImpresoraWindowsRapida consulta únicamente la impresora solicitada usando OpenPrinterW + GetPrinterW (Level 2).
// Tarda < 2ms y evita recorrer otras impresoras de red desconectadas que pueden demorar EnumPrintersW.
func consultarImpresoraWindowsRapida(nombreImpresora string) (ImpresoraWindows, bool, error) {
	nombreImpresora = strings.TrimSpace(nombreImpresora)
	if nombreImpresora == "" {
		return ImpresoraWindows{}, false, fmt.Errorf("nombre de impresora vacío")
	}
	pName, err := syscall.UTF16PtrFromString(nombreImpresora)
	if err != nil {
		return ImpresoraWindows{}, false, err
	}

	var hPrinter uintptr
	r1, _, lastErr := procOpenPrinterW.Call(
		uintptr(unsafe.Pointer(pName)),
		uintptr(unsafe.Pointer(&hPrinter)),
		0,
	)
	if r1 == 0 || hPrinter == 0 {
		return ImpresoraWindows{}, false, lastErr
	}
	defer procClosePrinter.Call(hPrinter)

	var needed uint32
	procGetPrinterW.Call(hPrinter, 2, 0, 0, uintptr(unsafe.Pointer(&needed)))
	if needed == 0 {
		return ImpresoraWindows{
			Nombre:       nombreImpresora,
			EstadoCodigo: "Normal",
			EstadoTexto:  "Disponible",
			Disponible:   true,
		}, true, nil
	}

	buf := make([]byte, needed)
	r2, _, lastErr := procGetPrinterW.Call(
		hPrinter,
		2,
		uintptr(unsafe.Pointer(&buf[0])),
		uintptr(needed),
		uintptr(unsafe.Pointer(&needed)),
	)
	if r2 == 0 {
		return ImpresoraWindows{}, true, lastErr
	}

	e := (*printerInfo2W)(unsafe.Pointer(&buf[0]))
	nombre := strings.TrimSpace(utf16PtrToString(e.PrinterName))
	if nombre == "" {
		nombre = nombreImpresora
	}
	driver := strings.TrimSpace(utf16PtrToString(e.DriverName))
	puerto := strings.TrimSpace(utf16PtrToString(e.PortName))
	workOffline := (e.Attributes & printerAttrWorkOffline) != 0
	shared := (e.Attributes & printerAttrShared) != 0
	estCod, estTxt, disp := traducirEstadoWin32(e.Status, workOffline)

	return ImpresoraWindows{
		Nombre:       nombre,
		Driver:       driver,
		Puerto:       puerto,
		EstadoCodigo: estCod,
		EstadoTexto:  estTxt,
		Disponible:   disp,
		Compartida:   shared,
		TipoSugerido: sugerirTipoImpresora(nombre, driver),
	}, true, nil
}

const (
	printerEnumLocal       = 0x00000002
	printerEnumConnections = 0x00000004

	printerAttrShared      = 0x00000008
	printerAttrWorkOffline = 0x00000400

	printerStatusPaused           = 0x00000001
	printerStatusError            = 0x00000002
	printerStatusPendingDeletion  = 0x00000004
	printerStatusPaperJam         = 0x00000008
	printerStatusPaperOut         = 0x00000010
	printerStatusPaperProblem     = 0x00000040
	printerStatusOffline          = 0x00000080
	printerStatusBusy             = 0x00000200
	printerStatusPrinting         = 0x00000400
	printerStatusNotAvailable     = 0x00001000
	printerStatusNoToner          = 0x00040000
	printerStatusUserIntervention = 0x00100000
	printerStatusDoorOpen         = 0x00400000
)

type docInfo1W struct {
	DocName    *uint16
	OutputFile *uint16
	Datatype   *uint16
}

// printerInfo2W coincide exactamente con PRINTER_INFO_2W de Win32 tanto en x86 (84 bytes) como x64 (136 bytes)
type printerInfo2W struct {
	ServerName         *uint16
	PrinterName        *uint16
	ShareName          *uint16
	PortName           *uint16
	DriverName         *uint16
	Comment            *uint16
	Location           *uint16
	DevMode            uintptr
	SepFile            *uint16
	PrintProcessor     *uint16
	Datatype           *uint16
	Parameters         *uint16
	SecurityDescriptor uintptr
	Attributes         uint32
	Priority           uint32
	DefaultPriority    uint32
	StartTime          uint32
	UntilTime          uint32
	Status             uint32
	Jobs               uint32
	AveragePPM         uint32
}

func utf16PtrToString(p *uint16) string {
	if p == nil {
		return ""
	}
	s := unsafe.Slice(p, 4096)
	for i, v := range s {
		if v == 0 {
			return syscall.UTF16ToString(s[:i])
		}
	}
	return syscall.UTF16ToString(s)
}

func obtenerImpresoraPredeterminadaWindows() string {
	var needed uint32
	procGetDefaultPrinterW.Call(0, uintptr(unsafe.Pointer(&needed)))
	if needed == 0 || needed > 4096 {
		return ""
	}
	buf := make([]uint16, needed)
	r1, _, _ := procGetDefaultPrinterW.Call(
		uintptr(unsafe.Pointer(&buf[0])),
		uintptr(unsafe.Pointer(&needed)),
	)
	if r1 == 0 {
		return ""
	}
	return syscall.UTF16ToString(buf)
}

func enviarRawWindows(nombreImpresora, tituloDoc string, datos []byte) error {
	if strings.TrimSpace(nombreImpresora) == "" {
		return fmt.Errorf("no se configuró ninguna impresora de Windows para este canal")
	}

	pName, err := syscall.UTF16PtrFromString(nombreImpresora)
	if err != nil {
		return err
	}

	var hPrinter uintptr
	r1, _, lastErr := procOpenPrinterW.Call(
		uintptr(unsafe.Pointer(pName)),
		uintptr(unsafe.Pointer(&hPrinter)),
		0,
	)
	if r1 == 0 || hPrinter == 0 {
		return fmt.Errorf("no se pudo abrir la impresora '%s' en Windows: %v", nombreImpresora, lastErr)
	}
	defer procClosePrinter.Call(hPrinter)

	if tituloDoc == "" {
		tituloDoc = "LaMarina PrintJob"
	}
	pDocName, _ := syscall.UTF16PtrFromString(tituloDoc)
	pDatatype, _ := syscall.UTF16PtrFromString("RAW")

	di := docInfo1W{
		DocName:    pDocName,
		OutputFile: nil,
		Datatype:   pDatatype,
	}

	r2, _, lastErr := procStartDocPrinterW.Call(
		hPrinter,
		1,
		uintptr(unsafe.Pointer(&di)),
	)
	if r2 == 0 {
		return fmt.Errorf("StartDocPrinter falló en '%s': %v", nombreImpresora, lastErr)
	}
	defer procEndDocPrinter.Call(hPrinter)

	r3, _, lastErr := procStartPagePrinter.Call(hPrinter)
	if r3 == 0 {
		return fmt.Errorf("StartPagePrinter falló en '%s': %v", nombreImpresora, lastErr)
	}
	defer procEndPagePrinter.Call(hPrinter)

	var written uint32
	if len(datos) > 0 {
		r4, _, lastErr := procWritePrinter.Call(
			hPrinter,
			uintptr(unsafe.Pointer(&datos[0])),
			uintptr(len(datos)),
			uintptr(unsafe.Pointer(&written)),
		)
		if r4 == 0 {
			return fmt.Errorf("WritePrinter falló en '%s': %v", nombreImpresora, lastErr)
		}
	}

	return nil
}

func enviarRawIP(ip string, puerto int, datos []byte) error {
	if strings.TrimSpace(ip) == "" {
		return fmt.Errorf("no se configuró la dirección IP para este canal")
	}
	if puerto <= 0 {
		puerto = 9100
	}
	addr := net.JoinHostPort(strings.TrimSpace(ip), strconv.Itoa(puerto))
	conn, err := net.DialTimeout("tcp", addr, 4*time.Second)
	if err != nil {
		return fmt.Errorf("no se pudo conectar por TCP a %s: %w", addr, err)
	}
	defer conn.Close()
	_ = conn.SetWriteDeadline(time.Now().Add(8 * time.Second))
	_, err = conn.Write(datos)
	if err != nil {
		return fmt.Errorf("error enviando datos a %s: %w", addr, err)
	}
	return nil
}

func sugerirTipoImpresora(nombre, driver string) string {
	s := strings.ToLower(nombre + " " + driver)
	if strings.Contains(s, "zebra") || strings.Contains(s, "zdesigner") || strings.Contains(s, "tlp") || strings.Contains(s, "gc420") || strings.Contains(s, "gk420") || strings.Contains(s, "zd") || strings.Contains(s, "etiquet") || strings.Contains(s, "label") {
		return "etiquetas"
	}
	if strings.Contains(s, "pos58") || strings.Contains(s, "pos80") || strings.Contains(s, "pos-") || strings.Contains(s, "tm-t") || strings.Contains(s, "receipt") || strings.Contains(s, "termica") || strings.Contains(s, "thermal") || strings.Contains(s, "xp-80") || strings.Contains(s, "xp-58") || strings.Contains(s, "bixolon") || strings.Contains(s, "epson tm") || strings.Contains(s, "hasar") {
		return "comandera"
	}
	if strings.Contains(s, "laser") || strings.Contains(s, "hp ") || strings.Contains(s, "epson") || strings.Contains(s, "samsung") || strings.Contains(s, "brother") || strings.Contains(s, "canon") || strings.Contains(s, "ricoh") || strings.Contains(s, "xerox") || strings.Contains(s, "pdf") {
		return "documentos"
	}
	return "otro"
}

func traducirEstadoWin32(status uint32, workOffline bool) (string, string, bool) {
	if workOffline || (status&printerStatusOffline) != 0 {
		return "Offline", "Desconectada / Offline", false
	}
	if (status & printerStatusNotAvailable) != 0 {
		return "NotAvailable", "No disponible", false
	}
	if (status & printerStatusPendingDeletion) != 0 {
		return "PendingDeletion", "Eliminando", false
	}
	if (status & printerStatusError) != 0 {
		return "Error", "Error de impresora", false
	}
	if (status & printerStatusPaperJam) != 0 {
		return "PaperJam", "Atasco de papel", false
	}
	if (status & printerStatusPaperOut) != 0 {
		return "PaperOut", "Sin papel", false
	}
	if (status & printerStatusPaperProblem) != 0 {
		return "PaperProblem", "Problema de papel", false
	}
	if (status & printerStatusDoorOpen) != 0 {
		return "DoorOpen", "Tapa abierta", false
	}
	if (status & printerStatusNoToner) != 0 {
		return "NoToner", "Sin tóner / tinta", false
	}
	if (status & printerStatusUserIntervention) != 0 {
		return "UserIntervention", "Requiere intervención", false
	}
	if (status & printerStatusPaused) != 0 {
		return "Paused", "En pausa", false
	}
	if (status & (printerStatusPrinting | printerStatusBusy)) != 0 {
		return "Printing", "Imprimiendo", true
	}
	return "Normal", "Disponible", true
}

// listarImpresorasWindows consulta las impresoras instaladas mediante Win32 EnumPrintersW (instantáneo, Windows 7/8/10/11)
func listarImpresorasWindows(forzar bool) ([]ImpresoraWindows, error) {
	printersMu.Lock()
	defer printersMu.Unlock()

	if !forzar && len(printersCache) > 0 && time.Since(printersCacheAt) < 15*time.Second {
		out := make([]ImpresoraWindows, len(printersCache))
		copy(out, printersCache)
		return out, nil
	}

	flags := uintptr(printerEnumLocal | printerEnumConnections)
	var needed, returned uint32

	// Primera llamada para obtener el tamaño exacto de buffer requerido
	r1, _, lastErr := procEnumPrintersW.Call(
		flags,
		0,
		2,
		0,
		0,
		uintptr(unsafe.Pointer(&needed)),
		uintptr(unsafe.Pointer(&returned)),
	)

	if r1 != 0 && needed == 0 {
		printersCache = []ImpresoraWindows{}
		printersCacheAt = time.Now()
		return []ImpresoraWindows{}, nil
	}
	if needed == 0 {
		// Si no hay impresoras instaladas, EnumPrintersW puede devolver 0 con ERROR_SUCCESS
		if errno, ok := lastErr.(syscall.Errno); ok && errno == 0 {
			printersCache = []ImpresoraWindows{}
			printersCacheAt = time.Now()
			return []ImpresoraWindows{}, nil
		}
		return printersCache, fmt.Errorf("error consultando Windows Spooler (EnumPrintersW): %v", lastErr)
	}

	buf := make([]byte, needed)
	r2, _, lastErr := procEnumPrintersW.Call(
		flags,
		0,
		2,
		uintptr(unsafe.Pointer(&buf[0])),
		uintptr(needed),
		uintptr(unsafe.Pointer(&needed)),
		uintptr(unsafe.Pointer(&returned)),
	)
	if r2 == 0 {
		return printersCache, fmt.Errorf("error leyendo impresoras Windows (EnumPrintersW): %v", lastErr)
	}

	defaultName := strings.ToLower(strings.TrimSpace(obtenerImpresoraPredeterminadaWindows()))
	entries := unsafe.Slice((*printerInfo2W)(unsafe.Pointer(&buf[0])), int(returned))

	res := make([]ImpresoraWindows, 0, len(entries))
	for _, e := range entries {
		nombre := strings.TrimSpace(utf16PtrToString(e.PrinterName))
		if nombre == "" {
			continue
		}
		driver := strings.TrimSpace(utf16PtrToString(e.DriverName))
		puerto := strings.TrimSpace(utf16PtrToString(e.PortName))
		workOffline := (e.Attributes & printerAttrWorkOffline) != 0
		shared := (e.Attributes & printerAttrShared) != 0
		estCod, estTxt, disp := traducirEstadoWin32(e.Status, workOffline)

		res = append(res, ImpresoraWindows{
			Nombre:         nombre,
			Driver:         driver,
			Puerto:         puerto,
			EstadoCodigo:   estCod,
			EstadoTexto:    estTxt,
			Disponible:     disp,
			Predeterminada: defaultName != "" && strings.ToLower(nombre) == defaultName,
			Compartida:     shared,
			TipoSugerido:   sugerirTipoImpresora(nombre, driver),
		})
	}

	sort.Slice(res, func(i, j int) bool {
		return strings.ToLower(res[i].Nombre) < strings.ToLower(res[j].Nombre)
	})

	printersCache = res
	printersCacheAt = time.Now()
	out := make([]ImpresoraWindows, len(res))
	copy(out, res)
	return out, nil
}

// probarDisponibilidadIP verifica conectividad rápida por TCP hacia una impresora en red
func probarDisponibilidadIP(ip string, puerto int) (bool, string) {
	ip = strings.TrimSpace(ip)
	if ip == "" {
		return false, "Sin IP configurada"
	}
	if puerto <= 0 {
		puerto = 9100
	}
	addr := net.JoinHostPort(ip, strconv.Itoa(puerto))
	conn, err := net.DialTimeout("tcp", addr, 1200*time.Millisecond)
	if err != nil {
		return false, fmt.Sprintf("Inaccesible (%s)", addr)
	}
	_ = conn.Close()
	return true, fmt.Sprintf("Disponible (%s)", addr)
}

// abrirPropiedadesWindows abre el diálogo nativo de Windows de Propiedades (/p) o Preferencias (/e)
func abrirPropiedadesWindows(nombreImpresora string, preferencias bool) error {
	nombreImpresora = strings.TrimSpace(nombreImpresora)
	if nombreImpresora == "" {
		return fmt.Errorf("seleccione primero una impresora de Windows")
	}
	flag := "/p"
	if preferencias {
		flag = "/e"
	}
	cmd := exec.Command("rundll32.exe", "printui.dll,PrintUIEntry", flag, "/n", nombreImpresora)
	return cmd.Start()
}

func buscarNavegadorHeadless() string {
	// En un ejecutable 32-bit (GOARCH=386) corriendo en Windows 64-bit (WOW64),
	// ProgramFiles apunta a "Program Files (x86)", mientras que ProgramW6432 apunta a "Program Files" (64-bit).
	pf64 := os.Getenv("ProgramW6432")
	if pf64 == "" {
		pf64 = `C:\Program Files`
	}
	pf86 := os.Getenv("ProgramFiles(x86)")
	pf := os.Getenv("ProgramFiles")
	localApp := os.Getenv("LocalAppData")
	candidatos := []string{
		filepath.Join(pf64, "Google", "Chrome", "Application", "chrome.exe"),
		filepath.Join(pf86, "Google", "Chrome", "Application", "chrome.exe"),
		filepath.Join(pf, "Google", "Chrome", "Application", "chrome.exe"),
		filepath.Join(localApp, "Google", "Chrome", "Application", "chrome.exe"),
		filepath.Join(pf64, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(pf86, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(pf, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(localApp, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(pf64, "BraveSoftware", "Brave-Browser", "Application", "brave.exe"),
		filepath.Join(pf86, "BraveSoftware", "Brave-Browser", "Application", "brave.exe"),
		filepath.Join(pf, "BraveSoftware", "Brave-Browser", "Application", "brave.exe"),
		filepath.Join(localApp, "BraveSoftware", "Brave-Browser", "Application", "brave.exe"),
	}
	for _, c := range candidatos {
		if c != "" {
			if _, err := os.Stat(c); err == nil {
				return c
			}
		}
	}
	return ""
}

func buscarSumatraPDF() string {
	candidatos := []string{}
	if exe, err := os.Executable(); err == nil {
		candidatos = append(candidatos, filepath.Join(filepath.Dir(exe), "SumatraPDF.exe"))
	}
	if abs, err := filepath.Abs("SumatraPDF.exe"); err == nil {
		candidatos = append(candidatos, abs)
	}
	pf := os.Getenv("ProgramFiles")
	pf86 := os.Getenv("ProgramFiles(x86)")
	localApp := os.Getenv("LocalAppData")
	if pf != "" {
		candidatos = append(candidatos, filepath.Join(pf, "SumatraPDF", "SumatraPDF.exe"))
	}
	if pf86 != "" {
		candidatos = append(candidatos, filepath.Join(pf86, "SumatraPDF", "SumatraPDF.exe"))
	}
	if localApp != "" {
		candidatos = append(candidatos, filepath.Join(localApp, "SumatraPDF", "SumatraPDF.exe"))
	}
	for _, c := range candidatos {
		if c != "" {
			if _, err := os.Stat(c); err == nil {
				return c
			}
		}
	}
	return ""
}

func buscarLectorPDFAlternativo() string {
	pf := os.Getenv("ProgramFiles")
	pf86 := os.Getenv("ProgramFiles(x86)")
	candidatos := []string{
		filepath.Join(pf86, "Adobe", "Acrobat Reader DC", "Reader", "AcroRd32.exe"),
		filepath.Join(pf, "Adobe", "Acrobat DC", "Acrobat", "Acrobat.exe"),
		filepath.Join(pf86, "Adobe", "Reader 11.0", "Reader", "AcroRd32.exe"),
		filepath.Join(pf86, "Adobe", "Reader 10.0", "Reader", "AcroRd32.exe"),
		filepath.Join(pf, "Adobe", "Reader 11.0", "Reader", "AcroRd32.exe"),
		filepath.Join(pf86, "Foxit Software", "Foxit PDF Reader", "FoxitPDFReader.exe"),
		filepath.Join(pf86, "Foxit Software", "Foxit Reader", "FoxitReader.exe"),
		filepath.Join(pf, "Foxit Software", "Foxit PDF Reader", "FoxitPDFReader.exe"),
	}
	for _, c := range candidatos {
		if c != "" {
			if _, err := os.Stat(c); err == nil {
				return c
			}
		}
	}
	return ""
}

func renderizarHTMLaPDF(browser, tmpDir, targetInput, pdfPath string) error {
	_ = tmpDir
	// 1. Motor CDP persistente en caliente (~80-180ms, sin arrancar navegador en frío)
	if err := motorPDFGlobal.renderizarPDF(browser, targetInput, pdfPath); err == nil {
		if st, statErr := os.Stat(pdfPath); statErr == nil && st.Size() > 0 {
			return nil
		}
	}
	// 2. Fallback CLI con perfil persistente y --headless=old
	return renderizarConCLIFallback(browser, targetInput, pdfPath)
}

// buscarPowerShellNativo evita la redirección WOW64 (32->64 bits) en Windows 64 bits
// para que los drivers de impresoras 64 bits (ej. HP LaserJet M111w / M109-M112) no fallen con splwow64.
func buscarPowerShellNativo() string {
	windir := os.Getenv("WINDIR")
	if windir != "" {
		sysnative := filepath.Join(windir, "Sysnative", "WindowsPowerShell", "v1.0", "powershell.exe")
		if _, err := os.Stat(sysnative); err == nil {
			return sysnative
		}
	}
	return "powershell.exe"
}

// generarPDFTemporal renderiza HTML (o URL) a un archivo PDF temporal usando el motor CDP en caliente
func generarPDFTemporal(htmlContenido, urlOrigen string) (string, string, int64, error) {
	tPdf := time.Now()
	tmpDir, err := os.MkdirTemp("", "lamarina-print-*")
	if err != nil {
		return "", "", 0, fmt.Errorf("no se pudo crear directorio temporal: %w", err)
	}

	pdfPath := filepath.Join(tmpDir, "documento.pdf")
	targetInput := urlOrigen

	if strings.TrimSpace(htmlContenido) != "" {
		htmlPath := filepath.Join(tmpDir, "documento.html")
		if err := os.WriteFile(htmlPath, []byte(htmlContenido), 0644); err != nil {
			_ = os.RemoveAll(tmpDir)
			return "", "", 0, fmt.Errorf("error guardando HTML temporal: %w", err)
		}
		targetInput = "file:///" + strings.ReplaceAll(htmlPath, "\\", "/")
	}
	if strings.TrimSpace(targetInput) == "" {
		_ = os.RemoveAll(tmpDir)
		return "", "", 0, fmt.Errorf("debe enviar 'html' o 'url' para imprimir el documento")
	}

	browser := buscarNavegadorHeadless()
	if browser == "" {
		_ = os.RemoveAll(tmpDir)
		return "", "", 0, fmt.Errorf("no se encontró Google Chrome ni Microsoft Edge para renderizar el documento")
	}
	if err := renderizarHTMLaPDF(browser, tmpDir, targetInput, pdfPath); err != nil {
		_ = os.RemoveAll(tmpDir)
		return "", "", 0, err
	}
	return tmpDir, pdfPath, time.Since(tPdf).Milliseconds(), nil
}

// enviarPDFaImpresoraWindows despacha un PDF ya generado al spooler de Windows
func enviarPDFaImpresoraWindows(nombreImpresora string, pdfPath string, copias int) error {
	if strings.TrimSpace(nombreImpresora) == "" {
		return fmt.Errorf("no se configuró impresora de Windows para documentos")
	}
	if copias < 1 {
		copias = 1
	}

	// 1. Motor principal universal (Windows 7 / 8 / 10 / 11 32 y 64 bits): SumatraPDF.exe incluido en el paquete.
	// Si SumatraPDF está presente, NO ejecutamos el fallback pesado de PowerShell WinRT encima para evitar
	// doble envío y bloqueos de 40s+ en impresoras láser Wi-Fi o compartidas por red (\\PC\Impresora).
	if sumatra := buscarSumatraPDF(); sumatra != "" {
		settings := fmt.Sprintf("%dx,noscale", copias)
		ctxS, cancelS := context.WithTimeout(context.Background(), 60*time.Second)
		cmdPrint := exec.CommandContext(ctxS, sumatra, "-print-to", nombreImpresora, "-print-settings", settings, "-silent", "-exit-when-done", pdfPath)
		cmdPrint.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
		var sumErr bytes.Buffer
		cmdPrint.Stderr = &sumErr
		errSumatra := cmdPrint.Run()
		cancelS()
		if errSumatra == nil {
			return nil
		}
		if ctxS.Err() == context.DeadlineExceeded {
			return fmt.Errorf("la impresora '%s' tardó más de 60s en aceptar el trabajo del spooler de Windows (verifique conexión Wi-Fi/red)", nombreImpresora)
		}
		if msg := strings.TrimSpace(sumErr.String()); msg != "" {
			return fmt.Errorf("error enviando PDF a '%s' (SumatraPDF): %v (%s)", nombreImpresora, errSumatra, msg)
		}
		return fmt.Errorf("error enviando PDF a '%s' (SumatraPDF): %v", nombreImpresora, errSumatra)
	}

	// 2. Fallback solo si SumatraPDF.exe NO está en la carpeta del Monitor
	errWinRT := imprimirPDFNativoWindows(pdfPath, nombreImpresora, copias)
	if errWinRT == nil {
		return nil
	}

	if reader := buscarLectorPDFAlternativo(); reader != "" {
		if errAlt := imprimirPDFConLectorAlternativo(reader, pdfPath, nombreImpresora, copias); errAlt == nil {
			return nil
		}
	}

	return fmt.Errorf("no se encontró SumatraPDF.exe en la carpeta del Monitor y falló el motor alternativo de Windows (%v). Descargá el paquete actualizado del Monitor", errWinRT)
}

// despacharDocumentoWindows convierte HTML->PDF al instante (~150ms) y lo encola en el worker FIFO del spooler.
// Espera hasta 1.1s: en láser USB responde ya terminado (<1s); en impresoras Wi-Fi o de red lentas responde
// enseguida sin trabar la caja mientras el worker completa el envío en segundo plano.
func despacharDocumentoWindows(titulo, destino, nombreImpresora, htmlContenido, urlOrigen string, copias int, t0 time.Time) (bool, int64, error) {
	iniciarMotorImpresionDocumentos()
	if copias < 1 {
		copias = 1
	}
	tmpDir, pdfPath, msPDF, err := generarPDFTemporal(htmlContenido, urlOrigen)
	if err != nil {
		return false, msPDF, err
	}

	job := &trabajoSpoolDoc{
		titulo:          titulo,
		destino:         destino,
		nombreImpresora: nombreImpresora,
		pdfPath:         pdfPath,
		tmpDir:          tmpDir,
		copias:          copias,
		t0:              t0,
		done:            make(chan error, 1),
	}

	select {
	case colaImpresionDocs <- job:
	default:
		_ = os.RemoveAll(tmpDir)
		return false, msPDF, fmt.Errorf("la cola local de impresión está llena (demasiados documentos pendientes)")
	}

	select {
	case errSpool := <-job.done:
		return true, msPDF, errSpool
	case <-time.After(1100 * time.Millisecond):
		return false, msPDF, nil
	}
}

// imprimirHTMLSilencioso mantiene ejecución sincrónica completa (usado en botón de prueba y fallback comandera)
func imprimirHTMLSilencioso(nombreImpresora, htmlContenido, urlOrigen string, copias int) error {
	iniciarMotorImpresionDocumentos()
	tmpDir, pdfPath, _, err := generarPDFTemporal(htmlContenido, urlOrigen)
	if err != nil {
		return err
	}
	defer os.RemoveAll(tmpDir)
	return enviarPDFaImpresoraWindows(nombreImpresora, pdfPath, copias)
}

func imprimirPDFConLectorAlternativo(readerPath, pdfPath, nombreImpresora string, copias int) error {
	low := strings.ToLower(filepath.Base(readerPath))
	for i := 0; i < copias; i++ {
		var cmd *exec.Cmd
		if strings.Contains(low, "foxit") {
			cmd = exec.Command(readerPath, "/t", pdfPath, nombreImpresora)
		} else {
			cmd = exec.Command(readerPath, "/n", "/s", "/o", "/h", "/t", pdfPath, nombreImpresora)
		}
		cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
		if err := cmd.Start(); err != nil {
			return err
		}
		done := make(chan error, 1)
		go func() { done <- cmd.Wait() }()
		select {
		case <-done:
		case <-time.After(7 * time.Second):
			// Adobe Reader suele quedar abierto tras enviar el trabajo al spooler
			_ = cmd.Process.Kill()
		}
	}
	return nil
}

func imprimirPDFNativoWindows(pdfPath, nombreImpresora string, copias int) error {
	psPath := pdfPath + ".ps1"
	psCode := `
param(
    [Parameter(Mandatory=$true)][string]$PdfPath,
    [Parameter(Mandatory=$true)][string]$PrinterName,
    [int]$Copies = 1
)
$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Drawing
Add-Type -AssemblyName System.Runtime.WindowsRuntime

$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation` + "`1" + `'
})[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'
})[0]

function Await-Op($WinRtTask, $ResultType) {
    $netTask = $asTaskGeneric.MakeGenericMethod($ResultType).Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
    return $netTask.Result
}
function Await-Act($WinRtTask) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
}

[void][Windows.Storage.StorageFile, Windows.Storage, ContentType=WindowsRuntime]
[void][Windows.Data.Pdf.PdfDocument, Windows.Data.Pdf, ContentType=WindowsRuntime]
[void][Windows.Data.Pdf.PdfPageRenderOptions, Windows.Data.Pdf, ContentType=WindowsRuntime]
[void][Windows.Storage.Streams.InMemoryRandomAccessStream, Windows.Storage.Streams, ContentType=WindowsRuntime]

$file = Await-Op ([Windows.Storage.StorageFile]::GetFileFromPathAsync($PdfPath)) ([Windows.Storage.StorageFile])
$pdf  = Await-Op ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])

$pageCount = [int]$pdf.PageCount
if ($pageCount -le 0) { throw "El PDF no tiene páginas" }

$images = New-Object System.Collections.Generic.List[System.Drawing.Image]
try {
    for ($i = 0; $i -lt $pageCount; $i++) {
        $page = $pdf.GetPage([uint32]$i)
        $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
        # 240 DPI para nitidez perfecta de códigos QR y textos pequeños
        $scale = 240.0 / 96.0
        $opts.DestinationWidth  = [uint32][Math]::Round($page.Size.Width * $scale)
        $opts.DestinationHeight = [uint32][Math]::Round($page.Size.Height * $scale)
        $mem = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
        Await-Act ($page.RenderToStreamAsync($mem, $opts))
        $mem.Seek(0)
        $netStream = [System.IO.WindowsRuntimeStreamExtensions]::AsStreamForRead($mem)
        $ms = New-Object System.IO.MemoryStream
        $netStream.CopyTo($ms)
        $ms.Position = 0
        $img = [System.Drawing.Image]::FromStream($ms)
        $images.Add($img)
        $page.Dispose()
    }

    $doc = New-Object System.Drawing.Printing.PrintDocument
    $doc.DocumentName = "LaMarina - Documento"
    $doc.PrinterSettings.PrinterName = $PrinterName
    if (-not $doc.PrinterSettings.IsValid) {
        throw "La impresora '$PrinterName' no es válida o no está disponible en Windows."
    }
    $doc.PrinterSettings.Copies = [int16][Math]::Max(1, $Copies)
    $doc.OriginAtMargins = $false
    $doc.DefaultPageSettings.Margins = New-Object System.Drawing.Printing.Margins(0, 0, 0, 0)

    $script:currentIndex = 0
    $doc.add_QueryPageSettings({
        param($sender, $e)
        $img = $images[$script:currentIndex]
        $e.PageSettings.Landscape = ($img.Width -gt $img.Height)
    })
    $doc.add_PrintPage({
        param($sender, $e)
        $img = $images[$script:currentIndex]
        $bounds = $e.PageBounds
        # Mantener proporción exacta dentro de la página sin recortar
        $ratioX = $bounds.Width / [double]$img.Width
        $ratioY = $bounds.Height / [double]$img.Height
        $ratio = [Math]::Min($ratioX, $ratioY)
        $drawW = [int][Math]::Round($img.Width * $ratio)
        $drawH = [int][Math]::Round($img.Height * $ratio)
        $e.Graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
        $e.Graphics.DrawImage($img, 0, 0, $drawW, $drawH)
        $script:currentIndex++
        $e.HasMorePages = ($script:currentIndex -lt $images.Count)
    })
    $doc.Print()
    $doc.Dispose()
} finally {
    foreach ($im in $images) { $im.Dispose() }
}
`
	if err := os.WriteFile(psPath, []byte(psCode), 0644); err != nil {
		return err
	}

	ctxPs, cancelPs := context.WithTimeout(context.Background(), 40*time.Second)
	defer cancelPs()
	cmd := exec.CommandContext(ctxPs, buscarPowerShellNativo(),
		"-NoProfile", "-NonInteractive", "-ExecutionPolicy", "Bypass",
		"-File", psPath,
		"-PdfPath", pdfPath,
		"-PrinterName", nombreImpresora,
		"-Copies", fmt.Sprintf("%d", copias),
	)
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	var outBuf, errBuf bytes.Buffer
	cmd.Stdout = &outBuf
	cmd.Stderr = &errBuf
	if err := cmd.Run(); err != nil {
		msg := strings.TrimSpace(errBuf.String())
		if msg == "" {
			msg = strings.TrimSpace(outBuf.String())
		}
		return fmt.Errorf("error imprimiendo PDF en '%s': %v %s", nombreImpresora, err, msg)
	}
	return nil
}

// imprimirHTMLPorIP envía PDF/PS directo por TCP :9100 si la láser es de red por IP
func imprimirHTMLPorIP(ip string, puerto int, htmlContenido, urlOrigen string) error {
	tmpDir, err := os.MkdirTemp("", "lamarina-ip-print-*")
	if err != nil {
		return err
	}
	defer os.RemoveAll(tmpDir)

	pdfPath := filepath.Join(tmpDir, "documento.pdf")
	targetInput := urlOrigen
	if strings.TrimSpace(htmlContenido) != "" {
		htmlPath := filepath.Join(tmpDir, "documento.html")
		if err := os.WriteFile(htmlPath, []byte(htmlContenido), 0644); err != nil {
			return err
		}
		targetInput = "file:///" + strings.ReplaceAll(htmlPath, "\\", "/")
	}
	browser := buscarNavegadorHeadless()
	if browser == "" {
		return fmt.Errorf("no se encontró Edge/Chrome para generar PDF")
	}
	if err := renderizarHTMLaPDF(browser, tmpDir, targetInput, pdfPath); err != nil {
		return err
	}
	pdfBytes, err := os.ReadFile(pdfPath)
	if err != nil {
		return err
	}
	return enviarRawIP(ip, puerto, pdfBytes)
}
