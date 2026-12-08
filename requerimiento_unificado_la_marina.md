# Documento de Requerimientos de Software: Plataforma Unificada "La Marina"

**Versión:** 2.0 (Actualizada con implementación completa en producción)  
**Fecha:** 08 de Diciembre de 2026  
**Estado:** Implementado y Operativo en Producción (`app.tiendaslamarina.com.ar`)  
**Sistemas de Origen:**
1. `lamarina2` (Sistema legado PHP/MySQL - Trelew e Interior)
2. Sistema de Tercero con base Microsoft Access (Ushuaia San Martín y Antártida)
3. Prototipo `laravel/app` (Módulo Stock, Productos y Código de Barras - 2025)
4. Prototipo `laravel/creditos` (Módulo Créditos, Cuotas, Clientes y Auditoría - 2026)

---

## 1. Visión General del Negocio y Alcance

**La Marina** es una empresa comercial con presencia en dos plazas estratégicas (Tierra del Fuego y Chubut) que opera bajo un modelo de retail con financiamiento propio (créditos personales en cuenta corriente y cobranza por débito bancario).

El objetivo de este proyecto es **unificar en una única plataforma web moderna basada en Laravel** todas las operaciones de las 4 sucursales, consolidando el control de stock en tiempo real, la facturación comercial, las compras a proveedores y la cartera de créditos.

### 1.1 Mapa de Sucursales y Capacidades Operativas

```mermaid
graph TD
    subgraph Sede Ushuaia ["Plaza Ushuaia (Tierra del Fuego)"]
        SM["Sucursal 1: San Martín<br>• Stock c/ Código de Barras<br>• Facturación / Ventas<br>• Créditos / Cta. Cte."]
        ANT["Sucursal 2: Antártida<br>• Stock c/ Código de Barras<br>• Facturación / Ventas<br>• Créditos / Cta. Cte."]
    end

    subgraph Sede Trelew ["Plaza Trelew y Chubut"]
        TW["Sucursal 3: Trelew Centro<br>• Créditos / Cta. Cte.<br>• Débito Bco. Chubut/Patagonia<br>• Futuro: Stock y Ventas"]
        INT["Sucursal 4: Interior / Camión<br>• Créditos Móviles en Rutas<br>• Débito Bco. Chubut/Patagonia<br>• Futuro: Stock en Tránsito"]
    end

    HUB[("Plataforma Unificada Laravel<br>Padrón Único de Clientes + Stock Centralizado + Motor de Créditos")]
    SM <--> HUB
    ANT <--> HUB
    TW <--> HUB
    INT <--> HUB
```

### 1.2 Matriz Comparativa de Sistemas Actuales vs. Sistema Objetivo

| Dimensión | Plaza Ushuaia (Sistema Access) | Plaza Trelew (`lamarina2` Legacy) | Sistema Objetivo Unificado (Laravel) |
| :--- | :--- | :--- | :--- |
| **Identificación de Cliente** | Nro. de Cuenta y CUIT/CUIL | DNI y CBU bancario | **Padrón Único:** DNI + CUIT/CUIL + Nro. Cuenta + CBU |
| **Gestión de Stock** | Sí, por artículo con Código de Barras | No (solo monto de crédito) | **Multi-sucursal** con Código de Barras y traslados |
| **Alta Facturas Proveedor** | Sí (compras e ingreso a inventario) | No | **Módulo de Compras** con remitos y facturas |
| **Punto de Venta / Facturación**| Facturación física/comercial | Emisión de Pagaré manual / Recibo | **POS Integrado:** Factura con medios de pago mixtos |
| **Financiación / Créditos** | Cuenta corriente / Crédito personal | Créditos en cuotas + Pagarés | **Crédito en cuotas** vinculado a la Factura de Venta |
| **Cobranza Bancaria** | No (mayoría mostrador / cta. cte.) | Débito automático Chubut / Patagonia | **Conciliación bancaria automática** + Cobro en caja |
| **Auditoría y Trazabilidad** | Muy limitada / local | Tabla simple de log | **Auditoría granular** (`OwenIt\Auditing`) con rollback |

---

## 2. Requerimientos Funcionales por Módulo

### Módulo 1: Padrón Unificado de Clientes y Legajo Crediticio

El cliente debe poder operar indistintamente en cualquiera de las sucursales, manteniendo un único historial y límite global o asignado por plaza.

1. **Identificadores Obligatorios y Opcionales:**
   - `dni`: Documento Nacional de Identidad (clave primaria operativa en Trelew).
   - `cuit_cuil`: Código Único de Identificación Tributaria (clave operativa fiscal en Ushuaia).
   - `nro_cuenta`: Identificador interno heredado del sistema Access para clientes de Ushuaia.
   - `cbu`: Clave Bancaria Uniforme (22 dígitos) para clientes con débito automático en Banco Chubut / Banco Patagonia.
2. **Clasificación y Perfil Financiero:**
   - `tipo_haber`: Clasificación previsional/laboral (Nacional, Provincial, Municipal, Privado, Jubilado) con reglas de cobranza asociadas.
   - `medio_pago_preferido`: 0: Efectivo mostrador, 1: Débito Banco Chubut, 2: Débito Banco Patagonia, 3: Transferencia/MercadoPago.
   - `estado_banco`: Código de estado bancario (ACE, R10 por falta de fondos, R02 cuenta cerrada, etc.) y `fecha_estado_banco`.
   - `limite_efectivo`: Límite crediticio máximo disponible.
   - `max_cuotas`: Cantidad máxima de cuotas autorizadas para financiar.
   - `suspendido`: Bloqueo preventivo de compras a crédito por mora o decisión comercial.
3. **Contactos y Garantes / Autorizados:**
   - Domicilio real, localidad y provincia normalizadas (catálogo geográfico).
   - Contactos laborales (empleador, dirección, teléfono) y familiares/referencias.
   - **Autorizados a comprar (`cliente_autorizados`):** Relación N:M donde un titular habilita a terceros a retirar mercadería con tope (`limite_aut`) o firma de pagaré.

---

### Módulo 2: Catálogo de Productos y Códigos de Barra

Aprovechando la base ya implementada en `laravel/app`, se consolida el catálogo único de artículos.

1. **Estructura del Artículo:**
   - `codigo_barra`: Código de barras estándar (EAN-13, Code-128) para lectura con pistola láser en sucursal.
   - `codigo_interno`: Código alfa-numérico de identificación interna.
   - `descripcion`: Nombre y especificación del producto.
   - `categoria_id` y `subcategoria_id`: Clasificación por rubros comerciales.
   - `proveedor_id`: Proveedor habitual o de origen.
   - `precio_costo`: Último costo de compra asentado.
2. **Impresión de Etiquetas:**
   - Capacidad de generar e imprimir etiquetas autoadhesivas con código de barras y precio para rotular mercadería en depósito o salón.

---

### Módulo 3: Stock Multi-Sucursal y Movimientos de Inventario

El stock no es global: se encuentra físicamente distribuido entre las 4 sucursales.

```mermaid
stateDiagram-v2
    [*] --> Proveedor
    Proveedor --> Compra: Factura Proveedor / Recepción
    Compra --> StockSucursal: Ingreso a Inventario (San Martín / Antártida / Trelew)
    
    StockSucursal --> TrasladoSalida: Transferencia Inter-Sucursal
    TrasladoSalida --> TrasladoEntrada: Recepción en Destino (ej. Trelew a Interior)
    TrasladoEntrada --> StockSucursal
    
    StockSucursal --> VentaPOS: Facturación / Entrega al Cliente
    VentaPOS --> [*]: Disminución de Stock
    
    StockSucursal --> Ajuste: Corrección / Rotura / Inventario Físico
    Ajuste --> StockSucursal
```

1. **Tabla de Stock por Sucursal (`productos_stock`):**
   - Stock disponible en cada sucursal (`stock`).
   - Punto de pedido / Alerta de stock mínimo (`punto_compra`).
   - Precio de venta al público por sucursal (`precio_venta`), permitiendo listas diferenciadas por zona si fuera necesario (ej. zona franca Ushuaia vs. Chubut).
2. **Trazabilidad de Movimientos (`productos_movimientos`):**
   - **Ingreso por Compra:** Entrada masiva respaldada por factura o remito de proveedor.
   - **Traslados entre Sucursales:**
     - Sucursal de Origen genera el despacho (descuenta stock transitoriamente o emite remito de traslado).
     - Sucursal de Destino confirma la recepción (aumenta stock destino).
     - Vital para el envío de mercadería desde depósito central Trelew al "Interior / Camión", o entre San Martín y Antártida en Ushuaia.
   - **Venta / Facturación:** Descuento atómico del stock en la sucursal activa al confirmar la factura.
   - **Ajustes Manuales:** Con justificación obligatoria (rotura, vencimiento, desvío de inventario) y registro de usuario.

---

### Módulo 4: Compras y Carga de Facturas de Proveedores

Requerimiento explícito: *"se tiene que poder dar de alta las facturas, guardar el movimiento de stock..."*

1. **Cabecera del Comprobante de Compra:**
   - Proveedor seleccionado del padrón de proveedores.
   - Tipo de comprobante (Factura A, B, C, Remito de entrega).
   - Punto de venta y número de comprobante.
   - Fecha de emisión y fecha de recepción.
   - Sucursal receptora del stock.
   - Condición de pago (Contado, Cuenta Corriente proveedor a X días).
2. **Líneas de Detalle de Compra:**
   - Búsqueda de artículo por escaneo de código de barras o descripción.
   - Cantidad ingresada.
   - Precio unitario de costo / compra.
   - IVA aplicable (21%, 10.5%, exento).
3. **Efectos Automáticos del Alta de Factura:**
   - Incremento inmediato del stock en la sucursal receptora.
   - Creación del registro en `productos_movimientos` con tipo `ingreso` y referencia al comprobante.
   - Actualización del último precio de costo del producto y recálculo opcional del precio de venta sugerido.

---

### Módulo 5: Facturación (Ventas), Descuentos y Medios de Pago

Requerimiento explícito: *"...facturar, y las facturas se pueden pagar con credito personal (cuenta corriente). Agrega en la factura de venta la posibilidad de hacer el descuento asi podemos cargar el dato de movimiento.descuento para poder visualizarlo..."*

1. **Interfaz de Punto de Venta (POS Rápido):**
   - Operación optimizada para teclado y lector de código de barras: escaneo continuo de productos, sumatoria automática de cantidades y cálculo de subtotales.
   - Selección ágil del cliente mediante DNI, CUIT, Nro. de Cuenta o búsqueda interactiva con indicador de disponible crediticio.
   - **Doble Nivel de Descuentos (Por Artículo y General de Factura):**
     - **Descuento en Porcentaje por Artículo / Prenda (`venta_items.descuento_porcentaje` y `venta_items.descuento`):**
       - Cada renglón de la factura dispone de un campo interactivo para aplicar un porcentaje de descuento (0% a 100%) para artículos en liquidación o promociones especiales.
       - **Soporte Nativo de Promoción 2x1:** Botón rápido `[2x1]` en cada fila que aplica automáticamente el 100% de bonificación al artículo (dejando su subtotal en `$ 0,00` con rebaja completa de stock), y botón `[+2x1]` para duplicar al instante una prenda como unidad bonificada.
       - Persistencia histórica fidedigna: recupera el 100% de los artículos con 100% de descuento y promociones 2x1 heredados de `MOVIMIENTO_DETALLE` de Access Ushuaia.
       - Cálculo atómico de línea: `Subtotal_Item = (Cantidad * Precio_Unitario) - Descuento_Item`.
     - **Descuento Comercial Global en Factura (`ventas.descuento`):**
       - Campo editable de descuento monetario o porcentual en el panel de totales de la factura (equivalente funcional a `MOVIMIENTO.descuento` de Access).
       - Recálculo dinámico en tiempo real del Total Neto a Cobrar: `Total = Subtotal - Descuento`.
       - Visualización discriminada de ambos niveles de descuento en pantalla de mostrador, en el visor de registradora, en el ticket fiscal y en la factura A4.
       - **Consistencia Matemática Absoluta:** La suma de los subtotales de los ítems (`SUM(venta_items.subtotal)`) coincide exactamente con el subtotal neto de la venta (`ventas.subtotal`), garantizando consultas contables y de auditoría sin discrepancias.
2. **Medios de Pago Soportados:**
   - Efectivo.
   - Tarjetas de Débito / Tarjetas de Crédito bancarias.
   - Transferencia bancaria / billeteras virtuales (Mercado Pago).
   - **Crédito Personal (`credito_personal`):** Medio de pago financiado en cuotas fijas (1 a 12) calculadas sobre el total neto, con alta de `Credito` + `Cuota`s + Pagaré imprimible y débito bancario o cobro en mostrador.
   - **Cuenta Corriente (`cuenta_corriente`):** Modalidad de cuenta abierta separada del Crédito Personal. La mercadería se entrega y **se factura en el acto**, quedando el saldo abierto (`clientes.saldo`) sin cuotas ni pagaré hasta que el cliente decida abonar (ej. a fin de mes). Al momento de pagar su Cuenta Corriente (total o parcialmente desde Estado de Cuenta), el cliente puede abonar con **cualquier medio de pago** (Efectivo, Tarjeta Débito/Crédito, Transferencia/QR, Dinero en Cuenta o **Crédito Personal** en cuotas con Pagaré y Recibo, sin re-facturar y con anulación reversible).
   - **Pago Mixto (Multipago):** Posibilidad de combinar libremente medios de pago en una misma operación (ej. entrega en efectivo/tarjeta/saldo a favor + saldo remanente en Crédito Personal o Cuenta Corriente).
3. **Condiciones para Habilitar Crédito Personal en la Venta:**
   - Cliente no suspendido (`suspendido == false`).
   - Verificación de disponible: `(Deuda actual + Monto a financiar) <= Limite_Efectivo`.
   - Cantidad de cuotas solicitadas menor o igual a `cliente.max_cuotas`.
   - Identificación del firmante: Titular o Autorizado con límite asignado.
4. **Comprobantes Emitidos y Gestión de Historial:**
   - Emisión de Factura de Venta / Ticket fiscal (Tipos: `FACTURA_A`, `FACTURA_B`, `TICKET`, `REMITO`).
   - En caso de pago con Crédito Personal, emisión automática del **Pagaré y Solicitud de Crédito** para firma física del cliente o autorizado.
   - Descuento de stock atómico en tiempo real en la sucursal activa con bloqueo de venta si no hay existencia disponible.
   - **Historial Completo de Ventas (`/ventas`):**
     - Acceso directo desde el menú de navegación superior y desde la tarjeta principal del Dashboard de inicio.
     - Búsqueda y filtrado exhaustivo por cliente, rango de fechas, sucursal, tipo de comprobante y medio de pago.
     - Modal de detalle de venta con ítems facturados, precios unitarios, subtotal, descuento aplicado y desglose de medios de cobro.
     - Reimpresión oficial de comprobantes y pagarés.
     - Exportación a Excel respetando estrictamente los filtros aplicados y el orden seleccionado en pantalla.

---

### Módulo 6: Motor de Créditos, Cuotas, Lotes y Cobranzas

Consolida la lógica madura de `laravel/creditos` y el historial bancario de `lamarina2`.

```mermaid
sequenceDiagram
    autonumber
    actor Vendedor
    actor Cliente
    participant POS as Punto de Venta (POS)
    participant CreditoMod as Motor de Créditos
    participant StockMod as Gestión Stock
    participant Banco as Débito Bancario / Caja

    Cliente->>Vendedor: Compra mercadería
    Vendedor->>POS: Escaneo código de barras
    POS->>StockMod: Valida stock disponible
    Vendedor->>POS: Selecciona pago "Crédito Personal"
    POS->>CreditoMod: Valida límite disponible y cuotas
    CreditoMod-->>POS: Aprobado (Lote presentación asignado)
    POS->>StockMod: Decrementa stock en sucursal
    POS->>CreditoMod: Genera Credito + N Cuotas (vencimientos)
    POS->>Vendedor: Imprime Factura + Pagaré
    Cliente->>Vendedor: Firma Pagaré
    Note over Cliente,Banco: Proceso de Cobranza
    alt Cobro por Ventanilla / Caja
        Cliente->>Vendedor: Abona cuota en mostrador
        Vendedor->>CreditoMod: pagarCuota() -> Emite Recibo
    else Débito Automático Bancario (Trelew/Interior)
        CreditoMod->>Banco: Archivo Presentación (Chubut/Patagonia)
        Banco-->>CreditoMod: Archivo Rendición (.rendi / ACE, R10)
        CreditoMod->>CreditoMod: Conciliación masiva y saldos
    end
```

1. **Estructura del Crédito y Cuotas:**
   - `id_presentacion`: Lote / Presentación comercial de origen en la que se otorga el crédito.
   - `lote_calculado`: Lote exigible de cada cuota = `presentacion.numero + cuota.num_cuota`.
   - Fórmula de cuota con interés de financiación pactado.
2. **Cobranza Mostrador / Ventanilla:**
   - Cobro total o parcial de cuota.
   - Descuento / quita de interés por pago adelantado (regla histórica de `lamarina2`).
   - Recargo de mora por pago extemporáneo.
   - Cancelación automática del crédito al completar saldo 0.
3. **Cobranza por Débito Automático (Chubut y Patagonia):**
   - **Generador de Archivos de Presentación:** Generación del archivo TXT estructurado según especificaciones de Banco Chubut y Banco Patagonia, respetando topes de monto por registro y cliente.
   - **Procesador de Archivos de Rendición (`.rendi`):**
     - Ingesta del archivo devuelto por la cámara compensadora.
     - Marcado de cuotas como cobradas (`ACE`).
     - Asignación de motivos de rechazo (`R10`: falta de fondos, `R02`: cuenta cerrada, `R08`: orden de no pagar).
     - Actualización automática del estado del cliente y suspensión en caso de rechazos reiterados.

---

### Módulo 7: Auditoría Integral y Seguridad

1. **Auditoría de Acciones Críticas:**
   - Implementada mediante `OwenIt\Auditing`.
   - Registro de: Quién dio de alta una factura de compra, quién modificó stock manualmente, quién autorizó un crédito que excedía parámetros, anulaciones de venta y anulaciones de cobranzas.
2. **Reversiones Seguras (Rollback):**
   - Anulación de cobro restituye el saldo exacto en la cuota y elimina el recibo.
   - Anulación de venta/crédito (solo permitida si no hubo amortizaciones) reintegra el stock a la sucursal y cancela el pagaré.

---

### Módulo 8: Tablero de Control y Métricas BI (Estilo PowerBI)

Requerimiento explícito: *"...un panel de Metricas (estilo powerbi) donde vamos a tener ventas, donde pueda filtrar por fecha de ventas (desde y hasta) y me de una tabla (resumen) de la cantidad de prendas y el valor cobrado, y poder verlo ya sea por categoria, por fabricante, por subcategoria, por sucursal, por medio de pago, tipo de comprobante, etc. Por otro lado lo mismo con los creditos, valor base, total en cuotas, total cobrado, deudas, (filtrado por fecha o por sucursal)..."*

1. **Arquitectura y Enrutamiento:**
   - Controlador dedicado `MetricasController` en `app/Http/Controllers/MetricasController.php`.
   - Vistas Blade en `resources/views/metricas/index.blade.php`.
   - Accesible desde la barra superior de navegación y la tarjeta principal en el Dashboard (`/metricas`).

2. **Filtros Temporales y Slicers Rápidos:**
   - Selector libre de rango: `fecha_desde` y `fecha_hasta`.
   - Presets inmediatos con recálculo automático: *Hoy*, *Últimos 7 días*, *Este Mes*, *Mes Anterior*, *Año Actual* e *Histórico Total*.
   - Filtro complementario multi-sucursal (Todas o una sede en particular).

3. **Cinta Ejecutiva de KPIs:**
   - **Ventas Brutas:** Facturación acumulada antes de bonificaciones.
   - **Descuentos Otorgados:** Total de bonificaciones aplicadas en mostrador.
   - **Cobro Neto:** Importe neto real percibido por ventas.
   - **Prendas / Artículos Vendidos:** Sumatoria de cantidades de ítems facturados.
   - **Ticket Promedio:** Venta promedio por comprobante.
   - **Comprobantes Emitidos:** Cantidad de transacciones cerradas.

4. **Tablas Resumen de Ventas (Desglose Multidimensional):**
   - **Por Categoría:** Cantidad de prendas, facturación bruta, cobro neto y % de participación sobre el total de ventas.
   - **Por Subcategoría:** Apertura fina de familias de productos con volumen de prendas y facturación.
   - **Por Fabricante / Proveedor:** Rendimiento comercial clasificado por proveedor o marca.
   - **Por Sucursal:** Comparativa de rendimiento entre Ushuaia (San Martín, Antártida) y Chubut (Trelew, Interior).
   - **Por Medio de Pago:** Distribución de cobranza entre Efectivo, Débito, Crédito bancario, Transferencia y Crédito Personal.
   - **Por Tipo de Comprobante:** Facturas A, Facturas B, Tickets y Remitos.

5. **Tablero de Créditos y Cobranzas:**
   - **Valor Base Otorgado:** Capital nominal financiado en las ventas del período.
   - **Total en Cuotas:** Importe total financiado exigible (capital + intereses).
   - **Total Cobrado:** Importes efectivamente recaudados y amortizados en el período.
   - **Saldo Deudor / Deuda Exigible:** Saldo pendiente por cobrar de cuotas vencidas y a vencer.
   - **Tasa de Recupero (%):** Ratio porcentual de cobranza efectiva sobre la cartera emitida.
   - **Apertura por Sucursal:** Distribución de cartera y morosidad por sede emisora.

6. **Exportación Analítica a Excel:**
   - Ruta `/metricas/exportar-excel` con preservación estricta de los filtros activos de fecha y sucursal.
   - Descarga con formato CSV delimitado por `;` y codificación UTF-8 BOM para apertura nativa e inmediata en Microsoft Excel.

---

### Módulo 9: Estándares Transversales de UI, Tablas Interactivas y Exportaciones

1. **Ordenamiento Interactivo Homogéneo en Todas las Tablas (Click-to-Sort):**
   - Implementado en el 100% de las tablas operativas del sistema: Ventas, Cajas/Turnos, Clientes, Créditos, Recibos, Proveedores, Remitos, Productos, Métricas, Auditoría, Sucursales, Medios de Pago y Puntos de Venta.
   - Los encabezados de columnas ordenables permiten hacer clic para alternar entre orden ascendente (`asc`) y descendente (`desc`).
   - Indicadores visuales claros: `▲` (ascendente activo), `▼` (descendente activo) y `⇅` (inactivo en hover).
   - **Preservación Integral del Contexto:** Al ordenar por cualquier columna, se mantienen intactos todos los filtros activos (`search`, fechas, sucursales, categorías, estados, checkboxes) utilizando `request()->query()`.
   - **Reseteo Determinista de Paginación:** Al cambiar el criterio de ordenamiento, la vista se reinicia a la página 1 (`page=1`) para evitar errores por páginas fuera de rango.

2. **Exportación Fiel a Excel / CSV con Filtros Aplicados:**
   - Requerimiento explícito: *"al exportar a excel, solo se exporte el resultado de la consulta con los filtros aplicados"*.
   - Todos los controladores clonan la consulta exacta (`clone $query`) con todos los filtros y condiciones activas.
   - El archivo exportado refleja con exactitud matemática el conjunto de datos visualizado por el operador.
   - Descargas generadas con cabeceras descriptivas en español, formato numérico estándar y cabecera UTF-8 BOM (`\xEF\xBB\xBF`) para compatibilidad directa con Excel en Windows.

3. **Arquitectura de Navegación y Menú Principal:**
   - **Barra Superior Horizontal (`layouts/app.blade.php`):** Accesos directos permanentes a los 10 módulos principales: `🛒 POS`, `🧾 Comprobantes`, `💵 Cajas`, `👥 Clientes`, `💳 Créditos`, `📑 Recibos`, `📦 Stock`, `📄 Compras`, `📊 Métricas` y `⚙️ Sistema`.
   - **Panel Principal (Dashboard de Inicio `dashboard.blade.php`):** Cuadrícula integral de accesos con tarjetas para Punto de Venta, Comprobantes (`/ventas`), Control de Caja, Catálogo de Stock, Compras y Remitos, Clientes, Créditos, Recibos, Métricas BI (`/metricas`) y Sistema/Auditoría (incluyendo Envíos Bancarios `/bancos/envios`).

---

## 3. Plan de Unificación de Bases de Datos y Modelos

### 3.1 Modelo de Datos Consolidado

```mermaid
erDiagram
    SUCURSALES ||--o{ PRODUCTOS_STOCK : contiene
    SUCURSALES ||--o{ PRODUCTOS_MOVIMIENTOS : registra
    SUCURSALES ||--o{ VENTAS : emite
    SUCURSALES ||--o{ CREDITOS : otorga
    SUCURSALES ||--o{ CLIENTES : radica

    CLIENTES ||--o{ CREDITOS : titular_de
    CLIENTES ||--o{ VENTAS : compra
    CLIENTES ||--o{ CLIENTE_AUTORIZADOS : autoriza
    CLIENTES ||--o{ CLIENTE_NOVEDADES : tiene

    PROVEEDORES ||--o{ PRODUCTOS : provee
    PROVEEDORES ||--o{ FACTURAS_COMPRA : emite
    PRODUCTOS_CATEGORIAS ||--o{ PRODUCTOS : agrupa
    PRODUCTOS ||--o{ PRODUCTOS_STOCK : stock_en
    PRODUCTOS ||--o{ PRODUCTOS_MOVIMIENTOS : mueve
    PRODUCTOS ||--o{ FACTURAS_COMPRA_ITEMS : comprado_en
    PRODUCTOS ||--o{ VENTAS_ITEMS : vendido_en

    FACTURAS_COMPRA ||--o{ FACTURAS_COMPRA_ITEMS : contiene
    FACTURAS_COMPRA ||--o{ PRODUCTOS_MOVIMIENTOS : genera

    VENTAS ||--o{ VENTAS_ITEMS : contiene
    VENTAS ||--o{ PRODUCTOS_MOVIMIENTOS : descuenta
    VENTAS ||--o| CREDITOS : financiada_por

    PRESENTACIONES ||--o{ CREDITOS : lote_origen
    CREDITOS ||--o{ CUOTAS : divide_en
    CUOTAS ||--o{ RECIBOS : percibe
```

### 3.2 Tabla de Equivalencias y Migración

| Concepto de Negocio | Sistema Access Ushuaia | `lamarina2` Trelew | `laravel/app` (2025) | `laravel/creditos` (2026) | Solución Unificada Final |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Cliente** | `Clientes` (NroCuenta, CUIT) | `clientes` (DNI, CBU) | `clientes` (DNI, CBU) | `clientes` (DNI, CBU, legajo) | **`Cliente` unificado** con `dni`, `cuit`, `nro_cuenta`, `cbu`, `id_sucursal` |
| **Sucursal** | Base aislada Ushuaia | Terminales `T` y `I` | `sucursales` | `sucursales` (ABM) | **`Sucursal`** (1: Ushuaia SM, 2: Ushuaia Ant, 3: Trelew, 4: Interior) |
| **Producto / Barcode** | Tabla de Artículos | No existía | `productos` (código, barcode) | No existía | **`Producto`** de `laravel/app` enriquecido con IVA |
| **Stock por Sucursal** | Local a cada negocio | No existía | `productos_stock` (pivot) | No existía | **`productos_stock`** (stock, precio_venta, punto_compra por sucursal) |
| **Movimientos Stock** | Compras / Ventas Access | No existía | `productos_movimientos` | No existía | **`productos_movimientos`** (ingreso, egreso, traslado, ajuste) |
| **Factura de Compra** | Alta en Access | No existía | No implementada | No implementada | **Nuevo `FacturaCompra`** y `FacturaCompraItem` |
| **Factura de Venta** | Facturas Access | `ventas` (financiera) | `ventas` (boceto) | No existía | **`Venta`** (POS completo con detalle de ítems y formas de pago) |
| **Crédito / Préstamo** | Cta. Cte. en Access | `ventas` + pagaré | `creditos` (básico) | `creditos` (avanzado, lotes) | **`Credito`** de `laravel/creditos` vinculado a `Venta` |
| **Cuotas** | Fichas / saldos Access | `cuotas` | `cuotas` | `cuotas` (lote_calculado) | **`Cuota`** de `laravel/creditos` con conciliación bancaria |
| **Rendición Bancaria** | No utiliza | Scripts PHP + `rendis` | No existía | Modelo `DevolucionBancaria` | Módulo automatizado de interfaz Bancaria Chubut/Patagonia |

---

## 4. Análisis y Mapeo Real de la Base de Datos Microsoft Access (`app/db.mdb`)

Se inspeccionó directamente el archivo `c:\wamp64\www\laravel\app\db.mdb` (386 MB) mediante el driver `Microsoft.ACE.OLEDB.16.0`. La base contiene un sistema comercial y financiero maduro con **33 tablas de usuario**.

### 4.1 Tablas Clave y Volumetría Real

| Tabla Access | Filas Reales | Propósito en Ushuaia | Equivalente Objetivo Laravel |
| :--- | :--- | :--- | :--- |
| `PERSONAS` | **2.807** | Padrón unificado de Clientes (2.439) y Proveedores (368) | `clientes` y `proveedores` |
| `CREDITOS_PERSONAS` | **2.174** | Datos crediticios adicionales (cuenta bancaria, garantes, adicional, CBU) | Atributos en `Cliente` + `cliente_autorizados` |
| `CREDITOS_CUOTAS` | **12** | Tabla maestra de tasas de interés por cantidad de cuotas pactadas | `presentaciones.interes_credito` / Regla de financiación |
| `PRODUCTOS` | **15.146** | Catálogo general de artículos, costos, precios de venta y stock | `productos` + `productos_stock` |
| `PRODUCTOS_STOCK` | **307.955** | Historial detallado de movimientos de inventario por artículo | `productos_movimientos` |
| `PRODUCTOS_CATEGORIA` | **34** | Categorías de mercadería | `productos_categorias` |
| `PRODUCTOS_SUBCATEGORIA` | **10** | Subcategorías de mercadería | `productos_subcategorias` |
| `DOCUMENTOS` | **23** | Tipos de comprobantes (Factura A/B/E, NC, Recibos) | `comprobantes` / Enumeración de tipos |
| `MOVIMIENTO` | **378.487** | Cabecera de Comprobantes de Ventas, Compras y Cobranzas | `ventas`, `facturas_compra`, `recibos` |
| `MOVIMIENTO_DETALLE` | **454.096** | Renglones de artículos de cada comprobante con cantidad y precio | `venta_detalles`, `factura_compra_items` |
| `MOVIMIENTO_CREDITOS` | **174.656** | Detalle de financiación de ventas en cuotas personales | `creditos` y `cuotas` |
| `MOVIMIENTO_PAGO` | **139.380** | Desglose de medios de pago por operación | `venta_pagos` |
| `FORMA_DE_PAGO` | **13** | Catálogo de medios de pago (Efectivo, Tarjeta, Crédito Pers, etc.) | `medios_pago` |
| `CONFIGURACION` | **1** | Datos fiscales de La Marina Ushuaia (San Martín 43, CUIT 20-11474524-4) | Parámetros de sucursal |

---

### 4.2 Hallazgos de Negocio y Reglas Críticas Extraídas de Access

1. **Estructura del Código de Barras (`PRODUCTOS.IdProducto`):**
   - El código de barras en Ushuaia es un identificador numérico/alfanumérico de 12 caracteres (ejemplos: `001000002001`, `038000014200`, `0350000IS750`).
   - El sistema unificado debe indexar este campo como clave única de búsqueda rápida (`codigo_barra`) para el lector óptico del punto de venta.
2. **Escala de Tasas de Financiación (`CREDITOS_CUOTAS`):**
   - Se constató la política de recargo por financiamiento en cuotas:
     - 1 Cuota: **0%** de interés.
     - 2 Cuotas: **6%** de interés.
     - 3 Cuotas: **12%** de interés.
     - 4 Cuotas: **18%** de interés.
     - 5 Cuotas: **24%** de interés.
     - ... Incremento constante del **6% mensual** hasta 12 Cuotas (**66%**).
3. **Padrón de Personas (`PERSONAS` y `CREDITOS_PERSONAS`):**
   - El campo `LEGAJO` representa el **Número de Cuenta** del cliente en Ushuaia (ej. `3011`).
   - `Cuit`: Contiene el DNI o CUIT del cliente (ej. `30165184`).
   - Contiene límite crediticio (`Limite`), saldo actual (`Saldo`), días de vencimiento (`vencimiento = 90`) e indicadores de morosidad (`moroso`) y suspensión (`SUSPENDIDO_CTACTE`).
   - En `CREDITOS_PERSONAS` ya existían referencias a garantes / compras adicionales (`ADICIONAL`, `DNIADICIONAL`) y CBU, lo cual encaja perfectamente con la tabla `cliente_autorizados` de `laravel/creditos`.
4. **Circuito de Ventas y Compras (`MOVIMIENTO`):**
   - Operaciones registradas:
     - `VENTA` (136.468 comprobantes): Emitidos principalmente como `FACTURA B` (134.146), `FACTURA A` (359) y `FACTURA E` (206 para operaciones de Tierra del Fuego / Ley 19.640).
     - `COMPRA` (456 comprobantes): Ingresos de mercadería de proveedores con sucursal (punto de venta proveedor), número de factura y detalle de artículos comprados en `MOVIMIENTO_DETALLE`.
     - `ACREDITACION` (169.986) y `PRESENTACION` (70.615): Movimientos vinculados a cuotas y cobranzas.
   - Formas de pago registradas en Access:
     - `CREDITO PERS.` (Forma 10): Genera el crédito personal en cuotas.
     - `EFECTIVO` (Forma 1), `CTA/CTE` (Forma 2), `TARJETA` (Forma 3), `TRANSFERENCIA` (Forma 21), `MERCADO PAGO` (Forma 23), `GO CUOTAS` (Forma 24).
     - Nota llamativa: Existe la forma de pago 12 etiquetada como `TRELEW`, confirmando que históricamente ya cruzaban operaciones entre ambas plazas.

---

### 4.3 Mapeo de Campos de Access a la Base Unificada Laravel

```mermaid
classDiagram
    class Access_PERSONAS {
        +IDPERSONA
        +LEGAJO (Nro Cuenta)
        +RSOCIAL
        +Cuit (DNI/CUIT)
        +Calle, localidad, CP, Provincia
        +Telefonos, Email
        +Limite, Saldo, SUSPENDIDO_CTACTE
        +Categoria (CLIENTE / PROVEEDOR)
    }

    class Laravel_Cliente {
        +id (bigint)
        +dni (integer, unique)
        +cuit_cuil (varchar)
        +nro_cuenta (varchar)
        +nombre (varchar)
        +cbu (varchar)
        +direccion, id_localidad
        +tel1, tel2, email
        +limite, saldo, suspendido
        +id_sucursal
    }

    class Access_PRODUCTOS {
        +IdProducto (Barcode 12 dig)
        +Producto (Descripcion)
        +Categoria, Subcategoria, proveedor
        +Stock, Costo, IVA, lista1 (PVP)
    }

    class Laravel_Producto {
        +id (bigint)
        +codigo (varchar)
        +codigo_barra (varchar, index)
        +descripcion (varchar)
        +categoria_id, subcategoria_id, proveedor_id
        +precio_costo (decimal)
    }

    class Laravel_ProductoStock {
        +producto_id
        +sucursal_id (1: San Martin, 2: Antartida, 3: Trelew, 4: Camion)
        +stock (decimal)
        +precio_venta (decimal)
        +punto_compra (decimal)
    }

    Access_PERSONAS --> Laravel_Cliente : Migra Clientes
    Access_PRODUCTOS --> Laravel_Producto : Migra Catalogo Base
    Access_PRODUCTOS --> Laravel_ProductoStock : Asigna Stock a Sucursales Ushuaia
```

---

## 5. Estrategia de Migración de Datos (Access + lamarina2 ➔ Laravel)

Dado que la base de datos de Access ya se encuentra disponible localmente en el proyecto (`c:\wamp64\www\laravel\app\db.mdb`), el proceso de migración se automatiza mediante comandos de consola de Laravel (`artisan` commands):

1. **Paso 1: Migración de Catálogos Geográficos y Sucursales:**
   - Alta de las 4 sucursales oficiales con sus códigos:
     - `USH-SM`: Ushuaia San Martín (ID: 1).
     - `USH-ANT`: Ushuaia Antártida (ID: 2).
     - `TW-CEN`: Trelew Centro (ID: 3).
     - `TW-INT`: Trelew Interior / Camión (ID: 4).
2. **Paso 2: Migración del Catálogo de Productos (15.146 artículos):**
   - Script Artisan que lee `PRODUCTOS` de `db.mdb` vía OLEDB/ODBC.
   - Normaliza categorías, subcategorías y proveedores.
   - Puebla `productos` y crea los registros de `productos_stock` con el stock actual asignado a la sucursal de origen (San Martín).
3. **Paso 3: Unificación del Padrón de Clientes:**
   - **Desde Access (`PERSONAS`):** Se migran los 2.439 clientes asignándoles su `nro_cuenta = LEGAJO`, `cuit_cuil = Cuit`, límite y saldos.
   - **Desde Trelew (`lamarina2.clientes`):** Se migran los clientes de Trelew e Interior con su `DNI`, `CBU`, `tipo_haber` y `sucursal` correspondiente.
   - **Desduplicación:** Si un cliente existe en ambas plazas (coincidencia de DNI / CUIT), se consolida en un único legajo multi-sucursal preservando su CBU de Chubut y su Nro. de Cuenta de Ushuaia.
4. **Paso 4: Migración de Deudas Vivas, Ventas, Pagos y Cuentas Corrientes (Cortes Definitivos San Martín y Chubut):**
   - **San Martín (`US`):** Migración idempotente vía paquetes `.json.gz` (`app:export-san-martin-mdb` / `app:apply-san-martin-sync` y `app:export-btf-devoluciones` / `app:import-btf-devoluciones`) cubriendo productos/stock San Martín (`US`), clientes + saldos de Cuenta Corriente, créditos y cuotas activas, ventas recientes con ítems, cobros de Cta. Cte. (`recibos`) y devoluciones BTF 2026, más regularización `app:descontar-antartida-de-san-martin` / `app:descontar-ventas-antartida` entre `US` y `UA` desde el 03/12/2026.
   - **Chubut (`TW` / `IN`):** Migración quirúrgica idempotente vía `storage/app/chubut_sync.json.gz` (`app:export-chubut-sync` / `app:apply-chubut-sync`) desde el SQL actualizado de `lamarina`, sincronizando presentación activa `#107`, localidades, clientes con `estado_banco`/`fecha_estado_banco`, autorizados, créditos (`T`/`I`/`RE`/`DE`) con `id_presentacion` exacto calculado desde `cuotas.PRESENTACION - cuotas.CUOTA`, cuotas completas (recuperando todas las cuotas `RE`/`DE`), recibos, novedades, devoluciones BCH 2026 (`rendis` → `envios_bancarios`) y correlativos sin alterar Ushuaia.

---

## 6. Plan de Desarrollo e Integración Técnica

Se adopta como **repositorio base el proyecto `laravel/creditos`** debido a que cuenta con la versión más reciente del framework, arquitectura limpia de modelos, auditoría `OwenIt\Auditing`, gestión de lotes y tests.

### Etapas de Construcción:

- **Etapa A (Stock y Catálogo):**
  - Trasladar las migraciones, modelos (`Producto`, `ProductoStock`, `ProductoMovimiento`, `ProductoCategoria`, `ProductoSubcategoria`, `Proveedor`) y controladores de stock probados en `laravel/app` hacia `laravel/creditos`.
  - Agregar soporte de código de barras (`IdProducto` de 12 caracteres) y vistas Blade con estilo armonizado.
- **Etapa B (Compras y Facturación a Proveedores):**
  - Implementar modelo `FacturaCompra` y su interfaz para cargar facturas/remitos de proveedores, impactando automáticamente en `productos_stock` y generando el movimiento `ingreso`.
- **Etapa C (Punto de Venta POS y Ventas Multi-Medio):**
  - Construir el controlador de Ventas/POS en `laravel/creditos` combinando la lectura rápida con pistola de código de barras de `laravel/app/ventas/create.blade.php` con la selección de medios de pago y acceso directo **`📊 Estado de Cuenta`** desde el buscador de clientes del POS.
  - Al seleccionar "Crédito Personal", validar el disponible del cliente y disparar automáticamente el alta de `Credito` + `Cuota` calculando la tasa según la cantidad de cuotas (0% en 1, +6% por cuota), habilitando en la ficha del crédito la **transferencia de titularidad entre clientes** (`POST /creditos/{credito}/transferir`) y el **corrimiento de presentación** (`-1` / `Al mes en curso` / `+1`, `POST /creditos/{credito}/mover-presentacion`), además del semáforo de mora **`A Pagar (Mes)`** en `/clientes`.
- **Etapa D (Conciliación Bancaria Oficial BTF & BCH a Prueba de Fallas):**
  - Módulo `/bancos/envios` con ciclo de vida en 3 estados (`borrador` → `enviado` → `parcial`/`conciliado`), bloqueo de doble confirmación por banco mientras existan pendientes, visibilidad **`📤 Enviado al cobro`** en Estado de Cuenta y Detalle de Crédito (solo envíos confirmados), y bonificación automática de mora post-corte cuando la devolución cobrada llega luego del cierre de lote (día 20).
  - **BTF (Ushuaia — Ente 148, DBE v2.51):** consolidado por cliente con fecha de presentación y tope opcional, exportación oficial `.prn` (132 chars ANSI CR+LF + línea en blanco final) e importación automática `OUTDBE-*` (`099`, `001`..`086`).
  - **Banco del Chubut (BCH — CUIT 30-71699602-2, Diseño V2):** priorización estratégica de 10 niveles por crédito/cuota (`CBU 083%`, `medio_pago_preferido = 1`), 3 fechas de vencimiento, tope por cuota (`$500.000`) y tope total (`$160.000.000`), exportación oficial `.txt` (250 chars `D` + trailer `T` `V2`), **Nota de Presentación** imprimible e importación automática `.rendi` (`ACE`, `R02`..`R99`, `ANU`).
- **Etapa E (Scripts de Ingesta desde `db.mdb`):**
  - Ejecutar la carga inicial de los 15.146 artículos y el padrón de clientes.

---

## 7. Infraestructura y Servidor de Producción

- **Servidor SSH / SCP:** `root@app.tiendaslamarina.com.ar` (Host interno: `vps-4866941-x`)
- **Ruta de Despliegue:** `/var/www/html/app`
- **Dominio Principal:** `https://app.tiendaslamarina.com.ar`
- **Servidor Web:** Nginx / Apache sobre Linux
- **Base de Datos:** MySQL / MariaDB (`lamarina_v4`)
- **Acceso Administrativo:** SSH mediante llave pública / credenciales root
- **Comando SCP para Base de Datos:**
  ```powershell
  scp c:\wamp64\www\laravel\creditos\database\backups\lamarina_v4_prod_20261105_085736.zip root@app.tiendaslamarina.com.ar:/var/www/html/app
  ```

---

## 8. Servicio y Monitor Unificado de Impresión Local (`puente-impresion/`)

Evolución del puente fiscal Hasar 2G en **Go** hacia un **Monitor Gráfico de Impresión Unificado** (`LaMarina-PrintMonitor.exe`, puertos `HTTP :8585` / `HTTPS :8586`) que centraliza en cada puesto de trabajo:
1. **Controlador Fiscal Hasar 2G** (XML/HTTP retrocompatible 100%).
2. **Etiquetadora Zebra TLP 2844 / GC420t** (EPL2 / ZPL II nativo RAW vía `winspool.drv` o TCP `:9100`).
3. **Comandera Térmica 58mm / 80mm** (ESC/POS con QR ARCA y corte automático o PDF silencioso).
4. **Impresora de Documentos / Pagarés (HP Láser / Epson)** (HTML → PDF headless + impresión silenciosa nativa Windows sin cambiar impresora predeterminada).

Incluye interfaz gráfica local con desplegables cuya primera opción predeterminada es **`🚫 Sin impresora`** (seguida de conexión por IP e impresoras de Windows con disponibilidad en vivo), validación previa estricta que responde HTTP `503` (`SIN_IMPRESORA` / `IMPRESORA_NO_DISPONIBLE` / `IMPRESORA_NO_EXISTE`) a la aplicación web si el canal no está disponible, fichas de propiedades + acceso directo a Propiedades/Preferencias de Windows, monitor tipo consola en tiempo real (SSE), pantalla de configuración por puesto en Laravel (`/sistema/impresion`) y soporte de instalación como **App de Escritorio PWA** (`public/manifest.webmanifest` + Modal Universal `window.openAppModal` en `layouts/app.blade.php`) eliminando la apertura de pestañas/ventanas externas internas.


