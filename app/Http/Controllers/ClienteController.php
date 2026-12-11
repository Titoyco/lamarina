<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Sucursal;
use App\Models\Localidad;
use App\Models\Provincia;
use App\Models\EstadoBanco;
use App\Services\BcraService;
use Illuminate\Http\Request;

class ClienteController extends Controller
{
    /**
     * Default de `clientes.tipo_haber` (esquema: BIGINT NOT NULL DEFAULT 1).
     * Si el operador deja el campo en blanco se aplica este valor en lugar de fallar.
     */
    private const TIPO_HABER_POR_DEFECTO = 1;

    public function index(Request $request)
    {
        $query = Cliente::with(['localidad.provincia', 'sucursal', 'autorizados', 'titulares']);

        // 1. Buscador por texto
        if ($request->filled('search')) {
            $palabras = array_filter(explode(' ', trim($request->search)));

            $query->where(function ($q) use ($palabras) {
                $q->where(function ($qTitular) use ($palabras) {
                    foreach ($palabras as $palabra) {
                        $qTitular->where(function ($subQ) use ($palabra) {
                            $subQ->where('nombre', 'LIKE', "%{$palabra}%")
                                ->orWhere('dni', 'LIKE', "%{$palabra}%")
                                ->orWhere('cuit', 'LIKE', "%{$palabra}%")
                                ->orWhere('nro_cuenta', 'LIKE', "%{$palabra}%")
                                ->orWhere('cbu', 'LIKE', "%{$palabra}%");
                        });
                    }
                })
                ->orWhereHas('autorizados', function ($qAutorizado) use ($palabras) {
                    foreach ($palabras as $palabra) {
                        $qAutorizado->where(function ($subQ) use ($palabra) {
                            $subQ->where('nombre', 'LIKE', "%{$palabra}%")
                                ->orWhere('dni', 'LIKE', "%{$palabra}%")
                                ->orWhere('cuit', 'LIKE', "%{$palabra}%");
                        });
                    }
                });
            });
        }

        // 2. Filtros secundarios
        if ($request->filled('id_sucursal')) {
            $query->where('id_sucursal', $request->id_sucursal);
        }

        if ($request->filled('id_localidad')) {
            $query->where('id_localidad', $request->id_localidad);
        }

        if ($request->filled('id_provincia')) {
            $query->whereHas('localidad', function ($q) use ($request) {
                $q->where('id_provincia', $request->id_provincia);
            });
        }

        if ($request->filled('suspendido') && $request->suspendido !== 'todos') {
            $query->where('suspendido', $request->suspendido);
        }

        // Filtro por la nueva columna estado_banco
        if ($request->filled('estado_banco')) {
            $query->where('estado_banco', $request->estado_banco);
        }
        
        // Saldo > 0
        if ($request->boolean('has_saldo')) {
            $query->where('saldo', '>', 0);
        }

        // Ordenamiento interactivo (Click-to-Sort conforme a .agents/rules/table_sorting.md)
        $sortableColumns = [
            'dni'        => 'clientes.dni',
            'nro_cuenta' => 'clientes.nro_cuenta',
            'nombre'     => 'clientes.nombre',
            'sucursal'   => 'sucursal',
            'localidad'  => 'localidad',
            'saldo'      => 'clientes.saldo',
        ];

        $sort = $request->get('sort', 'nombre');
        $direction = strtolower($request->get('direction', 'asc'));

        if (!array_key_exists($sort, $sortableColumns)) {
            $sort = 'nombre';
        }
        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        if ($sort === 'sucursal') {
            $query->leftJoin('sucursales', 'clientes.id_sucursal', '=', 'sucursales.id')
                ->select('clientes.*')
                ->orderBy('sucursales.nombre', $direction);
        } elseif ($sort === 'localidad') {
            $query->leftJoin('localidades', 'clientes.id_localidad', '=', 'localidades.id')
                ->select('clientes.*')
                ->orderBy('localidades.nombre', $direction);
        } else {
            $query->orderBy($sortableColumns[$sort], $direction);
        }

        if ($sort !== 'id') {
            $query->orderBy('clientes.id', 'desc');
        }

        // Exportación a Excel / CSV con todos los filtros aplicados
        if ($request->get('export') === 'excel' || $request->get('export') === 'csv') {
            $exportQuery = clone $query;
            $filename = 'clientes_' . date('Ymd_His') . '.csv';

            return response()->streamDownload(function () use ($exportQuery) {
                $handle = fopen('php://output', 'w');
                fputs($handle, "\xEF\xBB\xBF"); // BOM UTF-8

                fputcsv($handle, [
                    'DNI',
                    'CUIT',
                    'Nro Cuenta',
                    'Cliente',
                    'Sucursal',
                    'Localidad',
                    'Provincia',
                    'Direccion',
                    'Telefono',
                    'Email',
                    'Saldo Actual',
                    'Limite Credito',
                    'Estado',
                ], ';');

                $exportQuery->chunk(1000, function ($chunk) use ($handle) {
                    foreach ($chunk as $c) {
                        fputcsv($handle, [
                            $c->dni,
                            $c->cuit ?? '-',
                            $c->nro_cuenta ?? '-',
                            $c->nombre,
                            $c->sucursal?->nombre ?? '-',
                            $c->localidad?->nombre ?? '-',
                            $c->localidad?->provincia?->nombre ?? '-',
                            $c->direccion ?? '-',
                            $c->telefono ?? '-',
                            $c->email ?? '-',
                            number_format((float)$c->saldo, 2, ',', ''),
                            number_format((float)($c->limite ?? 0), 2, ',', ''),
                            $c->suspendido ? 'Suspendido' : 'Activo',
                        ], ';');
                    }
                });

                fclose($handle);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        $clientes = $query->paginate(15)->withQueryString();

        // Cálculo masivo (1 sola consulta) de "A Pagar Este Mes" y estado de Mora para los clientes de la página actual
        $resumenClientes = [];
        $pageClienteIds = $clientes->pluck('id')->all();
        if (!empty($pageClienteIds)) {
            $loteActivoPorProv = [
                1 => \App\Models\Presentacion::getNumeroActivaParaProvincia(1),
                2 => \App\Models\Presentacion::getNumeroActivaParaProvincia(2),
            ];

            foreach ($clientes as $cli) {
                $deudaCtaCte = ((float) ($cli->saldo ?? 0) < 0) ? round(abs((float) $cli->saldo), 2) : 0.0;
                $resumenClientes[$cli->id] = [
                    'atrasado'     => 0.0,
                    'este_mes'     => 0.0,
                    'deuda_ctacte' => $deudaCtaCte,
                    'a_pagar'      => $deudaCtaCte,
                    'tiene_mora'   => false,
                ];
            }

            $cuotasPage = \Illuminate\Support\Facades\DB::table('cuotas as q')
                ->join('creditos as cr', 'q.id_credito', '=', 'cr.id')
                ->leftJoin('presentaciones as p', 'cr.id_presentacion', '=', 'p.id')
                ->whereIn('cr.id_cliente', $pageClienteIds)
                ->whereNull('cr.fecha_cancelacion')
                ->whereNull('q.fecha_cobro')
                ->where('q.saldo_actual', '>', 0)
                ->get([
                    'cr.id_cliente',
                    'cr.id_sucursal',
                    'q.num_cuota',
                    'q.saldo_actual',
                    'q.intereses',
                    'p.numero as pres_numero',
                    'p.id_provincia as pres_prov',
                ]);

            foreach ($cuotasPage as $q) {
                $cid = (int) $q->id_cliente;
                if (!isset($resumenClientes[$cid])) {
                    continue;
                }
                $saldo = round((float) $q->saldo_actual, 2);
                $intereses = round((float) $q->intereses, 2);
                $provId = (int) ($q->pres_prov ?: (in_array((int) $q->id_sucursal, [1, 2], true) ? 2 : 1));
                $loteActivo = (int) ($loteActivoPorProv[$provId] ?? 0);
                $presNum = (int) ($q->pres_numero ?? 0);
                $loteCuota = $presNum > 0 ? ($presNum + (int) $q->num_cuota) : 0;

                if ($intereses > 0) {
                    $resumenClientes[$cid]['tiene_mora'] = true;
                }

                if ($loteActivo > 0 && $loteCuota > 0) {
                    if ($loteCuota < $loteActivo) {
                        $resumenClientes[$cid]['atrasado'] = round($resumenClientes[$cid]['atrasado'] + $saldo, 2);
                        $resumenClientes[$cid]['tiene_mora'] = true;
                    } elseif ($loteCuota === $loteActivo) {
                        $resumenClientes[$cid]['este_mes'] = round($resumenClientes[$cid]['este_mes'] + $saldo, 2);
                    }
                }
            }

            foreach ($resumenClientes as $cid => &$rc) {
                $rc['a_pagar'] = round($rc['atrasado'] + $rc['este_mes'] + $rc['deuda_ctacte'], 2);
            }
            unset($rc);
        }

        $sucursales   = Sucursal::orderBy('nombre')->get();
        $localidades  = Localidad::orderBy('nombre')->get();
        $provincias   = Provincia::orderBy('nombre')->get();
        $estadosBanco = EstadoBanco::orderBy('codigo')->get();

        return view('clientes.index', compact('clientes', 'resumenClientes', 'sucursales', 'localidades', 'provincias', 'estadosBanco', 'sort', 'direction'));
    }

    public function create()
    {
        $sucursales = Sucursal::orderBy('nombre')->get();
        $localidades = Localidad::with('provincia')->orderBy('nombre')->get();
        $provincias = Provincia::with('localidades')->orderBy('nombre')->get();
        return view('clientes.create', compact('sucursales', 'localidades', 'provincias'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'dni' => 'required|unique:clientes,dni|integer',
            'cuit' => 'nullable|string|max:20',
            'nro_cuenta' => 'nullable|string|max:50',
            'nombre' => 'required|string|max:191',
            'id_sucursal' => 'required|exists:sucursales,id',
            'medio_pago_preferido' => 'required|integer|in:0,1',
            
            'cbu' => [
                'required_if:medio_pago_preferido,1',
                'nullable',
                'string',
                'size:22',
                function ($attribute, $value, $fail) {
                    if (!empty($value) && !$this->validarCBU($value)) {
                        $fail('El número de CBU ingresado no es válido (dígito verificador incorrecto).');
                    }
                },
            ],
            
            'tipo_haber' => 'nullable|integer|min:1',
            'limite' => 'required|numeric|min:0',
            'max_cuotas' => 'required|integer|min:1|max:24',
            'direccion' => 'required|string|max:191',
            'id_localidad' => 'required|exists:localidades,id',
            'email' => 'nullable|email|max:191',
            'tel1' => 'required|string|max:50',
            'tel2' => 'nullable|string|max:50',
            
            // Familiar / Referencia
            'familiar' => 'nullable|string|max:191',
            'tipo_familiar' => 'nullable|string|max:50',
            'direccion_familiar' => 'nullable|string|max:191',
            'id_localidad_familiar' => 'nullable|exists:localidades,id',
            'email_familiar' => 'nullable|email|max:191',
            'tel_familiar' => 'nullable|string|max:50',
            
            // Laborales
            'trabajo' => 'nullable|string|max:191',
            'direccion_trabajo' => 'nullable|string|max:191',
            'id_localidad_trabajo' => 'nullable|exists:localidades,id',
            'tel_trabajo' => 'nullable|string|max:50',
            'obs' => 'nullable|string',
        ], [
            'cbu.required_if' => 'El CBU es obligatorio cuando el medio de pago preferido es Débito en CBU.',
            'tipo_haber.integer' => 'El Tipo de Haber debe ser un número entero (ID de la categoría).',
            'tipo_haber.min' => 'El Tipo de Haber debe ser mayor o igual a 1.',
        ]);

        $data = $this->normalizarDatosCliente($validated);

        // Estado de alta: sin suspensión y sin estado bancario.
        $data['suspendido'] = $request->has('suspendido') ? 1 : 0;
        $data['estado_banco'] = null;
        $data['fecha_estado_banco'] = null;

        Cliente::create($data);

        return redirect()->route('clientes.index')
                        ->with('success', 'Cliente creado correctamente.');
    }

    public function update(Request $request, Cliente $cliente)
    {
        // Validamos la información (permitiendo que el DNI sea el mismo del cliente actual)
        $validated = $request->validate([
            'dni' => 'required|integer|unique:clientes,dni,' . $cliente->id,
            'cuit' => 'nullable|string|max:20',
            'nro_cuenta' => 'nullable|string|max:50',
            'nombre' => 'required|string|max:191',
            'id_sucursal' => 'required|exists:sucursales,id',
            'medio_pago_preferido' => 'required|integer|in:0,1',
            
            // --- CBU REQUERIDO SI MEDIO DE PAGO ES 1 (DÉBITO) ---
            'cbu' => [
                'required_if:medio_pago_preferido,1',
                'nullable',
                'string',
                'size:22',
                function ($attribute, $value, $fail) {
                    if (!empty($value) && !$this->validarCBU($value)) {
                        $fail('El número de CBU ingresado no es válido (dígito verificador incorrecto).');
                    }
                },
            ],
            
            'tipo_haber' => 'nullable|integer|min:1',
            'limite' => 'required|numeric|min:0',
            'max_cuotas' => 'required|integer|min:1|max:24',
            'direccion' => 'required|string|max:191',
            'id_localidad' => 'required|exists:localidades,id',
            'email' => 'nullable|email|max:191',
            'tel1' => 'required|string|max:50',
            'tel2' => 'nullable|string|max:50',
            
            // Datos del Familiar / Referencia
            'familiar' => 'nullable|string|max:191',
            'tipo_familiar' => 'nullable|string|max:50',
            'direccion_familiar' => 'nullable|string|max:191',
            'id_localidad_familiar' => 'nullable|exists:localidades,id',
            'email_familiar' => 'nullable|email|max:191',
            'tel_familiar' => 'nullable|string|max:50',
            
            // Datos Laborales
            'trabajo' => 'nullable|string|max:191',
            'direccion_trabajo' => 'nullable|string|max:191',
            'id_localidad_trabajo' => 'nullable|exists:localidades,id',
            'tel_trabajo' => 'nullable|string|max:50',
            'obs' => 'nullable|string',
        ], [
            'cbu.required_if' => 'El CBU es obligatorio cuando el medio de pago preferido es Débito en CBU.',
            'tipo_haber.integer' => 'El Tipo de Haber debe ser un número entero (ID de la categoría).',
            'tipo_haber.min' => 'El Tipo de Haber debe ser mayor o igual a 1.',
        ]);

        $data = $this->normalizarDatosCliente($validated);

        // Manejo del checkbox de suspensión (0 o 1 estricto)
        $data['suspendido'] = $request->input('suspendido') == 1 ? 1 : 0;

        // Actualizamos el registro del legajo
        $cliente->update($data);

        // Mantener sincronizada cualquier fila auto-referenciada heredada en cliente_autorizados
        if (array_key_exists('limite', $data)) {
            DB::table('cliente_autorizados')
                ->where('id_titular', $cliente->id)
                ->where('id_autorizado', $cliente->id)
                ->update(['limite_aut' => (float) $data['limite']]);
        }

        if ($request->boolean('embed')) {
            return redirect()->route('clientes.show', ['cliente' => $cliente->id, 'embed' => 1])
                            ->with('success', 'Legajo de cliente actualizado correctamente.');
        }

        return redirect()->route('clientes.index')
                        ->with('success', 'Legajo de cliente actualizado correctamente.');
    }


    /**
     * Normaliza el payload validado del legajo antes de persistirlo.
     *
     * 1) `tipo_haber` es NOT NULL en BD (default 1): si el operador deja el campo en blanco,
     *    `nullable` deja pasar el vacío y el INSERT mandaría NULL -> viola la restricción.
     *    Se aplica el default del esquema en lugar de romper con un error 500.
     * 2) Los campos opcionales llegan como '' (input vacío) y se guardaban como cadena vacía
     *    en lugar de NULL, ensuciando los reportes y los `LIKE` de búsqueda.
     * 3) Sólo se persisten campos validados: se evita el mass-assignment de columnas
     *    del legajo como `saldo` o `estado_banco`, que no forman parte del formulario.
     */
    private function normalizarDatosCliente(array $validated): array
    {
        // Columnas NOT NULL del esquema `clientes` que deben llevar un valor siempre.
        $data = [
            'tipo_haber' => self::TIPO_HABER_POR_DEFECTO,
            'limite' => 0,
            'max_cuotas' => 3,
            'suspendido' => 0,
        ];

        $data = array_merge($data, $validated);

        // `tipo_haber` vacío -> default del esquema (BD: NOT NULL DEFAULT 1).
        if (blank($data['tipo_haber'])) {
            $data['tipo_haber'] = self::TIPO_HABER_POR_DEFECTO;
        }

        // Campos opcionales: '' -> NULL (nunca cadena vacía en BD).
        $opcionales = [
            'cuit', 'nro_cuenta', 'cbu', 'email', 'tel2', 'familiar', 'tipo_familiar', 'direccion_familiar',
            'id_localidad_familiar', 'email_familiar', 'tel_familiar', 'trabajo',
            'direccion_trabajo', 'id_localidad_trabajo', 'tel_trabajo', 'obs',
        ];

        foreach ($opcionales as $campo) {
            if (array_key_exists($campo, $data) && blank($data[$campo])) {
                $data[$campo] = null;
            }
        }

        return $data;
    }

    private function validarCBU($cbu)
    {
        // Verificar que sean 22 caracteres numéricos
        if (!preg_match('/^[0-9]{22}$/', $cbu)) {
            return false;
        }

        $bloque1 = substr($cbu, 0, 8);
        $bloque2 = substr($cbu, 8, 14);

        // Validar primer bloque (Banco, Sucursal y Dígito Verificador 1)
        $ponderacion1 = [7, 1, 3, 9, 7, 1, 3];
        $suma1 = 0;
        for ($i = 0; $i < 7; $i++) {
            $suma1 += (int)$bloque1[$i] * $ponderacion1[$i];
        }
        $digitoVerificador1 = (10 - ($suma1 % 10)) % 10;
        if ($digitoVerificador1 !== (int)$bloque1[7]) {
            return false;
        }

        // Validar segundo bloque (Cuenta y Dígito Verificador 2)
        $ponderacion2 = [3, 9, 7, 1, 3, 9, 7, 1, 3, 9, 7, 1, 3];
        $suma2 = 0;
        for ($i = 0; $i < 13; $i++) {
            $suma2 += (int)$bloque2[$i] * $ponderacion2[$i];
        }
        $digitoVerificador2 = (10 - ($suma2 % 10)) % 10;
        if ($digitoVerificador2 !== (int)$bloque2[13]) {
            return false;
        }

        return true;
    }

    public function edit(Cliente $cliente)
    {
        $sucursales = Sucursal::orderBy('nombre')->get();
        $localidades = Localidad::with('provincia')->orderBy('nombre')->get();
        $provincias = Provincia::with('localidades')->orderBy('nombre')->get();

        return view('clientes.edit', compact('cliente', 'sucursales', 'localidades', 'provincias'));
    }

    public function destroy(Cliente $cliente)
    {
        // 1. Verificar si tiene créditos activos/históricos o saldo pendiente
        if ($cliente->tieneHistorial()) {
            return redirect()->route('clientes.index')
                ->with('error', 'No se puede eliminar el cliente porque posee historial financiero/créditos o saldo pendiente.');
        }

        // 2. Verificar si es titular con firmas autorizadas vinculadas
        if ($cliente->autorizados()->exists()) {
            return redirect()->route('clientes.index')
                ->with('error', 'No se puede eliminar el cliente porque tiene adicionales autorizados vinculados. Desvincúlelos primero.');
        }

        $cliente->delete();

        return redirect()->route('clientes.index')
            ->with('success', 'El cliente fue eliminado del sistema correctamente.');
    }

    public function estadoCuenta(Cliente $cliente)
    {
        // Cargar créditos con sus cuotas y sucursales, y sus recibos de cobranza
        $cliente->load([
            'creditos.cuotas',
            'creditos.sucursal',
            'autorizados',
            'recibos' => function ($q) {
                $q->with(['sucursal', 'user'])->orderBy('fecha', 'desc')->orderBy('numero_recibo', 'desc');
            }
        ]);

        // Filtrar solo los créditos activos / abiertos
        $creditosAbiertos   = $cliente->creditos->whereNull('fecha_cancelacion');
        $creditosCancelados = $cliente->creditos->whereNotNull('fecha_cancelacion');

        // Extraer todas las cuotas asociadas únicamente a créditos activos
        $cuotasActivas = $creditosAbiertos->flatMap->cuotas;

        // Métricas exclusivas de Créditos Activos
        $totalValorBase   = $cuotasActivas->sum('valor_base');    // Total Deuda Base (Original)
        $totalIntereses   = $cuotasActivas->sum('intereses');     // Total Intereses
        $totalEntregado   = $cuotasActivas->sum('entrego');       // Total Entregado (Cobrado)
        $totalAPagar      = $cuotasActivas->sum('saldo_actual');    // Total a Pagar
        $totalRestante    = $totalValorBase + $totalIntereses - $totalEntregado - $totalAPagar;  // Total Restante / Saldo Pendiente
        $recibos          = $cliente->recibos;

        // Resumen financiero unificado (Cuotas + Cuenta Corriente consolidada)
        $resumenCuotas = $cliente->calcularResumenCuotas();

        // Facturas recientes cargadas en Cuenta Corriente
        $ventasCtaCte = \App\Models\Venta::with('sucursal')
            ->where('id_cliente', $cliente->id)
            ->where('estado', '!=', 'anulada')
            ->where(function ($q) {
                $q->where('medio_pago', 'cuenta_corriente')
                  ->orWhere('pagos', 'LIKE', '%cuenta_corriente%');
            })
            ->orderByDesc('fecha')
            ->limit(30)
            ->get();

        $mediosPagoCobro = \App\Models\MedioPago::activos()
            ->where('codigo', '!=', 'cuenta_corriente')
            ->get();

        $sucursalActivaId = (int) (config('app.sucursal_activa.id') ?? auth()->user()?->id_sucursal ?? $cliente->id_sucursal ?? 1);
        $presentacionActiva = \App\Models\Presentacion::activaParaSucursal($sucursalActivaId);
        $tasaInteresCredito = \App\Http\Controllers\VentaController::normalizarPorcentajeInteres($presentacionActiva);
        $primeraSinInteres = (bool) ($presentacionActiva?->primera_cuota_sin_interes ?? true);
        $estadoCrediticio = $cliente->estadoCrediticio(0);

        // Histórico mes a mes de envíos y devoluciones bancarias (BTF / Banco Chubut) — excluye borradores sin confirmar
        $devolucionesBancarias = \App\Models\EnvioBancarioItem::with(['envio', 'credito'])
            ->where('id_cliente', $cliente->id)
            ->whereHas('envio', function ($q) {
                $q->whereNotIn('estado', ['borrador', 'generado', 'anulado']);
            })
            ->orderByDesc('fecha_resultado')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        // Créditos y cuotas actualmente enviados al cobro bancario (únicamente de envíos CONFIRMADOS pendientes)
        $enviadosAlCobro = \App\Services\DebitoBancarioService::obtenerEnviadosAlCobroCliente($cliente->id);

        // Panel lateral rápido: comentarios del cliente y último estado bancario / último débito aceptado
        $comentariosCliente = $cliente->novedades()
            ->with('user')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(60)
            ->get();

        $ultimaDevolucionBanco = $devolucionesBancarias->first(fn ($it) => $it->resultado !== 'pendiente')
            ?? $devolucionesBancarias->first();

        $ultimoDebitoAceptado = \App\Models\EnvioBancarioItem::with('envio')
            ->where('id_cliente', $cliente->id)
            ->whereHas('envio', function ($q) {
                $q->whereNotIn('estado', ['borrador', 'generado', 'anulado']);
            })
            ->where(function ($q) {
                $q->whereIn('resultado', ['cobrado', 'doble_cobro_favor'])
                  ->orWhereIn('codigo_motivo', ['ACE', '099', 'PAGADO', 'COB']);
            })
            ->orderByDesc('fecha_resultado')
            ->orderByDesc('id')
            ->first();

        $codigoEstadoBanco = trim((string) ($cliente->estado_banco ?: ($ultimaDevolucionBanco?->codigo_motivo ?? '')));
        $estadoBancoCatalogo = $codigoEstadoBanco !== ''
            ? \App\Models\EstadoBanco::where('codigo', strtoupper($codigoEstadoBanco))->first()
            : null;
        $ultimoEstadoBancoInfo = [
            'codigo'      => $codigoEstadoBanco !== '' ? strtoupper($codigoEstadoBanco) : null,
            'descripcion' => $estadoBancoCatalogo?->descripcion
                ?: ($codigoEstadoBanco !== '' ? \App\Models\EnvioBancarioItem::describirMotivo($codigoEstadoBanco, $ultimaDevolucionBanco?->motivo_descripcion) : null),
            'fecha'       => $cliente->fecha_estado_banco
                ? \Carbon\Carbon::parse($cliente->fecha_estado_banco)
                : ($ultimaDevolucionBanco?->fecha_resultado ?? $ultimaDevolucionBanco?->envio?->fecha_devolucion ?? null),
            'resultado'   => $ultimaDevolucionBanco?->resultado,
            'banco'       => $ultimaDevolucionBanco?->envio?->banco,
            'monto'       => $ultimaDevolucionBanco ? (float) ($ultimaDevolucionBanco->importe_cobrado > 0 ? $ultimaDevolucionBanco->importe_cobrado : $ultimaDevolucionBanco->importe_enviado) : null,
        ];

        return view('clientes.estado-cuenta', compact(
            'cliente',
            'creditosAbiertos',
            'creditosCancelados',
            'totalValorBase',
            'totalIntereses',
            'totalEntregado',
            'totalAPagar',
            'totalRestante',
            'resumenCuotas',
            'recibos',
            'ventasCtaCte',
            'mediosPagoCobro',
            'presentacionActiva',
            'tasaInteresCredito',
            'primeraSinInteres',
            'estadoCrediticio',
            'devolucionesBancarias',
            'enviadosAlCobro',
            'comentariosCliente',
            'ultimoEstadoBancoInfo',
            'ultimoDebitoAceptado'
        ));
    }

    /**
     * Registra un pago o entrega a cuenta sobre la Cuenta Corriente (clientes.saldo),
     * admitiendo 1 o múltiples medios de pago combinados (ej: Saldo a Favor + Tarjeta + Efectivo,
     * varias tarjetas, o Saldo a Favor + Crédito Personal), emite un Recibo oficial imprimible
     * y registra el ingreso en la Caja activa por la porción en efectivo.
     */
    public function cobrarCuentaCorriente(Request $request, Cliente $cliente)
    {
        // Normalizar entrada: soporta múltiples medios (`pagos[]`) o el formato simple (`importe` + `medio_pago`)
        $rawPagos = $request->input('pagos');
        if (is_array($rawPagos) && count($rawPagos) > 0) {
            $validated = $request->validate([
                'pagos'                => 'required|array|min:1',
                'pagos.*.medio_pago'   => 'required|string|max:50',
                'pagos.*.monto'        => 'required|numeric|min:0.01',
                'pagos.*.numero_cupon' => 'nullable|string|max:100',
                'cuotas'               => 'nullable|integer|min:1|max:12',
                'autorizado_vendedor'  => 'nullable|boolean',
                'observaciones'        => 'nullable|string|max:500',
            ], [
                'pagos.required'         => 'Debe ingresar al menos un medio de pago.',
                'pagos.*.monto.required' => 'Debe ingresar el importe en cada medio de pago.',
                'pagos.*.monto.min'      => 'Cada importe debe ser mayor a cero.',
            ]);
            $lineasEntrada = $validated['pagos'];
        } else {
            $validated = $request->validate([
                'importe'             => 'required|numeric|min:0.01',
                'medio_pago'          => 'required|string|max:50',
                'cuotas'              => 'nullable|integer|min:1|max:12',
                'autorizado_vendedor' => 'nullable|boolean',
                'numero_cupon'        => 'nullable|string|max:100',
                'observaciones'       => 'nullable|string|max:500',
            ], [
                'importe.required' => 'Debe ingresar el importe a cobrar.',
                'importe.min'      => 'El importe debe ser mayor a cero.',
            ]);
            $lineasEntrada = [[
                'medio_pago'   => $validated['medio_pago'],
                'monto'        => $validated['importe'],
                'numero_cupon' => $validated['numero_cupon'] ?? null,
            ]];
        }

        // Pre-cargar modelos de MedioPago y validar que ninguno sea cuenta_corriente
        $codigosUnicos = array_values(array_unique(array_map(fn ($l) => trim((string) $l['medio_pago']), $lineasEntrada)));
        $mediosMap = \App\Models\MedioPago::whereIn('codigo', $codigosUnicos)->get()->keyBy('codigo');

        $pagosNorm = [];
        foreach ($lineasEntrada as $linea) {
            $cod = trim((string) $linea['medio_pago']);
            $mto = round((float) $linea['monto'], 2);
            if ($mto <= 0) {
                continue;
            }
            if ($cod === 'cuenta_corriente') {
                return back()->with('error', 'No se puede abonar una Cuenta Corriente con la misma Cuenta Corriente. Seleccione otro medio de pago (Efectivo, Tarjeta, Transferencia, Dinero en Cuenta o Crédito Personal).');
            }
            $mModel = $mediosMap->get($cod);
            $tipoBase = $mModel?->tipo_base;
            $esFavor = ($cod === 'saldo_a_favor' || $tipoBase === 'saldo_favor');
            $esCredito = ($cod === 'credito_personal' || $tipoBase === 'credito');
            $esEfectivo = ($cod === 'efectivo' || $tipoBase === 'efectivo');

            $nombre = $esFavor
                ? 'Dinero en Cuenta (Saldo a Favor)'
                : ($mModel?->nombre ?? ucfirst(str_replace('_', ' ', $cod)));

            $pagosNorm[] = [
                'codigo'      => $cod,
                'model'       => $mModel,
                'nombre'      => $nombre,
                'monto'       => $mto,
                'cupon'       => trim((string) ($linea['numero_cupon'] ?? '')) ?: null,
                'es_favor'    => $esFavor,
                'es_credito'  => $esCredito,
                'es_efectivo' => $esEfectivo,
            ];
        }

        if (empty($pagosNorm)) {
            return back()->with('error', 'Debe ingresar al menos un importe mayor a cero.');
        }

        $cuotasNum = max(1, min(12, (int) ($validated['cuotas'] ?? 1)));
        $autorizadoVendedor = $request->boolean('autorizado_vendedor');
        $sucursalId = (int) (config('app.sucursal_activa.id') ?? auth()->user()?->id_sucursal ?? $cliente->id_sucursal ?? 1);
        $user = auth()->user();

        try {
            $resultado = \Illuminate\Support\Facades\DB::transaction(function () use (
                $cliente,
                $pagosNorm,
                $cuotasNum,
                $autorizadoVendedor,
                $sucursalId,
                $user,
                $validated
            ) {
                $cliLock = Cliente::lockForUpdate()->findOrFail($cliente->id);
                $saldoAnterior = round((float) ($cliLock->saldo ?? 0), 2);
                $deudaCtaCteAnterior = $saldoAnterior < 0 ? round(abs($saldoAnterior), 2) : 0.0;
                $saldoFavorAnt = max(0.0, round((float) ($cliLock->saldo_a_favor ?? 0), 2));

                $totalFavorSolicitado = 0.0;
                $totalCreditoSolicitado = 0.0;
                $totalOtrosSolicitado = 0.0;
                $totalEfectivo = 0.0;

                foreach ($pagosNorm as $p) {
                    if ($p['es_favor']) {
                        $totalFavorSolicitado = round($totalFavorSolicitado + $p['monto'], 2);
                    } elseif ($p['es_credito']) {
                        $totalCreditoSolicitado = round($totalCreditoSolicitado + $p['monto'], 2);
                    } else {
                        $totalOtrosSolicitado = round($totalOtrosSolicitado + $p['monto'], 2);
                        if ($p['es_efectivo']) {
                            $totalEfectivo = round($totalEfectivo + $p['monto'], 2);
                        }
                    }
                }

                // 1. Validaciones de Saldo a Favor
                if ($totalFavorSolicitado > 0) {
                    if ($deudaCtaCteAnterior <= 0.009) {
                        throw new \RuntimeException('El cliente no tiene deuda abierta en Cuenta Corriente para aplicar Dinero en Cuenta.');
                    }
                    if ($totalFavorSolicitado > ($saldoFavorAnt + 0.01)) {
                        throw new \RuntimeException('Dinero en Cuenta insuficiente. Disponible: $ ' . number_format($saldoFavorAnt, 2, ',', '.') . '.');
                    }
                    if ($totalFavorSolicitado > ($deudaCtaCteAnterior + 0.01)) {
                        throw new \RuntimeException('El monto de Dinero en Cuenta ($ ' . number_format($totalFavorSolicitado, 2, ',', '.') . ') no puede superar la deuda actual en Cuenta Corriente ($ ' . number_format($deudaCtaCteAnterior, 2, ',', '.') . ').');
                    }
                }

                // 2. Validaciones y alta de Crédito Personal si alguna línea financia parte o toda la Cta. Cte.
                $creditoGenerado = null;
                $valorCuotaCred = 0.0;
                $totalFinanciadoCred = 0.0;

                if ($totalCreditoSolicitado > 0) {
                    if ($deudaCtaCteAnterior <= 0.009) {
                        throw new \RuntimeException('El cliente no registra deuda abierta en Cuenta Corriente para abonar con Crédito Personal.');
                    }
                    $maxFinanciable = round(max(0.0, $deudaCtaCteAnterior - $totalFavorSolicitado), 2);
                    if ($totalCreditoSolicitado > ($maxFinanciable + 0.01)) {
                        throw new \RuntimeException('El importe a financiar con Crédito Personal ($ ' . number_format($totalCreditoSolicitado, 2, ',', '.') . ') supera el saldo financiable en Cuenta Corriente ($ ' . number_format($maxFinanciable, 2, ',', '.') . ').');
                    }

                    $presentacion = \App\Models\Presentacion::activaParaSucursal($sucursalId);
                    if (!$presentacion || $presentacion->fecha_fin !== null) {
                        throw new \RuntimeException('No hay una presentación (lote) abierta para la sucursal actual para otorgar Crédito Personal.');
                    }

                    $estCred = $cliLock->estadoCrediticio(0);
                    if (!$autorizadoVendedor) {
                        if ($estCred['suspendido']) {
                            throw new \RuntimeException('El cliente se encuentra SUSPENDIDO para operar con Crédito Personal (puede marcar autorización excepcional si corresponde).');
                        }
                        if ($estCred['tiene_mora']) {
                            throw new \RuntimeException('El cliente registra cuotas en MORA (' . $estCred['cuotas_mora_count'] . ' cuota/s). Regularice o marque autorización excepcional.');
                        }
                        if ($cuotasNum > (int) $estCred['max_cuotas']) {
                            throw new \RuntimeException("La cantidad de cuotas ({$cuotasNum}) supera el máximo habilitado para el cliente ({$estCred['max_cuotas']}).");
                        }
                    }

                    $calc = \App\Http\Controllers\VentaController::calcularFinanciacion(
                        $totalCreditoSolicitado,
                        \App\Http\Controllers\VentaController::normalizarFactorInteres($presentacion),
                        $cuotasNum,
                        (bool) ($presentacion->primera_cuota_sin_interes ?? true)
                    );
                    $valorCuotaCred = $calc['valor_cuota'];
                    $totalFinanciadoCred = $calc['total'];

                    $indice = \App\Models\SucursalIndice::firstOrCreate(
                        ['id_sucursal' => $sucursalId, 'tipo_credito' => 'C'],
                        ['ultimo_indice' => 0]
                    );
                    $indice->increment('ultimo_indice');

                    $creditoGenerado = \App\Models\Credito::create([
                        'id_cliente'       => $cliLock->id,
                        'id_sucursal'      => $sucursalId,
                        'id_autorizado'    => null,
                        'id_presentacion'  => $presentacion->id,
                        'credito'          => (string) $indice->ultimo_indice,
                        'tipo_credito'     => 'C',
                        'importe_original' => $totalCreditoSolicitado,
                        'cantidad_cuotas'  => $cuotasNum,
                        'valor_cuota_ref'  => $valorCuotaCred,
                        'fecha_credito'    => now()->toDateString(),
                    ]);

                    for ($i = 1; $i <= $cuotasNum; $i++) {
                        \App\Models\Cuota::create([
                            'id_credito'         => $creditoGenerado->id,
                            'num_cuota'          => $i,
                            'valor_base'         => $valorCuotaCred,
                            'intereses'          => 0,
                            'entrego'            => 0,
                            'saldo_actual'       => $valorCuotaCred,
                            'fecha_ultimo_envio' => null,
                            'estado_bancario'    => null,
                        ]);
                    }
                }

                // 3. Calcular impacto neto en Cuenta Corriente y Saldo a Favor
                $totalPagado = round($totalFavorSolicitado + $totalCreditoSolicitado + $totalOtrosSolicitado, 2);
                $aplicadoCtaCte = round(min($totalPagado, $deudaCtaCteAnterior), 2);
                $excedenteFavor = round(max(0.0, $totalPagado - $aplicadoCtaCte), 2);

                $nuevoSaldo = round($saldoAnterior + $aplicadoCtaCte, 2);
                if (abs($nuevoSaldo) < 0.01) {
                    $nuevoSaldo = 0.00;
                }
                $saldoFavorNuevo = round(max(0.0, $saldoFavorAnt - $totalFavorSolicitado) + $excedenteFavor, 2);

                $cliLock->update([
                    'saldo'         => $nuevoSaldo,
                    'saldo_a_favor' => $saldoFavorNuevo,
                ]);

                // 4. Armar etiqueta de medio de pago (<= 50 caracteres para recibos.medio_pago) y observaciones detalladas
                $esCombinado = count($pagosNorm) > 1;
                if ($esCombinado) {
                    $nombresCortos = array_values(array_unique(array_map(function ($p) use ($cuotasNum) {
                        if ($p['es_favor']) return 'Saldo Favor';
                        if ($p['es_credito']) return "Créd.Pers({$cuotasNum}c)";
                        return $p['nombre'];
                    }, $pagosNorm)));
                    $resumenMedio = 'Combinado (' . implode(' + ', $nombresCortos) . ')';
                    if (mb_strlen($resumenMedio) > 50) {
                        $resumenMedio = 'Combinado (' . count($pagosNorm) . ' medios)';
                    }
                    $idMedioRecibo = null;
                } else {
                    $unico = $pagosNorm[0];
                    $resumenMedio = $unico['es_credito']
                        ? "Crédito Personal ({$cuotasNum}c)"
                        : mb_substr($unico['nombre'], 0, 50);
                    $idMedioRecibo = $unico['model']?->id;
                }

                $desgloseTexto = implode(' | ', array_map(function ($p) use ($cuotasNum) {
                    $lbl = $p['es_credito'] ? "Crédito Personal ({$cuotasNum}c)" : $p['nombre'];
                    $txt = "{$lbl}: $" . number_format($p['monto'], 2, ',', '.');
                    if ($p['cupon']) {
                        $txt .= " [Ref: {$p['cupon']}]";
                    }
                    return $txt;
                }, $pagosNorm));

                $ultimoNro = (int) \App\Models\Recibo::where('id_sucursal', $sucursalId)->max('numero_recibo');
                $obsBase = $esCombinado
                    ? "Pago combinado Cuenta Corriente ({$desgloseTexto})"
                    : ($creditoGenerado
                        ? "Cancelación Cuenta Corriente financiada con Crédito Personal #{$creditoGenerado->full_identificador} ({$cuotasNum}c × $" . number_format($valorCuotaCred, 2, ',', '.') . ')'
                        : 'Pago / Entrega a Cuenta Corriente');
                if (!$esCombinado && !empty($pagosNorm[0]['cupon'])) {
                    $obsBase .= " [Cupón/Ref: {$pagosNorm[0]['cupon']}]";
                }
                if (!empty($validated['observaciones'])) {
                    $obsBase .= ' — ' . trim($validated['observaciones']);
                }

                $recibo = \App\Models\Recibo::create([
                    'id_sucursal'            => $sucursalId,
                    'id_cliente'             => $cliLock->id,
                    'id_user'                => $user?->id ?? 1,
                    'numero_recibo'          => $ultimoNro + 1,
                    'fecha'                  => now(),
                    'importe_total'          => $totalPagado,
                    'saldo_a_favor_generado' => $excedenteFavor,
                    'medio_pago'             => $resumenMedio,
                    'id_medio_pago'          => $idMedioRecibo,
                    'observaciones'          => $obsBase,
                    'anulado'                => false,
                ]);

                // 5. Registrar cada renglón de pago en ReciboDetalle (trazabilidad exacta para impresión y anulación)
                //    Prioridad de imputación a deuda: primero Saldo a Favor, luego Crédito Personal, luego otros medios.
                $ordenadas = array_merge(
                    array_values(array_filter($pagosNorm, fn ($p) => $p['es_favor'])),
                    array_values(array_filter($pagosNorm, fn ($p) => $p['es_credito'])),
                    array_values(array_filter($pagosNorm, fn ($p) => !$p['es_favor'] && !$p['es_credito']))
                );

                $deudaCorriente = $deudaCtaCteAnterior;
                $creditoVinculadoEnDetalle = false;

                foreach ($ordenadas as $p) {
                    $aplicarLinea = round(min($p['monto'], $deudaCorriente), 2);
                    if ($aplicarLinea <= 0) {
                        continue;
                    }
                    $saldoTrasLinea = round(max(0.0, $deudaCorriente - $aplicarLinea), 2);

                    if ($p['es_credito'] && $creditoGenerado) {
                        $concepto = "Pago Cuenta Corriente con Crédito Personal #{$creditoGenerado->full_identificador} ({$cuotasNum} cuota/s de $" . number_format($valorCuotaCred, 2, ',', '.') . ')';
                    } elseif ($p['es_favor']) {
                        $concepto = 'Pago Cuenta Corriente — Dinero en Cuenta (Saldo a Favor)';
                    } else {
                        $concepto = "Pago Cuenta Corriente — {$p['nombre']}" . ($p['cupon'] ? " [Ref: {$p['cupon']}]" : '');
                    }

                    \App\Models\ReciboDetalle::create([
                        'id_recibo'      => $recibo->id,
                        'id_credito'     => ($p['es_credito'] && $creditoGenerado && !$creditoVinculadoEnDetalle) ? $creditoGenerado->id : null,
                        'id_cuota'       => null,
                        'num_cuota'      => null,
                        'concepto'       => $concepto,
                        'importe'        => $aplicarLinea,
                        'saldo_anterior' => $deudaCorriente,
                        'saldo_nuevo'    => $saldoTrasLinea,
                    ]);

                    if ($p['es_credito'] && $creditoGenerado) {
                        $creditoVinculadoEnDetalle = true;
                    }
                    $deudaCorriente = $saldoTrasLinea;
                }

                if ($excedenteFavor > 0) {
                    \App\Models\ReciboDetalle::create([
                        'id_recibo'      => $recibo->id,
                        'id_credito'     => null,
                        'id_cuota'       => null,
                        'num_cuota'      => null,
                        'concepto'       => 'Acreditación en Cuenta Corriente - Saldo a Favor / Excedente',
                        'importe'        => $excedenteFavor,
                        'saldo_anterior' => max(0.0, round($saldoFavorAnt - $totalFavorSolicitado, 2)),
                        'saldo_nuevo'    => $saldoFavorNuevo,
                    ]);
                }

                // 6. Registrar ingreso en Caja activa por la porción abonada en efectivo
                if ($totalEfectivo > 0) {
                    $cajaActiva = \App\Models\CajaSesion::activaParaSucursal($sucursalId);
                    if ($cajaActiva) {
                        \App\Models\CajaMovimiento::create([
                            'id_caja_sesion' => $cajaActiva->id,
                            'id_usuario'     => $user?->id ?? 1,
                            'tipo'           => 'ingreso',
                            'monto'          => $totalEfectivo,
                            'motivo'         => "Cobro Cuenta Corriente {$cliLock->nombre} ({$recibo->numero_formateado})",
                            'comprobante'    => $recibo->numero_formateado,
                        ]);
                    }
                }

                $deudaRestante = $nuevoSaldo < 0 ? round(abs($nuevoSaldo), 2) : 0.0;
                $msgNov = "COBRO CUENTA CORRIENTE ({$recibo->numero_formateado}): Ingreso total $" . number_format($totalPagado, 2, ',', '.') . " ({$desgloseTexto}). Deuda Cta. Cte. restante: $" . number_format($deudaRestante, 2, ',', '.') . ".";
                if ($creditoGenerado) {
                    $msgNov .= " Se generó Crédito Personal #{$creditoGenerado->full_identificador} ({$cuotasNum}c de $" . number_format($valorCuotaCred, 2, ',', '.') . ", total pagaré $" . number_format($totalFinanciadoCred, 2, ',', '.') . ').';
                }
                if ($excedenteFavor > 0) {
                    $msgNov .= " Excedente acreditado en Saldo a Favor: $" . number_format($excedenteFavor, 2, ',', '.') . ".";
                }
                $cliLock->novedades()->create([
                    'user_id'        => $user?->id,
                    'usuario_nombre' => $user?->name ?? 'Operador',
                    'mensaje'        => $msgNov,
                    'origen_accion'  => 'cuenta_corriente',
                ]);

                return [
                    'recibo'  => $recibo,
                    'credito' => $creditoGenerado,
                    'importe' => $totalPagado,
                ];
            });

            $recibo = $resultado['recibo'];
            $creditoGen = $resultado['credito'];
            $importeFinal = $resultado['importe'];

            $redirect = redirect()->route('clientes.estado-cuenta', $cliente->id)
                ->with('success', "✓ Cobro de Cuenta Corriente registrado — Recibo {$recibo->numero_formateado} por $ " . number_format($importeFinal, 2, ',', '.') . ($creditoGen ? " (Crédito Personal #{$creditoGen->full_identificador} generado)" : '') . '.')
                ->with('recibo_ctacte_url', route('recibos.imprimir', $recibo->id))
                ->with('recibo_ctacte_numero', $recibo->numero_formateado);

            if ($creditoGen) {
                $redirect->with('pagare_ctacte_url', route('creditos.pagare', $creditoGen->id))
                         ->with('credito_ctacte_identificador', $creditoGen->full_identificador)
                         ->with('credito_ctacte_url', route('creditos.show', $creditoGen->id));
            }

            return $redirect;
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo registrar el cobro de Cuenta Corriente: ' . $e->getMessage());
        }
    }

    public function show(Cliente $cliente)
    {
        $cliente->load(['autorizados', 'novedades.user', 'sucursal']); // Cargar relaciones necesarias para la vista de detalle
        $resumenCuotas = $cliente->calcularResumenCuotas();
        return view('clientes.show', compact('cliente', 'resumenCuotas'));
    }

    public function storeNovedad(Request $request, Cliente $cliente)
    {
        $request->validate([
            'mensaje' => 'required|string|max:1000',
        ]);

        $cliente->novedades()->create([
            'user_id' => auth()->id(),
            'usuario_nombre' => auth()->user()?->name ?? 'Operador',
            'mensaje' => trim($request->mensaje),
            'origen_accion' => 'manual',
        ]);

        if ($request->boolean('embed')) {
            return redirect()->route('clientes.show', ['cliente' => $cliente->id, 'embed' => 1])
                ->with('success', 'Novedad registrada en el legajo correctamente.');
        }

        return redirect()->route('clientes.show', $cliente->id)
            ->with('success', 'Novedad registrada en el legajo correctamente.');
    }

    /**
     * Consulta en vivo el historial crediticio y morosidad del cliente en la Central de Deudores del BCRA (API v1.0).
     */
    public function consultarBcra(Request $request, Cliente $cliente, BcraService $bcraService)
    {
        $cuitInput = $request->filled('cuit') ? (string) $request->input('cuit') : (string) ($cliente->cuit ?? '');
        $cuitLimpio = preg_replace('/[^0-9]/', '', trim($cuitInput));

        if (strlen($cuitLimpio) !== 11) {
            return response()->json([
                'exito' => false,
                'error' => 'El cliente no tiene un CUIT/CUIL de 11 dígitos registrado. Ingréselo en el campo superior para consultar en el BCRA.',
            ], 422);
        }

        $resultado = $bcraService->consultar($cuitLimpio, $request->boolean('forzar'));

        if (empty($resultado['exito'])) {
            return response()->json($resultado, 422);
        }

        // Opcionalmente guardar CUIT en el legajo del cliente si se solicitó
        $cuitGuardado = false;
        if ($request->boolean('guardar_cuit') && $cliente->cuit !== $cuitLimpio) {
            $cliente->update(['cuit' => $cuitLimpio]);
            $cuitGuardado = true;
        }

        // Opcionalmente asentar un resumen formal en novedades del legajo
        $novedadRegistrada = false;
        if ($request->boolean('registrar_novedad')) {
            $r = $resultado['resumen'];
            $deudaStr = number_format((float) $r['total_deuda_actual'], 2, ',', '.');
            $moraStr  = number_format((float) $r['total_deuda_en_mora'], 2, ',', '.');
            $resumenNovedad = "[CONSULTA BCRA] CUIT {$resultado['cuit_formateado']} — {$r['etiqueta_riesgo']}. "
                . "Sit. Actual: {$r['peor_situacion_actual']} ({$r['peor_situacion_actual_label']}) | "
                . "Peor Sit. Histórica (24m): {$r['peor_situacion_historica']} ({$r['peor_situacion_historica_label']}) | "
                . "Deuda Actual: \${$deudaStr} (En mora >Sit.1: \${$moraStr}) | "
                . "Cheques rechazados: {$r['cheques_total_cantidad']} (Impagos: {$r['cheques_impagos_cantidad']}).";

            $cliente->novedades()->create([
                'user_id'        => auth()->id(),
                'usuario_nombre' => auth()->user()?->name ?? 'Operador',
                'mensaje'        => $resumenNovedad,
                'origen_accion'  => 'consulta_bcra',
            ]);
            $novedadRegistrada = true;
        }

        $resultado['cuit_guardado'] = $cuitGuardado;
        $resultado['novedad_registrada'] = $novedadRegistrada;

        return response()->json($resultado);
    }

    /**
     * Endpoint API JSON para búsqueda rápida de clientes (DNI, nombre, cuenta).
     */
    public function buscar(Request $request)
    {
        $term = trim($request->get('q', ''));
        if (strlen($term) < 2) {
            return response()->json([]);
        }

        $clientes = Cliente::with('sucursal')
            ->where(function ($q) use ($term) {
                $q->where('dni', 'LIKE', "%{$term}%")
                  ->orWhere('nombre', 'LIKE', "%{$term}%")
                  ->orWhere('cuit', 'LIKE', "%{$term}%")
                  ->orWhere('nro_cuenta', 'LIKE', "%{$term}%");
            })
            ->orderByRaw('CASE WHEN dni = ? OR nro_cuenta = ? THEN 0 WHEN dni LIKE ? THEN 1 ELSE 2 END', [$term, $term, "{$term}%"])
            ->orderBy('nombre')
            ->limit(15)
            ->get(['id', 'id_sucursal', 'nombre', 'dni', 'nro_cuenta', 'cuit', 'email', 'saldo', 'saldo_a_favor', 'suspendido', 'limite', 'max_cuotas']);

        $data = $clientes->map(function ($cl) {
            $estado = $cl->estadoCrediticio();
            return [
                'id' => $cl->id,
                'id_sucursal' => $cl->id_sucursal,
                'sucursal' => $cl->sucursal?->nombre ?? 'N/A',
                'nombre' => $cl->nombre,
                'dni' => $cl->dni,
                'cuit' => $cl->cuit,
                'email' => $cl->email,
                'nro_cuenta' => $cl->nro_cuenta,
                'saldo' => (float)$cl->saldo,
                'deuda_ctacte' => (float)$cl->deuda_cuenta_corriente,
                'saldo_a_favor' => (float)($cl->saldo_a_favor ?? 0),
                'suspendido' => (bool)$cl->suspendido,
                'limite' => (float)($cl->limite ?? 0),
                'habilitado' => $estado['habilitado'],
                'tiene_mora' => $estado['tiene_mora'],
                'total_mora' => (float)$estado['total_mora'],
                'limite_disponible' => (float)$estado['limite_disponible'],
                'limite_total' => (float)$estado['limite_total'],
                'deuda_acumulada' => (float)$estado['deuda_acumulada'],
                'max_cuotas' => (int)$estado['max_cuotas'],
                'motivos_bloqueo' => $estado['motivos_bloqueo'],
            ];
        });

        return response()->json($data);
    }
}