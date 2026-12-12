package main

import (
	"bufio"
	"crypto/rand"
	"crypto/rsa"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	_ "embed"
	"encoding/json"
	"flag"
	"fmt"
	"io"
	"log"
	"math/big"
	"net"
	"net/http"
	"os"
	"os/exec"
	"regexp"
	"strings"
	"time"
)

//go:embed ui/monitor.html
var monitorHTML []byte

// PayloadDocumento recibe HTML o URL para imprimir silenciosamente en Láser / Impresora Windows (Pagaré, Factura A4/Media A4, Recibo, Cierre Z)
type PayloadDocumento struct {
	Titulo    string `json:"titulo"`
	Formato   string `json:"formato,omitempty"`   // a4 | a5 | ticket
	HTML      string `json:"html,omitempty"`      // HTML completo del comprobante
	URL       string `json:"url,omitempty"`       // URL alternativa si no se envía HTML
	Copias    int    `json:"copias,omitempty"`    // Cantidad de copias
	Impresora string `json:"impresora,omitempty"` // Override opcional
}

type EstadoCanal struct {
	ID               string                 `json:"id"`
	Nombre           string                 `json:"nombre"`
	Habilitado       bool                   `json:"habilitado"`
	ModoConexion     string                 `json:"modo_conexion"`
	ImpresoraWindows string                 `json:"impresora_windows"`
	IP               string                 `json:"ip"`
	Puerto           int                    `json:"puerto"`
	DestinoTexto     string                 `json:"destino_texto"`
	Disponible       bool                   `json:"disponible"`
	EstadoTexto      string                 `json:"estado_texto"`
	Propiedades      map[string]interface{} `json:"propiedades"`
}

// middlewareCORS habilita peticiones desde el navegador (incluye Private Network Access)
func middlewareCORS(next http.HandlerFunc) http.HandlerFunc {
	return func(w http.ResponseWriter, r *http.Request) {
		origin := r.Header.Get("Origin")
		if origin != "" {
			w.Header().Set("Access-Control-Allow-Origin", origin)
		} else {
			w.Header().Set("Access-Control-Allow-Origin", "*")
		}
		w.Header().Set("Access-Control-Allow-Methods", "POST, GET, PUT, OPTIONS")
		w.Header().Set("Access-Control-Allow-Headers", "Content-Type, Accept, X-Requested-With, Authorization")
		w.Header().Set("Access-Control-Allow-Private-Network", "true")

		if r.Method == http.MethodOptions {
			w.WriteHeader(http.StatusNoContent)
			return
		}
		next(w, r)
	}
}

func responderJSON(w http.ResponseWriter, status int, data interface{}) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(status)
	_ = json.NewEncoder(w).Encode(data)
}

func handleMonitorUI(w http.ResponseWriter, r *http.Request) {
	if r.URL.Path != "/" && r.URL.Path != "/monitor" {
		http.NotFound(w, r)
		return
	}
	w.Header().Set("Content-Type", "text/html; charset=utf-8")
	w.Header().Set("Cache-Control", "no-store")
	_, _ = w.Write(monitorHTML)
}

func evaluarEstadoCanales(cfg Config, impresoras []ImpresoraWindows, probarRed bool) map[string]EstadoCanal {
	mapaImp := make(map[string]ImpresoraWindows, len(impresoras))
	for _, imp := range impresoras {
		mapaImp[strings.ToLower(strings.TrimSpace(imp.Nombre))] = imp
	}

	orden := []string{"fiscal", "etiquetas", "comandera", "documentos"}
	res := make(map[string]EstadoCanal, len(orden))

	for _, id := range orden {
		c := obtenerCanal(id)
		if cPtr, ok := cfg.Canales[id]; ok && cPtr != nil {
			c = *cPtr
		}
		ec := EstadoCanal{
			ID:               c.ID,
			Nombre:           c.Nombre,
			Habilitado:       c.Habilitado,
			ModoConexion:     c.ModoConexion,
			ImpresoraWindows: c.ImpresoraWindows,
			IP:               c.IP,
			Puerto:           c.Puerto,
			Propiedades:      c.Propiedades,
		}

		if !c.Habilitado || c.ModoConexion == "ninguna" {
			ec.ModoConexion = "ninguna"
			ec.Habilitado = false
			ec.DestinoTexto = "Sin impresora"
			ec.Disponible = false
			ec.EstadoTexto = "Sin impresora (No disponible)"
		} else if c.ModoConexion == "ip" {
			ec.DestinoTexto = fmt.Sprintf("IP %s:%d", c.IP, c.Puerto)
			if strings.TrimSpace(c.IP) == "" {
				ec.Disponible = false
				ec.EstadoTexto = "Sin IP configurada (No disponible)"
			} else if probarRed {
				ok, txt := probarDisponibilidadIP(c.IP, c.Puerto)
				ec.Disponible = ok
				ec.EstadoTexto = txt
			} else {
				ec.Disponible = true
				ec.EstadoTexto = fmt.Sprintf("Configurada por IP (%s:%d)", c.IP, c.Puerto)
			}
		} else {
			if strings.TrimSpace(c.ImpresoraWindows) == "" {
				ec.ModoConexion = "ninguna"
				ec.Habilitado = false
				ec.DestinoTexto = "Sin impresora"
				ec.Disponible = false
				ec.EstadoTexto = "Sin impresora (No disponible)"
			} else {
				ec.DestinoTexto = "Windows: " + c.ImpresoraWindows
				if imp, found := mapaImp[strings.ToLower(strings.TrimSpace(c.ImpresoraWindows))]; found {
					ec.Disponible = imp.Disponible
					ec.EstadoTexto = imp.EstadoTexto
				} else {
					ec.Disponible = false
					ec.EstadoTexto = "No existe en Windows"
				}
			}
		}
		res[id] = ec
	}
	return res
}

func handleAPIEstado(w http.ResponseWriter, r *http.Request) {
	forzar := r.URL.Query().Get("refresh") == "1"
	probarRed := r.URL.Query().Get("ping") == "1" || forzar
	impresoras, errImp := listarImpresorasWindows(forzar)
	cfg := obtenerConfigCopia()
	canales := evaluarEstadoCanales(cfg, impresoras, probarRed)

	resp := map[string]interface{}{
		"exito":      true,
		"version":    "2.0.0",
		"servicio":   "La Marina Print Monitor",
		"puerto":     cfg.PuertoLocal,
		"puerto_tls": cfg.PuertoLocalHTTPS,
		"sucursal":   cfg.Sucursal,
		"config":     cfg,
		"canales":    canales,
		"impresoras": impresoras,
	}
	if errImp != nil {
		resp["aviso_impresoras"] = errImp.Error()
	}
	responderJSON(w, http.StatusOK, resp)
}

func handleAPIImpresoras(w http.ResponseWriter, r *http.Request) {
	forzar := r.URL.Query().Get("refresh") == "1"
	impresoras, err := listarImpresorasWindows(forzar)
	if err != nil {
		responderJSON(w, http.StatusInternalServerError, map[string]interface{}{
			"exito":      false,
			"mensaje":    err.Error(),
			"impresoras": impresoras,
		})
		return
	}
	responderJSON(w, http.StatusOK, map[string]interface{}{
		"exito":      true,
		"impresoras": impresoras,
	})
}

func handleAPIConfig(w http.ResponseWriter, r *http.Request) {
	if r.Method == http.MethodGet {
		responderJSON(w, http.StatusOK, map[string]interface{}{
			"exito":  true,
			"config": obtenerConfigCopia(),
		})
		return
	}
	if r.Method != http.MethodPost && r.Method != http.MethodPut {
		w.WriteHeader(http.StatusMethodNotAllowed)
		return
	}

	body, err := io.ReadAll(r.Body)
	if err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "Error leyendo cuerpo"})
		return
	}
	defer r.Body.Close()

	// Soporta guardar un canal puntual ({canal_id, canal}) o toda la configuración
	var payload struct {
		CanalID string                  `json:"canal_id,omitempty"`
		Canal   *CanalConfig            `json:"canal,omitempty"`
		Canales map[string]*CanalConfig `json:"canales,omitempty"`
		Sucursal string                 `json:"sucursal,omitempty"`
		PuntoVentaNumero int            `json:"punto_venta_numero,omitempty"`
		AbrirUIAlIniciar *bool          `json:"abrir_ui_al_iniciar,omitempty"`
	}
	if err := json.Unmarshal(body, &payload); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido: " + err.Error()})
		return
	}

	configMu.Lock()
	asegurarCanales(&appConfig)

	if payload.CanalID != "" && payload.Canal != nil {
		payload.Canal.ID = payload.CanalID
		if prev, ok := appConfig.Canales[payload.CanalID]; ok && prev != nil && payload.Canal.Nombre == "" {
			payload.Canal.Nombre = prev.Nombre
		}
		appConfig.Canales[payload.CanalID] = payload.Canal
	}
	if len(payload.Canales) > 0 {
		for k, v := range payload.Canales {
			if v != nil {
				v.ID = k
				appConfig.Canales[k] = v
			}
		}
	}
	if strings.TrimSpace(payload.Sucursal) != "" {
		appConfig.Sucursal = strings.TrimSpace(payload.Sucursal)
	}
	if payload.PuntoVentaNumero > 0 {
		appConfig.PuntoVentaNumero = payload.PuntoVentaNumero
	}
	if payload.AbrirUIAlIniciar != nil {
		appConfig.AbrirUIAlIniciar = payload.AbrirUIAlIniciar
	}

	errSave := guardarConfiguracionLocked()
	configMu.Unlock()

	if errSave != nil {
		registrarLog("sistema", "error", "GUARDAR CONFIG", "config.json", errSave.Error(), "", 0)
		responderJSON(w, http.StatusInternalServerError, map[string]interface{}{"exito": false, "mensaje": errSave.Error()})
		return
	}

	canalDesc := "General"
	if payload.CanalID != "" {
		canalDesc = payload.CanalID
	}
	registrarLog("sistema", "ok", "CONFIG GUARDADA", "Canal: "+canalDesc, "Configuración guardada correctamente en config.json", "", 0)
	responderJSON(w, http.StatusOK, map[string]interface{}{
		"exito":   true,
		"mensaje": "Configuración guardada correctamente.",
		"config":  obtenerConfigCopia(),
	})
}

func handleAbrirPropiedadesWindows(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		w.WriteHeader(http.StatusMethodNotAllowed)
		return
	}
	var req struct {
		Impresora    string `json:"impresora"`
		Preferencias bool   `json:"preferencias"` // false = Propiedades (/p), true = Preferencias (/e)
	}
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido"})
		return
	}
	if err := abrirPropiedadesWindows(req.Impresora, req.Preferencias); err != nil {
		registrarLog("sistema", "error", "PROPIEDADES WIN", req.Impresora, err.Error(), "", 0)
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": err.Error()})
		return
	}
	tipoDlg := "Propiedades"
	if req.Preferencias {
		tipoDlg = "Preferencias de Impresión"
	}
	registrarLog("sistema", "info", "ABRIR "+strings.ToUpper(tipoDlg), "Windows: "+req.Impresora, "Diálogo nativo de Windows abierto", "", 0)
	responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": "Ventana de " + tipoDlg + " abierta en Windows."})
}

// validarCanalParaImprimir verifica en tiempo real si el canal está habilitado y su impresora/IP está disponible
func validarCanalParaImprimir(canal CanalConfig, comando string) (string, string, string) {
	nombreCanal := canal.Nombre
	if nombreCanal == "" {
		nombreCanal = canal.ID
	}

	if !canal.Habilitado || canal.ModoConexion == "" || canal.ModoConexion == "ninguna" {
		msg := fmt.Sprintf("No se puede imprimir en '%s': esta terminal está configurada 'Sin impresora' (no disponible / no configurada).", nombreCanal)
		registrarLog(canal.ID, "alerta", comando, "Sin impresora", msg, "", 0)
		return "Sin impresora", "SIN_IMPRESORA", msg
	}

	if canal.ModoConexion == "ip" {
		if strings.TrimSpace(canal.IP) == "" {
			msg := fmt.Sprintf("No se puede imprimir en '%s': no tiene una dirección IP configurada.", nombreCanal)
			registrarLog(canal.ID, "error", comando, "Sin IP", msg, "", 0)
			return "Sin IP", "SIN_IMPRESORA", msg
		}
		destino := fmt.Sprintf("IP %s:%d", canal.IP, canal.Puerto)
		ok, detalle := probarDisponibilidadIP(canal.IP, canal.Puerto)
		if !ok {
			msg := fmt.Sprintf("No se puede imprimir en '%s': la impresora en %s no está disponible (%s).", nombreCanal, destino, detalle)
			registrarLog(canal.ID, "error", comando, destino, msg, "", 0)
			return destino, "IMPRESORA_NO_DISPONIBLE", msg
		}
		return destino, "", ""
	}

	// Modo Windows: consulta directa O(1) a la impresora elegida (sin enumerar otras impresoras de red)
	nombreWin := strings.TrimSpace(canal.ImpresoraWindows)
	if nombreWin == "" {
		msg := fmt.Sprintf("No se puede imprimir en '%s': no hay ninguna impresora de Windows seleccionada ('Sin impresora').", nombreCanal)
		registrarLog(canal.ID, "alerta", comando, "Sin impresora", msg, "", 0)
		return "Sin impresora", "SIN_IMPRESORA", msg
	}
	destino := "Windows: " + nombreWin
	imp, existe, errImp := consultarImpresoraWindowsRapida(nombreWin)
	if !existe {
		msg := fmt.Sprintf("No se puede imprimir en '%s': la impresora '%s' no existe o fue eliminada de Windows.", nombreCanal, nombreWin)
		registrarLog(canal.ID, "error", comando, destino, msg, "", 0)
		return destino, "IMPRESORA_NO_EXISTE", msg
	}
	if errImp == nil && !imp.Disponible {
		msg := fmt.Sprintf("No se puede imprimir en '%s': la impresora '%s' no está disponible (Estado: %s).", nombreCanal, nombreWin, imp.EstadoTexto)
		registrarLog(canal.ID, "error", comando, destino, msg, "", 0)
		return destino, "IMPRESORA_NO_DISPONIBLE", msg
	}
	return destino, "", ""
}

func responderNoDisponible(w http.ResponseWriter, canalID, codigo, mensaje string) {
	responderJSON(w, http.StatusServiceUnavailable, map[string]interface{}{
		"exito":      false,
		"disponible": false,
		"codigo":     codigo,
		"canal":      canalID,
		"mensaje":    mensaje,
	})
}

func handleImprimirEtiqueta(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		responderJSON(w, http.StatusMethodNotAllowed, map[string]interface{}{"exito": false, "mensaje": "Use POST"})
		return
	}
	t0 := time.Now()
	var req PayloadEtiquetas
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido: " + err.Error()})
		return
	}
	if len(req.Items) == 0 && strings.TrimSpace(req.RawDirecto) == "" {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "No se recibieron etiquetas para imprimir."})
		return
	}

	canal := obtenerCanal("etiquetas")
	if strings.TrimSpace(req.Impresora) != "" {
		canal.Habilitado = true
		canal.ModoConexion = "windows"
		canal.ImpresoraWindows = strings.TrimSpace(req.Impresora)
	}

	destino, codErr, msgErr := validarCanalParaImprimir(canal, "ETIQUETA")
	if codErr != "" {
		responderNoDisponible(w, "etiquetas", codErr, msgErr)
		return
	}

	trama, lang, totalCant := generarTramaZebra(canal, req)

	cmdTitulo := fmt.Sprintf("ETIQUETA %s (x%d)", lang, totalCant)
	registrarLog("etiquetas", "enviando", cmdTitulo, destino, fmt.Sprintf("Enviando %d etiqueta(s) en formato %s...", totalCant, lang), trama, 0)

	var err error
	if canal.ModoConexion == "ip" {
		err = enviarRawIP(canal.IP, canal.Puerto, []byte(trama))
	} else {
		err = enviarRawWindows(canal.ImpresoraWindows, "LaMarina Etiquetas", []byte(trama))
	}
	dur := time.Since(t0).Milliseconds()

	if err != nil {
		registrarLog("etiquetas", "error", cmdTitulo, destino, err.Error(), trama, dur)
		responderJSON(w, http.StatusBadGateway, map[string]interface{}{
			"exito":   false,
			"mensaje": err.Error(),
		})
		return
	}

	msg := fmt.Sprintf("%d etiqueta(s) enviadas correctamente (%s) a %s.", totalCant, lang, destino)
	registrarLog("etiquetas", "ok", cmdTitulo, destino, msg, trama, dur)
	responderJSON(w, http.StatusOK, map[string]interface{}{
		"exito":    true,
		"mensaje":  msg,
		"cantidad": totalCant,
		"lenguaje": lang,
		"destino":  destino,
	})
}

func handleImprimirTicket(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		responderJSON(w, http.StatusMethodNotAllowed, map[string]interface{}{"exito": false, "mensaje": "Use POST"})
		return
	}
	t0 := time.Now()
	var req PayloadTicket
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido: " + err.Error()})
		return
	}

	canal := obtenerCanal("comandera")
	if strings.TrimSpace(req.Impresora) != "" {
		canal.Habilitado = true
		canal.ModoConexion = "windows"
		canal.ImpresoraWindows = strings.TrimSpace(req.Impresora)
	}
	modoImp := strings.ToLower(propString(canal.Propiedades, "modo_impresion", "escpos"))

	titulo := req.Titulo
	if titulo == "" {
		titulo = "TICKET TERMICO"
	}
	if req.Comprobante != "" {
		titulo += " " + req.Comprobante
	}

	destino, codErr, msgErr := validarCanalParaImprimir(canal, titulo)
	if codErr != "" {
		responderNoDisponible(w, "comandera", codErr, msgErr)
		return
	}

	// Si el canal está configurado en modo PDF silencioso y llegó HTML/URL (ideal para drivers gráficos de comanderas)
	if (modoImp == "pdf_silencioso" || (strings.TrimSpace(req.HTML) != "" && len(req.Items) == 0 && len(req.Lineas) == 0)) && (strings.TrimSpace(req.HTML) != "" || strings.TrimSpace(req.URL) != "") {
		registrarLog("comandera", "enviando", titulo, destino, "Renderizando e imprimiendo ticket silencioso...", "", 0)
		var err error
		if canal.ModoConexion == "ip" {
			err = imprimirHTMLPorIP(canal.IP, canal.Puerto, req.HTML, req.URL)
		} else {
			err = imprimirHTMLSilencioso(canal.ImpresoraWindows, req.HTML, req.URL, 1)
		}
		dur := time.Since(t0).Milliseconds()
		if err != nil {
			registrarLog("comandera", "error", titulo, destino, err.Error(), "", dur)
			responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
			return
		}
		msg := fmt.Sprintf("Ticket enviado a %s correctamente.", destino)
		registrarLog("comandera", "ok", titulo, destino, msg, "", dur)
		responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg, "destino": destino})
		return
	}

	// Modo nativo ESC/POS (instantáneo, con QR + corte automático)
	datos := generarTramaEscPos(canal, req)
	registrarLog("comandera", "enviando", titulo, destino, fmt.Sprintf("Enviando trama ESC/POS (%d bytes)...", len(datos)), string(datos), 0)

	var err error
	if canal.ModoConexion == "ip" {
		err = enviarRawIP(canal.IP, canal.Puerto, datos)
	} else {
		err = enviarRawWindows(canal.ImpresoraWindows, "LaMarina Ticket", datos)
	}
	dur := time.Since(t0).Milliseconds()
	if err != nil {
		registrarLog("comandera", "error", titulo, destino, err.Error(), "", dur)
		responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
		return
	}

	msg := fmt.Sprintf("Ticket ESC/POS impreso correctamente en %s.", destino)
	registrarLog("comandera", "ok", titulo, destino, msg, string(datos), dur)
	responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg, "destino": destino})
}

func handleImprimirDocumento(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		responderJSON(w, http.StatusMethodNotAllowed, map[string]interface{}{"exito": false, "mensaje": "Use POST"})
		return
	}
	t0 := time.Now()
	var req PayloadDocumento
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido: " + err.Error()})
		return
	}

	canal := obtenerCanal("documentos")
	if strings.TrimSpace(req.Impresora) != "" {
		canal.Habilitado = true
		canal.ModoConexion = "windows"
		canal.ImpresoraWindows = strings.TrimSpace(req.Impresora)
	}
	copias := req.Copias
	if copias <= 0 {
		copias = propInt(canal.Propiedades, "copias", 1)
	}
	if copias < 1 {
		copias = 1
	}

	titulo := req.Titulo
	if titulo == "" {
		titulo = "DOCUMENTO A4/PAGARE"
	}

	destino, codErr, msgErr := validarCanalParaImprimir(canal, titulo)
	if codErr != "" {
		responderNoDisponible(w, "documentos", codErr, msgErr)
		return
	}

	registrarLog("documentos", "enviando", titulo, destino, fmt.Sprintf("Generando PDF e imprimiendo %d copia(s) silenciosamente...", copias), fmt.Sprintf("Formato: %s | Tamaño HTML: %d bytes | URL: %s", req.Formato, len(req.HTML), req.URL), 0)

	var err error
	completadoSync := true
	var msPDF int64
	if canal.ModoConexion == "ip" {
		err = imprimirHTMLPorIP(canal.IP, canal.Puerto, req.HTML, req.URL)
	} else {
		completadoSync, msPDF, err = despacharDocumentoWindows(titulo, destino, canal.ImpresoraWindows, req.HTML, req.URL, copias, t0)
	}
	dur := time.Since(t0).Milliseconds()

	if err != nil {
		registrarLog("documentos", "error", titulo, destino, err.Error(), "", dur)
		responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
		return
	}

	var msg string
	if completadoSync {
		msg = fmt.Sprintf("Documento '%s' enviado correctamente (%d copia/s) a %s (PDF: %dms).", titulo, copias, destino, msPDF)
		registrarLog("documentos", "ok", titulo, destino, msg, "", dur)
	} else {
		msg = fmt.Sprintf("Documento '%s' procesado (PDF en %dms) y enviándose al spooler de %s.", titulo, msPDF, destino)
		registrarLog("documentos", "enviando", titulo, destino, msg, "", dur)
	}
	responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg, "destino": destino, "pdf_ms": msPDF})
}

func handleAPIPrueba(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		w.WriteHeader(http.StatusMethodNotAllowed)
		return
	}
	var req struct {
		Canal string `json:"canal"`
	}
	if err := json.NewDecoder(r.Body).Decode(&req); err != nil {
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "JSON inválido"})
		return
	}

	switch strings.ToLower(strings.TrimSpace(req.Canal)) {
	case "fiscal":
		handleTest(w, r)

	case "etiquetas":
		t0 := time.Now()
		canal := obtenerCanal("etiquetas")
		destino, codErr, msgErr := validarCanalParaImprimir(canal, "TEST ETIQUETA")
		if codErr != "" {
			responderNoDisponible(w, "etiquetas", codErr, msgErr)
			return
		}
		trama, lang, _ := generarTramaZebra(canal, PayloadEtiquetas{
			Items: []EtiquetaItem{{
				Codigo:       "TEST-2844",
				CodigoBarras: "779123456789",
				Descripcion:  "ETIQUETA DE PRUEBA ZEBRA",
				Precio:       15900,
				Cantidad:     1,
			}},
		})
		var err error
		if canal.ModoConexion == "ip" {
			err = enviarRawIP(canal.IP, canal.Puerto, []byte(trama))
		} else {
			err = enviarRawWindows(canal.ImpresoraWindows, "Prueba Zebra LaMarina", []byte(trama))
		}
		dur := time.Since(t0).Milliseconds()
		if err != nil {
			registrarLog("etiquetas", "error", "TEST ETIQUETA", destino, err.Error(), trama, dur)
			responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
			return
		}
		msg := fmt.Sprintf("Etiqueta de prueba (%s) enviada a %s.", lang, destino)
		registrarLog("etiquetas", "ok", "TEST ETIQUETA", destino, msg, trama, dur)
		responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg})

	case "comandera":
		t0 := time.Now()
		canal := obtenerCanal("comandera")
		destino, codErr, msgErr := validarCanalParaImprimir(canal, "TEST COMANDERA")
		if codErr != "" {
			responderNoDisponible(w, "comandera", codErr, msgErr)
			return
		}
		datos := generarTramaEscPos(canal, PayloadTicket{
			Empresa: "TIENDAS LA MARINA",
			Titulo:  "TICKET DE PRUEBA",
			Fecha:   time.Now().Format("02/01/2006 15:04:05"),
			Lineas: []string{
				"Servicio: La Marina Print Monitor v2.11",
				"Canal: Comandera Termica",
				"Destino: " + destino,
				"Estado: Comunicacion OK!",
			},
			QR:  "https://app.tiendaslamarina.com.ar",
			Pie: "Impresion de prueba exitosa",
		})
		var err error
		if canal.ModoConexion == "ip" {
			err = enviarRawIP(canal.IP, canal.Puerto, datos)
		} else {
			err = enviarRawWindows(canal.ImpresoraWindows, "Prueba Comandera LaMarina", datos)
		}
		dur := time.Since(t0).Milliseconds()
		if err != nil {
			registrarLog("comandera", "error", "TEST COMANDERA", destino, err.Error(), "", dur)
			responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
			return
		}
		msg := fmt.Sprintf("Ticket de prueba enviado a %s.", destino)
		registrarLog("comandera", "ok", "TEST COMANDERA", destino, msg, "", dur)
		responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg})

	case "documentos":
		t0 := time.Now()
		canal := obtenerCanal("documentos")
		destino, codErr, msgErr := validarCanalParaImprimir(canal, "TEST DOCUMENTO")
		if codErr != "" {
			responderNoDisponible(w, "documentos", codErr, msgErr)
			return
		}
		htmlPrueba := fmt.Sprintf(`<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><style>
			@page { size: A5 landscape; margin: 10mm; }
			body { font-family: Arial, sans-serif; color: #111; }
			.box { border: 2px solid #0f172a; border-radius: 8px; padding: 18px; }
			h1 { margin: 0 0 8px 0; font-size: 20px; }
			p { margin: 4px 0; font-size: 13px; }
		</style></head><body><div class="box">
			<h1>TIENDAS LA MARINA — Página de Prueba</h1>
			<p><strong>Servicio:</strong> La Marina Print Monitor v2.11</p>
			<p><strong>Canal:</strong> Documentos / Pagarés / Facturas A4-Media A4</p>
			<p><strong>Destino:</strong> %s</p>
			<p><strong>Fecha y Hora:</strong> %s</p>
			<p style="margin-top:14px;color:#047857;font-weight:bold;">✓ Impresión silenciosa directa configurada correctamente.</p>
		</div></body></html>`, destino, time.Now().Format("02/01/2006 15:04:05"))

		var err error
		if canal.ModoConexion == "ip" {
			err = imprimirHTMLPorIP(canal.IP, canal.Puerto, htmlPrueba, "")
		} else {
			err = imprimirHTMLSilencioso(canal.ImpresoraWindows, htmlPrueba, "", 1)
		}
		dur := time.Since(t0).Milliseconds()
		if err != nil {
			registrarLog("documentos", "error", "TEST DOCUMENTO", destino, err.Error(), "", dur)
			responderJSON(w, http.StatusBadGateway, map[string]interface{}{"exito": false, "mensaje": err.Error()})
			return
		}
		msg := fmt.Sprintf("Página de prueba enviada a %s.", destino)
		registrarLog("documentos", "ok", "TEST DOCUMENTO", destino, msg, "", dur)
		responderJSON(w, http.StatusOK, map[string]interface{}{"exito": true, "mensaje": msg})

	default:
		responderJSON(w, http.StatusBadRequest, map[string]interface{}{"exito": false, "mensaje": "Canal desconocido."})
	}
}

func abrirVentanaMonitor(url string) {
	time.Sleep(500 * time.Millisecond)
	browser := buscarNavegadorHeadless()
	if browser != "" {
		// Abrir como ventana de aplicación de escritorio limpia (sin barra de direcciones)
		cmd := exec.Command(browser, "--app="+url, "--window-size=1220,820")
		if err := cmd.Start(); err == nil {
			return
		}
	}
	_ = exec.Command("rundll32", "url.dll,FileProtocolHandler", url).Start()
}

func autotestInicial() {
	time.Sleep(350 * time.Millisecond)
	cfg := obtenerConfigCopia()
	registrarLog("sistema", "info", "INICIO SERVICIO", fmt.Sprintf("HTTP :%d | HTTPS :%d", cfg.PuertoLocal, cfg.PuertoLocalHTTPS),
		fmt.Sprintf("La Marina Print Monitor v2.11 iniciado (Sucursal: %s)", cfg.Sucursal), "", 0)

	// Precargar impresoras de Windows en segundo plano
	go func() {
		imps, err := listarImpresorasWindows(true)
		if err != nil {
			registrarLog("sistema", "alerta", "DETECCION WIN", "Windows Spooler", err.Error(), "", 0)
			return
		}
		disp := 0
		for _, i := range imps {
			if i.Disponible {
				disp++
			}
		}
		registrarLog("sistema", "ok", "IMPRESORAS WIN", "Windows Spooler",
			fmt.Sprintf("Detectadas %d impresora(s) en Windows (%d disponible/s).", len(imps), disp), "", 0)
	}()

	// Autotest Hasar solo si está habilitado el canal fiscal
	fiscal := obtenerCanal("fiscal")
	if fiscal.Habilitado && strings.TrimSpace(fiscal.IP) != "" {
		resp, err := enviarXMLHasar(fiscal.IP, "<ConsultarEstado></ConsultarEstado>")
		if err != nil {
			registrarLog("fiscal", "alerta", "AUTOTEST HASAR", fmt.Sprintf("IP %s", fiscal.IP),
				fmt.Sprintf("Sin comunicación con Hasar (%v)", err), "", 0)
		} else {
			reUltimo := regexp.MustCompile(`<NumeroUltimoComprobante>(.*?)</NumeroUltimoComprobante>`)
			match := reUltimo.FindStringSubmatch(resp)
			ultimo := "Desconocido"
			if len(match) > 1 {
				ultimo = match[1]
			}
			registrarLog("fiscal", "ok", "AUTOTEST HASAR", fmt.Sprintf("IP %s", fiscal.IP),
				fmt.Sprintf("Hasar 2G comunicando OK. Último comprobante: #%s", ultimo), resp, 0)
		}
	}
}

func escucharConsola() {
	scanner := bufio.NewScanner(os.Stdin)
	for scanner.Scan() {
		t := strings.TrimSpace(strings.ToUpper(scanner.Text()))
		if t == "T" {
			ip := obtenerIPHasarActiva("")
			resp, err := enviarXMLHasar(ip, "<ConsultarEstado></ConsultarEstado>")
			if err != nil {
				registrarLog("fiscal", "error", "TEST CONSOLA", "IP "+ip, err.Error(), "", 0)
			} else {
				registrarLog("fiscal", "ok", "TEST CONSOLA", "IP "+ip, "Conexión Hasar exitosa", resp, 0)
			}
		} else if t == "C" {
			ip := obtenerIPHasarActiva("")
			resp, err := enviarXMLHasar(ip, "<Cancelar></Cancelar>")
			if err != nil {
				registrarLog("fiscal", "error", "CANCELAR CONSOLA", "IP "+ip, err.Error(), "", 0)
			} else {
				registrarLog("fiscal", "ok", "CANCELAR CONSOLA", "IP "+ip, "Documento cancelado", resp, 0)
			}
		} else if t == "L" {
			limpiarLogs()
		} else if t == "M" {
			cfg := obtenerConfigCopia()
			go abrirVentanaMonitor(fmt.Sprintf("http://127.0.0.1:%d/", cfg.PuertoLocal))
		}
	}
}

func generarCertificadoTLS() (tls.Certificate, error) {
	priv, err := rsa.GenerateKey(rand.Reader, 2048)
	if err != nil {
		return tls.Certificate{}, err
	}

	template := x509.Certificate{
		SerialNumber: big.NewInt(time.Now().UnixNano()),
		Subject: pkix.Name{
			Organization: []string{"Tiendas La Marina - Monitor de Impresion Local"},
			CommonName:   "127.0.0.1",
		},
		NotBefore:             time.Now().Add(-1 * time.Hour),
		NotAfter:              time.Now().Add(10 * 365 * 24 * time.Hour),
		KeyUsage:              x509.KeyUsageKeyEncipherment | x509.KeyUsageDigitalSignature,
		ExtKeyUsage:           []x509.ExtKeyUsage{x509.ExtKeyUsageServerAuth},
		BasicConstraintsValid: true,
		IPAddresses:           []net.IP{net.ParseIP("127.0.0.1"), net.ParseIP("::1")},
		DNSNames:              []string{"localhost"},
	}

	certDER, err := x509.CreateCertificate(rand.Reader, &template, &template, &priv.PublicKey, priv)
	if err != nil {
		return tls.Certificate{}, err
	}

	return tls.Certificate{
		Certificate: [][]byte{certDER},
		PrivateKey:  priv,
	}, nil
}

func main() {
	// Evitar que hacer clic dentro de la consola CMD (QuickEdit de Windows 10/11) congele las impresiones
	deshabilitarQuickEditConsola()

	noUI := flag.Bool("no-ui", false, "No abrir la ventana gráfica del Monitor al iniciar")
	flag.Parse()

	cargarConfiguracion()
	cfg := obtenerConfigCopia()

	mux := http.NewServeMux()

	// Interfaz Gráfica del Monitor
	mux.HandleFunc("/", handleMonitorUI)
	mux.HandleFunc("/monitor", handleMonitorUI)

	// Endpoints Legacy Hasar 2G (100% retrocompatibles)
	mux.HandleFunc("/status", middlewareCORS(handleStatus))
	mux.HandleFunc("/test", middlewareCORS(handleTest))
	mux.HandleFunc("/proximo-numero", middlewareCORS(handleProximoNumero))
	mux.HandleFunc("/siguiente-numero", middlewareCORS(handleProximoNumero))
	mux.HandleFunc("/cancelar", middlewareCORS(handleCancelar))
	mux.HandleFunc("/cierre-z", middlewareCORS(handleCierreZ))
	mux.HandleFunc("/imprimir", middlewareCORS(handleImprimir))

	// Nuevos Endpoints Multicanal
	mux.HandleFunc("/imprimir/fiscal", middlewareCORS(handleImprimir))
	mux.HandleFunc("/imprimir/etiqueta", middlewareCORS(handleImprimirEtiqueta))
	mux.HandleFunc("/imprimir/ticket", middlewareCORS(handleImprimirTicket))
	mux.HandleFunc("/imprimir/documento", middlewareCORS(handleImprimirDocumento))

	// API del Monitor y Consola en Vivo
	mux.HandleFunc("/api/estado", middlewareCORS(handleAPIEstado))
	mux.HandleFunc("/api/impresoras", middlewareCORS(handleAPIImpresoras))
	mux.HandleFunc("/api/config", middlewareCORS(handleAPIConfig))
	mux.HandleFunc("/api/impresora/propiedades", middlewareCORS(handleAbrirPropiedadesWindows))
	mux.HandleFunc("/api/prueba", middlewareCORS(handleAPIPrueba))
	mux.HandleFunc("/api/logs", middlewareCORS(handleLogs))
	mux.HandleFunc("/api/logs/stream", middlewareCORS(handleLogsStream))
	mux.HandleFunc("/api/logs/clear", middlewareCORS(handleLogsClear))

	addrHTTP := fmt.Sprintf("127.0.0.1:%d", cfg.PuertoLocal)
	addrHTTPS := fmt.Sprintf("127.0.0.1:%d", cfg.PuertoLocalHTTPS)

	fmt.Println("==========================================================")
	fmt.Printf("  LA MARINA - MONITOR Y SERVICIO DE IMPRESION v2.11\n")
	fmt.Printf("  Sucursal: %s | Punto de Venta: %d\n", cfg.Sucursal, cfg.PuntoVentaNumero)
	fmt.Printf("  Monitor Grafico:      http://%s/\n", addrHTTP)
	fmt.Printf("  API HTTPS:            https://%s\n", addrHTTPS)
	fmt.Println("  [M]+ENTER Abrir Monitor | [T]+ENTER Test Hasar | [L]+ENTER Limpiar")
	fmt.Println("==========================================================")

	iniciarMotorImpresionDocumentos()
	go autotestInicial()
	go escucharConsola()

	if !*noUI && (cfg.AbrirUIAlIniciar == nil || *cfg.AbrirUIAlIniciar) {
		go abrirVentanaMonitor(fmt.Sprintf("http://%s/", addrHTTP))
	}

	// Iniciar servidor HTTPS en segundo plano
	tlsCert, err := generarCertificadoTLS()
	if err == nil {
		tlsConfig := &tls.Config{
			Certificates: []tls.Certificate{tlsCert},
		}
		serverHTTPS := &http.Server{
			Addr:      addrHTTPS,
			Handler:   mux,
			TLSConfig: tlsConfig,
			ErrorLog:  log.New(io.Discard, "", 0),
		}
		go func() {
			if err := serverHTTPS.ListenAndServeTLS("", ""); err != nil && err != http.ErrServerClosed {
				log.Printf("Aviso HTTPS: %v", err)
			}
		}()
	}

	serverHTTP := &http.Server{
		Addr:    addrHTTP,
		Handler: mux,
	}
	if err := serverHTTP.ListenAndServe(); err != nil {
		log.Fatalf("Error fatal iniciando servidor en %s: %v", addrHTTP, err)
	}
}
