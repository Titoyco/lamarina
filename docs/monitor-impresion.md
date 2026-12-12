# Monitor y Servicio de Impresión Unificado — La Marina Print Monitor v2.11

> **Ubicación del código fuente (Go):** [`puente-impresion/`](../puente-impresion/)  
> **Panel web de configuración:** `⚙️ Sistema → 🖨️ Impresoras y Monitor Local` (`/sistema/impresion`)  
> **Descarga directa desde la app:** `GET /sistema/impresion/descargar-monitor` (`LaMarina-PrintMonitor-Windows.zip`)

---

## 1. Propósito y Compatibilidad

**La Marina Print Monitor** es un servicio local escrito en Go que corre en cada PC de mostrador/caja y permite que la aplicación web (`https://app.tiendaslamarina.com.ar`) imprima de forma **silenciosa y simultánea en 4 impresoras distintas** sin cambiar la impresora predeterminada de Windows ni abrir diálogos de impresión:

- **Compatibilidad universal:** compilado con Go 1.20.14 (`GOARCH=386`, NT 6.1) — funciona en **Windows 7, Windows 8, Windows 10 y Windows 11 (32 y 64 bits)**.
- **Detección nativa de impresoras:** utiliza llamadas directas Win32 a `winspool.drv` (`EnumPrintersW` + `GetDefaultPrinterW`), sin depender de PowerShell ni WMI.
- **Puertos locales:**
  - Interfaz gráfica del Monitor y API HTTP local: `http://127.0.0.1:8585/` (usada en primer lugar por Chrome/Edge/Brave sin errores de certificado).
  - API HTTPS de respaldo: `https://127.0.0.1:8586/`.

---

## 2. Los 4 Canales Independientes

| Canal | Equipos Soportados | Protocolo / Motor | Comportamiento por defecto |
|---|---|---|---|
| **`fiscal`** | Controlador Fiscal **Hasar 2G** (ej. SMH/PT-250F) | HTTP/XML (`http://<IP>/fiscal.xml`) | Opción inicial: `🚫 Sin impresora` |
| **`etiquetas`** | **Zebra TLP 2844** / **Zebra GC420t** (50×25 mm / 50×23,5 mm) | EPL2 RAW (Code 39 con `*`, precio grande recuadrado, `Q <= 178` anti-etiqueta-blanca) o ZPL II vía `winspool.drv` / TCP IP | Opción inicial: `🚫 Sin impresora` |
| **`comandera`** | Impresoras térmicas 80mm / 58mm | ESC/POS RAW (con QR y corte) o PDF silencioso | Opción inicial: `🚫 Sin impresora` |
| **`documentos`** | **HP Láser** / **Epson** (Facturas Media A4, Pagarés, Recibos, Cierre Z) | **Motor CDP en caliente** (~160 ms HTML→PDF reutilizando Chrome/Edge persistente + CSS/imágenes offline) + cola FIFO no bloqueante hacia `SumatraPDF.exe` (incluido) | Opción inicial: `🚫 Sin impresora` |

### Validación Previa de Disponibilidad (HTTP `503`)
Antes de ejecutar cualquier trabajo, el Monitor valida si el canal está configurado como **`Sin impresora`** (`modo_conexion = "ninguna"`), si la impresora de Windows no existe o está `Offline`/con error, o si la IP no responde. En cualquiera de esos casos responde **HTTP 503** con `codigo: "SIN_IMPRESORA" | "IMPRESORA_NO_EXISTE" | "IMPRESORA_NO_DISPONIBLE"` y lo registra en la consola SSE en tiempo real.

---

## 3. Evolución Técnica Reciente (v2.2 → v2.11)

- **v2.11 (Alta Velocidad A4/Pagaré):** Motor **Chrome DevTools Protocol (CDP) persistente en caliente** (`pdf_engine.go`) precalentado al iniciar el servicio (baja la conversión HTML→PDF de `8.000–50.000 ms` en frío a **`~160 ms`**), cola FIFO de spooler no bloqueante (libera la pantalla de caja en `< 1.2s` incluso en impresoras Wi-Fi o compartidas por red `\\PC\...` y evita el doble envío WinRT cuando `SumatraPDF.exe` está presente), eliminación de `cdn.tailwindcss.com` (reemplazado por CSS local compilado con Vite) e incrustación automática en memoria de hojas CSS e imágenes/QR como `data:image/png;base64` en `print-monitor-client.js` (0 peticiones de red al renderizar).
- **v2.10:** Corregido el XML de Cierre Diario Z Hasar 2G (`<CerrarJornadaFiscal><Reporte>ReporteZ</Reporte></CerrarJornadaFiscal>`) y agregada búsqueda en `ProgramW6432` para detectar Edge/Chrome/Brave de 64 bits desde el ejecutable de 32 bits en Windows 10/11.
- **v2.9:** Ítems con bonificación del 100% se imprimen en el ticket fiscal Hasar a `$0.00` (`(BONIF 100%)` con fallback `<ImprimirTextoFiscal>` no cancelante) y ajuste fino de altura EPL2 (`barH = 58/50`, `Font 2`, `Q <= 178`) para eliminar saltos de etiqueta en blanco.
- **v2.8:** Soporte explícito de `accion = "nota_credito"` (`TiqueNotaCreditoA/B/C` + `<CargarDocumentoAsociado>`), prorrateo exacto al centavo de descuentos parciales/globales desde `VentaController::buildHasarPayload()` y 4 decimales en `PrecioUnitario`.
- **v2.5–v2.7:** Etiquetas Zebra con precio grande recuadrado estilo La Marina, Code 39 clásico con `*` a ambos lados (compatible con lectores antiguos), doble grosor `2:4` (45 mm) y soporte de cantidad nativa `P<N>`.
- **v2.2–v2.3:** Deshabilitación de *QuickEdit Mode* en consola CMD (evita congelamientos al hacer clic en la ventana), `stdout` asíncrono, consulta directa `O(1)` por impresora y `SumatraPDF.exe` 32-bit empaquetado.

---

## 4. Auto-Impresión Post-Venta desde el POS

Al confirmar una factura en `/ventas/crear` cuando el Monitor está corriendo (`public/js/print-monitor-client.js`):
1. **Terminal Hasar 2G (`fiscal_hasar`):** emite el ticket fiscal automáticamente en la Hasar 2G y, si es **Crédito Personal**, envía automáticamente el **Pagaré** al canal **Documentos** (sin imprimir factura duplicada en láser).
2. **Terminal ARCA (`arca_wsfe`):** envía automáticamente la **Factura** al canal **Documentos** (Media A4) o **Comandera** (Ticket 80mm) y, si es **Crédito Personal**, envía a continuación el **Pagaré** de forma secuencial al canal **Documentos**.
3. Respeta siempre las preferencias guardadas en `/sistema/impresion` (*Servicio Propio* vs *Windows/Navegador*).

---

## 5. Instalación en una PC Nueva (1 Clic)

1. Ingresar a **⚙️ Sistema → 🖨️ Impresoras y Monitor Local** (`/sistema/impresion`) y presionar **`⬇️ Descargar Monitor PC (.zip)`**.
2. Descomprimir `LaMarina-PrintMonitor-Windows.zip` en `C:\LaMarina-PrintMonitor\`.
3. Ejecutar **`INICIAR_MONITOR.bat`** (abre el servicio en `:8585`/`:8586` y la ventana gráfica del Monitor).
   - *Si cerrás la ventana del navegador sin querer:* ejecutá **`ABRIR_VENTANA_MONITOR.bat`** (o apretá `M` + `Enter` en la consola negra) sin reiniciar el servicio.
4. Configurar en la interfaz del Monitor (`http://127.0.0.1:8585/`) las impresoras de esa terminal (dejando en `🚫 Sin impresora` los canales que no existan en ese puesto) y probar cada canal con **`🧪 Probar`**.
5. En el sistema web (`/sistema/impresion`), seleccionar **`🟢 Servicio Propio (Monitor Local)`** para los comprobantes que maneje el Monitor en esa PC.

---

## 6. Compilación y Pruebas del Servicio Go

```powershell
cd c:\wamp64\www\laravel\creditos\puente-impresion
go test ./...
$env:GOOS="windows"; $env:GOARCH="386"
go build -o LaMarina-PrintMonitor.exe .
```
