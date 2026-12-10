package main

import (
	"bytes"
	"encoding/json"
	"fmt"
	"io"
	"math"
	"net/http"
	"regexp"
	"strings"
	"time"
)

// DocumentoAsociado vincula una Nota de Crédito/Débito con la factura original (obligatorio en Hasar 2G)
type DocumentoAsociado struct {
	CodigoComprobante string `json:"codigo_comprobante,omitempty"` // "TiqueFacturaA", "TiqueFacturaB", "TiqueFacturaC"
	NumeroPos         int    `json:"numero_pos,omitempty"`
	NumeroComprobante int    `json:"numero_comprobante,omitempty"`
}

// PayloadImpresion recibe los datos del comprobante desde el navegador (Laravel Blade)
type PayloadImpresion struct {
	Accion            string             `json:"accion"` // "factura", "nota_credito", "cierre_z", "cancelar", "test"
	HasarIP           string             `json:"hasar_ip,omitempty"`
	HasarPuerto       int                `json:"hasar_puerto,omitempty"`
	TipoComprobante   string             `json:"tipo_comprobante"` // "A", "B", "C", "NC_A", "NC_B", "NC_C"
	Cliente           DatosCliente       `json:"cliente"`
	DocumentoAsociado *DocumentoAsociado `json:"documento_asociado,omitempty"`
	Items             []ItemFactura      `json:"items"`
	Pagos             []PagoFactura      `json:"pagos"`
}

type DatosCliente struct {
	Nombre          string `json:"nombre"`
	TipoDocumento   string `json:"tipo_documento"`   // "CUIT", "DNI", "SIN_IDENTIFICAR"
	NumeroDocumento string `json:"numero_documento"` // Sin guiones
	Responsabilidad string `json:"responsabilidad"`  // "I" (Inscripto), "C" (Cons. Final), "M" (Monotributo), "E" (Exento)
	Domicilio       string `json:"domicilio"`
}

type ItemFactura struct {
	ID             string  `json:"id,omitempty"`
	Codigo         string  `json:"codigo,omitempty"`
	Descripcion    string  `json:"descripcion"`
	Cantidad       float64 `json:"cantidad"`
	PrecioUnit     float64 `json:"precio_unitario"`
	PrecioOriginal float64 `json:"precio_original,omitempty"`
	Bonificado100  bool    `json:"bonificado_100,omitempty"`
	AlicuotaIVA    float64 `json:"alicuota_iva"`
}

type PagoFactura struct {
	Descripcion string  `json:"descripcion"`
	Monto       float64 `json:"monto"`
	CodigoForma string  `json:"codigo_forma,omitempty"`
	Cupon       string  `json:"cupon,omitempty"`
}

type RespuestaPuente struct {
	Exito             bool     `json:"exito"`
	Mensaje           string   `json:"mensaje"`
	NumeroComprobante string   `json:"numero_comprobante,omitempty"`
	PuntoVenta        int      `json:"punto_venta,omitempty"`
	TramasEnviadas    []string `json:"tramas_enviadas,omitempty"`
	RespuestasFiscal  []string `json:"respuestas_fiscal,omitempty"`
	DetalleConexion   string   `json:"detalle_conexion,omitempty"`
}

type RespuestaProximoNumero struct {
	Exito                 bool   `json:"exito"`
	Mensaje               string `json:"mensaje"`
	PuntoVenta            int    `json:"punto_venta"`
	UltimoComprobante     int    `json:"ultimo_comprobante"`
	ProximoComprobante    int    `json:"proximo_comprobante"`
	ComprobanteFormateado string `json:"comprobante_formateado"`
}

var httpClient = &http.Client{Timeout: 8 * time.Second}

func obtenerIPHasarActiva(override string) string {
	if strings.TrimSpace(override) != "" {
		return strings.TrimSpace(override)
	}
	canal := obtenerCanal("fiscal")
	if strings.TrimSpace(canal.IP) != "" {
		return strings.TrimSpace(canal.IP)
	}
	cfg := obtenerConfigCopia()
	return cfg.HasarIP
}

func limpiarTexto(s string, maxLen int) string {
	reemplazos := strings.NewReplacer(
		"á", "a", "é", "e", "í", "i", "ó", "o", "ú", "u",
		"Á", "A", "É", "E", "Í", "I", "Ó", "O", "Ú", "U",
		"ñ", "n", "Ñ", "N", "°", " ", "\"", "", "'", "", "<", "", ">", "", "&", "y",
	)
	limpio := strings.TrimSpace(reemplazos.Replace(s))
	if limpio == "" {
		limpio = "."
	}
	if len(limpio) > maxLen {
		return limpio[:maxLen]
	}
	return limpio
}

// enviarXMLHasar hace POST al endpoint oficial http://[ip]/fiscal.xml de la Hasar 2G
func enviarXMLHasar(ip string, payloadXML string) (string, error) {
	canal := obtenerCanal("fiscal")
	puerto := canal.Puerto
	host := ip
	if puerto > 0 && puerto != 80 && !strings.Contains(ip, ":") {
		host = fmt.Sprintf("%s:%d", ip, puerto)
	}
	url := fmt.Sprintf("http://%s/fiscal.xml", host)

	req, err := http.NewRequest("POST", url, bytes.NewBufferString(payloadXML))
	if err != nil {
		return "", fmt.Errorf("error creando petición HTTP: %w", err)
	}
	req.Header.Set("Content-Type", "text/xml; charset=UTF-8")

	resp, err := httpClient.Do(req)
	if err != nil {
		return "", fmt.Errorf("error conectando con Hasar en %s: %w", url, err)
	}
	defer resp.Body.Close()

	bodyBytes, err := io.ReadAll(resp.Body)
	if err != nil {
		return "", fmt.Errorf("error leyendo respuesta de Hasar: %w", err)
	}
	bodyStr := string(bodyBytes)

	if strings.Contains(bodyStr, "<Error>") {
		reDesc := regexp.MustCompile(`<Descripcion>(.*?)</Descripcion>`)
		match := reDesc.FindStringSubmatch(bodyStr)
		if len(match) > 1 {
			return bodyStr, fmt.Errorf("Hasar rechazó el comando: %s", match[1])
		}
		return bodyStr, fmt.Errorf("Hasar devolvió error: %s", bodyStr)
	}

	return bodyStr, nil
}

func consultarUltimoErrorHasar(ip string) string {
	resp, err := enviarXMLHasar(ip, "<ConsultarUltimoError></ConsultarUltimoError>")
	if err != nil {
		return fmt.Sprintf("Error consultando último error: %v", err)
	}
	reErr := regexp.MustCompile(`<UltimoError>(.*?)</UltimoError>`)
	reParam := regexp.MustCompile(`<NombreParametro>(.*?)</NombreParametro>`)
	reCtx := regexp.MustCompile(`<Contexto>(.*?)</Contexto>`)
	reDesc := regexp.MustCompile(`<Descripcion>(.*?)</Descripcion>`)

	mErr := reErr.FindStringSubmatch(resp)
	mParam := reParam.FindStringSubmatch(resp)
	mCtx := reCtx.FindStringSubmatch(resp)
	mDesc := reDesc.FindStringSubmatch(resp)

	detalles := []string{}
	if len(mErr) > 1 && mErr[1] != "" && mErr[1] != "NO_CURRENT_ERROR" {
		detalles = append(detalles, fmt.Sprintf("Código: %s", mErr[1]))
	}
	if len(mDesc) > 1 && mDesc[1] != "" {
		detalles = append(detalles, fmt.Sprintf("Descripción: %s", mDesc[1]))
	}
	if len(mCtx) > 1 && mCtx[1] != "" {
		detalles = append(detalles, fmt.Sprintf("Detalle: %s", mCtx[1]))
	}
	if len(mParam) > 1 && mParam[1] != "" {
		detalles = append(detalles, fmt.Sprintf("Campo problemático: <%s>", mParam[1]))
	}

	if len(detalles) > 0 {
		return strings.Join(detalles, " | ")
	}
	return ""
}

func ejecutarPasoFiscal(ip string, nombrePaso string, xmlComando string) (string, error) {
	t0 := time.Now()
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)

	var resp string
	var err error

	for intentos := 1; intentos <= 3; intentos++ {
		resp, err = enviarXMLHasar(ip, xmlComando)
		if err == nil {
			if strings.Contains(resp, "<ControladorOcupado>") && !strings.Contains(xmlComando, "AbrirDocumento") && !strings.Contains(xmlComando, "CerrarDocumento") {
				if intentos < 3 {
					time.Sleep(500 * time.Millisecond)
					continue
				}
			}
			break
		}
		if intentos < 3 {
			time.Sleep(500 * time.Millisecond)
		}
	}

	dur := time.Since(t0).Milliseconds()
	if err != nil {
		registrarLog("fiscal", "error", nombrePaso, destino, err.Error(), "XML ENVIADO:\n"+xmlComando, dur)
		return "", err
	}

	if strings.Contains(resp, "<Fiscal>Error") {
		detalle := consultarUltimoErrorHasar(ip)
		msg := fmt.Sprintf("Error fiscal en %s: %s", nombrePaso, detalle)
		registrarLog("fiscal", "error", nombrePaso, destino, msg, "XML ENVIADO:\n"+xmlComando+"\n\nRESPUESTA HASAR:\n"+resp, dur)
		if detalle != "" {
			return resp, fmt.Errorf("error fiscal en %s: %s", nombrePaso, detalle)
		}
		return resp, fmt.Errorf("error fiscal en %s", nombrePaso)
	}

	registrarLog("fiscal", "ok", nombrePaso, destino, "Comando ejecutado OK", "XML ENVIADO:\n"+xmlComando+"\n\nRESPUESTA HASAR:\n"+resp, dur)
	return resp, nil
}

func mapearTipoComprobante(accion string, tipo string) string {
	a := strings.ToLower(strings.TrimSpace(accion))
	t := strings.ToUpper(strings.TrimSpace(tipo))
	esNC := a == "nota_credito" || strings.HasPrefix(t, "NC_") || strings.HasPrefix(t, "NOTA_CREDITO")

	if esNC {
		switch t {
		case "A", "FACTURA_A", "NC_A", "NOTA_CREDITO_A":
			return "TiqueNotaCreditoA"
		case "C", "FACTURA_C", "NC_C", "NOTA_CREDITO_C":
			return "TiqueNotaCreditoC"
		default:
			return "TiqueNotaCreditoB"
		}
	}

	switch t {
	case "A", "FACTURA_A":
		return "TiqueFacturaA"
	case "C", "FACTURA_C":
		return "TiqueFacturaC"
	default:
		return "TiqueFacturaB"
	}
}

func formatearPrecioHasar(val float64) string {
	if math.Abs(val*100.0-math.Round(val*100.0)) < 0.001 {
		return fmt.Sprintf("%.2f", val)
	}
	return fmt.Sprintf("%.4f", val)
}

func mapearFormaPago(desc string) string {
	d := strings.ToLower(desc)
	if strings.Contains(d, "debito") || strings.Contains(d, "débito") {
		return "TarjetaDeDebito"
	}
	if strings.Contains(d, "credito") || strings.Contains(d, "crédito") {
		return "TarjetaDeCredito"
	}
	if strings.Contains(d, "transferencia") {
		return "TransferenciaBancaria"
	}
	if strings.Contains(d, "cuenta") || strings.Contains(d, "corriente") {
		return "CuentaCorriente"
	}
	if strings.Contains(d, "cheque") {
		return "Cheque"
	}
	return "Efectivo"
}

func ejecutarFacturacionXML(ip string, req PayloadImpresion) (string, []string, error) {
	tInicio := time.Now()
	var respuestas []string
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)
	codigoCbte := mapearTipoComprobante(req.Accion, req.TipoComprobante)
	esNotaCredito := strings.HasPrefix(codigoCbte, "TiqueNotaCredito")

	registrarLog("fiscal", "enviando", fmt.Sprintf("EMISION %s", codigoCbte), destino,
		fmt.Sprintf("Cliente: %s | %d ítem(s) | %d pago(s)", req.Cliente.Nombre, len(req.Items), len(req.Pagos)), "", 0)

	// 1. Cargar Datos Cliente
	nombre := limpiarTexto(req.Cliente.Nombre, 50)
	nroDoc := strings.ReplaceAll(strings.TrimSpace(req.Cliente.NumeroDocumento), "-", "")
	tipoDocRaw := strings.ToUpper(strings.TrimSpace(req.Cliente.TipoDocumento))
	esConsumidorFinalAnonimo := (nombre == "." || strings.EqualFold(nombre, "CONSUMIDOR FINAL")) && (nroDoc == "" || nroDoc == "0")

	if !esConsumidorFinalAnonimo {
		tipoDoc := "TipoDNI"
		if tipoDocRaw == "CUIT" || len(nroDoc) == 11 {
			tipoDoc = "TipoCUIT"
		} else if tipoDocRaw == "CUIL" {
			tipoDoc = "TipoCUIL"
		}

		respIVA := "ConsumidorFinal"
		switch strings.ToUpper(req.Cliente.Responsabilidad) {
		case "I", "INSCRIPTO", "RESPONSABLE_INSCRIPTO":
			respIVA = "ResponsableInscripto"
		case "M", "MONOTRIBUTO", "RESPONSABLE_MONOTRIBUTO":
			respIVA = "ResponsableMonotributo"
		case "E", "EXENTO":
			respIVA = "IVASujetoExento"
		default:
			respIVA = "ConsumidorFinal"
		}

		domicilio := limpiarTexto(req.Cliente.Domicilio, 50)
		if domicilio == "." {
			domicilio = "San Martin 43"
		}

		xmlCliente := fmt.Sprintf(`<CargarDatosCliente>
	<RazonSocial>%s</RazonSocial>
	<NumeroDocumento>%s</NumeroDocumento>
	<TipoDocumento>%s</TipoDocumento>
	<ResponsabilidadIVA>%s</ResponsabilidadIVA>
	<Domicilio>%s</Domicilio>
</CargarDatosCliente>`, nombre, nroDoc, tipoDoc, respIVA, domicilio)

		r1, err := ejecutarPasoFiscal(ip, "Hasar 1/5: CargarDatosCliente", xmlCliente)
		if err != nil {
			_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
			return "", respuestas, err
		}
		respuestas = append(respuestas, r1)
	}

	// 1b. Documento Asociado (obligatorio en Hasar 2G antes de abrir TiqueNotaCreditoA/B/C)
	if esNotaCredito {
		cfg := obtenerConfigCopia()
		codAsoc := "TiqueFacturaB"
		switch codigoCbte {
		case "TiqueNotaCreditoA":
			codAsoc = "TiqueFacturaA"
		case "TiqueNotaCreditoC":
			codAsoc = "TiqueFacturaC"
		}
		posAsoc := cfg.PuntoVentaNumero
		if posAsoc <= 0 {
			posAsoc = 1
		}
		nroAsoc := 0
		if req.DocumentoAsociado != nil {
			if strings.TrimSpace(req.DocumentoAsociado.CodigoComprobante) != "" {
				codAsoc = strings.TrimSpace(req.DocumentoAsociado.CodigoComprobante)
			}
			if req.DocumentoAsociado.NumeroPos > 0 {
				posAsoc = req.DocumentoAsociado.NumeroPos
			}
			if req.DocumentoAsociado.NumeroComprobante > 0 {
				nroAsoc = req.DocumentoAsociado.NumeroComprobante
			}
		}
		if nroAsoc <= 0 {
			if rEst, errEst := enviarXMLHasar(ip, "<ConsultarEstado></ConsultarEstado>"); errEst == nil {
				reUlt := regexp.MustCompile(`<NumeroUltimoComprobante>(.*?)</NumeroUltimoComprobante>`)
				if mUlt := reUlt.FindStringSubmatch(rEst); len(mUlt) > 1 {
					_, _ = fmt.Sscanf(strings.TrimSpace(mUlt[1]), "%d", &nroAsoc)
				}
			}
		}
		if nroAsoc <= 0 {
			nroAsoc = 1
		}

		xmlAsoc := fmt.Sprintf(`<CargarDocumentoAsociado>
	<NumeroLinea>1</NumeroLinea>
	<CodigoComprobante>%s</CodigoComprobante>
	<NumeroPos>%d</NumeroPos>
	<NumeroComprobante>%08d</NumeroComprobante>
</CargarDocumentoAsociado>`, codAsoc, posAsoc, nroAsoc)

		rAsoc, err := ejecutarPasoFiscal(ip, fmt.Sprintf("Hasar 1b: CargarDocumentoAsociado (%s %05d-%08d)", codAsoc, posAsoc, nroAsoc), xmlAsoc)
		if err != nil {
			_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
			return "", respuestas, err
		}
		respuestas = append(respuestas, rAsoc)
		time.Sleep(200 * time.Millisecond)
	}

	// 2. Abrir Documento
	xmlAbrir := fmt.Sprintf(`<AbrirDocumento>
	<CodigoComprobante>%s</CodigoComprobante>
</AbrirDocumento>`, codigoCbte)

	r2, err := ejecutarPasoFiscal(ip, fmt.Sprintf("Hasar 2/5: AbrirDocumento (%s)", codigoCbte), xmlAbrir)
	if err != nil {
		_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
		return "", respuestas, err
	}
	respuestas = append(respuestas, r2)
	time.Sleep(300 * time.Millisecond)

	// 3. Imprimir Ítems (incluye ítems bonificados al 100% con PrecioUnitario=0.00; si el firmware
	//    Hasar rechazara 0.00, intenta imprimirlo como texto fiscal sin cancelar la factura)
	itemsPositivosImpresos := 0
	for idx, it := range req.Items {
		if it.Cantidad <= 0 {
			continue
		}

		esBonifCero := it.Bonificado100 || it.PrecioUnit <= 0.0001
		precioVal := it.PrecioUnit
		if esBonifCero {
			precioVal = 0.0
		}

		desc := limpiarTexto(it.Descripcion, 40)
		cant := fmt.Sprintf("%.2f", it.Cantidad)
		precio := formatearPrecioHasar(precioVal)
		alicuota := fmt.Sprintf("%.2f", it.AlicuotaIVA)
		condicion := "Gravado"
		if it.AlicuotaIVA == 0.0 {
			condicion = "Exento"
		}

		codProd := strings.TrimSpace(it.Codigo)
		if codProd == "" {
			codProd = strings.TrimSpace(it.ID)
		}
		if codProd == "" {
			codProd = fmt.Sprintf("VAR%03d", idx+1)
		}
		codProd = limpiarTexto(codProd, 20)

		xmlItem := fmt.Sprintf(`<ImprimirItem>
	<Descripcion>%s</Descripcion>
	<Cantidad>%s</Cantidad>
	<PrecioUnitario>%s</PrecioUnitario>
	<CondicionIVA>%s</CondicionIVA>
	<AlicuotaIVA>%s</AlicuotaIVA>
	<OperacionMonto>ModoSumaMonto</OperacionMonto>
	<TipoImpuestoInterno>IIVariableKIVA</TipoImpuestoInterno>
	<MagnitudImpuestoInterno>0.00</MagnitudImpuestoInterno>
	<ModoBaseTotal>ModoPrecioTotal</ModoBaseTotal>
	<UnidadReferencia>1</UnidadReferencia>
	<CodigoProducto>%s</CodigoProducto>
	<CodigoInterno>%s</CodigoInterno>
	<UnidadMedida>Unidad</UnidadMedida>
</ImprimirItem>`, desc, cant, precio, condicion, alicuota, codProd, codProd)

		rItem, err := ejecutarPasoFiscal(ip, fmt.Sprintf("Hasar 3.%d: ImprimirItem (%s)", idx+1, desc), xmlItem)
		if err != nil {
			if esBonifCero {
				// Resguardo: si el firmware rechazara PrecioUnitario=0.00, intentar dejar constancia por TextoFiscal sin abortar la venta
				textoBonif := limpiarTexto(fmt.Sprintf("%sx %s $0.00", strings.TrimRight(strings.TrimRight(cant, "0"), "."), desc), 40)
				xmlTxt := fmt.Sprintf(`<ImprimirTextoFiscal>
	<Atributos></Atributos>
	<Texto>%s</Texto>
	<ModoDisplay>DisplayNo</ModoDisplay>
</ImprimirTextoFiscal>`, textoBonif)
				rTxt, errTxt := ejecutarPasoFiscal(ip, fmt.Sprintf("Hasar 3.%db: TextoFiscal Bonif 100%% (%s)", idx+1, desc), xmlTxt)
				if errTxt == nil {
					respuestas = append(respuestas, rTxt)
				} else {
					registrarLog("fiscal", "alerta", fmt.Sprintf("Hasar 3.%d: Bonif 100%% omitido tras rechazo", idx+1), destino,
						fmt.Sprintf("La Hasar no permitió imprimir '%s' en $0.00; se continúa con el cierre del comprobante.", desc), "", 0)
				}
				time.Sleep(150 * time.Millisecond)
				continue
			}
			_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
			return "", respuestas, err
		}
		respuestas = append(respuestas, rItem)
		if !esBonifCero {
			itemsPositivosImpresos++
		}
		time.Sleep(200 * time.Millisecond)
	}

	if itemsPositivosImpresos == 0 {
		_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
		return "", respuestas, fmt.Errorf("el comprobante no tiene ítems con importe mayor a $0.00 para fiscalizar en Hasar")
	}

	// 4. Imprimir Pagos
	for idx, p := range req.Pagos {
		if p.Monto <= 0.001 {
			continue
		}
		desc := limpiarTexto(p.Descripcion, 30)
		monto := fmt.Sprintf("%.2f", p.Monto)
		codigoForma := strings.TrimSpace(p.CodigoForma)
		if codigoForma == "" {
			codigoForma = mapearFormaPago(p.Descripcion)
		}

		xmlPago := fmt.Sprintf(`<ImprimirPago>
	<Descripcion>%s</Descripcion>
	<Monto>%s</Monto>
	<Operacion>Pagar</Operacion>
	<CodigoFormaPago>%s</CodigoFormaPago>`, desc, monto, codigoForma)
		if strings.TrimSpace(p.Cupon) != "" {
			xmlPago += fmt.Sprintf("\n\t<Cupones>%s</Cupones>", limpiarTexto(p.Cupon, 20))
		}
		xmlPago += "\n</ImprimirPago>"

		rPago, err := ejecutarPasoFiscal(ip, fmt.Sprintf("Hasar 4.%d: ImprimirPago (%s $%s)", idx+1, desc, monto), xmlPago)
		if err != nil {
			_, _ = enviarXMLHasar(ip, "<Cancelar></Cancelar>")
			return "", respuestas, err
		}
		respuestas = append(respuestas, rPago)
		time.Sleep(200 * time.Millisecond)
	}

	// 5. Cerrar Documento
	xmlCerrar := `<CerrarDocumento>
	<CantidadCopias>1</CantidadCopias>
</CerrarDocumento>`

	r5, err := ejecutarPasoFiscal(ip, "Hasar 5/5: CerrarDocumento", xmlCerrar)
	if err != nil {
		return "", respuestas, err
	}
	respuestas = append(respuestas, r5)

	time.Sleep(600 * time.Millisecond)
	rEstado, _ := enviarXMLHasar(ip, "<ConsultarEstado></ConsultarEstado>")
	reNro := regexp.MustCompile(`<NumeroUltimoComprobante>(.*?)</NumeroUltimoComprobante>`)
	matchNro := reNro.FindStringSubmatch(rEstado)
	nroFinal := ""
	if len(matchNro) > 1 {
		nroFinal = strings.TrimSpace(matchNro[1])
	}

	etiquetaLog := "FACTURA"
	if esNotaCredito {
		etiquetaLog = "NOTA DE CREDITO"
	}
	registrarLog("fiscal", "ok", fmt.Sprintf("%s %s #%s", etiquetaLog, codigoCbte, nroFinal), destino,
		fmt.Sprintf("Comprobante fiscal emitido correctamente. Nro oficial: %s", nroFinal), rEstado, time.Since(tInicio).Milliseconds())

	return nroFinal, respuestas, nil
}

func ejecutarCierreZ(ip string) (string, string, error) {
	t0 := time.Now()
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)
	xmlZ := `<CerrarJornadaFiscal>
	<Reporte>ReporteZ</Reporte>
</CerrarJornadaFiscal>`

	resp, err := ejecutarPasoFiscal(ip, "Hasar: Cierre Diario Z", xmlZ)
	if err != nil {
		return "", "", err
	}

	nroZ := ""
	for _, pat := range []string{`<NumeroZ>(.*?)</NumeroZ>`, `<NumeroInformeDiario>(.*?)</NumeroInformeDiario>`, `<NumeroCierreZ>(.*?)</NumeroCierreZ>`, `<Numero>(.*?)</Numero>`} {
		reZ := regexp.MustCompile(pat)
		if match := reZ.FindStringSubmatch(resp); len(match) > 1 && strings.TrimSpace(match[1]) != "" {
			nroZ = strings.TrimSpace(match[1])
			break
		}
	}
	registrarLog("fiscal", "ok", fmt.Sprintf("CIERRE Z #%s", nroZ), destino, "Cierre Z emitido correctamente", resp, time.Since(t0).Milliseconds())
	return resp, nroZ, nil
}

func handleStatus(w http.ResponseWriter, r *http.Request) {
	cfg := obtenerConfigCopia()
	ip := obtenerIPHasarActiva("")
	responderJSON(w, http.StatusOK, RespuestaPuente{
		Exito:           true,
		Mensaje:         fmt.Sprintf("La Marina Print Monitor activo (Hasar 2G %s + Multicanal)", cfg.Modelo),
		PuntoVenta:      cfg.PuntoVentaNumero,
		DetalleConexion: fmt.Sprintf("Hasar IP: http://%s/fiscal.xml | Pto Venta: %d", ip, cfg.PuntoVentaNumero),
	})
}

func verificarCanalFiscalDisponible(overrideIP, comando string) (string, string, string) {
	canal := obtenerCanal("fiscal")
	if strings.TrimSpace(overrideIP) != "" {
		canal.Habilitado = true
		canal.ModoConexion = "ip"
		canal.IP = strings.TrimSpace(overrideIP)
	}
	if !canal.Habilitado || canal.ModoConexion == "ninguna" || (canal.ModoConexion == "ip" && strings.TrimSpace(canal.IP) == "") {
		msg := "No se puede imprimir en Controlador Fiscal (Hasar 2G): esta terminal está configurada 'Sin impresora' (no disponible / no configurada)."
		registrarLog("fiscal", "alerta", comando, "Sin impresora", msg, "", 0)
		return "", "SIN_IMPRESORA", msg
	}
	ip := obtenerIPHasarActiva(overrideIP)
	if strings.TrimSpace(ip) == "" {
		msg := "No se puede imprimir en Controlador Fiscal (Hasar 2G): no hay dirección IP configurada."
		registrarLog("fiscal", "alerta", comando, "Sin IP", msg, "", 0)
		return "", "SIN_IMPRESORA", msg
	}
	return ip, "", ""
}

func handleTest(w http.ResponseWriter, r *http.Request) {
	t0 := time.Now()
	ip, codErr, msgErr := verificarCanalFiscalDisponible("", "TEST HASAR")
	if codErr != "" {
		responderNoDisponible(w, "fiscal", codErr, msgErr)
		return
	}
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)
	registrarLog("fiscal", "enviando", "TEST HASAR", destino, "Consultando estado del controlador fiscal...", "", 0)

	resp, err := enviarXMLHasar(ip, "<ConsultarEstado></ConsultarEstado>")
	if err != nil {
		registrarLog("fiscal", "error", "TEST HASAR", destino, err.Error(), "", time.Since(t0).Milliseconds())
		responderJSON(w, http.StatusBadGateway, RespuestaPuente{
			Exito:   false,
			Mensaje: fmt.Sprintf("Error conectando con Hasar en %s: %v", ip, err),
		})
		return
	}

	reEstado := regexp.MustCompile(`<EstadoInterno>(.*?)</EstadoInterno>`)
	matchEstado := reEstado.FindStringSubmatch(resp)
	estadoStr := "OK"
	if len(matchEstado) > 1 {
		estadoStr = matchEstado[1]
	}

	cfg := obtenerConfigCopia()
	registrarLog("fiscal", "ok", "TEST HASAR", destino, fmt.Sprintf("Conexión exitosa. Estado: %s", estadoStr), resp, time.Since(t0).Milliseconds())
	responderJSON(w, http.StatusOK, RespuestaPuente{
		Exito:            true,
		Mensaje:          fmt.Sprintf("Conexión con Hasar exitosa. Estado: %s", estadoStr),
		PuntoVenta:       cfg.PuntoVentaNumero,
		RespuestasFiscal: []string{resp},
	})
}

func handleCancelar(w http.ResponseWriter, r *http.Request) {
	t0 := time.Now()
	ip := obtenerIPHasarActiva("")
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)
	resp, err := enviarXMLHasar(ip, "<Cancelar></Cancelar>")
	if err != nil {
		registrarLog("fiscal", "error", "CANCELAR DOC", destino, err.Error(), "", time.Since(t0).Milliseconds())
		responderJSON(w, http.StatusBadGateway, RespuestaPuente{
			Exito:   false,
			Mensaje: err.Error(),
		})
		return
	}
	registrarLog("fiscal", "ok", "CANCELAR DOC", destino, "Documento fiscal cancelado en Hasar.", resp, time.Since(t0).Milliseconds())
	responderJSON(w, http.StatusOK, RespuestaPuente{
		Exito:            true,
		Mensaje:          "Documento fiscal cancelado en Hasar.",
		RespuestasFiscal: []string{resp},
	})
}

func handleProximoNumero(w http.ResponseWriter, r *http.Request) {
	t0 := time.Now()
	ip, codErr, msgErr := verificarCanalFiscalDisponible("", "PROXIMO NUMERO")
	if codErr != "" {
		responderNoDisponible(w, "fiscal", codErr, msgErr)
		return
	}
	destino := fmt.Sprintf("IP %s (Hasar 2G)", ip)
	cfg := obtenerConfigCopia()
	pv := cfg.PuntoVentaNumero

	rInit, err := enviarXMLHasar(ip, "<ConsultarDatosInicializacion></ConsultarDatosInicializacion>")
	if err == nil {
		rePos := regexp.MustCompile(`<NumeroPos>(.*?)</NumeroPos>`)
		mPos := rePos.FindStringSubmatch(rInit)
		if len(mPos) > 1 {
			var nPos int
			if _, e := fmt.Sscanf(strings.TrimSpace(mPos[1]), "%d", &nPos); e == nil && nPos > 0 {
				pv = nPos
				configMu.Lock()
				appConfig.PuntoVentaNumero = nPos
				configMu.Unlock()
			}
		}
	}

	rEst, err := enviarXMLHasar(ip, "<ConsultarEstado></ConsultarEstado>")
	if err != nil {
		registrarLog("fiscal", "error", "PROXIMO NUMERO", destino, err.Error(), "", time.Since(t0).Milliseconds())
		w.Header().Set("Content-Type", "application/json; charset=utf-8")
		w.WriteHeader(http.StatusBadGateway)
		_ = json.NewEncoder(w).Encode(map[string]interface{}{
			"exito":   false,
			"mensaje": fmt.Sprintf("Error consultando estado en Hasar: %v", err),
		})
		return
	}

	reUlt := regexp.MustCompile(`<NumeroUltimoComprobante>(.*?)</NumeroUltimoComprobante>`)
	mUlt := reUlt.FindStringSubmatch(rEst)
	ultimo := 0
	if len(mUlt) > 1 {
		_, _ = fmt.Sscanf(strings.TrimSpace(mUlt[1]), "%d", &ultimo)
	}

	proximo := ultimo + 1
	formateado := fmt.Sprintf("%05d-%08d", pv, proximo)
	registrarLog("fiscal", "ok", "PROXIMO NUMERO", destino, fmt.Sprintf("Pto Vta %d | Próximo: %s", pv, formateado), rEst, time.Since(t0).Milliseconds())

	w.Header().Set("Content-Type", "application/json; charset=utf-8")
	w.WriteHeader(http.StatusOK)
	_ = json.NewEncoder(w).Encode(RespuestaProximoNumero{
		Exito:                 true,
		Mensaje:               "Próximo número fiscal obtenido correctamente.",
		PuntoVenta:            pv,
		UltimoComprobante:     ultimo,
		ProximoComprobante:    proximo,
		ComprobanteFormateado: formateado,
	})
}

func handleImprimir(w http.ResponseWriter, r *http.Request) {
	if r.Method != http.MethodPost {
		responderJSON(w, http.StatusMethodNotAllowed, RespuestaPuente{
			Exito:   false,
			Mensaje: "Método no permitido. Use POST.",
		})
		return
	}

	body, err := io.ReadAll(r.Body)
	if err != nil {
		responderJSON(w, http.StatusBadRequest, RespuestaPuente{
			Exito:   false,
			Mensaje: "Error leyendo datos de la solicitud.",
		})
		return
	}
	defer r.Body.Close()

	var req PayloadImpresion
	if err := json.Unmarshal(body, &req); err != nil {
		responderJSON(w, http.StatusBadRequest, RespuestaPuente{
			Exito:   false,
			Mensaje: fmt.Sprintf("JSON inválido: %v", err),
		})
		return
	}

	ipDestino, codErr, msgErr := verificarCanalFiscalDisponible(req.HasarIP, "IMPRIMIR FISCAL")
	if codErr != "" {
		responderNoDisponible(w, "fiscal", codErr, msgErr)
		return
	}
	accion := strings.ToLower(strings.TrimSpace(req.Accion))
	if accion == "" {
		accion = "factura"
	}

	cfg := obtenerConfigCopia()

	switch accion {
	case "cierre_z":
		resp, nroZ, err := ejecutarCierreZ(ipDestino)
		if err != nil {
			responderJSON(w, http.StatusBadGateway, RespuestaPuente{
				Exito:   false,
				Mensaje: err.Error(),
			})
			return
		}
		responderJSON(w, http.StatusOK, RespuestaPuente{
			Exito:             true,
			Mensaje:           "Cierre Z emitido correctamente en la impresora fiscal.",
			NumeroComprobante: nroZ,
			PuntoVenta:        cfg.PuntoVentaNumero,
			RespuestasFiscal:  []string{resp},
		})

	case "cancelar":
		handleCancelar(w, r)

	case "factura", "nota_credito":
		nroCbte, respuestas, err := ejecutarFacturacionXML(ipDestino, req)
		if err != nil {
			responderJSON(w, http.StatusBadGateway, RespuestaPuente{
				Exito:            false,
				Mensaje:          err.Error(),
				RespuestasFiscal: respuestas,
			})
			return
		}
		responderJSON(w, http.StatusOK, RespuestaPuente{
			Exito:             true,
			Mensaje:           "Comprobante fiscal impreso correctamente.",
			NumeroComprobante: nroCbte,
			PuntoVenta:        cfg.PuntoVentaNumero,
			RespuestasFiscal:  respuestas,
		})

	case "test":
		handleTest(w, r)

	default:
		responderJSON(w, http.StatusBadRequest, RespuestaPuente{
			Exito:   false,
			Mensaje: "Acción no reconocida. Use 'factura', 'nota_credito', 'cierre_z', 'cancelar' o 'test'.",
		})
	}
}

func handleCierreZ(w http.ResponseWriter, r *http.Request) {
	overrideIP := ""
	if r.Method == http.MethodPost {
		body, err := io.ReadAll(r.Body)
		if err == nil && len(body) > 0 {
			var req PayloadImpresion
			if err := json.Unmarshal(body, &req); err == nil && req.HasarIP != "" {
				overrideIP = req.HasarIP
			}
		}
	}
	ipDestino, codErr, msgErr := verificarCanalFiscalDisponible(overrideIP, "CIERRE Z")
	if codErr != "" {
		responderNoDisponible(w, "fiscal", codErr, msgErr)
		return
	}
	cfg := obtenerConfigCopia()
	resp, nroZ, err := ejecutarCierreZ(ipDestino)
	if err != nil {
		responderJSON(w, http.StatusBadGateway, RespuestaPuente{
			Exito:   false,
			Mensaje: err.Error(),
		})
		return
	}
	responderJSON(w, http.StatusOK, RespuestaPuente{
		Exito:             true,
		Mensaje:           "Cierre Z emitido correctamente en la impresora fiscal.",
		NumeroComprobante: nroZ,
		PuntoVenta:        cfg.PuntoVentaNumero,
		RespuestasFiscal:  []string{resp},
	})
}
