package main

import (
	"encoding/json"
	"fmt"
	"net/http"
	"sync"
	"sync/atomic"
	"time"
)

// EventoLog representa un comando recibido o evento de impresión para el Monitor en vivo
type EventoLog struct {
	ID         int64  `json:"id"`
	Timestamp  string `json:"timestamp"`
	Canal      string `json:"canal"`      // fiscal | etiquetas | comandera | documentos | sistema
	Estado     string `json:"estado"`     // ok | enviando | error | info | alerta
	Comando    string `json:"comando"`    // Ej: "FACTURA B", "ETIQUETA EPL2 (x4)", "PAGARE A4"
	Destino    string `json:"destino"`    // Ej: "IP 192.168.0.199:80" o "Windows: ZDesigner TLP 2844"
	Mensaje    string `json:"mensaje"`    // Resumen legible
	Detalle    string `json:"detalle"`    // Payload / XML / EPL2 / ZPL / Respuesta completa
	DuracionMs int64  `json:"duracion_ms,omitempty"`
}

type MonitorLogger struct {
	seq         atomic.Int64
	mu          sync.RWMutex
	eventos     []EventoLog
	maxEventos  int
	subscribers map[chan EventoLog]struct{}
}

var (
	monitorLog = &MonitorLogger{
		eventos:     make([]EventoLog, 0, 500),
		maxEventos:  500,
		subscribers: make(map[chan EventoLog]struct{}),
	}
	// Canal asíncrono para stdout: aunque el usuario pause o escriba en la ventana CMD de Windows,
	// registrarLog() NUNCA bloquea las peticiones HTTP ni los envíos a impresoras.
	stdoutCh = make(chan string, 256)
)

func init() {
	go func() {
		for line := range stdoutCh {
			_, _ = fmt.Print(line)
		}
	}()
}

func registrarLog(canal, estado, comando, destino, mensaje, detalle string, duracionMs int64) EventoLog {
	ev := EventoLog{
		ID:         monitorLog.seq.Add(1),
		Timestamp:  time.Now().Format("15:04:05.000"),
		Canal:      canal,
		Estado:     estado,
		Comando:    comando,
		Destino:    destino,
		Mensaje:    mensaje,
		Detalle:    detalle,
		DuracionMs: duracionMs,
	}

	monitorLog.mu.Lock()
	if len(monitorLog.eventos) >= monitorLog.maxEventos {
		monitorLog.eventos = monitorLog.eventos[1:]
	}
	monitorLog.eventos = append(monitorLog.eventos, ev)
	subs := make([]chan EventoLog, 0, len(monitorLog.subscribers))
	for ch := range monitorLog.subscribers {
		subs = append(subs, ch)
	}
	monitorLog.mu.Unlock()

	// Notificar sin bloquear
	for _, ch := range subs {
		select {
		case ch <- ev:
		default:
		}
	}

	// Espejo no-bloqueante en consola stdout (ASCII puro para compatibilidad total con CMD de Windows 7–11)
	icono := "[INFO]"
	switch estado {
	case "ok":
		icono = "[OK]"
	case "error":
		icono = "[ERR]"
	case "enviando":
		icono = "[...]"
	case "alerta":
		icono = "[WARN]"
	}
	var line string
	if duracionMs > 0 {
		line = fmt.Sprintf("[%s] %s [%s] %s -> %s | %s (%dms)\n", ev.Timestamp, icono, canal, comando, destino, mensaje, duracionMs)
	} else {
		line = fmt.Sprintf("[%s] %s [%s] %s -> %s | %s\n", ev.Timestamp, icono, canal, comando, destino, mensaje)
	}
	select {
	case stdoutCh <- line:
	default:
	}

	return ev
}

func obtenerLogs() []EventoLog {
	monitorLog.mu.RLock()
	defer monitorLog.mu.RUnlock()
	copia := make([]EventoLog, len(monitorLog.eventos))
	copy(copia, monitorLog.eventos)
	return copia
}

func limpiarLogs() {
	monitorLog.mu.Lock()
	monitorLog.eventos = monitorLog.eventos[:0]
	monitorLog.mu.Unlock()
	registrarLog("sistema", "info", "LIMPIAR", "Consola", "Historial de consola limpiado por el operador.", "", 0)
}

func handleLogs(w http.ResponseWriter, r *http.Request) {
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	_ = json.NewEncoder(w).Encode(map[string]interface{}{
		"exito":   true,
		"eventos": obtenerLogs(),
	})
}

func handleLogsClear(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		w.WriteHeader(http.StatusMethodNotAllowed)
		return
	}
	limpiarLogs()
	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	_ = json.NewEncoder(w).Encode(map[string]interface{}{"exito": true})
}

func handleLogsStream(w http.ResponseWriter, r *http.Request) {
	flusher, ok := w.(http.Flusher)
	if !ok {
		http.Error(w, "Streaming no soportado", http.StatusInternalServerError)
		return
	}

	w.Header().Set("Content-Type", "text/event-stream")
	w.Header().Set("Cache-Control", "no-cache")
	w.Header().Set("Connection", "keep-alive")

	ch := make(chan EventoLog, 64)
	monitorLog.mu.Lock()
	monitorLog.subscribers[ch] = struct{}{}
	monitorLog.mu.Unlock()

	defer func() {
		monitorLog.mu.Lock()
		delete(monitorLog.subscribers, ch)
		monitorLog.mu.Unlock()
	}()

	// Enviar ping inicial
	fmt.Fprintf(w, "event: ping\ndata: ok\n\n")
	flusher.Flush()

	ctx := r.Context()
	ticker := time.NewTicker(20 * time.Second)
	defer ticker.Stop()

	for {
		select {
		case <-ctx.Done():
			return
		case ev := <-ch:
			data, _ := json.Marshal(ev)
			fmt.Fprintf(w, "data: %s\n\n", data)
			flusher.Flush()
		case <-ticker.C:
			fmt.Fprintf(w, ": keepalive\n\n")
			flusher.Flush()
		}
	}
}
