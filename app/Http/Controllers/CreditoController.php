<?php

namespace App\Http\Controllers;

use App\Models\Credito;
use App\Models\Cuota;
use Illuminate\Http\Request;
use App\Models\Sucursal;
use App\Models\Presentacion;
use App\Models\SucursalIndice;
use App\Models\Cliente;
use App\Models\ClienteAutorizado;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CreditoController extends Controller
{
    public function index(Request $request)
    {
        $query = Credito::select('creditos.*')
            ->join('clientes', 'clientes.id', '=', 'creditos.id_cliente')
            ->with(['cliente.sucursal', 'sucursal', 'autorizado.cliente', 'presentacion'])
            ->withSum('cuotas as total_valor_base', 'valor_base')
            ->withSum('cuotas as total_entrego', 'entrego')
            ->withSum('cuotas as total_intereses', 'intereses')
            ->withSum('cuotas as total_saldo_actual', 'saldo_actual');

        // Determinar sucursal activa y su provincia
        $sucursalActiva = config('app.sucursal_activa') ?? Sucursal::first();
        $provinciaActivaId = $sucursalActiva?->id_provincia ?? ($sucursalActiva?->isTdf() ? 2 : 1);
        $provinciaActivaNombre = ($provinciaActivaId === 2) ? 'Tierra del Fuego' : 'Chubut';

        $filtroSucursal = $request->get('sucursal');

        // 1. FILTRO ESTRICTO POR CLIENTE ID (Si se pasa por URL)
        if ($request->filled('cliente_id')) {
            $query->where('creditos.id_cliente', $request->cliente_id);
        } else {
            // 2. Manejo de Filtro por Sucursal / Provincia
            if ($filtroSucursal === 'all') {
                // "en caso de seleccionar en sucursales todas se quiete el filtro de provincia"
                // No se aplica ningún filtro de sucursal ni de provincia.
            } elseif ($filtroSucursal && str_starts_with($filtroSucursal, 'provincia_')) {
                // Filtro explícito por provincia (ej: provincia_1 o provincia_2)
                $provId = (int) str_replace('provincia_', '', $filtroSucursal);
                $sucursalesProv = Sucursal::where('id_provincia', $provId)->pluck('id')->toArray();
                if (empty($sucursalesProv)) {
                    $sucursalesProv = ($provId === 2) ? [1, 2] : [3, 4];
                }
                $query->whereIn('clientes.id_sucursal', $sucursalesProv);
            } elseif ($filtroSucursal && is_numeric($filtroSucursal)) {
                // "Además se debe poder seguir separando los créditos por sucursal."
                $sucId = (int) $filtroSucursal;
                $sucursalSeleccionada = Sucursal::find($sucId);
                $provIdSuc = $sucursalSeleccionada?->id_provincia ?? (in_array($sucId, [1, 2]) ? 2 : 1);
                $sucursalesProv = Sucursal::where('id_provincia', $provIdSuc)->pluck('id')->toArray();

                $query->where(function ($q) use ($sucId, $sucursalesProv) {
                    $q->where('clientes.id_sucursal', $sucId)
                      ->orWhere(function ($subQ) use ($sucId, $sucursalesProv) {
                          $subQ->where('creditos.id_sucursal', $sucId)
                               ->whereIn('clientes.id_sucursal', $sucursalesProv);
                      });
                });
            } else {
                // "al ingresar se muestren los creditos de los clientes de la provincia de la sucursal activa"
                $sucursalesProv = Sucursal::where('id_provincia', $provinciaActivaId)->pluck('id')->toArray();
                if (empty($sucursalesProv)) {
                    $sucursalesProv = ($provinciaActivaId === 2) ? [1, 2] : [3, 4];
                }
                $query->whereIn('clientes.id_sucursal', $sucursalesProv);
            }
        }

        // 3. Filtro por Búsqueda General (agrupado para no romper el cliente_id)
        if ($request->filled('search')) {
            $search = trim($request->search);
            // Extrae número correlativo si buscan por código compuesto (ej: C0001234TW -> 1234)
            $numericSearch = ltrim(preg_replace('/[^0-9]/', '', $search), '0');

            $query->where(function ($q) use ($search, $numericSearch) {
                $q->where('creditos.credito', 'LIKE', "%{$search}%");
                if (!empty($numericSearch)) {
                    $q->orWhere('creditos.credito', $numericSearch);
                }
                $q->orWhereHas('cliente', function ($qCliente) use ($search) {
                    $qCliente->where('nombre', 'LIKE', "%{$search}%")
                            ->orWhere('dni', 'LIKE', "%{$search}%");
                })
                ->orWhereHas('autorizado.cliente', function ($qAut) use ($search) {
                    $qAut->where('nombre', 'LIKE', "%{$search}%")
                        ->orWhere('dni', 'LIKE', "%{$search}%");
                });
            });
        }

        // 4. Filtro por Tipo de Crédito (C, D, R)
        if ($request->filled('tipo') && $request->tipo !== 'all') {
            $query->where('creditos.tipo_credito', $request->tipo);
        }

        // 5. Filtro por Estado (Abiertos / Cancelados)
        if ($request->filled('estado') && $request->estado !== 'all') {
            if ($request->estado === 'abiertos') {
                $query->whereNull('creditos.fecha_cancelacion');
            } elseif ($request->estado === 'cancelados') {
                $query->whereNotNull('creditos.fecha_cancelacion');
            }
        }

        // ====================================================================
        // 6. FILTROS FINANCIEROS (Corregidos usando whereHas)
        // ====================================================================
        
        // Interés > 0
        if ($request->boolean('has_interes')) {
            $query->whereHas('cuotas', function($q) {
                $q->where('intereses', '>', 0);
            });
        }

        // Entregó > 0
        if ($request->boolean('has_entrego')) {
            $query->whereHas('cuotas', function($q) {
                $q->where('entrego', '>', 0);
            });
        }

        // A Pagar (Saldo) > 0
        if ($request->boolean('has_saldo')) {
            $query->whereHas('cuotas', function($q) {
                $q->where('saldo_actual', '>', 0);
            });
        }

        // ====================================================================
        
        // ====================================================================
        // 7. ORDENAMIENTO DE LA LISTA (Click-to-sort interactivo)
        // ====================================================================
        $sortableColumns = [
            'credito'     => 'creditos.credito',
            'id'          => 'creditos.credito',
            'fecha'       => 'creditos.fecha_credito',
            'cliente'     => 'clientes.nombre',
            'cuota'       => 'creditos.cantidad_cuotas',
            'valor_cuota' => 'creditos.valor_cuota_ref',
            'total'       => 'total_valor_base',
            'intereses'   => 'total_intereses',
            'entrego'     => 'total_entrego',
            'a_pagar'     => 'total_saldo_actual',
            'saldo'       => 'total_saldo_actual',
        ];

        $sort = $request->get('sort', 'fecha');
        $direction = strtolower($request->get('direction', 'desc'));

        if (!array_key_exists($sort, $sortableColumns)) {
            $sort = 'fecha';
        }

        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'desc';
        }

        $orderByCol = $sortableColumns[$sort];
        $query->orderBy($orderByCol, $direction);
        if ($orderByCol !== 'creditos.id') {
            $query->orderBy('creditos.id', 'desc');
        }

        // ====================================================================
        // 8. EXPORTACIÓN A EXCEL / CSV (si se solicita)
        // ====================================================================
        if ($request->get('export') === 'excel') {
            $exportQuery = clone $query;
            $filename = 'cartera_creditos_' . date('Ymd_His') . '.csv';

            return response()->streamDownload(function () use ($exportQuery) {
                $handle = fopen('php://output', 'w');
                // UTF-8 BOM para que Excel en Windows abra directamente con caracteres y acentos correctos
                fputs($handle, "\xEF\xBB\xBF");

                // Encabezados separados por punto y coma (estándar para Excel en español)
                fputcsv($handle, [
                    'ID Gestion',
                    'Fecha',
                    'Cliente',
                    'DNI',
                    'Sucursal',
                    'Cuota',
                    'Valor Cuota',
                    'Total',
                    'Intereses',
                    'Entrego',
                    'A Pagar',
                    'Estado'
                ], ';');

                $exportQuery->chunk(1000, function ($chunk) use ($handle) {
                    foreach ($chunk as $credito) {
                        $esCancelado = !is_null($credito->fecha_cancelacion);
                        fputcsv($handle, [
                            $credito->full_identificador,
                            $credito->fecha_credito ? \Carbon\Carbon::parse($credito->fecha_credito)->format('d/m/Y') : '-',
                            $credito->cliente?->nombre ?? '-',
                            $credito->cliente?->dni ?? '-',
                            $credito->cliente?->sucursal?->nombre ?? ($credito->sucursal?->nombre ?? '-'),
                            $credito->cuota_progreso,
                            number_format((float)$credito->valor_cuota, 2, ',', ''),
                            number_format((float)($credito->total_valor_base ?? 0), 2, ',', ''),
                            number_format((float)($credito->total_intereses ?? 0), 2, ',', ''),
                            number_format((float)($credito->total_entrego ?? 0), 2, ',', ''),
                            number_format((float)($credito->total_saldo_actual ?? 0), 2, ',', ''),
                            $esCancelado ? 'Cancelado' : 'Abierto',
                        ], ';');
                    }
                });

                fclose($handle);
            }, $filename, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            ]);
        }

        // ====================================================================
        // 9. TOTALES GENERALES DE LA CONSULTA (Previo a la paginación)
        // ====================================================================
        $totalesSubQuery = (clone $query);
        $totalesSubQuery->getQuery()->columns = ['creditos.id'];
        $totalesSubQuery->getQuery()->orders = null;
        $totalesSubQuery->getQuery()->offset = null;
        $totalesSubQuery->getQuery()->limit = null;

        $totalAPagar = (float) Cuota::joinSub(
            $totalesSubQuery,
            'filtered_creditos',
            'filtered_creditos.id',
            '=',
            'cuotas.id_credito'
        )->sum('cuotas.saldo_actual');

        $creditos = $query->paginate(15)->withQueryString();

        $totalCreditos = $creditos->total();

        $sucursales = Sucursal::all();

        return view('creditos.index', compact(
            'creditos', 
            'sucursales', 
            'provinciaActivaId', 
            'provinciaActivaNombre', 
            'filtroSucursal',
            'totalCreditos',
            'totalAPagar',
            'sort',
            'direction'
        ));
    }

    public function show(Credito $credito)
    {
        // Cargar relaciones necesarias
        $credito->load([
            'cliente',
            'sucursal',
            'presentacion',
            'autorizado.cliente',
            'cuotas' => function ($q) {
                $q->orderBy('num_cuota', 'asc');
            }
        ]);

        // Totales calculados sobre las cuotas para las tarjetas de resumen
        $totalValorBase = $credito->cuotas->sum('valor_base');
        $totalIntereses = $credito->cuotas->sum('intereses');
        $totalEntrego    = $credito->cuotas->sum('entrego');
        $totalSaldo      = $credito->cuotas->sum('saldo_actual');

        $enviadosAlCobro = $credito->id_cliente
            ? \App\Services\DebitoBancarioService::obtenerEnviadosAlCobroCliente((int) $credito->id_cliente)
            : ['cuotas' => [], 'creditos' => []];

        $presentacionActivaProv = Presentacion::activaParaSucursal($credito->id_sucursal ?? 1);

        return view('creditos.show', compact(
            'credito', 
            'totalValorBase', 
            'totalIntereses', 
            'totalEntrego', 
            'totalSaldo',
            'enviadosAlCobro',
            'presentacionActivaProv'
        ));
    }

    public function pagarCuota(Request $request, Cuota $cuota)
    {
        // Validación explícita del cobro: rechaza montos negativos, en cero y sobrepagos
        // que dejarían el saldo exigible en negativo.
        $validated = $request->validate([
            'monto' => ['required', 'numeric', 'min:0.01', 'max:' . $cuota->saldo_actual],
            'medio' => ['required', 'string', 'max:50'],
        ]);

        $monto = (float) $validated['monto'];

        // Actualización consistente + cierre automático del crédito (atómico).
        DB::transaction(function () use ($cuota, $monto, $validated) {
            // 1. Acumulamos la entrega (pago parcial acumulativo) y descontamos el saldo exigible.
            $cuota->update([
                'entrego'      => (float) $cuota->entrego + $monto,
                'fecha_cobro'  => now(),
                'medio_pago'   => $validated['medio'],
                'saldo_actual' => max(0, (float) $cuota->saldo_actual - $monto),
            ]);

            // 2. Si el crédito ya no tiene cuotas con saldo exigible, queda cancelado.
            $credito = $cuota->credito;
            if ($credito && ! $credito->cuotas()->where('saldo_actual', '>', 0)->exists()) {
                $credito->update(['fecha_cancelacion' => now()]);
            }
        });

        // Nombre de la variable de sesión 'success' alineado a <x-notification-modal /> (specs/ui-guidelines.md §9).
        return back()->with('success', 'Pago registrado correctamente');
    }

    /**
     * Transacción compensatoria: Anulación de un pago registrado erróneamente.
     */
    public function anularPago(Request $request, Cuota $cuota)
    {
        $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        // Validar que la cuota tenga cobros registrados
        if ((float) $cuota->entrego <= 0 && $cuota->fecha_cobro === null) {
            return back()->with('error', 'La cuota no registra pagos para anular.');
        }

        DB::transaction(function () use ($request, $cuota) {
            $montoRevertido = (float) $cuota->entrego;

            // Reabrir la cuota restaurando el saldo exigible
            $cuota->update([
                'saldo_actual' => (float) $cuota->saldo_actual + $montoRevertido,
                'entrego'      => 0,
                'fecha_cobro'  => null,
                'medio_pago'   => null,
            ]);

            // Si el crédito estaba cerrado por cancelación total, reabrirlo
            $credito = $cuota->credito;
            if ($credito && $credito->fecha_cancelacion !== null) {
                $credito->update(['fecha_cancelacion' => null]);
            }

            // Asentar en el historial humano de novedades del titular ('cliente_novedades')
            $credito?->cliente?->novedades()->create([
                'user_id' => auth()->id(),
                'tipo'    => 0, // Gestión crítica / Reclamo
                'mensaje' => "ANULACIÓN DE PAGO: Cuota #{$cuota->num_cuota} (Crédito {$credito->full_identificador}) por $" . number_format($montoRevertido, 2, ',', '.') . ". Motivo: " . $request->motivo,
            ]);
        });

        return back()->with('success', 'Pago anulado y cuota reabierta correctamente.');
    }

    /**
     * Transacción compensatoria: Anulación y eliminación de un crédito.
     */
    public function anularCredito(Request $request, Credito $credito)
    {
        $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:255'],
        ]);

        // Validar que NINGUNA cuota del crédito tenga pagos registrados
        if ($credito->cuotas()->where('entrego', '>', 0)->exists()) {
            return back()->with('error', 'No se puede anular el crédito porque posee cuotas con pagos registrados. Debe anular los pagos primero.');
        }

        DB::transaction(function () use ($request, $credito) {
            // Registrar en 'cliente_novedades' antes de anular/eliminar
            $credito->cliente?->novedades()->create([
                'user_id' => auth()->id(),
                'tipo'    => 0, // Gestión crítica / Reclamo
                'mensaje' => "ANULACIÓN DE CRÉDITO: Se anuló el crédito {$credito->full_identificador} (Importe: $" . number_format($credito->importe_original, 2, ',', '.') . "). Motivo: " . $request->motivo,
            ]);

            // Eliminar el crédito (las cuotas se eliminan en cascada por FK on delete cascade)
            $credito->delete();
        });

        return redirect()->route('creditos.index')->with('success', 'Crédito anulado y eliminado del padrón correctamente.');
    }

    /**
     * Transfiere la titularidad de un crédito a otro cliente dejando auditoría en ambos legajos.
     */
    public function transferir(Request $request, Credito $credito)
    {
        $validated = $request->validate([
            'nuevo_cliente_id' => ['required', 'integer', 'exists:clientes,id'],
            'motivo'           => ['required', 'string', 'min:5', 'max:255'],
        ], [
            'nuevo_cliente_id.required' => 'Debe seleccionar el cliente destino.',
            'motivo.required'           => 'Debe ingresar el motivo de la transferencia.',
            'motivo.min'                => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        $nuevoClienteId = (int) $validated['nuevo_cliente_id'];
        if ($nuevoClienteId === (int) $credito->id_cliente) {
            return back()->with('error', 'El cliente destino es el mismo titular actual del crédito.');
        }

        // Guardia de seguridad: no transferir si alguna cuota está actualmente enviada al cobro bancario pendiente
        $enviados = \App\Services\DebitoBancarioService::obtenerEnviadosAlCobroCliente((int) $credito->id_cliente);
        if (isset($enviados['creditos'][$credito->id])) {
            return back()->with('error', 'No se puede transferir este crédito porque tiene cuotas enviadas al cobro bancario pendientes de devolución. Concilie primero la devolución del banco.');
        }

        $clienteOrigen = $credito->cliente;
        $clienteDestino = Cliente::findOrFail($nuevoClienteId);

        DB::transaction(function () use ($credito, $clienteOrigen, $clienteDestino, $validated) {
            $credLock = Credito::lockForUpdate()->findOrFail($credito->id);

            $autTitularDestino = ClienteAutorizado::where('id_titular', $clienteDestino->id)
                ->where('id_autorizado', $clienteDestino->id)
                ->first();

            $credLock->update([
                'id_cliente'    => $clienteDestino->id,
                'id_autorizado' => $autTitularDestino?->id,
            ]);

            $user = auth()->user();
            $ident = $credLock->full_identificador;
            $saldo = (float) $credLock->cuotas()->sum('saldo_actual');
            $montoTxt = '$' . number_format($saldo, 2, ',', '.');

            if ($clienteOrigen) {
                $clienteOrigen->novedades()->create([
                    'user_id'        => $user?->id,
                    'usuario_nombre' => $user?->name ?? 'Operador',
                    'tipo'           => 0,
                    'origen_accion'  => 'transferencia_credito',
                    'mensaje'        => "TRANSFERENCIA DE CRÉDITO SALIENTE: Crédito #{$ident} (Saldo: {$montoTxt}) transferido a {$clienteDestino->nombre} (DNI {$clienteDestino->dni}). Motivo: {$validated['motivo']}",
                ]);
            }

            $clienteDestino->novedades()->create([
                'user_id'        => $user?->id,
                'usuario_nombre' => $user?->name ?? 'Operador',
                'tipo'           => 0,
                'origen_accion'  => 'transferencia_credito',
                'mensaje'        => "TRANSFERENCIA DE CRÉDITO ENTRANTE: Crédito #{$ident} (Saldo: {$montoTxt}) recibido desde " . ($clienteOrigen?->nombre ?? ('Cliente #' . $credito->id_cliente)) . " (DNI " . ($clienteOrigen?->dni ?? '-') . "). Motivo: {$validated['motivo']}",
            ]);
        });

        return redirect()->route('creditos.show', $credito->id)
            ->with('success', "✓ Crédito #{$credito->full_identificador} transferido correctamente a {$clienteDestino->nombre} (DNI {$clienteDestino->dni}).");
    }

    /**
     * Adelanta (-1), corre (+1) o lleva al mes en curso la presentación (lote origen) de un crédito.
     * Recuerda: lote exigible de cada cuota = presentacion.numero + num_cuota.
     * - Adelantar (-1): acerca todas las cuotas 1 mes (si estaba en lote activo, cuota 1 pasa al mes en curso).
     * - Atrasar (+1): posterga todas las cuotas 1 mes.
     * - Al mes en curso: fija lote origen = (loteActivo - 1) para que Cuota 1 venza en el lote activo actual.
     */
    public function moverPresentacion(Request $request, Credito $credito)
    {
        $validated = $request->validate([
            'accion' => ['required', 'in:adelantar,atrasar,al_mes_en_curso'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        if ($credito->fecha_cancelacion !== null) {
            return back()->with('error', 'No se puede mover la presentación de un crédito ya cancelado.');
        }

        // Guardia: no mover mientras tenga cuotas enviadas al banco pendientes
        $enviados = \App\Services\DebitoBancarioService::obtenerEnviadosAlCobroCliente((int) $credito->id_cliente);
        if (isset($enviados['creditos'][$credito->id])) {
            return back()->with('error', 'No se puede mover la presentación mientras el crédito tenga cuotas enviadas al cobro bancario pendientes de devolución.');
        }

        $credito->load(['presentacion', 'sucursal', 'cliente']);
        $idProvincia = (int) ($credito->presentacion?->id_provincia
            ?: $credito->sucursal?->id_provincia
            ?: (in_array((int) $credito->id_sucursal, [1, 2], true) ? 2 : 1));

        $presActiva = Presentacion::activaParaProvincia($idProvincia);
        $loteActivo = (int) ($presActiva?->numero ?? 0);
        $numActual = (int) ($credito->presentacion?->numero ?? $loteActivo);

        if ($numActual <= 0) {
            return back()->with('error', 'No se pudo determinar la presentación actual del crédito.');
        }

        $accion = $validated['accion'];
        if ($accion === 'adelantar') {
            $targetNumero = max(1, $numActual - 1);
        } elseif ($accion === 'atrasar') {
            $targetNumero = $numActual + 1;
        } else {
            // Al mes en curso: Cuota 1 (num_cuota=1) debe caer en $loteActivo => presOrigen = $loteActivo - 1
            if ($loteActivo <= 1) {
                return back()->with('error', 'No hay una presentación activa válida para adelantar al mes en curso.');
            }
            $targetNumero = $loteActivo - 1;
        }

        if ($targetNumero === $numActual) {
            return back()->with('error', "El crédito ya se encuentra en la presentación #{$numActual} (Cuota 1 en lote #" . ($numActual + 1) . ").");
        }

        DB::transaction(function () use ($credito, $idProvincia, $presActiva, $numActual, $targetNumero, $accion, $validated) {
            $credLock = Credito::lockForUpdate()->findOrFail($credito->id);

            $targetPres = Presentacion::where('id_provincia', $idProvincia)
                ->where('numero', $targetNumero)
                ->first();

            if (!$targetPres) {
                // Crear placeholder con fecha_fin NO NULA para no interferir con Presentacion::activaParaProvincia()
                $targetPres = Presentacion::create([
                    'id_provincia'              => $idProvincia,
                    'numero'                    => $targetNumero,
                    'fecha_inicio'              => $presActiva?->fecha_inicio ?? now()->toDateString(),
                    'fecha_fin'                 => $presActiva?->fecha_inicio ?? now()->toDateString(),
                    'interes_credito'           => $presActiva?->interes_credito ?? 0.06,
                    'interes_mora'              => $presActiva?->interes_mora ?? 0.06,
                    'primera_cuota_sin_interes' => $presActiva?->primera_cuota_sin_interes ?? true,
                ]);
            }

            $credLock->update(['id_presentacion' => $targetPres->id]);

            $user = auth()->user();
            $etiquetaAccion = match ($accion) {
                'adelantar'       => 'ADELANTAR (-1 presentación)',
                'atrasar'         => 'CORRER (+1 presentación)',
                'al_mes_en_curso' => 'ADELANTAR AL MES EN CURSO',
            };
            $motivoTxt = trim((string) ($validated['motivo'] ?? '')) ?: 'Ajuste operativo de calendario de cuotas';

            $credito->cliente?->novedades()->create([
                'user_id'        => $user?->id,
                'usuario_nombre' => $user?->name ?? 'Operador',
                'tipo'           => 0,
                'origen_accion'  => 'cambio_presentacion_credito',
                'mensaje'        => "CAMBIO DE PRESENTACIÓN ({$etiquetaAccion}): Crédito #{$credito->full_identificador} movido de lote origen #{$numActual} → #{$targetNumero} (Cuota 1: lote #" . ($numActual + 1) . " → #" . ($targetNumero + 1) . "). Motivo: {$motivoTxt}",
            ]);
        });

        return redirect()->route('creditos.show', $credito->id)
            ->with('success', "✓ Crédito #{$credito->full_identificador} movido de presentación #{$numActual} → #{$targetNumero} (1° cuota ahora en lote #" . ($targetNumero + 1) . ").");
    }

    public function create(Request $request)
    {
        $clienteId = $request->get('id_cliente') ?? $request->get('cliente_id');

        return redirect()->route('ventas.create', array_filter([
            'id_cliente' => $clienteId,
            'medio_pago' => 'credito_personal',
        ]));
    }

    public function oldCreateDisabled(Request $request)
    {
            
            // Verificamos si la operación la realiza una firma autorizada.
            // ⚠️ $autorizadoId es el ID del REGISTRO de autorización (cliente_autorizados.id),
            // NO el id de un cliente: 'creditos.id_autorizado' apunta a 'cliente_autorizados'.
            $autorizado = null;
            if ($autorizadoId) {
                $autorizado = ClienteAutorizado::with('cliente')
                    ->where('id', $autorizadoId)
                    ->where('id_titular', $cliente->id) // Solo autorizaciones vigentes de ESTE titular
                    ->first();
            }

            // 1. Obtención de la Presentación Activa según la jurisdicción de la sucursal activa
            $sucursalId = session('sucursal_activa_id') ?? Auth::user()->id_sucursal ?? 1;
            $presentacionActivaModel = Presentacion::activaParaSucursal($sucursalId);
            $presentacionActual = (int) ($presentacionActivaModel?->numero ?? (in_array((int)$sucursalId, [1, 2]) ? 103 : 1));

            // 2. Obtener Créditos Activos y sus Cuotas Pendientes de Pago
            $creditosActivos = $cliente->creditos->whereNull('fecha_cancelacion');
            
            // Obtenemos únicamente las cuotas que aún no fueron saldadas por completo
            $cuotasActivas = $creditosActivos->flatMap->cuotas->filter(function ($cuota) {
                return !isset($cuota->pagada) || $cuota->pagada == false || ($cuota->saldo_actual ?? 1) > 0;
            });

            // 3. Estructura para agrupar los vencimientos de los próximos 4 meses / presentaciones
            $vencimientos = [
                1 => ['cuotas' => collect(), 'total' => 0, 'presentacion' => $presentacionActual],
                2 => ['cuotas' => collect(), 'total' => 0, 'presentacion' => $presentacionActual + 1],
                3 => ['cuotas' => collect(), 'total' => 0, 'presentacion' => $presentacionActual + 2],
                4 => ['cuotas' => collect(), 'total' => 0, 'presentacion' => $presentacionActual + 3],
            ];

            // 4. Iteración y distribución de cuotas por presentación
        foreach ($cuotasActivas as $cuota) {
            // 1. Obtener la presentación
            $idPresentacionCredito = (int) ($cuota->credito->id_presentacion ?? $cuota->id_presentacion ?? 100);
            
            // 2. Número de cuota (evalúa varias opciones de nombres de columna)
            $nroCuota = (int) ($cuota->nro_cuota ?? $cuota->num_cuota ?? $cuota->cuota ?? 1);
            $cuota->numero_display = $nroCuota; // Guardamos explícitamente para el Blade

            // 3. Presentación de Cobro (id_presentacion + num_cuota)
            $presentacionCuota = $idPresentacionCredito + $nroCuota;

            // 4. Mapeo del valor puro de la cuota (Pasa por todas las variantes posibles de nombre)
            $valorPuro = (float) (
                $cuota->valor_base 
                ?? $cuota->importe 
                ?? $cuota->monto 
                ?? $cuota->valor 
                ?? $cuota->credito->valor_cuota 
                ?? $cuota->saldo_actual 
                ?? 0
            );

            $entregado = (float) ($cuota->entrego ?? $cuota->a_favor ?? 0);
            $saldoPendiente = max(0, $valorPuro - $entregado);

            // Si la cuota ya no debe nada, no se incluye en la grilla
            if ($saldoPendiente <= 0) {
                continue;
            }

            // Inyectamos el valor listo para Blade
            $cuota->saldo_neto_base = $saldoPendiente;

            // 5. Agrupamiento por mes
            if ($presentacionCuota <= $presentacionActual) {
                // Presentación actual o vencidas
                $vencimientos[1]['cuotas']->push($cuota);
                $vencimientos[1]['total'] += $saldoPendiente;
            } elseif ($presentacionCuota == $presentacionActual + 1) {
                // 2° Mes
                $vencimientos[2]['cuotas']->push($cuota);
                $vencimientos[2]['total'] += $saldoPendiente;
            } elseif ($presentacionCuota == $presentacionActual + 2) {
                // 3° Mes
                $vencimientos[3]['cuotas']->push($cuota);
                $vencimientos[3]['total'] += $saldoPendiente;
            } elseif ($presentacionCuota == $presentacionActual + 3) {
                // 4° Mes
                $vencimientos[4]['cuotas']->push($cuota);
                $vencimientos[4]['total'] += $saldoPendiente;
            }
        }

            // 5. Cálculo de Límites
            $limiteTotal = (float) ($cliente->limite ?? 800000);
            $totalOtorgadoActivo = (float) $creditosActivos->sum('importe_original');
            $limiteDisponible = max(0, $limiteTotal - $totalOtorgadoActivo);

            // 6. Totales Financieros de la Cartera Activa del Cliente
            $totalCreditosActivos = (float) $cuotasActivas->sum('valor_base');
            $totalEntregado = (float) $cuotasActivas->sum('entrego');
            $totalIntereses = (float) $cuotasActivas->sum('intereses');
            $totalAPagar = (float) $cuotasActivas->sum('saldo_actual');

            $aFavor = (float) $cliente->saldo ?? 0;

            return view('creditos.create', compact(
                'cliente',
                'autorizado',
                'presentacionActual',
                'presentacionActivaModel',
                'vencimientos',
                'limiteTotal',
                'limiteDisponible',
                'totalEntregado',
                'totalCreditosActivos',
                'totalIntereses',
                'totalAPagar',
                'aFavor'
            ));
        }

    public function store(Request $request)
    {
        // Si no vienen sucursal, presentación o tipo_credito, se resuelven por la sucursal activa y su jurisdicción
        $sucursalId = $request->input('id_sucursal') ?? session('sucursal_activa_id') ?? Auth::user()->id_sucursal ?? 1;
        $presentacionModel = Presentacion::activaParaSucursal($sucursalId);

        $request->merge([
            'id_sucursal' => $sucursalId,
            'id_presentacion' => $request->input('id_presentacion') ?? $presentacionModel?->id,
            'tipo_credito' => $request->input('tipo_credito') ?? 'C',
            'cantidad_cuotas' => $request->input('cantidad_cuotas') ?? $request->input('cuotas') ?? 1,
        ]);

        $request->validate([
            'id_cliente' => 'required|exists:clientes,id',
            'id_sucursal' => 'required|exists:sucursales,id',
            'id_presentacion' => 'required|exists:presentaciones,id',
            'tipo_credito' => 'required|in:C,D,R',
            'importe_original' => 'required|numeric|min:1',
            'cantidad_cuotas' => 'required|integer|min:1',
            // ⚠️ 'id_autorizado' es el ID del registro en 'cliente_autorizados' (no un clientes.id) y
            // debe pertenecer al titular que solicita el crédito. Si no viene, se persiste NULL.
            'id_autorizado' => [
                'nullable',
                'integer',
                Rule::exists('cliente_autorizados', 'id')
                    ->where('id_titular', $request->input('id_cliente')),
            ],
        ]);

        // ====================================================================
        // REGLAS DE NEGOCIO DEL ALTA (resueltas y validadas contra la BD
        // ANTES de crear el crédito; cualquier fallo devuelve error de validación)
        // ====================================================================

        // 0. Resolución del cliente titular (fuente de límites y habilitación).
        $cliente = Cliente::findOrFail($request->id_cliente);

        // a) Presentación ABIERTA: sólo se opera contra un lote vigente (fecha_fin IS NULL).
        $presentacion = Presentacion::whereNull('fecha_fin')->find($request->id_presentacion);
        if (! $presentacion) {
            throw ValidationException::withMessages([
                'id_presentacion' => 'La presentación seleccionada no está vigente: el lote ya fue cerrado.',
            ]);
        }

        $esRefinanciacion = $request->tipo_credito === 'R';

        // b) Cliente HABILITADO: el titular no puede estar suspendido para operar (salvo refinanciación).
        if (! $esRefinanciacion && ! empty($cliente->suspendido)) {
            throw ValidationException::withMessages([
                'id_cliente' => 'El cliente se encuentra suspendido para operar créditos',
            ]);
        }

        // c) LÍMITE DE CUOTAS: el tope es del legajo del cliente (clientes.max_cuotas).
        //    En refinanciaciones (tipo R) el plan es libre hasta 20 cuotas.
        if ($esRefinanciacion) {
            if ((int) $request->cantidad_cuotas > 20) {
                throw ValidationException::withMessages([
                    'cantidad_cuotas' => 'La refinanciación permite hasta un máximo de 20 cuotas.',
                ]);
            }
        } else {
            $maxCuotas = $cliente->max_cuotas;
            if ($maxCuotas !== null && (int) $request->cantidad_cuotas > (int) $maxCuotas) {
                throw ValidationException::withMessages([
                    'cantidad_cuotas' => "La cantidad de cuotas ({$request->cantidad_cuotas}) supera el máximo permitido para el cliente ({$maxCuotas}).",
                ]);
            }
        }

        // d) LÍMITE CREDITICIO DISPONIBLE (no aplica bloqueo en refinanciación libre)
        if (! $esRefinanciacion) {
            $deudaAcumulada = (float) Cuota::whereHas('credito', function ($q) use ($cliente) {
                $q->where('id_cliente', $cliente->id)
                  ->whereNull('fecha_cancelacion');
            })->where('saldo_actual', '>', 0)->sum('saldo_actual');

            $limiteEfectivo = (float) ($cliente->limite_efectivo ?? $cliente->limite ?? 0);
            $disponible = max(0, $limiteEfectivo - $deudaAcumulada);

            if (($deudaAcumulada + (float) $request->importe_original) > $limiteEfectivo) {
                throw ValidationException::withMessages([
                    'importe_original' => 'El importe solicitado supera el límite crediticio del cliente. '
                        . 'Límite: $' . number_format($limiteEfectivo, 2)
                        . ' | Deuda exigible: $' . number_format($deudaAcumulada, 2)
                        . ' | Disponible actual: $' . number_format($disponible, 2) . '.',
                ]);
            }
        }

        // Ejecutamos una transacción de base de datos para asegurar consistencia absoluta
        DB::transaction(function () use ($request, $presentacion, $esRefinanciacion) {
            
            // 1. Obtener y actualizar el correlativo único de la sucursal
            $indice = SucursalIndice::firstOrCreate(
                ['id_sucursal' => $request->id_sucursal, 'tipo_credito' => $request->tipo_credito],
                ['ultimo_indice' => 0]
            );
            
            $indice->increment('ultimo_indice');
            $nuevoNumeroIndice = $indice->ultimo_indice;

            // 2. Correlativo numérico puro para el campo 'credito' (ej: "125")
            $codigoCredito = (string) $nuevoNumeroIndice;

            // 3. Cálculo de cuota: libre sin interés forzado en Refinanciación (R),
            //    o interés escalonado del lote en créditos normales (C/D).
            $cantCuotas = (int) $request->cantidad_cuotas;
            $importeTotal = round((float) $request->importe_original, 2);

            if ($esRefinanciacion) {
                $valorCuotaRef = round($importeTotal / $cantCuotas, 2);
            } else {
                $calc = VentaController::calcularFinanciacion(
                    $importeTotal,
                    VentaController::normalizarFactorInteres($presentacion),
                    $cantCuotas,
                    (bool) ($presentacion->primera_cuota_sin_interes ?? true)
                );
                $valorCuotaRef = $calc['valor_cuota'];
            }

            // 4. Crear la cabecera del Crédito
            $credito = Credito::create([
                'id_cliente' => $request->id_cliente,
                'id_sucursal' => $request->id_sucursal,
                'id_autorizado' => $request->input('id_autorizado') ?: null, // NULL = crédito del propio titular
                'id_presentacion' => $request->id_presentacion,
                'credito' => $codigoCredito,
                'tipo_credito' => $request->tipo_credito,
                'importe_original' => $importeTotal,
                'cantidad_cuotas' => $cantCuotas,
                'valor_cuota_ref' => $valorCuotaRef,
                'fecha_credito' => now()->toDateString(),
            ]);

            // 5. Crear la cascada de Cuotas asociadas
            for ($i = 1; $i <= $cantCuotas; $i++) {
                $montoCuota = ($esRefinanciacion && $i === $cantCuotas)
                    ? round($importeTotal - ($valorCuotaRef * ($cantCuotas - 1)), 2)
                    : $valorCuotaRef;

                Cuota::create([
                    'id_credito' => $credito->id,
                    'num_cuota' => $i,
                    'valor_base' => $montoCuota,
                    'intereses' => 0,
                    'entrego' => 0,
                    'saldo_actual' => $montoCuota,
                    'fecha_ultimo_envio' => null,
                    'estado_bancario' => null,
                ]);
            }
        });

        return redirect()->route('creditos.index')
                        ->with('success', 'Crédito y cuotas generados exitosamente.');
    }

    /**
     * Refinanciación libre de uno o más créditos abiertos de un cliente:
     * - Valor total a cobrar libre (permite quitas/descuentos o acuerdos personalizados).
     * - Cantidad de cuotas libre de 1 a 20 cuotas (sin tope de max_cuotas ni bloqueo por límite/mora).
     * - Cancela los créditos seleccionados y genera un nuevo crédito tipo 'R' con su plan de cuotas.
     */
    public function refinanciar(Request $request)
    {
        $validated = $request->validate([
            'id_cliente'      => 'required|exists:clientes,id',
            'creditos_ids'    => 'required|array|min:1',
            'creditos_ids.*'  => 'integer|exists:creditos,id',
            'valor_a_cobrar'  => 'required|numeric|min:1',
            'cantidad_cuotas' => 'required|integer|min:1|max:20',
            'observaciones'   => 'nullable|string|max:500',
        ], [
            'creditos_ids.required' => 'Debe seleccionar al menos un crédito activo para refinanciar.',
            'valor_a_cobrar.min'    => 'El valor total a cobrar debe ser mayor a $0.',
            'cantidad_cuotas.max'   => 'La refinanciación permite hasta un máximo de 20 cuotas.',
        ]);

        $cliente = Cliente::findOrFail($validated['id_cliente']);
        $sucursalId = session('sucursal_activa_id') ?? Auth::user()?->id_sucursal ?? $cliente->id_sucursal ?? 1;
        $presentacion = Presentacion::activaParaSucursal($sucursalId);

        if (! $presentacion || $presentacion->fecha_fin !== null) {
            return back()->with('error', 'No hay una presentación (lote) abierta para la sucursal actual.');
        }

        $creditosOrigen = Credito::with('cuotas')
            ->where('id_cliente', $cliente->id)
            ->whereIn('id', $validated['creditos_ids'])
            ->whereNull('fecha_cancelacion')
            ->get();

        if ($creditosOrigen->isEmpty()) {
            return back()->with('error', 'Los créditos seleccionados ya se encuentran cancelados o no pertenecen al cliente.');
        }

        $valorACobrar = round((float) $validated['valor_a_cobrar'], 2);
        $cantCuotas   = (int) $validated['cantidad_cuotas'];
        $valorCuota   = round($valorACobrar / $cantCuotas, 2);
        $obs          = trim((string) ($validated['observaciones'] ?? ''));

        $nuevoCredito = DB::transaction(function () use ($cliente, $sucursalId, $presentacion, $creditosOrigen, $valorACobrar, $cantCuotas, $valorCuota, $obs) {
            $ahora = now();

            // 1. Correlativo tipo 'R' (Refinanciación)
            $indice = SucursalIndice::firstOrCreate(
                ['id_sucursal' => $sucursalId, 'tipo_credito' => 'R'],
                ['ultimo_indice' => 0]
            );
            $indice->increment('ultimo_indice');
            $codigoCredito = (string) $indice->ultimo_indice;

            // 2. Crear nuevo Crédito de Refinanciación ('R') con valor y cuotas libres
            $creditoNuevo = Credito::create([
                'id_cliente'       => $cliente->id,
                'id_sucursal'      => $sucursalId,
                'id_autorizado'    => null,
                'id_presentacion'  => $presentacion->id,
                'credito'          => $codigoCredito,
                'tipo_credito'     => 'R',
                'importe_original' => $valorACobrar,
                'cantidad_cuotas'  => $cantCuotas,
                'valor_cuota_ref'  => $valorCuota,
                'fecha_credito'    => $ahora->toDateString(),
            ]);

            $creditoNuevo->load('sucursal');
            $identNuevo = $creditoNuevo->full_identificador;

            // 3. Crear cuotas libres (ajustando última cuota por centavos de redondeo)
            for ($i = 1; $i <= $cantCuotas; $i++) {
                $montoCuota = ($i === $cantCuotas)
                    ? round($valorACobrar - ($valorCuota * ($cantCuotas - 1)), 2)
                    : $valorCuota;

                Cuota::create([
                    'id_credito'         => $creditoNuevo->id,
                    'num_cuota'          => $i,
                    'valor_base'         => $montoCuota,
                    'intereses'          => 0,
                    'entrego'            => 0,
                    'saldo_actual'       => $montoCuota,
                    'fecha_ultimo_envio' => null,
                    'estado_bancario'    => null,
                ]);
            }

            // 4. Cancelar los créditos seleccionados y saldar sus cuotas pendientes por refinanciación
            $deudaAnterior = 0.0;
            $idsCancelados = [];

            foreach ($creditosOrigen as $cr) {
                $idsCancelados[] = $cr->full_identificador;
                foreach ($cr->cuotas as $cuota) {
                    if ((float) $cuota->saldo_actual > 0) {
                        $deudaAnterior += (float) $cuota->saldo_actual;
                        $cuota->update([
                            'saldo_actual'   => 0,
                            'fecha_cobro'    => $ahora->toDateString(),
                            'medio_pago'     => 'refinanciacion',
                            'obs_devolucion' => "Refinanciado en {$identNuevo}",
                        ]);
                    }
                }
                $cr->update(['fecha_cancelacion' => $ahora->toDateString()]);
            }

            // 5. Registrar novedad formal en el legajo del cliente
            $diferencia = round($valorACobrar - $deudaAnterior, 2);
            $ajusteStr = $diferencia < 0
                ? ' (Quita/Descuento: -$' . number_format(abs($diferencia), 2, ',', '.') . ')'
                : ($diferencia > 0 ? ' (Ajuste/Recargo: +$' . number_format($diferencia, 2, ',', '.') . ')' : '');

            $mensaje = "[REFINANCIACIÓN {$identNuevo}] Créditos unificados: " . implode(', ', $idsCancelados)
                . " | Deuda anterior: $" . number_format($deudaAnterior, 2, ',', '.')
                . " → Nuevo plan acordado: $" . number_format($valorACobrar, 2, ',', '.') . $ajusteStr
                . " en {$cantCuotas} cuota(s) de $" . number_format($valorCuota, 2, ',', '.') . '.'
                . ($obs !== '' ? " Obs: {$obs}" : '');

            $cliente->novedades()->create([
                'user_id'        => Auth::id(),
                'usuario_nombre' => Auth::user()?->name ?? 'Operador',
                'mensaje'        => $mensaje,
                'origen_accion'  => 'refinanciacion',
            ]);

            return $creditoNuevo;
        });

        $params = ['cliente' => $cliente->id];
        if ($request->boolean('embed')) {
            $params['embed'] = 1;
        }

        return redirect()
            ->route('clientes.estado-cuenta', $params)
            ->with('success', "Refinanciación #{$nuevoCredito->full_identificador} generada exitosamente: {$cantCuotas} cuota(s) de $ " . number_format($valorCuota, 2, ',', '.') . ' (Total: $ ' . number_format($valorACobrar, 2, ',', '.') . ').')
            ->with('pagare_refinanciacion_url', route('creditos.pagare', $nuevoCredito->id))
            ->with('credito_refinanciacion_id', $nuevoCredito->full_identificador);
    }

    public function imprimirPagare(Credito $credito)
    {
        $credito->load(['cliente.localidad', 'sucursal.provincia', 'autorizado.cliente', 'cuotas', 'presentacion']);
        $cliente = $credito->cliente;

        $totalMonto = ($credito->cantidad_cuotas && (float)$credito->valor_cuota_ref > 0)
            ? round((float)$credito->cantidad_cuotas * (float)$credito->valor_cuota_ref, 2)
            : (float)$credito->importe_original;

        // Concepto
        if ($credito->tipo_credito === 'R') {
            $concepto = "En concepto de REFINANCIACION de creditos.";
        } else {
            $concepto = "En concepto de COMPRAS de mercaderias VARIAS.";
        }

        // Convertidor de números a letras para el Pagaré
        $montoEnLetras = self::convertirMontoEnLetras($totalMonto);

        // Estado crediticio / Deuda acumulada y mora del cliente
        $estadoCrediticio = $cliente ? $cliente->estadoCrediticio() : null;

        // Resumen financiero unificado de cuotas (Deuda total, atrasado, este mes, total a pagar y próximos 3 meses)
        $resumenCuotas = $cliente ? $cliente->calcularResumenCuotas($credito->id_sucursal) : null;
        $proximosMeses = $resumenCuotas ? $resumenCuotas['proximos_meses'] : [];

        return view('creditos.pagare', compact(
            'credito',
            'cliente',
            'totalMonto',
            'concepto',
            'montoEnLetras',
            'estadoCrediticio',
            'resumenCuotas',
            'proximosMeses'
        ));
    }

    /**
     * Convierte un monto numérico a su expresión en letras (ej: 48190 -> CUARENTA Y OCHO MIL CIENTO NOVENTA).
     */
    public static function convertirMontoEnLetras(float $monto): string
    {
        if (class_exists('\NumberFormatter')) {
            try {
                $formatter = new \NumberFormatter("es", \NumberFormatter::SPELLOUT);
                return mb_strtoupper($formatter->format((int)$monto));
            } catch (\Throwable $e) {
                // Continuar a fallback manual
            }
        }

        return mb_strtoupper(self::numeroALetrasBasico($monto));
    }

    private static function numeroALetrasBasico(float $numero): string
    {
        $unidades = ['', 'un', 'dos', 'tres', 'cuatro', 'cinco', 'seis', 'siete', 'ocho', 'nueve', 'diez',
            'once', 'doce', 'trece', 'catorce', 'quince', 'dieciséis', 'diecisiete', 'dieciocho', 'diecinueve', 'veinte',
            'veintiuno', 'veintidós', 'veintitrés', 'veinticuatro', 'veinticinco', 'veintiséis', 'veintisiete', 'veintiocho', 'veintinueve'];
        $decenas = ['', 'diez', 'veinte', 'treinta', 'cuarenta', 'cincuenta', 'sesenta', 'setenta', 'ochenta', 'noventa'];
        $centenas = ['', 'ciento', 'doscientos', 'trescientos', 'cuatrocientos', 'quinientos', 'seiscientos', 'setecientos', 'ochocientos', 'novecientos'];

        $entero = (int) $numero;
        if ($entero === 0) return 'cero';
        if ($entero === 100) return 'cien';

        $texto = '';
        if ($entero >= 1000000) {
            $millones = (int) ($entero / 1000000);
            $texto .= ($millones === 1 ? 'un millón ' : self::numeroALetrasBasico($millones) . ' millones ');
            $entero %= 1000000;
        }

        if ($entero >= 1000) {
            $miles = (int) ($entero / 1000);
            $texto .= ($miles === 1 ? 'mil ' : self::numeroALetrasBasico($miles) . ' mil ');
            $entero %= 1000;
        }

        if ($entero >= 100) {
            if ($entero === 100) {
                $texto .= 'cien ';
                $entero = 0;
            } else {
                $c = (int) ($entero / 100);
                $texto .= $centenas[$c] . ' ';
                $entero %= 100;
            }
        }

        if ($entero > 0) {
            if ($entero < 30) {
                $texto .= $unidades[$entero] . ' ';
            } else {
                $d = (int) ($entero / 10);
                $u = $entero % 10;
                $texto .= $decenas[$d] . ($u > 0 ? ' y ' . $unidades[$u] : '') . ' ';
            }
        }

        return trim($texto);
    }

}