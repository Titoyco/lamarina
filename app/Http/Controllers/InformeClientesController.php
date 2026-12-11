<?php

namespace App\Http\Controllers;

use App\Services\SimpleXlsxWriter;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InformeClientesController extends Controller
{
    /**
     * Encabezados cortos (todos <= 10 caracteres) en el orden exacto solicitado.
     */
    public const COLUMNAS = [
        ['key' => 'DNI',        'desc' => 'DNI del cliente',                                          'width' => 14],
        ['key' => 'CLIENTE',    'desc' => 'Nombre y apellido del cliente',                            'width' => 32],
        ['key' => 'SUCURSAL',   'desc' => 'Sucursal de origen',                                       'width' => 24],
        ['key' => 'MEDIO_PAGO', 'desc' => 'Medio de pago preferido (Débito en Cuenta / Sucursal)',    'width' => 20],
        ['key' => 'CBU_CTA',    'desc' => 'CBU o Número de Cuenta bancaria',                          'width' => 24],
        ['key' => 'ULT_COMPRA', 'desc' => 'Fecha de última compra (crédito o venta)',                 'width' => 13],
        ['key' => 'TOT_DEUDA',  'desc' => 'Total de deuda base activa (créditos + Cta. Cte.)',        'width' => 15],
        ['key' => 'TOT_INTER',  'desc' => 'Total de intereses en créditos activos',                   'width' => 14],
        ['key' => 'TOT_ENTREG', 'desc' => 'Total entregado / cobrado en créditos activos',            'width' => 15],
        ['key' => 'TOT_PAGAR',  'desc' => 'Total saldo a pagar actual (cuotas + Cta. Cte. neta)',     'width' => 15],
        ['key' => 'FEC_EST_BC', 'desc' => 'Fecha del último estado bancario',                         'width' => 13],
        ['key' => 'ULT_EST_BC', 'desc' => 'Último estado / código devuelto por el banco',             'width' => 15],
        ['key' => 'ULT_DEB_BC', 'desc' => 'Fecha del último débito exitoso por banco (ACE / 099)',    'width' => 13],
        ['key' => 'TELEFONO',   'desc' => 'Teléfono(s) de contacto',                                  'width' => 20],
        ['key' => 'DOMICILIO',  'desc' => 'Domicilio registrado',                                     'width' => 30],
        ['key' => 'LOCALIDAD',  'desc' => 'Localidad de residencia',                                  'width' => 20],
        ['key' => 'COMENTARIO', 'desc' => 'Comentarios unificados en 1 sola celda (fecha: texto)',    'width' => 60],
    ];

    public function index()
    {
        $conteos = DB::table('clientes')
            ->leftJoin('sucursales', 'sucursales.id', '=', 'clientes.id_sucursal')
            ->selectRaw('
                COUNT(*) as todos,
                SUM(CASE WHEN sucursales.id_provincia = 1 THEN 1 ELSE 0 END) as chubut,
                SUM(CASE WHEN sucursales.id_provincia = 2 THEN 1 ELSE 0 END) as tdf
            ')
            ->first();

        $columnas = self::COLUMNAS;

        return view('sistema.informe_clientes.index', compact('conteos', 'columnas'));
    }

    /**
     * Genera y descarga el informe de clientes (1 fila por cliente, encabezados <= 10 chars)
     * en Excel nativo (.xlsx) o CSV (.csv).
     */
    public function exportar(Request $request)
    {
        @set_time_limit(180);

        $jurisdiccion = strtolower(trim((string) $request->input('jurisdiccion', 'todos')));
        if (!in_array($jurisdiccion, ['todos', 'chubut', 'tdf'], true)) {
            $jurisdiccion = 'todos';
        }

        $filtro = strtolower(trim((string) $request->input('filtro', 'todos')));
        $formato = strtolower(trim((string) $request->input('formato', 'xlsx')));
        if (!in_array($formato, ['xlsx', 'csv'], true)) {
            $formato = 'xlsx';
        }

        $rows = $this->construirFilas($jurisdiccion, $filtro);
        $headers = array_column(self::COLUMNAS, 'key');
        $widths = array_column(self::COLUMNAS, 'width');
        $numericCols = [6, 7, 8, 9]; // TOT_DEUDA, TOT_INTER, TOT_ENTREG, TOT_PAGAR

        $sufijo = $jurisdiccion === 'chubut' ? 'chubut' : ($jurisdiccion === 'tdf' ? 'tdf' : 'todos');
        $baseName = 'informe_clientes_' . $sufijo . '_' . date('Ymd_His');

        if ($formato === 'csv') {
            return response()->streamDownload(function () use ($headers, $rows, $numericCols) {
                $out = fopen('php://output', 'w');
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, $headers, ';');
                $numSet = array_flip($numericCols);
                foreach ($rows as $row) {
                    $formatted = [];
                    foreach ($row as $idx => $val) {
                        $formatted[] = isset($numSet[$idx])
                            ? number_format((float) $val, 2, ',', '')
                            : (string) $val;
                    }
                    fputcsv($out, $formatted, ';');
                }
                fclose($out);
            }, $baseName . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $xlsxPath = SimpleXlsxWriter::writeTempFile(
            $headers,
            $rows,
            $numericCols,
            $widths,
            'Clientes_' . strtoupper($sufijo)
        );

        return response()->download(
            $xlsxPath,
            $baseName . '.xlsx',
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']
        )->deleteFileAfterSend(true);
    }

    /**
     * Construye todas las filas del informe usando 5 consultas agregadas (sin N+1).
     */
    public function construirFilas(string $jurisdiccion = 'todos', string $filtro = 'todos'): array
    {
        // 1. Clientes base + sucursal + localidad
        $clientesQuery = DB::table('clientes as c')
            ->leftJoin('sucursales as s', 's.id', '=', 'c.id_sucursal')
            ->leftJoin('localidades as l', 'l.id', '=', 'c.id_localidad')
            ->select([
                'c.id',
                'c.dni',
                'c.nombre',
                'c.medio_pago_preferido',
                'c.cbu',
                'c.nro_cuenta',
                'c.saldo',
                'c.saldo_a_favor',
                'c.estado_banco',
                'c.fecha_estado_banco',
                'c.tel1',
                'c.tel2',
                'c.direccion',
                's.codigo_sucursal',
                's.nombre as sucursal_nombre',
                'l.nombre as localidad_nombre',
            ])
            ->orderBy('c.nombre');

        if ($jurisdiccion === 'chubut') {
            $clientesQuery->where('s.id_provincia', 1);
        } elseif ($jurisdiccion === 'tdf') {
            $clientesQuery->where('s.id_provincia', 2);
        }

        if ($filtro === 'debito') {
            $clientesQuery->where('c.medio_pago_preferido', 1);
        }

        $clientes = $clientesQuery->get();
        if ($clientes->isEmpty()) {
            return [];
        }

        $clienteIds = $clientes->pluck('id')->all();

        // 2. Agregados de cuotas de créditos activos (fecha_cancelacion IS NULL)
        $cuotasAgg = [];
        foreach (array_chunk($clienteIds, 2000) as $chunk) {
            $res = DB::table('creditos as cr')
                ->join('cuotas as cu', 'cu.id_credito', '=', 'cr.id')
                ->whereIn('cr.id_cliente', $chunk)
                ->whereNull('cr.fecha_cancelacion')
                ->groupBy('cr.id_cliente')
                ->selectRaw('
                    cr.id_cliente,
                    SUM(COALESCE(cu.valor_base, 0)) as tot_base,
                    SUM(COALESCE(cu.intereses, 0)) as tot_inter,
                    SUM(COALESCE(cu.entrego, 0)) as tot_entreg,
                    SUM(CASE WHEN cu.saldo_actual > 0 THEN cu.saldo_actual ELSE 0 END) as tot_pagar
                ')
                ->get();
            foreach ($res as $r) {
                $cuotasAgg[(int) $r->id_cliente] = $r;
            }
        }

        // 3. Fecha última compra = MAX(creditos.fecha_credito, ventas.fecha)
        $ultCompra = [];
        foreach (array_chunk($clienteIds, 2000) as $chunk) {
            $credDates = DB::table('creditos')
                ->whereIn('id_cliente', $chunk)
                ->whereNotNull('fecha_credito')
                ->groupBy('id_cliente')
                ->selectRaw('id_cliente, MAX(fecha_credito) as max_fecha')
                ->get();
            foreach ($credDates as $r) {
                $cid = (int) $r->id_cliente;
                if (!empty($r->max_fecha)) {
                    $ultCompra[$cid] = (string) $r->max_fecha;
                }
            }

            $ventaDates = DB::table('ventas')
                ->whereIn('id_cliente', $chunk)
                ->where('estado', '!=', 'anulada')
                ->where('tipo_comprobante', '!=', 'PRESUPUESTO')
                ->whereNotNull('fecha')
                ->groupBy('id_cliente')
                ->selectRaw('id_cliente, MAX(fecha) as max_fecha')
                ->get();
            foreach ($ventaDates as $r) {
                $cid = (int) $r->id_cliente;
                if (!empty($r->max_fecha)) {
                    $f = (string) $r->max_fecha;
                    if (!isset($ultCompra[$cid]) || strcmp($f, $ultCompra[$cid]) > 0) {
                        $ultCompra[$cid] = $f;
                    }
                }
            }
        }

        // 4. Devoluciones bancarias confirmadas: último estado + último débito aceptado (ACE / 099 / cobrado)
        $ultimoEstadoBancoItem = [];
        $ultimoDebitoAce = [];
        foreach (array_chunk($clienteIds, 2000) as $chunk) {
            // 4a. Último débito exitoso (ACE / 099 / cobrado / doble_cobro_favor)
            $aceRows = DB::table('envios_bancarios_items as i')
                ->join('envios_bancarios as e', 'e.id', '=', 'i.id_envio')
                ->whereIn('i.id_cliente', $chunk)
                ->whereNotIn('e.estado', ['borrador', 'generado', 'anulado'])
                ->where(function ($q) {
                    $q->whereIn('i.resultado', ['cobrado', 'doble_cobro_favor'])
                      ->orWhereIn('i.codigo_motivo', ['ACE', '099', 'PAGADO', 'COB']);
                })
                ->groupBy('i.id_cliente')
                ->selectRaw('i.id_cliente, MAX(COALESCE(i.fecha_resultado, e.fecha_devolucion, e.fecha_envio)) as max_fecha_ace')
                ->get();
            foreach ($aceRows as $r) {
                if (!empty($r->max_fecha_ace)) {
                    $ultimoDebitoAce[(int) $r->id_cliente] = (string) $r->max_fecha_ace;
                }
            }

            // 4b. Último ítem bancario resuelto por cliente (para fallback si clientes.estado_banco está vacío)
            $latestIds = DB::table('envios_bancarios_items as i')
                ->join('envios_bancarios as e', 'e.id', '=', 'i.id_envio')
                ->whereIn('i.id_cliente', $chunk)
                ->whereNotIn('e.estado', ['borrador', 'generado', 'anulado'])
                ->where('i.resultado', '!=', 'pendiente')
                ->groupBy('i.id_cliente')
                ->selectRaw('i.id_cliente, MAX(i.id) as max_id')
                ->pluck('max_id')
                ->all();

            if (!empty($latestIds)) {
                $latestItems = DB::table('envios_bancarios_items as i')
                    ->join('envios_bancarios as e', 'e.id', '=', 'i.id_envio')
                    ->whereIn('i.id', $latestIds)
                    ->get([
                        'i.id_cliente',
                        'i.codigo_motivo',
                        'i.resultado',
                        DB::raw('COALESCE(i.fecha_resultado, e.fecha_devolucion, e.fecha_envio) as fecha_eff'),
                    ]);
                foreach ($latestItems as $li) {
                    $ultimoEstadoBancoItem[(int) $li->id_cliente] = $li;
                }
            }
        }

        // 5. Comentarios unificados (fecha: comentario) en una sola celda por cliente
        $comentariosPorCliente = [];
        foreach (array_chunk($clienteIds, 2000) as $chunk) {
            $novs = DB::table('cliente_novedades')
                ->whereIn('id_cliente', $chunk)
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->get(['id_cliente', 'created_at', 'mensaje']);

            foreach ($novs as $n) {
                $cid = (int) $n->id_cliente;
                $msg = trim((string) preg_replace('/\s+/', ' ', (string) $n->mensaje));
                if ($msg === '') {
                    continue;
                }
                $fechaStr = $n->created_at ? Carbon::parse($n->created_at)->format('d/m/Y') : 'S/F';
                $comentariosPorCliente[$cid][] = $fechaStr . ': ' . $msg;
            }
        }

        // Ensamblar 1 fila por cliente
        $rows = [];
        foreach ($clientes as $c) {
            $cid = (int) $c->id;
            $agg = $cuotasAgg[$cid] ?? null;

            $deudaCtaCte = ((float) ($c->saldo ?? 0)) < 0 ? round(abs((float) $c->saldo), 2) : 0.0;
            $saldoFavor = max(0.0, round((float) ($c->saldo_a_favor ?? 0), 2));
            $deudaCtaCteNeta = round(max(0.0, $deudaCtaCte - min($deudaCtaCte, $saldoFavor)), 2);

            $totDeuda = round((float) ($agg->tot_base ?? 0) + $deudaCtaCte, 2);
            $totInter = round((float) ($agg->tot_inter ?? 0), 2);
            $totEntreg = round((float) ($agg->tot_entreg ?? 0), 2);
            $totPagar = round((float) ($agg->tot_pagar ?? 0) + $deudaCtaCteNeta, 2);

            if ($filtro === 'con_deuda' && $totPagar <= 0.009) {
                continue;
            }

            $sucLabel = trim((string) ($c->codigo_sucursal ?? '')) !== ''
                ? ($c->codigo_sucursal . ' - ' . ($c->sucursal_nombre ?? ''))
                : ($c->sucursal_nombre ?? '');

            $medioPago = ((int) ($c->medio_pago_preferido ?? 0) === 1)
                ? 'DEBITO EN CUENTA'
                : 'SUCURSAL';

            $cbu = trim((string) ($c->cbu ?? ''));
            $nroCta = trim((string) ($c->nro_cuenta ?? ''));
            $cbuCta = $cbu !== '' ? $cbu : $nroCta;

            $fechaUltCompra = !empty($ultCompra[$cid])
                ? $this->fmtFecha($ultCompra[$cid])
                : '';

            $ultItem = $ultimoEstadoBancoItem[$cid] ?? null;
            $estadoBanco = trim((string) ($c->estado_banco ?? ''));
            if ($estadoBanco === '' && $ultItem) {
                $estadoBanco = trim((string) ($ultItem->codigo_motivo ?: strtoupper((string) $ultItem->resultado)));
            }

            $fechaEstBancoRaw = !empty($c->fecha_estado_banco)
                ? (string) $c->fecha_estado_banco
                : ($ultItem && !empty($ultItem->fecha_eff) ? (string) $ultItem->fecha_eff : '');
            $fechaEstBanco = $fechaEstBancoRaw !== '' ? $this->fmtFecha($fechaEstBancoRaw) : '';

            $fechaUltAce = !empty($ultimoDebitoAce[$cid])
                ? $this->fmtFecha($ultimoDebitoAce[$cid])
                : '';

            $tels = array_values(array_unique(array_filter([
                trim((string) ($c->tel1 ?? '')),
                trim((string) ($c->tel2 ?? '')),
            ])));
            $telefono = implode(' / ', $tels);

            $comentariosUnificados = isset($comentariosPorCliente[$cid])
                ? implode(' | ', $comentariosPorCliente[$cid])
                : '';

            $rows[] = [
                trim((string) ($c->dni ?? '')),
                trim((string) ($c->nombre ?? '')),
                $sucLabel,
                $medioPago,
                $cbuCta,
                $fechaUltCompra,
                $totDeuda,
                $totInter,
                $totEntreg,
                $totPagar,
                $fechaEstBanco,
                $estadoBanco,
                $fechaUltAce,
                $telefono,
                trim((string) ($c->direccion ?? '')),
                trim((string) ($c->localidad_nombre ?? '')),
                $comentariosUnificados,
            ];
        }

        return $rows;
    }

    private function fmtFecha(string $raw): string
    {
        try {
            return Carbon::parse($raw)->format('d/m/Y');
        } catch (\Throwable $e) {
            return $raw;
        }
    }
}
