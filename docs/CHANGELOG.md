# Registro de Cambios (CHANGELOG) — Tiendas La Marina

Todos los cambios relevantes del sistema se documentan cronológicamente en este archivo, indicando fecha, descripción y archivos principales afectados.

---

## [5.2.2] — 2026-12-12

### Agregado
- **Importación de ventas de contingencia desde `db.mdb` (Ushuaia - San Martín) y confirmación fiscal Hasar 2G:**
  - Nuevo comando idempotente `php artisan app:importar-contingencia-san-martin` (`ImportarContingenciaSanMartinCommand.php`) + paquete portable `database/data/contingencia_san_martin_2026_12_12.json` con las 4 ventas del corte de internet del `12/12/2026` (`OP 834095` a `834098`, 11 renglones / 12 artículos): vincula clientes/tarjetas (`Efectivo`, `Visa Débito Electron`, `Visa`, `Naranja`), descuenta stock auditado en `productos_stock` / `productos_movimientos` de San Martín (`US`) y marca las ventas como `⏳ PEND. HASAR`.
  - Nuevo endpoint `POST /ventas/{venta}/confirmar-emision-hasar` (`VentaController::confirmarEmisionHasar`) integrado con el botón **`🖨️ Mandar a Hasar`** en `/ventas/{id}`: al imprimir el ticket en la Hasar 2G actualiza automáticamente el número fiscal oficial (`00007-00102XXX`), quita la etiqueta `⏳ Pendiente Emitir en Hasar` y previene reimpresiones fiscales accidentales.

## [5.2.1] — 2026-12-12

### Optimizado
- **Monitor de Impresión v2.11 — Aceleración extrema de Documentos A4 / Pagarés / Facturas Digitales:**
  - Nuevo **motor PDF persistente en caliente vía Chrome DevTools Protocol (`puente-impresion/pdf_engine.go`)** precalentado al iniciar el servicio: elimina el arranque en frío de navegador y creación de perfil por comprobante, reduciendo la conversión HTML → PDF de `8–50s` a **`~160 ms`**.
  - **Cola FIFO de spooler no bloqueante:** valida disponibilidad de la impresora en `< 2ms` y renderiza el PDF al instante; en impresoras USB responde completado en `< 1s` y en impresoras Wi-Fi o compartidas por red (`\\PC\...`) libera la caja de inmediato (`~1.2s`) mientras el worker completa el envío sin duplicar trabajos WinRT encima de `SumatraPDF.exe`.
  - **HTML 100% offline para impresión:** reemplazado `cdn.tailwindcss.com` (400 KB externos) por CSS local compilado (`@vite`) en `ventas/imprimir.blade.php` y `recibos/imprimir.blade.php`; `public/js/print-monitor-client.js` incrusta automáticamente reglas CSS e imágenes/QR (`data:image/png;base64`) antes de enviarlas al Monitor.
- **Regla de ingeniería:** registrada regla permanente de optimización de tokens en `.agents/rules/token_efficiency.md`.

## [5.2.0] — 2026-12-12

### Corregido
- **POS Factura A / NC A:** ahora toma el **CUIT** del legajo (campo `cuit`) y no solo el DNI; el POS lo recibe en la búsqueda e `info-credito` y envía el CUIT como documento. Archivos: `VentaController.php`, `ventas/create.blade.php`.

### Agregado
- **POS: Condición ante IVA del receptor** — selector junto a los botones de comprobante (Factura A: Resp. Inscripto, Monotributista, Monotrib. Social/Promovido; Factura B: Consumidor Final, IVA Exento, No Alcanzado). Se guarda en `ventas.datos_fiscales.condicion_iva_receptor` y se envía a ARCA (`CondicionIVAReceptorId`, también en NC) y a la Hasar 2G (`responsabilidad` I/M/E/C). Se muestra en las impresiones A4/A5.
- Archivos: `VentaController.php`, `ArcaWsfeService.php`, `Venta.php`, `ventas/create.blade.php`, `ventas/imprimir.blade.php`, `tests/Feature/SistemaReportesYAbmTest.php`.

## [5.1.0] — 2026-12-11

### Agregado
- **Reestructuración integral de documentación en `/docs`:** creación de `docs/ESPECIFICACIONES.md`, `docs/MANUAL_USUARIO.md`, `docs/CHANGELOG.md`, `docs/monitor-impresion.md` y consolidación de arquitectura en `docs/arquitectura/`. Endurecimiento de `.gitignore` para claves/certificados (`*.key`, `*.csr`, `*.crt`, `*copia.env`).
- **Tests PHPUnit para módulos recientes:** `tests/Feature/ConsultaPublicaTest.php` y `tests/Feature/SistemaReportesYAbmTest.php`.
- **Consulta Pública de Estado de Cuenta por DNI (`/consulta`):** acceso público sin login protegido contra SQLi, XSS (CSP `default-src 'none'`), bots (honeypot) y fuerza bruta (`throttle` + `RateLimiter`), con 4 cuadros de colores (`TOTAL DEUDA`, `ATRASADO`, `INTERESES`, `A PAGAR`), `LÍMITE`/`DISPONIBLE`, proyección `MES 1`..`MES 4`, **Últimos Informes del Banco** (última fecha registrada) y **envío por correo electrónico** autocompletado y editable con firma HMAC temporal (`POST /consulta/enviar-mail`).
  - *Archivos:* `app/Http/Controllers/ConsultaPublicaController.php`, `resources/views/consulta/index.blade.php`, `resources/views/emails/consulta-estado-cuenta.blade.php`, `routes/web.php`.
- **Listado ABM de Comentarios de Clientes (`/sistema/comentarios-clientes`):** consulta, alta con buscador AJAX, edición y baja centralizada con filtros por jurisdicción (Chubut/TDF), sucursal, fechas y texto.
  - *Archivos:* `app/Http/Controllers/ClienteComentarioController.php`, `resources/views/sistema/comentarios_clientes/index.blade.php`.
- **Listado de Devoluciones Bancarias TDF y Chubut (`/sistema/devoluciones-banco`):** consulta histórica unificada BTF/BCH con cliente, fecha, código/resultado, monto, KPIs resumen y exportación CSV.
  - *Archivos:* `app/Http/Controllers/DevolucionBancoListadoController.php`, `resources/views/sistema/devoluciones_banco/index.blade.php`.
- **Panel Lateral en Estado de Cuenta (`/clientes/{id}/estado-cuenta`):** columna fija a la derecha con *Último Estado del Banco* (código, descripción, fecha, último débito `ACE`/`099`, cobranza y CBU/Cta.) y *Comentarios* con alta/edición/baja inline.
  - *Archivos:* `app/Http/Controllers/ClienteController.php`, `resources/views/clientes/estado-cuenta.blade.php`.
- **Informe Completo de Clientes para Excel `.xlsx` (`/sistema/informe-clientes`):** generador nativo OOXML sin dependencias externas (`SimpleXlsxWriter`), selector Chubut / TDF / Todos, 1 fila por cliente, 17 columnas con encabezados cortos (≤ 10 caracteres), DNI/CBU como texto exacto y comentarios unificados en una sola celda (`fecha: comentario`).
  - *Archivos:* `app/Services/SimpleXlsxWriter.php`, `app/Http/Controllers/InformeClientesController.php`, `resources/views/sistema/informe_clientes/index.blade.php`, `resources/views/clientes/index.blade.php`.
- **Auto-impresión post-venta en Monitor (POS):** al emitir con Monitor activo, despacha automáticamente la Factura (Hasar 2G o Láser/Comandera según el facturador) y en secuencia el Pagaré de Crédito Personal, con badges de estado en vivo y prevención de doble impresión con `Enter`.
  - *Archivos:* `public/js/print-monitor-client.js`, `resources/views/ventas/create.blade.php`, `resources/views/ventas/imprimir.blade.php`, `resources/views/creditos/pagare.blade.php`.
- **Preservación de búsqueda y filtros de Stock al editar productos:** guarda la URL filtrada en `session('productos_index_url')` + `return_to`, añade botón primario *Guardar y Volver a la Búsqueda* y marca visual `✓ Editado` en el listado.
  - *Archivos:* `app/Http/Controllers/ProductoController.php`, `resources/views/productos/form.blade.php`, `resources/views/productos/show.blade.php`, `resources/views/productos/index.blade.php`.

### Corregido
- **Error 500 en `/productos/nuevo`:** eliminadas referencias indebidas a `$request` dentro de `ProductoController::create()` y `historialMovimientos()`.
- **Discrepancia de precio en etiquetas de Stock:** `imprimirEtiqueta()`, `imprimirEtiquetasLote()` y `StockMovimientoController` priorizan siempre `productos.precio_venta`, y `Producto::booted()` sincroniza `productos_stock.precio_venta` automáticamente al cambiar el precio.
- **Ruptura de HTML al editar producto (`/productos/{id}/editar`):** movido `x-data` de `productos/form.blade.php` a función `<script> productoFormIdentificacion()`.
- **Bloqueo erróneo de límite crediticio:** `Cliente::getLimiteEfectivoAttribute()` prioriza siempre `clientes.limite` sobre filas auto-referenciadas viejas de `cliente_autorizados.limite_aut` (`$500`), sincronizando `limite_aut` al modificar límites.
- **Visibilidad en Stock:** agrandado 100% (28×28 px) el ícono de impresora de etiquetas en `productos/index.blade.php`.

---

## [5.0.0] — 2026-12-10

### Agregado
- **Hub ABM de Tablas Auxiliares en `⚙️ Sistema`:** reorganización de `/sistema` en dos bloques (Tablas Auxiliares ABM + Operación/Seguridad/Bancos), incorporación directa de Categorías (`/categorias`) y Medios de Pago (`/sistema/medios-pago`), y nuevos ABM completos para **Estados Bancarios** (`/sistema/estados-banco`) y **Condiciones de IVA** (`/sistema/condiciones-iva`).
  - *Archivos:* `app/Http/Controllers/CondicionIvaController.php`, `app/Http/Controllers/EstadoBancoController.php`, `resources/views/sistema/index.blade.php`, `resources/views/sistema/estados_banco/index.blade.php`, `resources/views/sistema/condiciones_iva/index.blade.php`, `resources/views/categorias/index.blade.php`.
- **Buscador interactivo de Proveedores por letra/nombre:** combobox Alpine.js ordenado A–Z (nombre primero + badge `[legajo]`, búsqueda insensible a acentos por letra inicial o legajo) en alta/edición de productos y remitos.
  - *Archivos:* `resources/views/productos/create.blade.php`, `resources/views/productos/form.blade.php`, `resources/views/proveedores/remitos/create.blade.php`, `resources/views/productos/index.blade.php`, `resources/views/proveedores/remitos/index.blade.php`.

### Corregido
- **Monitor de Impresión Go v2.10:** corregido XML de Cierre Diario Z Hasar 2G (`<CerrarJornadaFiscal><Reporte>ReporteZ</Reporte></CerrarJornadaFiscal>`) y detección de Chrome/Edge/Brave 64-bit (`ProgramW6432`) desde binario 32-bit WOW64.
- **Sincronización Chubut (`app:export-chubut-sync` / `app:apply-chubut-sync`):** recuperado `saldo_actual` en 3.137 cuotas vigentes/futuras con `A_PAGAR = 0` en BD legacy (`$0,00` diferencia de cartera) y alineado el lote activo de Chubut a `variables.PRESENTACION - 1` (`#106` = Este Mes).

---

## [4.9.0] — 2026-12-09

### Agregado
- **Impresión instantánea de etiquetas en Remitos:** por renglón (`🏷️ (N)` / `🏷️ +dif` / `✓ (N)` respetando precio editado `?precio=`), en lote completo/pendientes y automática al crear artículos en Alta Rápida.
- **Regla provisoria de respaldo Antártida → San Martín (`StockFallbackService`):** descuenta automáticamente faltantes de Antártida desde San Martín con traslado auditado y toggle en 1 clic desde `/sistema`.
- **Compensación automática Saldo a Favor ↔ Cuenta Corriente + cobro combinado multipago en Cta. Cte.**
- **Monitor de Impresión Go v2.2 → v2.9:** binario universal Win 7–11 (`GOARCH=386`, Win32 `EnumPrintersW` nativo), `SumatraPDF.exe` 32-bit embebido, anti-congelamiento QuickEdit CMD, Zebra Code 39 con `*`, precio grande recuadrado, altura EPL2 anti-etiqueta-blanca, descuentos 100% (`$0.00`) / parciales / globales en Hasar 2G y `TiqueNotaCredito` con `<CargarDocumentoAsociado>`.

### Corregido
- Evitado reenvío duplicado a Hasar 2G al imprimir Pagaré o Media A4 desde el modal de éxito POS y respetado `LaMarinaPrint` desde el botón global de impresión del modal.
- Acotado el visor de cámara en `/movil/traslados` a `185px` centrado en el lector de códigos.
- Recuperadas cuotas atrasadas impagas de Ushuaia (`CUOTA_ATRASADA`/`ATRASADO` de `db.mdb`) sin sobrescribir cobros registrados en Laravel.

---

## [4.8.0] — 2026-12-08

### Agregado
- **Módulo Móvil Independiente de Traslados con Cámara (`/movil/traslados`):** escáner de códigos de barra con cámara trasera, linterna, beep y aprobación unitaria/lote con botón *Deshacer*.
- **Modo App de Escritorio (PWA):** `public/manifest.webmanifest` y Modal Universal (`window.openAppModal`) eliminando pestañas externas.
- **Descarga en 1 clic del Monitor de Impresoras (`/sistema/impresion/descargar-monitor`):** empaquetado ZIP automático (`LaMarina-PrintMonitor-Windows.zip`).
- **Ciclo seguro 3 estados en Envíos Bancarios (`/bancos/envios`):** `borrador` → `enviado` → `parcial`/`conciliado`, formatos oficiales BTF `.prn` / `OUTDBE` y BCH `.txt` / `.rendi`, condonación de mora post-corte día 20 y etiqueta `📤 Enviado al cobro` en Estado de Cuenta.
- **Mejoras en Clientes y Créditos:** columna `A Pagar (Mes)` con semáforo de mora, menú resaltado, transferencia de crédito entre clientes, movimiento de presentación (`-1` / `Al Mes Actual` / `+1`) y acceso directo `📊 Estado de Cuenta` en POS.
- **Comandos de regularización y sincronización:** `app:export-chubut-sync`, `app:apply-chubut-sync`, `app:descontar-antartida-de-san-martin`, `app:descontar-ventas-antartida`.
