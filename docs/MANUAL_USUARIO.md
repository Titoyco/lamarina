# Manual de Usuario Integral del Sistema — Tiendas La Marina

Bienvenido al **Manual de Usuario Operativo de Tiendas La Marina**. Esta guía ha sido diseñada para cajeros, vendedores, encargados de sucursal, personal de depósito y administradores. Describe de manera exhaustiva y paso a paso cada una de las tareas del sistema, organizadas por módulos tal como se presentan en el menú principal de navegación.

---

## Tabla de Contenidos

1. [Guía Rápida y Navegación General](#guía-rápida-y-navegación-general)
2. [Capítulo 1: Módulo Facturación y Punto de Venta (POS) — [Facturar]](#capítulo-1-módulo-facturación-y-punto-de-venta-pos--facturar)
3. [Capítulo 2: Módulo Comprobantes e Historial de Operaciones — [Comprobantes]](#capítulo-2-módulo-comprobantes-e-historial-de-operaciones--comprobantes)
4. [Capítulo 3: Módulo Control de Cajas, Turnos y Cierres Z — [Cajas]](#capítulo-3-módulo-control-de-cajas-turnos-y-cierres-z--cajas)
5. [Capítulo 4: Módulo Clientes, Cuentas Corrientes y Legajos — [Clientes]](#capítulo-4-módulo-clientes-cuentas-corrientes-y-legajos--clientes)
6. [Capítulo 5: Módulo Créditos Personales y Lotes de Presentación — [Créditos]](#capítulo-5-módulo-créditos-personales-y-lotes-de-presentación--créditos)
7. [Capítulo 6: Módulo Stock, Catálogo de Productos y Código de Barras — [Stock]](#capítulo-6-módulo-stock-catálogo-de-productos-y-código-de-barras--stock)
8. [Capítulo 7: Módulo Compras y Remitos de Proveedores — [Compras]](#capítulo-7-módulo-compras-y-remitos-de-proveedores--compras)
9. [Capítulo 8: Módulo Métricas y Business Intelligence — [Métricas]](#capítulo-8-módulo-métricas-y-business-intelligence--métricas)
10. [Capítulo 9: Módulo Recibos de Cobranza — [Recibos]](#capítulo-9-módulo-recibos-de-cobranza--recibos)
11. [Capítulo 10: Configuración del Sistema, Puntos de Venta y Servidores Fiscales ARCA — [Configuración]](#capítulo-10-configuración-del-sistema-puntos-de-venta-y-servidores-fiscales-arca--configuración)
12. [Capítulo 11: Perfil de Usuario, Seguridad y Preferencias — [Mi Perfil]](#capítulo-11-perfil-de-usuario-seguridad-y-preferencias--mi-perfil)

---

## Guía Rápida y Navegación General

### 1. Acceso al Sistema e Instalación como Aplicación de Escritorio (PWA)
1. Abra su navegador web (Google Chrome o Microsoft Edge).
2. Ingrese a la dirección web del sistema:
   - **En local / mostrador de sucursal:** `http://localhost/laravel/creditos/public/login` (o la IP asignada a su servidor local).
   - **En servidor de producción:** `https://app.tiendaslamarina.com.ar/login`.
3. Ingrese su **Nombre de Usuario o Correo Electrónico** y su **Contraseña** y presione **Iniciar Sesión**.
4. **Instalar como App de Escritorio (Recomendado para cajas y puestos fijos):**
   - En la barra de direcciones de Chrome o Edge haga clic en el ícono **«Instalar Tiendas La Marina»** (o menú `⋮` → *Guardar y compartir / Aplicaciones* → *Instalar página como aplicación*).
   - El sistema se abrirá en su propia ventana de escritorio sin pestañas ni barras del navegador.
   - **Sin ventanas emergentes externas:** todas las vistas previas de impresión (Facturas, Tickets, Pagarés, Recibos, Etiquetas, Cierre Z, Nota de Presentación) y las consultas rápidas desde el POS (**Estado de Cuenta** y **Presupuestos**) se abren dentro de un **Modal Integrado** en la misma ventana (cerrable con `ESC`).

### 2. Elementos de la Barra Superior de Navegación
- **Logo Institucional (Inicio):** Al presionar el logo de La Marina regresa a la pantalla principal.
- **Sub-barra de Accesos Rápidos (10 módulos):** `🛒 POS`, `🧾 Comprobantes`, `💵 Cajas`, `👥 Clientes`, `💳 Créditos`, `📑 Recibos`, `📦 Stock`, `📄 Compras`, `📊 Métricas` y `⚙️ Sistema`.
- **Reloj Operativo:** Muestra la fecha y hora oficial del servidor en tiempo real.
- **Mi Perfil:** Muestra su nombre de usuario. Al hacer clic puede cambiar su clave o actualizar sus datos personales.
- **Sucursal Activa:** 
  - Si es operador/cajero, visualiza la sucursal asignada a su terminal con un indicador verde.
  - Si es Administrador, dispone de un selector desplegable para alternar de sucursal en cualquier momento (`Trelew - Centro`, `Ushuaia`, etc.).
- **Punto de Venta Local (Terminal):** Permite asignar la boca de expendio fiscal (Hasar o ARCA digital) configurada para la computadora física donde está trabajando.
- **Modo Claro / Modo Oscuro:** Botón con icono de luna/sol para conmutar el contraste visual del sistema según la iluminación de la tienda (su preferencia se recuerda en el equipo).
- **Cerrar Sesión:** Cierra su turno de trabajo de forma segura.

### 3. Mapa de Atajos de Teclado Globales (Teclas Rápidas)
El sistema está optimizado para operarse 100% mediante teclado numérico y teclas de función en mostrador:
| Tecla | Acción en el Facturador (POS) |
|---|---|
| `F2` | Buscar o Cambiar Cliente (Paso 1). |
| `F3` | Foco en buscador de artículos por Código de Barras / Descripción (Paso 2). |
| `F4` | Foco en Monto Genérico / Venta Rápida (Sucursal Trelew). |
| `F5` / `F8` | Abrir ventana de Crédito Personal y planes de cuotas (Paso 4). |
| `F10` o `ENTER` | Abrir ventana de Cobro / Finalizar Venta y Emitir Comprobante (Paso 5). |
| `ESC` | Cerrar modales activos, cancelar búsquedas o iniciar una nueva venta tras imprimir. |
| `TAB` | Desplazamiento ágil entre campos de texto. |

---

## Capítulo 1: Módulo Facturación y Punto de Venta (POS) — [Facturar]

El módulo de Punto de Venta está optimizado para la velocidad en mostrador. Permite despachar ventas con código de barras, crédito de la casa, promociones, recuento rápido de mercadería y emisión de múltiples tipos de comprobantes fiscales y comerciales.

---

### Tarea 1.1: Iniciar una Venta en Mostrador
- **Ubicación:** Menú principal > **Facturar** (`/ventas/crear`).
- **Paso a Paso:**
  1. Al ingresar a la pantalla, el sistema sitúa automáticamente el cursor en el buscador de productos (código de barras).
  2. Al ingresar, lo primero que verá es el área de facturación propiamente dicha. El resumen de **Caja Abierta (Turno)** queda ubicado al final de la página para consulta rápida sin ocupar espacio superior (salvo si la caja está cerrada o tiene un Cierre Z anterior pendiente, en cuyo caso la alerta bloqueante se muestra arriba).
  3. Por defecto, la venta se inicia configurada para **Consumidor Final (CF)** y con comprobante predeterminado **Factura B**.
- **Regla de Negocio:**
  - El sistema exige que la **Caja de la Sucursal esté Abierta** en la jornada de hoy para emitir Facturas, Remitos o Notas de Crédito (los **Presupuestos** pueden emitirse en cualquier momento sin afectar caja ni stock).
  - **Faltantes de Stock sin Interrupciones:** Si carga uno o más artículos con stock insuficiente en facturación normal, el POS los agrega sin frenar prenda por prenda y los marca visualmente como `⚠️ FALTANTE`. Al presionar **Facturar (F8 / ENTER)** se abre una ventana única de revisión con todos los faltantes; al confirmar, el sistema ejecuta automáticamente y en la misma transacción el **alta por recuento** y la **baja por venta**.

---

### Tarea 1.2: Cargar Productos a la Venta
- **Paso a Paso:**
  - **Método A (Lector de Código de Barras):**
    1. Asegúrese de que el cursor esté en el campo `Código de Barras / Búsqueda (F3)`.
    2. Pase la prenda o producto frente a la pistola lectora láser.
    3. El artículo se agregará instantáneamente a la grilla con cantidad `1`. Si pasa la misma prenda nuevamente, la cantidad se incrementará automáticamente.
  - **Método B (Búsqueda por Nombre o Código Interno):**
    1. Escriba las primeras letras del producto (ej: `jean`, `remera`, `campera`, `medias`).
    2. Se desplegará una lista con sugerencias en tiempo real mostrando: Descripción, Talle/Color, Stock actual en la sucursal y Precio de venta.
    3. Con las flechas del teclado `▲` / `▼` elija el producto y presione `ENTER` para agregarlo.
  - **Método C (Monto Genérico — Venta Rápida en Trelew):**
    1. Presione `F4` para ir a la casilla `Monto Genérico ($)`.
    2. Digite el importe en pesos (ej: `15000`) y presione `ENTER`.
    3. Se agregará una línea con el artículo *"VARIOS - ARTICULO GENERICO"* con el importe ingresado.

---

### Tarea 1.3: Modificar Cantidades o Eliminar Artículos
- **Paso a Paso:**
  - **Para cambiar la cantidad:** En la columna *Cant.* de la tabla, modifique el número con el teclado o use los botones de ajuste. El total de la línea y el subtotal de la factura se recalcularán al instante.
  - **Para quitar un artículo:** Haga clic sobre el botón rojo con icono de cesto de basura `🗑️` ubicado en el extremo derecho del renglón.

---

### Tarea 1.4: Aplicar Descuentos por Artículo y Promociones
- **Objetivo:** Aplicar rebajas específicas a una prenda puntual (por ejemplo, liquidación por fin de temporada, prenda con detalle o promoción comercial).
- **Paso a Paso:**
  1. En el renglón del artículo deseado, ubique el campo **% Desc.**.
  2. Escriba el porcentaje de descuento que desea otorgar (por ejemplo `20` para un 20%, o `50` para mitad de precio).
  3. El sistema calculará automáticamente el monto bonificado en pesos (reflejado en el detalle de la venta) y actualizará el subtotal neto a cobrar.
- **Regla de Negocio:**
  - El descuento por ítem se almacena en la base de datos tanto en porcentaje como en su equivalente en pesos para garantizar la conciliación histórica de la facturación y alimentar las métricas comerciales.

---

### Tarea 1.5: Aplicar Descuento Comercial Global sobre la Factura
- **Objetivo:** Aplicar una bonificación general sobre el total final del ticket o factura.
- **Paso a Paso:**
  1. En el panel lateral derecho (Totalizador), ubique el campo **Descuento Global ($)**.
  2. Digite el importe neto que desea descontar en pesos (ej: `$1.000,00`).
  3. El total a cobrar disminuirá en ese valor exacto. Si el cliente abona con Crédito Personal, las cuotas se calcularán sobre el saldo neto resultante.

---

> **Condición ante IVA del receptor (v5.2):** al elegir *Factura A* o *Factura B* aparece un desplegable junto a los botones de comprobante para indicar la condición del cliente (A: Responsable Inscripto por defecto, Monotributista, Monotributo Social/Promovido · B: Consumidor Final por defecto, IVA Exento, No Alcanzado). Se informa a ARCA y a la Hasar y se imprime en el comprobante.

### Tarea 1.6: Cambiar el Tipo de Comprobante (Factura A, B, C, Remito, Presupuesto, NC)
- **Objetivo:** Emitir un documento comercial o fiscal diferente con los mismos productos que ya tiene cargados en pantalla, sin necesidad de volver a cargarlos.
- **Paso a Paso:**
  1. En la parte superior de la sección de cliente, ubique la botonera compacta de comprobantes:
     - `[Factura B]` *(Por defecto)*: Factura para Consumidor Final. Si la sucursal es Ushuaia, se emitirá automáticamente con la leyenda de exención de IVA (Ley 19.640).
     - `[Factura A]`: Para empresas y Responsables Inscriptos. **Exige** que el cliente seleccionado tenga CUIT válido de 11 dígitos. En pantalla observará el desglose en tiempo real de **Neto Gravado** e **IVA 21%**.
     - `[Factura C]`: Para operaciones bajo régimen simplificado.
     - `[Remito]`: Comprobante de entrega de mercadería. **Descuenta el stock físico** de las prendas, pero **NO se factura fiscalmente en ese momento** (queda registrado para facturarse después).
     - `[Presupuesto]`: Cotización previa. **NO descuenta stock** (permite emitirlo aunque no haya mercadería física en el local) y **NO tiene validez fiscal**.
     - `[Nota de Crédito]`: Ajuste o devolución de mercadería. **Reingresa el stock físico** al inventario de la sucursal y emite la Nota de Crédito fiscal.
  2. Haga clic sobre el botón deseado. El sistema actualizará el rótulo del comprobante y ajustará el comportamiento del inventario y la emisión.

---

### Tarea 1.7: Asignar un Cliente Registrado (`F2`) y Ver su Estado de Cuenta sin Salir del POS
- **Paso a Paso:**
  1. Presione la tecla `F2` o haga clic en el botón `Buscar Cliente (F2)`.
  2. Escriba el DNI, CUIT, Nro. de Cuenta, Apellido o Nombre del cliente.
  3. A medida que escribe aparecerán las coincidencias con su semáforo crediticio (`✓ HABILITADO` / `⚠ NO HABILITADO`), disponible y aviso si tiene mora.
     - **Consultar Estado de Cuenta antes o después de elegirlo:** haga clic en el botón azul **`📊 Estado Cta`** / **`📊 Estado de Cuenta`** (disponible tanto en los resultados del buscador, junto a la ficha seleccionada y dentro del modal de cobro). El Estado de Cuenta completo se abrirá en un **modal integrado** sobre el POS **sin perder ningún artículo cargado en el carrito**; presione `ESC` o `✕ Cerrar` para continuar facturando.
  4. Seleccione al cliente deseado con las flechas y presione `ENTER` (o `Elegir ↵`).
  5. En pantalla se cargarán su nombre, DNI/CUIT, estado crediticio, límite disponible, deuda en Cuenta Corriente y **Saldo a Favor (Dinero en Cuenta)**.
  6. **Para volver a Consumidor Final:** haga clic en la `✕` junto a la ficha del cliente.

---

### Tarea 1.8: Regularizar Stock por Recuento Físico en Mostrador
- **Situación:** El sistema alerta que un producto tiene stock `0` o insuficiente, pero usted tiene la prenda física en la mano en el mostrador.
- **Paso a Paso:**
  1. Al intentar agregar la prenda con stock insuficiente, se abrirá la ventana modal de **Ajuste por Recuento Rápido**.
  2. Verifique la cantidad real de prendas que tiene físicamente en el local.
  3. Ingrese la cantidad contada en el casillero `Cantidad Real en Stock`.
  4. El motivo vendrá precargado como *"Recuento físico previo a facturación en mostrador"*.
  5. Presione el botón verde **Confirmar y Regularizar Stock**.
  6. El sistema registrará un movimiento de inventario de tipo `recuento_fisico` y agregará la prenda a la factura inmediatamente, sin hacer esperar al cliente.

---

### Tarea 1.9: Cobrar con Medios de Pago Contado y Electrónicos
- **Paso a Paso:**
  1. En el panel derecho de Medios de Pago, seleccione la forma de abono:
     - **Efectivo:** Presione `ENTER` o haga clic en `Pagar Ahora`. Ingrese el dinero recibido en `Paga con:` (puede usar los botones rápidos de `$2.000`, `$5.000`, `$10.000`, `$20.000`). En pantalla verá el **Vuelto exacto a entregar**.
     - **Tarjeta de Débito / Tarjeta de Crédito:** Si la pasarela o posnet lo requiere, digite el número de cupón o transacción en el casillero de referencia.
     - **Transferencia Bancaria / QR:** Ingrese el código de comprobante o referencia bancaria.
  2. Presione el botón verde **Emitir Factura** (o el botón correspondiente al comprobante elegido).

---

### Tarea 1.10: Cobrar con Crédito Personal (Medio de Pago en Cuotas)
- **Concepto:** El **Crédito Personal** es un medio de pago financiado en cuotas fijas con Pagaré (independiente de la Cuenta Corriente abierta).
- **Paso a Paso:**
  1. Asegúrese de tener seleccionado un cliente registrado (ver Tarea 1.7).
  2. Seleccione el medio de pago **📄 Crédito Personal**.
  3. Presione `ENTER` o `F5`/`F8` para abrir la ventana de condiciones de financiación.
  4. Elija el plan de cuotas (`1 pago` sin interés o `2` a `12 cuotas` según el máximo habilitado del cliente). El sistema calculará en tiempo real el valor de cada cuota fija aplicando la tasa vigente del lote activo de la sucursal.
  5. El sistema comprobará que el importe no supere el disponible consolidado del cliente ni exceda su número máximo de cuotas autorizadas.
  6. **Autorización Excepcional por Vendedor:** Si el cliente supera levemente su límite o presenta mora pero el encargado autoriza la compra, puede marcar la casilla `Autorización excepcional por vendedor`. La venta se procesará y quedará registrada en el legajo del cliente con el nombre del usuario responsable.
  7. Presione **Confirmar Crédito y Facturar**.

---

### Tarea 1.10b: Facturar a Cuenta Corriente (Cuenta Abierta) y Cobrarla Luego con Cualquier Medio
- **Concepto:** La **📒 Cuenta Corriente** es una cuenta abierta sin cuotas ni pagaré: la mercadería se entrega y **se factura en el momento**, quedando impaga a la espera de que el cliente pase a abonar (por ejemplo, a fin de mes).
- **Paso 1 — Cargar la compra en Cuenta Corriente (POS):**
  1. Seleccione el cliente registrado (`F2` o directamente desde el modal de cobro) y cargue los artículos.
  2. En el modal de cobro elija **`📒 Cuenta Corriente`**. Verá el aviso violeta confirmando que se emite la factura y el saldo queda abierto en Cuenta Corriente.
  3. Presione **Confirmar y Facturar**. El comprobante queda emitido (sin generar crédito ni cuotas) y el monto se suma al saldo de Cuenta Corriente del cliente.
- **Paso 2 — Cobrar / Pagar la Cuenta Corriente (cuando el cliente viene a pagar):**
  1. Ingrese al **Estado de Cuenta** del cliente (desde *Clientes*, *Comprobantes* o el enlace directo en la factura).
  2. En el panel superior **`📒 Cuenta Corriente Abierta (Facturado — Pendiente de Pago)`**, presione **`💵 Cobrar / Entrega Cta. Cte.`**.
  3. Ingrese el importe a abonar (pago total o entrega parcial) y seleccione **cualquier medio de pago**:
     - **Efectivo, Tarjeta de Débito, Tarjeta de Crédito, Transferencia/QR o Dinero en Cuenta (`saldo_a_favor`):** cancela la deuda de Cuenta Corriente, registra ingreso en Caja (si corresponde) y emite un **Recibo oficial**.
     - **📄 Crédito Personal:** permite financiar el saldo de Cuenta Corriente en **1 a N cuotas** según el cupo del cliente. El sistema cancela la Cuenta Corriente, da de alta el **Crédito Personal + Cuotas + Pagaré imprimible** y emite el **Recibo oficial** **sin volver a facturar** (ya que las compras ya fueron facturadas originalmente).
  4. **Anulación segura:** si un Recibo de pago de Cuenta Corriente financiado con Crédito Personal se anula antes de registrar cobros sobre sus cuotas, el sistema elimina automáticamente el crédito generado y restituye la deuda en Cuenta Corriente. Si alguna cuota ya fue cobrada, bloquea la anulación solicitando anular esos pagos primero.

---

### Tarea 1.11: Emisión Fiscal, CAE de ARCA e Impresión
- **Paso a Paso:**
  1. Una vez confirmada la operación, el sistema ejecuta de forma atómica:
     - El alta de la venta y numeración correlativa.
     - El descuento de stock de los productos.
     - Si el punto de venta es **ARCA Digital (WSFE)**, se conecta con los servidores de la Agencia de Recaudación para obtener el **CAE (Código de Autorización Electrónico)** y la fecha de vencimiento con el código QR oficial.
     - Si el punto de venta es **Hasar**, envía la orden de impresión fiscal al controlador de la terminal.
  2. Se abrirá la ventana modal de **Venta Exitosa** mostrando la vista previa del comprobante.
  3. Dispone de botones rápidos para imprimir:
     - `🖨️ Ticket (80mm)`: Impresión térmica inmediata para entregar al cliente.
     - `📄 Hoja A4`: Factura comercial completa en duplicado.
     - `📋 Pagaré`: (Si fue a crédito personal) Imprime el pagaré con las fechas de vencimiento de las cuotas para que el cliente lo firme.
  4. Presione la tecla `ESC` o haga clic en `✕ Nueva Venta` para reiniciar el facturador y atender al siguiente cliente.

---

### Tarea 1.12: Realizar un Cambio o Devolución Directa en Mostrador (`🔄 Cambio / Devolución`)
- **Ubicación:** Menú principal > **POS** (`/ventas/crear`) > botón **`🔄 Cambio / Devolución`**.
- **Objetivo:** Resolver en un solo paso el reingreso de prendas devueltas y la entrega de prendas nuevas, facturando ante ARCA únicamente la diferencia (si existe), tanto para **Consumidor Final** (sin cargar cliente) como para clientes registrados.
- **Paso a Paso:**
  1. Presione el botón **`🔄 Cambio / Devolución`** en la botonera superior de comprobantes.
     - Si la persona **no es cliente registrado**, no necesita buscar ni cargar ningún cliente: el sistema opera automáticamente como **`Factura B — CONSUMIDOR FINAL`**.
     - Si desea abonar la diferencia con *Crédito Personal*, *Cuenta Corriente* o *Saldo a Favor* (o acreditar un sobrante en cuenta), busque y seleccione el cliente arriba con `F2`.
  2. En el panel izquierdo (**1. Mercadería que DEVUELVE**), escanee o busque la(s) prenda(s) que reingresan al stock (no exige stock previo).
  3. En el panel derecho (**2. Mercadería que LLEVA**), escanee o busque la(s) prenda(s) nueva(s) que retira (opcional si es solo devolución).
     - **Si la prenda que lleva figura sin stock (0) o insuficiente:** igual que al vender, se abrirá automáticamente la ventana de **Corrección por Recuento Físico en Mostrador**. Autorice la cantidad encontrada para ajustar el stock al instante y continuar con el cambio sin generar stock negativo.
  4. Verifique el resumen de la diferencia:
     - **Diferencia a cobrar (`Lleva > Devuelve`):** elija el medio de pago (para Consumidor Final: Efectivo, Débito, Crédito, Transferencia/QR, Cheque u Otros, con campo opcional de cupón) y presione **`✓ Facturar Diferencia`**.
     - **Diferencia a favor del comprador (`Devuelve > Lleva`):** elija el destino (*Devolver en Efectivo* o *Solo Nota de Crédito* para Consumidor Final; además *Saldo a Favor* o *Cuenta Corriente* si hay cliente cargado) y presione **`✓ Emitir NC`**.
     - **Sin diferencia (`$0`):** presione **`✓ Confirmar Cambio ($ 0)`** (no factura en ARCA).
- **Cómo queda registrado en el sistema (Trazabilidad Dual):**
  - **Lo devuelto** siempre queda registrado como una **Nota de Crédito (`NC-...`)** con los artículos devueltos y su reingreso al stock.
  - **Lo llevado** siempre queda registrado como una **Nueva Venta** (`FACTURA_B` si hubo diferencia a cobrar, o comprobante de cambio `CAM-...` si quedó cubierto por la devolución) con todos los artículos vendidos visibles en el listado de Ventas.
  - **ARCA solo factura la diferencia** (nunca duplica la facturación ni los totales de Caja), y ambos comprobantes quedan vinculados con un acceso directo desde el detalle de cada operación (`🔄 CAMBIO`).

---

## Capítulo 2: Módulo Comprobantes e Historial de Operaciones — [Comprobantes]

Agrupa y permite auditar todos los comprobantes comerciales (Facturas A/B/C, Remitos, Presupuestos, Devoluciones y Notas de Crédito), aplicar filtros multidimensionales, exportar a Excel, navegar a productos o cuentas corrientes asociadas y anular transacciones.

---

### Tarea 2.1: Consultar el Historial de Comprobantes
- **Ubicación:** Menú principal > **Comprobantes** (`/ventas`).
- **Descripción:**
  - En la parte superior dispone del acceso rápido **`📋 Presupuestos`** y tarjetas con los totales facturados reales del día/mes (excluyendo presupuestos y anuladas).
  - La grilla muestra: Número de Comprobante, Fecha y Hora, Sucursal, Cliente (con enlace al **Legajo** y acceso rápido **`📊 Estado Cta`**), Medio de Pago (en Crédito Personal, Cuenta Corriente o Saldo a Favor enlaza directo al **Estado de Cuenta**), Crédito Asociado, Monto Total, Estado (`Completada`, `Remito`, `Presupuesto` con avance `Pendiente`/`Parcial`/`Facturado`, `Anulada`) y accesos de impresión.

---

### Tarea 2.2: Filtrar Ventas por Múltiples Criterios
- **Paso a Paso:**
  1. Utilice la barra de filtros superior:
     - **Buscador General:** Ingrese parte del número de comprobante (ej: `0002-00000001`), nombre del cliente o documento.
     - **Sucursal / Región:** Filtre por sucursal específica o por jurisdicción completa (`Tierra del Fuego` o `Chubut`).
     - **Medio de Pago:** Elija Efectivo, Débito, Crédito o Crédito Personal.
     - **Tipo de Comprobante:** Filtre exclusivamente Facturas B, Facturas A, Facturas C, Remitos, Presupuestos o Notas de Crédito.
     - **Fechas Desde / Hasta:** Defina el período calendario exacto.
  2. Haga clic en **Filtrar**. La tabla y los totales se actualizarán al instante.
  3. Para restablecer todos los filtros, presione el botón gris `✕`.

---

### Tarea 2.3: Cambiar el Orden de las Tablas (Click-to-Sort)
- **Paso a Paso:**
  1. Haga clic sobre cualquier encabezado de columna que desee ordenar: *Comprobante*, *Fecha / Hora*, *Sucursal*, *Cliente*, *Medio de Pago* o *Total*.
  2. Al primer clic se ordenará de forma ascendente `▲`; al segundo clic cambiará a descendente `▼`.
  3. Sobre la tabla aparecerá una pastilla azul informando el orden activo. Puede hacer clic en *"Restablecer orden predeterminado"* para volver a la fecha más reciente.

---

### Tarea 2.4: Exportar el Listado Filtrado a Excel / CSV
- **Paso a Paso:**
  1. Aplique los filtros deseados en la barra superior (por ejemplo, todas las ventas de la semana en efectivo).
  2. Haga clic en el botón verde **📥 Exportar a Excel**.
  3. Se descargará un archivo `.csv` / `.xlsx` estructurado que contiene **exactamente las filas resultantes de su búsqueda**, respetando las fechas y filtros elegidos.

---

### Tarea 2.5: Ver el Detalle Completo de un Comprobante y Navegar a Referencias (`ventas.show`)
- **Paso a Paso:**
  1. En la fila deseada de **Comprobantes**, haga clic sobre el botón `👁️ Ver` o sobre el número de comprobante.
  2. Desde la ficha del comprobante puede navegar directamente haciendo clic en cualquier referencia vinculada:
     - **Productos:** clic en el código o la descripción de cualquier artículo para abrir su ficha de stock y movimientos (`productos.show`).
     - **Cliente:** clic en el nombre para abrir su **Legajo** (`clientes.show`) o en **`📊 Estado de Cuenta →`** para consultar deudas, cuotas, pagos y devoluciones bancarias (`clientes.estado-cuenta`).
     - **Crédito Personal / Cuenta Corriente / Saldo a Favor:** clic sobre el badge del medio de pago o sobre el bloque de Crédito Asociado para acceder al **Estado de Cuenta** o a la **Ficha del Crédito**.
     - **Turno de Caja:** clic en **`💵 Caja #... ↗`** para abrir el arqueo de caja correspondiente.

---

### Tarea 2.6: Facturar un Remito Pendiente
- **Objetivo:** Emitir la factura fiscal oficial de mercadería que previamente salió del local con un Remito.
- **Paso a Paso:**
  1. En el listado de ventas, localice el remito (estará identificado con la etiqueta amarilla `Remito`).
  2. Ingrese a ver el detalle del comprobante.
  3. En la parte superior derecha verá el botón **`🧾 Facturar Remito`**.
  4. En la ventana emergente, seleccione el tipo de factura que emitirá (`Factura B`, `Factura A` o `Factura C`).
  5. Presione **Confirmar Emisión**.
  6. El sistema solicitará la autorización a ARCA, asignará el nuevo número de factura fiscal y marcará el remito como completado.
- **Regla de Negocio:**
  - Este procedimiento **NO descuenta stock nuevamente**, ya que la mercadería fue descontada físicamente cuando se emitió el remito original.

---

### Tarea 2.6b: Emitir en Hasar 2G Ventas Importadas por Contingencia (`⏳ PEND. HASAR`)
- **Objetivo:** Emitir el ticket fiscal oficial en la Hasar 2G para ventas que fueron cargadas provisoriamente sin internet e importadas al sistema (con su stock ya descontado).
- **Paso a Paso:**
  1. En **Comprobantes (`/ventas`)**, ubique las ventas con la etiqueta roja **`⏳ PEND. HASAR`** e ingrese al detalle de cada una.
  2. *(Opcional)* Si necesita asignar un cliente registrado o ajustar el medio de pago antes de emitir el ticket fiscal, utilice **`💳 Cambiar Medio de Pago`**.
  3. Con el Monitor activo en la PC conectada a la Hasar 2G, presione **`🖨️ Mandar a Hasar`**.
  4. Al finalizar la impresión del ticket fiscal, el sistema guarda automáticamente el **número oficial devuelto por la Hasar** (ej. `00007-00102980`) y cambia la etiqueta a **`🖨️ Hasar 2G`** (sin volver a descontar stock).

---

### Tarea 2.7: Emitir y Facturar Presupuestos (Total o Parcial Manteniendo Precios)
- **Objetivo:** Cotizar mercadería con descuentos individuales y/o generales y facturar posteriormente todos o solo algunos artículos respetando exactamente el precio presupuestado.
- **Paso a Paso:**
  1. En **POS (`/ventas/crear`)**, elija el comprobante **Presupuesto**, cargue los artículos (sin exigir stock) y aplique los descuentos por ítem (`% Desc.`) y/o el descuento general (`Desc. Factura`). Presione **EMITIR PRESUPUESTO**: se guarda en **Comprobantes** sin mover stock ni caja.
  2. Para facturarlo, ingrese a **Comprobantes → `📋 Presupuestos`** y abra el presupuesto (o presione **`🧾 Facturar`**).
  3. En la tabla de artículos del presupuesto, **tilde los artículos que desea facturar** y ajuste la cantidad pendiente de cada uno (o deje todos tildados para facturar el presupuesto completo).
  4. Presione **`🧾 Facturar en POS →`**. El POS abrirá automáticamente los artículos seleccionados con el **precio congelado del presupuesto** (incluyendo descuentos individuales y la proporción del descuento general, aunque el precio de catálogo haya cambiado).
  5. Al emitir la factura, el presupuesto registra la factura emitida y actualiza su estado (`◐ Facturado Parcial` o `✓ Facturado Completo`). Si la factura se anula posteriormente, las unidades vuelven a quedar disponibles en el presupuesto.

---

### Tarea 2.8: Anular una Venta y Generar Nota de Crédito
- **Paso a Paso:**
  1. Ingrese al detalle de la venta que necesita anular.
  2. En el encabezado, presione el botón rojo **`🚫 Anular Venta`**.
  3. En la ventana emergente, escriba de manera obligatoria el **Motivo de la anulación** (mínimo 5 caracteres; ej: *"Cliente devuelve prenda por talle incorrecto"*).
  4. Haga clic en **Confirmar Anulación**.
- **Acciones que realiza el sistema automáticamente:**
  - Si los productos descontaron stock, **las unidades se reintegran de forma automática** al inventario de la sucursal registrando un movimiento de devolución.
  - Si fue a crédito personal y no registra cuotas cobradas, el crédito y su plan de cuotas se anulan.
  - Si la venta tenía CAE de ARCA, se generará la correspondiente **Nota de Crédito Electrónica** oficial.
  - El estado de la venta cambiará a `Anulada`.

---

### Tarea 2.9: Reimprimir Comprobantes (Ticket 80mm, Media A4 y Pagaré)
- **Paso a Paso:**
  - Desde el listado de **Comprobantes** o desde la ficha de detalle, dispone de botones de impresión directa (`1/2 A4`, `80mm`, `📋 Pagaré`):
    - **Ticket (80mm):** Versión térmica para rollos de caja con formato compacto y código QR ARCA.
    - **Media Hoja A4 (Solo Original) / Hoja A4:** Factura comercial con membrete, tabla discriminada de IVA y talón de firma.
  - Al hacer clic, el comprobante se abre en el **Modal Universal de Impresión** dentro de la misma ventana (sin abrir pestañas externas) y respeta la configuración de su puesto (**Monitor Local** silencioso o **Windows**). Presione `ESC` o `✕ Cerrar` para volver.

---

## Capítulo 3: Módulo Control de Cajas, Turnos y Cierres Z — [Cajas]

Garantiza la trazabilidad del efectivo, el control estricto de los fondos de caja y la auditoría al finalizar el turno comercial.

---

### Tarea 3.1: Realizar la Apertura de Caja al Iniciar el Turno
- **Ubicación:** Menú principal > **Cajas** (`/cajas`) o mediante la ventana automática que aparece al ingresar a Facturar.
- **Paso a Paso:**
  1. Al iniciar la jornada, el sistema informará que no hay una caja abierta para la sucursal.
  2. Haga clic en **Abrir Caja de Turno**.
  3. Ingrese el **Monto Inicial en Efectivo** (fondo fijo o cambio recibido para comenzar el día; ej: `$20.000,00`).
  4. Ingrese una observación si lo considera necesario.
  5. Presione **Confirmar Apertura de Caja**.
  6. La caja quedará habilitada y se autorizará de inmediato la emisión de tickets y facturas.

---

### Tarea 3.2: Regularizar Cajas de Jornadas Anteriores sin Cerrar
- **Situación:** El operador del día anterior olvidó realizar el Cierre Z antes de retirarse.
- **Regla del Sistema:** Por seguridad contable, no se puede facturar en un día nuevo arrastrando la caja de una jornada anterior.
- **Paso a Paso:**
  1. El sistema mostrará una pantalla de bloqueo con el mensaje: *"La caja abierta pertenece a una jornada anterior (DD/MM/AAAA). Debe realizar el Cierre Z de la jornada previa"*.
  2. Presione el botón **Cerrar Jornada Anterior y Abrir Nueva Caja**.
  3. El sistema registrará el arqueo y cierre del turno pendiente e iniciará la sesión de la jornada actual solicitando su fondo inicial.

---

### Tarea 3.3: Registrar un Retiro o Egreso Manual de Dinero
- **Objetivo:** Registrar salidas de dinero en efectivo de la gaveta para pagos inmediatos (ej: flete, insumos de limpieza, café, adelanto de sueldo menor).
- **Paso a Paso:**
  1. En el panel de control de caja, ubique la sección **Movimientos de Caja**.
  2. Haga clic en el botón rojo **Registrar Retiro / Egreso**.
  3. Ingrese el **Monto en Pesos** a retirar.
  4. Seleccione el **Motivo / Concepto** e ingrese una descripción detallada obligatoria.
  5. (Opcional) Digite el número de comprobante o factura del gasto.
  6. Presione **Guardar Retiro**. El saldo teórico de efectivo en caja se descontará inmediatamente.

---

### Tarea 3.4: Registrar un Ingreso Extraordinario de Dinero
- **Objetivo:** Registrar entrada de dinero a la caja no proveniente de ventas de mostrador (ej: reposición de cambio/sencillo por parte del encargado o cobranza externa).
- **Paso a Paso:**
  1. En la sección Movimientos de Caja, presione el botón azul **Registrar Ingreso Extra**.
  2. Ingrese el importe en pesos y el motivo detallado.
  3. Presione **Guardar Ingreso**. El monto se sumará al saldo teórico de efectivo.

---

### Tarea 3.5: Realizar el Arqueo y Cierre Z de Caja
- **Objetivo:** Contar el dinero físico al terminar el turno, comparar contra el sistema y cerrar la sesión.
- **Paso a Paso:**
  1. Ingrese a **Cajas** y presione el botón amarillo **Realizar Arqueo y Cierre Z**.
  2. En pantalla se exhibirá el cálculo teórico:
     $$\text{Efectivo Teórico} = \text{Fondo Inicial} + \text{Ventas Efectivo} + \text{Ingresos Manuales} - \text{Retiros}$$
  3. En el casillero **Efectivo Físico Contado**, ingrese la suma total de billetes y monedas que realmente hay en la gaveta.
  4. En tiempo real, el sistema calculará la **Diferencia (Fallo de Caja)**:
     - `$0,00`: Caja exacta.
     - Valor positivo en verde: **Sobrante de caja**.
     - Valor negativo en rojo: **Faltante de caja**.
  5. Verifique también los totales computados para Tarjetas, Transferencias y Crédito Personal.
  6. Ingrese las observaciones de cierre que considere pertinentes.
  7. Presione el botón rojo **Confirmar Cierre Z de Caja**.
  8. La sesión quedará cerrada, inhabilitando nuevas ventas hasta la próxima apertura.

---

### Tarea 3.6: Imprimir el Comprobante de Cierre Z
- **Paso a Paso:**
  1. Una vez cerrado el turno, el sistema ofrecerá dos opciones de impresión:
     - **Ticket Cierre Z (80mm):** Resumen en tira térmica para colocar junto con el dinero rendido.
     - **Planilla A4 Cierre Z:** Documento contable detallado con firma del cajero y del supervisor para la administración central.

---

## Capítulo 4: Módulo Clientes, Cuentas Corrientes y Legajos — [Clientes]

Gestiona la base de clientes de la tienda, su ficha personal, líneas de crédito y personas autorizadas.

---

### Tarea 4.1: Buscar Clientes, Semáforo de Mora (`A Pagar Mes`) y Menú Rápido
- **Ubicación:** Menú principal > **Clientes** (`/clientes`).
- **Paso a Paso:**
  1. En el campo de búsqueda escriba el DNI, CUIT, Nro. de Cuenta, CBU, Apellido o Nombre del cliente (también encuentra firmas autorizadas).
  2. Puede filtrar por Sucursal, Provincia, Localidad, Estado (`Normales` / `Suspendidos`), Estado CBU bancario o `Saldo > 0`.
  3. **Columna `A Pagar (Mes)` con Semáforo de Mora:** muestra al instante cuánto debe abonar el cliente hoy (`Atrasado + Cuota del mes + Cta. Cte.`):
     - **🟢 Verde (`✓ AL DÍA` / `✓ SIN VTO.`):** el cliente no registra mora.
     - **🔴 Rojo (`⚠ CON MORA`):** el cliente posee cuotas vencidas de meses anteriores o intereses de mora (apoyando el cursor se ve el desglose *Atrasado · Este mes · Cta. Cte.*).
  4. **Menú Contextual Resaltado:** al hacer clic en cualquier fila del cliente, se despliega su menú con las dos acciones más usadas destacadas arriba:
     - **`📊 Estado de Cuenta`** (resaltado azul)
     - **`💵 Cobrar Cuotas / Recibo`** (resaltado verde)
     - Debajo figuran *+ Nuevo Crédito (Facturador)*, *Historial de Créditos*, *Ver Legajo Completo* y *Editar Cliente*.

---

### Tarea 4.2: Dar de Alta un Nuevo Cliente
- **Paso a Paso:**
  1. En la esquina superior derecha presione el botón **+ Nuevo Cliente**.
  2. Complete los campos obligatorios:
     - **Nombre y Apellido** (o Razón Social).
     - **Tipo y Número de Documento:** Ingrese DNI para personas particulares, o CUIT (11 dígitos continuos) si el cliente requerirá Facturas tipo A.
     - **Teléfono y Celular:** Esenciales para avisos de vencimiento de cuotas.
     - **Correo Electrónico.**
     - **Domicilio Completo:** Calle, número, piso/depto, barrio y localidad.
     - **Sucursal de Origen:** Localidad donde abre la cuenta.
     - **Límite de Crédito Inicial:** Importe máximo que el cliente puede adeudar (ej: `$150.000,00`).
  3. Presione **Guardar Cliente**.

---

### Tarea 4.3: Modificar y Actualizar Datos de un Cliente
- **Paso a Paso:**
  1. En la fila del cliente haga clic en el botón azul de edición `✏️`.
  2. Modifique la dirección, teléfonos o CUIT.
  3. Presione **Actualizar Datos**.

---

### Tarea 4.4: Consultar el Legajo Integral del Cliente (`clientes.show`)
- **Paso a Paso:**
  1. Haga clic sobre el nombre del cliente o sobre el icono de legajo `📋`.
  2. Se abrirá la ficha completa donde podrá consultar:
     - **Margen de Crédito:** Total asignado, saldo utilizado y disponible en tiempo real.
     - **Deuda Exigible:** Cuotas vencidas o por vencer con sus fechas límite.
     - **Historial de Compras:** Comprobantes emitidos al cliente.
     - **Historial de Créditos y Cuotas:** Estado de cada cuota (Paga, Pendiente, En mora).
     - **Muro de Novedades y Auditoría:** Registro cronológico de llamados, acuerdos de pago y observaciones comerciales.

---

### Tarea 4.5: Modificar el Límite de Crédito de un Cliente
- **Paso a Paso:**
  1. Ingrese a la ficha del cliente.
  2. En la tarjeta de crédito presione **Modificar Límite**.
  3. Ingrese el nuevo monto autorizado y escriba la justificación (ej: *"Aumento por buen comportamiento de pago e ingresos demostrables"*).
  4. Presione **Guardar Nuevo Límite**.

---

### Tarea 4.6: Cargar Novedades o Notas de Cobranza al Legajo
- **Paso a Paso:**
  1. En la ficha del cliente, diríjase a la sección **Novedades del Legajo**.
  2. Escriba la nota (ej: *"Cliente se comunica telefónicamente; promete pasar a cancelar cuota 2 el próximo viernes"*).
  3. Presione **Agregar Comentario**. La nota quedará fechada con su usuario para que cualquier cajero la lea en mostrador.

---

### Tarea 4.7: Administrar Personas Autorizadas para Comprar
- **Objetivo:** Habilitar a familiares (cónyuge, hijos, etc.) para retirar mercadería a cuenta del titular.
- **Paso a Paso:**
  1. En el legajo del cliente, ubique la pestaña **Personas Autorizadas**.
  2. Haga clic en **+ Agregar Autorizado**.
  3. Ingrese: Nombre y Apellido, DNI, Teléfono y Parentesco.
  4. Presione **Guardar Autorizado**. En el mostrador, cuando el autorizado se presente con su DNI, el cajero podrá validar la autorización inmediatamente.

---

### Tarea 4.8: Consultar el Estado de Cuenta, Dinero en Cuenta y Cuotas Enviadas al Cobro
- **Ubicación:** Menú de cliente > **`📊 Estado de Cuenta`** (`/clientes/{id}/estado-cuenta`).
- **Qué muestra esta pantalla:**
  1. **Cinta KPI Superior:** Deuda Total Consolidada (Cuotas + Cta. Cte.), **Lo Atrasado**, **Este Mes**, **Total a Pagar** y proyección de los **Próximos 3 Meses**.
  2. **Panel de Cuenta Corriente y Dinero en Cuenta (`saldo_a_favor`):** permite ver la deuda abierta en Cuenta Corriente, cobrarla con cualquier medio (incluido **Crédito Personal** sin refacturar), y consultar el **Saldo a Favor / Dinero en Cuenta** generado por devoluciones o dobles cobros bancarios.
  3. **Indicador `📤 Enviado al Cobro`:** si el cliente tiene cuotas incluidas en un envío bancario **confirmado** que todavía aguarda devolución del banco (BTF o Chubut), aparece una alerta superior celeste y la etiqueta **`📤 Enviado BTF/BCH YYYY-MM (C...)`** sobre cada crédito y cuota afectada (nunca se muestran borradores sin confirmar).
  4. **Histórico de Envíos y Devoluciones Bancarias (Mes a Mes):** tabla cronológica con todos los débitos confirmados del cliente, resultado (`COBRADO`, `RECHAZADO` con código oficial, `DOBLE COBRO → A FAVOR`) y detalle de **mora post-corte bonificada** cuando corresponda.
  5. **Panel Lateral de Consulta Rápida (a la derecha):** muestra siempre a simple vista el **🏦 Último Estado del Banco** (código oficial, descripción, fecha, monto y fecha del último débito aceptado `ACE`/`099`) y el listado de **💬 Comentarios del Cliente** con formulario para agregar, editar o eliminar comentarios sin salir del Estado de Cuenta.

---

## Capítulo 5: Módulo Créditos Personales y Lotes de Presentación — [Créditos]

Gestiona la cartera de financiación propia de la empresa, cobro de cuotas, cálculo de intereses y emisión de pagarés.

---

### Tarea 5.1: Consultar la Cartera de Créditos
- **Ubicación:** Menú principal > **Créditos** (`/creditos`).
- **Descripción:**
  - Visualice el listado de todos los créditos otorgados por la empresa.
  - Filtre por número de crédito, cliente, sucursal o estado (`Al día`, `En mora`, `Cancelado`).

---

### Tarea 5.2: Cobrar Cuotas de Crédito en Mostrador (y Anular un Pago)
- **Paso a Paso:**
  1. Desde el menú del cliente presione **`💵 Cobrar Cuotas / Recibo`** (o desde su Estado de Cuenta presione **`💵 Emitir Recibo de Cobranza`**).
  2. Marque las cuotas a abonar (totales o entregas parciales) y seleccione el medio de pago: Efectivo, Tarjeta, Transferencia o **Dinero en Cuenta (`saldo_a_favor`)**.
  3. Presione **Emitir Recibo de Cobranza**. El sistema descuenta el saldo, cancela automáticamente el crédito si no queda deuda pendiente y abre el **Recibo Oficial** en el modal de impresión.
  4. **Anular un pago erróneo:** desde la ficha del crédito (`/creditos/{id}`), presione **`↩ Anular Pago`** en la cuota correspondiente e ingrese el motivo (reabre el crédito si estaba cancelado y deja novedad auditada).

---

### Tarea 5.3: Imprimir o Reimprimir el Pagaré de Crédito
- **Paso a Paso:**
  1. En la ficha del crédito, presione el botón dorado **`📋 Pagaré de Crédito`**.
  2. Se generará el documento legal en formato A4 donde constan las firmas, montos en letras y números, fechas de vencimiento de las cuotas y condiciones contractuales de Tiendas La Marina.
  3. Envíe a imprimir para su firma física por parte del titular.

---

### Tarea 5.4: Gestionar Lotes y Presentaciones de Créditos
- **Objetivo:** Controlar las presentaciones mensuales que agrupan los créditos para su rendición bancaria y seguimiento por lote.
- **Paso a Paso:**
  1. Ingrese a **⚙️ Sistema → Presentaciones / Lotes** (`/sistema/presentaciones`).
  2. Verifique la presentación activa de cada provincia (Chubut y Tierra del Fuego) y la tasa de interés y mora vigente.
  3. Al cerrar un lote (corte mensual), el sistema aplica la mora únicamente a las cuotas impagas vencidas y abre el ciclo siguiente.

---

### Tarea 5.5: Transferir un Crédito a Otro Cliente
- **Ubicación:** Ficha del Crédito (`/creditos/{id}`) > botón **`🔁 Transferir Cliente`**.
- **Paso a Paso:**
  1. Ingrese a la ficha del crédito que necesita reasignar.
  2. Presione **`🔁 Transferir Cliente`**.
  3. Busque al **Cliente Destino** por DNI, Nombre, CUIT o Nro. de Cuenta y selecciónelo.
  4. Escriba el **Motivo de la transferencia** (obligatorio, mínimo 5 caracteres) y presione **`🔁 Confirmar Transferencia`**.
- **Reglas de seguridad:**
  - Si el crédito tiene cuotas actualmente enviadas en un lote bancario confirmado pendiente de devolución, el sistema bloquea la transferencia hasta conciliar esa devolución.
  - Se registra automáticamente una novedad formal tanto en el legajo del cliente saliente como en el del cliente entrante.

---

### Tarea 5.6: Adelantar o Correr la Presentación de un Crédito (`-1` / `Al Mes Actual` / `+1`)
- **Ubicación:** Ficha del Crédito (`/creditos/{id}`) > botón **`📅 Mover Pres. (-1 / +1)`**.
- **Objetivo:** Ajustar en qué lote/mes vence la 1° cuota (y las siguientes) de un crédito abierto. Recuerde que el lote de cada cuota se calcula como `Lote Origen + N° Cuota`.
- **Paso a Paso:**
  1. En la ficha del crédito verifique el **Lote Origen** actual, el **Lote Activo** de la provincia y el `Lote #N` mostrado debajo de cada cuota.
  2. Presione **`📅 Mover Pres. (-1 / +1)`** y elija la acción deseada:
     - **`⏪ Adelantar (-1)`:** resta 1 presentación al lote origen (acerca todas las cuotas 1 mes; ideal si el cliente sacó hoy un crédito y quiere empezar a pagarlo este mismo mes).
     - **`🎯 Al Mes Actual`:** fija directamente el lote origen en `Lote Activo - 1` para que la **Cuota 1** venza exactamente en el mes en curso.
     - **`⏩ Correr (+1)`:** suma 1 presentación al lote origen (posterga todas las cuotas 1 mes sin afectar el lote activo de la provincia).
  3. Opcionalmente ingrese un motivo; el cambio queda auditado en las novedades del cliente.

---

### Tarea 5.7: Envíos y Devoluciones Bancarias Oficiales (BTF Ushuaia y Banco del Chubut)
- **Ubicación:** Menú principal > **Créditos** > **🏦 Envíos Bancarios** (`/bancos/envios`).
- **Flujo Seguro en 3 Pasos (A prueba de fallas):**
  1. **Paso 1 — Generar Borrador (Sin riesgo):**
     - Seleccione el banco:
       - **BTF (Ushuaia — Ente `148`):** agrupa todos los créditos/cuotas exigibles del cliente en **1 solo registro consolidado**, con **Fecha de Presentación** (puede ser distinta al día actual) y **Tope de Envío** opcional.
       - **Banco del Chubut (BCH — CUIT `30-71699602-2`):** selecciona **créditos/cuotas individuales** mediante la **priorización estratégica de 10 niveles**, **Fecha de Presentación**, **3 fechas de vencimiento**, tope individual por cuota (predeterminado `$500.000`) y **Tope Total** (predeterminado `$160.000.000`).
     - Presione **`📝 Generar Borrador`**. En estado *Borrador* **no se modifica ninguna cuota** ni se pisa ningún envío previo: puede revisar totales, consultar registros omitidos, descargar el archivo oficial (**BTF `.prn` 132 chars ANSI** o **BCH `.txt` 250 chars V2**), imprimir la **Nota de Presentación** o eliminar el borrador libremente.
  2. **Paso 2 — Confirmar Envío al Banco:**
     - Al presentar el archivo en el banco, presione **`📤 Confirmar Envío al Banco`**.
     - El sistema **bloquea automáticamente** confirmar un segundo envío del mismo banco mientras el envío anterior todavía tenga registros pendientes de devolución.
     - Recién al confirmar se congela la foto de intereses/saldos de cada cuota y aparece la etiqueta **`📤 Enviado al cobro`** en el **Estado de Cuenta** y en el **Detalle del Crédito**.
  3. **Paso 3 — Importar Devolución Oficial (`OUTDBE-*`, `*.rendi` o CSV):**
     - Suba el archivo devuelto por el banco en **Procesar Devolución** (el sistema detecta automáticamente el formato oficial **BTF `OUTDBE`** de 132 chars, **BCH `.rendi`** de 250 chars o **CSV**).
     - **Bonificación automática de mora post-corte (cierre día 20):** si la devolución llega después del cierre del lote (cuando ya se sumó mora) y el débito vuelve **Cobrado (`099` / `ACE`)**, el sistema bonifica automáticamente esa mora posterior al envío dejando la cuota en **`$0,00`**. Si vuelve **Rechazado** (`006`, `R10`, `R08`, etc.), la mora se conserva intacta.
     - **Doble cobro:** si el cliente ya había pagado en sucursal antes de llegar la devolución cobrada, el importe se acredita automáticamente en **Dinero en Cuenta (`saldo_a_favor`)**.
     - **Limpieza puntual:** si necesitara quitar un registro erróneo puntual sin alterar pagos ya asentados en cuotas, use el botón **`🗑️`** en la fila del envío.

---

## Capítulo 6: Módulo Stock, Catálogo de Productos y Código de Barras — [Stock]

Control integral de mercaderías, costos, precios de venta al público, categorías y etiquetado con código de barras.

---

### Tarea 6.1: Consultar el Catálogo e Inventario
- **Ubicación:** Menú principal > **Stock** (`/productos`).
- **Paso a Paso:**
  1. Use el buscador para ubicar productos por código de barras, código de artículo o descripción (ej: `4010`, `Jean Oxford`, `Remera estampada`).
  2. Filtre por **Categoría** (Hombre, Mujer, Niños, Accesorios), por **Fabricante/Proveedor** o por **Disponibilidad de Stock**.
  3. La grilla muestra el stock consolidado y el precio de venta actualizado.

---

### Tarea 6.2: Dar de Alta un Nuevo Producto
- **Paso a Paso:**
  1. Presione el botón verde **+ Nuevo Producto**.
  2. Complete los campos de la ficha:
     - **Código Interno** y **Código de Barras:** Digite el código EAN o dispare con la pistola sobre la etiqueta original de fábrica.
     - **Descripción:** Nombre claro de la prenda (ej: *"Remera Jersey Manga Corta Estampada"*).
     - **Rubro / Categoría y Subcategoría:** Clasificación para ordenamiento y reportes de métricas.
     - **Fabricante / Proveedor:** Marca o taller confeccionista. El selector cuenta con **buscador instantáneo por letra/nombre** (insensible a acentos, mostrando primero las coincidencias que comienzan con la letra escrita y también permitiendo buscar por código/legajo de 3 dígitos; admite teclas `↑` / `↓` y `Enter`, y muestra el nombre primero seguido del badge `[legajo]`). También disponible en la edición de productos y en la carga de remitos.
     - **Precio de Costo ($):** Monto abonado al proveedor.
     - **Margen de Ganancia (%) o Precio de Venta ($):** Al ingresar el margen deseado, el sistema calcula el precio sugerido de venta al público.
     - **Controlar Stock:** Marque esta casilla si la prenda debe descontarse físicamente con cada venta.
  3. Presione **Guardar Producto**.

---

### Tarea 6.3: Modificar Precios y Datos de un Producto (Edición en Grupo sin Perder la Búsqueda)
- **Paso a Paso:**
  1. En el listado de productos (`/productos`), busque o filtre el grupo de prendas que desea actualizar (por descripción, proveedor, categoría, etc.).
  2. Desde el menú de la fila presione **`✏️ Editar Producto`**. (Para imprimir una etiqueta directamente desde el listado, también dispone del **ícono de impresora ampliado** junto al código del artículo).
  3. Actualice el precio de venta, descripción o proveedor (usando el buscador rápido por letra/nombre) y presione el botón principal **`✓ Guardar y Volver a la Búsqueda`** (o `Enter`).
  4. El sistema guarda los cambios, sincroniza automáticamente el precio en las etiquetas y **lo devuelve al mismo listado filtrado** marcando la prenda recién editada con **`✓ Editado`**, para seguir con la siguiente sin volver a buscar. Si desea ir a la ficha detallada, utilice el botón secundario **`Guardar y Ver Ficha`**.

---

### Tarea 6.4: Consultar Stock Multisucursal de una Prenda
- **Paso a Paso:**
  1. En el catálogo de productos, haga clic sobre el botón de existencias de un producto.
  2. Se abrirá una ventana mostrando la cantidad disponible en cada local de la empresa:
     - Sucursal Trelew (Centro)
     - Sucursal Ushuaia (San Martín)
     - Depósito Central
  3. Esto le permite responderle inmediatamente al cliente si una prenda o talle está disponible en otra sucursal.

---

### Tarea 6.5: Imprimir Etiquetas con Código de Barras y Configurar el Monitor de Impresión Unificado
- **Objetivo:** Imprimir etiquetas directamente en la **Zebra TLP 2844** o **Zebra GC420t** sin cambiar la impresora predeterminada de la PC (dejando Facturas y Pagarés en la **HP Láser / Epson**, Tickets en la **Comandera** y Fiscal en la **Hasar 2G**).
- **Configuración inicial en la PC del mostrador:**
  1. Ingrese en el sistema a **⚙️ Sistema → 🖨️ Impresoras y Monitor Local** (`/sistema/impresion`) y haga clic en **`⬇️ Descargar Monitor PC (.zip)`** para bajar todos los archivos listos en un solo clic (**v2.11 — compatible con Windows 7, 8, 10 y 11 de 32 y 64 bits**: `LaMarina-PrintMonitor.exe` con motor PDF ultrarrápido en caliente + cola no bloqueante, `SumatraPDF.exe`, `INICIAR_MONITOR.bat`, `ABRIR_VENTANA_MONITOR.bat`, `config.json` y guía). Descomprima el ZIP en `C:\LaMarina-PrintMonitor\` y ejecute **`INICIAR_MONITOR.bat`**. Si cierra la ventana web del Monitor sin querer, puede reabrirla en cualquier momento con **`ABRIR_VENTANA_MONITOR.bat`** sin reiniciar el servicio.
  2. En cada uno de los 4 canales (**Fiscal Hasar 2G**, **Etiquetas Zebra**, **Comandera Térmica**, **Documentos / Pagarés**), el desplegable trae como primera opción predeterminada **`🚫 Sin impresora (No disponible en esta terminal)`**. Seleccione esa opción para los canales que no existan en esa PC, o elija **🌐 Por IP** / una **impresora instalada en Windows** (el listado muestra en vivo 🟢 *Disponible* / 🔴 *Offline*). Si la página intenta imprimir en un canal configurado como *Sin impresora* o con una impresora apagada/inexistente, el Monitor responde al instante informando que no está disponible.
  3. Presione **`⚙️ Ficha / Config`** para ajustar parámetros (en Zebra: lenguaje `EPL2` para TLP 2844/GC420t o `ZPL`, medida `50×23.5 mm`, densidad, offset) o abrir las **Propiedades / Preferencias nativas de Windows**, y verifique con **`🧪 Probar`**.
  4. En la parte inferior podrá monitorear en tiempo real todos los comandos recibidos y su estado (`✅ OK` / `❌ ERROR`).
  5. En el sistema web ingrese a **⚙️ Sistema → 🖨️ Impresoras y Monitor Local** (`/sistema/impresion`) y elija para cada tipo de comprobante (*Etiquetas*, *Pagarés*, *Facturas Media A4*, *Tickets*, *Recibos*, *Cierre Z*, *Fiscal Hasar*) si esta PC utiliza **`🟢 Servicio Propio (Monitor Local)`** o **`🪟 Impresión Windows (Navegador)`**.
- **Impresión diaria de etiquetas:**
  1. Desde Stock, seleccione la prenda (o un lote/traslado) y abra la vista de impresión de etiquetas.
  2. Ajuste la cantidad de copias y presione **Imprimir** (o el acceso directo **`🏷️ Directo Zebra`** / **`🪟 Windows`**). Si el Monitor está activo, las etiquetas saldrán inmediatamente en la Zebra en formato EPL2/ZPL sin abrir diálogo ni afectar la impresora Láser.

---

### Tarea 6.6: Ajustar Stock por Recuento Físico desde el Buscador de Stock
- **Objetivo:** Corregir rápidamente el stock de una prenda encontrada en salón que no estaba cargada en el sistema o presenta diferencia de inventario, sin abandonar la búsqueda.
- **Paso a Paso:**
  1. En **Stock** (`/productos`), busque la prenda por código, código de barras o descripción.
  2. Haga clic sobre la fila de la prenda para abrir el **menú desplegable contextual**.
  3. En la sección *Operaciones de Stock*, seleccione **`Ajustar Stock por Recuento`**.
  4. En la ventana modal:
     - Verifique la **Sucursal** y el **Stock actual en sistema**.
     - Elija el modo de recuento: **Fijar Stock Real** (ingresa la cantidad exacta contada en salón y el sistema calcula la diferencia automáticamente), **Sumar (+)** o **Descontar (-)**.
     - Revise la vista previa del movimiento (`0 → 4`, etc.) y el motivo del recuento.
  5. Presione **`✓ Confirmar Recuento`**. El stock se actualiza de inmediato y queda auditado como movimiento de tipo **`Recuento / Ajuste`** (`RECUENTO-STOCK`).

---

### Tarea 6.7: Consultar el Historial Completo de Movimientos de una Prenda
- **Objetivo:** Auditar todo el ciclo de vida de un artículo: cuándo y en qué factura se vendió, cuándo ingresó por remito/alta, devoluciones, traslados y recuentos físicos realizados.
- **Paso a Paso:**
  1. En **Stock** (`/productos`), busque la prenda y haga clic sobre la fila para abrir el **menú desplegable**.
  2. Seleccione **`Ver Historial de Movimientos`**.
  3. En la ventana emergente visualizará:
     - **Stock actual en cada sucursal** y **resumen acumulado** (Vendidas, Ingresadas, Recuentos y Devoluciones).
     - **Filtros instantáneos** por Sucursal y por Tipo (*Todos*, *Ventas*, *Ingresos*, *Recuentos*, *Devoluciones*, *Traslados*).
     - **Tabla cronológica completa** con fecha/hora, sucursal, tipo de operación, cantidad (`+`/`-`), stock anterior → nuevo, usuario y **enlace directo a cada factura o remito** para abrir el comprobante en un clic.
  4. Desde la misma ventana puede abrir directamente **`⚖️ Ajustar por Recuento`** o ir a **`Auditoría Completa →`**.

---

### Tarea 6.8: Escáner Móvil de Traslados con Cámara del Celular (`/movil/traslados`)
- **Ubicación:** Abrir directamente en el celular **`https://app.tiendaslamarina.com.ar/movil/traslados`** (o desde **Stock → Traslados** tocar **`📱 Escáner Celular (Cámara)`**). Es un módulo independiente optimizado 100% para pantalla táctil que no interfiere con el resto del sistema.
- **Paso a Paso:**
  1. Verifique las sucursales (viene precargado **Origen: Ushuaia — San Martín** → **Destino: Ushuaia — Antártida**, editable o invertible con `⇄`, y con modo alternativo **`➕ Solo Ingreso`** para mercadería que no viene de otra sucursal).
  2. Toque **`📷 Activar Cámara para Escanear`** y permita el acceso a la cámara trasera (puede activar la linterna `🔦` en depósitos con poca luz). También puede escribir un código/descripción en el buscador debajo.
  3. Apunte al código de barras de la prenda: al leerlo emite un sonido + vibración y muestra la tarjeta con el **stock actual en Origen y Destino** y el selector táctil de **Cantidad (`−` / `+`)**.
  4. Elija **`✅ Aprobar Traslado`** para descontar de Origen y sumar en Destino al instante, o **`➕ Al Lote`** para acumular varias prendas y aprobarlas todas juntas.
  5. Debajo verá la lista **✅ Aprobados Hoy** con el stock actualizado y el botón **`↩ Deshacer`** para revertir cualquier escaneo erróneo en un toque.

---

## Capítulo 7: Módulo Compras y Remitos de Proveedores — [Compras]

Ingreso formal de mercaderías enviadas por proveedores mayoristas, actualización de costos e incremento automático del inventario.

---

### Tarea 7.1: Registrar el Ingreso de un Remito de Proveedor
- **Ubicación:** Menú principal > **Compras** (`/remitos`).
- **Paso a Paso:**
  1. Presione el botón **+ Nuevo Remito de Compra**.
  2. Ingrese los datos de cabecera:
     - **Proveedor:** Seleccione la fábrica o distribuidor mayorista.
     - **Número de Remito / Factura del Proveedor:** Número que figura en el papel de entrega.
     - **Fecha de Recepción.**
     - **Sucursal de Destino:** Local físico donde se descarga la mercadería.
  3. Presione **Crear Remito**.

---

### Tarea 7.2: Cargar Artículos al Remito de Compra e Imprimir Etiquetas en el Acto
- **Paso a Paso:**
  1. En la pantalla de carga del remito (`/remitos/nuevo`), busque los productos del proveedor que llegaron en el paquete o presione **`+ Nuevo Artículo en Catálogo`** para dar de alta una prenda nueva sin salir del remito.
  2. Para cada producto ingrese o ajuste:
     - **Cantidad** de unidades recibidas (ej. `2`).
     - **Precio de compra (costo)** y **Precio de venta al público** (incluye botón rápido **`Usar x2`**).
  3. **Impresión inmediata de etiquetas desde la misma carga (sin perder el remito):**
     - **Por renglón:** en la columna **Etiquetas** de cada fila verá el botón **`🏷️ (N)`** con la cantidad exacta cargada (si cargó `2`, imprime `2` etiquetas usando el **precio de venta actualizado** de esa fila). Con el Monitor Zebra activo sale directo en 1 clic (`P2`) y la fila queda marcada **`✓ (2)`**; si luego aumenta la cantidad a `4`, el botón cambia a **`🏷️ +2`** para imprimir solo las 2 faltantes. El icono **`👁️`** abre la vista previa en modal para elegir copias manualmente o imprimir por Windows.
     - **Al crear un artículo nuevo (`+ Nuevo Artículo en Catálogo`):** puede indicar la **Cantidad a Ingresar** y dejar tildada la casilla **`🏷️ Imprimir automáticamente N etiqueta(s) al crear el artículo`**; al confirmar el alta, se agrega al remito y salen sus etiquetas al instante.
     - **En lote (todo el remito o solo pendientes):** arriba de la tabla dispone de **`🏷️ Imprimir Etiquetas (X)`** (envía todas las etiquetas del remito en un solo trabajo) y **`🏷️ Pendientes (Y)`** (imprime solo los renglones o diferencias aún no impresos).

---

### Tarea 7.3: Confirmar el Remito, Impactar en el Stock y Reimprimir Etiquetas
- **Paso a Paso:**
  1. Revise que la cantidad total de prendas coincida con el bulto físico recibido.
  2. Presione **`Guardar Entrega Parcial`** (si continuará cargando el remito en etapas) o **`Recepcionar y Finalizar Remito`**.
  3. El sistema sumará automáticamente las unidades al stock de la sucursal receptora y actualizará los costos y precios de venta del catálogo. El remito quedará registrado como histórico auditado.
  4. Desde el comprobante del remito guardado (`/remitos/{remito}`) también puede reimprimir **`🏷️ Imprimir Etiquetas (X)`** de todo el remito o las etiquetas de cualquier renglón individual con un clic.

---

## Capítulo 8: Módulo Métricas y Business Intelligence — [Métricas]

Panel analítico ejecutivo estilo PowerBI para la dirección y gerencia. Permite evaluar la rentabilidad, ventas por rubro, cobros y descuentos aplicados.

---

### Tarea 8.1: Interpretar los Indicadores Clave (KPIs)
- **Ubicación:** Menú principal > **Métricas** (`/metricas`).
- **Indicadores Principales en Pantalla:**
  - **Facturación Bruta:** Total vendido a precios de lista.
  - **Total Descuentos:** Suma de todas las bonificaciones otorgadas (descuentos por ítem, promociones y descuentos globales de factura).
  - **Facturación Neta:** Dinero real comercializado: $\text{Facturación Neta} = \text{Bruta} - \text{Descuentos}$.
  - **Total Prendas Vendidas:** Volumen físico de prendas comercializadas.
  - **Ticket Promedio:** Gasto promedio por cliente por operación.
  - **Cobranzas de Crédito:** Dinero recuperado de la cartera de crédito personal.

---

### Tarea 8.2: Filtrar Métricas por Período de Tiempo
- **Paso a Paso:**
  1. En la botonera rápida superior elija uno de los presets predefinidos:
     - `Hoy` | `Últimos 7 días` | `Este Mes` | `Mes Anterior` | `Año Actual` | `Histórico Completo`.
  2. O bien elija un rango exacto con los selectores de calendario `Fecha Desde` y `Fecha Hasta`.
  3. Todas las tablas, gráficos y totales se recalcularán automáticamente en milisegundos.

---

### Tarea 8.3: Analizar Tablas Multidimensionales de Rendimiento
- **Secciones Disponibles:**
  - **Por Categoría y Subcategoría:** Identifique qué sectores generan mayor rentabilidad (ej: Dama, Caballero, Blanco, Calzado).
  - **Por Fabricante / Proveedor:** Muestra qué marcas tienen mayor rotación en las tiendas.
  - **Por Sucursal:** Comparativa en paralelo entre Trelew y Ushuaia.
  - **Por Medio de Pago:** Distribución porcentual entre efectivo, tarjetas de débito/crédito y cuenta corriente.
  - **Por Tipo de Comprobante:** Volumen de Facturas B, Facturas A, Remitos y Notas de Crédito.

---

### Tarea 8.4: Exportar las Métricas a Planilla de Cálculo
- **Paso a Paso:**
  1. Aplique los filtros temporales y de sucursal que desea reportar.
  2. Presione el botón **📥 Exportar Métricas a Excel**.
  3. Se descargará un archivo estructurado con todos los cuadros tabulados para armar reportes de directorio o balances contables.

---

## Capítulo 9: Módulo Recibos de Cobranza — [Recibos]

Auditoría y control de los comprobantes emitidos por pagos de clientes sobre sus cuentas de crédito.

---

### Tarea 9.1: Consultar Recibos Emitidos
- **Ubicación:** Menú principal > **Recibos** (`/recibos`).
- **Descripción:** Muestra la lista de todos los recibos de cobro confeccionados, indicando fecha, número de recibo, cliente, importe cobrado y cajero que recibió el dinero.

---

### Tarea 9.2: Reimprimir o Anular un Recibo de Cobranza
- **Paso a Paso:**
  1. Busque el recibo por nombre de cliente o número.
  2. Haga clic en `🖨️` para abrir la vista de impresión dentro del **Modal Universal** (Ticket 80mm / A4) y entregar la constancia al cliente.
  3. **Anular un Recibo:** desde el detalle del recibo (`/recibos/{id}`) presione **Anular Recibo**. El sistema revierte los pagos imputados en cuotas, restituye el **Dinero en Cuenta (`saldo_a_favor`)** si se utilizó como medio de pago, y si el recibo había financiado una Cuenta Corriente con **Crédito Personal** sin cuotas pagadas, anula también ese crédito y restituye el saldo de Cuenta Corriente.

---

## Capítulo 10: Configuración del Sistema, Puntos de Venta y Servidores Fiscales ARCA — [Configuración]

Administración técnica de controladores fiscales, facturación digital ante la Agencia de Recaudación y Control Aduanero (ARCA/AFIP) y respaldos.

---

### Tarea 10.1: Administrar Puntos de Venta
- **Ubicación:** Menú superior derecho > Puntos de Venta (`/sistema/puntos-venta`).
- **Paso a Paso:**
  1. Visualice las bocas de expendio dadas de alta por sucursal.
  2. Cada punto de venta tiene asignada su modalidad:
     - `fiscal_hasar`: Conectado a controlador físico Hasar 2G en la red local.
     - `arca_wsfe`: Facturación electrónica digital directa mediante Web Services de AFIP.
  3. Puede editar la IP, puerto o crear un nuevo punto de venta para un nuevo puesto de trabajo.

---

### Tarea 10.2: Configurar Facturación Digital ARCA (WSAA + WSFEv1)
- **Requisitos de Certificados:**
  1. Obtenga en la web de AFIP el Certificado Digital X.509 (`.crt`) y la Clave Privada (`.key`) vinculada al CUIT correspondiente.
  2. Almacene los archivos de forma segura dentro de la carpeta protegida:
     - `storage/app/arca/arca_homo.crt` y `arca_homo.key` *(Ambiente de prueba / homologación)*.
     - `storage/app/arca/arca_prod.crt` y `arca_prod.key` *(Ambiente real de producción)*.
  3. El sistema nunca sube estos archivos a repositorios públicos por directiva de seguridad.
  4. Los tokens de autorización (TA) y tickets de acceso se generan y renuevan automáticamente en `storage/app/arca/tokens/`.

---

### Tarea 10.3: Probar Conexión y Emisión Digital en Homologación
- **Paso a Paso:**
  1. En la lista de Puntos de Venta, ubique aquel con modalidad `arca_wsfe`.
  2. Presione el botón **Probar Emisión Homologación**.
  3. El sistema consultará el estado de los servidores de ARCA (`AppServer`, `DbServer`, `AuthServer`), obtendrá el último comprobante autorizado (`GetLastVoucher`) y generará una factura de prueba solicitando CAE.
  4. En pantalla se exhibirá el resultado exitoso con el número de CAE de 14 dígitos otorgado por el organismo fiscal.

---

### Tarea 10.4: Asignar el Punto de Venta y Descargar el Monitor de Impresoras en la Terminal
- **Paso a Paso:**
  1. En la barra superior, haga clic en el icono de impresora / terminal fiscal para asignar el punto de venta de la PC y presione **Guardar Puesto Local**.
  2. Para instalar el **Monitor de Impresoras v2.10** (compatible con Windows 7/8/10/11 de 32 y 64 bits: Hasar 2G, Zebra TLP 2844 / GC420t, Comandera, HP Láser/Epson) en una PC nueva, ingrese a **⚙️ Sistema → 🖨️ Impresoras y Monitor Local** (`/sistema/impresion`) y presione **`⬇️ Descargar Monitor PC (.zip)`**. Descomprima `LaMarina-PrintMonitor-Windows.zip` en `C:\LaMarina-PrintMonitor\` y ejecute `INICIAR_MONITOR.bat`. Si cierra la ventana del Monitor sin querer, puede reabrirla con `ABRIR_VENTANA_MONITOR.bat` (o `M` + `Enter` en la consola).
  3. **Auto-impresión automática al facturar con Crédito Personal:** cuando el Monitor está activo y los canales están configurados en *Servicio Propio*, al confirmar una factura en el POS el sistema envía automáticamente:
     - En terminales **Hasar 2G**: el ticket fiscal a la Hasar 2G y el **Pagaré** a la impresora de Documentos (Láser/Epson).
     - En terminales **ARCA**: la **Factura** a la impresora de Documentos (Media A4) o Comandera y a continuación el **Pagaré** a la impresora de Documentos en orden secuencial.
     - Una vez enviados ambos, presionar `Enter` pasa directo a **Siguiente Venta** sin duplicar copias.

---

### Tarea 10.5: Generar y Descargar una Copia de Seguridad (Backup)
- **Paso a Paso:**
  1. Ingrese a la sección de **Copias de Seguridad**.
  2. Presione el botón **Generar Backup Completo**.
  3. El sistema volcará toda la base de datos MySQL (ventas, productos, clientes, stock, cajas) y generará un archivo comprimido descargable `.zip` con fecha y hora.
  4. Guarde el archivo en un disco externo o almacenamiento seguro.
  - **Restauración:** Requiere clave de Administrador y realiza un auto-respaldo preventivo antes de sobrescribir cualquier tabla para evitar pérdida involuntaria de datos.

---

### Tarea 10.6: Sincronización y Migración Quirúrgica de Datos (Solo Administradores)
- **Propósito:** Herramientas de consola (`php artisan`) idempotentes para sincronizar datos entre sucursales sin afectar otras plazas:
  - **Ushuaia San Martín (`db.mdb` → Donweb):** `app:export-san-martin-mdb` / `app:apply-san-martin-sync` (productos, stock `US`, clientes, cuentas corrientes, créditos, ventas y cobros Cta. Cte.) y `app:export-btf-devoluciones` / `app:import-btf-devoluciones`.
  - **Regularización de stock San Martín / Antártida:** `app:descontar-antartida-de-san-martin` y `app:descontar-ventas-antartida`.
  - **Chubut (`lamarina.zip` → Donweb):** `app:export-chubut-sync` / `app:apply-chubut-sync` (presentación activa `#107`, localidades, clientes con `estado_banco`, autorizados, créditos `T`/`I`/`RE`/`DE` con lote origen exacto, cuotas completas, recibos, novedades, devoluciones BCH 2026 y correlativos, sin tocar Ushuaia).
- *Nota:* Para el uso diario de **Envíos y Devoluciones Bancarias (BTF / BCH)**, consulte la **Tarea 5.7** en el Capítulo 5.

---

### Tarea 10.7: Administrar Tablas Auxiliares y Catálogos del Sistema (ABM Completo)
- **Ubicación:** Menú principal > **⚙️ Sistema** (`/sistema`) > bloque superior **Tablas Auxiliares y Catálogos del Sistema (ABM)**.
- **Tablas disponibles para Alta, Baja y Modificación (ABM):**
  1. **Categorías y Subcategorías de Stock (`/categorias`):** alta, edición y eliminación de rubros principales y subcategorías para clasificar mercadería y métricas.
  2. **Medios de Pago (`/sistema/medios-pago`):** configuración de formas de cobro activas, tipo base (`efectivo`, `tarjeta`, `credito`, `ctacte`, `saldo_favor`, `banco`, etc.), recargos/descuentos e impacto en caja.
  3. **Estados Bancarios (`/sistema/estados-banco`):** códigos de retorno bancarios (ej. `ACE`, `099`, `R10`, `R08`, `R02`, `006`) y sus descripciones oficiales para envíos/devoluciones BTF y Chubut.
  4. **Condiciones de IVA (`/sistema/condiciones-iva`):** categorías fiscales (Responsable Inscripto, Monotributo, Exento, Consumidor Final, etc.) con protección contra borrado si están asignadas a proveedores.
  5. **Localidades y Provincias (`/sistema/ubicaciones`):** padrón geográfico, códigos postales y relación con provincias.
  6. **Sucursales y Sedes (`/sistema/sucursales`):** sedes activas, domicilios comerciales y datos fiscales propios.
  7. **Puntos de Venta (`/sistema/puntos-venta`):** cajas fiscales Hasar 2G y electrónicas ARCA.
  8. **Proveedores / Fabricantes (`/proveedores`):** padrón de fábricas y prefijos de 3 dígitos (`legajo`) para códigos CODE128.
  9. **Comentarios de Clientes (`/sistema/comentarios-clientes`):** listado ABM centralizado de comentarios/novedades de todos los clientes con filtros por jurisdicción (Chubut/TDF), sucursal, fechas y texto, alta con buscador rápido de cliente, edición y baja.
  10. **Listado de Devoluciones Bancarias (`/sistema/devoluciones-banco`):** consulta histórica unificada de todas las devoluciones BTF (TDF) y BCH (Chubut) con nombre del cliente, fecha, código de resultado y monto, KPIs resumen y exportación CSV.
  11. **Informe de Clientes para Excel (`/sistema/informe-clientes`):** descarga en **Excel nativo `.xlsx`** (o `.csv`) filtrable por **Chubut**, **TDF** o **Todos** (y opcionalmente solo con deuda o solo débito en cuenta), con **1 sola fila por cliente**, 17 columnas con encabezados cortos (`≤ 10` caracteres: `DNI`, `CLIENTE`, `SUCURSAL`, `MEDIO_PAGO`, `CBU_CTA`, `ULT_COMPRA`, `TOT_DEUDA`, `TOT_INTER`, `TOT_ENTREG`, `TOT_PAGAR`, `FEC_EST_BC`, `ULT_EST_BC`, `ULT_DEB_BC`, `TELEFONO`, `DOMICILIO`, `LOCALIDAD`, `COMENTARIO`) y todos los comentarios unificados en una sola celda (`fecha: comentario`).

---

### Tarea 10.8: Consulta Pública Rápida de Estado de Cuenta por DNI (`/consulta`)
- **Ubicación:** **`https://app.tiendaslamarina.com.ar/consulta`** (acceso público sin inicio de sesión; optimizada para celulares, tablets y mostradores).
- **Paso a Paso:**
  1. Ingrese el **DNI** del cliente (solo números, con o sin puntos) y presione **`🔍 Buscar`**.
  2. La pantalla muestra el **Nombre del Titular**, **4 cuadros de colores** (**TOTAL DEUDA**, **ATRASADO**, **INTERESES**, **A PAGAR**), **Límite Asignado y Disponible**, la proyección de los próximos 4 meses (**MES 1**, **MES 2**, **MES 3**, **MES 4**) y los **🏦 Últimos Informes del Banco** de la última fecha registrada.
  3. **Enviar por Mail:** al pie aparece el campo de correo electrónico (autocompletado automáticamente si el cliente ya tiene mail en la base de datos, pero **editable** para cambiarlo antes de enviar) y el botón **`📧 Enviar por Mail`** para remitir ese mismo resumen por Gmail.
  4. **Privacidad y Seguridad:** nunca muestra CBU, número de cuenta, domicilio, teléfono ni comentarios internos; cuenta con protección contra inyección SQL, bots, fuerza bruta y spam. Presione **`✕ Nueva consulta`** para limpiar la pantalla.

---

## Capítulo 11: Perfil de Usuario, Seguridad y Preferencias — [Mi Perfil]

Ajustes individuales de la cuenta del operador y ergonomía de trabajo.

---

### Tarea 11.1: Modificar Nombre, Correo y Contraseña
- **Ubicación:** Menú superior derecho > **Mi Perfil** (`/profile`).
- **Paso a Paso:**
  1. Ingrese su nuevo nombre o correo si hubo modificaciones.
  2. Para cambiar su contraseña:
     - Ingrese su **Contraseña Actual**.
     - Ingrese su **Nueva Contraseña** (mínimo 8 caracteres combinando letras y números).
     - Confirme la nueva contraseña.
  3. Presione **Guardar Cambios**.

---

### Tarea 11.2: Cambiar la Sucursal Activa (Solo Administradores)
- **Paso a Paso:**
  1. En la barra superior, localice el selector desplegable **Sucursal Activa (Admin)**.
  2. Seleccione la sucursal a la que desea conmutar (ej: pasar de *Trelew* a *Ushuaia*).
  3. La página se recargará automáticamente mostrando el stock, las cajas, los lotes de crédito y los datos fiscales de la sucursal seleccionada.

---

### Tarea 11.3: Conmutar entre Modo Oscuro y Modo Claro
- **Paso a Paso:**
  1. En la barra superior, haga clic en el botón con icono de Luna / Sol.
  2. El sistema alternará entre la paleta clara estándar y la paleta oscura de alto contraste visual (Dark Mode), reduciendo el cansancio visual en turnos prolongados.
  3. Su elección se mantiene guardada en su computadora de forma permanente.

---

*Manual de Usuario de Tiendas La Marina — Versión 5.1 (Diciembre 2026).*  
*Sistema de Gestión Comercial (App de Escritorio PWA), Facturación Digital ARCA (WSFEv1), Monitor Unificado de Impresión v2.10, Control de Cajas, Cartera de Créditos, Débitos Bancarios Oficiales (BTF / BCH) y Consulta Pública por DNI (`/consulta`).*

