<?php

namespace App\Console\Commands;

use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use App\Models\Presentacion;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportBtfDevolucionesCommand extends Command
{
    protected $signature = 'app:import-btf-devoluciones
                            {file? : Ruta al archivo btf_devoluciones_2026.json.gz (por defecto storage/app/btf_devoluciones_2026.json.gz)}
                            {--dry-run : Simula sin modificar la base de datos}';

    protected $description = 'Importa el histórico mes a mes de acreditaciones y motivos de rechazo BTF (desde db.mdb) y actualiza el estado bancario de clientes y cuotas impagas';

    public function handle(): int
    {
        $filePath = $this->argument('file') ?: storage_path('app/btf_devoluciones_2026.json.gz');
        $dryRun = (bool) $this->option('dry-run');

        if (!file_exists($filePath)) {
            $this->error("No se encontró el archivo: {$filePath}");
            return 1;
        }

        $raw = file_get_contents($filePath);
        if (str_ends_with(strtolower($filePath), '.gz')) {
            $raw = gzdecode($raw);
        }
        $data = json_decode((string) $raw, true);
        if (!is_array($data) || !isset($data['devoluciones'])) {
            $this->error('Archivo JSON inválido.');
            return 1;
        }

        $rows = $data['devoluciones'];
        $this->info('Importando ' . count($rows) . ' acreditaciones/devoluciones BTF (' . ($dryRun ? 'DRY-RUN' : 'REAL') . ')...');

        // Mapear clientes por MDB IDPERSONA y por DNI
        $byMdbId = [];
        $byDni = [];
        foreach (DB::table('clientes')->get(['id', 'dni', 'obs', 'nro_cuenta']) as $c) {
            if ($c->obs && preg_match('/MDB IDPERSONA:\s*(\d+)/', (string) $c->obs, $m)) {
                $byMdbId[(int) $m[1]] = $c;
            }
            if ($c->dni) {
                $d = ltrim((string) preg_replace('/\D/', '', (string) $c->dni), '0') ?: '0';
                $byDni[$d] = $c;
            }
        }

        // Mapear presentaciones TDF por YYYY-MM
        $presByYm = [];
        foreach (Presentacion::where('id_provincia', 2)->orderBy('numero')->get() as $p) {
            $ref = $p->fecha_fin ?: date('Y-m-d', strtotime($p->fecha_inicio . ' +15 days'));
            $presByYm[substr((string) $ref, 0, 7)] = $p;
        }

        // Agrupar filas por período (YYYY-MM)
        $byYm = [];
        foreach ($rows as $r) {
            $ym = substr((string) ($r['fecha'] ?? ''), 0, 7);
            if ($ym === '') continue;
            $byYm[$ym][] = $r;
        }
        ksort($byYm);

        $existentesRefs = DB::table('envios_bancarios_items')
            ->whereNotNull('referencia_externa')
            ->pluck('referencia_externa')
            ->flip()
            ->toArray();

        $insertados = 0;
        $omitidosExist = 0;
        $sinCliente = 0;
        $ultimoEstadoPorCliente = [];

        foreach ($byYm as $ym => $mesRows) {
            $pres = $presByYm[$ym] ?? null;

            if (!$dryRun) {
                $envio = EnvioBancario::firstOrCreate(
                    ['banco' => 'BTF', 'id_provincia' => 2, 'periodo' => $ym],
                    [
                        'id_presentacion'    => $pres?->id,
                        'lote_numero'        => $pres?->numero,
                        'modalidad'          => 'agrupado_cliente',
                        'fecha_envio'        => "{$ym}-01",
                        'fecha_devolucion'   => max(array_column($mesRows, 'fecha')),
                        'estado'             => 'procesado',
                        'observaciones'      => 'Histórico importado desde db.mdb (ACREDITACION BTF)',
                    ]
                );
            } else {
                $envio = null;
            }

            $batch = [];
            $now = now()->toDateTimeString();

            foreach ($mesRows as $r) {
                $cli = $byMdbId[(int) $r['pers']] ?? ($byDni[(string) $r['dni']] ?? null);
                if (!$cli) {
                    $sinCliente++;
                    continue;
                }

                $est = strtoupper(trim((string) ($r['est'] ?? '')));
                $esPagado = in_array($est, ['PAGADO', 'ACE', 'COB'], true);
                $esPend = ($est === 'PENDIENTE' || $est === '');
                $resultado = $esPagado ? 'cobrado' : ($esPend ? 'pendiente' : 'rechazado');
                $desc = EnvioBancarioItem::describirMotivo($est);
                $imp = round((float) ($r['imp'] ?? 0), 2);

                if (!$esPend) {
                    $prev = $ultimoEstadoPorCliente[$cli->id] ?? null;
                    if (!$prev || $r['fecha'] >= $prev['fecha']) {
                        $ultimoEstadoPorCliente[$cli->id] = [
                            'fecha'     => $r['fecha'],
                            'periodo'   => $ym,
                            'resultado' => $resultado,
                            'codigo'    => substr($est, 0, 30),
                            'desc'      => $desc,
                        ];
                    }
                }

                $ref = 'MDB_OP_' . $r['op'];
                if (isset($existentesRefs[$ref])) {
                    $omitidosExist++;
                    continue;
                }

                $insertados++;
                if ($dryRun) {
                    continue;
                }

                $batch[] = [
                    'id_envio'                 => $envio->id,
                    'id_cliente'               => $cli->id,
                    'id_credito'               => null,
                    'id_cuota'                 => null,
                    'cuotas_enviadas'          => null,
                    'nro_cuenta_banco'         => $r['cta'] ?: $cli->nro_cuenta,
                    'cbu'                      => null,
                    'importe_enviado'          => $imp,
                    'resultado'                => $resultado,
                    'codigo_motivo'            => $est ?: null,
                    'motivo_descripcion'       => $desc,
                    'importe_cobrado'          => $esPagado ? $imp : 0,
                    'importe_a_favor_generado' => 0,
                    'fecha_resultado'          => $r['fecha'],
                    'referencia_externa'       => $ref,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ];
                $existentesRefs[$ref] = true;

                if (count($batch) >= 500) {
                    DB::table('envios_bancarios_items')->insert($batch);
                    $batch = [];
                }
            }

            if (!$dryRun) {
                if (!empty($batch)) {
                    DB::table('envios_bancarios_items')->insert($batch);
                }
                $envio->recalcularTotales();
            }
        }

        // Actualizar estado_banco en clientes y obs_devolucion en cuotas impagas de los clientes con último rechazo
        $clientesRechazadosAct = 0;
        if (!$dryRun && !empty($ultimoEstadoPorCliente)) {
            foreach ($ultimoEstadoPorCliente as $cliId => $st) {
                DB::table('clientes')->where('id', $cliId)->update([
                    'estado_banco'       => $st['codigo'],
                    'fecha_estado_banco' => $st['fecha'],
                ]);

                if ($st['resultado'] === 'rechazado') {
                    $clientesRechazadosAct++;
                    DB::table('cuotas')
                        ->join('creditos', 'cuotas.id_credito', '=', 'creditos.id')
                        ->where('creditos.id_cliente', $cliId)
                        ->whereNull('creditos.fecha_cancelacion')
                        ->where('cuotas.saldo_actual', '>', 0)
                        ->whereNull('cuotas.fecha_cobro')
                        ->update([
                            'cuotas.banco_envio'        => 'BTF',
                            'cuotas.fecha_ultimo_envio' => $st['fecha'],
                            'cuotas.estado_bancario'    => $st['codigo'],
                            'cuotas.obs_devolucion'     => "[{$st['periodo']}] {$st['desc']}",
                        ]);
                }
            }
        }

        $this->info("✓ Períodos procesados       : " . count($byYm) . ' (' . array_key_first($byYm) . ' .. ' . array_key_last($byYm) . ')');
        $this->info("✓ Registros importados      : {$insertados} (ya existentes: {$omitidosExist}, sin cliente: {$sinCliente})");
        $this->info("✓ Clientes con último rechazo imputado a cuotas impagas: {$clientesRechazadosAct}");
        return 0;
    }
}
