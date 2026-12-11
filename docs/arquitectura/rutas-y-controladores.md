# Rutas y Controladores — LaMarina Créditos

Alcance verificado: `routes/web.php`, `routes/auth.php` y
`app/Http/Controllers/{CreditoController, ClienteController, PresentacionController, EstadoBancoController, SucursalController}.php`.
Marcas: ⚠ = pendiente/inconsistencia verificada; ✅ = corregido en esta revisión (código + especificación).

## 0.0 Nota transversal: zona horaria y reloj del layout

- **Servidor:** `config/app.php` define `'timezone' => 'America/Argentina/Buenos_Aires'` y
  `locale/fallback_locale = 'es'`. Todas las marcas de tiempo del backend (`now()`, `fecha_credito`,
  `fecha_cobro`, `fecha_cancelacion`, `created_at`) se persisten en esa zona.
- **Cliente:** el **reloj operativo del header** (`layouts/app.blade.php`, ver `ui-guidelines.md` §2) se
  resuelve **íntegramente en el navegador** con Alpine.js + `setInterval` y `toLocaleTimeString('es-AR')`.
  No hay endpoint, ruta ni polling de reloj: el header no requiere ninguna ruta nueva.
- Consecuencia práctica: ambos relojes deben coincidir en pantalla. Si algún equipo opera con su
  navegador en otra zona horaria, el reloj del header discrepa de las fechas registradas por el servidor;
  ante ese caso, forzar la zona del navegador o cambiar `config('app.timezone')` — **no** el `x-data` del
  reloj, que refleja deliberadamente la hora local del operador.

## 0. Correcciones aplicadas en esta revisión (armonización con `models.md` / `ui-guidelines.md`)

Todos los puntos siguientes fueron **corregidos en el código** y reflejados en este documento y en
`specs/models.md`. La verificación de rutas se hizo con `php artisan route:list` (63 rutas, sin duplicados ni
métodos inexistentes) y `php -l` sobre cada archivo modificado.

| # | Inconsistencia detectada | Corrección aplicada |
|---|---|---|
| 1 | `creditos.presentacion_origen` (columna inexistente) usada en el cierre de lote | La fuente de verdad del lote origen es la FK relacional **`creditos.id_presentacion`**; el cierre ahora hace **INNER JOIN `presentaciones`** y filtra `(presentaciones.numero + cuotas.num_cuota) = ?` (§3.3). Documentado en `models.md` §2.1.1. |
| 2 | `CreditoController@store` guardaba `$request->id_cliente` en `id_autorizado` (**FK a `cliente_autorizados`**) | Se valida `id_autorizado` con `Rule::exists('cliente_autorizados','id')->where('id_titular', id_cliente)` y se persiste ese ID, o `NULL` si no viene (§2.1, §3.1). Se ajustó la cadena de vinculación (`Cliente::autorizados()` expone `pivot->id`; `create()` resuelve `ClienteAutorizado`). |
| 3 | `pagarCuota` devolvía `with('status')`, invisible para `<x-notification-modal />` | Ahora `back()->with('success', 'Pago registrado correctamente')` (§2.1, §3.1). |
| 4 | `POST /cambiar-sucursal` sin autenticación | Se agregó `->middleware('auth')` (§1.1, §2.5). |
| 5 | `sistema.presentaciones.cambiar` (GET) era **inalcanzable**: el `show` del `Route::resource` la capturaba como `{presentacion}` | La ruta ahora es **POST**, se declara **antes** del listado y el `Route::resource('presentaciones')` se reemplazó por la ruta explícita `GET /sistema/presentaciones` ⇒ `sistema.presentaciones.index` (§1.2). El formulario de la vista ya enviaba `POST` + `@csrf`. |
| 6 | 12 rutas apuntaban a métodos inexistentes (HTTP 500) | Comentadas/eliminadas en `routes/web.php`: `clientes.creditos`, `clientes.movimientos`, `creditos.edit/update/destroy`, `creditos.cuotas(.show/.edit/.update)`, `sucursales.cambiar`, y los endpoints `create/store/show/edit/update/destroy` del resource de presentaciones (§1.2). |
| 7 | `Presentacion::$fillable` no incluía las columnas reales ⇒ cierre de lote sin tasas y `DB::raw` con `NULL` | Se agregaron `interes_credito` / `interes_mora` y `$tasaMora` se castea a `float` (§3.3). |
| 8 | `redirect()->route('presentaciones.index')` (nombre inexistente) tras el `commit()` | Ahora `redirect()->route('sistema.presentaciones.index')` (§2.3, §3.3). |
| 9 | `Cuota::lote_presentacion` sumaba un *Modelo* a un entero (error fatal) y contradecía a `lote_calculado` | `lote_calculado` es el **accesor oficial**; `lote_presentacion` queda deprecado y delega en él (`models.md` §3.4). |
| 10 | `shadow-2xs` (utilidad de Tailwind v4) en dos vistas | Reemplazado por `shadow-sm` (`ui-guidelines.md` §0/§1.2/§14). |
| 11 | `resources/views/sistema/index.blade.php:17` enlazaba con `route('presentaciones.index')`, nombre **inexistente** (el real es `sistema.presentaciones.index`) ⇒ error 500 al abrir la tarjeta "Presentaciones" del dashboard de configuración | Corregido a `route('sistema.presentaciones.index')`. Se verificó que ninguna otra vista referencia rutas inexistentes (`clientes.creditos`, `clientes.movimientos`, `creditos.edit/update/destroy`, `creditos.cuotas.*`, `sucursales.cambiar`, `presentaciones.*`). |
| 12 | Alta de crédito sin validaciones de negocio en legajo ni presentación | Implementadas en `CreditoController@store`: presentación abierta (`fecha_fin IS NULL`), cliente no suspendido (`suspendido == false/0`), tope `cantidad_cuotas <= cliente.max_cuotas`, y disponible de crédito (`deudaAcumulada + importe_original <= cliente.limite_efectivo`) (§2.1, §3.1). |
| 13 | Tasa de financiación leía `presentacion->tasa_cuotas` (columna inexistente ⇒ 0%) | Corregido a `presentaciones.interes_credito` en `CreditoController@store` (§2.1, §3.1). |
| 14 | `pagarCuota` sin validación de request, sobrepagos y sin cierre automático de crédito | Validado con `monto` (`min:0.01`, `max:saldo_actual`), `medio` (`string|max:50`), acumulación `entrego += monto`, saldo `saldo_actual = max(0, saldo_actual - monto)` y auto-cierre del crédito (`fecha_cancelacion = now()`) al quedar en saldo 0 (§2.1, §3.1). |

## 1. Tabla de Rutas Web

### 1.1 Públicas / fuera del grupo `auth`

| Método | URI | Name | Controlador@Método | Middleware |
|---|---|---|---|---|
| GET | `/login` | `login` | closure → `view('auth.login')` (`web.php:26`) | (ninguno) ⚠ *código muerto: `auth.php` registra la misma URI+método después, por lo que la reemplaza en la colección de rutas; `php artisan route:list` muestra **una sola** entrada `/login` servida por el controlador Breeze. El closure nunca se ejecuta (se recomienda eliminarlo).* |
| GET | `/login` | `login` | `Auth\AuthenticatedSessionController@create` | `guest` (`auth.php`) — es la efectiva |
| POST | `/login` | — | `Auth\AuthenticatedSessionController@store` | `guest` |
| GET / POST | `/register` | `register` / — | `RegisteredUserController@create` / `@store` | `guest` |
| GET / POST | `/forgot-password` | `password.request` / `password.email` | `PasswordResetLinkController@create` / `@store` | `guest` |
| GET | `/reset-password/{token}` | `password.reset` | `NewPasswordController@create` | `guest` |
| POST | `/reset-password` | `password.store` | `NewPasswordController@store` | `guest` |
| POST | `/cambiar-sucursal` | `sucursal.update.global` | `SucursalController@updateGlobal` | `auth` ✅ *(declarada fuera del grupo `auth` pero con `->middleware('auth')` explícito; antes no exigía autenticación)* |
| GET | `/` | `dashboard` | closure → `view('dashboard')` | `auth` |

### 1.2 Grupo `auth` (`web.php:35-107`)

| Método | URI | Name | Controlador@Método | Middleware |
|---|---|---|---|---|
| GET | `/clientes` | `clientes.index` | `ClienteController@index` | `auth` |
| GET | `/clientes/nuevo` | `clientes.create` | `ClienteController@create` | `auth` |
| POST | `/clientes` | `clientes.store` | `ClienteController@store` | `auth` |
| GET | `/clientes/{cliente}` | `clientes.show` | `ClienteController@show` | `auth` |
| GET | `/clientes/{cliente}/editar` | `clientes.edit` | `ClienteController@edit` | `auth` |
| PUT | `/clientes/{cliente}` | `clientes.update` | `ClienteController@update` | `auth` |
| DELETE | `/clientes/{cliente}` | `clientes.destroy` | `ClienteController@destroy` | `auth` |
| GET | `/clientes/{cliente}/estado-cuenta` | `clientes.estado-cuenta` | `ClienteController@estadoCuenta` | `auth` |
| POST | `/clientes/{cliente}/consultar-bcra` | `clientes.consultar-bcra` | `ClienteController@consultarBcra` | `auth` ✅ Consulta en vivo en API BCRA Central de Deudores v1.0 (`BcraService`: deuda actual, historial 24 meses, cheques rechazados y semáforo de morosidad > Sit. 1) |
| ❌ ~~GET~~ | ~~`/clientes/{cliente}/creditos`~~ | ~~`clientes.creditos`~~ | **RUTA ELIMINADA** (`ClienteController@creditos` no existe → 500). Alternativa funcional: `clientes.show` | — |
| ❌ ~~GET~~ | ~~`/clientes/{cliente}/movimientos`~~ | ~~`clientes.movimientos`~~ | **RUTA ELIMINADA** (`ClienteController@movimientos` no existe → 500). Alternativa: `clientes.estado-cuenta` | — |
| GET | `/creditos` | `creditos.index` | `CreditoController@index` | `auth` |
| GET | `/creditos/nuevo` | `creditos.create` | `CreditoController@create` | `auth` |
| POST | `/creditos` | `creditos.store` | `CreditoController@store` | `auth` |
| GET | `/creditos/{credito}` | `creditos.show` | `CreditoController@show` | `auth` |
| ❌ ~~GET~~ | ~~`/creditos/{credito}/editar`~~ | ~~`creditos.edit`~~ | **RUTA ELIMINADA** (`CreditoController@edit` no existe → 500) | — |
| ❌ ~~PUT~~ | ~~`/creditos/{credito}`~~ | ~~`creditos.update`~~ | **RUTA ELIMINADA** (`CreditoController@update` no existe → 500) | — |
| ❌ ~~DELETE~~ | ~~`/creditos/{credito}`~~ | ~~`creditos.destroy`~~ | **RUTA ELIMINADA** (`CreditoController@destroy` no existe → 500) | — |
| GET | `/creditos/{credito}/pagare` | `creditos.pagare` | `CreditoController@imprimirPagare` | `auth` |
| ❌ ~~GET~~ | ~~`/creditos/{credito}/cuotas`~~ | ~~`creditos.cuotas`~~ | **RUTA ELIMINADA** (`@cuotas` no existe → 500) | — |
| ❌ ~~GET~~ | ~~`/creditos/{credito}/cuotas/{cuota}`~~ | ~~`creditos.cuotas.show`~~ | **RUTA ELIMINADA** (`@showCuota` no existe → 500) | — |
| ❌ ~~GET~~ | ~~`/creditos/{credito}/cuotas/{cuota}/editar`~~ | ~~`creditos.cuotas.edit`~~ | **RUTA ELIMINADA** (`@editCuota` no existe → 500) | — |
| ❌ ~~PUT~~ | ~~`/creditos/{credito}/cuotas/{cuota}`~~ | ~~`creditos.cuotas.update`~~ | **RUTA ELIMINADA** (`@updateCuota` no existe → 500) | — |
| POST | `/creditos/{cuota}/pagar` | `creditos.pagar` | `CreditoController@pagarCuota` | `auth` |
| POST | `/creditos/cuotas/{cuota}/anular-pago` | `creditos.cuotas.anular-pago` | `CreditoController@anularPago` | `auth` ✅ Compensatoria: reabre cuota y crédito si estaba cancelado, asienta traza en `cliente_novedades` |
| POST | `/creditos/{credito}/transferir` | `creditos.transferir` | `CreditoController@transferir` | `auth` ✅ Transfiere el crédito a otro cliente titular (bloqueado si tiene débito bancario confirmado pendiente) y registra novedad en ambos legajos |
| POST | `/creditos/{credito}/mover-presentacion` | `creditos.mover-presentacion` | `CreditoController@moverPresentacion` | `auth` ✅ Mueve `creditos.id_presentacion` (`adelantar` `-1`, `al_mes_en_curso`, `atrasar` `+1`), sin alterar `Presentacion::activaParaProvincia()` y registrando novedad |
| DELETE | `/creditos/{credito}/anular` | `creditos.anular` | `CreditoController@anularCredito` | `auth` ✅ Compensatoria: elimina crédito y cuotas en cascada (bloqueado si posee pagos), asienta en `cliente_novedades` |
| POST | `/creditos/refinanciar` | `creditos.refinanciar` | `CreditoController@refinanciar` | `auth` ✅ Refinanciación libre desde Estado de Cuenta: cancela créditos seleccionados y crea un nuevo crédito `tipo_credito = 'R'` con importe libre (quita/descuento o recargo) y 1 a 20 cuotas sin restricciones de cupo/mora/tasa |
| GET | `/sistema` | `sistema.index` | closure → `view('sistema.index')` | `auth` |
| GET | `/sistema/auditoria` | `sistema.auditoria.index` | `AuditoriaController@index` | `auth` ✅ Auditoría transversal con filtros por modelo, evento y fechas |
| POST | `/sistema/auditoria/{audit}/rollback` | `sistema.auditoria.rollback` | `AuditoriaController@rollback` | `auth` ✅ Reversión de estado en BD con `transitionTo($audit, true)` |
| RESOURCE | `/sistema/usuarios` | `usuarios.*` | `UserController` (CRUD completo) | `auth` |
| RESOURCE | `/sistema/permisos` | `permisos.*` | `PermisoController` (CRUD completo) | `auth` |
| RESOURCE | `/sistema/sucursales` | `sucursales.*` | `SucursalController` | `auth` ⚠ métodos de resource vacíos (respuesta nula) |
| GET | `/sistema/presentaciones` | `sistema.presentaciones.index` | `PresentacionController@index` | `auth` ✅ *(sustituye a `Route::resource('presentaciones')`, que registraba `create/store/show/edit/update/destroy` sin método en el controlador)* |
| POST | `/sistema/presentaciones/cambiar` | `sistema.presentaciones.cambiar` | `PresentacionController@cambiar` | `auth` ✅ *(corregido: verbo **POST**, declarada **antes** del listado ⇒ ya no la captura `{presentacion}`; la vista ya enviaba `POST` + `@csrf`)* |
| ❌ ~~GET~~ | ~~`/sistema/sucursales/{sucursal}/cambiar`~~ | ~~`sucursales.cambiar`~~ | **RUTA ELIMINADA** (`SucursalController@cambiar` no existe → 500). El cambio de sucursal activa es `sucursal.update.global` (§1.1) | — |
| RESOURCE | `/sistema/sucursales` | `sistema.sucursales.*` | `SucursalController` (ABM completo) | `auth` ✅ Nombres con prefijo `sistema.` |
| GET | `/sistema/ubicaciones` | `sistema.ubicaciones.index` | `UbicacionController@index` | `auth` ✅ Vista consolidada provincias + localidades |
| POST | `/sistema/ubicaciones/provincias` | `sistema.ubicaciones.provincias.store` | `UbicacionController@storeProvincia` | `auth` |
| PUT | `/sistema/ubicaciones/provincias/{provincia}` | `sistema.ubicaciones.provincias.update` | `UbicacionController@updateProvincia` | `auth` |
| DELETE | `/sistema/ubicaciones/provincias/{provincia}` | `sistema.ubicaciones.provincias.destroy` | `UbicacionController@destroyProvincia` | `auth` (bloquea si tiene localidades) |
| POST | `/sistema/ubicaciones/localidades` | `sistema.ubicaciones.localidades.store` | `UbicacionController@storeLocalidad` | `auth` |
| PUT | `/sistema/ubicaciones/localidades/{localidad}` | `sistema.ubicaciones.localidades.update` | `UbicacionController@updateLocalidad` | `auth` |
| DELETE | `/sistema/ubicaciones/localidades/{localidad}` | `sistema.ubicaciones.localidades.destroy` | `UbicacionController@destroyLocalidad` | `auth` (bloquea si tiene clientes) |
| GET | `/profile` | `profile.edit` | `ProfileController@edit` | `auth` |
| PATCH | `/profile` | `profile.update` | `ProfileController@update` | `auth` |
| DELETE | `/profile` | `profile.destroy` | `ProfileController@destroy` | `auth` |
| GET | `/verify-email` | `verification.notice` | `EmailVerificationPromptController` (`__invoke`) | `auth` |
| GET | `/verify-email/{id}/{hash}` | `verification.verify` | `VerifyEmailController` (`__invoke`) | `auth` |
| POST | `/email/verification-notification` | `verification.send` | `EmailVerificationNotificationController@store` | `auth` |
| GET | `/confirm-password` | `password.confirm` | `ConfirmablePasswordController@show` | `auth` |
| POST | `/confirm-password` | — | `ConfirmablePasswordController@store` | `auth` |
| PUT | `/password` | `password.update` | `PasswordController@update` | `auth` |
| POST | `/logout` | `logout` | `AuthenticatedSessionController@destroy` | `auth` |

**Código muerto detectado:** `EstadoBancoController` (CRUD de `estados_banco`) **no está registrado en ninguna
ruta**, no existe `routes/api.php`, y sus `redirect()->route('estados-banco.index')` apuntan a un nombre de
ruta inexistente. El modelo `DevolucionBancaria` tampoco se usa (clase vacía, sin `$fillable` ni tabla explícita).

## 2. Controladores y Métodos

Sólo se listan los métodos **públicos** realmente presentes en el código (verificado por firma).

### 2.1 `CreditoController` (9 métodos)

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `index` | `Request` (`cliente_id`, `search`, `sucursal`, `tipo`, `estado`, `has_interes`, `has_entrego`, `has_saldo`) | ninguna | `Credito` (join `clientes`, `with cliente/sucursal/autorizado.cliente/presentacion`, `withSum` de `valor_base`, `entrego`, `intereses`, `saldo_actual`) + `Sucursal::all()`, subquery `Cuota::joinSub` para `$totalAPagar` y `$totalCreditos` | `view('creditos.index')` con `$totalCreditos`, `$totalAPagar`, `$creditos` · `paginate(15)→withQueryString()` |
| `show` | `Credito $credito` (route model binding) | ninguna | `Credito` (`load cliente, sucursal, autorizado.cliente, cuotas` ordenadas por `num_cuota`) | `view('creditos.show')` con `$totalValorBase`, `$totalIntereses`, `$totalEntrego`, `$totalSaldo` |
| `pagarCuota` | `Request $request` (`monto`, `medio`), `Cuota $cuota` | `monto` required\|numeric\|min:0.01\|max:{cuota.saldo_actual} · `medio` required\|string\|max:50 ✅ *(corregido)* | `DB::transaction`: `Cuota::update([entrego += monto, fecha_cobro=now(), medio_pago, saldo_actual = max(0, saldo_actual - monto)])`; si no restan cuotas con `saldo_actual > 0` en el crédito ⇒ `Credito::update([fecha_cancelacion=now()])` | `back()->with('success', 'Pago registrado correctamente')` ✅ *(corregido)* |
| `anularPago` | `Request $request` (`motivo`), `Cuota $cuota` | `motivo` required\|string\|min:5\|max:255 | `DB::transaction`: restaura `Cuota` (`saldo_actual += entrego`, `entrego = 0`, `fecha_cobro = null`, `medio_pago = null`), reabre `Credito` (`fecha_cancelacion = null`), crea registro en `cliente_novedades` del titular | `back()->with('success', 'Pago anulado y cuota reabierta correctamente.')` ✅ |
| `anularCredito` | `Request $request` (`motivo`), `Credito $credito` | `motivo` required\|string\|min:5\|max:255 · Valida ausencia de cuotas con `entrego > 0` | `DB::transaction`: crea novedad formal en `cliente_novedades` del titular y ejecuta `$credito->delete()` (eliminando cuotas por cascada de BD) | `redirect()->route('creditos.index')->with('success', ...)` ✅ |
| `create` | `Request` (`id_cliente` obligatorio de facto, `id_autorizado` opcional = **ID del registro en `cliente_autorizados`**) | **ninguna** (usa `findOrFail`; el autorizado se resuelve con `ClienteAutorizado::with('cliente')->where('id',…)->where('id_titular', cliente.id)->first()` ✅ corregido) | `Cliente` (con `sucursal`, `creditos.cuotas`, `novedades.user`, `autorizados`), `ClienteAutorizado`, `DB::table('presentaciones')->max('id')` | `view('creditos.create')` con `presentacionActual`, `vencimientos` (4 buckets), `limiteTotal`, `limiteDisponible`, `aFavor`, totales |
| `store` | `Request` | `id_cliente` required\|exists:clientes,id · `id_sucursal` required\|exists:sucursales,id · `id_presentacion` required\|exists:presentaciones,id · `tipo_credito` required\|in:C,D,R · `importe_original` required\|numeric\|min:1 · `cantidad_cuotas` required\|integer\|min:1\|max:20 · `id_autorizado` nullable\|integer + `Rule::exists('cliente_autorizados','id')->where('id_titular', id_cliente)` ✅. **Reglas de negocio previas (BD):** a) `Presentacion::whereNull('fecha_fin')` (lote abierto); b) si `tipo_credito !== 'R'`: titular no suspendido (`!$cliente->suspendido`), tope `cantidad_cuotas <= cliente.max_cuotas` (hasta 12) y cupo `deudaAcumulada + importe_original <= cliente.limite_efectivo`. Si `tipo_credito === 'R'` (Refinanciación): importe y cuotas libres (1–20), sin interés forzado ni bloqueos de cupo/suspensión ✅ | `Cliente::findOrFail`, `Presentacion::whereNull('fecha_fin')`, `SucursalIndice` (`firstOrCreate` por `id_sucursal`+`tipo_credito`, `increment('ultimo_indice')`), `Sucursal`, `Credito::create`, `Cuota::create` ×N — todo dentro de `DB::transaction` | `redirect()->route('creditos.index')->with('success')` |
| `refinanciar` | `Request` (`id_cliente`, `creditos_ids[]`, `valor_a_cobrar`, `cantidad_cuotas`, `observaciones`) | `id_cliente` required\|exists:clientes,id · `creditos_ids` required\|array\|min:1 · `creditos_ids.*` integer\|exists:creditos,id · `valor_a_cobrar` required\|numeric\|min:1 · `cantidad_cuotas` required\|integer\|min:1\|max:20 · `observaciones` nullable\|string\|max:500 ✅ | `DB::transaction`: cancela créditos abiertos seleccionados del titular (`fecha_cancelacion = now()`, cuotas pendientes saldadas con `medio_pago = 'refinanciacion'`, `saldo_actual = 0`), emite nuevo `Credito` con `tipo_credito = 'R'`, crea `1..cantidad_cuotas` cuotas exactas (absorbiendo redondeo en la última cuota) y registra novedad formal en `cliente_novedades` | `redirect()->route('clientes.estado-cuenta', $cliente)->with('success', ...)->with('pagare_refinanciacion_url', route('creditos.pagare', $nuevoCredito))` ✅ |
| `imprimirPagare` | `Credito $credito` | ninguna | `Credito` (`load cliente, sucursal, autorizado.cliente, cuotas`) + `\NumberFormatter('es', SPELLOUT)` | `view('creditos.pagare')` con `totalMonto = cantidad_cuotas × valor_cuota_ref`, `concepto` (`R` ⇒ REFINANCIACION, resto ⇒ COMPRAS), `montoEnLetras` |

**Detalle del alta (cálculo de cuotas — `store`):**

0. **Validaciones de negocio preventivas:**
   - Presentación activa: se verifica `Presentacion::whereNull('fecha_fin')->find($request->id_presentacion)`. Si está cerrada, arroja `ValidationException` en `id_presentacion`.
   - Cliente habilitado: se verifica que `cliente.suspendido` sea falso o 0; de lo contrario falla con error *"El cliente se encuentra suspendido para operar créditos"*.
   - Límite de cuotas: se valida `cantidad_cuotas <= cliente.max_cuotas`.
   - Límite crediticio: se calcula `deudaAcumulada = sum(saldo_actual)` de cuotas impagas en créditos abiertos del titular. Se comprueba que `(deudaAcumulada + importe_original) <= cliente.limite_efectivo`. Si se excede, falla informando límite, deuda exigible y disponible.
1. `$indice->increment('ultimo_indice')` ⇒ correlativo por (sucursal, tipo).
2. `$codigoCredito = $sucursal->codigo_sucursal . $tipo_credito . $nuevoNumeroIndice` (ej. `IC125`) → columna `creditos.credito`.
3. `$interesPorcentaje = $presentacion->interes_credito ?? 0` ✅ *(corregido: la columna real en `presentaciones` es `interes_credito`, no la inexistente `tasa_cuotas`)* → interés directo simple:
   `$valorCuotaRef = round($importe_original * (1 + $interesPorcentaje/100) / $cantidad_cuotas, 2)`.
4. Cabecera `Credito` con `id_autorizado = $request->input('id_autorizado') ?: null` ✅ *(corregido)*: `Credito::autorizado()` es `belongsTo(ClienteAutorizado::class,'id_autorizado')`, por lo que **antes** se guardaba un `clientes.id` en una FK a `cliente_autorizados` (autorizado inexistente/incoherente); ahora la FK recibe sólo el ID validado de la autorización del titular, o `NULL` si el crédito es del propio titular.
5. Cascada: por cada `i` en `1..cantidad_cuotas` crea `Cuota(num_cuota=i, valor_base=valorCuotaRef, intereses=0, entrego=0, saldo_actual=valorCuotaRef, fecha_ultimo_envio=null, estado_bancario=null)`.
6. No se persiste `fecha_vencimiento` por cuota (pendiente de diseño). El **lote origen no necesita persistirse aparte**: ya vive en la FK `creditos.id_presentacion` (§3.1); no existe la columna `presentacion_origen`.

**Vinculación de autorizados (corregida ✅):** el formulario envía `id_autorizado` = **`cliente_autorizados.id`**
(en `clientes.index` se arma con `$autorizado->pivot->id`; `Cliente::autorizados()` ahora expone ese `pivot->id`);
`create()` lo resuelve con `ClienteAutorizado::with('cliente')->where('id', …)->where('id_titular', $cliente->id)->first()`
(sólo autorizaciones vigentes del titular) y lo muestra en `creditos/create` como `$autorizado->cliente->nombre`;
`store()` lo **persiste** previa validación `Rule::exists('cliente_autorizados','id')->where('id_titular', id_cliente)`.
Un crédito del propio titular se guarda con `id_autorizado = NULL`.

### 2.2 `ClienteController` (8 métodos públicos + 1 privado)

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `index` | `Request` (`search`, `id_sucursal`, `id_localidad`, `id_provincia`, `suspendido`, `estado_banco`, `has_saldo`) | ninguna | `Cliente` (`with localidad.provincia, sucursal, autorizados, titulares`), `Sucursal`, `Localidad`, `Provincia`, `EstadoBanco` | `view('clientes.index')` · `orderBy('nombre')->paginate(15)->withQueryString()` |
| `create` | — | ninguna | `Sucursal::all()`, `Localidad::all()` | `view('clientes.create')` |
| `store` | `Request` | `dni` required\|unique:clientes,dni\|integer · `nombre` required\|max:191 · `id_sucursal` required\|exists · `medio_pago_preferido` required\|in:0,1 · `cbu` required_if:medio_pago_preferido,1 + size:22 + closure `validarCBU` · `tipo_haber` nullable\|integer\|min:1 · `limite` required\|numeric\|min:0 · `max_cuotas` required\|in:1,2,3,4 · `direccion` required\|max:191 · `id_localidad` required\|exists · `email` nullable\|email · `tel1` required · `tel2` nullable · familiar (`familiar`, `tipo_familiar`, `direccion_familiar`, `id_localidad_familiar`, `email_familiar`, `tel_familiar`) · laborales (`trabajo`, `direccion_trabajo`, `id_localidad_trabajo`, `tel_trabajo`) · `obs` — mensajes custom para `cbu.required_if`, `tipo_haber.integer` y `tipo_haber.min` | `$data = ClienteController::normalizarDatosCliente($validated)` (privado) + `suspendido` + `estado_banco=null` + `fecha_estado_banco=null` → `Cliente::create($data)` | `redirect()->route('clientes.index')->with('success')` |
| `update` | `Request`, `Cliente $cliente` | idénticas a `store` pero `dni` required\|unique:clientes,dni,**{id}** | `normalizarDatosCliente($validated)` + `suspendido` normalizado (`== 1 ? 1 : 0`) → `$cliente->update($data)` | `redirect()->route('clientes.index')->with('success')` |
| `edit` | `Cliente $cliente` | ninguna | `Sucursal::all()`, `Localidad::orderBy('nombre')` | `view('clientes.edit')` |
| `destroy` | `Cliente $cliente` | regla de negocio: si `$cliente->creditos()->exists()` **no borra** | `Cliente` (`creditos`) | `redirect()->route('clientes.index')->with('error')` o `->with('success')` |
| `estadoCuenta` | `Cliente $cliente` | ninguna | `Cliente` (`load creditos.cuotas, creditos.sucursal, autorizados`) | `view('clientes.estado-cuenta')` con totales de **créditos abiertos**: `totalValorBase`, `totalIntereses`, `totalEntregado`, `totalAPagar`, `totalRestante = base + intereses − entregado − aPagar` |
| `show` | `Cliente $cliente` | ninguna | `Cliente` (`load autorizados, novedades.user, sucursal`) | `view('clientes.show')` |
| `validarCBU` (**private**) | `string $cbu` | `preg_match('/^[0-9]{22}$/')` + dígitos verificadores BCRA: bloque1 `[7,1,3,9,7,1,3]`, bloque2 `[3,9,7,1,3,9,7,1,3,9,7,1,3]`, DV = `(10 − suma % 10) % 10` | — | `bool` |

Notas: `store`/`update` usan `$request->all()` (mass assignment sin `$validated`); el flag `suspendido` se
normaliza manualmente porque el checkbox no llega cuando está desmarcado. `estado_banco`/`fecha_estado_banco`
se fuerzan a `null` en el alta y **sólo** se cambian fuera de este controlador (hoy: nunca, ver §3.3).

### 2.3 `PresentacionController` (2 métodos)

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `index` | — | ninguna | `User::with('sucursal')`, `Presentacion::orderBy('numero','desc')->paginate(15)`, `$actual = ...->first()` | `view('sistema.presentaciones.index')` |
| `cambiar` | `Request` (**POST**) | `interes_credito` required\|numeric\|min:0 · `interes_mora` required\|numeric\|min:0 | `Presentacion` (`whereNull('fecha_fin')`), `DB::table('cuotas')` + INNER JOIN `creditos` **+ INNER JOIN `presentaciones` por `creditos.id_presentacion`** ✅, `Carbon` | `redirect()->route('sistema.presentaciones.index')` ✅ *(corregido; antes apuntaba al nombre inexistente `presentaciones.index`)* o `back()->with('error')` |

### 2.4 `EstadoBancoController` (6 métodos, **sin rutas**)

`index` (`Request->search` por `codigo`/`descripcion`, `paginate(15)`), `create`, `store`
(`codigo` required\|max:10\|unique:estados_banco,codigo + `descripcion` required\|max:191, con
`strtoupper(trim())`), `edit`, `update` (misma regla con `unique...,{id}`), `destroy`.
Modelo único: `EstadoBanco` (`$table = 'estados_banco'`). Vistas referenciadas: `estados_banco.*` (no enrutadas).

### 2.5 `SucursalController` (9 métodos — ABM completo ✅)

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `updateGlobal` | `Request` | `id_sucursal` required\|exists:sucursales,id | — (escribe `session(['sucursal_activa_id' => …])` + `session()->save()`) | `back()` — ruta `POST /cambiar-sucursal` (`sucursal.update.global`) exige `auth` ✅ |
| `index` | — | ninguna | `Sucursal::withCount(['clientes','creditos'])->orderBy('nombre')->paginate(15)` | `view('sistema.sucursales.index')` con `$sucursales` |
| `create` | — | ninguna | — | `view('sistema.sucursales.create')` |
| `store` | `Request` | `nombre` required\|string\|max:100 · `codigo_sucursal` required\|string\|max:10\|unique:sucursales,codigo_sucursal · `direccion` nullable\|string\|max:191 | `Sucursal::create` (con `strtoupper(trim())` sobre el código) | `redirect()->route('sistema.sucursales.index')->with('success')` |
| `show` | `string $id` | ninguna | — | `redirect()` a `sistema.sucursales.edit` (no hay vista de detalle propia) |
| `edit` | `Sucursal $sucursale` (route model binding) | ninguna | `Sucursal` | `view('sistema.sucursales.edit')` con `$sucursal` |
| `update` | `Request`, `Sucursal $sucursale` | `nombre` required\|string\|max:100 · `codigo_sucursal` required\|string\|max:10 + `Rule::unique('sucursales','codigo_sucursal')->ignore($sucursal->id)` · `direccion` nullable\|string\|max:191 | `Sucursal::update` | `redirect()->route('sistema.sucursales.index')->with('success')` |
| `destroy` | `Sucursal $sucursale` | **regla de negocio**: no elimina si `$sucursal->clientes()->exists()` o `$sucursal->creditos()->exists()` | `Sucursal::delete` | `redirect()->route('sistema.sucursales.index')->with('error', 'No se puede eliminar la sucursal porque tiene registros vinculados.')` o `->with('success')` |
| `cambiar` | — | — | **no existe**; la ruta `sucursales.cambiar` fue eliminada ✅ | — |

⚠ **Nota de esquema:** la columna `sucursales.direccion` (`varchar(191)`, nullable) fue agregada por la
migración `2026_09_27_230928_add_direccion_to_sucursales_table`, y `codigo_sucursal` se ensanchó de
`varchar(1)` a `varchar(10)` (`2026_09_27_231133_alter_codigo_sucursal_in_sucursales_table`) para admitir
los códigos de hasta 10 caracteres que valida el ABM.

### 2.6 `UbicacionController` (7 métodos — Zonas Geográficas ✅)

Vista única consolidada: panel izquierdo (40%) con el catálogo de provincias y panel derecho (60%) con el
data-grid de localidades filtrable.

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `index` | `Request` (`search`, `id_provincia`) | ninguna | `Localidad::with('provincia')` con `when(search → LIKE nombre/codigo_postal)` y `when(id_provincia)`, `orderBy('nombre')->paginate(20)->withQueryString()`; `Provincia::withCount('localidades')->orderBy('nombre')->get()` | `view('sistema.ubicaciones.index')` con `$localidades`, `$provincias` |
| `storeProvincia` | `Request` | `nombre` required\|string\|max:100\|unique:provincias,nombre | `Provincia::create` | `back()->with('success')` |
| `updateProvincia` | `Request`, `Provincia $provincia` | `nombre` required\|string\|max:100 + `Rule::unique('provincias','nombre')->ignore($provincia->id)` | `Provincia::update` | `back()->with('success')` |
| `destroyProvincia` | `Provincia $provincia` | **regla de negocio**: no elimina si `$provincia->localidades()->exists()` | `Provincia::delete` | `back()->with('error', 'No se puede eliminar la provincia porque tiene localidades asociadas.')` o `->with('success')` |
| `storeLocalidad` | `Request` | `id_provincia` required\|exists:provincias,id · `nombre` required\|string\|max:191 · `codigo_postal` nullable\|string\|max:10 | `Localidad::create` (normaliza `nombre` con `ucwords(strtolower(trim()))`) | `back()->with('success')` |
| `updateLocalidad` | `Request`, `Localidad $localidad` | idéntica a `storeLocalidad` | `Localidad::update` | `back()->with('success')` |
| `destroyLocalidad` | `Localidad $localidad` | **regla de negocio**: no elimina si tiene clientes en `id_localidad`, `id_localidad_familiar` o `id_localidad_trabajo` | `Localidad::delete` | `back()->with('error', 'No se puede eliminar la localidad porque tiene clientes asociados.')` o `->with('success')` |

⚠ **Rutas eliminadas:** `GET /sistema/provincias` (`provincias.index`) y `GET /sistema/localidades`
(`localidades.index`) — reemplazadas por la vista consolidada `GET /sistema/ubicaciones`.

### 2.7 `AuditoriaController` (2 métodos)

| Método | Parámetros | Validación | Modelos | Retorno |
|---|---|---|---|---|
| `index` | `Request` (`auditable_type`, `event`, `record_id`, `desde`, `hasta`) | `auditable_type` in:... · `event` in:created,updated,deleted · `desde`/`hasta` date | `OwenIt\Auditing\Models\Audit` (with `user`), paginado (20) | `view('sistema.auditoria.index')` con `$audits`, `$auditables`, `$events` |
| `rollback` | `Audit $audit` | valida `$audit->event === 'updated'` y que `$audit->auditable` exista | Modelo auditable (`Cliente`, `Credito`, `Cuota`, `Presentacion`) | `$auditable->transitionTo($audit, true)` + `save()` → `back()->with('success', ...)` |

## 3. Flujos Operativos Críticos

### 3.1 Alta y liquidación de créditos

**Alta (`POST /creditos` → `CreditoController@store`)** — secuencia real:

1. `validate()`: cliente/sucursal/presentación existentes, `tipo_credito ∈ {C,D,R}`, `importe_original ≥ 1`,
   `cantidad_cuotas ≥ 1`.
2. **Validaciones de negocio preventivas (BD):**
   - Presentación activa: se busca `Presentacion::whereNull('fecha_fin')->find(id_presentacion)`; si ya está cerrada se aborta con error de validación.
   - Cliente habilitado: se verifica `!$cliente->suspendido`; si está suspendido se retorna el mensaje *"El cliente se encuentra suspendido para operar créditos"*.
   - Límite de cuotas: se valida `cantidad_cuotas <= cliente.max_cuotas`.
   - Límite crediticio: se acumula la deuda exigible (`sum(saldo_actual)` de cuotas impagas en créditos abiertos) y se valida que `(deudaAcumulada + importe_original) <= cliente.limite_efectivo`.
3. `DB::transaction`: correlativo `SucursalIndice` (por `id_sucursal` + `tipo_credito`)
   → `increment('ultimo_indice')` → código `codigo_sucursal . tipo . indice` (ej. `IC125`).
4. Tasa: `Presentacion::whereNull('fecha_fin')->find(...)->interes_credito` (interés directo simple) ✅ *(corregido: la columna real en `presentaciones` es `interes_credito`, no la inexistente `tasa_cuotas`)*.
   `valor_cuota_ref = round(importe_original × (1 + tasa/100) / cantidad_cuotas, 2)`.
5. `Credito::create` + una `Cuota` por mes (`num_cuota` 1..N) con `valor_base = saldo_actual = valor_cuota_ref`,
   `intereses = entrego = 0`, `estado_bancario = null`, `fecha_ultimo_envio = null`.
6. `redirect()->route('creditos.index')->with('success')`.

⚠ **Huecos verificados del alta:** no se guarda fecha de vencimiento por cuota (la exigibilidad futura se deriva
del lote: `presentaciones.numero + cuotas.num_cuota`, ver §3.2/§3.3 — el lote origen ya vive en la FK
`creditos.id_presentacion`, **no** en una columna `presentacion_origen`); la cuota de referencia no contempla mora
ni redondeo de la última cuota (todas iguales ⇒ descuadre de centavos).
✅ **Corregido en esta revisión:**
- `id_autorizado` recibe el ID validado de `cliente_autorizados` (§2.1, §3.1).
- Se validan `cliente.limite_efectivo`, `cliente.max_cuotas`, `cliente.suspendido` y presentación activa (`fecha_fin IS NULL`).
- Tasa de financiación migrada a `presentaciones.interes_credito`.

**Vista previa del alta (`GET /creditos/nuevo?id_cliente=&id_autorizado=` → `create`)**:
`$presentacionActual = session('presentacion_actual') ?? DB::table('presentaciones')->max('id') ?? 102` ⚠ — nadie
escribe `presentacion_actual` (sólo se escribe `sucursal_activa_id` en `SucursalController@updateGlobal`), así que
siempre cae al **max(id)** aunque el resto del sistema numera por `presentaciones.numero` (ej. 500/510). Construye
`$vencimientos[1..4]` agrupando cuotas con saldo por lote
(`presentacionCuota = credito.presentacion.numero + cuota.num_cuota`), descartando las que ya no deben nada
(`saldoPendiente = max(0, valor_base − entrego)`), y calcula `limiteDisponible = max(0, (cliente.limite ?? 800000) − Σ importe_original de créditos abiertos)`.

**Liquidación / cobro (`POST /creditos/{cuota}/pagar`)**
(`CreditoController@pagarCuota`):

```php
$validated = $request->validate([
    'monto' => ['required', 'numeric', 'min:0.01', 'max:' . $cuota->saldo_actual],
    'medio' => ['required', 'string', 'max:50'],
]);

DB::transaction(function () use ($cuota, $monto, $validated) {
    $cuota->update([
        'entrego'      => (float) $cuota->entrego + $monto,
        'fecha_cobro'  => now(),
        'medio_pago'   => $validated['medio'],
        'saldo_actual' => max(0, (float) $cuota->saldo_actual - $monto),
    ]);

    $credito = $cuota->credito;
    if ($credito && ! $credito->cuotas()->where('saldo_actual', '>', 0)->exists()) {
        $credito->update(['fecha_cancelacion' => now()]);
    }
});

return back()->with('success', 'Pago registrado correctamente');
```

✅ **Corregido en esta revisión:** validación de request (`monto` mínimo 0.01 y tope en `saldo_actual`, evitando negativos/cero y sobrepagos), pago acumulativo (`entrego += monto`), saldo no negativo, cierre automático del crédito (`fecha_cancelacion = now()`) al cancelarse la totalidad de sus cuotas, y flash `success` para `<x-notification-modal />`.

**Cancelación:** `CreditoController@pagarCuota` ahora escribe automáticamente `fecha_cancelacion = now()` cuando un crédito salda su última cuota impaga ✅. En reportes y consultas se lee para separar abiertos/cancelados (`creditos.index`, `clientes.estadoCuenta`). Los totales de estado de cuenta se calculan **en memoria** (`$creditosAbiertos->flatMap->cuotas`), no en SQL.

**Transacciones compensatorias (anulación y reversión):**
1. **Anulación de Pago (`POST /creditos/cuotas/{cuota}/anular-pago` → `CreditoController@anularPago`):**
   - Requiere un motivo formal (`min:5`, `max:255`).
   - Verifica que la cuota tenga `entrego > 0` o `fecha_cobro !== null`.
   - Dentro de `DB::transaction`:
     - Repone el monto cobrado al saldo exigible: `saldo_actual += entrego`, resetea `entrego = 0`, `fecha_cobro = null`, `medio_pago = null`.
     - Si el crédito padre estaba cancelado (`fecha_cancelacion !== null`), lo reabre seteando `fecha_cancelacion = null`.
     - Registra una novedad crítica en `cliente_novedades` del titular (`tipo = 0`) detallando número de cuota, crédito, monto revertido, operador responsable y motivo.
2. **Anulación de Crédito (`DELETE /creditos/{credito}/anular` → `CreditoController@anularCredito`):**
   - Requiere motivo formal (`min:5`, `max:255`).
   - Valida estrictamente que **ninguna** cuota del crédito tenga pagos registrados (`entrego > 0`); de lo contrario rechaza la operación exigiendo revertir los pagos primero.
   - En `DB::transaction`: asienta novedad en `cliente_novedades` del titular y ejecuta `$credito->delete()`, eliminando en cascada el plan de cuotas en base de datos.
3. **Auditoría y Rollback de Estado (`AuditoriaController@rollback`):**
   - Integrado con `owen-it/laravel-auditing` en los modelos clave (`Cliente`, `Credito`, `Cuota`, `Presentacion`).
   - Ante eventos `updated`, permite al operador revertir el estado del registro a los valores previos auditados mediante `$audit->auditable->transitionTo($audit, true)` persistido con `$auditable->save()`.

### 3.2 Generación de lote bancario (P10→P0, tope y ranking de cuotas)

> **Estado actual (ACTUALIZADO — ver §15.2):** **✅ IMPLEMENTADO EN PRODUCCIÓN** mediante `DebitoBancarioController` + `DebitoBancarioService` (`/bancos/envios`), con ciclo seguro 3 estados (`borrador` → `enviado` → `parcial`/`conciliado`), priorización BCH de 10 niveles, consolidación BTF por cliente y archivos oficiales `.prn` (132 chars) / `.txt` (250 chars V2). La tabla inferior se conserva únicamente como referencia histórica de la auditoría inicial.

**Piezas ya preparadas en el modelo (base para implementarlo):**

| Pieza | Definición real |
|---|---|
| `Presentacion` = **lote** | `numero` ("Número de lote o presentación, ej. 500, 510"), `fecha_inicio`, `fecha_fin`, **`interes_credito`**, **`interes_mora`** (columnas reales, ya presentes en `$fillable` ✅; `tasa_cuotas`/`tasa_mora` no existen como columnas). Lote abierto ⇔ `fecha_fin IS NULL`. |
| Lote de una cuota | `Cuota::getLoteCalculadoAttribute()` ⇒ `credito.presentacion.numero + cuota.num_cuota` (⭐ **definición canónica**, usada por `CreditoController@create`). `Cuota::getLotePresentacionAttribute()` ⇒ ✅ **DEPRECADO**: ahora delega en `lote_calculado` (antes sumaba el objeto relación a un entero ⇒ error fatal) y sólo se conserva por compatibilidad. |
| Código de gestión | `Cuota::getCodigoGestionAttribute()` ⇒ `credito.full_identificador . num_cuota` (ej. `C0001234TW1`); `Credito::getFullIdentificadorAttribute()` ⇒ `tipo + pad(credito,7,'0') + sucursal` (ej. `C0001234TW`, `C0001234IN`, `R0001234TW`, `C0001234US`). Se usan como clave de envío/conciliación. |
| Campos bancarios de la cuota | `banco_envio`, `fecha_ultimo_envio`, `estado_bancario` (comentado "ACE, R10, R08, etc."), `obs_devolucion`, `referencia_pago`. Ninguno se escribe hoy salvo `fecha_ultimo_envio = null` / `estado_bancario = null` en el alta. |
| Catálogo de estados | Tabla/modelo `EstadoBanco` (`codigo`, `descripcion`), consumida en `clientes.index`; su CRUD (`EstadoBancoController`) está huérfano. No hay FK ni validación `in:` de los códigos usados en `cuotas.estado_bancario`. |

**Tope de presentación (lo único parametrizado hoy):**

- `clientes.limite` (con fallback duro `800000` en `CreditoController@create`) y
  `limiteDisponible = max(0, limite − Σ importe_original de créditos abiertos)`; se muestra en pantalla pero
  **no se valida** en `store`.
- `clientes.max_cuotas ∈ {1,2,3,4}` (validado en el legajo, **no aplicado** al alta de crédito).
- No existe un tope por lote/presentación (máximo de cuotas o importe a presentar), ni ranking por antigüedad de
  décadas: la única priorización existente es el agrupamiento en 4 buckets de `create()` (vencidas/actual, +1, +2, +3).

**Recomendación de diseño (mínima, respetando lo existente):** derivar el lote origen por la FK
`creditos.id_presentacion` (INNER JOIN con `presentaciones`) junto con `Cuota.num_cuota`, ordenar la presentación
por lote ASC y `num_cuota ASC` (equivalente a P10→P0: décadas = lote/10, la más antigua primero) y topar el lote
con dos columnas nuevas en `presentaciones` (ej. `tope_cuotas`/`tope_importe`). ✅ Ya **no** hace falta persistir
`creditos.presentacion_origen`: la definición de lote quedó unificada en `Cuota::lote_calculado` y
`PresentacionController@cambiar` consulta el lote origen con el JOIN correcto (ver §3.3).

### 3.3 Procesamiento de rendiciones y reversas (ACE / R10 / R02, saldo y suspensión)

> **Estado actual (ACTUALIZADO — ver §15.2 y §17.7):** **✅ IMPLEMENTADO EN PRODUCCIÓN** con importación automática de `OUTDBE-*` (BTF), `.rendi` (BCH) y CSV, condonación automática de mora post-corte día 20, acreditación de dobles cobros a `saldo_a_favor`, visibilidad `📤 Enviado al cobro` en Estado de Cuenta y listado histórico unificado en `/sistema/devoluciones-banco`. El bloque inferior documenta la corrección histórica de `PresentacionController@cambiar`.

**Lo único que hoy modifica saldos es `PresentacionController@cambiar` (cierre de lote), que además tiene fallas
críticas verificadas:**

```php
$presentacionActual = Presentacion::whereNull('fecha_fin')->orderBy('numero','desc')->first();
if (!$presentacionActual) return back()->with('error', 'No hay una presentación abierta actualmente.');

$diasTranscurridos = Carbon::parse($presentacionActual->fecha_inicio)->diffInDays(now());
if ($diasTranscurridos < 7) return back()->with('error', "No se puede cerrar. Han pasado solo {$diasTranscurridos} días...");

DB::beginTransaction();
$ahora = now();
$tasaMora = (float) ($presentacionActual->interes_mora ?? $request->interes_mora);  // ✅ cast a float (antes NULL ⇒ SQL inválido)
$presentacionActual->update(['fecha_fin' => $ahora]);                               // 1) cierra lote
Presentacion::create([... 'interes_credito', 'interes_mora' ...]);                  // 2) abre lote n+1 (columnas ya en $fillable ✅)
DB::table('cuotas')->where('saldo_actual','>',0)->update([                          // 3) mora sobre impagas
    'intereses'    => DB::raw("intereses + (saldo_actual * {$tasaMora})"),
    'saldo_actual' => DB::raw("saldo_actual + (saldo_actual * {$tasaMora})"),
]);
DB::table('cuotas')
    ->join('creditos', 'cuotas.id_credito', '=', 'creditos.id')
    ->join('presentaciones', 'creditos.id_presentacion', '=', 'presentaciones.id')  // ✅ lote ORIGEN por FK relacional
    ->whereRaw('(presentaciones.numero + cuotas.num_cuota) = ?', [$nuevaPresentacion->numero])
    ->where('cuotas.saldo_actual','=',0)                                             // 4) vuelve exigibles las del nuevo ciclo
    ->update(['cuotas.saldo_actual' => DB::raw('cuotas.valor_base')]);
DB::commit();
return redirect()->route('sistema.presentaciones.index')->with('success', ...);     // ✅ nombre real
```

| # | Falla detectada | Estado tras la corrección |
|---|---|---|
| 1 | La ruta `sistema.presentaciones.cambiar` era **inalcanzable**: `Route::resource('presentaciones')` registraba `GET presentaciones/{presentacion}` (show) antes, y `cambiar` quedaba capturado como `{presentacion}` ⇒ llamaba a `PresentacionController@show`, que **no existe**. | ✅ **CORREGIDO**: la ruta es `POST /sistema/presentaciones/cambiar`, declarada **antes** del listado, y el `Route::resource('presentaciones')` fue sustituido por la ruta explícita `GET /sistema/presentaciones`. El cierre de lote es alcanzable. |
| 2 | Estaba declarada como **GET con efectos de escritura** (sin CSRF, sin confirmación server-side). | ✅ **CORREGIDO** (POST + CSRF). La confirmación `onsubmit` de la vista sigue vigente. *Pendiente: autorización server-side por permiso/rol.* |
| 3 | `interes_credito` / `interes_mora` no estaban en `Presentacion::$fillable` ⇒ el `create()` descartaba las tasas y el lote quedaba con tasas `NULL`. | ✅ **CORREGIDO**: ambas columnas reales fueron agregadas a `$fillable`. ⚠ *Pendiente: `CreditoController@store` sigue leyendo `tasa_cuotas` (que no existe) ⇒ interés de financiación = 0; debe migrarse a `interes_credito`.* |
| 4 | `$presentacionActual->interes_mora` devolvía `null` y se interpolaba en `DB::raw("... * {$tasaMora})")` ⇒ `(saldo_actual * )` (SQL inválido) ⇒ excepción y `rollBack()`. | ✅ **CORREGIDO**: `$tasaMora = (float) ($presentacionActual->interes_mora ?? $request->interes_mora)`. La mora se aplica siempre. |
| 5 | La exigibilidad usaba `creditos.presentacion_origen` (**columna inexistente**). | ✅ **CORREGIDO**: INNER JOIN `presentaciones` por `creditos.id_presentacion` + `(presentaciones.numero + cuotas.num_cuota) = ?`. |
| 6 | `redirect()->route('presentaciones.index')` apuntaba a un nombre inexistente ⇒ error 500 **después** del `commit()`. | ✅ **CORREGIDO**: `redirect()->route('sistema.presentaciones.index')`. |
| 7 | `$tasaMora` se toma del lote que se cierra, no del nuevo; los parámetros validados (`interes_mora`) no se usaban. | ⚠ **PENDIENTE (decisión de negocio)**: se mantiene la tasa del lote que se cierra, con respaldo en `$request->interes_mora`. Queda documentado que la mora del período cerrado usa la tasa vigente de ese período. |

**Definición de lote (unificada ✅):** lote = `presentaciones.numero` del **lote origen** (FK relacional
`creditos.id_presentacion`) `+ Cuota.num_cuota`, con cuotas numeradas desde 1. Es exactamente la definición del
accesor oficial `Cuota::lote_calculado`, de modo que el código, la consulta de cierre y las especificaciones
(`models.md` §2.1.1 y §3.4) quedan alineados. **No existe** (ni se requiere) la columna `creditos.presentacion_origen`.

**Reversas y suspensión preventiva — diseño sugerido (no existe código):** al recibir una rendición, mapear el
código devuelto por el banco a `cuotas.estado_bancario` (`codigo` de `estados_banco`); una reversa debería reponer
el saldo (`saldo_actual += entrego`, `entrego = 0`, limpiar `fecha_cobro`/`medio_pago`), guardar el motivo en
`obs_devolucion` y, según política (ej. N reversas en M lotes), setear `clientes.suspendido = 1` junto con
`clientes.estado_banco` + `fecha_estado_banco` — que son exactamente los campos que `ClienteController@store`
fuerza a `null` y el filtro de `clientes.index` ya sabe leer.

## 4. Resumen de Riesgos Priorizados

### 4.1 Corregido en esta revisión (detalle en §0)

- **12 rutas muertas** que respondían 500 (clientes.creditos/movimientos, creditos.edit/update/destroy,
  creditos.cuotas.*, sucursales.cambiar y endpoints del resource de presentaciones) — eliminadas.
- **Cierre de lote operativo** (§3.3): ruta alcanzable (POST con CSRF), tasas en `$fillable`, mora con SQL válido,
  JOIN al lote origen por `id_presentacion` y redirect al nombre correcto.
- **`id_autorizado` con FK coherente** (`cliente_autorizados.id`) y cadena de vinculación completa
  (`clientes.index` → `creditos.create` → `store`).
- **`pagarCuota` con flash `success`**, compatible con `<x-notification-modal />`.
- **`POST /cambiar-sucursal` protegido con `auth`**; `GET /login` lo sirve el controlador Breeze (el closure de
  `web.php` quedó como código muerto).
- **`shadow-2xs` → `shadow-sm`** en `clientes/show.blade.php:226` y `creditos/create.blade.php:214` (Tailwind v3).
- **Definición de lote unificada** (`Cuota::lote_calculado`; `lote_presentacion` deprecado) y documentada en
  `models.md` §2.1.1/§3.4.
- **Alta de crédito con controles de límite y validaciones de negocio** (§2.1, §3.1): valida presentación vigente/abierta
  (`fecha_fin IS NULL`), cliente titular no suspendido (`!$cliente->suspendido`), límite de cuotas
  (`cantidad_cuotas <= cliente.max_cuotas`) y límite crediticio disponible (`deudaAcumulada + importe_original <= cliente.limite_efectivo`).
- **Cobro de cuotas consistente y auto-cierre de crédito** (`pagarCuota`, §2.1, §3.1): validación explícita de `monto`
  (`min:0.01`, `max:saldo_actual`) y `medio` (`string|max:50`), entrega acumulativa (`entrego += monto`), saldo neto
  con piso en cero (`saldo_actual = max(0, saldo_actual - monto)`) y cierre atómico del crédito (`fecha_cancelacion = now()`)
  cuando no restan cuotas con saldo exigible.
- **Tasa de financiación real del lote** (`store`, §2.1, §3.1): migrada de `presentacion->tasa_cuotas` (columna inexistente
  que resultaba en 0% de interés) a la columna real `presentaciones.interes_credito`.

### 4.2 Riesgos pendientes priorizados

1. **Sin vencimiento explícito por cuota**: la exigibilidad depende sólo del lote
   (`presentaciones.numero + cuotas.num_cuota`).
2. **Autorización**: sólo `auth`; no hay permisos/roles verificados en backend (incluido el cierre de lote, que la
   vista condiciona por permiso pero el servidor no valida).
3. **Código huérfano residual:** `DevolucionBancaria` vacío, `resources/views/sistema/presentaciones/cambiar.blade.php` vacío, botón EXPORTAR EXCEL decorativo, `SucursalController` con stubs de resource y closure `/login` muerto en `web.php`. *(Nota: `EstadoBancoController` fue reactivado y completado junto a `CondicionIvaController` en §17.6).*

**Sin implementar (y sin andamiaje):** generación de lote bancario P10→P0, tope por presentación, ranking de cuotas
por décadas, procesamiento de rendiciones y reversas ACE/R10/R02, imputación estricta de cobranza a intereses antes que capital, suspensión preventiva automática y `routes/api.php`.


---

## 5. Módulo Ventas / Facturación (POS) & Control de Stock

### 5.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/ventas` | `ventas.index` | `VentaController@index` | `auth` | Listado histórico de ventas con KPIs y filtros |
| GET | `/ventas/crear` | `ventas.create` | `VentaController@create` | `auth` | Terminal de Facturación / Punto de Venta (POS) |
| POST | `/ventas` | `ventas.store` | `VentaController@store` | `auth` | Emisión atómica de factura y descuento de stock |
| GET | `/ventas/buscar-producto` | `ventas.buscar-producto` | `VentaController@buscarProducto` | `auth` | Búsqueda por código, barra o descripción con stock local |
| POST | `/ventas/ajuste-recuento-rapido` | `ventas.ajuste-recuento-rapido` | `VentaController@ajusteRecuentoRapido` | `auth` | Regularización inmediata de stock físico en mostrador |
| GET | `/ventas/clientes/{cliente}/info-credito` | `ventas.cliente-info-credito` | `VentaController@infoCreditoCliente` | `auth` | Consulta de disponible, cuotas y mora del cliente |
| GET | `/ventas/{venta}` | `ventas.show` | `VentaController@show` | `auth` | Detalle de comprobante emitido |
| GET | `/ventas/{venta}/imprimir` | `ventas.imprimir` | `VentaController@imprimir` | `auth` | Impresión de ticket térmico 80mm o factura A4 |
| POST | `/ventas/{venta}/anular` | `ventas.anular` | `VentaController@anular` | `auth` | Anulación total de venta, restitución de stock, anulación de crédito, reintegro/acreditación de `saldo_a_favor` y emisión de NC ARCA (`CbtesAsoc`) |
| POST | `/ventas/{venta}/devolver` | `ventas.devolver` | `VentaController@devolver` | `auth` | Cambio / Devolución parcial o total: emite Nota de Crédito vinculada en ARCA (`CbtesAsoc`), reingresa solo los ítems devueltos al stock y acredita el importe en `clientes.saldo_a_favor` (o retiro de caja) |
| POST | `/ventas/{venta}/cambiar-medio-pago` | `ventas.cambiar-medio-pago` | `VentaController@cambiarMedioPago` | `auth` | Cambia el medio de pago de una venta completada sin modificar el total facturado en ARCA: da de baja el crédito si pasa de Crédito Personal a otro medio (si no tiene pagos), o genera Crédito + Cuotas + Pagaré si pasa a Crédito Personal, y gestiona `saldo_a_favor` atómicamente |
| POST | `/ventas/{venta}/facturar-remito` | `ventas.facturar-remito` | `VentaController@facturarRemito` | `auth` | Facturación posterior de un Remito pendiente sin volver a descontar stock |

### 5.2 Reglas de Negocio en Facturación (POS) y Tipos de Comprobantes
1. **Tipos de Comprobantes Disponibles:**
   - **Factura B (`FACTURA_B`):** Comprobante predeterminado (por defecto). En Ushuaia/TDF aplica régimen exento Ley 19.640. Descuenta stock e impacta fiscalmente (ARCA WSFEv1 o Hasar).
   - **Factura A (`FACTURA_A`):** Destinado a Responsables Inscriptos. Valida obligatoriamente CUIT de 11 dígitos y discrimina IVA 21%. Descuenta stock e impacta fiscalmente (ARCA WSFEv1 o Hasar).
   - **Factura C (`FACTURA_C`):** Régimen simplificado / exento. Descuenta stock e impacta fiscalmente.
   - **Remito (`REMITO`):** Comprobante de entrega o salida de mercadería. **SÍ descuenta stock** (crea movimiento de tipo `remito` en `productos_movimientos`), pero **NO se factura ni fiscaliza en ese momento**. Queda en estado `remito` para ser facturado con posterioridad mediante `ventas.facturar-remito` (el cual emite la factura fiscal sin descontar stock por segunda vez).
   - **Presupuesto (`PRESUPUESTO`):** Cotización previa al cliente. **NO descuenta stock** (no bloquea por falta de inventario, `descuenta_stock = false` y no genera movimiento) y **NO se factura ni fiscaliza**. Queda en estado `presupuesto` y puede cargarse directamente en el facturador mediante `ventas.create?presupuesto_id={id}` para ser cobrado.
   - **Nota de Crédito (`NOTA_CREDITO`, `NOTA_CREDITO_B`, `NOTA_CREDITO_A`):** Ajuste comercial o devolución. **Reingresa stock al inventario** (incrementa `productos_stock` y crea movimiento de tipo `devolucion`). Se fiscaliza ante ARCA/Hasar si el punto de venta lo requiere.
2. **Obligatoriedad de Caja Abierta:** Antes de procesar cualquier venta o comprobante, `VentaController@store` valida que exista una sesión de caja abierta para la sucursal activa (`CajaSesion::activaParaSucursal($sucursalId)`). Si no hay caja abierta o quedó una caja de jornada anterior sin cerrar, la operación se bloquea retornando HTTP 422 con flag `requiere_apertura = true`.
3. **Prevención de Stock Negativo:**
   - En comprobantes que descuentan inventario (`FACTURA_B`, `FACTURA_A`, `FACTURA_C`, `REMITO`), todo producto con `controla_stock = true` es verificado contra `productos_stock` de la sucursal emisora.
   - Si el stock disponible es menor a la cantidad solicitada, el sistema impide la emisión y alerta al operador.
   - **Corrección Interactiva por Recuento Físico:** El modal del facturador permite ingresar la cantidad real contada en góndola/mostrador mediante `ventas.ajuste-recuento-rapido`. Esto registra un `StockMovimiento` de tipo `recuento_fisico` y habilita la facturación en el instante.
4. **Facturación con Crédito Personal:**
   - Si el medio de pago es `credito_personal`, se exige cliente registrado.
   - Se valida que el cliente no esté suspendido ni exceda su límite de crédito disponible ni su cuota máxima.
   - Crea automáticamente el registro en `creditos` y sus `cuotas` correspondientes asociadas al número de factura.

---

## 6. Módulo Control de Cajas, Turnos, Arqueos y Cierre Z

### 6.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/cajas` | `cajas.index` | `CajaController@index` | `auth` | Panel principal de control de turnos y Cierres Z |
| GET | `/cajas/estado-actual` | `cajas.estado-actual` | `CajaController@estadoActual` | `auth` | Endpoint JSON con el estado de la caja de la sucursal activa |
| POST | `/cajas/abrir` | `cajas.abrir` | `CajaController@abrir` | `auth` | Apertura de caja e ingreso del fondo inicial en efectivo |
| POST | `/cajas/cerrar-anterior-y-abrir` | `cajas.cerrar-anterior-y-abrir` | `CajaController@cerrarAnteriorYAbrir` | `auth` | Arqueo automático de caja olvidada y apertura de la nueva |
| GET | `/cajas/reportes/historico-medios` | `cajas.historico-medios` | `CajaController@historicoMedios` | `auth` | Reporte consolidado histórico por medios de pago |
| GET | `/cajas/{caja}` | `cajas.show` | `CajaController@show` | `auth` | Detalle integral de una jornada: medios de pago, arqueo, movimientos y ventas |
| GET | `/cajas/{caja}/cerrar` | `cajas.cerrar` | `CajaController@cerrarForm` | `auth` | Pantalla de Arqueo Físico y Cierre Z |
| POST | `/cajas/{caja}/cerrar` | `cajas.cerrar.store` | `CajaController@cerrar` | `auth` | Confirmación de Cierre Z y cálculo de fallo de caja |
| GET | `/cajas/{caja}/comprobante` | `cajas.comprobante` | `CajaController@comprobante` | `auth` | Comprobante imprimible de Cierre Z (Ticket 80mm y A4) |
| POST | `/cajas/{caja}/movimientos` | `cajas.movimientos.store` | `CajaController@storeMovimiento` | `auth` | Registro de ingreso o retiro manual con motivo obligatorio |
| GET | `/cajas/{caja}/movimientos` | `cajas.movimientos.json` | `CajaController@movimientosJson` | `auth` | Historial JSON de movimientos de la sesión activa |

### 6.1.1 Comandos de Consola y Migración de Datos Históricos
- `php artisan app:import-cajas-mdb`: Lee tablas `CAJA`, `MOVIMIENTO` y `MOVIMIENTO_PAGO` desde `db.mdb` (Access COM/OLEDB), genera las sesiones de caja con apertura, cierre, desglose de medios de pago, e inserta movimientos de caja.
- `php artisan app:export-cajas-sql`: Exporta las tablas `cajas_sesiones` y `cajas_movimientos` a `database/data/cajas_historicas.sql` (1.8 MB) para su despliegue en servidores Linux que no cuentan con drivers de MS Access.
- `php artisan app:import-cajas-sql`: Ejecuta el volcado SQL en el servidor de producción y vincula 137.000+ ventas existentes con sus respectivas sesiones de caja de forma indexada en ~10 segundos.

### 6.2 Flujo Operativo y Fórmulas de Arqueo
1. **Apertura de Turno:**
   - Al comenzar el día, el operador registra el `monto_inicial_efectivo` (fondo de cambio).
   - Queda registrada la fecha, hora y el usuario que abrió la caja (`id_usuario_apertura`).
2. **Control de Jornada Anterior Pendiente:**
   - Si quedó una caja abierta de días previos (`!$caja->esDeHoy()`), el sistema bloquea el facturador obligando a efectuar el arqueo y cierre de la jornada anterior antes de permitir ventas nuevas.
3. **Movimientos Manuales Justificados (Ingresos y Retiros):**
   - **Retiros / Egresos:** Para pagos menores, compras de insumos, fletes o retiro de valores. Requiere obligatoriamente `motivo` justificado y `monto > 0`.
   - **Ingresos:** Para aporte adicional de sencillo o cobros pendientes manuales.
   - Ambos flujos se auditan con usuario, fecha, comprobante opcional y motivo visible en el Cierre Z.
4. **Fórmula de Efectivo Teórico Esperado:**
   $$\text{Efectivo Teórico} = \text{Fondo Inicial} + \text{Ventas Efectivo} + \text{Ingresos Manuales} - \text{Retiros Manuales}$$
5. **Cierre Z y Fallo de Caja:**
   - El cajero cuenta el dinero físico billete por billete (`monto_final_efectivo_real`).
   - El sistema calcula:
     $$\text{Diferencia} = \text{Efectivo Real Contado} - \text{Efectivo Teórico Esperado}$$
   - Si $\text{Diferencia} > 0 \rightarrow$ Sobrante de Caja.
   - Si $\text{Diferencia} < 0 \rightarrow$ Faltante de Caja (Fallo de Caja).
6. **Comprobante Oficial de Cierre Z:**
   - Emite documento imprimible en formato ticket térmico de 80mm y en hoja A4.
   - Incluye membrete fiscal de la sucursal, rango horario, operador de apertura y cierre, primer y último ticket de la jornada, totalizadores discriminados por medio de pago, detalle de movimientos manuales con motivo, y arqueo final.

---

## 7. Módulo Copias de Seguridad (Backup y Restauración)

### 7.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Permiso Requerido |
|---|---|---|---|---|---|
| GET | `/sistema/backup` | `sistema.backup.index` | `BackupController@index` | `auth` | Cualquier usuario logueado |
| POST | `/sistema/backup` | `sistema.backup.create` | `BackupController@create` | `auth` | Cualquier usuario logueado |
| GET | `/sistema/backup/{filename}/download` | `sistema.backup.download` | `BackupController@download` | `auth` | Cualquier usuario logueado |
| POST | `/sistema/backup/restore` | `sistema.backup.restore` | `BackupController@restore` | `auth` | **Exclusivo Admin / Superuser** |

### 7.2 Protocolo de Seguridad en Copias de Seguridad
- **Generación de Respaldo:** `BackupService` genera un volcado SQL íntegro de la base de datos MySQL (estructura y datos completos), empaquetado y comprimido en formato `.zip` dentro de `storage/app/backups`.
- **Restauración Protegida con Auto-Backup Preventivo:**
  - Solo los usuarios administradores o el `superuser` tienen autorización para restaurar.
  - Antes de ejecutar cualquier sobreescritura de la base de datos, el sistema genera automáticamente un respaldo preventivo de emergencia (`pre_restore_backup_*.zip`).
  - Si la restauración falla o se interrumpe, la base de datos puede reponerse inmediatamente desde el archivo preventivo generado.

---

## 8. Seguridad Transversal, Autenticación y Despliegue en Servidor

### 8.1 Blindaje de Acceso y Login Seguro
- Se removió por completo de la vista de login (`auth/login.blade.php`) cualquier lista desplegable, sugerencia o selector de usuarios y contraseñas.
- El ingreso al sistema exige credenciales auténticas (`username` y contraseña Bcrypt).
- Todas las vistas y APIs del sistema (`/sistema/*`, `/ventas/*`, `/cajas/*`, `/recibos/*`, `/clientes/*`, `/creditos/*`) se encuentran bajo middleware `auth`.

### 8.2 Aislamiento de Superusuario (`superuser`)
- Se configuró la cuenta especial de rescate `superuser`.
- La lista de administración de usuarios filtra y oculta automáticamente al `superuser` para evitar que usuarios comunes detecten su existencia o modifiquen su perfil.
- Solo el `superuser` y administradores acreditados pueden ejecutar restauraciones de bases de datos.

### 8.3 Forzado de HTTPS en Producción
- En `app/Providers/AppServiceProvider.php`, se configuró la directiva de seguridad:
  ```php
  if (config('app.env') === 'production' || str_contains(config('app.url'), 'https://')) {
      URL::forceScheme('https');
  }
  ```
- Garantiza que todas las URLs, formularios `@csrf`, scripts y hojas de estilo se sirvan con protocolo seguro HTTPS en el servidor de producción (`https://app.tiendaslamarina.com.ar`).

---

## 9. Módulo Medios de Pago (ABM Consolidado)

### 9.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/sistema/medios-pago` | `sistema.medios-pago.index` | `MedioPagoController@index` | `auth` | Listado consolidado con conteo de movimientos |
| GET | `/sistema/medios-pago/crear` | `sistema.medios-pago.create` | `MedioPagoController@create` | `auth` | Formulario de alta de nuevo medio |
| POST | `/sistema/medios-pago` | `sistema.medios-pago.store` | `MedioPagoController@store` | `auth` | Valida y almacena un nuevo medio de pago |
| GET | `/sistema/medios-pago/{medioPago}/editar` | `sistema.medios-pago.edit` | `MedioPagoController@edit` | `auth` | Formulario de edición y configuración |
| PUT | `/sistema/medios-pago/{medioPago}` | `sistema.medios-pago.update` | `MedioPagoController@update` | `auth` | Actualiza propiedades, recargos y colores |
| POST / PATCH | `/sistema/medios-pago/{medioPago}/toggle-activo` | `sistema.medios-pago.toggle-activo` | `MedioPagoController@toggleActivo` | `auth` | Habilita o inhabilita rápidamente el medio |
| DELETE | `/sistema/medios-pago/{medioPago}` | `sistema.medios-pago.destroy` | `MedioPagoController@destroy` | `auth` | Eliminación segura (solo si tiene 0 movimientos) |

### 9.2 Lógica de Negocio y Reglas de Integridad
1. **Regla de Eliminación Segura:**
   - La acción `destroy` computa `$totalMovs = $cantVentas + $cantCuotas + $cantRecibos`.
   - Si `$totalMovs > 0`, la petición es rechazada con código de redirección y mensaje flash de advertencia detallando exactamente cuántas ventas, pagos de cuotas y recibos dependen de dicho registro.
   - Si `$totalMovs === 0`, el registro se elimina de forma limpia.
2. **Activación / Desactivación Rápida:**
   - Para impedir el cobro mediante un medio con historial sin romper la integridad referencial, el usuario puede alternar `activo = false` mediante `toggle-activo`.
   - Los medios inactivos no se renderizan en el mostrador POS ni en los selectores de cobranza, pero sus estadísticas históricas continúan disponibles en el Resumen de Caja y reportes.
3. **Exportación e Importación:**
   - Se actualizó `app:export-cajas-sql` para exportar la tabla `medios_pago` junto a las sesiones de caja y movimientos hacia `database/data/cajas_historicas.sql`.

---

## 10. Módulo Catálogo, Variantes (Talle y Color), Recepción Ágil y Código de Barras (CODE128)

### 10.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/productos` | `productos.index` | `ProductoController@index` | `auth` | Catálogo maestro unificado con filtros por talle, color, proveedor y stock |
| GET | `/productos/nuevo` | `productos.create` | `ProductoController@create` | `auth` | Pantalla ágil de recepción de mercadería y alta de producto |
| POST | `/productos` | `productos.store` | `ProductoController@store` | `auth` | Almacena nuevo producto unificando código interno y código de barras CODE128 |
| GET | `/productos/buscar-por-proveedor` | `productos.buscar-por-proveedor` | `ProductoController@buscarPorProveedor` | `auth` | Búsqueda dinámica de artículos por proveedor, código fábrica o descripción (AJAX) |
| GET | `/productos/verificar-codigo` | `productos.verificar-codigo` | `ProductoController@verificarCodigo` | `auth` | Verificación en tiempo real de disponibilidad del código CODE128 (AJAX) |
| POST | `/productos/ingreso-mercaderia` | `productos.ingreso-mercaderia` | `ProductoController@ingresoMercaderiaRapido` | `auth` | Ingreso ultra-rápido: suma stock si el código existe o da de alta nueva variante automáticamente |
| POST | `/productos/ingreso-stock-rapido` | `productos.ingreso-stock-rapido` | `ProductoController@ingresoStockRapido` | `auth` | Ingreso de unidades a artículo existente y disparo de impresión térmica |
| GET | `/productos/traslado` | `productos.traslado` | `StockMovimientoController@trasladoForm` | `auth` | Formulario de traslado entre sucursales con edición de variantes |
| POST | `/productos/traslado` | `productos.traslado.store` | `StockMovimientoController@trasladoStore` | `auth` | Registra traslado, actualiza talle/color/fábrica y regenera barcode opcional |
| GET | `/productos/buscar-traslado` | `productos.buscar.traslado` | `StockMovimientoController@buscarParaTraslado` | `auth` | Búsqueda asistida de productos para traslado |
| POST | `/productos/verificar-stock-traslado` | `productos.verificar.stock.traslado` | `StockMovimientoController@verificarStock` | `auth` | Validación de disponibilidad física en sucursal origen |
| GET | `/productos/movimientos` | `productos.movimientos` | `StockMovimientoController@index` | `auth` | Historial de auditoría de movimientos y reemisión de etiquetas |
| GET | `/productos/{producto}` | `productos.show` | `ProductoController@show` | `auth` | Ficha técnica del producto, stock multi-sucursal y variantes |
| GET | `/productos/{producto}/editar` | `productos.edit` | `ProductoController@edit` | `auth` | Formulario de edición de datos maestros del producto |
| PUT | `/productos/{producto}` | `productos.update` | `ProductoController@update` | `auth` | Actualización de datos maestros y variantes |
| DELETE | `/productos/{producto}` | `productos.destroy` | `ProductoController@destroy` | `auth` | Eliminación lógica (SoftDeletes) |
| POST | `/productos/{producto}/ajuste` | `productos.ajuste` | `ProductoController@ajusteStock` | `auth` | Ajuste directo de existencias físicas por recuento |
| GET | `/productos/{producto}/etiqueta` | `productos.etiqueta` | `ProductoController@imprimirEtiqueta` | `auth` | Generación de etiqueta térmica (50×25mm) en SVG CODE128 con `autoprint` |

### 10.2 Flujo Operativo de Recepción Ágil en `/productos/nuevo`
1. **Unificación de Código:** No existe código interno independiente. Se utiliza el código de barras en simbología CODE128 como identificador maestro (`codigo = codigo_barra`).
2. **Selección del Proveedor:** Al seleccionar el proveedor (o darlo de alta en el modal emergente asistido), su legajo define los primeros 3 dígitos del código (`prov(3)`).
3. **Búsqueda Dinámica:** Filtra en tiempo real los artículos cargados del proveedor por código de fábrica, código de barra, descripción, talle o color.
4. **Bifurcación del Flujo:**
   - **Artículo Existente:** Si la prenda ya existe en el catálogo, se cargan las unidades que ingresan físicamente, se actualiza el stock en la sucursal activa y, si está tildada la opción, se imprimen automáticamente las etiquetas térmicas con `autoprint=1`.
   - **Nuevo Artículo:** Si no existe, se cargan descripción, código de fábrica, talle (2 caracteres normalizados) y color (2 caracteres normalizados). El visor en tiempo real compone el código `prov(3) + talle(2) + color(2) + fab(...)`, verifica que no esté asignado a otra prenda, registra el artículo con stock inicial e imprime las etiquetas.

### 10.3 Traslados Inter-Sucursales y Regeneración de Etiquetas
1. Al trasladar mercadería entre sucursales, el operador puede completar variantes faltantes (`codigo_proveedor`, `talle`, `color`).
2. Puede optar por **mantener el código original** o marcar **"Generar / Actualizar Código de Barra (CODE128)"** para recalcular la estructura.
3. Si el código de barras cambia, el sistema emite una notificación destacada en la pantalla de movimientos con acceso directo para reimprimir las etiquetas térmicas de las prendas trasladadas.

### 10.4 Comando de Consolidación e Importación de Proveedores
- **Firma:** `php artisan app:consolidar-proveedores-productos`
- **Funcionalidad:**
  1. Extrae de `creditos/db.mdb` (tabla `PERSONAS`) los proveedores faltantes con saneamiento de caracteres UTF-8 e inserción directa en `proveedores`.
  2. Lee la tabla `PRODUCTOS` de Access y actualiza en un solo paso masivo indexado el campo `proveedor_id` de los 15.138 productos en MySQL `lamarina_v4`.

---

## 11. Módulo Puntos de Venta y Facturación Híbrida (Hasar 2G vs ARCA WSFE)

### 11.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/sistema/puntos-venta` | `sistema.puntos-venta.index` | `PuntoVentaController@index` | `auth` | Data-Grid compacta con filtros por sucursal y tipo de emisión |
| GET | `/sistema/puntos-venta/create` | `sistema.puntos-venta.create` | `PuntoVentaController@create` | `auth` | Formulario reactivo Alpine.js para alta de punto de venta |
| POST | `/sistema/puntos-venta` | `sistema.puntos-venta.store` | `PuntoVentaController@store` | `auth` | Almacena punto de venta con validaciones compuestas y carga de certificados ARCA |
| GET | `/sistema/puntos-venta/{puntoVenta}/edit` | `sistema.puntos-venta.edit` | `PuntoVentaController@edit` | `auth` | Formulario de edición con precarga y prueba de conexión ARCA |
| PUT | `/sistema/puntos-venta/{puntoVenta}` | `sistema.puntos-venta.update` | `PuntoVentaController@update` | `auth` | Actualización de datos maestros, certificados y parámetros técnicos |
| DELETE | `/sistema/puntos-venta/{puntoVenta}` | `sistema.puntos-venta.destroy` | `PuntoVentaController@destroy` | `auth` | Eliminación de punto de venta |
| GET | `/sistema/puntos-venta/{puntoVenta}/descargar-config` | `sistema.puntos-venta.descargar-config` | `PuntoVentaController@descargarConfig` | `auth` | Descarga de archivo `config.json` listo para el puente local Windows |
| POST | `/sistema/puntos-venta/{puntoVenta}/probar-arca` | `sistema.puntos-venta.probar-arca` | `PuntoVentaController@probarHomologacion` | `auth` | Emisión de Factura B de prueba ($1.210,00) en ARCA Homologación vía `ArcaFacturacionService` con retorno de Número, CAE y vencimiento |
| POST | `/sistema/puntos-venta/seleccionar-terminal` | `sistema.puntos-venta.seleccionar-terminal` | `PuntoVentaController@seleccionarTerminal` | `auth` | Persiste en sesión el punto de venta activo del navegador/terminal |
| GET | `/sistema/puntos-venta/activos-sucursal` | `sistema.puntos-venta.activos-sucursal` | `PuntoVentaController@activosPorSucursal` | `auth` | Listado JSON de bocas activas de la sucursal para el selector de cabecera |

### 11.2 Métodos y Lógica de Negocio

#### `index(Request $request)`
- Filtra por `id_sucursal` y `tipo_emision` (`fiscal_hasar` / `arca_wsfe`).
- Eager loading de `sucursal`.
- Ordena por `id_sucursal` y `numero`.
- Paginación: 15 registros por página conservando parámetros (`withQueryString()`).

#### `store(Request $request)` / `update(Request $request, PuntoVenta $puntoVenta)`
- Valida regla de unicidad compuesta: `Rule::unique('puntos_venta')->where(fn($q) => $q->where('id_sucursal', $request->id_sucursal))`.
- Si `tipo_emision === 'fiscal_hasar'`:
  - `hasar_ip`: `required|ipv4`
  - `hasar_puerto`: `required|integer|min:1|max:65535`
  - `puerto_local`: `required|integer|min:1024|max:65535`
  - `modelo`: `nullable|string|max:50` (default `SMH/PT-250F`)
  - Genera JSON en columna `configuracion`.
- Si `tipo_emision === 'arca_wsfe'`:
  - `ambiente`: `required|in:homologacion,produccion`
  - `concepto`: `nullable|integer|in:1,2,3` (default `1`)
  - Genera JSON en columna `configuracion`.

#### `descargarConfig(PuntoVenta $puntoVenta)`
- Valida que `tipo_emision === 'fiscal_hasar'`.
- Construye el payload:
  ```json
  {
    "punto_venta_id": 1,
    "punto_venta_numero": 3,
    "sucursal": "Trelew - Centro",
    "puerto_local": 8585,
    "hasar_ip": "192.168.1.150",
    "hasar_puerto": 2000,
    "modelo": "SMH/PT-250F"
  }
  ```

### 11.3 Servicio de Facturación Electrónica Digital ARCA (`ArcaFacturacionService`)
Implementa la comunicación directa oficial con ARCA (ex-AFIP) mediante los web services **WSAA** (firma PKCS#7 con OpenSSL y caché de Ticket de Acceso) y **WSFEv1** (facturación electrónica nacional) vía `ext-soap` nativo (sin depender de proxies externos):
- **Ambientes Soportados:** Homologación (testing) y Producción según `$puntoVenta->configuracion['ambiente'] ?? 'homologacion'`.
- **Almacenamiento Seguro de Credenciales:**
  - Prioriza el certificado/clave subido en la configuración del `PuntoVenta` (`certificado_path` / `clave_privada_path`) y luego la carpeta protegida `storage/app/arca/` (certificados `.crt` y claves privadas `.key` ignorados en `.gitignore`).
  - Carpeta de caché de tokens de autorización: `storage/app/arca/tokens/` (`TA_{cuit}_{ambiente}_wsfe.json`).
  - Variables de entorno (`.env` y `.env.example`): `ARCA_CUIT=20114745244`, `ARCA_CERT_HOMO`, `ARCA_KEY_HOMO`, `ARCA_CERT_PROD`, `ARCA_KEY_PROD`.
- **Método `emitirComprobante(PuntoVenta $puntoVenta, array $datos)`:**
  1. Valida que `$puntoVenta->tipo_emision === 'arca_wsfe'` y `$puntoVenta->activo === true`.
  2. Consulta el último número de comprobante emitido ante ARCA con `GetLastVoucher($puntoVenta->numero, $cbteTipo)` (`1` = Factura A, `6` = Factura B, `11` = Factura C).
  3. Determina el siguiente número (`$nuevoNro = $ultimoCbte + 1`).
  4. Prepara el payload `FECAESolicitar` con fecha actual (`Ymd`), conceptos (`1` Productos / `2` Servicios), receptor (CUIT `80`, DNI `96`, Consumidor Final `99`), `CondicionIVAReceptorId` (RG 5616: `5` Consumidor Final, `1` RI, `6` Monotributo), neto gravado, desglose de alícuotas IVA 21% (`Id => 5`) y total.
  5. Ejecuta `CreateVoucher($payload)` ante ARCA.
  6. Retorna estructura unificada:
     ```php
     [
         'exito'              => true,
         'ambiente'           => 'homologacion',
         'punto_venta'        => 3,
         'tipo_comprobante'   => 6,
         'cbte_tipo'          => 6,
         'numero_comprobante' => 124,
         'cae'                => '74421234567890',
         'cae_vencimiento'    => '2026-11-27',
         'total'              => 1210.00,
         'neto'               => 1000.00,
         'iva'                => 210.00,
         'fecha'              => '2026-12-02',
     ]
     ```

### 11.4 Rutas de Facturación Digital (`FacturacionController` y `PuntoVentaController`)

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| POST | `/sistema/puntos-venta/{puntoVenta}/probar-arca` | `sistema.puntos-venta.probar-arca` | `PuntoVentaController@probarHomologacion` | `auth` | Emite Factura B de prueba ($1.210,00 = Neto $1.000 + IVA $210, DocTipo 99, DocNro 0, CondicionIVAReceptorId 5) en Homologación y redirige con `session('success')` (N°, CAE y vencimiento) o `session('error')` |
| POST | `/facturacion/emitir-digital` | `facturacion.emitir-digital` | `FacturacionController@emitirDigital` | `auth` | Emisión y autorización de comprobante digital ante ARCA (WSAA + WSFEv1) con retorno JSON de CAE |
| POST | `/facturacion/consultar-ultimo` | `facturacion.consultar-ultimo` | `FacturacionController@consultarUltimo` | `auth` | Consulta en tiempo real del último número emitido en ARCA para un punto de venta |

- **Acción de Prueba en `/sistema/puntos-venta`:** En `sistema.puntos-venta.index`, los puntos de venta con `tipo_emision === 'arca_wsfe'` en ambiente `homologacion` disponen del botón compacto **"Probar ARCA (CAE)"** que ejecuta `POST sistema.puntos-venta.probar-arca`, emite la Factura B de prueba por $1.210,00 y notifica el número autorizado, CAE y vencimiento mediante el modal/toast global (`<x-notification-modal />`).
---

## 12. Módulo de Ventas, Facturación y Descuentos (`VentaController`)

### 12.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/ventas` | `ventas.index` | `VentaController@index` | `auth` | Historial completo de ventas con filtros avanzados y orden interactivo |
| GET | `/ventas/crear` | `ventas.create` | `VentaController@create` | `auth` | Punto de Venta (POS Mostrador) para escaneo, cobro ágil y Cambio/Devolución directo |
| POST | `/ventas` | `ventas.store` | `VentaController@store` | `auth` | Registro de venta atómica, persistencia de `descuento`, stock y crédito |
| POST | `/ventas/cambio-directo` | `ventas.cambio-directo` | `VentaController@cambioDirecto` | `auth` | Cambio / Devolución directo en 1 paso (registra NC por devuelto + Nueva Venta por llevado, facturando solo la diferencia) |
| POST | `/ventas/ajuste-recuento-rapido` | `ventas.ajuste-recuento-rapido` | `VentaController@ajusteRecuentoRapido` | `auth` | Corrección rápida de stock por recuento físico en mostrador (válido tanto en venta normal como en Cambio / Devolución) |
| GET | `/ventas/{venta}` | `ventas.show` | `VentaController@show` | `auth` | Detalle completo de venta/NC con ítems, pagos y vínculo cruzado de cambio |
| POST | `/ventas/{venta}/devolver` | `ventas.devolver` | `VentaController@devolver` | `auth` | Devolución parcial o total sobre factura emitida (emite NC vinculada, reingresa stock; soporta Consumidor Final) |
| GET | `/ventas/exportar` | `ventas.exportar` | `VentaController@exportar` | `auth` | Exportación a Excel con respeto estricto de filtros aplicados y orden |

### 12.2 Descuentos por Artículo, Promociones 2x1 y Descuento Global
- **Descuentos por Renglón (`venta_items.descuento_porcentaje` y `venta_items.descuento`):**
  - Cada ítem permite definir un porcentaje de descuento (0% a 100%).
  - **Promociones 2x1:** Botón de un clic `[2x1]` para bonificar el 100% de la prenda y botón `[+2x1]` para duplicar como unidad bonificada con decremento de stock y subtotal $0,00.
  - El subtotal de la línea refleja el monto neto: $\text{subtotal} = (\text{cantidad} \times \text{precio\_unitario}) - \text{descuento}$.
- **Descuento Global en Factura (`ventas.descuento`):**
  - El facturador POS (`ventas/crear`) permite aplicar un descuento comercial adicional sobre el total del comprobante.
  - Persiste en `ventas.descuento` (equivalente a `MOVIMIENTO.descuento` de Access).
- **Cálculo Financiero:** $\text{Total Neto} = \text{Subtotal} + \text{Recargo} - \text{Descuento}$. Si la venta se abona con Crédito Personal, las cuotas se generan sobre el saldo neto resultante.
- **Comprobantes e Impresión:** Se visualiza discriminado en mostrador, en el visor de registradora, en el ticket térmico y en la factura fiscal A4.

### 12.3 Módulo de Cambio y Devolución Directo en POS (`VentaController@cambioDirecto`)
- **Operación como Consumidor Final (sin cargar cliente):**
  - No exige seleccionar un cliente registrado cuando la diferencia se abona con medios de mostrador (`efectivo`, `tarjeta_debito`, `tarjeta_credito`, `transferencia`, `cheque`, `otros`) o se devuelve en efectivo / sin movimiento.
  - Emite automáticamente como `CONSUMIDOR FINAL` (`id_cliente = null`, `tipo_comprobante = FACTURA_B` / `NOTA_CREDITO_B`, ARCA `DocTipo = 99`, `DocNro = 0`, `CondicionIVAReceptorId = 5`).
  - Los medios de cuenta (`credito_personal`, `cuenta_corriente`, `saldo_a_favor`) quedan restringidos exclusivamente a clientes registrados; si no hay cliente, `destino_favor` adopta `'efectivo'` por defecto (nunca `'saldo_a_favor'`).
- **Registro Dual Vinculado (Nota de Crédito + Nueva Venta) facturando solo la diferencia:**
  1. **Lo devuelto (`items_devuelve`)** siempre se registra como **Nota de Crédito** (`NC-XXXXX-XXXXXXXX`, `rol_cambio = 'nota_credito_devolucion'`) con todos los ítems devueltos en `venta_items` y movimientos `ProductoMovimiento` de tipo `devolucion`.
  2. **Lo llevado (`items_lleva`)**, siempre que exista al menos un artículo, se registra como **Nueva Venta** (`rol_cambio = 'venta_cambio'`) con todos los ítems llevados en `venta_items`, movimientos `ProductoMovimiento` de tipo `venta` y actualización de estadísticas de venta del producto.
  3. **Regla Fiscal ARCA / Hasar (solo la diferencia) y Caja sin duplicación:**
     - **Diferencia > 0 (`totalLleva > totalDevuelve`):** solo la Nueva Venta (`FACTURA_B`/`A`/`C`) emite en ARCA/Hasar por `$diferencia` y suma a Caja; la NC queda interna (`tipo_emision = null`, `subtotal = totalDevuelve`, `descuento = totalDevuelve`, `total = 0.00`).
     - **Diferencia < 0 (`totalDevuelve > totalLleva`):** solo la NC (`NOTA_CREDITO_B`/`A`/`C`) emite en ARCA por `abs($diferencia)` y aplica `destino_favor` (ej. retiro en efectivo de Caja); la Nueva Venta (`CAM-XXXXX-XXXXXXXX`, `tipo_comprobante = 'REMITO'`, `estado = 'completada'`, `tipo_emision = null`) queda registrada con `subtotal = totalLleva`, `descuento = totalLleva`, `total = 0.00`.
     - **Diferencia = $0:** ambos comprobantes quedan registrados y cruzados con `total = 0.00` sin emitir en ARCA.
     - **Solo devolución (`items_lleva` vacío):** registra únicamente la NC emitiendo en ARCA por `totalDevuelve`.
  4. Ambos comprobantes se enlazan bidireccionalmente en `datos_fiscales` (`cambio_nc_vinculada_id`/`comprobante` y `cambio_venta_vinculada_id`/`comprobante`). En `hasarPayload()`, si es cambio directo con diferencia, envía un renglón neto por `$venta->total`.
- **Recuento Físico en el Momento para Artículos sin Stock:**
  - Al agregar o subir cantidad de un artículo sin stock en *Mercadería que LLEVA*, el POS abre el mismo modal de recuento que al vender (`POST /ventas/ajuste-recuento-rapido` → movimiento `correccion` `+N`, luego `venta` `-N`, stock final `0`).
  - Además, `cambioDirecto` admite `reajustar_stock_faltante` (o `items_lleva.*.reajustar_recuento`) para registrar atómicamente `correccion` + `venta`, y devuelve `producto_sin_stock` en respuestas 422 por concurrencia para abrir el modal automáticamente.
- **Recuperación de Cambios Previos:** La migración idempotente `2026_12_07_150000_recover_cambio_directo_ventas.php` regenera de forma segura la Nueva Venta (`CAM-...`) para Notas de Crédito de cambio directo anteriores que contenían `items_lleva` sin venta vinculada (sin volver a descontar stock).

---

## 15. Módulo de Stock: Recuento Rápido e Historial de Movimientos (`ProductoController`)

### 15.1 Tabla de Rutas Nuevas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| POST | `/productos/{producto}/recuento` | `productos.recuento` | `ProductoController@recuentoStock` | `auth` | Ajuste rápido de stock por recuento físico desde el buscador de Stock (`modo`: `fijar`, `sumar` o `restar`) |
| GET | `/productos/{producto}/historial-movimientos` | `productos.historial-movimientos` | `ProductoController@historialMovimientos` | `auth` | API JSON con historial cronológico consolidado (ventas con enlace a factura, ingresos/remitos, recuentos, devoluciones y traslados) |

### 15.2 Lógica de Negocio
- **`recuentoStock(Request $request, Producto $producto)`:**
  - Valida `sucursal_id`, `modo` (`fijar` | `sumar` | `restar`), `cantidad >= 0` y `motivo`.
  - En modo `fijar`, calcula la diferencia exacta $\Delta = \text{cantidad\_contada} - \text{stock\_actual}$ (rechazando si $\Delta = 0$). En `restar`, impide saldos negativos.
  - Ejecuta `$producto->ajustarStock($sucursalId, 'correccion', $delta, $motivo, Auth::id(), 'RECUENTO-STOCK', ...)` actualizando `productos.fecha_modificacion`.
- **`historialMovimientos(Request $request, Producto $producto)`:**
  - Combina los registros formales de `productos_movimientos` (enriquecidos con `Venta` y `RemitoProveedor` para generar enlaces `comprobante_url`) con ventas históricas de `venta_items` no presentes en `productos_movimientos`.
  - Retorna stock actual multi-sucursal, KPIs (`total_vendido`, `total_ingresado`, `total_recuentos`, `neto_recuentos`, `total_devoluciones`) y línea de tiempo filtrable por `sucursal_id` y `tipo` (`venta`, `ingreso`, `correccion`, `devolucion`, `traslado`, `baja`).

---

## 13. Módulo de Métricas y Tableros BI (`MetricasController`)

### 13.1 Tabla de Rutas

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/metricas` | `metricas.index` | `MetricasController@index` | `auth` | Tablero ejecutivo estilo PowerBI con KPIs, slicers de ventas y créditos |
| GET | `/metricas/exportar-excel` | `metricas.exportarExcel` | `MetricasController@exportarExcel` | `auth` | Exportación analítica tabular a Excel/CSV con filtros de período y sucursal |

### 13.2 Lógica de Negocio y Métricas
- **Filtros Temporales:** Rango `fecha_desde` y `fecha_hasta` con presets inmediatos (*Hoy*, *Últimos 7 días*, *Este Mes*, *Mes Anterior*, *Año Actual*, *Histórico Total*).
- **Métricas de Ventas:**
  - Facturación bruta, total de descuentos concedidos y cobranza neta.
  - Cantidad total de prendas/artículos comercializados y ticket promedio.
  - Tablas resumen multidimensionales: por Categoría, Subcategoría, Fabricante/Proveedor, Sucursal, Medio de Pago y Tipo de Comprobante.
- **Métricas de Cartera de Créditos:**
  - Total valor base otorgado, total en cuotas con interés, total efectivamente cobrado, deuda remanente exigible y ratio de recupero (%).
  - Filtro por fecha de emisión y por sucursal.

---

## 14. Estándar Transversal: Click-to-Sort y Exportación Fiel a Excel

### 14.1 Ordenamiento Interactivo (Click-to-Sort)
Implementado de forma homogénea en todos los controladores de listado del sistema:
- `VentaController`, `ClienteController`, `CreditoController`, `CajaController`, `ReciboController`, `ProveedorController`, `RemitoProveedorController`, `ProductoController`, `MetricasController`, `AuditoriaController`, `SucursalController`, `MedioPagoController`, `PuntoVentaController`.
- **Alternancia:** Al pulsar el encabezado, conmuta entre `asc` y `desc`.
- **Preservación:** Mediante `request()->query()`, se conservan intactos todos los parámetros de búsqueda, fechas, sucursales y filtros.
- **Paginación Segura:** Reseteo a `page=1` en cada cambio de columna para evitar páginas inexistentes.

### 14.2 Exportación a Excel con Filtros Activos
- **Regla Estricta:** La descarga refleja con exactitud el resultado de la consulta visible en pantalla.
- **Backend:** Clonación de consulta (`clone $query`) antes de paginar, aplicando idénticas cláusulas `WHERE`, `JOIN` y `ORDER BY`.
- **Formato:** Archivos CSV delimitados por punto y coma (`;`), cabeceras en español y cabecera BOM UTF-8 (`\xEF\xBB\xBF`) para compatibilidad nativa e instantánea con Microsoft Excel.

---

## 15. Presupuestos Selectivos, Alta/Baja Automática de Stock y Envíos Bancarios

### 15.1 Extensiones en `VentaController` (Presupuestos y Stock Faltante)
- **`create(Request $request)`:**
  - Acepta `presupuesto_id` y parámetro opcional `sel[venta_item_id]=cantidad` para cargar en el POS únicamente los artículos y cantidades pendientes seleccionados del presupuesto.
  - Respeta los precios congelados del presupuesto (con `descuento_porcentaje` individual si `descuento == 0`, o consolidando `precioNetoPresupuestadoItem()` en `precio_unitario` si existió descuento general) e inyecta `stock` y `controla_stock` vigentes de la sucursal activa.
- **`store(Request $request)`:**
  - **`PRESUPUESTO`:** no requiere caja abierta, no aplica descuentos de medio de pago (`medio_pago = 'presupuesto'`, `pagos = []`), no descuenta stock ni suma a KPIs de facturación del día/mes.
  - **`id_presupuesto_origen` + `items.*.id_presupuesto_item`:** vincula bidireccionalmente la factura emitida con el presupuesto en `datos_fiscales['facturas_presupuesto']` y `datos_fiscales['presupuesto_origen']`.
  - **`auto_ajustar_stock` (boolean):** cuando el operador confirma la revisión consolidada de faltantes al presionar Facturar, `store()` ejecuta atómicamente dentro de la misma `DB::transaction` el movimiento de alta por faltante (`ProductoMovimiento` tipo `'correccion'`, `+faltante`) seguido inmediatamente de la baja por venta/remito (`-cantidad`), dejando stock final `0`. Sin esta bandera explícita, continúa rechazando con HTTP `422`.
- **`anular(Request $request, Venta $venta)`:**
  - Si la factura anulada posee `datos_fiscales['presupuesto_origen']['id']`, marca su entrada en `facturas_presupuesto` como `anulada => true`, liberando automáticamente las cantidades para volver a facturarse desde el presupuesto.

### 15.2 Módulo Envíos y Devoluciones Bancarias (`DebitoBancarioController` + `DebitoBancarioService`)

| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/bancos/envios` | `bancos.envios.index` | `DebitoBancarioController@index` | `auth` | Listado mensual histórico de envíos y devoluciones (BTF / Chubut) |
| POST | `/bancos/envios/generar` | `bancos.envios.generar` | `DebitoBancarioController@generar` | `auth` | Genera lote mensual (BTF agrupado por cliente o BCH por crédito) |
| GET | `/bancos/envios/{envio}` | `bancos.envios.show` | `DebitoBancarioController@show` | `auth` | Detalle del envío, banner de confirmación segura, prioridades BCH, omitidos, filtros e imputación |
| POST | `/bancos/envios/{envio}/confirmar` | `bancos.envios.confirmar` | `DebitoBancarioController@confirmar` | `auth` | Transiciona `borrador` → `enviado`, marca `cuotas` como «Enviado al cobro» y bloquea duplicados si existe otro envío pendiente del mismo banco |
| DELETE | `/bancos/envios/{envio}` | `bancos.envios.destroy` | `DebitoBancarioController@destroy` | `auth` | Elimina un borrador o envío vacío sin afectar cuotas |
| GET | `/bancos/envios/{envio}/archivo-bancario` | `bancos.envios.archivo-bancario` | `DebitoBancarioController@exportarBancario` | `auth` | Descarga el archivo oficial listo para banco: **BTF `.prn` 132 chars ANSI CR+LF** (DBE v2.51) o **BCH `.txt` 250 chars V2** con trailer `T` |
| GET | `/bancos/envios/{envio}/nota-presentacion` | `bancos.envios.nota-presentacion` | `DebitoBancarioController@notaPresentacion` | `auth` | Vista imprimible de Nota de Presentación con composición de prioridades y totales |
| GET | `/bancos/envios/{envio}/exportar` | `bancos.envios.exportar` | `DebitoBancarioController@exportarCsv` | `auth` | Exporta CSV de auditoría del envío (incluye prioridad, mora bonificada y saldo a favor) |
| POST | `/bancos/envios/{envio}/importar-devolucion` | `bancos.envios.importar-devolucion` | `DebitoBancarioController@importarDevolucion` | `auth` | Auto-detecta e importa **BTF `OUTDBE-*` (132 chars)**, **BCH `.rendi` (250 chars)** o **CSV**; bloqueado en estado `borrador` |
| POST | `/bancos/envios/{envio}/items/{item}/resultado` | `bancos.envios.item.resultado` | `DebitoBancarioController@imputarItem` | `auth` | Imputa cobrado/rechazado, bonifica mora post-corte automáticamente y acredita doble cobro a `saldo_a_favor` |
| DELETE | `/bancos/envios/{envio}/items/{item}` | `bancos.envios.item.destroy` | `DebitoBancarioController@destroyItem` | `auth` | Quita un ítem de un borrador o limpia registros erróneos sin modificar pagos ya asentados en cuotas |

- **Regla Condonación Automática de Mora Post-Corte (Cierre de Lote Día 20):** al imputar `cobrado` sobre una cuota cuyo `intereses > intereses_al_enviar` (porque cerró el lote después del envío), `DebitoBancarioService::imputarDevolucionItem()` bonifica automáticamente `moraPostEnvio` restándola de `cuotas.intereses`, registra `mora_condonada` en el ítem y deja la cuota saldada en `$0,00` (con novedad en `cliente_novedades`). En `rechazado`, la mora permanece intacta.
- **Visibilidad en Estado de Cuenta y Crédito (`DebitoBancarioService::obtenerEnviadosAlCobroCliente()`):** `ClienteController::estadoCuenta()` y `CreditoController::show()` consultan únicamente ítems `pendiente` pertenecientes a envíos **confirmados** (`estado IN ('enviado','parcial')`, excluyendo borradores) para señalar los créditos y cuotas actualmente enviados al cobro bancario.
- **Regla Doble Cobro → Dinero en Cuenta:** al imputar `cobrado` sobre cuotas cuyo `saldo_actual <= 0` (ya cobradas en sucursal), `DebitoBancarioService::imputarDevolucionItem()` acredita el importe en `clientes.saldo_a_favor` (`resultado = 'doble_cobro_favor'`) y registra novedad en el legajo.
- **Cobro con Dinero en Cuenta:** `ReciboController::store()` / `anular()` y `ClienteController::cobrarCuentaCorriente()` soportan `medio_pago = 'saldo_a_favor'` con bloqueo pesimista `lockForUpdate()` y restitución automática al anular el recibo.
- **Comandos Artisan portables:**
  - `app:export-san-martin-mdb` (`--ventas-desde=2026-11-01`, `--pagos-desde=2026-01-01`, `--solo-atrasados`, `--output=...`) y `app:apply-san-martin-sync` (`[file]`, `--sections=all` → `productos,stock,clientes,creditos,ventas,pagos`, `--dry-run`): migración quirúrgica idempotente exclusiva para **Ushuaia - San Martín (`US`)** sin afectar Antártida (`UA`), Trelew (`TW`) ni Interior (`IN`). Incluye catálogo/stock San Martín, clientes con saldo exacto de Cuenta Corriente y adicionales, lotes TDF + créditos y cuotas considerando **`RESTA + cuotas_atrasadas` (`CUOTA_ATRASADA`/`ATRASADO` de `MOVIMIENTO_CREDITOS`)** con protección automática contra sobreescritura de cobros/envíos registrados en Laravel post-migración (`recibo_detalles` activos, `id_medio_pago`/`referencia_pago`, o `fecha_cobro`/`fecha_ultimo_envio >= 2026-12-08`), ventas recientes con `venta_items` vinculadas por `id_operacion`, y cobros de Cuenta Corriente (`COBRO CTACTE` → `recibos` + `recibo_detalles`) sin alterar `clientes.saldo`. Incluye el paquete compacto `database/data/ushuaia_atrasados_sync.json.gz` (40 KB) para recuperar en producción las cuotas atrasadas impagas de Ushuaia.
  - `app:export-btf-devoluciones` y `app:import-btf-devoluciones` (importación idempotente de devoluciones BTF 2026 desde `db.mdb`).
  - `app:export-chubut-sync` (`--source=lamarina`, `--output=storage/app/chubut_sync.json.gz`, `--creditos-desde=2025-01-01`, `--rendis-desde=2026-01-01`) y `app:apply-chubut-sync` (`--file=storage/app/chubut_sync.json.gz`, `--sections=all`, `--dry-run`): sincronización quirúrgica idempotente exclusiva para **Chubut (`TW` Trelew + `IN` Interior)** que actualiza presentaciones (`#107`), localidades, clientes con `estado_banco`/`fecha_estado_banco`, autorizados, créditos (`T`/`I`/`RE`/`DE` corrigiendo `id_presentacion`), cuotas (recuperando cuotas faltantes de `RE`/`DE` y actualizando saldos/intereses/cobros), recibos, novedades, devoluciones BCH 2026 (`rendis` → `envios_bancarios`) y correlativos sin alterar Ushuaia (`US`/`UA`).
  - `app:descontar-antartida-de-san-martin` (`--desde=2026-12-03`, `--dry-run`, `--csv=...`, `--force`, `--permitir-negativo`): calcula por cada producto con `controla_stock = 1` el total consumido desde San Martín (`StockActual(UA) + Vendido(UA >= desde) - DevueltoNC(UA >= desde)`), lo descuenta exclusivamente de `productos_stock` de **San Martín (`US`)** (topeado en 0 salvo `--permitir-negativo`), registra auditoría `traslado_salida` (`US → UA`, comprobante `SYNC-UA-TO-US-YYYYMMDD`) en `productos_movimientos` y bloquea re-ejecuciones accidentales sin `--force`.
  - `app:descontar-ventas-antartida` (`--desde=2026-12-03`, `--dry-run`, `--devolver-duplicado-us`, `--csv=...`, `--force`): rebaja del stock actual de **Antártida (`UA`)** las ventas netas (`max(0, Vendido(UA) - DevueltoNC(UA))`, topeado en 0) con auditoría `correccion` (`SYNC-VENTAS-UA-YYYYMMDD`) y opción `--devolver-duplicado-us` para restituir a San Martín (`US`, `FIX-DUP-UA-US-YYYYMMDD`) el excedente si `SYNC-UA-TO-US` había contado tanto el stock cargado en UA como la venta.

---

## 16. Separación de Crédito Personal y Cuenta Corriente (Cobro Flexible y Reversión Segura)

### 16.1 `ClienteController::estadoCuenta()` y `cobrarCuentaCorriente()`
- **`estadoCuenta(Cliente $cliente)`:**
  - Expone `$mediosPagoCobro` con **todos** los medios de pago activos excepto `cuenta_corriente` (**incluyendo `credito_personal`** y `saldo_a_favor`).
  - Pasa a la vista `$presentacionActiva`, `$tasaInteresCredito`, `$primeraSinInteres` y `$estadoCrediticio` para simular en tiempo real cuotas e interés al financiar la Cuenta Corriente con Crédito Personal.
- **`cobrarCuentaCorriente(Request $request, Cliente $cliente)` (`POST /clientes/{cliente}/ctacte/cobrar`):**
  - Rechaza intentar pagar Cuenta Corriente con `cuenta_corriente`.
  - **Soporta 1 o múltiples medios de pago combinados (`pagos[][medio_pago, monto, numero_cupon]` o el formato simple `importe` + `medio_pago`)** en un único `Recibo` (por ej. Saldo a Favor + Tarjeta Débito + Efectivo, varias tarjetas distintas, o Saldo a Favor + Crédito Personal), generando un `ReciboDetalle` por cada medio aplicado y asentando en `CajaMovimiento` únicamente la porción en efectivo.
  - **Compensación automática bidireccional Cta. Cte. ↔ Saldo a Favor (`Cliente::cargarCuentaCorrienteConCompensacion()` / `acreditarConCompensacionCtaCte()`):** al facturar una compra en Cuenta Corriente (`VentaController::store()`, `registrarCambioDirecto()`, `cambiarMedioPago()`), cualquier `saldo_a_favor` existente se compensa automáticamente contra el cargo (guardando `datos_fiscales.saldo_a_favor_compensado_ctacte` para reversión exacta al anular o cambiar medio de pago); a la inversa, toda acreditación por devolución/cambio descuenta primero deuda abierta de Cuenta Corriente y deja solo el excedente en `saldo_a_favor`. `Cliente::calcularResumenCuotas()` expone `deuda_ctacte_neta` (`max(0, deuda_ctacte - saldo_a_favor)`) y el Estado de Cuenta muestra el saldo neto + botón rápido **`⚖️ Aplicar $X a Favor`**.
  - **Pago con `credito_personal` (`tipo_base = 'credito'`):** puede financiar el total o el remanente tras descontar Saldo a Favor / otros medios; valida lote abierto, salud crediticia (`estadoCrediticio(0)` + `autorizado_vendedor`), crea `Credito` + `Cuota`s sin refacturar y devuelve flash `pagare_ctacte_url` + `recibo_ctacte_url`.

### 16.2 `ReciboController::anular()` — Reversión Exacta de Cobros Combinados y Crédito Personal de Cuenta Corriente
- Al anular un recibo que contiene un detalle con `id_credito !== null && id_cuota === null`:
  - Verifica si el `Credito` generado ya tiene alguna cuota con `entrego > 0`; si es así, aborta la transacción con mensaje claro exigiendo anular primero esos pagos.
  - En caso contrario, desvincula `id_credito = null` en el detalle, elimina sus cuotas y el `Credito`, registra novedad en `cliente_novedades`, y deja que el flujo estándar de anulación de Cta. Cte. restituya exactamente `clientes.saldo`.
- En cobros combinados de Cuenta Corriente que incluyeron **Dinero en Cuenta (Saldo a Favor)** junto a tarjetas/efectivo, reintegra a `saldo_a_favor` **únicamente** la suma de los renglones abonados con Dinero en Cuenta y restituye a `clientes.saldo` todos los renglones imputados a deuda de Cuenta Corriente.

### 16.3 `VentaController::cambiarMedioPago()` y `MedioPagoController`
- **`VentaController::cambiarMedioPago()`:** soporta conmutar facturas completadas hacia y desde `cuenta_corriente` (`tipo_base = 'ctacte'`), exigiendo cliente registrado, evitando doble conteo de deuda propia al convertir Cta. Cte. → Crédito Personal, revirtiendo `clientes.saldo` si la factura era Cta. Cte. y cargándolo si pasa a Cta. Cte.
- **`MedioPagoController` (`store` / `update`):** acepta los valores de `tipo_base` `ctacte` y `saldo_favor` además de `credito`, `efectivo`, `tarjeta`, `banco`, etc.

---

## 17. Monitor y Servicio de Impresión Unificado (`/sistema/impresion` + API Local Go `:8585/:8586`)

### 17.1 Ruta en Laravel
| Método | URI | Name | Destino | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/sistema/impresion` | `sistema.impresion.index` | `SistemaImpresionController@index` | `auth` | Panel por puesto para elegir Servicio Propio (Monitor) vs Windows por tipo de comprobante, ver disponibilidad, asignar impresoras y descargar el paquete del Monitor |
| GET | `/sistema/impresion/descargar-monitor` | `sistema.impresion.descargar-monitor` | `SistemaImpresionController@descargarMonitor` | `auth` | Empaqueta y descarga en 1 clic `LaMarina-PrintMonitor-Windows.zip` (binario universal Win 7/8/10/11 32/64 bits Go 1.20.14 `GOARCH=386` + Win32 `EnumPrintersW`: `LaMarina-PrintMonitor.exe`, `INICIAR_MONITOR.bat`, `ABRIR_VENTANA_MONITOR.bat`, `config.json`, `README.md`, `LEEME_INSTALACION.txt`) |

### 17.2 Endpoints del Servicio Local (`puente-impresion/`, Go `127.0.0.1:8585` / `:8586`)
| Método | Ruta | Descripción |
|---|---|---|
| GET | `/` / `/monitor` | Interfaz gráfica embebida del Monitor (4 canales + fichas + consola SSE en vivo) |
| GET/POST | `/status`, `/test`, `/proximo-numero`, `/siguiente-numero`, `/cancelar`, `/cierre-z`, `/imprimir`, `/imprimir/fiscal` | Endpoints Hasar 2G retrocompatibles 100% con log en consola en vivo; **v2.8** soporta explícitamente `accion = "nota_credito"` (mapeo blindado a `TiqueNotaCreditoA/B/C` + comando previo obligatorio `<CargarDocumentoAsociado>`), omite ítems bonificados 100% (`PrecioUnitario <= 0`) y soporta 4 decimales en `PrecioUnitario`. Desde Laravel, `VentaController::buildHasarPayload()` es la única fuente de verdad (usada por `store`, `cambioDirecto` y `hasarPayload`), garantizando que descuentos por ítem (2x1 / 100% / parciales), descuentos globales y recargos sumen exactamente `$venta->total` al centavo |
| POST | `/imprimir/etiqueta` | Genera EPL2 (TLP 2844 / GC420t) o ZPL II y envía RAW a Windows (`winspool.drv`) o TCP IP |
| POST | `/imprimir/ticket` | Genera ESC/POS (58/80mm con QR y corte) o PDF silencioso hacia Comandera Windows / IP |
| POST | `/imprimir/documento` | Convierte HTML/URL a PDF (Edge/Chrome headless) e imprime silenciosamente en la impresora Windows exacta (`Windows.Data.Pdf` + `PrintDocument` o `SumatraPDF`) o TCP IP |
| GET | `/api/estado`, `/api/impresoras` | Estado de los 4 canales y catálogo de impresoras de Windows con disponibilidad real |
| GET/POST | `/api/config` | Lee o guarda `config.json` (por canal o completo) |
| POST | `/api/impresora/propiedades` | Abre Propiedades (`/p`) o Preferencias (`/e`) nativas de Windows (`rundll32 printui.dll`) |
| POST | `/api/prueba` | Envía prueba real al canal seleccionado (`fiscal`, `etiquetas`, `comandera`, `documentos`) |
| GET/POST | `/api/logs`, `/api/logs/stream`, `/api/logs/clear` | Historial circular (500 eventos) y streaming SSE en tiempo real para la consola del Monitor |

- **Validación previa de disponibilidad (`validarCanalParaImprimir` / `verificarCanalFiscalDisponible`):** antes de imprimir en cualquier canal, el Monitor verifica si el canal está en `modo_conexion = "ninguna"` (`Sin impresora`), si la impresora de Windows no existe o está `Offline`/con error, o si la IP no responde. En cualquiera de esos casos responde **HTTP `503 Service Unavailable`** con `{ exito: false, disponible: false, codigo: "SIN_IMPRESORA" | "IMPRESORA_NO_EXISTE" | "IMPRESORA_NO_DISPONIBLE", canal, mensaje }` y lo registra en la consola en vivo; `print-monitor-client.js` muestra el motivo exacto al usuario y ofrece fallback opcional a Windows.

### 17.3 Módulo Móvil Independiente de Escáner y Traslados (`/movil/traslados`)
| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/movil/traslados` | `movil.traslados.index` | `MovilTrasladoController@index` | `auth` | Interfaz standalone mobile-first con escáner de cámara trasera (`html5-qrcode.min.js` local) y predeterminados `US` → `UA` |
| GET | `/movil/traslados/buscar` | `movil.traslados.buscar` | `MovilTrasladoController@buscar` | `auth` | Búsqueda JSON por código de barras/SKU/descripción devolviendo stock actual en Origen y Destino |
| POST | `/movil/traslados/aprobar` | `movil.traslados.aprobar` | `MovilTrasladoController@aprobar` | `auth` | Aprueba atómicamente 1 prenda o lote (`modo = traslado` o `solo_ingreso`) con comprobante `MOV-YYYYMMDD-HHMMSS` |
| POST | `/movil/traslados/deshacer` | `movil.traslados.deshacer` | `MovilTrasladoController@deshacer` | `auth` | Reversión compensatoria (`REV-MOV-...`) de un traslado móvil del día, restaurando origen y destino |

### 17.4 Regla Provisoria de Respaldo de Stock Antártida → San Martín (`StockFallbackService`)
| Método | URI | Name | Destino | Middleware | Descripción |
|---|---|---|---|---|---|
| POST | `/sistema/stock-fallback/toggle` | `sistema.stock-fallback.toggle` | Closure (`routes/web.php`) | `auth` (`admin`/`superuser`) | Activa o desactiva en 1 clic `storage/app/stock_fallback_settings.json` (`antartida_descuenta_san_martin`, por defecto `true`) |

- **Comportamiento en POS (`VentaController@buscarProducto`, `store`, `registrarCambioDirecto`, `anular`):** cuando la sucursal operante es **Antártida (`UA`)** y la regla está activa, si el stock local de `UA` es insuficiente (`< cantidad`), `StockFallbackService::cubrirFaltanteDesdeRespaldo()` descuenta automáticamente el faltante disponible de **San Martín (`US`)** registrando `traslado_salida` (`US`) + `traslado_entrada` (`UA`) vinculados a la `Venta`, antes de aplicar la baja `venta` en `UA`. En `anular()`, `revertirRespaldoEnAnulacion()` restituye esa porción directamente a San Martín (`US`). En el buscador del POS y carrito se expone `stock_respaldo` (`📦 San Martín: X`) para no interrumpir la venta con alertas de faltante mientras San Martín cubra el artículo.

### 17.5 Impresión Instantánea de Etiquetas en Carga y Detalle de Remitos (`Remitos` + `ProductoController`)
- **`ProductoController@imprimirEtiqueta` (`GET /productos/{producto}/etiqueta`):** acepta el parámetro opcional `?precio=` para prevalecer el precio de venta recién editado en un remito antes de guardarlo (además de `cantidad`, `sucursal_id`, `es_alta`, `motivo`).
- **`resources/views/proveedores/remitos/create.blade.php` (`/remitos/nuevo`):** integra `print-monitor-client.js` con impresión por renglón (`🏷️ (N)` directo a Zebra o en `window.openAppModal` en modo Windows/fallback), control de ya impresas (`✓ (N)`) y diferencias al subir cantidades (`🏷️ +dif`), impresión en lote completo (`🏷️ Imprimir Etiquetas (X)`) o solo pendientes (`🏷️ Pendientes (Y)`), y campo `Cantidad a Ingresar` + checkbox persistente (`localStorage`) en **Alta Rápida de Artículo** para disparar las etiquetas al instante de crear la prenda.
- **`resources/views/proveedores/remitos/show.blade.php` (`/remitos/{remito}`):** agrega botón de lote completo en cabecera (`🏷️ Imprimir Etiquetas (X)`), botones por renglón (`🏷️ (N)` + vista previa en modal) e impresión por renglón en el modal de entrega complementaria (corrigiendo también el filtro `proveedor_id` en el buscador de dicho modal).

### 17.6 Hub Unificado de Tablas Auxiliares (ABM en `/sistema`) y Selector de Proveedores por Letra
| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/sistema/estados-banco` | `sistema.estados-banco.index` | `EstadoBancoController@index` | `auth` | Listado, búsqueda y formulario ABM de códigos bancarios (`estados_banco`) |
| POST | `/sistema/estados-banco` | `sistema.estados-banco.store` | `EstadoBancoController@store` | `auth` | Alta de código bancario (normalizado a mayúsculas, único) |
| PUT | `/sistema/estados-banco/{estadoBanco}` | `sistema.estados-banco.update` | `EstadoBancoController@update` | `auth` | Modificación de código/descripción bancaria |
| DELETE | `/sistema/estados-banco/{estadoBanco}` | `sistema.estados-banco.destroy` | `EstadoBancoController@destroy` | `auth` | Baja de código bancario |
| GET | `/sistema/condiciones-iva` | `sistema.condiciones-iva.index` | `CondicionIvaController@index` | `auth` | Listado, búsqueda y formulario ABM de condiciones fiscales (`condiciones_iva`) |
| POST | `/sistema/condiciones-iva` | `sistema.condiciones-iva.store` | `CondicionIvaController@store` | `auth` | Alta de condición de IVA (única) |
| PUT | `/sistema/condiciones-iva/{condicionIva}` | `sistema.condiciones-iva.update` | `CondicionIvaController@update` | `auth` | Modificación de condición de IVA |
| DELETE | `/sistema/condiciones-iva/{condicionIva}` | `sistema.condiciones-iva.destroy` | `CondicionIvaController@destroy` | `auth` | Baja de condición de IVA (bloqueada si tiene proveedores asociados) |

- **Reorganización de `resources/views/sistema/index.blade.php`:** agrupa en el bloque superior **Tablas Auxiliares y Catálogos del Sistema (ABM)** el acceso directo a Categorías y Subcategorías (`/categorias`), Medios de Pago (`/sistema/medios-pago`), Estados Bancarios (`/sistema/estados-banco`), Condiciones de IVA (`/sistema/condiciones-iva`), Localidades/Provincias (`/sistema/ubicaciones`), Sucursales (`/sistema/sucursales`), Puntos de Venta (`/sistema/puntos-venta`) y Proveedores (`/proveedores`), manteniendo debajo el bloque **Operación, Seguridad, Impresión y Bancos**.
- **Buscador Rápido de Proveedores por Letra/Nombre (`productos/create.blade.php`, `productos/form.blade.php`, `proveedores/remitos/create.blade.php`):** reemplaza el `<select>` nativo `[legajo] nombre` por un combobox reactivo en Alpine.js que ordena alfabéticamente por nombre, prioriza coincidencias por letra inicial/palabra del nombre (insensible a acentos) y también busca por código/legajo, muestra el nombre primero y el badge `[legajo]` a la derecha, soporta `↑`/`↓`/`Enter`/`Esc` y se sincroniza automáticamente con el alta rápida `+ Nuevo Proveedor`. Además, los filtros desplegables de `productos/index.blade.php` y `proveedores/remitos/index.blade.php` ahora muestran `Nombre [legajo]` para búsqueda inmediata por teclado.

### 17.7 Comentarios ABM, Listado de Devoluciones Bancarias, Sidebar en Estado de Cuenta e Informe Excel de Clientes
| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/sistema/comentarios-clientes` | `sistema.comentarios-clientes.index` | `ClienteComentarioController@index` | `auth` | Listado paginado ABM de comentarios/novedades de clientes con filtros por búsqueda, jurisdicción (Chubut/TDF), sucursal y fechas |
| POST | `/sistema/comentarios-clientes` | `sistema.comentarios-clientes.store` | `ClienteComentarioController@store` | `auth` | Alta de comentario para un cliente (soporta `redirect_back=1` desde Estado de Cuenta) |
| PUT | `/sistema/comentarios-clientes/{comentario}` | `sistema.comentarios-clientes.update` | `ClienteComentarioController@update` | `auth` | Edición de texto y fecha de comentario |
| DELETE | `/sistema/comentarios-clientes/{comentario}` | `sistema.comentarios-clientes.destroy` | `ClienteComentarioController@destroy` | `auth` | Baja de comentario |
| GET | `/sistema/devoluciones-banco` | `sistema.devoluciones-banco.index` | `DevolucionBancoListadoController@index` | `auth` | Listado histórico de devoluciones BTF (TDF) y BCH (Chubut) con cliente, fecha, código/resultado, monto, KPIs y `?export=csv` |
| GET | `/sistema/informe-clientes` | `sistema.informe-clientes.index` | `InformeClientesController@index` | `auth` | Selector Chubut / TDF / Todos y vista previa de las 17 columnas cortas (≤ 10 chars) |
| GET | `/sistema/informe-clientes/exportar` | `sistema.informe-clientes.exportar` | `InformeClientesController@exportar` | `auth` | Descarga Excel nativo `.xlsx` (`App\Services\SimpleXlsxWriter`) o `.csv`, 1 fila por cliente, 5 consultas agregadas sin N+1, comentarios unificados (`dd/mm/YYYY: texto`) en 1 celda |

- **Panel lateral en `clientes/estado-cuenta.blade.php` (`ClienteController@estadoCuenta`):** agrega columna derecha fija (`xl:col-span-3`) con tarjeta **🏦 Último Estado del Banco** (código oficial, descripción de `estados_banco`, fecha, último débito `ACE`/`099`, medio de cobranza y CBU/cuenta) y tarjeta **💬 Comentarios** con formulario inline de alta, edición y baja.

### 17.8 Consulta Pública Rápida de Estado de Cuenta por DNI (`/consulta`)
| Método | URI | Name | Controlador@Método | Middleware | Descripción |
|---|---|---|---|---|---|
| GET | `/consulta` | `consulta.publica.index` | `ConsultaPublicaController@index` | Público (`web`) | Formulario limpio de consulta rápida por DNI sin inicio de sesión |
| POST | `/consulta` | `consulta.publica.buscar` | `ConsultaPublicaController@buscar` | Público (`web`, `throttle:20,1`) | Consulta de solo lectura por DNI exacto devolviendo nombre, 4 cuadros (`TOTAL DEUDA`, `ATRASADO`, `INTERESES`, `A PAGAR`), `LÍMITE`/`DISPONIBLE`, proyección `MES 1`..`MES 4`, últimos informes del banco (última fecha) y formulario de mail |
| POST | `/consulta/enviar-mail` | `consulta.publica.enviar-mail` | `ConsultaPublicaController@enviarMail` | Público (`web`, `throttle:6,1`) | Envía el resumen HTML (`emails/consulta-estado-cuenta`) al mail registrado o modificado por el usuario, usando `MailConfigService` + firma HMAC (15 min) + rate limit anti-spam (3/5 min IP y 3/10 min DNI) |

- **Endurecimiento de seguridad (`ConsultaPublicaController`):** búsqueda exclusivamente vía `POST` + `@csrf`, rate limiting doble, honeypot anti-bots, validación estricta solo dígitos (`/^\d{6,11}$/`), consultas 100% parametrizadas con coincidencia exacta (`=`), minimización de datos (nunca expone CBU, cuenta, domicilio, teléfono ni comentarios), y cabeceras HTTP estrictas (`Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'`, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Cache-Control: no-store`, `X-Robots-Tag: noindex, nofollow, noarchive`).

### 17.9 Auto-Impresión Post-Venta en Monitor y Preservación de Filtros en Stock
- **Auto-impresión POS (`public/js/print-monitor-client.js` + `ventas/create.blade.php`):** `LaMarinaPrint.imprimirDesdeUrl()` renderiza silenciosamente en iframe oculto (`embed=1`), espera Tailwind/QR y envía al Monitor. `autoImprimirPostVentaMonitor()` despacha automáticamente la Factura (Hasar 2G o Láser/Comandera) y el Pagaré de Crédito Personal en orden secuencial, respetando `/sistema/impresion`.
- **Edición en grupo sin perder búsqueda (`ProductoController`):** `index()` guarda `session('productos_index_url')`, `edit()` recibe `?return_to=` validado contra open-redirect (`resolveListadoReturnUrl`), `update()` retorna por defecto (`post_guardar=listado`) al mismo listado filtrado resaltando `session('producto_editado_id')` con badge `✓ Editado`.
- **Precio único en etiquetas:** `imprimirEtiqueta()` e `imprimirEtiquetasLote()` priorizan siempre `productos.precio_venta` (respetando `?precio=` de remitos).
