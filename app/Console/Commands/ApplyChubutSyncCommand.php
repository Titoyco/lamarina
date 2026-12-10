<?php

namespace App\Console\Commands;

use App\Models\EnvioBancario;
use App\Models\EnvioBancarioItem;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApplyChubutSyncCommand extends Command
{
    protected $signature = 'app:apply-chubut-sync
        {--file=storage/app/chubut_sync.json.gz : Ruta al paquete .json.gz generado por app:export-chubut-sync}
        {--sections=all : Secciones a aplicar separadas por coma (all o combinaciones de: presentaciones,localidades,clientes,autorizados,creditos,cuotas,recibos,novedades,rendis,correlativos)}
        {--dry-run : Simula la sincronización completa y revierte todos los cambios al finalizar}';

    protected $description = 'Actualiza de forma quirúrgica e idempotente los créditos, cuotas, clientes, recibos, novedades y devoluciones BCH de Chubut (Trelew/Interior) sin tocar Ushuaia.';

    /** Mapeo de conflicto de ID_LOC de Chubut con IDs reservados en Ushuaia/TDF/CABA */
    protected array $conflictMap = [
        310 => 351,
        311 => 352,
        313 => 353,
        314 => 354,
    ];

    public function handle(): int
    {
        ini_set('memory_limit', '1536M');
        set_time_limit(0);

        $startTime = microtime(true);
        $dryRun = (bool) $this->option('dry-run');
        $fileRel = (string) $this->option('file');
        $filePath = str_starts_with($fileRel, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $fileRel)
            ? $fileRel
            : base_path($fileRel);

        if (!is_file($filePath)) {
            $this->error("Archivo no encontrado: {$filePath}");
            return 1;
        }

        $sectionsOpt = strtolower(trim((string) $this->option('sections')));
        $allSections = ['presentaciones', 'localidades', 'clientes', 'autorizados', 'creditos', 'cuotas', 'recibos', 'novedades', 'rendis', 'correlativos'];
        $sections = ($sectionsOpt === '' || $sectionsOpt === 'all')
            ? $allSections
            : array_values(array_intersect($allSections, array_map('trim', explode(',', $sectionsOpt))));

        $this->info('====================================================================');
        $this->info('  SINCRONIZACIÓN QUIRÚRGICA CHUBUT (TW / IN) — MODO ' . ($dryRun ? 'DRY-RUN (SIMULACIÓN)' : 'PRODUCCIÓN'));
        $this->info('====================================================================');
        $this->line("Archivo: {$filePath}");
        $this->line('Secciones: ' . implode(', ', $sections));

        $raw = file_get_contents($filePath);
        if (str_ends_with(strtolower($filePath), '.gz')) {
            $raw = gzdecode($raw);
        }
        $data = json_decode($raw, true);
        if (!is_array($data) || empty($data['meta'])) {
            $this->error('El paquete JSON no es válido o está corrupto.');
            return 1;
        }

        $meta = $data['meta'];
        $this->line("Snapshot exportado: {$meta['exported_at']} | Lote activo Chubut: #{$meta['presentacion_actual']} ({$meta['fecha_pres']})");

        if ($dryRun) {
            DB::beginTransaction();
        }

        $runSection = function (callable $fn) use ($dryRun) {
            if ($dryRun) {
                return $fn();
            }
            return DB::transaction($fn);
        };

        try {
            $locMap = [];
            foreach ($data['localidades'] ?? [] as $l) {
                $locMap[(int) $l[0]] = $this->conflictMap[(int) $l[0]] ?? (int) $l[0];
            }

            if (in_array('localidades', $sections, true)) {
                $runSection(fn() => $this->syncLocalidades($data['localidades'] ?? []));
            }

            $presMap = [];
            if (in_array('presentaciones', $sections, true)) {
                $presMap = $runSection(fn() => $this->syncPresentaciones($meta));
            } else {
                $presMap = DB::table('presentaciones')->where('id_provincia', 1)->pluck('id', 'numero')->toArray();
            }

            if (in_array('clientes', $sections, true)) {
                $runSection(fn() => $this->syncClientes($data['clientes'] ?? [], $locMap));
            }

            // Mapa DNI -> cliente.id (solo clientes no-Ushuaia o todos por DNI para FK)
            $dniToClienteId = DB::table('clientes')->pluck('id', 'dni')->toArray();

            if (in_array('autorizados', $sections, true)) {
                $runSection(function () use ($data, &$dniToClienteId) {
                    $this->syncAutorizados($data['autorizados'] ?? [], $dniToClienteId);
                });
                $dniToClienteId = DB::table('clientes')->pluck('id', 'dni')->toArray();
            }

            $autLookup = $this->buildAutLookup();

            if (in_array('creditos', $sections, true)) {
                $runSection(fn() => $this->syncCreditos($data['creditos'] ?? [], $dniToClienteId, $autLookup, $presMap));
            }

            $creditoMap = $this->buildCreditoMap();

            if (in_array('cuotas', $sections, true)) {
                $runSection(fn() => $this->syncCuotas($data['cuotas'] ?? [], $creditoMap));
            }

            if (in_array('recibos', $sections, true)) {
                $runSection(fn() => $this->syncRecibos($data['recibos'] ?? [], $dniToClienteId, $creditoMap));
            }

            if (in_array('novedades', $sections, true)) {
                $runSection(fn() => $this->syncNovedades($data['novedades'] ?? [], $dniToClienteId));
            }

            if (in_array('rendis', $sections, true)) {
                $runSection(fn() => $this->syncRendisBch($data['rendis'] ?? [], $dniToClienteId, $creditoMap, $presMap));
            }

            if (in_array('correlativos', $sections, true)) {
                $runSection(fn() => $this->syncCorrelativos($meta));
            }

            if ($dryRun) {
                DB::rollBack();
                $this->warn("\n[DRY-RUN] Simulación finalizada correctamente — todos los cambios fueron revertidos.");
            } else {
                $elapsed = round(microtime(true) - $startTime, 2);
                $this->info("\n✓ SINCRONIZACIÓN CHUBUT APLICADA CON ÉXITO EN {$elapsed}s (Ushuaia 100% intacta).");
            }

            return 0;
        } catch (\Throwable $e) {
            if ($dryRun) {
                DB::rollBack();
            }
            $this->error('Error aplicando sincronización Chubut: ' . $e->getMessage());
            $this->line($e->getTraceAsString());
            return 1;
        }
    }

    protected function normalizarTipoCredito(string $term): string
    {
        $term = strtoupper(trim($term));
        if ($term === 'RE' || $term === 'R') return 'R';
        if ($term === 'DE' || $term === 'D') return 'D';
        return 'C';
    }

    protected function keyCreditoDesdeDb(int $idSucursal, string $tipoCredito, string $credito): string
    {
        $tipo = strtoupper(trim($tipoCredito));
        if ($tipo === 'R') return 'RE_' . $credito;
        if ($tipo === 'D') return 'DE_' . $credito;
        if ($idSucursal === 4) return 'I_' . $credito;
        return 'T_' . $credito;
    }

    protected function syncLocalidades(array $rows): void
    {
        $now = now();
        $ins = 0;
        $upd = 0;
        $existentes = DB::table('localidades')->get(['id', 'id_provincia', 'nombre', 'codigo_postal'])->keyBy('id');

        foreach ($rows as [$srcId, $nombre, $cp]) {
            $targetId = $this->conflictMap[(int) $srcId] ?? (int) $srcId;
            $ex = $existentes->get($targetId);
            if (!$ex) {
                DB::table('localidades')->insert([
                    'id'            => $targetId,
                    'id_provincia'  => 1,
                    'nombre'        => $nombre,
                    'codigo_postal' => $cp,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $ins++;
            } elseif ((int) $ex->id_provincia === 1 && ($ex->nombre !== $nombre || $ex->codigo_postal !== $cp)) {
                DB::table('localidades')->where('id', $targetId)->update([
                    'nombre'        => $nombre,
                    'codigo_postal' => $cp,
                    'updated_at'    => $now,
                ]);
                $upd++;
            }
        }
        $this->info("[Localidades] {$ins} creadas, {$upd} actualizadas.");
    }

    protected function syncPresentaciones(array $meta): array
    {
        // IMPORTANTE: En la BD legacy de Chubut (`lamarina.variables.PRESENTACION`), el número guardado
        // (ej. 107) representa el PRÓXIMO lote a presentar (Enero 2027 — Cuota 1 de las compras hechas hoy).
        // En Laravel, en cambio, la presentación activa (`fecha_fin IS NULL`) representa el lote de ESTE MES
        // (ej. 106 = Diciembre 2026, sin mora, y las ventas nuevas de hoy llevan id_presentacion=106 para que
        // su Cuota 1 caiga en 106+1=107 = 1° Mes Próximo). Por eso el lote activo en Laravel es PRESENTACION - 1.
        $presLegacyNext = (int) ($meta['presentacion_actual'] ?? 107);
        $presActual = max(1, $presLegacyNext - 1);
        $fechaPres = (string) ($meta['fecha_pres'] ?? date('Y-m-d'));
        $interes = (float) ($meta['interes'] ?? 0.06);
        $interesMora = (float) ($meta['interes_mora'] ?? 0.06);
        $now = now();

        // Asegurar que NINGUNA otra presentación de Chubut (ni anteriores ni futuras como #107) quede abierta
        DB::table('presentaciones')
            ->where('id_provincia', 1)
            ->where('numero', '!=', $presActual)
            ->whereNull('fecha_fin')
            ->update([
                'fecha_fin'  => $fechaPres,
                'updated_at' => $now,
            ]);

        $maxNum = max(130, $presActual + 20);
        $existentes = DB::table('presentaciones')
            ->where('id_provincia', 1)
            ->pluck('id', 'numero')
            ->toArray();

        $creadas = 0;
        for ($num = 1; $num <= $maxNum; $num++) {
            if (!isset($existentes[$num])) {
                $id = DB::table('presentaciones')->insertGetId([
                    'id_provincia'              => 1,
                    'numero'                    => $num,
                    'fecha_inicio'              => ($num === $presActual) ? $fechaPres : '2020-01-01',
                    'fecha_fin'                 => ($num === $presActual) ? null : $fechaPres,
                    'interes_credito'           => $interes,
                    'interes_mora'              => $interesMora,
                    'primera_cuota_sin_interes' => 1,
                    'created_at'                => $now,
                    'updated_at'                => $now,
                ]);
                $existentes[$num] = $id;
                $creadas++;
            } elseif ($num === $presActual) {
                DB::table('presentaciones')->where('id', $existentes[$num])->update([
                    'fecha_inicio'              => $fechaPres,
                    'fecha_fin'                 => null,
                    'interes_credito'           => $interes,
                    'interes_mora'              => $interesMora,
                    'primera_cuota_sin_interes' => 1,
                    'updated_at'                => $now,
                ]);
            }
        }

        $this->info("[Presentaciones Chubut] Activa en Laravel: #{$presActual} (Este Mes; próximo lote a generar: #{$presLegacyNext}, desde {$fechaPres}), {$creadas} nuevas creadas.");
        return $existentes;
    }

    protected function syncClientes(array $rows, array $locMap): void
    {
        $now = now();
        $existentes = DB::table('clientes')
            ->get(['id', 'dni', 'id_sucursal', 'id_localidad', 'nombre', 'direccion', 'tel1', 'tel2', 'email', 'saldo', 'limite', 'max_cuotas', 'suspendido', 'cbu', 'medio_pago_preferido', 'tipo_haber', 'estado_banco', 'fecha_estado_banco'])
            ->keyBy('dni');

        $insBatch = [];
        $insertados = 0;
        $actualizados = 0;
        $protegidosUsh = 0;

        foreach ($rows as $c) {
            [
                $dni, $nombre, $interior, $locSrc, $dom, $t1, $t2, $mail,
                $saldo, $limite, $maxCuotas, $susp, $obs, $cbu,
                $medioPago, $tipoHaber, $estadoBanco, $fechaEstado, $fechaAlta, $fechaModif
            ] = $c;

            $sucId = $interior ? 4 : 3;
            $locId = $locSrc ? ($locMap[$locSrc] ?? $locSrc) : 306;
            $ex = $existentes->get($dni);

            if ($ex) {
                // GUARDIA ESTRICTA: nunca sobrescribir un cliente perteneciente a Ushuaia (sucursales 1 o 2)
                if (in_array((int) $ex->id_sucursal, [1, 2], true)) {
                    $protegidosUsh++;
                    continue;
                }

                $domVal = $dom ?: 'S/D';
                $t1Val = $t1 ?: 'S/T';
                $changed = (int) $ex->id_sucursal !== $sucId
                    || (int) $ex->id_localidad !== $locId
                    || (string) $ex->nombre !== $nombre
                    || (string) $ex->direccion !== $domVal
                    || (string) $ex->tel1 !== $t1Val
                    || (string) ($ex->tel2 ?? '') !== (string) ($t2 ?? '')
                    || (string) ($ex->email ?? '') !== (string) ($mail ?? '')
                    || abs((float) $ex->saldo - (float) $saldo) > 0.01
                    || abs((float) $ex->limite - (float) $limite) > 0.01
                    || (int) $ex->max_cuotas !== (int) $maxCuotas
                    || (bool) $ex->suspendido !== (bool) $susp
                    || (string) ($ex->cbu ?? '') !== (string) ($cbu ?? '')
                    || (int) $ex->medio_pago_preferido !== (int) $medioPago
                    || (int) $ex->tipo_haber !== (int) $tipoHaber
                    || ($estadoBanco !== null && ((string) ($ex->estado_banco ?? '') !== $estadoBanco || (string) ($ex->fecha_estado_banco ?? '') !== (string) ($fechaEstado ?? '')));

                if (!$changed) {
                    continue;
                }

                $updateData = [
                    'id_sucursal'          => $sucId,
                    'id_localidad'         => $locId,
                    'nombre'               => $nombre,
                    'direccion'            => $domVal,
                    'tel1'                 => $t1Val,
                    'tel2'                 => $t2,
                    'email'                => $mail,
                    'saldo'                => $saldo,
                    'limite'               => $limite,
                    'max_cuotas'           => $maxCuotas,
                    'suspendido'           => (bool) $susp,
                    'obs'                  => $obs,
                    'cbu'                  => $cbu,
                    'medio_pago_preferido' => $medioPago,
                    'tipo_haber'           => $tipoHaber,
                    'updated_at'           => $fechaModif ?: $now,
                ];
                if ($estadoBanco !== null) {
                    $updateData['estado_banco'] = $estadoBanco;
                    $updateData['fecha_estado_banco'] = $fechaEstado;
                }

                DB::table('clientes')->where('id', $ex->id)->update($updateData);
                $actualizados++;
            } else {
                $insBatch[] = [
                    'id_sucursal'          => $sucId,
                    'id_localidad'         => $locId,
                    'nombre'               => $nombre,
                    'dni'                  => $dni,
                    'cuit'                 => null,
                    'nro_cuenta'           => null,
                    'direccion'            => $dom ?: 'S/D',
                    'tel1'                 => $t1 ?: 'S/T',
                    'tel2'                 => $t2,
                    'email'                => $mail,
                    'saldo'                => $saldo,
                    'saldo_a_favor'        => 0.00,
                    'limite'               => $limite,
                    'max_cuotas'           => $maxCuotas,
                    'suspendido'           => (bool) $susp,
                    'obs'                  => $obs,
                    'cbu'                  => $cbu,
                    'medio_pago_preferido' => $medioPago,
                    'tipo_haber'           => $tipoHaber,
                    'estado_banco'         => $estadoBanco,
                    'fecha_estado_banco'   => $fechaEstado,
                    'created_at'           => $fechaAlta ?: $now,
                    'updated_at'           => $fechaModif ?: $now,
                ];
                $insertados++;
                if (count($insBatch) >= 500) {
                    DB::table('clientes')->insert($insBatch);
                    $insBatch = [];
                }
            }
        }

        if (!empty($insBatch)) {
            DB::table('clientes')->insert($insBatch);
        }

        $this->info("[Clientes Chubut] {$insertados} nuevos, {$actualizados} actualizados" . ($protegidosUsh > 0 ? ", {$protegidosUsh} omitidos por pertenecer a Ushuaia." : '.'));
    }

    protected function syncAutorizados(array $rows, array &$dniToClienteId): void
    {
        $now = now();
        $existentes = [];
        foreach (DB::table('cliente_autorizados')->get(['id_titular', 'id_autorizado']) as $er) {
            $existentes[$er->id_titular . '_' . $er->id_autorizado] = true;
        }

        // Asegurar registro Titular (self) para clientes Chubut nuevos
        $chubutIds = DB::table('clientes')->whereIn('id_sucursal', [3, 4])->pluck('id');
        $batch = [];
        $nuevosSelf = 0;
        foreach ($chubutIds as $cid) {
            $k = $cid . '_' . $cid;
            if (!isset($existentes[$k])) {
                $batch[] = [
                    'id_titular'       => $cid,
                    'id_autorizado'    => $cid,
                    'relacion_aut'     => 'Titular',
                    'fecha_autorizado' => null,
                    'limite_aut'       => null,
                    'created_at'       => $now,
                    'updated_at'       => $now,
                ];
                $existentes[$k] = true;
                $nuevosSelf++;
                if (count($batch) >= 500) {
                    DB::table('cliente_autorizados')->insertOrIgnore($batch);
                    $batch = [];
                }
            }
        }

        $nuevosAdic = 0;
        foreach ($rows as [$dniTit, $dniAut, $rel, $fAut, $lim]) {
            $titId = $dniToClienteId[$dniTit] ?? null;
            if (!$titId) continue;

            $autId = $dniToClienteId[$dniAut] ?? null;
            if (!$autId) {
                $autId = DB::table('clientes')->insertGetId([
                    'id_sucursal'   => 3,
                    'id_localidad'  => 306,
                    'nombre'        => 'AUTORIZADO DNI ' . $dniAut,
                    'dni'           => $dniAut,
                    'direccion'     => 'S/D',
                    'tel1'          => 'S/T',
                    'saldo'         => 0.00,
                    'saldo_a_favor' => 0.00,
                    'limite'        => 0.00,
                    'max_cuotas'    => 3,
                    'suspendido'    => 0,
                    'created_at'    => $now,
                    'updated_at'    => $now,
                ]);
                $dniToClienteId[$dniAut] = $autId;
            }

            $k = $titId . '_' . $autId;
            if (!isset($existentes[$k])) {
                $batch[] = [
                    'id_titular'       => $titId,
                    'id_autorizado'    => $autId,
                    'relacion_aut'     => $rel,
                    'fecha_autorizado' => $fAut,
                    'limite_aut'       => $lim,
                    'created_at'       => $fAut ?: $now,
                    'updated_at'       => $fAut ?: $now,
                ];
                $existentes[$k] = true;
                $nuevosAdic++;
                if (count($batch) >= 500) {
                    DB::table('cliente_autorizados')->insertOrIgnore($batch);
                    $batch = [];
                }
            }
        }

        if (!empty($batch)) {
            DB::table('cliente_autorizados')->insertOrIgnore($batch);
        }

        $this->info("[Autorizados] {$nuevosSelf} titulares asegurados, {$nuevosAdic} adicionales nuevos.");
    }

    protected function buildAutLookup(): array
    {
        $lookup = [];
        $rows = DB::table('cliente_autorizados')
            ->join('clientes as t', 'cliente_autorizados.id_titular', '=', 't.id')
            ->leftJoin('clientes as a', 'cliente_autorizados.id_autorizado', '=', 'a.id')
            ->select('cliente_autorizados.id', 't.dni as dni_tit', 'a.dni as dni_aut', 'cliente_autorizados.relacion_aut')
            ->get();

        foreach ($rows as $r) {
            $lookup[$r->dni_tit . '_' . $r->dni_aut] = $r->id;
            if ($r->relacion_aut === 'Titular') {
                $lookup[$r->dni_tit . '_0'] = $r->id;
            }
        }
        return $lookup;
    }

    protected function buildCreditoMap(): array
    {
        $map = [];
        $rows = DB::table('creditos')
            ->whereIn('id_sucursal', [3, 4])
            ->get(['id', 'id_sucursal', 'tipo_credito', 'credito']);

        foreach ($rows as $c) {
            $k = $this->keyCreditoDesdeDb((int) $c->id_sucursal, (string) $c->tipo_credito, (string) $c->credito);
            $map[$k] = (int) $c->id;
        }
        return $map;
    }

    protected function syncCreditos(array $rows, array $dniToClienteId, array $autLookup, array $presMap): void
    {
        $existentes = [];
        foreach (DB::table('creditos')->whereIn('id_sucursal', [3, 4])->get(['id', 'id_sucursal', 'tipo_credito', 'credito', 'id_presentacion', 'fecha_cancelacion']) as $c) {
            $k = $this->keyCreditoDesdeDb((int) $c->id_sucursal, (string) $c->tipo_credito, (string) $c->credito);
            $existentes[$k] = $c;
        }

        $now = now();
        $defaultPresId = $presMap[106] ?? reset($presMap);
        $insBatch = [];
        $insertados = 0;
        $actualizados = 0;
        $presCorregidas = 0;

        foreach ($rows as $v) {
            [$term, $idV, $dni, $autDni, $presOrig, $importe, $cantCuotas, $valCuota, $fCompra, $fBaja] = $v;
            $key = $term . '_' . $idV;
            $idPres = $presMap[$presOrig] ?? $defaultPresId;

            if (isset($existentes[$key])) {
                $ex = $existentes[$key];
                $updates = [];
                if ($ex->fecha_cancelacion !== $fBaja) {
                    $updates['fecha_cancelacion'] = $fBaja;
                }
                if ((int) $ex->id_presentacion !== (int) $idPres && $idPres) {
                    $updates['id_presentacion'] = $idPres;
                    $presCorregidas++;
                }
                if (!empty($updates)) {
                    $updates['updated_at'] = $now;
                    DB::table('creditos')->where('id', $ex->id)->update($updates);
                    $actualizados++;
                }
                continue;
            }

            $clienteId = $dniToClienteId[$dni] ?? null;
            if (!$clienteId) {
                continue;
            }

            $sucId = ($term === 'I') ? 4 : 3;
            $tipoCred = $this->normalizarTipoCredito($term);
            $autId = $autLookup[$dni . '_' . $autDni] ?? ($autLookup[$dni . '_0'] ?? null);

            $insBatch[] = [
                'id_cliente'        => $clienteId,
                'id_sucursal'       => $sucId,
                'id_autorizado'     => $autId,
                'id_presentacion'   => $idPres,
                'credito'           => (string) $idV,
                'tipo_credito'      => $tipoCred,
                'importe_original'  => $importe,
                'cantidad_cuotas'   => $cantCuotas,
                'valor_cuota_ref'   => $valCuota,
                'fecha_credito'     => $fCompra,
                'fecha_cancelacion' => $fBaja,
                'created_at'        => $fCompra . ' 00:00:00',
                'updated_at'        => ($fBaja ?: $fCompra) . ' 00:00:00',
            ];
            $insertados++;

            if (count($insBatch) >= 500) {
                DB::table('creditos')->insert($insBatch);
                $insBatch = [];
            }
        }

        if (!empty($insBatch)) {
            DB::table('creditos')->insert($insBatch);
        }

        $this->info("[Créditos Chubut] {$insertados} nuevos insertados, {$actualizados} actualizados ({$presCorregidas} con lote origen corregido).");
    }

    protected function syncCuotas(array $rows, array $creditoMap): void
    {
        // Recoger solo los id_credito que aparecen en este paquete para indexar cuotas rápido y con poca RAM
        $credIdsEnScope = [];
        foreach ($rows as $q) {
            $k = $q[0] . '_' . $q[1];
            if (isset($creditoMap[$k])) {
                $credIdsEnScope[$creditoMap[$k]] = true;
            }
        }
        $credIdsList = array_keys($credIdsEnScope);

        $existentes = [];
        foreach (array_chunk($credIdsList, 2000) as $chunk) {
            $dbCuotas = DB::table('cuotas')
                ->whereIn('id_credito', $chunk)
                ->get(['id', 'id_credito', 'num_cuota', 'valor_base', 'intereses', 'entrego', 'saldo_actual', 'fecha_cobro', 'medio_pago', 'banco_envio']);
            foreach ($dbCuotas as $dc) {
                $existentes[$dc->id_credito . '_' . $dc->num_cuota] = $dc;
            }
        }

        $now = now();
        $insBatch = [];
        $insertadas = 0;
        $actualizadas = 0;

        foreach ($rows as $q) {
            [$term, $idV, $numCuota, $valBase, $intereses, $entrego, $saldo, $fCobro, $medioPago, $bancoEnvio] = $q;
            $credId = $creditoMap[$term . '_' . $idV] ?? null;
            if (!$credId) {
                continue;
            }

            $ck = $credId . '_' . $numCuota;
            if (isset($existentes[$ck])) {
                $ex = $existentes[$ck];
                $changed = abs((float) $ex->valor_base - $valBase) > 0.01
                    || abs((float) $ex->intereses - $intereses) > 0.01
                    || abs((float) $ex->entrego - $entrego) > 0.01
                    || abs((float) $ex->saldo_actual - $saldo) > 0.01
                    || $ex->fecha_cobro !== $fCobro
                    || $ex->medio_pago !== $medioPago;

                if ($changed) {
                    DB::table('cuotas')->where('id', $ex->id)->update([
                        'valor_base'   => $valBase,
                        'intereses'    => $intereses,
                        'entrego'      => $entrego,
                        'saldo_actual' => $saldo,
                        'fecha_cobro'  => $fCobro,
                        'medio_pago'   => $medioPago,
                        'banco_envio'  => $bancoEnvio,
                        'updated_at'   => $now,
                    ]);
                    $actualizadas++;
                }
                continue;
            }

            $insBatch[] = [
                'id_credito'   => $credId,
                'num_cuota'    => $numCuota,
                'valor_base'   => $valBase,
                'intereses'    => $intereses,
                'entrego'      => $entrego,
                'saldo_actual' => $saldo,
                'fecha_cobro'  => $fCobro,
                'medio_pago'   => $medioPago,
                'banco_envio'  => $bancoEnvio,
                'created_at'   => $now,
                'updated_at'   => $now,
            ];
            $insertadas++;

            if (count($insBatch) >= 1000) {
                DB::table('cuotas')->insert($insBatch);
                $insBatch = [];
            }
        }

        if (!empty($insBatch)) {
            DB::table('cuotas')->insert($insBatch);
        }

        $this->info("[Cuotas Chubut] {$insertadas} nuevas insertadas (incluye RE/DE faltantes), {$actualizadas} actualizadas.");
    }

    protected function syncRecibos(array $rows, array $dniToClienteId, array $creditoMap): void
    {
        $existentes = DB::table('recibos')
            ->whereIn('id_sucursal', [3, 4])
            ->pluck('id', 'numero_recibo')
            ->toArray();

        // Pre-indexar cuotas solo para los créditos referenciados en recibos nuevos
        $nuevos = array_values(array_filter($rows, fn($r) => !isset($existentes[(int) $r['num']])));
        if (empty($nuevos)) {
            $this->info('[Recibos Chubut] 0 nuevos (ya estaban sincronizados).');
            return;
        }

        $credIdsNeeded = [];
        foreach ($nuevos as $rec) {
            foreach ($rec['items'] as $it) {
                $cid = $creditoMap[$it[0] . '_' . $it[1]] ?? null;
                if ($cid) $credIdsNeeded[$cid] = true;
            }
        }
        $cuotaLookup = [];
        foreach (array_chunk(array_keys($credIdsNeeded), 1000) as $chunk) {
            foreach (DB::table('cuotas')->whereIn('id_credito', $chunk)->get(['id', 'id_credito', 'num_cuota']) as $q) {
                $cuotaLookup[$q->id_credito . '_' . $q->num_cuota] = $q->id;
            }
        }

        $detBatch = [];
        $insRec = 0;
        foreach ($nuevos as $rec) {
            $num = (int) $rec['num'];
            $cliId = $dniToClienteId[$rec['dni']] ?? 1;
            $sucId = ($rec['term'] === 'I') ? 4 : 3;
            $total = 0.0;
            foreach ($rec['items'] as $it) {
                $total += (float) $it[3];
            }
            $medio = ((int) $rec['tipo'] === 2) ? 'Tarjeta de Débito' : 'Efectivo';

            $recId = DB::table('recibos')->insertGetId([
                'id_sucursal'   => $sucId,
                'id_cliente'    => $cliId,
                'id_user'       => 1,
                'numero_recibo' => $num,
                'fecha'         => $rec['fecha'],
                'importe_total' => round($total, 2),
                'medio_pago'    => $medio,
                'observaciones' => "Sincronización Chubut recibo #{$num}",
                'anulado'       => false,
                'created_at'    => $rec['fecha'],
                'updated_at'    => $rec['fecha'],
            ]);
            $insRec++;

            foreach ($rec['items'] as [$t, $idV, $nC, $imp]) {
                $cId = $creditoMap[$t . '_' . $idV] ?? null;
                $qId = $cId ? ($cuotaLookup[$cId . '_' . $nC] ?? null) : null;
                $detBatch[] = [
                    'id_recibo'      => $recId,
                    'id_credito'     => $cId,
                    'id_cuota'       => $qId,
                    'num_cuota'      => $nC,
                    'concepto'       => "Cuota {$nC} - Crédito {$t}-{$idV}",
                    'importe'        => $imp,
                    'saldo_anterior' => $imp,
                    'saldo_nuevo'    => 0.00,
                    'created_at'     => $rec['fecha'],
                    'updated_at'     => $rec['fecha'],
                ];
                if (count($detBatch) >= 500) {
                    DB::table('recibo_detalles')->insert($detBatch);
                    $detBatch = [];
                }
            }
        }

        if (!empty($detBatch)) {
            DB::table('recibo_detalles')->insert($detBatch);
        }

        $this->info("[Recibos Chubut] {$insRec} recibos nuevos importados.");
    }

    protected function syncNovedades(array $rows, array $dniToClienteId): void
    {
        if (empty($rows)) {
            $this->info('[Novedades Chubut] 0 registros en paquete.');
            return;
        }

        $existentes = [];
        foreach (DB::table('cliente_novedades')->where('origen_accion', 'historico_chubut')->where('created_at', '>=', '2026-08-01')->get(['id_cliente', 'created_at', 'mensaje']) as $e) {
            $existentes[$e->id_cliente . '|' . substr((string) $e->created_at, 0, 19) . '|' . md5((string) $e->mensaje)] = true;
        }

        $batch = [];
        $ins = 0;
        foreach ($rows as [$dni, $msg, $fecha, $tipo, $metodo]) {
            $cliId = $dniToClienteId[$dni] ?? null;
            if (!$cliId) continue;

            $sig = $cliId . '|' . substr($fecha, 0, 19) . '|' . md5($msg);
            if (isset($existentes[$sig])) continue;

            $batch[] = [
                'id_cliente'     => $cliId,
                'user_id'        => 1,
                'usuario_nombre' => 'Sistema Chubut',
                'mensaje'        => $msg,
                'origen_accion'  => 'historico_chubut',
                'tipo'           => $tipo,
                'metodo'         => $metodo,
                'created_at'     => $fecha,
                'updated_at'     => $fecha,
            ];
            $existentes[$sig] = true;
            $ins++;

            if (count($batch) >= 500) {
                DB::table('cliente_novedades')->insert($batch);
                $batch = [];
            }
        }

        if (!empty($batch)) {
            DB::table('cliente_novedades')->insert($batch);
        }

        $this->info("[Novedades Chubut] {$ins} novedades nuevas insertadas.");
    }

    /**
     * Importa de forma idempotente las devoluciones BCH 2026 (rendis) agrupadas por mes (YYYY-MM)
     * en `envios_bancarios` + `envios_bancarios_items` y actualiza `cuotas.estado_bancario` + `fecha_ultimo_envio`.
     */
    protected function syncRendisBch(array $rows, array $dniToClienteId, array $creditoMap, array $presMap): void
    {
        if (empty($rows)) {
            $this->info('[Rendis BCH] 0 registros en paquete.');
            return;
        }

        // Agrupar por mes YYYY-MM
        $porMes = [];
        $ultimoPorCuotaKey = [];
        $credIdsNeeded = [];

        foreach ($rows as $r) {
            [$term, $idV, $numC, $dni, $fecha, $valor, $estado] = $r;
            $ym = substr($fecha, 0, 7);
            $porMes[$ym][] = $r;

            $credId = $creditoMap[$term . '_' . $idV] ?? null;
            if ($credId) {
                $credIdsNeeded[$credId] = true;
                $ck = $credId . '_' . $numC;
                if (!isset($ultimoPorCuotaKey[$ck]) || $fecha >= $ultimoPorCuotaKey[$ck]['fecha']) {
                    $ultimoPorCuotaKey[$ck] = ['fecha' => $fecha, 'estado' => $estado];
                }
            }
        }

        // Lookup cuota_id por (id_credito, num_cuota)
        $cuotaLookup = [];
        foreach (array_chunk(array_keys($credIdsNeeded), 2000) as $chunk) {
            foreach (DB::table('cuotas')->whereIn('id_credito', $chunk)->get(['id', 'id_credito', 'num_cuota']) as $q) {
                $cuotaLookup[$q->id_credito . '_' . $q->num_cuota] = $q->id;
            }
        }

        // Lookup CBU de clientes
        $cbuMap = DB::table('clientes')->whereIn('id_sucursal', [3, 4])->pluck('cbu', 'id')->toArray();

        $mesesCreados = 0;
        $itemsInsertados = 0;
        $now = now();

        ksort($porMes);
        foreach ($porMes as $periodo => $mesRows) {
            // Idempotencia: si ya existe envío BCH conciliado para este período con registros, omitir
            $yaExiste = EnvioBancario::where('banco', 'BCH')
                ->where('periodo', $periodo)
                ->where('cantidad_registros', '>', 0)
                ->exists();

            if ($yaExiste) {
                continue;
            }

            $fechaMes = $mesRows[count($mesRows) - 1][4];
            $envio = EnvioBancario::create([
                'banco'              => 'BCH',
                'id_provincia'       => 1,
                'id_presentacion'    => null,
                'lote_numero'        => null,
                'periodo'            => $periodo,
                'modalidad'          => 'por_credito',
                'fecha_envio'        => $fechaMes,
                'fecha_presentacion' => $fechaMes,
                'fecha_devolucion'   => $fechaMes,
                'estado'             => 'conciliado',
                'fecha_confirmacion' => $fechaMes . ' 12:00:00',
                'cantidad_registros' => 0,
                'importe_enviado'    => 0,
                'importe_cobrado'    => 0,
                'importe_rechazado'  => 0,
                'id_usuario'         => 1,
                'observaciones'      => "Histórico rendis Banco del Chubut ({$periodo}) sincronizado desde lamarina",
            ]);
            $mesesCreados++;

            $batch = [];
            foreach ($mesRows as [$term, $idV, $numC, $dni, $fecha, $valor, $estado]) {
                $cliId = $dniToClienteId[$dni] ?? null;
                if (!$cliId) continue;

                $credId = $creditoMap[$term . '_' . $idV] ?? null;
                $cuotaId = $credId ? ($cuotaLookup[$credId . '_' . $numC] ?? null) : null;
                $esAce = ($estado === 'ACE');

                $ident = ($term === 'RE' ? 'RE-' : ($term === 'I' ? 'IN-' : 'TW-')) . $idV;
                $snap = [[
                    'cuota_id'      => $cuotaId,
                    'credito_id'    => $credId,
                    'credito_num'   => (string) $idV,
                    'identificador' => $ident,
                    'num_cuota'     => $numC,
                    'importe'       => $valor,
                ]];

                $batch[] = [
                    'id_envio'                 => $envio->id,
                    'id_cliente'               => $cliId,
                    'id_credito'               => $credId,
                    'id_cuota'                 => $cuotaId,
                    'cuotas_enviadas'          => json_encode($snap),
                    'nro_cuenta_banco'         => null,
                    'cbu'                      => $cbuMap[$cliId] ?? null,
                    'importe_enviado'          => $valor,
                    'resultado'                => $esAce ? 'cobrado' : 'rechazado',
                    'codigo_motivo'            => $estado,
                    'motivo_descripcion'       => EnvioBancarioItem::describirMotivo($estado),
                    'importe_cobrado'          => $esAce ? $valor : 0,
                    'importe_a_favor_generado' => 0,
                    'mora_condonada'           => 0,
                    'fecha_resultado'          => $fecha,
                    'referencia_externa'       => $term . '_' . $idV . '_' . $numC,
                    'created_at'               => $now,
                    'updated_at'               => $now,
                ];
                $itemsInsertados++;

                if (count($batch) >= 1000) {
                    DB::table('envios_bancarios_items')->insert($batch);
                    $batch = [];
                }
            }

            if (!empty($batch)) {
                DB::table('envios_bancarios_items')->insert($batch);
            }

            $envio->recalcularTotales();
        }

        // Actualizar estado_bancario + fecha_ultimo_envio en cuotas agrupado por (estado, fecha) con whereIn (10x más rápido)
        $groupedUpdates = [];
        $cuotasMarcadas = 0;
        foreach ($ultimoPorCuotaKey as $ck => $info) {
            $qId = $cuotaLookup[$ck] ?? null;
            if (!$qId) continue;
            $gKey = $info['estado'] . '|' . $info['fecha'];
            $groupedUpdates[$gKey]['estado'] = $info['estado'];
            $groupedUpdates[$gKey]['fecha'] = $info['fecha'];
            $groupedUpdates[$gKey]['ids'][] = $qId;
            $cuotasMarcadas++;
        }

        foreach ($groupedUpdates as $grp) {
            foreach (array_chunk($grp['ids'], 1000) as $chunk) {
                DB::table('cuotas')->whereIn('id', $chunk)->update([
                    'banco_envio'        => 'BCH',
                    'estado_bancario'    => $grp['estado'],
                    'fecha_ultimo_envio' => $grp['fecha'],
                ]);
            }
        }

        $this->info("[Rendis BCH 2026] {$mesesCreados} meses creados ({$itemsInsertados} registros históricos) y {$cuotasMarcadas} cuotas actualizadas con estado_bancario.");
    }

    protected function syncCorrelativos(array $meta): void
    {
        $ultimoRec = (int) ($meta['ultimo_recibo'] ?? 0);
        if ($ultimoRec > 0) {
            DB::table('sucursales')->where('id', 3)->update(['ultimo_recibo' => $ultimoRec]);
        }

        foreach ($meta['terminales'] ?? [] as $t) {
            $idTerm = strtoupper(trim((string) ($t['ID_TERMINAL'] ?? '')));
            $maxV = (int) ($t['ID_VENTA_TERMINAL'] ?? 0);
            if ($idTerm === '' || $maxV <= 0) continue;

            $sucId = ($idTerm === 'I') ? 4 : 3;
            $tipoNorm = $this->normalizarTipoCredito($idTerm);

            DB::table('sucursal_indices')->updateOrInsert(
                ['id_sucursal' => $sucId, 'tipo_credito' => $tipoNorm],
                ['ultimo_indice' => $maxV, 'updated_at' => now()]
            );
        }

        $this->info("[Correlativos] Último recibo TW = #{$ultimoRec} e índices de terminales T/I/RE/DE actualizados.");
    }
}
