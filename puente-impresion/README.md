# La Marina — Monitor y Servicio de Impresión Unificado (v2.11)

Servicio local en Go (`HTTP :8585` / `HTTPS :8586`) compatible con **Windows 7, 8, 10 y 11 (32 y 64 bits)** para impresión directa multicanal desde la aplicación web de Tiendas La Marina:

- **Canal Fiscal:** Hasar 2G vía HTTP/XML (Facturas A/B/C, Notas de Crédito con documento asociado, bonificaciones 100% en `$0.00` y Cierre Diario Z `<Reporte>ReporteZ</Reporte>`).
- **Canal Etiquetas:** Zebra TLP 2844 / GC420t en EPL2/ZPL RAW (Code 39 con `*`, precio grande recuadrado, `Q <= 178` anti-etiqueta-blanca).
- **Canal Comandera:** Tickets térmicos 80mm / 58mm ESC/POS con QR y corte.
- **Canal Documentos:** Facturas Media A4, Pagarés, Recibos y Cierres Z de alta velocidad (**motor CDP persistente en caliente ~160 ms** + cola FIFO hacia `SumatraPDF.exe`).

> 📘 La documentación técnica y operativa completa se mantiene centralizada en [`docs/monitor-impresion.md`](../docs/monitor-impresion.md) y [`docs/ESPECIFICACIONES.md`](../docs/ESPECIFICACIONES.md).

## Ejecución y Compilación
- **Iniciar en PC de caja:** doble clic en `INICIAR_MONITOR.bat`.
- **Reabrir ventana del Monitor sin reiniciar:** `ABRIR_VENTANA_MONITOR.bat` o `M` + `Enter` en la consola.
- **Tests Go:** `go test ./...`
- **Compilar binario universal 32-bit:** `$env:GOOS="windows"; $env:GOARCH="386"; go build -o LaMarina-PrintMonitor.exe .`
