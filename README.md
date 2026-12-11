# Tiendas La Marina — Sistema de Gestión Comercial, Facturación y Créditos

Sistema integral desarrollado en **Laravel**, **Blade**, **Tailwind CSS v3** y **Alpine.js** para la administración comercial, facturación en punto de venta (POS), control de stock multiesucursal, gestión de créditos personales y control estricto de cajas y cierres Z.

---

## 🏢 Sucursales y Jurisdicciones Fiscales

El sistema gestiona de forma diferenciada la facturación y los datos fiscales según la sucursal activa:

1. **Sucursal Chubut (Trelew - Centro):**
   - **Nombre de Fantasía:** La Marina
   - **Razón Social:** Tiendas la Marina SAS
   - **CUIT:** 30-71699602-2
   - **Domicilio Comercial:** Rivadavia 249, Trelew, Chubut
   - **Página Web:** [www.tiendaslamarina.com.ar](https://www.tiendaslamarina.com.ar)

2. **Sucursal Tierra del Fuego (Ushuaia):**
   - **Nombre de Fantasía:** La Marina
   - **Razón Social:** BARZINI GUILLERMO ENRIQUE
   - **CUIT:** 20-11474524-4
   - **Domicilio Comercial:** San Martín 1255, Ushuaia, Tierra del Fuego
   - **Página Web:** [www.tiendaslamarina.com.ar](https://www.tiendaslamarina.com.ar)

---

## 📚 Documentación Centralizada (`/docs`)

Toda la documentación técnica, operativa y de historial del proyecto se mantiene centralizada y actualizada en la carpeta [`docs/`](docs/):
- 📘 [**docs/MANUAL_USUARIO.md**](docs/MANUAL_USUARIO.md): Manual operativo **Versión 5.1 (Diciembre 2026)** para cajeros, stock, cobranzas, bancos, consulta pública `/consulta` y administración.
- 📐 [**docs/ESPECIFICACIONES.md**](docs/ESPECIFICACIONES.md): Arquitectura completa, stack, base de datos (41 tablas), servicios, seguridad, endpoints y pruebas.
- 📝 [**docs/CHANGELOG.md**](docs/CHANGELOG.md): Registro cronológico de cambios, versiones y archivos afectados.
- 🖨️ [**docs/monitor-impresion.md**](docs/monitor-impresion.md): Guía técnica y operativa del Monitor Local Go **v2.10** (Windows 7–11, Hasar 2G, Zebra, Comandera, Láser/Epson).
- 🏗️ **Arquitectura Detallada:** [`docs/arquitectura/modelos-y-bd.md`](docs/arquitectura/modelos-y-bd.md) · [`docs/arquitectura/rutas-y-controladores.md`](docs/arquitectura/rutas-y-controladores.md) · [`docs/arquitectura/guia-ui.md`](docs/arquitectura/guia-ui.md).

---

## 🚀 Módulos Principales del Sistema

### 1. Punto de Venta (POS) & Comprobantes
- Emisión ágil de comprobantes (Factura A/B/C, Ticket, Remito, Presupuesto, Nota de Crédito y Cambio Directo) con selección de medios de pago:
  - Efectivo, Tarjeta de Débito, Tarjeta de Crédito, Crédito Personal, Cuenta Corriente, Dinero en Cuenta (Saldo a Favor), Transferencia Bancaria / QR y Multipago.
- **Layout Optimizado para Mostrador:** Al ingresar al POS se visualiza directamente el área de facturación; el resumen de **Caja Abierta** queda al pie de la página (manteniendo arriba solo las alertas bloqueantes cuando la caja está cerrada o tiene un Cierre Z anterior pendiente).
- **Faltantes de Stock sin Interrupciones y Alta/Baja Automática:** Al escanear artículos sin stock suficiente en facturación normal, el POS los carga marcándolos visualmente como `⚠️ FALTANTE` sin frenar prenda por prenda. Al presionar **Facturar**, presenta un único resumen para revisar todo y, al confirmar (`auto_ajustar_stock`), registra atómicamente el alta por recuento y la baja por venta en los movimientos de stock.
- **Presupuestos con Precios Congelados y Facturación Selectiva:** Permite emitir presupuestos con descuentos por artículo y descuento general (sin exigir caja ni mover stock), y luego seleccionar desde **Comprobantes** qué artículos y cantidades facturar manteniendo exactamente los precios presupuestados, con trazabilidad parcial/completa y liberación automática al anular.
- **Cambio / Devolución Directo en POS:** Opera tanto con clientes registrados como **Consumidor Final** (sin cargar cliente), registrando siempre **dos comprobantes vinculados** (Nota de Crédito por lo devuelto + Nueva Venta por lo llevado) y facturando ante ARCA/Hasar **únicamente la diferencia** sin duplicar caja.
- **Navegación Cruzada en Comprobantes:** El menú principal agrupa facturas, remitos, presupuestos y devoluciones bajo **🧾 Comprobantes**, con enlaces clickeables desde cada comprobante hacia productos, legajo del cliente, **Estado de Cuenta** (especialmente en Crédito Personal / Cta. Cte. / Saldo a Favor) y turno de caja.

### 2. Control de Cajas, Turnos y Cierres Z
- **Apertura de Jornada:** Ingreso obligatorio del fondo inicial en efectivo antes de operar.
- **Movimientos Manuales Justificados:**
  - **Retiros / Egresos:** Para pago de fletes, insumos o adelantos con motivo obligatorio y comprobante opcional.
  - **Ingresos Extras:** Para sencillo adicional o cobros directos con motivo obligatorio.
- **Arqueo y Cierre Z:**
  - Cálculo automático:
    $$\text{Efectivo Teórico} = \text{Fondo Inicial} + \text{Ventas Efectivo} + \text{Ingresos} - \text{Retiros}$$
  - Ingreso de dinero contado y determinación en tiempo real del **Fallo de Caja** (sobrante o faltante).
- **Comprobantes Imprimibles:** Emisión de Cierre Z en formato **Ticket Térmico de 80mm** y hoja **A4**.
- **Histórico por Medios de Pago:** Reporte consolidado por rango de fechas y sucursal.

### 3. Créditos Personales, Cuentas Corrientes y Débitos Bancarios
- **Separación Estricta entre Crédito Personal y Cuenta Corriente:**
  - **Crédito Personal (`credito_personal`):** Medio de pago financiado en cuotas fijas (1 a 12) que da de alta un `Credito` + `Cuota`s + Pagaré imprimible con interés del lote activo y débito bancario/ventanilla.
  - **Cuenta Corriente (`cuenta_corriente`):** Cuenta abierta sin cuotas ni pagaré donde la mercadería se entrega y **se factura en el momento**, quedando el saldo abierto (`clientes.saldo < 0`) pendiente de pago (ej. a fin de mes).
  - **Cancelación Flexible de Cuenta Corriente:** Cuando el cliente viene a pagar su Cuenta Corriente (total o parcialmente desde **Estado de Cuenta**), puede abonar con **cualquier medio de pago**: Efectivo, Tarjeta Débito/Crédito, Transferencia/QR, Dinero en Cuenta (`saldo_a_favor`) o **Crédito Personal** (generando `Credito` + `Cuota`s + Pagaré + `Recibo` **sin volver a facturar**, con anulación reversible siempre que no existan cuotas pagadas).
- Registro y evaluación crediticia de clientes (titulares y autorizados), con límite consolidado entre Créditos Personales y Cuenta Corriente (`clientes.saldo`), columna **`A Pagar (Mes)`** en el listado de clientes con semáforo de mora (**verde** al día / **rojo** con mora), acciones resaltadas **Estado de Cuenta** y **Cobrar** en el menú del cliente, acceso directo **`📊 Estado de Cuenta`** al buscar o seleccionar cliente en el POS, y operaciones avanzadas sobre créditos: **transferencia de crédito entre clientes** y **movimiento de presentación (`-1` adelantar / `Al mes en curso` / `+1` correr)** con auditoría en `cliente_novedades`.
- Control de límites disponibles, cálculo de cuotas e intereses de financiación, y cierre de presentaciones (corte Ushuaia día 19 / apertura día 20).
- Cobranza de cuotas y Cuenta Corriente con recibos oficiales, permitiendo abonar con **Dinero en Cuenta (`saldo_a_favor`)** con reversión automática al anular recibos.
- **Sincronización Quirúrgica San Martín (`db.mdb` → Donweb) y Chubut (`lamarina.zip` → Donweb):** Comandos portables `app:export-san-martin-mdb` / `app:apply-san-martin-sync` (productos, stock `US`, clientes/cuentas corrientes, créditos/cuotas, ventas+ítems y cobros Cta. Cte./recibos), `app:descontar-antartida-de-san-martin` / `app:descontar-ventas-antartida` (regularización auditada de stock entre `US` y `UA` desde el 03/12/2026), `app:export-btf-devoluciones` / `app:import-btf-devoluciones` y **`app:export-chubut-sync` / `app:apply-chubut-sync`** (actualización quirúrgica e idempotente de Chubut `TW`/`IN`: presentaciones, clientes con `estado_banco`, autorizados, créditos con lote origen exacto, cuotas incluyendo `RE`/`DE`, recibos, novedades, devoluciones BCH 2026 `rendis` y correlativos, sin alterar Ushuaia).
- **Envíos y Devoluciones Bancarias (`/bancos/envios`) — Flujo Seguro 3 Estados y Formatos Oficiales BTF/BCH:**
  - **Ciclo seguro a prueba de fallas (`borrador` → `enviado` → `parcial`/`conciliado`):** Generar una presentación crea primero un **Borrador** editable/eliminable sin tocar `cuotas` ni pisar presentaciones anteriores. Al presionar **«Confirmar Envío al Banco»** se congela la foto de intereses/saldos, se marcan oficialmente las cuotas como **`📤 Enviado al cobro`** (visible en el Estado de Cuenta y detalle del Crédito) y se bloquea confirmar un segundo envío del mismo banco mientras existan registros pendientes.
  - **Condona automáticamente la mora post-corte (día 20):** Cuando la devolución bancaria llega después del cierre de lote y vuelve **Cobrado (`099`/`ACE`)**, bonifica automáticamente la mora devengada después del envío dejando la cuota saldada en `$0,00` (conservando la mora intacta en rechazos y acreditando a **Dinero en Cuenta** si ya se había cobrado en sucursal).
  - **Archivos Oficiales y Priorización:** **BTF (Ushuaia — Ente 148)** consolida todos los créditos del cliente en 1 registro con fecha de presentación y tope opcional, exporta el archivo oficial **`.prn` 132 chars ANSI CR+LF** (DBE v2.51) e importa **`OUTDBE-*`** automáticamente. **Banco del Chubut (BCH — CUIT 30-71699602-2)** aplica la priorización estratégica de 10 niveles por crédito/cuota con 3 fechas de vencimiento, tope individual (`$500.000`) y tope total (`$160.000.000`), exporta **`.txt` 250 chars V2** con trailer `T` + **Nota de Presentación** imprimible e importa **`.rendi`** automáticamente.

### 4. Control de Inventario, Stock Multiesucursal, Impresión Unificada y Accesibilidad Visual
- Catálogo de productos, códigos de barra, categorías y subcategorías, con **buscador interactivo de proveedores por letra/nombre primero** (además de código/legajo, con navegación `↑`/`↓`/`Enter`) en el alta/edición de productos (`productos/create`, `productos/form`) y en la carga de remitos (`proveedores/remitos/create`).
- **Tablas Auxiliares y Catálogos del Sistema (ABM Unificado en `/sistema`):** acceso centralizado en **⚙️ Sistema** para el alta, baja y modificación de todas las tablas maestras del sistema: **Categorías y Subcategorías de Stock** (`/categorias`), **Medios de Pago** (`/sistema/medios-pago`), **Estados Bancarios** (`/sistema/estados-banco`), **Condiciones de IVA** (`/sistema/condiciones-iva`), **Localidades y Provincias** (`/sistema/ubicaciones`), **Sucursales** (`/sistema/sucursales`), **Puntos de Venta** (`/sistema/puntos-venta`), **Proveedores / Fabricantes** (`/proveedores`) y **Comentarios de Clientes** (`/sistema/comentarios-clientes`), más **Listado de Devoluciones Bancarias TDF/Chubut** (`/sistema/devoluciones-banco`) e **Informe Excel nativo `.xlsx` de Clientes** (`/sistema/informe-clientes`, selector Chubut/TDF/Todos, 1 fila por cliente, 17 encabezados cortos ≤ 10 caracteres y comentarios unificados en una sola celda). En el **Estado de Cuenta** (`/clientes/{id}/estado-cuenta`), un panel lateral fijo exhibe a simple vista el **Último Estado del Banco** (con fecha del último débito `ACE`/`099`) y el timeline de **Comentarios del Cliente** con alta/edición rápida.
- Control de stock por sucursal con traslados inter-sucursales, remitos de proveedor con **impresión instantánea de etiquetas Zebra/modal en plena carga** (por renglón respetando cantidad y precio de venta recién editado, en lote completo/pendientes y de forma automática al dar de alta artículos nuevos), **módulo móvil independiente con escáner de cámara (`/movil/traslados`)** diseñado para celulares (escaneo de códigos de barra con cámara trasera + linterna + beep, traslado rápido San Martín → Antártida en 1 toque o por lote, modo solo ingreso y botón *Deshacer*), **regla provisoria de respaldo Antártida → San Martín (`StockFallbackService`, activable/desactivable en 1 clic desde `/sistema`)** que descuenta automáticamente de San Martín cuando Antártida vende o entrega un cambio sin stock local suficiente (con traslado auditado y restitución a San Martín si se anula la factura), y menú contextual rápido por prenda para **Ajustar Stock por Recuento** (`Fijar` / `Sumar` / `Descontar`) y **Ver Historial de Movimientos** (enlaces directos a cada comprobante y remito).
- **Monitor y Servicio de Impresión Unificado v2.10 (`puente-impresion/` + `/sistema/impresion`):** Amplía el puente Hasar 2G en Go (`HTTP :8585` / `HTTPS :8586`) en un único monitor gráfico **universal compatible con Windows 7, 8, 10 y 11 (32 y 64 bits)** compilado con Go 1.20.14 (`GOARCH=386`, NT 6.1) y detección de impresoras 100% nativa vía Win32 `winspool.drv`. Soporta auto-impresión secuencial post-venta desde el POS (Factura Hasar 2G o ARCA Láser/Comandera + Pagaré), Cierre Z Hasar 2G (`<Reporte>ReporteZ</Reporte>`), bonificaciones 100% en `$0.00`, Notas de Crédito con `<CargarDocumentoAsociado>`, etiquetas Zebra Code 39 con `*` anti-salto-blanco y descarga en 1 clic (`LaMarina-PrintMonitor-Windows.zip`). Ver [`docs/monitor-impresion.md`](docs/monitor-impresion.md).
- **Consulta Pública de Estado de Cuenta por DNI (`/consulta`):** acceso público sin login, autocontenido sin JS (CSP `default-src 'none'`), protegido con CSRF, honeypot, validación estricta solo dígitos, rate limiting y firma HMAC temporal para envío por correo electrónico editable. Muestra nombre, 4 cuadros de colores (`TOTAL DEUDA`, `ATRASADO`, `INTERESES`, `A PAGAR`), `LÍMITE`/`DISPONIBLE`, proyección `MES 1`..`MES 4` y los últimos informes del banco de la última fecha.
- **Alto Contraste en Modo Claro y Modo Oscuro + App de Escritorio (PWA sin Ventanas Emergentes):** Reglas globales en `resources/css/app.css` garantizan en todos los formularios campos oscuros (`#020617`) con texto blanco en modo oscuro y texto oscuro (`#0f172a`) sobre fondo blanco en modo claro. Incluye `public/manifest.webmanifest` (`display: standalone`) y un **Modal Universal de Aplicación (`window.openAppModal` / `data-app-modal` / `data-app-modal-embed`)** en `layouts/app.blade.php` para que todas las impresiones, pagarés, etiquetas y consultas desde el POS (Estado de Cuenta, Presupuestos) se abran dentro de la misma ventana sin disparar pestañas externas.

### 5. Copias de Seguridad (Backup y Restauración)
- Generación de respaldos íntegros de la base de datos descargables en `.zip`.
- **Restauración Protegida:** Requiere permisos de administrador o `superuser` y ejecuta automáticamente un auto-backup preventivo antes de sobrescribir cualquier tabla.

### 6. Seguridad y Despliegue
- **Login Seguro:** Acceso restringido por usuario y contraseña encriptada (Bcrypt) sin listas desplegables expuestas.
- **Superusuario Secreto:** Usuario de rescate `superuser` invisible en listados administrativos.
- **Forzado de HTTPS:** Regla en `AppServiceProvider` para entorno de producción en `https://app.tiendaslamarina.com.ar`.

---

## 🛠️ Especificaciones Técnicas

La documentación técnica detallada se encuentra en [`docs/`](docs/):
- [`docs/ESPECIFICACIONES.md`](docs/ESPECIFICACIONES.md): Arquitectura general, servicios, seguridad, comandos Artisan y pruebas.
- [`docs/arquitectura/modelos-y-bd.md`](docs/arquitectura/modelos-y-bd.md): Modelos Eloquent, esquemas de base de datos, relaciones y reglas de integridad.
- [`docs/arquitectura/rutas-y-controladores.md`](docs/arquitectura/rutas-y-controladores.md): Tabla completa de rutas, controladores, validaciones y lógica de negocio.
- [`docs/arquitectura/guia-ui.md`](docs/arquitectura/guia-ui.md): Lineamientos visuales, componentes Blade, diseño responsivo, Alpine.js y formatos de impresión.
- [`docs/CHANGELOG.md`](docs/CHANGELOG.md): Registro cronológico de cambios.

---

## 💻 Despliegue en Servidor de Producción

### Datos de Conexión del Servidor
- **Acceso SSH / SCP:** `root@app.tiendaslamarina.com.ar` (Host VPS interno: `vps-4866941-x`)
- **Ruta de la Aplicación:** `/var/www/html/app`
- **Dominio de Producción:** [https://app.tiendaslamarina.com.ar](https://app.tiendaslamarina.com.ar)

---

### Procedimiento de Despliegue y Sincronización

1. **En la máquina de desarrollo (Local):**
   ```bash
   git add .
   git commit -m "feat: descripción de los cambios"
   git push origin main
   ```

2. **En el servidor de producción (`root@app.tiendaslamarina.com.ar`):**
   ```bash
   # Conexión SSH
   ssh root@app.tiendaslamarina.com.ar

   # Ingresar al directorio de la aplicación
   cd /var/www/html/app

   # Actualizar código y optimizaciones
   git pull origin main
   composer install --no-dev --optimize-autoloader
   php artisan migrate --force
   php artisan optimize:clear
   php artisan config:cache
   php artisan route:cache
   php artisan view:cache
   ```

3. **Generación, Subida y Restauración de Base de Datos:**
   ```powershell
   # Desde local (PowerShell) generar el dump en UTF-8 puro (usando --result-file para evitar UTF-16LE):
   & "C:\wamp64\bin\mysql\mysql8.3.0\bin\mysqldump.exe" -u root -h 127.0.0.1 --default-character-set=utf8mb4 --single-transaction --quick --routines --triggers --result-file="c:\wamp64\www\laravel\creditos\database\backups\lamarina_v4_prod.sql" lamarina_v4

   # Comprimir a ZIP
   Compress-Archive -Path "c:\wamp64\www\laravel\creditos\database\backups\lamarina_v4_prod.sql" -DestinationPath "c:\wamp64\www\laravel\creditos\database\backups\lamarina_v4_prod.zip" -Force

   # Subir por SCP al servidor
   scp c:\wamp64\www\laravel\creditos\database\backups\lamarina_v4_prod.zip root@app.tiendaslamarina.com.ar:/var/www/html/app
   ```
   ```bash
   # En el servidor (SSH)
   cd /var/www/html/app
   unzip lamarina_v4_prod.zip
   mysql -u root -p lamarina_v4 < lamarina_v4_prod.sql
   rm lamarina_v4_prod.zip lamarina_v4_prod.sql
   ```
