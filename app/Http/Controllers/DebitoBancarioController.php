<?php

namespace App\Http\Controllers;

use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use App\Models\Presentacion;
use App\Services\DebitoBancarioService;
use Illuminate\Http\Request;

class DebitoBancarioController extends Controller
{
    public function index(Request $request)
    {
        $bancoFiltro = strtoupper((string) $request->get('banco', 'all'));

        $query = EnvioBancario::with(['presentacion', 'usuario'])
            ->withCount([
                'items as pendientes_count' => fn($q) => $q->where('resultado', 'pendiente'),
                'items as cobrados_count'   => fn($q) => $q->whereIn('resultado', ['cobrado', 'doble_cobro_favor']),
                'items as rechazados_count' => fn($q) => $q->where('resultado', 'rechazado'),
            ])
            ->orderByDesc('periodo')
            ->orderByDesc('id');

        if (in_array($bancoFiltro, ['BTF', 'BCH'], true)) {
            $query->where('banco', $bancoFiltro);
        }

        $envios = $query->paginate(20)->withQueryString();

        $presActivaTdf = Presentacion::activaParaProvincia(2);
        $presActivaChubut = Presentacion::activaParaProvincia(1);

        $pendienteBtf = EnvioBancario::where('banco', 'BTF')
            ->whereIn('estado', ['enviado', 'parcial'])
            ->whereHas('items', fn($q) => $q->where('resultado', 'pendiente'))
            ->first();

        $pendienteBch = EnvioBancario::where('banco', 'BCH')
            ->whereIn('estado', ['enviado', 'parcial'])
            ->whereHas('items', fn($q) => $q->where('resultado', 'pendiente'))
            ->first();

        return view('bancos.envios.index', compact(
            'envios',
            'bancoFiltro',
            'presActivaTdf',
            'presActivaChubut',
            'pendienteBtf',
            'pendienteBch'
        ));
    }

    public function generar(Request $request, DebitoBancarioService $service)
    {
        $validated = $request->validate([
            'banco'              => 'required|in:BTF,BCH',
            'id_presentacion'    => 'nullable|integer|exists:presentaciones,id',
            'periodo'            => 'required|regex:/^\d{4}-\d{2}$/',
            'fecha_presentacion' => 'required|date',
            'fecha_vto_1'        => 'nullable|required_if:banco,BCH|date',
            'fecha_vto_2'        => 'nullable|date|after_or_equal:fecha_vto_1',
            'fecha_vto_3'        => 'nullable|date|after_or_equal:fecha_vto_2',
            'tope_envio'         => 'nullable|numeric|min:0',
            'importe_max_cuota'  => 'nullable|numeric|min:1',
            'observaciones'      => 'nullable|string|max:500',
        ]);

        try {
            $envio = $service->generarEnvioMensual(
                $validated['banco'],
                $validated['id_presentacion'] ?? null,
                $validated['periodo'],
                $validated['observaciones'] ?? null,
                [
                    'fecha_presentacion' => $validated['fecha_presentacion'],
                    'fecha_vto_1'        => $validated['fecha_vto_1'] ?? null,
                    'fecha_vto_2'        => $validated['fecha_vto_2'] ?? null,
                    'fecha_vto_3'        => $validated['fecha_vto_3'] ?? null,
                    'tope_envio'         => $validated['tope_envio'] ?? null,
                    'importe_max_cuota'  => $validated['importe_max_cuota'] ?? null,
                ]
            );

            return redirect()->route('bancos.envios.show', $envio->id)
                ->with('success', "📝 Borrador de envío {$envio->banco} ({$envio->periodo}) generado con {$envio->cantidad_registros} registros por $ " . number_format((float) $envio->importe_enviado, 2, ',', '.') . ". Revise los montos, descargue el archivo oficial y presione «Confirmar Envío al Banco» cuando lo presente.");
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'No se pudo generar el borrador de envío: ' . $e->getMessage());
        }
    }

    public function show(Request $request, EnvioBancario $envio)
    {
        $envio->load(['presentacion', 'usuario']);

        $query = $envio->items()->with(['cliente', 'credito']);

        if ($request->filled('resultado') && $request->resultado !== 'all') {
            $query->where('resultado', $request->resultado);
        }

        if ($request->filled('motivo') && $request->motivo !== 'all') {
            $query->where('codigo_motivo', $request->motivo);
        }

        if ($request->filled('search')) {
            $s = trim($request->search);
            $query->whereHas('cliente', function ($q) use ($s) {
                $q->where('nombre', 'LIKE', "%{$s}%")
                  ->orWhere('dni', 'LIKE', "%{$s}%")
                  ->orWhere('nro_cuenta', 'LIKE', "%{$s}%")
                  ->orWhere('cbu', 'LIKE', "%{$s}%");
            });
        }

        if ($envio->banco === 'BCH') {
            $query->orderByRaw("CASE resultado WHEN 'pendiente' THEN 0 WHEN 'rechazado' THEN 1 WHEN 'doble_cobro_favor' THEN 2 ELSE 3 END")
                ->orderByDesc('prioridad')
                ->orderBy('importe_enviado');
        } else {
            $query->orderByRaw("CASE resultado WHEN 'pendiente' THEN 0 WHEN 'rechazado' THEN 1 WHEN 'doble_cobro_favor' THEN 2 ELSE 3 END")
                ->orderByDesc('importe_enviado');
        }

        $items = $query->paginate(50)->withQueryString();

        $resumenMotivos = $envio->items()
            ->selectRaw('resultado, codigo_motivo, COUNT(*) as cant, SUM(importe_enviado) as total_env, SUM(importe_a_favor_generado) as total_favor, SUM(mora_condonada) as total_mora_cond')
            ->groupBy('resultado', 'codigo_motivo')
            ->orderByDesc('cant')
            ->get();

        $resumenPrioridades = [];
        if ($envio->banco === 'BCH') {
            $resumenPrioridades = $envio->items()
                ->selectRaw('prioridad, regla_aplicada, COUNT(*) as cant, SUM(importe_enviado) as total_env')
                ->groupBy('prioridad', 'regla_aplicada')
                ->orderByDesc('prioridad')
                ->get();
        }

        $totalMoraCondonada = (float) $envio->items()->sum('mora_condonada');
        $totalFavorGenerado = (float) $envio->items()->sum('importe_a_favor_generado');
        $pendientesCount = $envio->items()->where('resultado', 'pendiente')->count();

        $conflictoConfirmacion = null;
        if ($envio->esBorrador()) {
            $conflictoConfirmacion = EnvioBancario::where('banco', $envio->banco)
                ->where('id', '!=', $envio->id)
                ->whereIn('estado', ['enviado', 'parcial'])
                ->whereHas('items', fn($q) => $q->where('resultado', 'pendiente'))
                ->first();
        }

        $catalogoMotivos = EnvioBancarioItem::CATALOGO_MOTIVOS;

        return view('bancos.envios.show', compact(
            'envio',
            'items',
            'resumenMotivos',
            'resumenPrioridades',
            'totalMoraCondonada',
            'totalFavorGenerado',
            'pendientesCount',
            'conflictoConfirmacion',
            'catalogoMotivos'
        ));
    }

    public function confirmar(EnvioBancario $envio, DebitoBancarioService $service)
    {
        try {
            $confirmado = $service->confirmarEnvio($envio);
            return redirect()->route('bancos.envios.show', $confirmado->id)
                ->with('success', "📤 Envío {$confirmado->banco} ({$confirmado->periodo} · Lote #{$confirmado->lote_numero}) CONFIRMADO oficialmente. Las cuotas quedaron marcadas como «Enviado al cobro» en el Estado de Cuenta de cada cliente.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroy(EnvioBancario $envio, DebitoBancarioService $service)
    {
        try {
            $desc = "{$envio->banco} {$envio->periodo} (Lote #{$envio->lote_numero})";
            $service->eliminarEnvio($envio);
            return redirect()->route('bancos.envios.index')
                ->with('success', "🗑️ Envío {$desc} eliminado correctamente sin afectar ninguna cuota.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    public function destroyItem(EnvioBancario $envio, EnvioBancarioItem $item, DebitoBancarioService $service)
    {
        if ((int) $item->id_envio !== (int) $envio->id) {
            abort(404);
        }

        try {
            $nombre = $item->cliente?->nombre ?? ('Item #' . $item->id);
            $service->eliminarItem($item);
            return back()->with('success', "🗑️ Registro de {$nombre} eliminado del envío (no se modificaron pagos de cuotas).");
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo eliminar el registro: ' . $e->getMessage());
        }
    }

    public function imputarItem(Request $request, EnvioBancario $envio, EnvioBancarioItem $item, DebitoBancarioService $service)
    {
        if ((int) $item->id_envio !== (int) $envio->id) {
            abort(404);
        }

        $validated = $request->validate([
            'resultado'          => 'required|in:cobrado,rechazado',
            'codigo_motivo'      => 'nullable|string|max:50',
            'motivo_descripcion' => 'nullable|string|max:255',
            'fecha_resultado'    => 'nullable|date',
        ]);

        try {
            $actualizado = $service->imputarDevolucionItem(
                $item,
                $validated['resultado'],
                $validated['codigo_motivo'] ?? null,
                $validated['motivo_descripcion'] ?? null,
                $validated['fecha_resultado'] ?? null
            );

            if ($actualizado->resultado === 'rechazado') {
                $msg = "✕ Rechazo {$actualizado->codigo_motivo} imputado a {$item->cliente?->nombre} (la mora de la cuota se conserva).";
            } else {
                $detalles = [];
                if ((float) $actualizado->mora_condonada > 0) {
                    $detalles[] = 'mora post-corte bonificada automáticamente: $ ' . number_format((float) $actualizado->mora_condonada, 2, ',', '.');
                }
                if ((float) $actualizado->importe_a_favor_generado > 0) {
                    $detalles[] = '$ ' . number_format((float) $actualizado->importe_a_favor_generado, 2, ',', '.') . ' acreditados en Dinero en Cuenta';
                }
                $msg = "✓ Cobro imputado exitosamente a {$item->cliente?->nombre}" . (!empty($detalles) ? ' (' . implode(' · ', $detalles) . ').' : '.');
            }

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'Error imputando devolución: ' . $e->getMessage());
        }
    }

    public function importarDevolucion(Request $request, EnvioBancario $envio, DebitoBancarioService $service)
    {
        $request->validate([
            'archivo'         => 'required|file|max:20480',
            'fecha_resultado' => 'nullable|date',
        ]);

        try {
            $contenido = file_get_contents($request->file('archivo')->getRealPath());
            if ($contenido === false || trim($contenido) === '') {
                return back()->with('error', 'El archivo subido está vacío.');
            }

            $stats = $service->importarArchivoDevolucion(
                $envio,
                $contenido,
                $request->input('fecha_resultado') ?: now()->toDateString()
            );

            $fmtNombre = match ($stats['formato']) {
                'BCH_RENDI'  => 'BCH Oficial (.rendi 250 chars)',
                'BTF_OUTDBE' => 'BTF Oficial (OUTDBE 132 chars)',
                default      => 'CSV estándar',
            };

            $msg = "✓ Devolución [{$fmtNombre}] procesada: {$stats['cobrados']} cobrados, {$stats['rechazados']} rechazados";
            if ($stats['mora_condonada_count'] > 0) {
                $msg .= " · {$stats['mora_condonada_count']} con mora post-corte bonificada ($ " . number_format((float) $stats['mora_condonada_total'], 2, ',', '.') . ")";
            }
            if ($stats['doble_cobro'] > 0) {
                $msg .= " · {$stats['doble_cobro']} doble cobro → Dinero en Cuenta";
            }
            if ($stats['no_encontrados'] > 0) {
                $msg .= " · {$stats['no_encontrados']} filas sin coincidencia";
            }

            return back()->with('success', $msg . '.');
        } catch (\Throwable $e) {
            return back()->with('error', 'Error procesando devolución: ' . $e->getMessage());
        }
    }

    public function exportarBancario(EnvioBancario $envio, DebitoBancarioService $service)
    {
        try {
            $archivo = $service->generarArchivoBancario($envio);
            return response($archivo['content'], 200, [
                'Content-Type'        => $archivo['mime'],
                'Content-Disposition' => 'attachment; filename="' . $archivo['filename'] . '"',
                'Content-Length'      => strlen($archivo['content']),
            ]);
        } catch (\Throwable $e) {
            return back()->with('error', 'Error generando archivo bancario: ' . $e->getMessage());
        }
    }

    public function notaPresentacion(EnvioBancario $envio)
    {
        $envio->load(['presentacion', 'usuario']);

        $resumenPrioridades = $envio->items()
            ->selectRaw('prioridad, regla_aplicada, COUNT(*) as cant, SUM(importe_enviado) as total_env')
            ->groupBy('prioridad', 'regla_aplicada')
            ->orderByDesc('prioridad')
            ->get();

        return view('bancos.envios.nota-presentacion', compact('envio', 'resumenPrioridades'));
    }

    public function exportarCsv(EnvioBancario $envio)
    {
        $envio->load(['items.cliente', 'items.credito']);
        $filename = "envio_{$envio->banco}_{$envio->periodo}_lote{$envio->lote_numero}.csv";

        return response()->streamDownload(function () use ($envio) {
            $h = fopen('php://output', 'w');
            fputs($h, "\xEF\xBB\xBF");
            fputcsv($h, ['DNI', 'Cliente', 'Nro Cuenta', 'CBU', 'Prioridad / Regla', 'Creditos / Cuotas', 'Importe Enviado', 'Resultado', 'Motivo', 'Mora Bonificada', 'A Favor (Doble Cobro)'], ';');
            foreach ($envio->items as $it) {
                $det = collect($it->cuotas_enviadas ?? [])->map(fn($c) => ($c['identificador'] ?? ('#' . ($c['credito_id'] ?? ''))) . ' C' . ($c['num_cuota'] ?? ''))->implode(' | ');
                fputcsv($h, [
                    $it->cliente?->dni ?? '-',
                    $it->cliente?->nombre ?? '-',
                    $it->nro_cuenta_banco ?? $it->cliente?->nro_cuenta ?? '-',
                    $it->cbu ?? $it->cliente?->cbu ?? '-',
                    $it->regla_aplicada ?: '-',
                    $det ?: '-',
                    number_format((float) $it->importe_enviado, 2, ',', ''),
                    strtoupper((string) $it->resultado),
                    $it->motivo_legible,
                    number_format((float) ($it->mora_condonada ?? 0), 2, ',', ''),
                    number_format((float) $it->importe_a_favor_generado, 2, ',', ''),
                ], ';');
            }
            fclose($h);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
