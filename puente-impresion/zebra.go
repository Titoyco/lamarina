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

func estimarAnchoCode39Dots(codigo string, narrow, wide int) int {
	// En Code 39 cada carácter (+ los 2 '*' de inicio y fin) ocupa: 6*narrow + 3*wide + 1*narrow (gap)
	chars := len(codigo) + 2
	return chars*(7*narrow+3*wide) - narrow
}

func sanitizarCode39(s string) string {
	s = strings.ToUpper(strings.TrimSpace(s))
	var b strings.Builder
	for _, ch := range s {
		if (ch >= '0' && ch <= '9') || (ch >= 'A' && ch <= 'Z') || ch == '-' || ch == '.' || ch == ' ' || ch == '$' || ch == '/' || ch == '+' || ch == '%' {
			b.WriteRune(ch)
		}
	}
	res := strings.TrimSpace(b.String())
	if res == "" {
		return "000000"
	}
	return res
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

	tipoBarcode := strings.ToUpper(strings.TrimSpace(propString(canal.Propiedades, "tipo_barcode", "CODE39")))
	if tipoBarcode != "CODE128" {
		tipoBarcode = "CODE39"
	}

	dpi := propFloat(canal.Propiedades, "dpi", 203)
	dotsPorMM := dpi / 25.4 // 203 dpi ≈ 8 dots/mm
	anchoMM := propFloat(canal.Propiedades, "ancho_mm", 50.0)
	altoMM := propFloat(canal.Propiedades, "alto_mm", 23.5)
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
	// Resguardo estricto anti-etiqueta-blanca: en EPL2, si Q se acerca al largo físico del sticker (25mm = 200 dots),
	// el avance de cabezal + margen físico se pasa del sensor de gap y salta 1 etiqueta en blanco entre cada copia.
	// Tope máximo Q=178 dots (~22.2mm) para etiquetas estándar de 23-25.5mm para garantizar detección del gap SIEMPRE.
	qAltoDots := altoDots
	if altoMM >= 22.5 && altoMM <= 26.0 && qAltoDots > 178 {
		qAltoDots = 178
	} else if altoMM > 26.0 {
		qAltoDots -= 12
	}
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
		if tipoBarcode == "CODE39" {
			codigoBarra = sanitizarCode39(codigoBarra)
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
		y0 := 2 + offsetY
		if y0 < 0 {
			y0 = 0
		}

		if lenguaje == "EPL2" {
			// EPL2 nativo para Zebra TLP 2844 y Zebra GC420t (203 DPI, 50x25mm)
			if oscuridad > 15 {
				oscuridad = 15
			}

			sb.WriteString("\r\nN\r\n")
			sb.WriteString(fmt.Sprintf("q%d\r\n", anchoDots))
			sb.WriteString(fmt.Sprintf("Q%d,%d\r\n", qAltoDots, gapDots))
			sb.WriteString(fmt.Sprintf("D%d\r\n", oscuridad))
			sb.WriteString(fmt.Sprintf("S%d\r\n", velocidad))
			sb.WriteString("ZT\r\n")

			// Fila superior: Cabecera a la izquierda + Precio GRANDE recuadrado a la derecha (altura compacta 44 dots)
			palabrasCab := strings.Fields(cabecera)
			if len(palabrasCab) >= 2 && mostrarPrecio && precioStr != "" {
				sb.WriteString(fmt.Sprintf("A%d,%d,0,3,1,1,N,\"%s\"\r\n", x0, y0+1, palabrasCab[0]))
				sb.WriteString(fmt.Sprintf("A%d,%d,0,3,1,1,N,\"%s\"\r\n", x0, y0+22, strings.Join(palabrasCab[1:], " ")))
			} else {
				sb.WriteString(fmt.Sprintf("A%d,%d,0,3,1,1,N,\"%s\"\r\n", x0, y0+11, cabecera))
			}

			if mostrarPrecio && precioStr != "" {
				boxX1 := x0 + 96
				boxX2 := xRight
				boxW := boxX2 - boxX1
				if boxW < 150 {
					boxX1 = xRight - 150
					if boxX1 < x0+70 {
						boxX1 = x0 + 70
					}
					boxW = boxX2 - boxX1
				}
				boxY1 := y0
				boxY2 := y0 + 44
				sb.WriteString(fmt.Sprintf("X%d,%d,2,%d,%d\r\n", boxX1, boxY1, boxX2, boxY2))

				innerW := boxW - 10
				fontID := 3
				hMult := 2
				vMult := 2
				charPitch := 28 // Font 3 (12+2)*2 = 28 dots/char, 40 dots alto
				if len(precioStr)*charPitch > innerW {
					fontID = 2
					hMult = 2
					vMult = 2
					charPitch = 24 // Font 2 (10+2)*2 = 24 dots/char, 32 dots alto
				}
				if len(precioStr)*charPitch > innerW {
					fontID = 4
					hMult = 1
					vMult = 2
					charPitch = 16
				}
				if len(precioStr)*charPitch > innerW {
					fontID = 3
					hMult = 1
					vMult = 2
					charPitch = 14
				}
				textoW := len(precioStr) * charPitch
				px := boxX1 + (boxW-textoW)/2 + 2
				if px < boxX1+4 {
					px = boxX1 + 4
				}
				py := boxY1 + 3
				if fontID == 2 && vMult == 2 {
					py = boxY1 + 7
				} else if fontID == 4 && vMult == 2 {
					py = boxY1 + 1
				}
				sb.WriteString(fmt.Sprintf("A%d,%d,0,%d,%d,%d,N,\"%s\"\r\n", px, py, fontID, hMult, vMult, precioStr))
			}

			// Descripción compacta (1 o 2 líneas) dejando siempre margen seguro (~4mm) antes del gap inferior
			sb.WriteString(fmt.Sprintf("A%d,%d,0,2,1,1,N,\"%s\"\r\n", x0, y0+47, l1))
			barY := y0 + 64
			barH := 58
			if l2 != "" {
				sb.WriteString(fmt.Sprintf("A%d,%d,0,1,1,1,N,\"%s\"\r\n", x0, y0+62, l2))
				barY = y0 + 75
				barH = 50
			}
			// Garantizar que barras + pie Font 2 (16 dots) queden al menos 28 dots por encima de qAltoDots (CERO etiquetas en blanco)
			maxBarH := qAltoDots - (barY + 32)
			if maxBarH < 38 {
				maxBarH = 38
			}
			if barH > maxBarH {
				barH = maxBarH
			}

			centerX := (x0 + xRight) / 2
			anchoMaxBarra := anchoDots - 24 // permite aprovechar todo el ancho del sticker (~47mm) dejando zona muda a ambos lados

			if tipoBarcode == "CODE39" {
				// Code 39 clásico (*CODIGO*) — prioriza barras gruesas (2:4 = doble grosor) para máxima legibilidad en lectores viejos
				narrow := 2
				wide := 4
				if estimarAnchoCode39Dots(codigoBarra, narrow, wide) > anchoMaxBarra {
					narrow = 1
					wide = 3 // relación 3:1 óptima si el código es muy largo (>12 caracteres)
				}
				if estimarAnchoCode39Dots(codigoBarra, narrow, wide) > anchoMaxBarra {
					narrow = 1
					wide = 2
				}
				barAncho := estimarAnchoCode39Dots(codigoBarra, narrow, wide)
				barX := centerX - barAncho/2
				if barX < 12+offsetX {
					barX = 12 + offsetX
				}
				if barX < 0 {
					barX = 0
				}
				// '3' = Code 39 estándar (EPL2 agrega los * start/stop automáticamente en las barras), 'N' sin texto nativo
				sb.WriteString(fmt.Sprintf("B%d,%d,0,3,%d,%d,%d,N,\"%s\"\r\n", barX, barY, narrow, wide, barH, codigoBarra))
				// Texto legible centrado con asteriscos (* 0990LMA34567 *) en Font 2 (16 dots alto -> margen seguro antes del gap)
				textoPie := "* " + codigoBarra + " *"
				pieFont := 2
				piePitch := 12 // Font 2 = 10+2 dots/char
				pieW := len(textoPie) * piePitch
				pieX := centerX - pieW/2
				if pieX < x0 {
					pieX = x0
				}
				sb.WriteString(fmt.Sprintf("A%d,%d,0,%d,1,1,N,\"%s\"\r\n", pieX, barY+barH+3, pieFont, textoPie))
			} else {
				// Code 128 auto centrado
				narrow := 3
				if estimarAnchoCode128Dots(codigoBarra, 3) > anchoMaxBarra {
					narrow = 2
				}
				if estimarAnchoCode128Dots(codigoBarra, narrow) > anchoMaxBarra {
					narrow = 1
				}
				wide := narrow * 2
				barAncho := estimarAnchoCode128Dots(codigoBarra, narrow)
				barX := centerX - barAncho/2
				if barX < x0 {
					barX = x0
				}
				sb.WriteString(fmt.Sprintf("B%d,%d,0,1,%d,%d,%d,B,\"%s\"\r\n", barX, barY, narrow, wide, barH, codigoBarra))
			}

			// Impresión nativa múltiple de Zebra (P5 imprime 5 etiquetas continuas en un solo trabajo)
			sb.WriteString(fmt.Sprintf("P%d\r\n", cant))
		} else {
			// ZPL II para Zebra GC420t / TLP 2844-Z
			sb.WriteString("^XA\r\n")
			sb.WriteString(fmt.Sprintf("^PW%d\r\n", anchoDots))
			sb.WriteString(fmt.Sprintf("^LL%d\r\n", qAltoDots))
			sb.WriteString(fmt.Sprintf("^MD%d\r\n", oscuridad))
			sb.WriteString(fmt.Sprintf("^PR%d\r\n", velocidad))
			sb.WriteString("^CI28\r\n")

			// Cabecera + Precio GRANDE recuadrado
			palabrasCab := strings.Fields(cabecera)
			if len(palabrasCab) >= 2 && mostrarPrecio && precioStr != "" {
				sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,20,20^FD%s^FS\r\n", x0, y0+1, palabrasCab[0]))
				sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,20,20^FD%s^FS\r\n", x0, y0+22, strings.Join(palabrasCab[1:], " ")))
			} else {
				sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,20,20^FD%s^FS\r\n", x0, y0+11, cabecera))
			}
			if mostrarPrecio && precioStr != "" {
				boxX1 := x0 + 96
				boxW := xRight - boxX1
				if boxW < 150 {
					boxX1 = xRight - 150
					boxW = 150
				}
				fontW := 34
				if len(precioStr) >= 9 {
					fontW = 24
				}
				sb.WriteString(fmt.Sprintf("^FO%d,%d^GB%d,44,2,B,6^FS\r\n", boxX1, y0, boxW))
				sb.WriteString(fmt.Sprintf("^FO%d,%d^FB%d,1,0,C^A0N,38,%d^FD%s^FS\r\n", boxX1, y0+5, boxW, fontW, precioStr))
			}

			// Descripción
			sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,18,17^FD%s^FS\r\n", x0, y0+47, l1))
			barY := y0 + 64
			barH := 58
			if l2 != "" {
				sb.WriteString(fmt.Sprintf("^FO%d,%d^A0N,16,15^FD%s^FS\r\n", x0, y0+62, l2))
				barY = y0 + 75
				barH = 50
			}
			maxBarH := qAltoDots - (barY + 32)
			if maxBarH < 38 {
				maxBarH = 38
			}
			if barH > maxBarH {
				barH = maxBarH
			}

			centerX := (x0 + xRight) / 2
			anchoMaxBarra := anchoDots - 24

			if tipoBarcode == "CODE39" {
				modW := 2
				ratio := 2
				if estimarAnchoCode39Dots(codigoBarra, 2, 4) > anchoMaxBarra {
					modW = 1
					ratio = 3
				}
				barAncho := estimarAnchoCode39Dots(codigoBarra, modW, modW*ratio)
				barX := centerX - barAncho/2
				if barX < 12+offsetX {
					barX = 12 + offsetX
				}
				if barX < 0 {
					barX = 0
				}
				sb.WriteString(fmt.Sprintf("^BY%d,%d,%d\r\n", modW, ratio, barH))
				sb.WriteString(fmt.Sprintf("^FO%d,%d^B3N,N,%d,N,N^FD%s^FS\r\n", barX, barY, barH, codigoBarra))
				sb.WriteString(fmt.Sprintf("^FO%d,%d^FB%d,1,0,C^A0N,20,20^FD* %s *^FS\r\n", x0, barY+barH+4, anchoUtil, codigoBarra))
			} else {
				modW := 3
				if estimarAnchoCode128Dots(codigoBarra, 3) > anchoUtil {
					modW = 2
				}
				if estimarAnchoCode128Dots(codigoBarra, modW) > anchoUtil {
					modW = 1
				}
				barAncho := estimarAnchoCode128Dots(codigoBarra, modW)
				barX := x0 + (anchoUtil-barAncho)/2
				if barX < x0 {
					barX = x0
				}
				sb.WriteString(fmt.Sprintf("^BY%d,2,%d\r\n", modW, barH))
				sb.WriteString(fmt.Sprintf("^FO%d,%d^BCN,%d,Y,N,N^FD%s^FS\r\n", barX, barY, barH, codigoBarra))
			}
			sb.WriteString(fmt.Sprintf("^PQ%d,0,1,Y\r\n", cant))
			sb.WriteString("^XZ\r\n")
		}
	}

	return sb.String(), lenguaje, totalEtiquetas
}
