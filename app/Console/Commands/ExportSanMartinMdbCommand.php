<?php

namespace App\Console\Commands;

use COM;
use Exception;
use Illuminate\Console\Command;

class ExportSanMartinMdbCommand extends Command
{
    protected $signature = 'app:export-san-martin-mdb
                            {--path= : Ruta al archivo db.mdb (por defecto base_path/db.mdb)}
                            {--password=namuncura230874 : Clave de acceso de la base Access db.mdb}
                            {--ventas-desde=2026-11-01 : Fecha mínima (YYYY-MM-DD) para exportar ventas e ítems nuevos}
                            {--pagos-desde=2026-01-01 : Fecha mínima (YYYY-MM-DD) para exportar cobros de Cuenta Corriente (RECIBO X)}
                            {--solo-atrasados : Exporta un paquete compacto únicamente con créditos que poseen cuotas atrasadas impagas (CUOTA_ATRASADA / ATRASADO > 0)}
                            {--output= : Ruta de salida del archivo .json.gz (por defecto storage/app/san_martin_sync.json.gz)}';

    protected $description = 'Exporta catálogo de productos, stock de San Martín, clientes, créditos, ventas recientes y cobros Cta. Cte. desde Access db.mdb a un paquete portable .json.gz para aplicar en local o Donweb';

    protected ?COM $conn = null;

    public function handle(): int
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        $startTime = microtime(true);
        $dbPath = $this->option('path') ?: base_path('db.mdb');
        $password = (string) ($this->option('password') ?? '');
        $outputPath = $this->option('output') ?: storage_path('app/san_martin_sync.json.gz');

        if (!file_exists($dbPath)) {
            $this->error("No se encontró el archivo Access en: {$dbPath}");
            return 1;
        }

        if (!class_exists('COM')) {
            $this->error('La extensión PHP COM/ADODB (Windows) es necesaria para leer archivos .mdb directamente.');
            return 1;
        }

        $this->info('==================================================================');
        $this->info('  EXPORTADOR SAN MARTÍN (USHUAIA) DESDE ACCESS DB.MDB');
        $this->info("  Origen : {$dbPath}");
        $this->info("  Salida : {$outputPath}");
        $this->info('==================================================================');

        try {
            $this->connectMdb($dbPath, $password);

            $ventasDesde = (string) ($this->option('ventas-desde') ?: '2026-11-01');
            $pagosDesde = (string) ($this->option('pagos-desde') ?: '2026-01-01');
            $soloAtrasados = (bool) $this->option('solo-atrasados');

            if ($soloAtrasados) {
                $categorias = [];
                $subcategorias = [];
                $productos = [];
                $clientes = $this->exportClientes();
                [$lotesTdf, $creditos] = $this->exportCreditosYLotes(true);
                $ventas = [];
                $pagosCtaCte = [];
                // Dejar solo los clientes referenciados por créditos atrasados (minimiza el tamaño del archivo)
                $persUsados = array_flip(array_column($creditos, 'pers'));
                $clientes = array_values(array_map(fn ($c) => [
                    'id_persona' => $c['id_persona'],
                    'dni'        => $c['dni'],
                ], array_filter($clientes, fn ($c) => isset($persUsados[$c['id_persona']]))));
            } else {
                $categorias = $this->exportCategorias();
                $subcategorias = $this->exportSubcategorias();
                $productos = $this->exportProductos();
                $clientes = $this->exportClientes();
                [$lotesTdf, $creditos] = $this->exportCreditosYLotes(false);
                $ventas = $this->exportVentas($ventasDesde);
                $pagosCtaCte = $this->exportPagosCtaCte($pagosDesde);
            }

            $payload = [
                'meta' => [
                    'generated_at'    => now()->toIso8601String(),
                    'source_file'     => basename($dbPath),
                    'source_mtime'    => date('Y-m-d H:i:s', filemtime($dbPath)),
                    'sucursal_codigo' => 'US',
                    'sucursal_nombre' => 'Ushuaia - San Martín',
                    'ventas_desde'    => $ventasDesde,
                    'pagos_desde'     => $pagosDesde,
                    'counts'          => [
                        'categorias'    => count($categorias),
                        'subcategorias' => count($subcategorias),
                        'productos'     => count($productos),
                        'clientes'      => count($clientes),
                        'lotes_tdf'     => count($lotesTdf),
                        'creditos'      => count($creditos),
                        'ventas'        => count($ventas),
                        'pagos_ctacte'  => count($pagosCtaCte),
                    ],
                ],
                'categorias'    => $categorias,
                'subcategorias' => $subcategorias,
                'productos'     => $productos,
                'clientes'      => $clientes,
                'lotes_tdf'     => $lotesTdf,
                'creditos'      => $creditos,
                'ventas'        => $ventas,
                'pagos_ctacte'  => $pagosCtaCte,
            ];

            $dir = dirname($outputPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
            if ($json === false) {
                throw new Exception('Error al codificar JSON: ' . json_last_error_msg());
            }

            $gz = gzencode($json, 6);
            if ($gz === false) {
                throw new Exception('Error al comprimir el archivo con gzip.');
            }

            file_put_contents($outputPath, $gz);
            $sizeMb = round(strlen($gz) / 1048576, 2);
            $elapsed = round(microtime(true) - $startTime, 2);

            $this->newLine();
            $this->info("✓ Paquete exportado exitosamente en {$elapsed}s ({$sizeMb} MB): {$outputPath}");
            $this->table(
                ['Entidad', 'Registros'],
                [
                    ['Categorías', count($categorias)],
                    ['Subcategorías', count($subcategorias)],
                    ['Productos + Stock San Martín', count($productos)],
                    ['Clientes', count($clientes)],
                    ['Lotes TDF', count($lotesTdf)],
                    ['Créditos Personales', count($creditos)],
                    ["Ventas + Ítems (>= {$ventasDesde})", count($ventas)],
                    ["Cobros Cta. Cte. / Recibos (>= {$pagosDesde})", count($pagosCtaCte)],
                ]
            );

            return 0;
        } catch (\Throwable $e) {
            $this->error('Error exportando db.mdb: ' . $e->getMessage());
            return 1;
        } finally {
            $this->disconnectMdb();
        }
    }

    protected function connectMdb(string $dbPath, string $password): void
    {
        $pwdClause = $password !== '' ? "Jet OLEDB:Database Password={$password};" : '';
        $providers = [
            "Provider=Microsoft.ACE.OLEDB.12.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
            "Provider=Microsoft.ACE.OLEDB.16.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
            "Provider=Microsoft.Jet.OLEDB.4.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
        ];

        $lastErr = '';
        foreach ($providers as $connStr) {
            try {
                $c = new COM('ADODB.Connection');
                $c->Open($connStr);
                $this->conn = $c;
                $this->info('✓ Conexión ADODB establecida.');
                return;
            } catch (\Throwable $e) {
                $lastErr = $e->getMessage();
            }
        }

        throw new Exception("No se pudo abrir Access db.mdb: {$lastErr}");
    }

    protected function disconnectMdb(): void
    {
        if ($this->conn) {
            try {
                $this->conn->Close();
            } catch (\Throwable $e) {
            }
            $this->conn = null;
        }
    }

    protected function exportCategorias(): array
    {
        $this->info('1/5 Leyendo categorías...');
        $out = [];
        $rs = $this->conn->Execute('SELECT idcategoria, Categoria FROM [PRODUCTOS_CATEGORIA]');
        while (!$rs->EOF) {
            $id = (int) $rs->Fields('idcategoria')->Value;
            $nombre = $this->cleanUtf8($rs->Fields('Categoria')->Value);
            if ($id > 0 && $nombre !== '') {
                $out[] = ['id' => $id, 'nombre' => $nombre];
            }
            $rs->MoveNext();
        }
        $rs->Close();
        return $out;
    }

    protected function exportSubcategorias(): array
    {
        $this->info('2/5 Leyendo subcategorías...');
        $out = [];
        $rs = $this->conn->Execute('SELECT idSubcategoria, SubCategoria FROM [PRODUCTOS_SUBCATEGORIA]');
        while (!$rs->EOF) {
            $id = (int) $rs->Fields('idSubcategoria')->Value;
            $nombre = $this->cleanUtf8($rs->Fields('SubCategoria')->Value);
            if ($id > 0 && $nombre !== '') {
                $out[] = ['id' => $id, 'nombre' => $nombre];
            }
            $rs->MoveNext();
        }
        $rs->Close();
        return $out;
    }

    protected function exportProductos(): array
    {
        $this->info('3/5 Leyendo productos, precios y stock de San Martín...');
        $rs = $this->conn->Execute('SELECT * FROM [PRODUCTOS]');
        $byCode = [];
        $specialCodes = ['1', '2', '100'];

        while (!$rs->EOF) {
            $codigo = $this->cleanUtf8($rs->Fields('IdProducto')->Value);
            if ($codigo === '') {
                $rs->MoveNext();
                continue;
            }

            $descripcion = $this->cleanUtf8($rs->Fields('Producto')->Value);
            if ($descripcion === '') {
                $descripcion = "PRODUCTO {$codigo}";
            }

            $upperDesc = strtoupper($descripcion);
            $isSpecial = in_array($codigo, $specialCodes, true)
                || in_array($upperDesc, ['VARIOS', 'GASTOS DE FINANCIACION', 'ENTREGA DE SENA', 'ENTREGA DE SEÑA', 'SEÑA', 'SENA'], true);

            $catId = (int) ($rs->Fields('Categoria')->Value ?? 0);
            $subId = (int) ($rs->Fields('Subcategoria')->Value ?? 0);
            $provId = (int) ($rs->Fields('proveedor')->Value ?? 0);
            $costo = $isSpecial ? 0.0 : max(0.0, round((float) ($rs->Fields('Costo')->Value ?? 0), 2));
            $precio = $isSpecial ? 0.0 : max(0.0, round((float) ($rs->Fields('lista1')->Value ?? 0), 2));
            $rawStock = round((float) ($rs->Fields('Stock')->Value ?? 0), 2);
            $stockSanMartin = $isSpecial ? 0.0 : max(0.0, $rawStock);
            $obs = $this->cleanUtf8($rs->Fields('Obs')->Value ?? '');
            $verStock = trim((string) ($rs->Fields('verstock')->Value ?? '1'));
            $controlaStock = $isSpecial ? 0 : (($verStock === '1' || $verStock === '') ? 1 : 0);

            $byCode[$codigo] = [
                'codigo'              => $codigo,
                'codigo_barra'        => $codigo,
                'descripcion'         => $descripcion,
                'categoria_id'        => $catId > 0 ? $catId : null,
                'subcategoria_id'     => $subId > 0 ? $subId : null,
                'proveedor_id'        => $provId > 0 ? $provId : null,
                'precio_costo'        => $costo,
                'precio_venta'        => $precio,
                'stock_san_martin'    => $stockSanMartin,
                'observaciones'       => $obs !== '' ? $obs : null,
                'controla_stock'      => $controlaStock,
                'fecha_alta'          => $this->parseDate($rs->Fields('alta')->Value),
                'fecha_ultima_venta'  => $this->parseDate($rs->Fields('venta')->Value),
                'fecha_ultima_compra' => $this->parseDate($rs->Fields('compra')->Value),
                'fecha_modificacion'  => $this->parseDate($rs->Fields('MODIFICACION')->Value),
            ];

            $rs->MoveNext();
        }
        $rs->Close();

        return array_values($byCode);
    }

    protected function exportClientes(): array
    {
        $this->info('4/5 Leyendo clientes (PERSONAS + CREDITOS_PERSONAS)...');
        $sql = "SELECT
                    p.IDPERSONA, p.LEGAJO, p.RSOCIAL, p.Calle, p.localidad, p.CP, p.Provincia,
                    p.Telefonos, p.telefono2, p.Cuit, p.Email, p.Limite, p.Saldo,
                    p.comentario, p.moroso, p.SUSPENDIDO_CTACTE,
                    cp.ADICIONAL, cp.DNIADICIONAL, cp.SUC, cp.[NRO CTA] AS NRO_CTA,
                    cp.JUBILADO, cp.TRABAJO, cp.SUSPENDIDO AS CP_SUSPENDIDO, cp.CBU
                FROM PERSONAS p
                LEFT JOIN CREDITOS_PERSONAS cp ON p.IDPERSONA = cp.IDPERSONA
                ORDER BY p.IDPERSONA ASC";

        $rs = $this->conn->Execute($sql);
        $byPersona = [];

        while (!$rs->EOF) {
            $idPersona = (int) $rs->Fields('IDPERSONA')->Value;
            $rawNombre = $this->cleanUtf8($rs->Fields('RSOCIAL')->Value);
            $nombre = $rawNombre !== '' ? $rawNombre : "CLIENTE USHUAIA #{$idPersona}";

            $rawCuit = $this->cleanUtf8($rs->Fields('Cuit')->Value);
            $digitsOnly = preg_replace('/[^0-9]/', '', $rawCuit);
            if ($digitsOnly !== '') {
                if (strlen($digitsOnly) === 11 && in_array(substr($digitsOnly, 0, 2), ['20', '23', '24', '27', '30', '33', '34'], true)) {
                    $dni = substr($digitsOnly, 2, 8);
                } else {
                    $dni = $digitsOnly;
                }
            } else {
                $dni = (string) $idPersona;
            }

            // Limitar DNI numérico a rango válido (evita desbordamientos si vino texto largo)
            if (strlen($dni) > 11) {
                $dni = substr($dni, 0, 11);
            }

            $legajo = $this->cleanUtf8($rs->Fields('LEGAJO')->Value ?? '');
            $comentario = $this->cleanUtf8($rs->Fields('comentario')->Value ?? '');
            $obs = "MDB IDPERSONA: {$idPersona}";
            if ($legajo !== '') {
                $obs .= " | Legajo: {$legajo}";
            }
            if ($comentario !== '') {
                $obs .= " | {$comentario}";
            }

            $esSuspendido = (
                (string) ($rs->Fields('SUSPENDIDO_CTACTE')->Value ?? '') === '1'
                || (string) ($rs->Fields('moroso')->Value ?? '') === '1'
                || (string) ($rs->Fields('CP_SUSPENDIDO')->Value ?? '') === '1'
            );

            $rawCbu = preg_replace('/[^0-9]/', '', (string) ($rs->Fields('CBU')->Value ?? ''));
            $cbu = strlen($rawCbu) === 22 ? $rawCbu : null;

            $adicional = $this->cleanUtf8($rs->Fields('ADICIONAL')->Value ?? '');
            $dniAdicional = preg_replace('/[^0-9]/', '', (string) ($rs->Fields('DNIADICIONAL')->Value ?? ''));

            $byPersona[$idPersona] = [
                'id_persona'    => $idPersona,
                'dni'           => $dni,
                'cuit'          => strlen($digitsOnly) === 11 ? $rawCuit : null,
                'nombre'        => $nombre,
                'direccion'     => $this->cleanUtf8($rs->Fields('Calle')->Value),
                'localidad'     => strtoupper($this->cleanUtf8($rs->Fields('localidad')->Value)),
                'tel1'          => $this->cleanUtf8($rs->Fields('Telefonos')->Value),
                'tel2'          => $this->cleanUtf8($rs->Fields('telefono2')->Value),
                'email'         => $this->cleanUtf8($rs->Fields('Email')->Value),
                'limite'        => round((float) ($rs->Fields('Limite')->Value ?? 0), 2),
                'saldo'         => round((float) ($rs->Fields('Saldo')->Value ?? 0), 2),
                'nro_cuenta'    => $this->cleanUtf8($rs->Fields('NRO_CTA')->Value ?? ''),
                'trabajo'       => $this->cleanUtf8($rs->Fields('TRABAJO')->Value ?? ''),
                'cbu'           => $cbu,
                'suspendido'    => $esSuspendido ? 1 : 0,
                'obs'           => $obs,
                'adicional'     => ($adicional !== '' && $adicional !== '0') ? $adicional : null,
                'dni_adicional' => $dniAdicional !== '' ? $dniAdicional : null,
            ];

            $rs->MoveNext();
        }
        $rs->Close();

        return array_values($byPersona);
    }

    protected function exportCreditosYLotes(bool $soloAtrasados = false): array
    {
        $this->info('5/5 Leyendo lotes TDF y créditos personales (MOVIMIENTO_CREDITOS + MOVIMIENTO)...');

        // 1. Calcular lotes mensuales históricos de TDF con regla oficial de corte Ushuaia (20 al 19):
        //    - Ventas con día <= 19 pertenecen a la presentación de ese mes (fecha_inicio = 20 mes anterior, fecha_fin = 19 mes actual).
        //    - Ventas con día >= 20 pertenecen a la presentación del mes siguiente.
        $rsF = $this->conn->Execute('SELECT FECHA, COUNT(*) AS cant FROM [MOVIMIENTO_CREDITOS] WHERE TOTAL > 0 AND CUOTA > 0 AND FECHA IS NOT NULL GROUP BY FECHA');
        $monthlyLotes = [];
        while (!$rsF->EOF) {
            $parsed = $this->parseDate($rsF->Fields('FECHA')->Value);
            if ($parsed) {
                $ym = substr($parsed, 0, 7);
                if ($ym < '2009-02') {
                    $ym = '2009-02';
                }
                $monthlyLotes[$ym] = true;
            }
            $rsF->MoveNext();
        }
        $rsF->Close();
        ksort($monthlyLotes);

        $lotesTdf = [];
        $numeroLote = 1;
        $totalLotes = count($monthlyLotes);

        foreach ($monthlyLotes as $ym => $_) {
            $dtCierre = new \DateTime("{$ym}-19");
            $dtInicio = (new \DateTime("{$ym}-01"))->modify('-1 month');
            $dtInicio->setDate((int) $dtInicio->format('Y'), (int) $dtInicio->format('m'), 20);

            $esUltimo = ($numeroLote === $totalLotes);
            $lotesTdf[] = [
                'ym'           => $ym,
                'numero'       => $numeroLote,
                'fecha_inicio' => $dtInicio->format('Y-m-d'),
                'fecha_fin'    => $esUltimo ? null : $dtCierre->format('Y-m-d'),
            ];
            $numeroLote++;
        }

        // 2. Leer créditos personales válidos (incluyendo CUOTA_ATRASADA y ATRASADO impagos!)
        $whereExtra = $soloAtrasados ? ' AND (mc.CUOTA_ATRASADA > 0 OR mc.ATRASADO > 0)' : '';
        $sql = "SELECT
                    mc.ID_OPERACION, mc.TOTAL, mc.CUOTA, mc.RESTA, mc.CUOTA_ATRASADA, mc.ATRASADO, mc.FECHA AS FECHA_VENC,
                    m.idcliente, m.fecha AS FECHA_MOV
                FROM MOVIMIENTO_CREDITOS mc
                INNER JOIN MOVIMIENTO m ON mc.ID_OPERACION = m.id_operacion
                WHERE mc.TOTAL > 0 AND mc.CUOTA > 0{$whereExtra}
                ORDER BY mc.ID_OPERACION ASC";

        $rs = $this->conn->Execute($sql);
        $creditos = [];

        while (!$rs->EOF) {
            $idOperacion = trim((string) $rs->Fields('ID_OPERACION')->Value);
            $idPersona = (int) $rs->Fields('idcliente')->Value;
            $cantCuotas = (int) $rs->Fields('CUOTA')->Value;
            $valorCuota = round((float) $rs->Fields('TOTAL')->Value, 2);
            $cuotasResta = max(0, (int) $rs->Fields('RESTA')->Value);
            $atrasado = max(0.0, round((float) ($rs->Fields('ATRASADO')->Value ?? 0), 2));
            $cuotasAtrasadas = 0;
            if ($atrasado > 0 && $valorCuota > 0) {
                $maxPosiblesAtrasadas = max(0, $cantCuotas - $cuotasResta);
                $cuotasAtrasadas = min($maxPosiblesAtrasadas, max(1, (int) round($atrasado / $valorCuota)));
            }

            $parsedFechaVenc = $this->parseDate($rs->Fields('FECHA_VENC')->Value);
            $fechaCredito = $this->parseDate($rs->Fields('FECHA_MOV')->Value)
                ?: $parsedFechaVenc
                ?: now()->toDateString();

            $ym = $parsedFechaVenc ? substr($parsedFechaVenc, 0, 7) : '2009-02';
            // Regla oficial Ushuaia: si el crédito se otorgó desde el día 20 en adelante y
            // el MDB lo dejó en el mismo mes de la fecha de venta, moverlo a la presentación siguiente.
            $diaVenta = (int) substr($fechaCredito, 8, 2);
            $ymVenta = substr($fechaCredito, 0, 7);
            if ($diaVenta >= 20 && $ym === $ymVenta) {
                $ym = date('Y-m', strtotime("{$ymVenta}-01 +1 month"));
            }
            if ($ym < '2009-02') {
                $ym = '2009-02';
            }

            $creditos[] = [
                'op'   => $idOperacion,
                'pers' => $idPersona,
                'imp'  => round($valorCuota * $cantCuotas, 2),
                'c'    => $cantCuotas,
                'vc'   => $valorCuota,
                'r'    => $cuotasResta,
                'ca'   => $cuotasAtrasadas,
                'at'   => $atrasado,
                'fc'   => $fechaCredito,
                'fv'   => $parsedFechaVenc,
                'ym'   => $ym,
            ];

            $rs->MoveNext();
        }
        $rs->Close();

        return [$lotesTdf, $creditos];
    }

    protected function exportVentas(string $desde): array
    {
        $this->info("6/7 Leyendo ventas y detalles recientes (MOVIMIENTO + MOVIMIENTO_DETALLE >= {$desde})...");
        $sql = "SELECT id_operacion, Comprobante, sucursal, ncomprobante, fecha, hora,
                       idcliente, bruto, descuento, impuesto, totalneto, formadepago, estado
                FROM [MOVIMIENTO]
                WHERE Operacion = 'VENTA' AND fecha >= #{$desde}#
                ORDER BY id_operacion ASC";

        $rs = $this->conn->Execute($sql);
        $ventasByOp = [];
        while (!$rs->EOF) {
            $idOp = (int) $rs->Fields('id_operacion')->Value;
            $rawPv = (string) ($rs->Fields('sucursal')->Value ?? '');
            $pv = (int) preg_replace('/[^0-9]/', '', $rawPv) ?: 1;
            $rawNcomp = (string) ($rs->Fields('ncomprobante')->Value ?? '');
            $ncomp = (int) preg_replace('/[^0-9]/', '', $rawNcomp) ?: 1;

            $ventasByOp[$idOp] = [
                'op'       => $idOp,
                'comp'     => $this->cleanUtf8($rs->Fields('Comprobante')->Value ?? ''),
                'pv'       => $pv,
                'ncomp'    => $ncomp,
                'fecha'    => $this->parseDateTime($rs->Fields('fecha')->Value, $rs->Fields('hora')->Value),
                'pers'     => (int) ($rs->Fields('idcliente')->Value ?? 0),
                'bruto'    => round((float) ($rs->Fields('bruto')->Value ?? 0), 2),
                'desc'     => round((float) ($rs->Fields('descuento')->Value ?? 0), 2),
                'total'    => round((float) ($rs->Fields('totalneto')->Value ?? 0), 2),
                'fp'       => $this->cleanUtf8($rs->Fields('formadepago')->Value ?? ''),
                'est'      => $this->cleanUtf8($rs->Fields('estado')->Value ?? ''),
                'items'    => [],
            ];
            $rs->MoveNext();
        }
        $rs->Close();

        if (!empty($ventasByOp)) {
            $sqlDet = "SELECT md.id_operacion, md.idproducto, md.descripcion, md.cantidad, md.precio_unitario, md.descuento, md.totalproducto
                       FROM [MOVIMIENTO_DETALLE] md
                       INNER JOIN [MOVIMIENTO] m ON md.id_operacion = m.id_operacion
                       WHERE m.Operacion = 'VENTA' AND m.fecha >= #{$desde}#
                       ORDER BY md.id_operacion ASC";
            $rsDet = $this->conn->Execute($sqlDet);
            while (!$rsDet->EOF) {
                $idOp = (int) $rsDet->Fields('id_operacion')->Value;
                if (isset($ventasByOp[$idOp])) {
                    $ventasByOp[$idOp]['items'][] = [
                        'cod'   => $this->cleanUtf8($rsDet->Fields('idproducto')->Value ?? ''),
                        'desc'  => $this->cleanUtf8($rsDet->Fields('descripcion')->Value ?? ''),
                        'cant'  => round((float) ($rsDet->Fields('cantidad')->Value ?? 1), 2),
                        'pu'    => round((float) ($rsDet->Fields('precio_unitario')->Value ?? 0), 2),
                        'd'     => round((float) ($rsDet->Fields('descuento')->Value ?? 0), 2),
                        'sub'   => round((float) ($rsDet->Fields('totalproducto')->Value ?? 0), 2),
                    ];
                }
                $rsDet->MoveNext();
            }
            $rsDet->Close();
        }

        return array_values($ventasByOp);
    }

    protected function exportPagosCtaCte(string $desde): array
    {
        $this->info("7/7 Leyendo cobros de Cuenta Corriente / Recibos (COBRO CTACTE >= {$desde})...");
        $sql = "SELECT id_operacion, Comprobante, sucursal, ncomprobante, fecha, hora,
                       idcliente, totalneto, formadepago, estado
                FROM [MOVIMIENTO]
                WHERE Operacion = 'COBRO CTACTE' AND fecha >= #{$desde}#
                ORDER BY id_operacion ASC";

        $rs = $this->conn->Execute($sql);
        $pagos = [];
        while (!$rs->EOF) {
            $idOp = (int) $rs->Fields('id_operacion')->Value;
            $rawNcomp = (string) ($rs->Fields('ncomprobante')->Value ?? '');
            $ncomp = (int) preg_replace('/[^0-9]/', '', $rawNcomp);
            $imp = round((float) ($rs->Fields('totalneto')->Value ?? 0), 2);
            if ($imp <= 0) {
                $rs->MoveNext();
                continue;
            }
            $pagos[] = [
                'op'    => $idOp,
                'ncomp' => $ncomp,
                'fecha' => $this->parseDateTime($rs->Fields('fecha')->Value, $rs->Fields('hora')->Value),
                'pers'  => (int) ($rs->Fields('idcliente')->Value ?? 0),
                'imp'   => $imp,
                'fp'    => $this->cleanUtf8($rs->Fields('formadepago')->Value ?? 'EFECTIVO'),
                'est'   => $this->cleanUtf8($rs->Fields('estado')->Value ?? 'PAGADO'),
            ];
            $rs->MoveNext();
        }
        $rs->Close();

        return $pagos;
    }

    protected function parseDateTime(mixed $rawDate, mixed $rawTime): string
    {
        $fecha = $this->parseDate($rawDate) ?: now()->toDateString();
        $hora = '00:00:00';
        if (!empty($rawTime)) {
            if (is_object($rawTime)) {
                $rawTime = (string) $rawTime;
            }
            $rawTime = trim((string) $rawTime);
            if (preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?/', $rawTime, $m)) {
                $hora = sprintf('%02d:%02d:%02d', (int) $m[1], (int) $m[2], isset($m[3]) ? (int) $m[3] : 0);
            }
        }
        return "{$fecha} {$hora}";
    }

    protected function parseDate(mixed $rawDate): ?string
    {
        if (empty($rawDate)) {
            return null;
        }
        if (is_object($rawDate)) {
            $rawDate = (string) $rawDate;
        }
        $rawDate = trim((string) $rawDate);
        if ($rawDate === '' || $rawDate === 'NULL' || str_starts_with($rawDate, '0000')) {
            return null;
        }

        try {
            if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', $rawDate, $m)) {
                return sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
            }
            return (new \DateTime($rawDate))->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function cleanUtf8(mixed $val): string
    {
        if ($val === null) {
            return '';
        }
        $val = (string) $val;
        if (!mb_check_encoding($val, 'UTF-8')) {
            $val = mb_convert_encoding($val, 'UTF-8', 'Windows-1252');
        }
        $val = str_replace(["\xB4", '´', '`'], "'", $val);
        $val = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $val);
        return trim(preg_replace('/\s+/u', ' ', $val));
    }
}
