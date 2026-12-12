# Especificaciones Técnicas — Sistema Tiendas La Marina

> **Versión:** 5.1 · **Última actualización:** 11 de Diciembre de 2026  
> **Documento maestro de arquitectura.** Detalles extendidos por capa en [`arquitectura/modelos-y-bd.md`](arquitectura/modelos-y-bd.md), [`arquitectura/rutas-y-controladores.md`](arquitectura/rutas-y-controladores.md), [`arquitectura/guia-ui.md`](arquitectura/guia-ui.md) y [`monitor-impresion.md`](monitor-impresion.md).

---

## 1. Visión General y Stack Tecnológico

Sistema web integral de gestión comercial, facturación híbrida (Hasar 2G + ARCA WSFEv1), control de stock multisucursal, cajas/arqueos, créditos personales, cuentas corrientes, débitos bancarios oficiales (BTF y Banco del Chubut) y consulta pública de saldo por DNI.

| Componente | Tecnología / Versión | Notas |
|---|---|---|
| **Runtime PHP** | PHP `8.2.18` (compatible PHP `8.1+`) | Tipado estricto, evitar `null` en funciones de cadena |
| **Framework Backend** | Laravel `12.55.1` + Breeze Auth | 224 rutas en `routes/web.php`, 42 controladores, 32 modelos, 9 servicios |
| **Base de Datos** | MySQL 8 (`lamarina_v4` en prod/local) / SQLite `:memory:` (PHPUnit) | 41 tablas, 56 migraciones |
| **Frontend** | Blade + Tailwind CSS v3 + Alpine.js + PWA (`manifest.webmanifest`) | Modo oscuro/claro alto contraste, Modal Universal sin ventanas emergentes |
| **Auditoría** | `owen-it/laravel-auditing` | Auditoría y rollback de cambios en modelos clave |
| **Facturación Electrónica** | `afipsdk/afip.php` + servicios propios SOAP WSAA/WSFEv1 | Certificados X.509 aislados en `storage/app/arca/` |
| **Códigos de Barra / Excel** | `picqer/php-barcode-generator` + `App\Services\SimpleXlsxWriter` | CODE128/CODE39 + generador `.xlsx` nativo (OOXML vía `ZipArchive`) |
| **Monitor Local de Impresión** | Go `1.20.14` (`GOARCH=386`, Windows 7–11 32/64 bits) — **v2.11** | `puente-impresion/`: HTTP `:8585` / HTTPS `:8586`, Win32 `winspool.drv`, motor CDP PDF en caliente (~160 ms) + cola FIFO |
| **Escáner Móvil** | `public/js/html5-qrcode.min.js` | Interfaz standalone `/movil/traslados` |
| **Producción** | VPS Donweb (`root@app.tiendaslamarina.com.ar`, `/var/www/html/app`) | HTTPS forzado en `AppServiceProvider` |

---

## 2. Arquitectura de Alto Nivel

```mermaid
flowchart LR
    subgraph Navegador["Terminal Web / PWA / Celular"]
        POS["POS / Facturación / Stock / Créditos"]
        PUB["Consulta Pública (/consulta — CSP sin JS)"]
        MOV["Escáner Móvil (/movil/traslados)"]
        PMC["print-monitor-client.js"]
    end

    subgraph Laravel["Backend Laravel 12 (Donweb VPS)"]
        CTRL["42 Controladores + Middleware auth/throttle"]
        SRV["9 Servicios (ARCA, Bancos, BCRA, Mail, XLSX, StockFallback, Backup)"]
        DB[("MySQL lamarina_v4 (41 tablas)")]
    end

    subgraph LocalPC["PC Local de Caja (Windows 7–11)"]
        MON["LaMarina-PrintMonitor.exe v2.11 (:8585 / :8586)"]
        HASAR["Hasar 2G (IP/XML)"]
        ZEBRA["Zebra TLP 2844 / GC420t (EPL2/ZPL)"]
        LASER["HP Láser / Epson (PDF silencioso)"]
        CMD["Comandera 80mm (ESC/POS)"]
    end

    subgraph Externos["Servicios Externos"]
        ARCA["AFIP / ARCA WSAA + WSFEv1"]
        BCRA["API Central de Deudores BCRA"]
        SMTP["Gmail SMTP (Facturas y /consulta)"]
        BANCOS["Archivos Oficiales BTF (.prn/OUTDBE) & BCH (.txt/.rendi)"]
    end

    POS --> CTRL
    PUB --> CTRL
    MOV --> CTRL
    CTRL --> SRV --> DB
    SRV --> ARCA
    SRV --> BCRA
    SRV --> SMTP
    SRV --> BANCOS
    POS --> PMC --> MON
    MON --> HASAR
    MON --> ZEBRA
    MON --> LASER
    MON --> CMD
```

---

## 3. Jurisdicciones Fiscales y Sucursales

| ID | Código | Sucursal | Provincia (`id_provincia`) | Razón Social / CUIT | Régimen Fiscal | Banco Débito |
|---:|---|---|---:|---|---|---|
| 1 | `US` | Ushuaia - San Martín | Tierra del Fuego (`2`) | BARZINI GUILLERMO ENRIQUE (`20-11474524-4`) | Exento Ley 19.640 | BTF (Ente `148`) |
| 2 | `UA` | Ushuaia - Antártida | Tierra del Fuego (`2`) | BARZINI GUILLERMO ENRIQUE (`20-11474524-4`) | Exento Ley 19.640 | BTF (Ente `148`) |
| 3 | `TW` | Trelew - Centro | Chubut (`1`) | Tiendas la Marina SAS (`30-71699602-2`) | IVA Responsable Inscripto | Banco del Chubut (BCH) |
| 4 | `IN` | Trelew - Interior / Camión | Chubut (`1`) | Tiendas la Marina SAS (`30-71699602-2`) | IVA Responsable Inscripto | Banco del Chubut (BCH) |

---

## 4. Base de Datos y Modelos (41 Tablas · 32 Modelos Eloquent)

Detalle completo de columnas, claves foráneas y accesores en [`arquitectura/modelos-y-bd.md`](arquitectura/modelos-y-bd.md).

### 4.1 Agrupación de Tablas de Negocio
- **Clientes y Cartera Crediticia:** `clientes`, `cliente_autorizados`, `cliente_novedades`, `creditos`, `cuotas`, `presentaciones`, `sucursal_indices`, `recibos`, `recibo_detalles`.
- **Bancos y Débitos Automáticos:** `envios_bancarios`, `envios_bancarios_items`, `estados_banco` *(nota: `devolucion_bancarias` / `DevolucionBancaria` es tabla residual sin uso operativo)*.
- **Facturación, POS y Cajas:** `ventas`, `venta_items`, `medios_pago`, `puntos_venta`, `cajas_sesiones`, `cajas_movimientos`.
- **Stock, Catálogo y Compras:** `productos`, `productos_stock`, `productos_movimientos`, `productos_categorias`, `productos_subcategorias`, `proveedores`, `remitos_proveedores`, `remitos_proveedores_items`.
- **Configuración, Geografía y Seguridad:** `sucursales`, `provincias`, `localidades`, `condiciones_iva`, `users`, `audits`.
- **Infraestructura Laravel:** `migrations`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `password_reset_tokens`.

### 4.2 Reglas Críticas de Negocio en Modelos
1. **Límite Crediticio Efectivo (`Cliente::getLimiteEfectivoAttribute()`):**
   - Prioriza siempre `clientes.limite` (cuando `> 0`) para evitar que filas históricas auto-referenciadas en `cliente_autorizados` (`id_titular == id_autorizado`, muchas con `limite_aut = 500`) pisen el límite real. Solo consulta `cliente_autorizados` (`id_titular != id`) cuando la persona carece de cuenta/límite propio y actúa únicamente como adicional.
   - Al actualizar `clientes.limite` (`ClienteController@update` y `VentaController@actualizarLimiteCliente`), se sincroniza automáticamente cualquier fila auto-referenciada de `cliente_autorizados`.
2. **Precio Vigente de Productos (`Producto::booted()`):**
   - `productos.precio_venta` es la única fuente de verdad para POS, catálogo, edición y etiquetas (`imprimirEtiqueta` e `imprimirEtiquetasLote`). El hook `saved` sincroniza automáticamente `productos_stock.precio_venta` al modificarse `productos.precio_venta`.
3. **Lote de Cuota y Lote Activo (`Cuota::getLoteCalculadoAttribute()`):**
   - Definición unificada: `lote_cuota = credito.presentacion.numero + cuota.num_cuota`.
   - En Chubut, el lote activo en Laravel se alinea a `variables.PRESENTACION - 1` (`#106` = Este Mes Dic 2026; `#107` = 1° Mes Próx. Ene 2027).
4. **Compensación Automática Cuenta Corriente ↔ Saldo a Favor (`Cliente`):**
   - `cargarCuentaCorrienteConCompensacion()` y `acreditarConCompensacionCtaCte()` compensan atómicamente (con `lockForUpdate()`) cualquier `saldo_a_favor` contra deuda abierta de Cuenta Corriente (`clientes.saldo < 0`), con reversión exacta en anulaciones.

---

## 5. Servicios de Dominio (`app/Services/`)

| Servicio | Responsabilidad |
|---|---|
| `ArcaFacturacionService` / `ArcaWsfeService` / `ArcaSoapTransport` | Autenticación WSAA (tickets TA con caché en `storage/app/arca/tokens/`), emisión WSFEv1 (CAE + QR AFIP), homologación y producción. |
| `DebitoBancarioService` | Ciclo seguro 3 estados (`borrador` → `enviado` → `parcial`/`conciliado`), archivos oficiales BTF `.prn` (132 chars) y BCH `.txt` (250 chars V2, priorización 10 niveles), importación `OUTDBE-*`/`.rendi`, condonación automática de mora post-corte y acreditación de doble cobro a `saldo_a_favor`. |
| `StockFallbackService` | Regla provisoria activable desde `/sistema`: cuando Antártida (`UA`) vende o entrega cambio sin stock local, cubre automáticamente desde San Martín (`US`) con traslado auditado y restitución exacta al anular. |
| `SimpleXlsxWriter` | Generador nativo OOXML `.xlsx` sin dependencias externas (streaming a disco vía `ZipArchive`, DNIs/CBUs como texto exacto, números `#,##0.00`, fila congelada y autofiltro). |
| `MailConfigService` | Persistencia cifrada de credenciales Gmail SMTP (`storage/app/mail_settings.json`) e inyección en tiempo de ejecución para facturas PDF y consulta pública `/consulta`. |
| `BcraService` | Consulta a la Central de Deudores del BCRA por CUIT con registro opcional en `cliente_novedades`. |
| `BackupService` | Generación de dumps MySQL en `.zip` y restauración protegida con auto-backup preventivo. |

---

## 6. Módulos, Endpoints y Seguridad

Catálogo detallado de las 224 rutas en [`arquitectura/rutas-y-controladores.md`](arquitectura/rutas-y-controladores.md).

### 6.1 Módulos Autenticados (`middleware: auth`)
- **POS y Comprobantes (`/ventas`, `/cajas`):** Factura A/B/C, Ticket, Remito, Presupuestos con precios congelados y facturación selectiva, Cambio Directo (NC + Nueva Venta facturando solo diferencia), cambio de medio de pago, envío de PDF por Gmail, y **auto-impresión post-venta en Monitor** (Hasar 2G o Láser/Comandera + Pagaré secuencial).
- **Clientes y Créditos (`/clientes`, `/creditos`, `/recibos`, `/bancos/envios`):** Padrón con semáforo de mora (`A Pagar Mes`), Estado de Cuenta con **panel lateral sticky** (*Último Estado del Banco* + *Comentarios ABM inline*), cobro combinado multipago en Cta. Cte., refinanciación libre, transferencia de crédito y movimiento de presentación (`-1` / `Al Mes Actual` / `+1`).
- **Stock y Compras (`/productos`, `/remitos`, `/proveedores`, `/categorias`, `/movil/traslados`):** Buscador interactivo de proveedores por letra/nombre, preservación de búsqueda/filtros al editar productos (`productos_index_url` + `return_to`), impresión inline/lote de etiquetas en remitos, recuento físico e historial de movimientos, y escáner móvil con cámara.
- **Métricas (`/metricas`):** KPIs ejecutivos multidimensionales y exportación CSV.
- **Hub Sistema (`/sistema`):**
  - *Tablas Auxiliares (ABM):* Categorías/Subcategorías, Medios de Pago, Estados Bancarios, Condiciones IVA, Localidades/Provincias, Sucursales, Puntos de Venta, Proveedores, **Comentarios de Clientes** (`/sistema/comentarios-clientes`).
  - *Operación, Bancos e Informes:* Presentaciones, Envíos Bancarios, **Listado Devoluciones Banco TDF/Chubut** (`/sistema/devoluciones-banco`), **Informe Excel `.xlsx` de Clientes** (`/sistema/informe-clientes` — 17 columnas ≤ 10 chars, 1 fila/cliente, comentarios en 1 celda), Impresoras/Monitor Local (descarga ZIP 1 clic), Usuarios, Correo Gmail, Auditoría con rollback y Copias de Seguridad.

### 6.2 Consulta Pública de Estado de Cuenta (`/consulta`) — Endurecimiento de Seguridad
Rutas fuera de `auth`: `GET /consulta`, `POST /consulta` (`throttle:20,1`), `POST /consulta/enviar-mail` (`throttle:6,1`).
- **Anti-SQLi:** validación estricta solo dígitos (`/^\d{6,11}$/`) antes de consultar BD + Eloquent parametrizado por coincidencia exacta (`=`), sin `LIKE`.
- **Anti-XSS:** vista autocontenida **sin JavaScript**, auto-escape Blade y cabecera `Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self'`.
- **Anti-abuso / Anti-spam:** búsquedas solo vía `POST` + `@csrf`, honeypot anti-bots, rate limit por IP (15/min en consulta; 3/5 min por IP y 3/10 min por DNI en envío de mail) y firma HMAC-SHA256 efímera (15 min, DNI + IP) requerida para despachar correos.
- **Privacidad y no-cache:** solo expone nombre, 4 indicadores numéricos, límite/disponible, proyección `MES 1..4` y últimos informes del banco de la última fecha (nunca CBU, cuenta, domicilio, teléfono ni comentarios). Envía `Cache-Control: no-store`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: no-referrer` y `X-Robots-Tag: noindex, nofollow, noarchive`.

---

### 6.x Condición IVA del receptor (v5.2)
`POST /ventas` acepta `condicion_iva_receptor` (1,4,5,6,13,15,16), validado por letra (A: 1/6/13/16, def. 1 · B/C: 4/5/15, def. 5) y persistido en `ventas.datos_fiscales.condicion_iva_receptor`. `ArcaWsfeService::condicionIvaReceptor()` lo usa en `CondicionIVAReceptorId` (factura y NC); la Hasar 2G recibe `responsabilidad` I/M/E/C.

## 7. Comandos Artisan de Sincronización y Mantenimiento (`app/Console/Commands/`)

- **San Martín Ushuaia (`db.mdb` → Donweb):** `app:export-san-martin-mdb`, `app:apply-san-martin-sync`, `app:importar-contingencia-san-martin` (importación idempotente de ventas de contingencia con descuento de stock y marcación `pendiente_hasar`, acompañada por `POST /ventas/{venta}/confirmar-emision-hasar`), `app:export-btf-devoluciones`, `app:import-btf-devoluciones`.
- **Chubut (`lamarina.zip` → Donweb):** `app:export-chubut-sync`, `app:apply-chubut-sync`.
- **Regularización Stock US ↔ UA:** `app:descontar-antartida-de-san-martin`, `app:descontar-ventas-antartida`.
- **Migración histórica y utilidades:** `app:import-from-mdb`, `app:import-trelew-data`, `app:import-ushuaia-catalogo`, `app:import-ventas-ushuaia`, `app:export-cajas-data`, `app:import-cajas-data`, `app:importar-cajas-mdb`, `app:consolidar-proveedores-productos`, `app:fix-ushuaia-presentaciones`, `app:reset-datos-transaccionales`.

---

## 8. Estrategia de Pruebas y Calidad (Fase 2 Permanente)

- **Laravel / PHPUnit (`php artisan test`):** ejecuta sobre SQLite `:memory:` (`phpunit.xml`) con `RefreshDatabase`. Incluye suites en `tests/Feature/` para autenticación, ventas/POS, cambios/devoluciones, stock/recuentos, medios de pago, créditos/recibos, remitos/presentaciones, backup/restore, **consulta pública segura (`/consulta`)** y **ABM/reportes del sistema** (comentarios, devoluciones, Excel `.xlsx`, condiciones IVA, estados bancarios, límite efectivo y sincronización de precios/etiquetas).
  - **Línea base verificada (11/12/2026):** `ConsultaPublicaTest` + `SistemaReportesYAbmTest`: **10/10 PASS (106 assertions)**. Suite global: **136 passed / 29 legacy failed** (los 29 fallos heredados corresponden a tests antiguos previos a cambios deliberados de negocio: rutas Breeze de verificación/reset de email deshabilitadas, Factura Media A4 en copia única sin bloque `DUPLICADO` y recargo financiero de crédito personal trasladado del total fiscal de la factura al Pagaré).
- **Go Print Monitor (`cd puente-impresion; go test ./...`):** pruebas unitarias de generación XML Hasar 2G (`hasar_test.go`) y canales/impresoras Windows (`printers_test.go`). **Estado: PASS (`ok puente-hasar`)**.
- **Regla de despliegue dual:** todo cambio se desarrolla y prueba en `c:\wamp64\www\laravel\creditos` (`Titoyco/creditos`), se replica en espejo en `c:\wamp64\www\laravel\app` (`Titoyco/lamarina`) y se despliega en Donweb con `git pull origin main` + `php artisan optimize:clear` / caché de rutas y vistas.
