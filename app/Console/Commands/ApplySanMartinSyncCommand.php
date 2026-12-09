<?php

namespace App\Console\Commands;

use App\Models\ClienteAutorizado;
use App\Models\Presentacion;
use App\Models\Sucursal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ApplySanMartinSyncCommand extends Command
{
    protected $signature = 'app:apply-san-martin-sync
                            {file? : Ruta al archivo san_martin_sync.json.gz (por defecto storage/app/san_martin_sync.json.gz)}
                            {--sections=all : Secciones a aplicar: all, o separadas por coma (productos,stock,clientes,creditos,ventas,pagos)}
                            {--dry-run : Simula la sincronización y muestra los cambios sin modificar la base de datos}';

    protected $description = 'Aplica un paquete .json.gz exportado desde db.mdb EXCLUSIVAMENTE para la sucursal Ushuaia - San Martín (US), sin tocar Antártida ni Trelew';

    protected array $personaToClienteId = [];

    public function handle(): int
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        $startTime = microtime(true);
        $filePath = $this->argument('file') ?: storage_path('app/san_martin_sync.json.gz');
        $dryRun = (bool) $this->option('dry-run');
        $sectionsOpt = strtolower(trim((string) ($this->option('sections') ?: 'all')));
        $sections = $sectionsOpt === 'all'
            ? ['productos', 'stock', 'clientes', 'creditos', 'ventas', 'pagos']
            : array_map('trim', explode(',', $sectionsOpt));

        if (!file_exists($filePath)) {
            $this->error("No se encontró el archivo de sincronización en: {$filePath}");
            return 1;
        }

        // Identificar estrictamente la sucursal Ushuaia - San Martín (código US)
        $sucursal = Sucursal::where('codigo_sucursal', 'US')->first();
        if (!$sucursal) {
            $this->error('No se encontró la sucursal Ushuaia - San Martín (codigo_sucursal = US) en la base de datos.');
            return 1;
        }
        $idSucursal = (int) $sucursal->id;

        $this->info('==================================================================');
        $this->info('  SINCRONIZACIÓN QUIRÚRGICA — SOLO SUCURSAL SAN MARTÍN (USHUAIA)');
        $this->info("  Sucursal destino : #{$idSucursal} ({$sucursal->nombre} / {$sucursal->codigo_sucursal})");
        $this->info("  Archivo          : {$filePath}");
        $this->info('  Secciones        : ' . implode(', ', $sections));
        $this->info('  Modo             : ' . ($dryRun ? 'SIMULACIÓN (--dry-run, sin cambios en BD)' : 'APLICACIÓN REAL'));
        $this->info('==================================================================');
        $this->line('  * Garantía: NO se modifican datos de Antártida (UA), Trelew (TW) ni Interior (IN).');

        $raw = file_get_contents($filePath);
        if (str_ends_with(strtolower($filePath), '.gz')) {
            $raw = gzdecode($raw);
            if ($raw === false) {
                $this->error('No se pudo descomprimir el archivo .gz.');
                return 1;
            }
        }

        $data = json_decode($raw, true);
        if (!is_array($data)) {
            $this->error('El archivo JSON es inválido: ' . json_last_error_msg());
            return 1;
        }

        $meta = $data['meta'] ?? [];
        $this->info('  Paquete generado : ' . ($meta['generated_at'] ?? '-') . ' (db.mdb mtime: ' . ($meta['source_mtime'] ?? '-') . ')');

        DB::disableQueryLog();

        try {
            if (in_array('productos', $sections, true)) {
                $this->syncProductos($data, $dryRun);
            }

            if (in_array('stock', $sections, true)) {
                $this->syncStockSanMartin($data['productos'] ?? [], $idSucursal, $dryRun);
            }

            if (in_array('clientes', $sections, true)) {
                $this->syncClientesSanMartin($data['clientes'] ?? [], $idSucursal, $dryRun);
            }

            if (in_array('creditos', $sections, true)) {
                $this->syncCreditosSanMartin(
                    $data['lotes_tdf'] ?? [],
                    $data['creditos'] ?? [],
                    $data['clientes'] ?? [],
                    $idSucursal,
                    $dryRun
                );
            }

            if (in_array('ventas', $sections, true) && !empty($data['ventas'])) {
                $this->syncVentasSanMartin(
                    $data['ventas'],
                    $data['clientes'] ?? [],
                    $idSucursal,
                    $dryRun
                );
            }

            if (in_array('pagos', $sections, true) && !empty($data['pagos_ctacte'])) {
                $this->syncPagosCtaCteSanMartin(
                    $data['pagos_ctacte'],
                    $data['clientes'] ?? [],
                    $idSucursal,
                    $dryRun
                );
            }
        } catch (\Throwable $e) {
            $this->error('Error durante la sincronización: ' . $e->getMessage());
            $this->error($e->getTraceAsString());
            return 1;
        }

        $elapsed = round(microtime(true) - $startTime, 2);
        $this->newLine();
        $this->info('✓ ' . ($dryRun ? 'SIMULACIÓN COMPLETADA' : 'SINCRONIZACIÓN APLICADA EXITOSAMENTE') . " EN {$elapsed}s.");
        return 0;
    }

    protected function syncProductos(array $data, bool $dryRun): void
    {
        $this->info("\n--- 1/4 PRODUCTOS, PRECIOS, CATEGORÍAS Y SUBCATEGORÍAS ---");
        $now = now()->toDateTimeString();

        $categorias = $data['categorias'] ?? [];
        $subcategorias = $data['subcategorias'] ?? [];
        $productos = $data['productos'] ?? [];

        $existingCats = DB::table('productos_categorias')->pluck('nombre', 'id')->toArray();
        $existingSubs = DB::table('productos_subcategorias')->pluck('nombre', 'id')->toArray();
        $validProvIds = DB::table('proveedores')->pluck('id')->flip()->toArray();

        $catIdsValidos = array_flip(array_keys($existingCats));
        $subIdsValidos = array_flip(array_keys($existingSubs));

        if (!$dryRun) {
            foreach ($categorias as $c) {
                DB::table('productos_categorias')->updateOrInsert(
                    ['id' => (int) $c['id']],
                    ['nombre' => $c['nombre'], 'updated_at' => $now, 'created_at' => $now]
                );
                $catIdsValidos[(int) $c['id']] = true;
            }
            foreach ($subcategorias as $s) {
                DB::table('productos_subcategorias')->updateOrInsert(
                    ['id' => (int) $s['id']],
                    ['nombre' => $s['nombre'], 'updated_at' => $now, 'created_at' => $now]
                );
                $subIdsValidos[(int) $s['id']] = true;
            }
        } else {
            foreach ($categorias as $c) {
                $catIdsValidos[(int) $c['id']] = true;
            }
            foreach ($subcategorias as $s) {
                $subIdsValidos[(int) $s['id']] = true;
            }
        }

        $existingProds = DB::table('productos')
            ->get(['codigo', 'descripcion', 'precio_costo', 'precio_venta'])
            ->keyBy('codigo');

        $nuevos = 0;
        $actualizados = 0;
        $sinCambios = 0;
        $batch = [];

        foreach ($productos as $p) {
            $codigo = (string) $p['codigo'];
            $ex = $existingProds->get($codigo);

            if (!$ex) {
                $nuevos++;
            } else {
                $cambioPrecio = abs((float) $ex->precio_venta - (float) $p['precio_venta']) > 0.009
                    || abs((float) $ex->precio_costo - (float) $p['precio_costo']) > 0.009
                    || trim((string) $ex->descripcion) !== trim((string) $p['descripcion']);
                if ($cambioPrecio) {
                    $actualizados++;
                } else {
                    $sinCambios++;
                }
            }

            if ($dryRun) {
                continue;
            }

            $catId = ($p['categoria_id'] && isset($catIdsValidos[(int) $p['categoria_id']])) ? (int) $p['categoria_id'] : null;
            $subId = ($p['subcategoria_id'] && isset($subIdsValidos[(int) $p['subcategoria_id']])) ? (int) $p['subcategoria_id'] : null;
            $provId = ($p['proveedor_id'] && isset($validProvIds[(int) $p['proveedor_id']])) ? (int) $p['proveedor_id'] : null;

            $batch[] = [
                'codigo'                   => $codigo,
                'codigo_barra'             => $p['codigo_barra'] ?: $codigo,
                'descripcion'              => $p['descripcion'],
                'categoria_id'             => $catId,
                'subcategoria_id'          => $subId,
                'proveedor_id'             => $provId,
                'precio_costo'             => (float) $p['precio_costo'],
                'precio_venta'             => (float) $p['precio_venta'],
                'stock_minimo'             => 2.00,
                'unidad_medida'            => 'UNIDAD',
                'observaciones'            => $p['observaciones'],
                'activo'                   => 1,
                'controla_stock'           => (int) $p['controla_stock'],
                'total_ventas_unidades'    => 0.00,
                'total_ventas_operaciones' => 0,
                'fecha_alta'               => $p['fecha_alta'],
                'fecha_ultima_venta'       => $p['fecha_ultima_venta'],
                'fecha_ultima_compra'      => $p['fecha_ultima_compra'],
                'fecha_modificacion'       => $p['fecha_modificacion'],
                'created_at'               => $now,
                'updated_at'               => $now,
            ];

            if (count($batch) >= 1000) {
                DB::table('productos')->upsert($batch, ['codigo'], [
                    'codigo_barra', 'descripcion', 'categoria_id', 'subcategoria_id', 'proveedor_id',
                    'precio_costo', 'precio_venta', 'observaciones', 'controla_stock',
                    'fecha_alta', 'fecha_ultima_venta', 'fecha_ultima_compra', 'fecha_modificacion', 'updated_at',
                ]);
                $batch = [];
            }
        }

        if (!$dryRun && !empty($batch)) {
            DB::table('productos')->upsert($batch, ['codigo'], [
                'codigo_barra', 'descripcion', 'categoria_id', 'subcategoria_id', 'proveedor_id',
                'precio_costo', 'precio_venta', 'observaciones', 'controla_stock',
                'fecha_alta', 'fecha_ultima_venta', 'fecha_ultima_compra', 'fecha_modificacion', 'updated_at',
            ]);
        }

        $this->info("✓ Productos: {$nuevos} nuevos, {$actualizados} con cambios de precio/costo/descripción, {$sinCambios} sin cambios (total paquete: " . count($productos) . ').');
    }

    protected function syncStockSanMartin(array $productos, int $idSucursal, bool $dryRun): void
    {
        $this->info("\n--- 2/4 STOCK EXCLUSIVO DE SUCURSAL SAN MARTÍN (sucursal_id = {$idSucursal}) ---");
        $now = now()->toDateTimeString();

        $codeToId = DB::table('productos')->pluck('id', 'codigo')->toArray();
        $existingStock = DB::table('productos_stock')
            ->where('sucursal_id', $idSucursal)
            ->get(['producto_id', 'stock', 'precio_venta'])
            ->keyBy('producto_id');

        $nuevos = 0;
        $actualizados = 0;
        $sinCambios = 0;
        $sinProducto = 0;
        $batch = [];

        foreach ($productos as $p) {
            $codigo = (string) $p['codigo'];
            $prodId = $codeToId[$codigo] ?? null;

            if (!$prodId) {
                $sinProducto++;
                continue;
            }

            $stockNuevo = round((float) ($p['stock_san_martin'] ?? 0), 2);
            $precioNuevo = round((float) ($p['precio_venta'] ?? 0), 2);
            $ex = $existingStock->get($prodId);

            if (!$ex) {
                $nuevos++;
            } elseif (abs((float) $ex->stock - $stockNuevo) > 0.009 || abs((float) ($ex->precio_venta ?? 0) - $precioNuevo) > 0.009) {
                $actualizados++;
            } else {
                $sinCambios++;
                continue;
            }

            if ($dryRun) {
                continue;
            }

            $batch[] = [
                'producto_id'  => $prodId,
                'sucursal_id'  => $idSucursal,
                'stock'        => $stockNuevo,
                'stock_minimo' => 2.00,
                'punto_compra' => 5.00,
                'precio_venta' => $precioNuevo,
                'ubicacion'    => 'Ushuaia - San Martín',
                'created_at'   => $now,
                'updated_at'   => $now,
            ];

            if (count($batch) >= 1000) {
                DB::table('productos_stock')->upsert($batch, ['producto_id', 'sucursal_id'], [
                    'stock', 'precio_venta', 'ubicacion', 'updated_at',
                ]);
                $batch = [];
            }
        }

        if (!$dryRun && !empty($batch)) {
            DB::table('productos_stock')->upsert($batch, ['producto_id', 'sucursal_id'], [
                'stock', 'precio_venta', 'ubicacion', 'updated_at',
            ]);
        }

        $this->info("✓ Stock San Martín (ID {$idSucursal}): {$nuevos} nuevos, {$actualizados} actualizados, {$sinCambios} sin cambios" . ($sinProducto > 0 ? ", {$sinProducto} sin producto previo (dry-run)" : '') . '.');
    }

    protected function syncClientesSanMartin(array $clientes, int $idSucursal, bool $dryRun): void
    {
        $this->info("\n--- 3/4 CLIENTES DE SUCURSAL SAN MARTÍN (id_sucursal = {$idSucursal}) ---");
        $now = now()->toDateTimeString();

        $localidadesMap = [
            'USHUAIA'      => 310,
            'TOLHUIN'      => 311,
            'RIO GRANDE'   => 313,
            'RÍO GRANDE'   => 313,
            'BUENOS AIRES' => 314,
            'CABA'         => 314,
        ];
        // Verificar localidad por defecto válida en la BD destino
        $validLocIds = DB::table('localidades')->pluck('id')->flip()->toArray();
        $defaultLocId = isset($validLocIds[310]) ? 310 : (int) (DB::table('localidades')->where('nombre', 'like', '%Ushuaia%')->value('id') ?: array_key_first($validLocIds));

        // Pre-cargar clientes existentes de BD destino
        $byMdbId = [];
        $byDni = [];
        foreach (DB::table('clientes')->get(['id', 'id_sucursal', 'dni', 'obs', 'nombre', 'direccion', 'tel1', 'tel2', 'email', 'limite', 'saldo', 'nro_cuenta', 'cbu', 'trabajo', 'suspendido', 'cuit']) as $c) {
            if ($c->obs && preg_match('/MDB IDPERSONA:\s*(\d+)/', $c->obs, $m)) {
                $byMdbId[(int) $m[1]] = $c;
            }
            if ($c->dni !== null && $c->dni !== '') {
                $dniNorm = ltrim((string) $c->dni, '0') ?: '0';
                $byDni[$dniNorm] = $c;
            }
        }

        $insertados = 0;
        $actualizados = 0;
        $omitidosOtraSuc = 0;
        $autorizados = 0;

        $run = function () use (
            $clientes,
            $idSucursal,
            $localidadesMap,
            $validLocIds,
            $defaultLocId,
            &$byMdbId,
            &$byDni,
            &$insertados,
            &$actualizados,
            &$omitidosOtraSuc,
            &$autorizados,
            $dryRun,
            $now
        ) {
            foreach ($clientes as $cl) {
                $idPersona = (int) $cl['id_persona'];
                // Omitir registros de prueba inválidos del MDB (ej. 1574 IRMA SANCHEZ que colisiona DNI con OCHOA ERIKA VANINA)
                if ($idPersona === 1574) {
                    $omitidosOtraSuc++;
                    continue;
                }
                $dniRaw = preg_replace('/[^0-9]/', '', (string) $cl['dni']);
                $dni = ltrim($dniRaw, '0') ?: '0';
                $locId = $localidadesMap[$cl['localidad'] ?? ''] ?? $defaultLocId;
                if (!isset($validLocIds[$locId])) {
                    $locId = $defaultLocId;
                }

                $target = $byMdbId[$idPersona] ?? null;
                if (!$target && strlen($dni) >= 6 && isset($byDni[$dni])) {
                    $cand = $byDni[$dni];
                    $candMdbId = ($cand->obs && preg_match('/MDB IDPERSONA:\s*(\d+)/', (string) $cand->obs, $mm))
                        ? (int) $mm[1]
                        : null;
                    if ((int) $cand->id_sucursal === $idSucursal) {
                        // Solo vincular por DNI si el cliente existente NO pertenece ya a otro IDPERSONA distinto del MDB
                        if ($candMdbId === null || $candMdbId === $idPersona) {
                            $target = $cand;
                        }
                    } else {
                        // El DNI pertenece a otra sucursal (ej. Trelew) — NO sobrescribir ni cambiar sucursal
                        $this->personaToClienteId[$idPersona] = (int) $cand->id;
                        $omitidosOtraSuc++;
                        continue;
                    }
                }
                if (!$target && strlen($dni) < 6) {
                    // Registro genérico o proveedor sin DNI real (ej: 0, 1, 123): no crear clientes basura
                    $omitidosOtraSuc++;
                    continue;
                }

                if ($target) {
                    // Actualizar SOLO campos sincronizables (preservando saldo_a_favor, max_cuotas, id_sucursal)
                    $upd = [
                        'nombre'       => $cl['nombre'],
                        'direccion'    => $cl['direccion'] !== '' ? $cl['direccion'] : $target->direccion,
                        'id_localidad' => $locId,
                        'tel1'         => $cl['tel1'] !== '' ? $cl['tel1'] : $target->tel1,
                        'tel2'         => $cl['tel2'] !== '' ? $cl['tel2'] : $target->tel2,
                        'email'        => $cl['email'] !== '' ? $cl['email'] : $target->email,
                        'cuit'         => $cl['cuit'] ?: $target->cuit,
                        'limite'       => ((float) $cl['limite'] > 0) ? (float) $cl['limite'] : (float) $target->limite,
                        'saldo'        => (float) $cl['saldo'],
                        'nro_cuenta'   => $cl['nro_cuenta'] !== '' ? $cl['nro_cuenta'] : $target->nro_cuenta,
                        'cbu'          => ($target->cbu ?: ($cl['cbu'] ?: null)),
                        'trabajo'      => ($target->trabajo ?: ($cl['trabajo'] !== '' ? $cl['trabajo'] : null)),
                        'suspendido'   => (int) $cl['suspendido'],
                        'obs'          => $cl['obs'],
                        'updated_at'   => $now,
                    ];

                    if (!$dryRun) {
                        DB::table('clientes')->where('id', $target->id)->update($upd);
                    }
                    $clienteId = (int) $target->id;
                    $actualizados++;
                } else {
                    // Asegurar DNI único en caso de duplicados dentro del propio db.mdb
                    $dniInsert = (ctype_digit($dni) && $dni !== '0') ? $dni : (string) (90000000 + $idPersona);
                    if (isset($byDni[$dniInsert])) {
                        $dniInsert = (string) (90000000 + $idPersona);
                        while (isset($byDni[$dniInsert])) {
                            $dniInsert = (string) ((int) $dniInsert + 1);
                        }
                    }

                    $ins = [
                        'id_sucursal'          => $idSucursal,
                        'id_localidad'         => $locId,
                        'nombre'               => $cl['nombre'],
                        'dni'                  => $dniInsert,
                        'cuit'                 => $cl['cuit'],
                        'direccion'            => $cl['direccion'] !== '' ? $cl['direccion'] : 'Sin dirección',
                        'tel1'                 => $cl['tel1'] !== '' ? $cl['tel1'] : '0',
                        'tel2'                 => $cl['tel2'] !== '' ? $cl['tel2'] : null,
                        'email'                => $cl['email'] !== '' ? $cl['email'] : null,
                        'saldo'                => (float) $cl['saldo'],
                        'saldo_a_favor'        => 0.00,
                        'limite'               => ((float) $cl['limite'] > 0) ? (float) $cl['limite'] : 500000.00,
                        'max_cuotas'           => 4,
                        'medio_pago_preferido' => 0,
                        'suspendido'           => (int) $cl['suspendido'],
                        'nro_cuenta'           => $cl['nro_cuenta'] !== '' ? $cl['nro_cuenta'] : null,
                        'cbu'                  => $cl['cbu'],
                        'trabajo'              => $cl['trabajo'] !== '' ? $cl['trabajo'] : null,
                        'obs'                  => $cl['obs'],
                        'created_at'           => $now,
                        'updated_at'           => $now,
                    ];

                    if (!$dryRun) {
                        $clienteId = (int) DB::table('clientes')->insertGetId($ins);
                    } else {
                        $clienteId = -$idPersona;
                    }

                    $stub = (object) array_merge($ins, ['id' => $clienteId]);
                    $byMdbId[$idPersona] = $stub;
                    $byDni[$dniInsert] = $stub;
                    $insertados++;
                }

                $this->personaToClienteId[$idPersona] = $clienteId;

                if (!empty($cl['adicional']) && !$dryRun && $clienteId > 0) {
                    $relacion = mb_substr('Adicional: ' . $cl['adicional'] . (!empty($cl['dni_adicional']) ? " (DNI {$cl['dni_adicional']})" : ''), 0, 250);
                    ClienteAutorizado::updateOrCreate(
                        ['id_titular' => $clienteId, 'id_autorizado' => $clienteId],
                        [
                            'relacion_aut'     => $relacion,
                            'fecha_autorizado' => now()->toDateString(),
                            'limite_aut'       => ((float) $cl['limite'] > 0) ? (float) $cl['limite'] : 500000.00,
                        ]
                    );
                    $autorizados++;
                }
            }
        };

        if ($dryRun) {
            $run();
        } else {
            DB::transaction($run);
        }

        $this->info("✓ Clientes San Martín: {$insertados} nuevos, {$actualizados} actualizados, {$omitidosOtraSuc} vinculados sin tocar otra sucursal, {$autorizados} adicionales.");
    }

    protected function syncCreditosSanMartin(array $lotesTdf, array $creditos, array $clientesData, int $idSucursal, bool $dryRun): void
    {
        $this->info("\n--- 4/4 CRÉDITOS PERSONALES Y CUOTAS DE SAN MARTÍN (id_sucursal = {$idSucursal}) ---");
        $now = now()->toDateTimeString();

        // 1. Asegurar mapa persona -> clienteId si la sección clientes no corrió antes
        if (empty($this->personaToClienteId)) {
            $byDni = [];
            foreach (DB::table('clientes')->get(['id', 'dni', 'obs']) as $c) {
                if ($c->obs && preg_match('/MDB IDPERSONA:\s*(\d+)/', $c->obs, $m)) {
                    $this->personaToClienteId[(int) $m[1]] = (int) $c->id;
                }
                if ($c->dni) {
                    $byDni[(string) $c->dni] = (int) $c->id;
                }
            }
            foreach ($clientesData as $cl) {
                $idp = (int) $cl['id_persona'];
                if (!isset($this->personaToClienteId[$idp]) && isset($byDni[(string) $cl['dni']])) {
                    $this->personaToClienteId[$idp] = $byDni[(string) $cl['dni']];
                }
            }
        }

        // 2. Sincronizar lotes TDF faltantes (id_provincia = 2) SIN sobrescribir tasas de lotes existentes
        $presExistentes = DB::table('presentaciones')
            ->where('id_provincia', 2)
            ->pluck('id', 'numero')
            ->toArray();

        $ymToPresId = [];
        $lotesNuevos = 0;

        foreach ($lotesTdf as $lote) {
            $num = (int) $lote['numero'];
            if (!isset($presExistentes[$num])) {
                $lotesNuevos++;
                if (!$dryRun) {
                    // Cerrar el lote abierto anterior solo si estamos abriendo un lote más reciente
                    if ($lote['fecha_fin'] === null) {
                        DB::table('presentaciones')
                            ->where('id_provincia', 2)
                            ->whereNull('fecha_fin')
                            ->where('numero', '<', $num)
                            ->update([
                                'fecha_fin'  => date('Y-m-d', strtotime($lote['fecha_inicio'] . ' -1 day')),
                                'updated_at' => $now,
                            ]);
                    }
                    $newId = (int) DB::table('presentaciones')->insertGetId([
                        'id_provincia'              => 2,
                        'numero'                    => $num,
                        'fecha_inicio'              => $lote['fecha_inicio'],
                        'fecha_fin'                 => $lote['fecha_fin'],
                        'interes_credito'           => 0.00,
                        'interes_mora'              => 0.00,
                        'primera_cuota_sin_interes' => 1,
                        'created_at'                => $now,
                        'updated_at'                => $now,
                    ]);
                    $presExistentes[$num] = $newId;
                } else {
                    $presExistentes[$num] = -$num;
                }
            }
            $ymToPresId[$lote['ym']] = $presExistentes[$num];
        }

        if (!$dryRun && $lotesNuevos > 0) {
            Presentacion::clearActiveNumbersCache();
        }
        $defaultPresId = end($presExistentes) ?: 1;

        // 3. Cargar estado actual de créditos existentes de San Martín (con conteo de cuotas pendientes para DIFF inteligente)
        $existingCreditos = DB::table('creditos as cr')
            ->leftJoin('cuotas as cu', 'cu.id_credito', '=', 'cr.id')
            ->where('cr.id_sucursal', $idSucursal)
            ->groupBy('cr.id', 'cr.credito', 'cr.importe_original', 'cr.cantidad_cuotas', 'cr.valor_cuota_ref', 'cr.fecha_cancelacion')
            ->selectRaw('cr.id, cr.credito, cr.importe_original, cr.cantidad_cuotas, cr.valor_cuota_ref, cr.fecha_cancelacion, SUM(CASE WHEN cu.saldo_actual > 0 THEN 1 ELSE 0 END) AS cuotas_pendientes')
            ->get()
            ->keyBy('credito');

        // 3b. Proteger créditos que ya recibieron pagos/envíos reales en Laravel (post-migración 2026-12-08) para NO pisar cobranzas nuevas
        $creditosProtegidos = [];
        $idsConRecibo = DB::table('recibo_detalles as rd')
            ->join('recibos as r', 'r.id', '=', 'rd.id_recibo')
            ->join('creditos as cr', 'cr.id', '=', 'rd.id_credito')
            ->where('cr.id_sucursal', $idSucursal)
            ->where('r.anulado', 0)
            ->whereNotNull('rd.id_credito')
            ->distinct()
            ->pluck('rd.id_credito');
        foreach ($idsConRecibo as $cid) {
            $creditosProtegidos[(int) $cid] = true;
        }
        $idsConPagoLaravel = DB::table('cuotas as cu')
            ->join('creditos as cr', 'cr.id', '=', 'cu.id_credito')
            ->where('cr.id_sucursal', $idSucursal)
            ->where(function ($q) {
                $q->whereNotNull('cu.id_medio_pago')
                    ->orWhereNotNull('cu.referencia_pago')
                    ->orWhere('cu.fecha_ultimo_envio', '>=', '2026-12-08')
                    ->orWhere('cu.fecha_cobro', '>=', '2026-12-08');
            })
            ->distinct()
            ->pluck('cu.id_credito');
        foreach ($idsConPagoLaravel as $cid) {
            $creditosProtegidos[(int) $cid] = true;
        }

        $nuevos = 0;
        $actualizados = 0;
        $reabiertosAtraso = 0;
        $protegidosLaravel = 0;
        $sinCambios = 0;
        $sinCliente = 0;
        $montoAtrasadoRecuperado = 0.0;
        $batchToApply = [];

        foreach ($creditos as $cr) {
            $opCode = (string) $cr['op'];
            $idCliente = $this->personaToClienteId[(int) $cr['pers']] ?? null;
            if (!$idCliente) {
                $sinCliente++;
                continue;
            }

            $cantCuotas = (int) $cr['c'];
            $valorCuota = (float) $cr['vc'];
            $cuotasResta = max(0, (int) $cr['r']);
            $cuotasAtrasadas = min(max(0, $cantCuotas - $cuotasResta), max(0, (int) ($cr['ca'] ?? 0)));
            $cuotasImpagas = min($cantCuotas, $cuotasResta + $cuotasAtrasadas);
            $importeOriginal = (float) $cr['imp'];
            $fechaCredito = (string) $cr['fc'];
            $esCancelado = ($cuotasImpagas <= 0);
            $fechaCancelacion = $esCancelado ? ($cr['fv'] ?: $fechaCredito) : null;
            $idPres = $ymToPresId[$cr['ym']] ?? $defaultPresId;

            $ex = $existingCreditos->get($opCode);
            if ($ex) {
                if (isset($creditosProtegidos[(int) $ex->id])) {
                    $protegidosLaravel++;
                    continue;
                }

                $mismosDatos = abs((float) $ex->importe_original - $importeOriginal) < 0.01
                    && (int) $ex->cantidad_cuotas === $cantCuotas
                    && abs((float) $ex->valor_cuota_ref - $valorCuota) < 0.01
                    && (int) $ex->cuotas_pendientes === $cuotasImpagas
                    && (($ex->fecha_cancelacion === null) === ($fechaCancelacion === null));

                if ($mismosDatos) {
                    $sinCambios++;
                    continue;
                }
                if ($ex->fecha_cancelacion !== null && $fechaCancelacion === null) {
                    $reabiertosAtraso++;
                }
                $diffCuotas = max(0, $cuotasImpagas - (int) $ex->cuotas_pendientes);
                if ($diffCuotas > 0) {
                    $montoAtrasadoRecuperado += ($diffCuotas * $valorCuota);
                }
                $actualizados++;
                $existingId = (int) $ex->id;
            } else {
                $nuevos++;
                $existingId = null;
            }

            if ($dryRun) {
                continue;
            }

            $batchToApply[] = [
                'existing_id'       => $existingId,
                'id_cliente'        => $idCliente,
                'id_sucursal'       => $idSucursal,
                'id_autorizado'     => null,
                'id_presentacion'   => $idPres,
                'credito'           => $opCode,
                'tipo_credito'      => 'C',
                'importe_original'  => $importeOriginal,
                'cantidad_cuotas'   => $cantCuotas,
                'valor_cuota_ref'   => $valorCuota,
                'fecha_credito'     => $fechaCredito,
                'fecha_cancelacion' => $fechaCancelacion,
                'cuotas_impagas'    => $cuotasImpagas,
                'cuotas_atrasadas'  => $cuotasAtrasadas,
                'created_at'        => $now,
                'updated_at'        => $now,
            ];

            if (count($batchToApply) >= 500) {
                $this->applyCreditosBatch($batchToApply, $now);
                $batchToApply = [];
                $this->output->write('.');
            }
        }

        if (!$dryRun && !empty($batchToApply)) {
            $this->applyCreditosBatch($batchToApply, $now);
        }

        $this->newLine();
        $this->info("✓ Lotes TDF nuevos: {$lotesNuevos}");
        $this->info("✓ Créditos San Martín (ID {$idSucursal}): {$nuevos} nuevos, {$actualizados} actualizados ({$reabiertosAtraso} reabiertos por cuotas atrasadas, +\$" . number_format($montoAtrasadoRecuperado, 2, ',', '.') . " recuperados), {$protegidosLaravel} protegidos con cobro/envío en Laravel, {$sinCambios} sin cambios" . ($sinCliente > 0 ? ", {$sinCliente} omitidos sin cliente" : '') . '.');
    }

    protected function applyCreditosBatch(array $batch, string $now): void
    {
        DB::transaction(function () use ($batch, $now) {
            $idsToClean = [];
            $cuotasInsert = [];

            foreach ($batch as $row) {
                $existingId = $row['existing_id'];
                $cuotasImpagas = (int) $row['cuotas_impagas'];
                $cuotasAtrasadas = (int) $row['cuotas_atrasadas'];
                unset($row['existing_id'], $row['cuotas_impagas'], $row['cuotas_atrasadas']);

                if ($existingId) {
                    $upd = $row;
                    unset($upd['created_at']);
                    DB::table('creditos')->where('id', $existingId)->update($upd);
                    $creditoId = $existingId;
                    $idsToClean[] = $creditoId;
                } else {
                    $creditoId = (int) DB::table('creditos')->insertGetId($row);
                }

                $cantCuotas = (int) $row['cantidad_cuotas'];
                $valorCuota = (float) $row['valor_cuota_ref'];
                $cuotasPagadas = max(0, $cantCuotas - $cuotasImpagas);
                $finAtrasadas = $cuotasPagadas + $cuotasAtrasadas;

                for ($i = 1; $i <= $cantCuotas; $i++) {
                    $esPagada = ($i <= $cuotasPagadas);
                    $esAtrasada = (!$esPagada && $i <= $finAtrasadas);
                    $cuotasInsert[] = [
                        'id_credito'         => $creditoId,
                        'num_cuota'          => $i,
                        'valor_base'         => $valorCuota,
                        'intereses'          => 0.00,
                        'entrego'            => $esPagada ? $valorCuota : 0.00,
                        'saldo_actual'       => $esPagada ? 0.00 : $valorCuota,
                        'fecha_cobro'        => $esPagada ? $row['fecha_credito'] : null,
                        'medio_pago'         => $esPagada ? 'BTF' : null,
                        'referencia_pago'    => null,
                        'banco_envio'        => 'BTF',
                        'fecha_ultimo_envio' => null,
                        'estado_bancario'    => $esPagada ? 'COB' : ($esAtrasada ? 'RE' : null),
                        'obs_devolucion'     => $esAtrasada ? 'Cuota atrasada impaga (db.mdb)' : null,
                        'created_at'         => $now,
                        'updated_at'         => $now,
                    ];
                }
            }

            if (!empty($idsToClean)) {
                DB::table('cuotas')->whereIn('id_credito', $idsToClean)->delete();
            }

            foreach (array_chunk($cuotasInsert, 1000) as $chunk) {
                DB::table('cuotas')->insert($chunk);
            }
        });
    }

    protected function asegurarMapaPersonasClientes(array $clientesData): void
    {
        if (!empty($this->personaToClienteId)) {
            return;
        }
        $byDni = [];
        foreach (DB::table('clientes')->get(['id', 'dni', 'obs']) as $c) {
            if ($c->obs && preg_match('/MDB IDPERSONA:\s*(\d+)/', $c->obs, $m)) {
                $this->personaToClienteId[(int) $m[1]] = (int) $c->id;
            }
            if ($c->dni) {
                $byDni[ltrim((string) $c->dni, '0') ?: '0'] = (int) $c->id;
            }
        }
        foreach ($clientesData as $cl) {
            $idp = (int) $cl['id_persona'];
            if ($idp === 1574) {
                continue;
            }
            $dniNorm = ltrim(preg_replace('/[^0-9]/', '', (string) ($cl['dni'] ?? '')), '0') ?: '0';
            if (!isset($this->personaToClienteId[$idp]) && isset($byDni[$dniNorm])) {
                $this->personaToClienteId[$idp] = $byDni[$dniNorm];
            }
        }
    }

    protected function mapearMedioPagoMdb(string $rawPago, bool $tieneCredito): string
    {
        if ($tieneCredito) {
            return 'credito_personal';
        }
        $p = strtoupper(trim($rawPago));
        if (str_contains($p, 'DEBITO') || str_contains($p, 'DÉBITO')) {
            return 'tarjeta_debito';
        }
        if (str_contains($p, 'TARJETA')) {
            return 'tarjeta_credito';
        }
        if (str_contains($p, 'MERCADO') || str_contains($p, 'QR') || str_contains($p, 'GO CUOTAS')) {
            return 'mercado_pago';
        }
        if (str_contains($p, 'TRANSFER')) {
            return 'transferencia';
        }
        if (str_contains($p, 'CTA')) {
            return 'cuenta_corriente';
        }
        if (str_contains($p, 'CREDITO') || str_contains($p, 'CREDIMUNDO')) {
            return 'credito_personal';
        }
        return 'efectivo';
    }

    protected function syncVentasSanMartin(array $ventas, array $clientesData, int $idSucursal, bool $dryRun): void
    {
        $this->info("\n--- 5/6 VENTAS Y DETALLES RECIENTES DE SAN MARTÍN (id_sucursal = {$idSucursal}) ---");
        $this->asegurarMapaPersonasClientes($clientesData);
        $now = now()->toDateTimeString();

        $existingOps = DB::table('ventas')
            ->whereNotNull('id_operacion')
            ->pluck('id', 'id_operacion')
            ->toArray();

        $clientesInfo = DB::table('clientes')
            ->get(['id', 'nombre', 'dni', 'cuit'])
            ->keyBy('id');

        $productosMap = DB::table('productos')->pluck('id', 'codigo')->toArray();
        $mediosMap = DB::table('medios_pago')->pluck('id', 'codigo')->toArray();

        $creditosMap = DB::table('creditos')
            ->where('id_sucursal', $idSucursal)
            ->get(['id', 'credito', 'cantidad_cuotas', 'valor_cuota_ref'])
            ->keyBy('credito');

        $idUsuario = (int) (DB::table('users')->orderBy('id')->value('id') ?: 1);

        $nuevas = 0;
        $yaExistentes = 0;
        $itemsNuevos = 0;
        $maxNcomp = 0;

        $run = function () use (
            $ventas,
            $idSucursal,
            $idUsuario,
            $existingOps,
            $clientesInfo,
            $productosMap,
            $mediosMap,
            $creditosMap,
            $dryRun,
            $now,
            &$nuevas,
            &$yaExistentes,
            &$itemsNuevos,
            &$maxNcomp
        ) {
            foreach ($ventas as $v) {
                $idOp = (int) $v['op'];
                if (isset($existingOps[$idOp])) {
                    $yaExistentes++;
                    continue;
                }

                $pv = max(1, (int) ($v['pv'] ?? 1));
                $ncomp = max(1, (int) ($v['ncomp'] ?? 1));
                if ($ncomp > $maxNcomp) {
                    $maxNcomp = $ncomp;
                }
                $comprobante = sprintf('%04d-%08d', $pv, $ncomp);
                $fechaHora = (string) ($v['fecha'] ?: $now);

                $idPers = (int) ($v['pers'] ?? 0);
                $idCliente = ($idPers > 1) ? ($this->personaToClienteId[$idPers] ?? null) : null;
                $cliRow = $idCliente ? $clientesInfo->get($idCliente) : null;
                $clienteNombre = $cliRow ? $cliRow->nombre : 'CONSUMIDOR FINAL';
                $clienteDoc = $cliRow ? ($cliRow->dni ?: $cliRow->cuit) : null;

                $credRow = $creditosMap->get((string) $idOp);
                $medioPago = $this->mapearMedioPagoMdb((string) ($v['fp'] ?? ''), $credRow !== null);
                $idMedioPago = $mediosMap[$medioPago] ?? ($mediosMap['transferencia'] ?? null);

                $rawComp = strtoupper((string) ($v['comp'] ?? ''));
                if (str_contains($rawComp, 'FACTURA A')) {
                    $tipoComp = 'FACTURA_A';
                } elseif (str_contains($rawComp, 'FACTURA C')) {
                    $tipoComp = 'FACTURA_C';
                } elseif (str_contains($rawComp, 'CREDITO')) {
                    $tipoComp = 'NOTA_CREDITO';
                } elseif (str_contains($rawComp, 'REMITO')) {
                    $tipoComp = 'REMITO';
                } elseif (str_contains($rawComp, 'PRESUPUESTO')) {
                    $tipoComp = 'PRESUPUESTO';
                } elseif (str_contains($rawComp, 'TICKET')) {
                    $tipoComp = 'TICKET_B';
                } else {
                    $tipoComp = 'FACTURA_B';
                }

                $rawEstado = strtoupper((string) ($v['est'] ?? ''));
                $estado = (str_contains($rawEstado, 'ANULAD') || str_contains($rawEstado, 'CANCEL')) ? 'anulada' : 'completada';

                $bruto = round((float) ($v['bruto'] ?? 0), 2);
                $desc = round((float) ($v['desc'] ?? 0), 2);
                $total = round((float) ($v['total'] ?? 0), 2);
                $recargo = max(0.0, round($total - ($bruto - $desc), 2));

                $nuevas++;
                $itemsLista = $v['items'] ?? [];
                $itemsNuevos += count($itemsLista);

                if ($dryRun) {
                    continue;
                }

                $ventaId = (int) DB::table('ventas')->insertGetId([
                    'id_operacion'        => $idOp,
                    'id_sucursal'         => $idSucursal,
                    'id_usuario'          => $idUsuario,
                    'id_cliente'          => $idCliente,
                    'cliente_nombre'      => mb_substr((string) $clienteNombre, 0, 190),
                    'cliente_documento'   => $clienteDoc ? mb_substr((string) $clienteDoc, 0, 50) : null,
                    'punto_venta'         => $pv,
                    'numero_factura'      => $ncomp,
                    'comprobante'         => $comprobante,
                    'tipo_comprobante'    => $tipoComp,
                    'fecha'               => $fechaHora,
                    'medio_pago'          => $medioPago,
                    'id_medio_pago'       => $idMedioPago,
                    'subtotal'            => $bruto,
                    'recargo'             => $recargo,
                    'descuento'           => $desc,
                    'total'               => $total,
                    'id_credito'          => $credRow?->id,
                    'cuotas_credito'      => $credRow?->cantidad_cuotas,
                    'valor_cuota_credito' => $credRow?->valor_cuota_ref,
                    'estado'              => $estado,
                    'observaciones'       => "MDB ID_OPERACION: {$idOp}",
                    'created_at'          => $fechaHora,
                    'updated_at'          => $fechaHora,
                ]);

                if (!empty($itemsLista)) {
                    $batchItems = [];
                    foreach ($itemsLista as $it) {
                        $code = trim((string) ($it['cod'] ?? ''));
                        $idProd = $code !== '' ? ($productosMap[$code] ?? null) : null;
                        $descIt = trim((string) ($it['desc'] ?? ''));
                        if ($descIt === '') {
                            $descIt = $idProd ? 'Artículo de venta' : "Producto #{$code}";
                        }
                        $cant = max(0.01, (float) ($it['cant'] ?? 1));
                        $pu = (float) ($it['pu'] ?? 0);
                        $descM = (float) ($it['d'] ?? 0);
                        $sub = (float) ($it['sub'] ?? 0);
                        $brutoIt = round($cant * $pu, 2);
                        $descPct = ($descM > 0 && $brutoIt > 0) ? min(100.0, round(($descM / $brutoIt) * 100, 2)) : 0.0;
                        if ($sub <= 0.0 && $descM == 0.0 && $pu > 0) {
                            $sub = $brutoIt;
                        } elseif ($descM > 0) {
                            $sub = max(0.0, round($brutoIt - $descM, 2));
                        }

                        $batchItems[] = [
                            'id_venta'             => $ventaId,
                            'id_producto'          => $idProd,
                            'codigo_producto'      => $code !== '' ? mb_substr($code, 0, 50) : null,
                            'descripcion'          => mb_substr($descIt, 0, 255),
                            'cantidad'             => $cant,
                            'precio_unitario'      => $pu,
                            'descuento_porcentaje' => $descPct,
                            'descuento'            => $descM,
                            'subtotal'             => $sub,
                            'descuenta_stock'      => 0,
                            'created_at'           => $now,
                            'updated_at'           => $now,
                        ];
                    }
                    DB::table('venta_items')->insert($batchItems);
                }
            }

            if (!$dryRun && $maxNcomp > 0) {
                DB::table('sucursales')
                    ->where('id', $idSucursal)
                    ->where('ultimo_comprobante', '<', $maxNcomp)
                    ->update(['ultimo_comprobante' => $maxNcomp]);
            }
        };

        if ($dryRun) {
            $run();
        } else {
            DB::transaction($run);
        }

        $this->info("✓ Ventas San Martín (ID {$idSucursal}): {$nuevas} nuevas ({$itemsNuevos} renglones), {$yaExistentes} ya existentes.");
    }

    protected function syncPagosCtaCteSanMartin(array $pagos, array $clientesData, int $idSucursal, bool $dryRun): void
    {
        $this->info("\n--- 6/6 COBROS DE CUENTA CORRIENTE / RECIBOS DE SAN MARTÍN (id_sucursal = {$idSucursal}) ---");
        $this->asegurarMapaPersonasClientes($clientesData);
        $now = now()->toDateTimeString();

        // Detectar cobros ya migrados por marcador en observaciones (idempotencia estricta)
        $opsMigradas = [];
        foreach (DB::table('recibos')->where('id_sucursal', $idSucursal)->where('observaciones', 'like', '%MDB COBRO_CTACTE OP #%')->pluck('observaciones') as $obs) {
            if (preg_match('/MDB COBRO_CTACTE OP #(\d+)/', (string) $obs, $m)) {
                $opsMigradas[(int) $m[1]] = true;
            }
        }

        $numerosUsados = DB::table('recibos')
            ->where('id_sucursal', $idSucursal)
            ->pluck('numero_recibo')
            ->flip()
            ->toArray();
        $maxNumRecibo = (int) (DB::table('recibos')->where('id_sucursal', $idSucursal)->max('numero_recibo') ?: 0);

        $mediosMap = DB::table('medios_pago')->pluck('id', 'codigo')->toArray();
        $idUsuario = (int) (DB::table('users')->orderBy('id')->value('id') ?: 1);

        $nuevos = 0;
        $yaExistentes = 0;
        $omitidos = 0;

        $run = function () use (
            $pagos,
            $idSucursal,
            $idUsuario,
            $opsMigradas,
            &$numerosUsados,
            &$maxNumRecibo,
            $mediosMap,
            $dryRun,
            $now,
            &$nuevos,
            &$yaExistentes,
            &$omitidos
        ) {
            foreach ($pagos as $pg) {
                $op = (int) $pg['op'];
                if (isset($opsMigradas[$op])) {
                    $yaExistentes++;
                    continue;
                }
                $idPers = (int) ($pg['pers'] ?? 0);
                if ($idPers === 1574) {
                    $omitidos++;
                    continue;
                }
                $idCliente = $this->personaToClienteId[$idPers] ?? null;
                if (!$idCliente || $idCliente <= 0) {
                    $omitidos++;
                    continue;
                }

                $imp = round((float) ($pg['imp'] ?? 0), 2);
                if ($imp <= 0) {
                    $omitidos++;
                    continue;
                }

                $medio = $this->mapearMedioPagoMdb((string) ($pg['fp'] ?? 'EFECTIVO'), false);
                $idMedio = $mediosMap[$medio] ?? ($mediosMap['efectivo'] ?? null);
                $fecha = (string) ($pg['fecha'] ?: $now);
                $anulado = str_contains(strtoupper((string) ($pg['est'] ?? '')), 'ANULAD');

                $nroRecibo = (int) ($pg['ncomp'] ?? 0);
                if ($nroRecibo <= 0 || isset($numerosUsados[$nroRecibo])) {
                    $maxNumRecibo++;
                    while (isset($numerosUsados[$maxNumRecibo])) {
                        $maxNumRecibo++;
                    }
                    $nroRecibo = $maxNumRecibo;
                }
                $numerosUsados[$nroRecibo] = true;
                if ($nroRecibo > $maxNumRecibo) {
                    $maxNumRecibo = $nroRecibo;
                }

                $nuevos++;
                if ($dryRun) {
                    continue;
                }

                $reciboId = (int) DB::table('recibos')->insertGetId([
                    'id_sucursal'            => $idSucursal,
                    'id_cliente'             => $idCliente,
                    'id_user'                => $idUsuario,
                    'numero_recibo'          => $nroRecibo,
                    'fecha'                  => $fecha,
                    'importe_total'          => $imp,
                    'saldo_a_favor_generado' => 0.00,
                    'medio_pago'             => $medio,
                    'id_medio_pago'          => $idMedio,
                    'observaciones'          => "Cobro Cuenta Corriente (Migrado Access) | MDB COBRO_CTACTE OP #{$op}",
                    'anulado'                => $anulado ? 1 : 0,
                    'created_at'             => $fecha,
                    'updated_at'             => $fecha,
                ]);

                DB::table('recibo_detalles')->insert([
                    'id_recibo'      => $reciboId,
                    'id_credito'     => null,
                    'id_cuota'       => null,
                    'num_cuota'      => null,
                    'concepto'       => "Cobro Cuenta Corriente (Recibo X Access #{$pg['ncomp']})",
                    'importe'        => $imp,
                    'saldo_anterior' => $imp,
                    'saldo_nuevo'    => 0.00,
                    'created_at'     => $fecha,
                    'updated_at'     => $fecha,
                ]);
            }
        };

        if ($dryRun) {
            $run();
        } else {
            DB::transaction($run);
        }

        $this->info("✓ Cobros Cta. Cte. / Recibos San Martín (ID {$idSucursal}): {$nuevos} nuevos, {$yaExistentes} ya existentes" . ($omitidos > 0 ? ", {$omitidos} omitidos sin cliente válido" : '') . '.');
    }
}
