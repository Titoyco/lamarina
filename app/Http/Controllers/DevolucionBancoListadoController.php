<?php

namespace App\Http\Controllers;

use App\Models\EnvioBancarioItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DevolucionBancoListadoController extends Controller
{
    /**
     * Listado unificado de devoluciones bancarias (TDF / BTF y Chubut / BCH)
     * con cliente, fecha, banco, código/resultado y monto, con filtros y exportación CSV.
     */
    public function index(Request $request)
    {
        $banco = strtoupper(trim((string) $request->input('banco', 'TODOS')));
        $resultado = strtolower(trim((string) $request->input('resultado', 'todos')));
        $codigo = strtoupper(trim((string) $request->input('codigo', '')));
        $search = trim((string) $request->input('search', ''));
        $desde = trim((string) $request->input('desde', ''));
        $hasta = trim((string) $request->input('hasta', ''));

        $baseQuery = EnvioBancarioItem::query()
            ->join('envios_bancarios', 'envios_bancarios.id', '=', 'envios_bancarios_items.id_envio')
            ->leftJoin('clientes', 'clientes.id', '=', 'envios_bancarios_items.id_cliente')
            ->whereNotIn('envios_bancarios.estado', ['borrador', 'generado', 'anulado']);

        if (in_array($banco, ['BTF', 'BCH'], true)) {
            $baseQuery->where('envios_bancarios.banco', $banco);
        }

        if (in_array($resultado, ['cobrado', 'rechazado', 'doble_cobro_favor', 'pendiente'], true)) {
            $baseQuery->where('envios_bancarios_items.resultado', $resultado);
        }

        if ($codigo !== '') {
            $baseQuery->where('envios_bancarios_items.codigo_motivo', $codigo);
        }

        if ($search !== '') {
            $baseQuery->where(function ($q) use ($search) {
                $q->where('clientes.nombre', 'like', "%{$search}%")
                  ->orWhere('clientes.dni', 'like', "%{$search}%")
                  ->orWhere('clientes.nro_cuenta', 'like', "%{$search}%")
                  ->orWhere('envios_bancarios_items.cbu', 'like', "%{$search}%")
                  ->orWhere('envios_bancarios_items.nro_cuenta_banco', 'like', "%{$search}%")
                  ->orWhere('envios_bancarios_items.codigo_motivo', 'like', "%{$search}%")
                  ->orWhere('envios_bancarios_items.motivo_descripcion', 'like', "%{$search}%");
            });
        }

        $fechaExpr = 'COALESCE(envios_bancarios_items.fecha_resultado, envios_bancarios.fecha_devolucion, envios_bancarios.fecha_envio)';
        if ($desde !== '') {
            $baseQuery->whereRaw("DATE({$fechaExpr}) >= ?", [$desde]);
        }
        if ($hasta !== '') {
            $baseQuery->whereRaw("DATE({$fechaExpr}) <= ?", [$hasta]);
        }

        // Exportación rápida a CSV Excel-compatible
        if ($request->get('export') === 'csv') {
            $exportQuery = (clone $baseQuery)
                ->select('envios_bancarios_items.*')
                ->with(['cliente.sucursal', 'envio', 'credito'])
                ->orderByRaw("{$fechaExpr} DESC")
                ->orderByDesc('envios_bancarios_items.id');

            $filename = 'devoluciones_banco_' . strtolower($banco) . '_' . date('Ymd_His') . '.csv';
            return response()->streamDownload(function () use ($exportQuery) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, ['FECHA', 'BANCO', 'PERIODO', 'DNI', 'CLIENTE', 'CUENTA_CBU', 'CREDITO', 'RESULTADO', 'CODIGO', 'MOTIVO', 'ENVIADO', 'COBRADO'], ';');

                $exportQuery->chunk(500, function ($rows) use ($out) {
                    foreach ($rows as $it) {
                        $fecha = $it->fecha_resultado
                            ?? $it->envio?->fecha_devolucion
                            ?? $it->envio?->fecha_envio;
                        fputcsv($out, [
                            $fecha ? $fecha->format('d/m/Y') : '-',
                            $it->envio?->banco ?? '-',
                            $it->envio?->periodo ?? '-',
                            $it->cliente?->dni ?? '-',
                            $it->cliente?->nombre ?? ('Cliente #' . $it->id_cliente),
                            $it->cbu ?: ($it->nro_cuenta_banco ?: ($it->cliente?->cbu ?: ($it->cliente?->nro_cuenta ?: '-'))),
                            $it->credito?->full_identificador ?? ($it->id_credito ? ('#' . $it->id_credito) : 'Consolidado'),
                            strtoupper((string) $it->resultado),
                            $it->codigo_motivo ?? '-',
                            EnvioBancarioItem::describirMotivo($it->codigo_motivo, $it->motivo_descripcion),
                            number_format((float) $it->importe_enviado, 2, ',', ''),
                            number_format((float) $it->importe_cobrado, 2, ',', ''),
                        ], ';');
                    }
                });
                fclose($out);
            }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        // Resumen KPI sobre el conjunto filtrado
        $resumen = (clone $baseQuery)
            ->selectRaw("
                COUNT(*) as total_registros,
                SUM(envios_bancarios_items.importe_enviado) as total_enviado,
                SUM(CASE WHEN envios_bancarios_items.resultado IN ('cobrado','doble_cobro_favor') THEN envios_bancarios_items.importe_cobrado ELSE 0 END) as total_cobrado,
                SUM(CASE WHEN envios_bancarios_items.resultado = 'rechazado' THEN envios_bancarios_items.importe_enviado ELSE 0 END) as total_rechazado,
                SUM(CASE WHEN envios_bancarios_items.resultado IN ('cobrado','doble_cobro_favor') THEN 1 ELSE 0 END) as cant_cobrados,
                SUM(CASE WHEN envios_bancarios_items.resultado = 'rechazado' THEN 1 ELSE 0 END) as cant_rechazados
            ")
            ->first();

        $devoluciones = (clone $baseQuery)
            ->select('envios_bancarios_items.*')
            ->with(['cliente.sucursal', 'envio', 'credito'])
            ->orderByRaw("{$fechaExpr} DESC")
            ->orderByDesc('envios_bancarios_items.id')
            ->paginate(40)
            ->withQueryString();

        $codigosDisponibles = DB::table('envios_bancarios_items')
            ->whereNotNull('codigo_motivo')
            ->where('codigo_motivo', '!=', '')
            ->distinct()
            ->orderBy('codigo_motivo')
            ->pluck('codigo_motivo');

        return view('sistema.devoluciones_banco.index', compact(
            'devoluciones',
            'resumen',
            'codigosDisponibles',
            'banco',
            'resultado',
            'codigo',
            'search',
            'desde',
            'hasta'
        ));
    }
}
