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
            ->orderByDesc('periodo')
            ->orderByDesc('id');

        if (in_array($bancoFiltro, ['BTF', 'BCH'], true)) {
            $query->where('banco', $bancoFiltro);
        }

        $envios = $query->paginate(20)->withQueryString();

        $presActivaTdf = Presentacion::activaParaProvincia(2);
        $presActivaChubut = Presentacion::activaParaProvincia(1);

        return view('bancos.envios.index', compact(
            'envios',
            'bancoFiltro',
            'presActivaTdf',
            'presActivaChubut'
        ));
    }

    public function generar(Request $request, DebitoBancarioService $service)
    {
        $validated = $request->validate([
            'banco'           => 'required|in:BTF,BCH',
            'id_presentacion' => 'nullable|integer|exists:presentaciones,id',
            'periodo'         => 'required|regex:/^\d{4}-\d{2}$/',
            'observaciones'   => 'nullable|string|max:500',
        ]);

        try {
            $envio = $service->generarEnvioMensual(
                $validated['banco'],
                $validated['id_presentacion'] ?? null,
                $validated['periodo'],
                $validated['observaciones'] ?? null
            );

            return redirect()->route('bancos.envios.show', $envio->id)
                ->with('success', "✓ Envío bancario {$envio->banco} ({$envio->periodo}) generado con {$envio->cantidad_registros} registros por $ " . number_format((float) $envio->importe_enviado, 2, ',', '.') . ".");
        } catch (\Throwable $e) {
            return back()->with('error', 'No se pudo generar el envío bancario: ' . $e->getMessage());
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
                  ->orWhere('nro_cuenta', 'LIKE', "%{$s}%");
            });
        }

        $items = $query->orderByRaw("CASE resultado WHEN 'pendiente' THEN 0 WHEN 'rechazado' THEN 1 WHEN 'doble_cobro_favor' THEN 2 ELSE 3 END")
            ->orderByDesc('importe_enviado')
            ->paginate(40)
            ->withQueryString();

        $resumenMotivos = $envio->items()
            ->selectRaw('resultado, codigo_motivo, COUNT(*) as cant, SUM(importe_enviado) as total_env, SUM(importe_a_favor_generado) as total_favor')
            ->groupBy('resultado', 'codigo_motivo')
            ->orderByDesc('cant')
            ->get();

        $catalogoMotivos = EnvioBancarioItem::CATALOGO_MOTIVOS;

        return view('bancos.envios.show', compact(
            'envio',
            'items',
            'resumenMotivos',
            'catalogoMotivos'
        ));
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

            $msg = $actualizado->resultado === 'rechazado'
                ? "Rechazo {$actualizado->codigo_motivo} imputado a {$item->cliente?->nombre} (y a todos los créditos enviados en este registro)."
                : ($actualizado->importe_a_favor_generado > 0
                    ? "Cobro imputado a {$item->cliente?->nombre}. Se acreditaron $ " . number_format((float) $actualizado->importe_a_favor_generado, 2, ',', '.') . " en Dinero en Cuenta por cuota(s) ya pagadas en sucursal."
                    : "Cobro imputado exitosamente a {$item->cliente?->nombre}.");

            return back()->with('success', $msg);
        } catch (\Throwable $e) {
            return back()->with('error', 'Error imputando devolución: ' . $e->getMessage());
        }
    }

    public function importarDevolucion(Request $request, EnvioBancario $envio, DebitoBancarioService $service)
    {
        $request->validate([
            'archivo'         => 'required|file|max:10240',
            'fecha_resultado' => 'nullable|date',
        ]);

        $fecha = $request->input('fecha_resultado') ?: now()->toDateString();
        $lines = file($request->file('archivo')->getRealPath(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (empty($lines)) {
            return back()->with('error', 'El archivo subido está vacío.');
        }

        $itemsPendientes = $envio->items()->with('cliente')->where('resultado', 'pendiente')->get();
        $byDni = [];
        $byCuenta = [];
        foreach ($itemsPendientes as $it) {
            $dni = preg_replace('/\D/', '', (string) ($it->cliente?->dni ?? ''));
            if ($dni !== '') {
                $byDni[$dni][] = $it;
            }
            $cta = preg_replace('/\D/', '', (string) ($it->nro_cuenta_banco ?? $it->cliente?->nro_cuenta ?? ''));
            if ($cta !== '') {
                $byCuenta[$cta][] = $it;
            }
        }

        $cobrados = 0;
        $rechazados = 0;
        $dobleCobro = 0;
        $noEncontrados = 0;

        foreach ($lines as $idx => $rawLine) {
            $line = trim($rawLine);
            if ($line === '') continue;
            $cols = str_contains($line, ';') ? str_getcsv($line, ';') : str_getcsv($line, ',');
            if (count($cols) < 2) continue;

            // Saltar cabecera si existe
            $c0 = preg_replace('/\D/', '', trim((string) $cols[0]));
            if ($idx === 0 && $c0 === '') continue;

            $estadoRaw = strtoupper(trim((string) ($cols[1] ?? '')));
            $obsRaw = trim((string) ($cols[2] ?? ''));

            $matches = $byDni[$c0] ?? ($byCuenta[$c0] ?? []);
            if (empty($matches)) {
                $noEncontrados++;
                continue;
            }

            $esCobrado = in_array($estadoRaw, ['PAGADO', 'COBRADO', 'ACE', 'OK', '000', 'COB', 'ACEPTADO'], true);
            foreach ($matches as $it) {
                $res = $service->imputarDevolucionItem(
                    $it,
                    $esCobrado ? 'cobrado' : 'rechazado',
                    $estadoRaw ?: ($esCobrado ? 'PAGADO' : 'RECHAZADO'),
                    $obsRaw ?: null,
                    $fecha
                );
                if ($esCobrado) {
                    $cobrados++;
                    if ((float) $res->importe_a_favor_generado > 0) {
                        $dobleCobro++;
                    }
                } else {
                    $rechazados++;
                }
            }
        }

        return back()->with('success', "✓ Devolución procesada: {$cobrados} cobrados ({$dobleCobro} con doble cobro acreditado a Dinero en Cuenta), {$rechazados} rechazados" . ($noEncontrados > 0 ? ", {$noEncontrados} filas sin coincidencia." : '.'));
    }

    public function exportarCsv(EnvioBancario $envio)
    {
        $envio->load(['items.cliente', 'items.credito']);
        $filename = "envio_{$envio->banco}_{$envio->periodo}_lote{$envio->lote_numero}.csv";

        return response()->streamDownload(function () use ($envio) {
            $h = fopen('php://output', 'w');
            fputs($h, "\xEF\xBB\xBF");
            fputcsv($h, ['DNI', 'Cliente', 'Nro Cuenta', 'CBU', 'Creditos / Cuotas', 'Importe Enviado', 'Resultado', 'Motivo', 'A Favor (Doble Cobro)'], ';');
            foreach ($envio->items as $it) {
                $det = collect($it->cuotas_enviadas ?? [])->map(fn($c) => ($c['identificador'] ?? ('#' . ($c['credito_id'] ?? ''))) . ' C' . ($c['num_cuota'] ?? ''))->implode(' | ');
                fputcsv($h, [
                    $it->cliente?->dni ?? '-',
                    $it->cliente?->nombre ?? '-',
                    $it->nro_cuenta_banco ?? $it->cliente?->nro_cuenta ?? '-',
                    $it->cbu ?? $it->cliente?->cbu ?? '-',
                    $det ?: '-',
                    number_format((float) $it->importe_enviado, 2, ',', ''),
                    strtoupper((string) $it->resultado),
                    $it->motivo_legible,
                    number_format((float) $it->importe_a_favor_generado, 2, ',', ''),
                ], ';');
            }
            fclose($h);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
