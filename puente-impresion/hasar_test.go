package main

import (
	"bytes"
	"encoding/json"
	"io"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
)

func TestMapearTipoComprobante(t *testing.T) {
	cases := []struct {
		accion string
		tipo   string
		want   string
	}{
		{"factura", "B", "TiqueFacturaB"},
		{"factura", "A", "TiqueFacturaA"},
		{"factura", "C", "TiqueFacturaC"},
		{"factura", "NC_B", "TiqueNotaCreditoB"},
		{"factura", "NOTA_CREDITO_B", "TiqueNotaCreditoB"},
		{"nota_credito", "B", "TiqueNotaCreditoB"},
		{"nota_credito", "A", "TiqueNotaCreditoA"},
		{"nota_credito", "C", "TiqueNotaCreditoC"},
		{"nota_credito", "NC_B", "TiqueNotaCreditoB"},
		{"nota_credito", "NC_A", "TiqueNotaCreditoA"},
		{"nota_credito", "", "TiqueNotaCreditoB"},
	}

	for _, tc := range cases {
		got := mapearTipoComprobante(tc.accion, tc.tipo)
		if got != tc.want {
			t.Errorf("mapearTipoComprobante(%q, %q) = %q, want %q", tc.accion, tc.tipo, got, tc.want)
		}
	}
}

func TestEjecutarFacturacionXMLNotaCreditoYBonificado100(t *testing.T) {
	var comandos []string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		b, _ := io.ReadAll(r.Body)
		comandos = append(comandos, string(b))
		w.WriteHeader(http.StatusOK)
		if strings.Contains(string(b), "<ConsultarEstado>") {
			_, _ = w.Write([]byte("<ConsultarEstado><NumeroUltimoComprobante>102887</NumeroUltimoComprobante></ConsultarEstado>"))
			return
		}
		_, _ = w.Write([]byte("<OK><Estado></Estado></OK>"))
	}))
	defer srv.Close()

	host := strings.TrimPrefix(srv.URL, "http://")

	// Caso 1: Factura B con 1 ítem de $75000 y 1 ítem bonificado 100% ($0) -> ambos deben imprimirse, el 2º con 0.00
	comandos = nil
	nro, _, err := ejecutarFacturacionXML(host, PayloadImpresion{
		Accion:          "factura",
		TipoComprobante: "B",
		Cliente:         DatosCliente{Nombre: "CONSUMIDOR FINAL", NumeroDocumento: "0"},
		Items: []ItemFactura{
			{Descripcion: "ZAPATILLA STADIO FUTSAL", Cantidad: 1, PrecioUnit: 75000, AlicuotaIVA: 0},
			{Descripcion: "JOGGING NINO (BONIF 100%)", Cantidad: 1, PrecioUnit: 0, Bonificado100: true, AlicuotaIVA: 0},
		},
		Pagos: []PagoFactura{{Descripcion: "Efectivo", Monto: 75000, CodigoForma: "Efectivo"}},
	})
	if err != nil {
		t.Fatalf("Factura B error: %v", err)
	}
	if nro != "102887" {
		t.Fatalf("nro = %q, want 102887", nro)
	}
	found75k, foundZero := false, false
	for _, c := range comandos {
		if strings.Contains(c, "<ImprimirItem>") && strings.Contains(c, "<PrecioUnitario>75000.00</PrecioUnitario>") {
			found75k = true
		}
		if strings.Contains(c, "<ImprimirItem>") && strings.Contains(c, "JOGGING NINO") && strings.Contains(c, "<PrecioUnitario>0.00</PrecioUnitario>") {
			foundZero = true
		}
	}
	if !found75k || !foundZero {
		t.Errorf("Expected both $75000 item and $0.00 bonified item (found75k=%v, foundZero=%v)", found75k, foundZero)
	}

	// Caso 2: Nota de Crédito B a través de handleImprimir con accion="nota_credito"
	comandos = nil
	bodyBytes, _ := json.Marshal(PayloadImpresion{
		Accion:          "nota_credito",
		HasarIP:         host,
		TipoComprobante: "NC_B",
		Cliente:         DatosCliente{Nombre: "CONSUMIDOR FINAL", NumeroDocumento: "0"},
		DocumentoAsociado: &DocumentoAsociado{
			CodigoComprobante: "TiqueFacturaB",
			NumeroPos:         7,
			NumeroComprobante: 102884,
		},
		Items: []ItemFactura{
			{Descripcion: "ZAPATILLA STADIO FUTSAL", Cantidad: 1, PrecioUnit: 75000, AlicuotaIVA: 0},
			{Descripcion: "JOGGING NINO", Cantidad: 1, PrecioUnit: 42000, AlicuotaIVA: 0},
		},
		Pagos: []PagoFactura{{Descripcion: "Efectivo", Monto: 117000, CodigoForma: "Efectivo"}},
	})

	req := httptest.NewRequest(http.MethodPost, "/imprimir", bytes.NewReader(bodyBytes))
	rec := httptest.NewRecorder()
	handleImprimir(rec, req)

	if rec.Code != http.StatusOK {
		t.Fatalf("handleImprimir NC status=%d body=%s", rec.Code, rec.Body.String())
	}

	idxAsoc, idxAbrir := -1, -1
	for i, c := range comandos {
		if strings.Contains(c, "<CargarDocumentoAsociado>") && strings.Contains(c, "<NumeroComprobante>00102884</NumeroComprobante>") {
			idxAsoc = i
		}
		if strings.Contains(c, "<AbrirDocumento>") && strings.Contains(c, "<CodigoComprobante>TiqueNotaCreditoB</CodigoComprobante>") {
			idxAbrir = i
		}
	}
	if idxAsoc == -1 {
		t.Fatalf("Missing CargarDocumentoAsociado in NC commands: %v", comandos)
	}
	if idxAbrir == -1 {
		t.Fatalf("Missing AbrirDocumento TiqueNotaCreditoB in NC commands: %v", comandos)
	}
	if idxAsoc > idxAbrir {
		t.Fatalf("CargarDocumentoAsociado (%d) must come BEFORE AbrirDocumento (%d)", idxAsoc, idxAbrir)
	}
}

func TestEjecutarCierreZXML(t *testing.T) {
	var sentXML string
	srv := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		b, _ := io.ReadAll(r.Body)
		sentXML = string(b)
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte("<CerrarJornadaFiscal><NumeroZ>0412</NumeroZ></CerrarJornadaFiscal>"))
	}))
	defer srv.Close()

	host := strings.TrimPrefix(srv.URL, "http://")
	_, nroZ, err := ejecutarCierreZ(host)
	if err != nil {
		t.Fatalf("ejecutarCierreZ error: %v", err)
	}
	if !strings.Contains(sentXML, "<Reporte>ReporteZ</Reporte>") {
		t.Fatalf("Expected <Reporte>ReporteZ</Reporte>, got: %s", sentXML)
	}
	if nroZ != "0412" {
		t.Fatalf("nroZ = %q, want 0412", nroZ)
	}
}
