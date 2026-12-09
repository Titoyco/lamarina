package main

import (
	"strings"
	"testing"
)

func TestGenerarTramaZebraEPL2yZPL(t *testing.T) {
	canal := CanalConfig{
		ID: "etiquetas",
		Propiedades: map[string]interface{}{
			"lenguaje":       "EPL2",
			"ancho_mm":       50.0,
			"alto_mm":        23.5,
			"gap_mm":         3.0,
			"dpi":            203.0,
			"oscuridad":      10.0,
			"velocidad":      3.0,
			"mostrar_precio": true,
			"cabecera":       "LA MARINA",
		},
	}

	req := PayloadEtiquetas{
		Items: []EtiquetaItem{{
			Codigo:       "REM-001",
			CodigoBarras: "779000123456",
			Descripcion:  "REMERA ALGODÓN ESTAMPADA",
			Precio:       18500,
			Cantidad:     3,
		}},
	}

	tramaEPL, lang, cant := generarTramaZebra(canal, req)
	if lang != "EPL2" || cant != 3 {
		t.Fatalf("esperaba EPL2 x3, obtuvo %s x%d", lang, cant)
	}
	if !strings.Contains(tramaEPL, "q400") || !strings.Contains(tramaEPL, "X128,") || !strings.Contains(tramaEPL, ",0,3,2,4,") || !strings.Contains(tramaEPL, "* 779000123456 *") || !strings.Contains(tramaEPL, "P3") || !strings.Contains(tramaEPL, "$18.500") {
		t.Fatalf("trama EPL2 inesperada:\n%s", tramaEPL)
	}

	req.Lenguaje = "ZPL"
	tramaZPL, lang2, cant2 := generarTramaZebra(canal, req)
	if lang2 != "ZPL" || cant2 != 3 {
		t.Fatalf("esperaba ZPL x3, obtuvo %s x%d", lang2, cant2)
	}
	if !strings.Contains(tramaZPL, "^XA") || !strings.Contains(tramaZPL, "^B3N") || !strings.Contains(tramaZPL, "* 779000123456 *") || !strings.Contains(tramaZPL, "^PQ3,0,1,Y") || !strings.Contains(tramaZPL, "^XZ") {
		t.Fatalf("trama ZPL inesperada:\n%s", tramaZPL)
	}
}

func TestGenerarTramaEscPos(t *testing.T) {
	canal := CanalConfig{
		ID: "comandera",
		Propiedades: map[string]interface{}{
			"ancho_mm":         58.0,
			"caracteres_linea": 32.0,
			"cortar_papel":     true,
			"imprimir_qr":      true,
		},
	}
	raw := generarTramaEscPos(canal, PayloadTicket{
		Empresa:     "LA MARINA",
		Titulo:      "FACTURA B",
		Comprobante: "00003-00000123",
		Total:       25000,
		CAE:         "74123456789012",
		QR:          "https://www.afip.gob.ar/fe/qr/?p=TEST",
	})
	if len(raw) < 80 {
		t.Fatalf("trama ESC/POS demasiado corta: %d bytes", len(raw))
	}
	s := string(raw)
	if !strings.Contains(s, "FACTURA B") || !strings.Contains(s, "00003-00000123") || !strings.Contains(s, "74123456789012") {
		t.Fatalf("faltan datos clave en trama ESC/POS")
	}
}

func TestValidarCanalSinImpresora(t *testing.T) {
	canalSin := CanalConfig{
		ID:           "etiquetas",
		Nombre:       "Etiquetas Zebra",
		Habilitado:   false,
		ModoConexion: "ninguna",
	}
	_, cod, msg := validarCanalParaImprimir(canalSin, "ETIQUETA")
	if cod != "SIN_IMPRESORA" {
		t.Fatalf("esperaba SIN_IMPRESORA, obtuvo %s (%s)", cod, msg)
	}
	if !strings.Contains(msg, "Sin impresora") {
		t.Fatalf("mensaje esperado con 'Sin impresora', obtuvo: %s", msg)
	}

	canalInexistente := CanalConfig{
		ID:               "etiquetas",
		Nombre:           "Etiquetas Zebra",
		Habilitado:       true,
		ModoConexion:     "windows",
		ImpresoraWindows: "IMPRESORA_QUE_NO_EXISTE_99999",
	}
	_, cod2, msg2 := validarCanalParaImprimir(canalInexistente, "ETIQUETA")
	if cod2 != "IMPRESORA_NO_EXISTE" {
		t.Fatalf("esperaba IMPRESORA_NO_EXISTE, obtuvo %s (%s)", cod2, msg2)
	}
	if !strings.Contains(msg2, "no existe") {
		t.Fatalf("mensaje esperado con 'no existe', obtuvo: %s", msg2)
	}
}

func TestListarImpresorasWin32Nativo(t *testing.T) {
	imps, err := listarImpresorasWindows(true)
	if err != nil {
		t.Fatalf("EnumPrintersW falló: %v", err)
	}
	t.Logf("Detectadas %d impresoras vía Win32 nativo", len(imps))
	for _, imp := range imps {
		if strings.TrimSpace(imp.Nombre) == "" {
			t.Fatalf("se detectó impresora con nombre vacío")
		}
	}

	cod, txt, disp := traducirEstadoWin32(printerStatusPaperOut, false)
	if disp || cod != "PaperOut" || txt != "Sin papel" {
		t.Fatalf("traducción Win32 inesperada: %s / %s / %v", cod, txt, disp)
	}
	cod2, txt2, disp2 := traducirEstadoWin32(0, true)
	if disp2 || cod2 != "Offline" || !strings.Contains(txt2, "Offline") {
		t.Fatalf("traducción WorkOffline inesperada: %s / %s / %v", cod2, txt2, disp2)
	}
}

func TestMotoresPDFWindows(t *testing.T) {
	sumatra := buscarSumatraPDF()
	if sumatra == "" {
		t.Fatalf("esperaba encontrar SumatraPDF.exe junto al código del Monitor")
	}
	t.Logf("SumatraPDF encontrado: %s", sumatra)

	ps := buscarPowerShellNativo()
	if ps == "" {
		t.Fatalf("buscarPowerShellNativo devolvió vacío")
	}
	t.Logf("PowerShell nativo resuelto: %s", ps)
}
