package main

import (
	"bytes"
	"fmt"
	"strings"
)

// PayloadTicket representa los datos de un ticket térmico (factura digital ARCA, recibo o cierre Z)
type PayloadTicket struct {
	Titulo         string        `json:"titulo"`
	Subtitulo      string        `json:"subtitulo,omitempty"`
	Empresa        string        `json:"empresa,omitempty"`
	Cuit           string        `json:"cuit,omitempty"`
	Domicilio      string        `json:"domicilio,omitempty"`
	Comprobante    string        `json:"comprobante,omitempty"`
	Fecha          string        `json:"fecha,omitempty"`
	Cliente        string        `json:"cliente,omitempty"`
	ClienteDoc     string        `json:"cliente_doc,omitempty"`
	Items          []ItemFactura `json:"items,omitempty"`
	Lineas         []string      `json:"lineas,omitempty"` // Líneas libres (para recibos / cierre Z)
	Subtotal       float64       `json:"subtotal,omitempty"`
	Descuento      float64       `json:"descuento,omitempty"`
	Total          float64       `json:"total,omitempty"`
	MedioPago      string        `json:"medio_pago,omitempty"`
	CAE            string        `json:"cae,omitempty"`
	CAEVencimiento string        `json:"cae_vencimiento,omitempty"`
	QR             string        `json:"qr,omitempty"`
	LeyendaFiscal  string        `json:"leyenda_fiscal,omitempty"`
	Pie            string        `json:"pie,omitempty"`
	HTML           string        `json:"html,omitempty"` // Si modo_impresion = pdf_silencioso
	URL            string        `json:"url,omitempty"`
	Impresora      string        `json:"impresora,omitempty"`
}

func limpiarEscPos(s string) string {
	r := strings.NewReplacer(
		"á", "a", "é", "e", "í", "i", "ó", "o", "ú", "u",
		"Á", "A", "É", "E", "Í", "I", "Ó", "O", "Ú", "U",
		"ñ", "n", "Ñ", "N", "ü", "u", "Ü", "U", "°", " ",
	)
	return r.Replace(s)
}

func lineaColumnas(izq, der string, ancho int) string {
	izq = limpiarEscPos(izq)
	der = limpiarEscPos(der)
	espacios := ancho - len(izq) - len(der)
	if espacios < 1 {
		maxIzq := ancho - len(der) - 1
		if maxIzq < 4 {
			return izq + " " + der
		}
		if len(izq) > maxIzq {
			izq = izq[:maxIzq]
		}
		espacios = 1
	}
	return izq + strings.Repeat(" ", espacios) + der
}

func escribirQREscPos(buf *bytes.Buffer, contenido string) {
	data := []byte(contenido)
	if len(data) == 0 {
		return
	}
	// Modelo 2
	buf.Write([]byte{0x1D, 0x28, 0x6B, 0x04, 0x00, 0x31, 0x41, 0x32, 0x00})
	// Tamaño de módulo (4)
	buf.Write([]byte{0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x43, 0x04})
	// Nivel de corrección L (48)
	buf.Write([]byte{0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x45, 0x30})
	// Almacenar datos
	storeLen := len(data) + 3
	pL := byte(storeLen % 256)
	pH := byte(storeLen / 256)
	buf.Write([]byte{0x1D, 0x28, 0x6B, pL, pH, 0x31, 0x50, 0x30})
	buf.Write(data)
	// Imprimir QR
	buf.Write([]byte{0x1D, 0x28, 0x6B, 0x03, 0x00, 0x31, 0x51, 0x30})
}

func generarTramaEscPos(canal CanalConfig, req PayloadTicket) []byte {
	anchoMM := propInt(canal.Propiedades, "ancho_mm", 80)
	cols := propInt(canal.Propiedades, "caracteres_linea", 48)
	if anchoMM <= 58 && cols > 32 {
		cols = 32
	}
	if cols < 24 {
		cols = 32
	}
	sep := strings.Repeat("-", cols)
	sepDoble := strings.Repeat("=", cols)

	var buf bytes.Buffer
	// ESC @ (Inicializar impresora)
	buf.Write([]byte{0x1B, 0x40})

	// Centrado + Negrita + Doble alto
	buf.Write([]byte{0x1B, 0x61, 0x01})
	buf.Write([]byte{0x1B, 0x45, 0x01})
	buf.Write([]byte{0x1D, 0x21, 0x01})
	empresa := req.Empresa
	if empresa == "" {
		empresa = "TIENDAS LA MARINA"
	}
	buf.WriteString(limpiarEscPos(empresa) + "\n")
	buf.Write([]byte{0x1D, 0x21, 0x00})
	buf.Write([]byte{0x1B, 0x45, 0x00})

	if req.Cuit != "" {
		buf.WriteString("CUIT: " + limpiarEscPos(req.Cuit) + "\n")
	}
	if req.Domicilio != "" {
		buf.WriteString(limpiarEscPos(req.Domicilio) + "\n")
	}
	buf.WriteString(sepDoble + "\n")

	if req.Titulo != "" {
		buf.Write([]byte{0x1B, 0x45, 0x01})
		buf.WriteString(limpiarEscPos(req.Titulo) + "\n")
		buf.Write([]byte{0x1B, 0x45, 0x00})
	}
	if req.Comprobante != "" {
		buf.WriteString("Nro: " + limpiarEscPos(req.Comprobante) + "\n")
	}
	if req.Fecha != "" {
		buf.WriteString("Fecha: " + limpiarEscPos(req.Fecha) + "\n")
	}

	// Alineado izquierda
	buf.Write([]byte{0x1B, 0x61, 0x00})
	buf.WriteString(sep + "\n")

	if req.Cliente != "" {
		buf.WriteString("Cliente: " + limpiarEscPos(req.Cliente) + "\n")
		if req.ClienteDoc != "" {
			buf.WriteString("Doc: " + limpiarEscPos(req.ClienteDoc) + "\n")
		}
		buf.WriteString(sep + "\n")
	}

	// Líneas libres (si es recibo / cierre Z / prueba)
	for _, l := range req.Lineas {
		buf.WriteString(limpiarEscPos(l) + "\n")
	}

	// Ítems
	if len(req.Items) > 0 {
		for _, it := range req.Items {
			desc := limpiarEscPos(it.Descripcion)
			if len(desc) > cols {
				desc = desc[:cols]
			}
			buf.WriteString(desc + "\n")
			izq := fmt.Sprintf("  %.2f x $%.2f", it.Cantidad, it.PrecioUnit)
			der := fmt.Sprintf("$%.2f", it.Cantidad*it.PrecioUnit)
			buf.WriteString(lineaColumnas(izq, der, cols) + "\n")
		}
		buf.WriteString(sep + "\n")
	}

	if req.Subtotal > 0 && req.Descuento > 0 {
		buf.WriteString(lineaColumnas("Subtotal:", fmt.Sprintf("$%.2f", req.Subtotal), cols) + "\n")
		buf.WriteString(lineaColumnas("Descuento:", fmt.Sprintf("-$%.2f", req.Descuento), cols) + "\n")
	}
	if req.Total > 0 {
		buf.Write([]byte{0x1B, 0x45, 0x01})
		buf.Write([]byte{0x1D, 0x21, 0x01})
		buf.WriteString(lineaColumnas("TOTAL:", fmt.Sprintf("$%.2f", req.Total), cols) + "\n")
		buf.Write([]byte{0x1D, 0x21, 0x00})
		buf.Write([]byte{0x1B, 0x45, 0x00})
	}
	if req.MedioPago != "" {
		buf.WriteString("Pago: " + limpiarEscPos(req.MedioPago) + "\n")
	}
	if req.LeyendaFiscal != "" {
		buf.WriteString(sep + "\n")
		buf.WriteString(limpiarEscPos(req.LeyendaFiscal) + "\n")
	}
	if req.CAE != "" {
		buf.WriteString(sep + "\n")
		buf.WriteString("CAE: " + limpiarEscPos(req.CAE) + "\n")
		if req.CAEVencimiento != "" {
			buf.WriteString("Vto CAE: " + limpiarEscPos(req.CAEVencimiento) + "\n")
		}
	}

	if req.QR != "" && propBool(canal.Propiedades, "imprimir_qr", true) {
		buf.Write([]byte{0x1B, 0x61, 0x01})
		buf.WriteString("\n")
		escribirQREscPos(&buf, req.QR)
		buf.WriteString("\n")
	}

	if req.Pie != "" {
		buf.Write([]byte{0x1B, 0x61, 0x01})
		buf.WriteString(sep + "\n")
		buf.WriteString(limpiarEscPos(req.Pie) + "\n")
	}

	avance := propInt(canal.Propiedades, "lineas_avance_fin", 4)
	if avance < 1 {
		avance = 3
	}
	buf.WriteString(strings.Repeat("\n", avance))

	if propBool(canal.Propiedades, "abrir_cajon", false) {
		// ESC p 0 25 250
		buf.Write([]byte{0x1B, 0x70, 0x00, 0x19, 0xFA})
	}
	if propBool(canal.Propiedades, "cortar_papel", true) {
		// GS V 66 0 (Corte parcial con avance)
		buf.Write([]byte{0x1D, 0x56, 0x42, 0x00})
	}

	return buf.Bytes()
}
