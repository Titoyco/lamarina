package main

import (
	"fmt"
	"math"
	"strings"
)

// EtiquetaItem representa un artículo a imprimir en la Zebra TLP 2844 / GC420t
type EtiquetaItem struct {
	Codigo        string  `json:"codigo"`
	CodigoBarras  string  `json:"codigo_barras"`
	Descripcion   string  `json:"descripcion"`
	Precio        float64 `json:"precio"`
	PrecioTexto   string  `json:"precio_texto,omitempty"`
	Talle         string  `json:"talle,omitempty"`
	Sucursal      string  `json:"sucursal,omitempty"`
	Cantidad      int     `json:"cantidad"`
	MostrarPrecio *bool   `json:"mostrar_precio,omitempty"`
}

// PayloadEtiquetas es el JSON que envía Laravel al endpoint POST /imprimir/etiqueta
type PayloadEtiquetas struct {
	Items         []EtiquetaItem `json:"items"`
	Lenguaje      string         `json:"lenguaje,omitempty"`       // "EPL2" | "ZPL" (opcional, sobrescribe config)
	Cabecera      string         `json:"cabecera,omitempty"`       // Ej: "LA MARINA"
	MostrarPrecio *bool          `json:"mostrar_precio,omitempty"` // Sobrescribe config si se envía
	Impresora     string         `json:"impresora,omitempty"`      // Opcional override de impresora Windows
	RawDirecto    string         `json:"raw_directo,omitempty"`    // Si se quiere mandar EPL2/ZPL crudo
}

func limpiarASCIIEtiqueta(s string, maxLen int) string {
	r := strings.NewReplacer(
		"á", "a", "é", "e", "í", "i", "ó", "o", "ú", "u",
		"Á", "A", "É", "E", "Í", "I", "Ó", "O", "Ú", "U",
		"ñ", "n", "Ñ", "N", "ü", "u", "Ü", "U",
		"°", " ", "\"", "'", "\\", "/", "^", " ", "~", " ",
	)
	out := strings.TrimSpace(r.Replace(s))
	var b strings.Builder
	for _, ch := range out {
		if ch >= 32 && ch <= 126 {
			b.WriteRune(ch)
		} else {
			b.WriteByte(' ')
		}
	}
	res := strings.TrimSpace(b.String())
	if maxLen > 0 && len(res) > maxLen {
		return strings.TrimSpace(res[:maxLen])
	}
	return res
}

func formatearPrecioAR(v float64) string {
	// Formato $ 12.500 (sin centavos si es entero, o con 2 decimales si tiene)
	entero := math.Abs(v-math.Round(v)) < 0.005
	var raw string
	if entero {
		raw = fmt.Sprintf("%.0f", math.Round(v))
	} else {
		raw = fmt.Sprintf("%.2f", v)
	}
	partes := strings.Split(raw, ".")
	intPart := partes[0]
	var conPuntos strings.Builder
	n := len(intPart)
	for i, ch := range intPart {
		if i > 0 && (n-i)%3 == 0 {
			conPuntos.WriteByte('.')
		}
		conPuntos.WriteRune(ch)
	}
	if len(partes) == 2 {
		return "$" + conPuntos.String() + "," + partes[1]
	}
	return "$" + conPuntos.String()
}

func partirDosLineas(texto string, maxPorLinea int) (string, string) {
	texto = strings.TrimSpace(texto)
	if len(texto) <= maxPorLinea {
		return texto, ""
	}
	corte := strings.LastIndex(texto[:maxPorLinea], " ")
	if corte < maxPorLinea/2 {
		corte = maxPorLinea
	}
	l1 := strings.TrimSpace(texto[:corte])
	l2 := strings.TrimSpace(texto[corte:])
	if len(l2) > maxPorLinea {
		l2 = strings.TrimSpace(l2[:maxPorLinea])
	}
	return l1, l2
}

func estimarAnchoCode128Dots(codigo string, narrow int) int {
	soloDigitos := len(codigo) >= 4
	for _, ch := range codigo {
		if ch < '0' || ch > '9' {
			soloDigitos = false
			break
		}
	}
	var simbolosDatos int
	if soloDigitos {
		// Code 128C codifica pares de dígitos (2 dígitos por símbolo de 11 módulos)
		simbolosDatos = len(codigo)/2 + (len(codigo) % 2)
		if len(codigo)%2 == 1 {
			simbolosDatos++ // cambio a Code B para el dígito impar final
		}
	} else {
		simbolosDatos = len(codigo)
	}
	// Start (11) + datos (11 c/u) + checksum (11) + stop (13)
	modulos := 35 + (simbolosDatos * 11)
	return modulos * narrow
}

// generarTramaZebra arma la secuencia EPL2 (TLP 2844 / GC420t) o ZPL II (GC420t / TLP 2844-Z)
func generarTramaZebra(canal CanalConfig, req PayloadEtiquetas) (string, string, int) {
	if strings.TrimSpace(req.RawDirecto) != "" {
		return req.RawDirecto, "RAW", 1
	}

	lenguaje := strings.ToUpper(strings.TrimSpace(req.Lenguaje))
	if lenguaje == "" {
		lenguaje = strings.ToUpper(propString(canal.Propiedades, "lenguaje", "EPL2"))
	}
	if lenguaje != "ZPL" && lenguaje != "ZPL2" {
		lenguaje = "EPL2"
	} else {
		lenguaje = "ZPL"
	}

	dpi := propFloat(canal.Propiedades, "dpi", 203)
	dotsPorMM := dpi / 25.4 // 203 dpi ≈ 8 dots/mm
	anchoMM := propFloat(canal.Propiedades, "ancho_mm", 50.0)
	altoMM := propFloat(canal.Propiedades, "alto_mm", 25.0)
	gapMM := propFloat(canal.Propiedades, "gap_mm", 3.0)
	margenIzqMM := propFloat(canal.Propiedades, "margen_izq_mm", 4.0)
	margenDerMM := propFloat(canal.Propiedades, "margen_der_mm", 2.0)
	oscuridad := propInt(canal.Propiedades, "oscuridad", 10)
	velocidad := propInt(canal.Propiedades, "velocidad", 3)
	offsetX := propInt(canal.Propiedades, "offset_x", 0)
	offsetY := propInt(canal.Propiedades, "offset_y", 0)
	cabecera := limpiarASCIIEtiqueta(req.Cabecera, 24)
	if cabecera == "" {
		cabecera = limpiarASCIIEtiqueta(propString(canal.Propiedades, "cabecera", "LA MARINA"), 24)
	}
	mostrarPrecioDef := propBool(canal.Propiedades, "mostrar_precio", true)
	if req.MostrarPrecio != nil {
		mostrarPrecioDef = *req.MostrarPrecio
	}

	anchoDots := int(math.Round(anchoMM * dotsPorMM))
	altoDots := int(math.Round(altoMM * dotsPorMM))
	gapDots := int(math.Round(gapMM * dotsPorMM))
	margenIzqDots := int(math.Round(margenIzqMM * dotsPorMM))
	margenDerDots := int(math.Round(margenDerMM * dotsPorMM))
	if margenIzqDots < 0 {
		margenIzqDots = 0
	}
	if margenDerDots < 0 {
		margenDerDots = 0
	}

	if oscuridad < 0 {
		oscuridad = 8
	}
	if velocidad < 1 {
		velocidad = 3
	}

	var sb strings.Builder
	totalEtiquetas := 0

	for _, it := range req.Items {
		cant := it.Cantidad
		if cant <= 0 {
			cant = 1
		}
		totalEtiquetas += cant

		codigoBarra := limpiarASCIIEtiqueta(it.CodigoBarras, 30)
		if codigoBarra == "" {
			codigoBarra = limpiarASCIIEtiqueta(it.Codigo, 30)
		}
		if codigoBarra == "" {
			codigoBarra = "000000"
		}
		desc := limpiarASCIIEtiqueta(it.Descripcion, 52)
		if it.Talle != "" {
			desc = limpiarASCIIEtiqueta(desc+" T:"+it.Talle, 52)
		}
		l1, l2 := partirDosLineas(desc, 26)

		mostrarPrecio := mostrarPrecioDef
		if it.MostrarPrecio != nil {
			mostrarPrecio = *it.MostrarPrecio
		}
		precioStr := strings.TrimSpace(it.PrecioTexto)
		if precioStr == "" && it.Precio > 0 {
			precioStr = formatearPrecioAR(it.Precio)
		}
		precioStr = limpiarASCIIEtiqueta(precioStr, 16)

		x0 := margenIzqDots + offsetX
		if x0 < 0 {
			x0 = 0
		}
		xRight := anchoDots - margenDerDots + offsetX
		if xRight > anchoDots {
			xRight = anchoDots
		}
		anchoUtil := xRight - x0
		if anchoUtil < 160 {
			anchoUtil = 160
		}
		y0 := 4 + offsetY
		if y0 < 0 {
			y0 = 0
		}

		if lenguaje == "EPL2" {
			// EPL2 nativo para Zebra TLP 2844 y Zebra GC420t (203 DPI, 50x25mm ≈ 400x200 dots)
			if oscuridad > 15 {
				oscuridad = 15
			}

			sb.WriteString("\r\nN\r\n")
			sb.WriteString(fmt.Sprintf("q%d\r\n", anchoDots))
			sb.WriteString(fmt.Sprintf("Q%d,%d\r\n", altoDots, gapDots))
			sb.WriteString(fmt.Sprintf("D%d\r\n", oscuridad))
			sb.WriteString(fmt.Sprintf("S%d\r\n", velocidad))
			sb.WriteString("ZT\r\n")

			// Fila superior: Cabecera tienda a la izquierda + precio destacado alineado al margen derecho
			sb.WriteString(fmt.Sprintf("A%d,%d,0,2,1,1,N,\"%s\"\r\n", x0, y0, cabecera))
			if mostrarPrecio && precioStr != "" {
				px := xRight - (len(precioStr) * 14)
				if px < x0+125 {
					px = x0 + 125
				}
				py := y0 - 2
				if py < 0 {
					py = 0
				}
				sb.WriteString(fmt.Sprintf("A%d,%d,0,3,1,1,N,\"%s\"\r\n", px, py, precioStr))
			}

			// Descripción (1 o 2 líneas compactas)
			sb.WriteString(fmt.Sprintf("A%d,%d,0,2,1,1,N,\"%s\"\r\n", x0, y0+22, l1))
			barY := y0 + 44
			barH := altoDots - (barY + 46)
			if l2 != "" {
				sb.WriteString(fmt.Sprintf("A%d,%d,0,1,1,1,N,\"%s\"\r\n", x0, y0+41, l2))
				barY = y0 + 57
				barH = altoDots - (barY + 44)
			}
			if barH < 42 {
				barH = 42
			}
			if barH > 64 {
				barH = 64
			}

			// Código de barras Code 128 auto centrado horizontalmente dentro del área útil
			narrow := 2
			if estimarAnchoCode128Dots(codigoBarra, 2) > anchoUtil {
				narrow = 1
			}
			barAncho := estimarAnchoCode128Dots(codigoBarra, narrow)
			barX := x0 + (anchoUtil-barAncho)/2
			if barX < x0 {
				barX = x0
			}
			sb.WriteString(fmt.Sprintf("B%d,%d,0,1,%d,4,%d,B,\"%s\"\r\n", barX, barY, narrow, barH, codigoBarra))
			sb.WriteString(fmt.Sprintf("P%d\r\n", cant))
		} else {
			// ZPL II para Zebra GC420t / TLP 2844-Z
			sb.WriteString("^XA\r\n")
			sb.WriteString(fmt.Sprintf("^PW%d\r\n", anchoDots))
			sb.WriteString(fmt.Sprintf("^LL%d\r\n", altoDots))
			sb.WriteString(fmt.Sprintf("^MD%d\r\n", oscuridad))
			sb.WriteString(fmt.Sprintf("^PR%d\r\n", velocidad))
			sb.WriteString("^CI28\r\n")

			// Cabecera + Precio
			sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,20,20^FD%s^FS\r\n", x0, y0, cabecera))
			if mostrarPrecio && precioStr != "" {
				py := y0 - 2
				if py < 0 {
					py = 0
				}
				sb.WriteString(fmt.Sprintf("^FO%d,%d^FB%d,1,0,R^A0N,26,26^FD%s^FS\r\n", x0, py, anchoUtil, precioStr))
			}

			// Descripción
			sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,19,18^FD%s^FS\r\n", x0, y0+22, l1))
			barY := y0 + 44
			barH := altoDots - (barY + 46)
			if l2 != "" {
				sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,17,16^FD%s^FS\r\n", x0, y0+41, l2))
				barY = y0 + 57
				barH = altoDots - (barY + 44)
			}
			if barH < 42 {
				barH = 42
			}
			if barH > 64 {
				barH = 64
			}
			modW := 2
			if estimarAnchoCode128Dots(codigoBarra, 2) > anchoUtil {
				modW = 1
			}
			barAncho := estimarAnchoCode128Dots(codigoBarra, modW)
			barX := x0 + (anchoUtil-barAncho)/2
			if barX < x0 {
				barX = x0
			}
			sb.WriteString(fmt.Sprintf("^BY%d,2,%d\r\n", modW, barH))
			sb.WriteString(fmt.Sprintf("^FO%d,%d^BCN,%d,Y,N,N^FD%s^FS\r\n", barX, barY, barH, codigoBarra))
			sb.WriteString(fmt.Sprintf("^PQ%d,0,1,Y\r\n", cant))
			sb.WriteString("^XZ\r\n")
		}
	}

	return sb.String(), lenguaje, totalEtiquetas
}
