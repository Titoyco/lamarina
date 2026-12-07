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
                            {--sections=all : Secciones a aplicar: all, o separadas por coma (productos,stock,clientes,creditos)}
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
            ? ['productos', 'stock', 'clientes', 'creditos']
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

        $nuevos = 0;
        $actualizados = 0;
        $sinCambios = 0;
        $sinCliente = 0;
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
            $cuotasResta = (int) $cr['r'];
            $importeOriginal = (float) $cr['imp'];
            $fechaCredito = (string) $cr['fc'];
            $esCancelado = ($cuotasResta <= 0);
            $fechaCancelacion = $esCancelado ? ($cr['fv'] ?: $fechaCredito) : null;
            $idPres = $ymToPresId[$cr['ym']] ?? $defaultPresId;

            $ex = $existingCreditos->get($opCode);
            if ($ex) {
                $mismosDatos = abs((float) $ex->importe_original - $importeOriginal) < 0.01
                    && (int) $ex->cantidad_cuotas === $cantCuotas
                    && abs((float) $ex->valor_cuota_ref - $valorCuota) < 0.01
                    && (int) $ex->cuotas_pendientes === $cuotasResta
                    && (($ex->fecha_cancelacion === null) === ($fechaCancelacion === null));

                if ($mismosDatos) {
                    $sinCambios++;
                    continue;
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
                'cuotas_resta'      => $cuotasResta,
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
        $this->info("✓ Créditos San Martín (ID {$idSucursal}): {$nuevos} nuevos, {$actualizados} actualizados (cuotas/cancelaciones), {$sinCambios} históricos sin cambios" . ($sinCliente > 0 ? ", {$sinCliente} omitidos sin cliente" : '') . '.');
    }

    protected function applyCreditosBatch(array $batch, string $now): void
    {
        DB::transaction(function () use ($batch, $now) {
            $idsToClean = [];
            $cuotasInsert = [];

            foreach ($batch as $row) {
                $existingId = $row['existing_id'];
                $cuotasResta = $row['cuotas_resta'];
                unset($row['existing_id'], $row['cuotas_resta']);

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
                $cuotasPagadas = max(0, $cantCuotas - $cuotasResta);

                for ($i = 1; $i <= $cantCuotas; $i++) {
                    $esPagada = ($i <= $cuotasPagadas);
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
                        'estado_bancario'    => $esPagada ? 'COB' : null,
                        'obs_devolucion'     => null,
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
}
