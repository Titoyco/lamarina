<?php

namespace App\Console\Commands;

use App\Models\Credito;
use App\Models\Presentacion;
use App\Models\Sucursal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixUshuaiaPresentacionesCommand extends Command
{
    protected $signature = 'app:fix-ushuaia-presentaciones
                            {--corte-dia=20 : Día a partir del cual una venta pasa a la presentación siguiente (por defecto 20: corte el 19)}
                            {--dry-run : Simula los cambios sin escribir en la base de datos}';

    protected $description = 'Corrige las fechas de corte (del 20 al 19) de las presentaciones de Ushuaia (TDF) y reasigna los créditos de San Martín/Antártida con fecha >= corte-dia a la presentación siguiente';

    public function handle(): int
    {
        $corteDia = max(1, min(28, (int) $this->option('corte-dia')));
        $diaCierre = $corteDia - 1;
        $dryRun = (bool) $this->option('dry-run');

        $this->info('==================================================================');
        $this->info('  AJUSTE DE PRESENTACIONES Y CRÉDITOS — USHUAIA (TIERRA DEL FUEGO)');
        $this->info("  Regla de corte : día <= {$diaCierre} mes actual | día >= {$corteDia} presentación siguiente");
        $this->info('  Modo           : ' . ($dryRun ? 'SIMULACIÓN (--dry-run)' : 'APLICACIÓN REAL'));
        $this->info('==================================================================');

        $presentaciones = Presentacion::where('id_provincia', 2)
            ->orderBy('numero')
            ->get();

        if ($presentaciones->isEmpty()) {
            $this->error('No se encontraron presentaciones para Tierra del Fuego (id_provincia = 2).');
            return 1;
        }

        // Mapear cada presentación a su mes calendario (YYYY-MM)
        $presByYm = [];
        $presMetaById = [];
        foreach ($presentaciones as $p) {
            $ref = $p->fecha_fin ?: date('Y-m-d', strtotime($p->fecha_inicio . ' +15 days'));
            $ym = substr((string) $ref, 0, 7);
            $presByYm[$ym] = $p;
            $presMetaById[$p->id] = [
                'model' => $p,
                'ym'    => $ym,
            ];
        }

        $maxNumero = (int) $presentaciones->max('numero');
        $presUpdates = [];

        foreach ($presentaciones as $p) {
            $ym = $presMetaById[$p->id]['ym'];
            $dtInicio = (new \DateTime("{$ym}-01"))->modify('-1 month');
            $dtInicio->setDate((int) $dtInicio->format('Y'), (int) $dtInicio->format('m'), 20);
            $nuevaInicio = $dtInicio->format('Y-m-d');

            $esAbierta = ($p->fecha_fin === null && (int) $p->numero === $maxNumero);
            $nuevaFin = $esAbierta ? null : "{$ym}-19";

            $cambio = ((string) $p->fecha_inicio !== $nuevaInicio)
                || (($p->fecha_fin ? substr((string) $p->fecha_fin, 0, 10) : null) !== $nuevaFin);

            if ($cambio) {
                $presUpdates[] = [
                    'id'           => $p->id,
                    'numero'       => $p->numero,
                    'ym'           => $ym,
                    'old_inicio'   => $p->fecha_inicio,
                    'old_fin'      => $p->fecha_fin,
                    'fecha_inicio' => $nuevaInicio,
                    'fecha_fin'    => $nuevaFin,
                ];
            }
        }

        $this->info("\n1) Presentaciones TDF (id_provincia = 2) a normalizar (del 20 al 19): " . count($presUpdates) . " de " . $presentaciones->count());
        foreach (array_slice($presUpdates, -6) as $u) {
            $this->line(sprintf(
                "   Lote #%-3d (%s): [%s .. %s] -> [%s .. %s]",
                $u['numero'],
                $u['ym'],
                $u['old_inicio'] ?? 'NULL',
                $u['old_fin'] ?? 'ABIERTA',
                $u['fecha_inicio'],
                $u['fecha_fin'] ?? 'ABIERTA'
            ));
        }

        // 2) Identificar créditos de Ushuaia (San Martín=1, Antártida=2) cuyo día de venta >= $corteDia
        //    pero quedaron asignados a la presentación del MISMO mes de la venta en vez de la siguiente.
        $sucursalesTdf = Sucursal::where('id_provincia', 2)->pluck('id')->toArray();
        if (empty($sucursalesTdf)) {
            $sucursalesTdf = [1, 2];
        }

        $creditosMover = [];
        $activosMover = 0;
        $canceladosMover = 0;
        $ejemplosActivos = [];

        Credito::whereIn('id_sucursal', $sucursalesTdf)
            ->whereNotNull('fecha_credito')
            ->whereRaw('DAY(fecha_credito) >= ?', [$corteDia])
            ->with(['cliente:id,nombre'])
            ->chunkById(1000, function ($chunk) use (
                $presMetaById,
                $presByYm,
                &$creditosMover,
                &$activosMover,
                &$canceladosMover,
                &$ejemplosActivos
            ) {
                foreach ($chunk as $cr) {
                    $metaCur = $presMetaById[$cr->id_presentacion] ?? null;
                    if (!$metaCur) {
                        continue;
                    }
                    $ymVenta = substr((string) $cr->fecha_credito, 0, 7);
                    // Solo corregir si está asignado a la presentación del mismo mes de la fecha de venta
                    if ($metaCur['ym'] !== $ymVenta) {
                        continue;
                    }
                    $ymSiguiente = date('Y-m', strtotime("{$ymVenta}-01 +1 month"));
                    $presDestino = $presByYm[$ymSiguiente] ?? null;
                    if (!$presDestino || (int) $presDestino->id === (int) $cr->id_presentacion) {
                        continue;
                    }

                    $creditosMover[] = [
                        'id'                => $cr->id,
                        'credito'           => $cr->credito,
                        'fecha_credito'     => $cr->fecha_credito,
                        'old_pres_id'       => $cr->id_presentacion,
                        'old_pres_nro'      => $metaCur['model']->numero,
                        'new_pres_id'       => $presDestino->id,
                        'new_pres_nro'      => $presDestino->numero,
                        'activo'            => $cr->fecha_cancelacion === null,
                    ];

                    if ($cr->fecha_cancelacion === null) {
                        $activosMover++;
                        if ($cr->fecha_credito >= '2026-08-01' && count($ejemplosActivos) < 25) {
                            $ejemplosActivos[] = sprintf(
                                "   Cred=%-8s Fecha=%s Lote %d -> %d | %s",
                                $cr->credito,
                                $cr->fecha_credito,
                                $metaCur['model']->numero,
                                $presDestino->numero,
                                $cr->cliente?->nombre ?? '-'
                            );
                        }
                    } else {
                        $canceladosMover++;
                    }
                }
            });

        $this->info("\n2) Créditos Ushuaia (día >= {$corteDia}) a mover a la presentación siguiente: " . count($creditosMover) . " (activos: {$activosMover}, históricos cancelados: {$canceladosMover})");
        if (!empty($ejemplosActivos)) {
            $this->line('   Muestra de créditos activos recientes que se corrigen:');
            foreach ($ejemplosActivos as $line) {
                $this->line($line);
            }
        }

        if ($dryRun) {
            $this->warn("\n[DRY-RUN] No se aplicaron cambios en la base de datos. Ejecute sin --dry-run para aplicar.");
            return 0;
        }

        DB::transaction(function () use ($presUpdates, $creditosMover) {
            $now = now()->toDateTimeString();

            foreach ($presUpdates as $u) {
                DB::table('presentaciones')
                    ->where('id', $u['id'])
                    ->update([
                        'fecha_inicio' => $u['fecha_inicio'],
                        'fecha_fin'    => $u['fecha_fin'],
                        'updated_at'   => $now,
                    ]);
            }

            // Agrupar updates de créditos por presentación destino para ejecutar rápido en lote
            $byTargetPres = [];
            foreach ($creditosMover as $cm) {
                $byTargetPres[$cm['new_pres_id']][] = $cm['id'];
            }
            foreach ($byTargetPres as $newPresId => $ids) {
                foreach (array_chunk($ids, 500) as $chunkIds) {
                    DB::table('creditos')
                        ->whereIn('id', $chunkIds)
                        ->update([
                            'id_presentacion' => $newPresId,
                            'updated_at'      => $now,
                        ]);
                }
            }
        });

        Presentacion::clearActiveNumbersCache();

        $this->newLine();
        $this->info('✓ Presentaciones actualizadas : ' . count($presUpdates));
        $this->info('✓ Créditos reasignados        : ' . count($creditosMover) . " (activos: {$activosMover}, históricos: {$canceladosMover})");
        return 0;
    }
}
