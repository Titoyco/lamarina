<?php

namespace App\Console\Commands;

use App\Models\CajaSesion;
use App\Models\Cliente;
use App\Models\Credito;
use App\Models\Cuota;
use App\Models\MedioPago;
use App\Models\Presentacion;
use App\Models\Producto;
use App\Models\ProductoMovimiento;
use App\Models\ProductoStock;
use App\Models\PuntoVenta;
use App\Models\Sucursal;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaItem;
use COM;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportarContingenciaSanMartinCommand extends Command
{
    protected $signature = 'app:importar-contingencia-san-martin
                            {--file= : Ruta al archivo JSON de contingencia (por defecto database/data/contingencia_san_martin_2026_12_12.json)}
                            {--export-mdb : (Solo Windows) Extraer primero las ventas desde db.mdb hacia el archivo JSON}
                            {--mdb-path= : Ruta a db.mdb cuando se usa --export-mdb (por defecto base_path/db.mdb)}
                            {--password=namuncura230874 : Clave de db.mdb}
                            {--desde-op=834095 : id_operacion mínimo a exportar cuando se usa --export-mdb}
                            {--sin-caja : No asociar las ventas a la sesión de caja abierta del día}
                            {--dry-run : Simular sin guardar cambios en la base de datos}';

    protected $description = 'Importa ventas de contingencia cargadas en db.mdb (Ushuaia - San Martín), vinculando clientes, descontando stock y dejándolas listas para emitir en Hasar 2G';

    public function handle(): int
    {
        $jsonPath = $this->option('file') ?: base_path('database/data/contingencia_san_martin_2026_12_12.json');
        $dryRun = (bool) $this->option('dry-run');

        if ($this->option('export-mdb')) {
            $mdbPath = $this->option('mdb-path') ?: base_path('db.mdb');
            $desdeOp = (int) ($this->option('desde-op') ?: 834095);
            $pwd = (string) ($this->option('password') ?? 'namuncura230874');
            if (!$this->exportarDesdeMdb($mdbPath, $pwd, $desdeOp, $jsonPath)) {
                return 1;
            }
        }

        if (!is_file($jsonPath)) {
            $this->error("No se encontró el paquete de contingencia en: {$jsonPath}");
            return 1;
        }

        $payload = json_decode((string) file_get_contents($jsonPath), true);
        if (!is_array($payload) || !isset($payload['ventas']) || !is_array($payload['ventas'])) {
            $this->error("El archivo JSON '{$jsonPath}' no tiene un formato válido.");
            return 1;
        }

        $sucursal = Sucursal::where('codigo_sucursal', 'US')->first()
            ?? Sucursal::where('nombre', 'LIKE', '%San Mart%')->first();
        if (!$sucursal) {
            $this->error('No se encontró la sucursal Ushuaia - San Martín (US) en la base de datos.');
            return 1;
        }

        $pvHasar = PuntoVenta::where('id_sucursal', $sucursal->id)
            ->where('tipo_emision', 'fiscal_hasar')
            ->orderBy('id')
            ->first();

        $userId = (int) (User::orderBy('id')->value('id') ?: 1);
        $mediosByCod = MedioPago::all()->keyBy('codigo');

        $this->info('=====================================================================');
        $this->info('  IMPORTACIÓN DE VENTAS DE CONTINGENCIA — USHUAIA SAN MARTÍN (US)');
        $this->info("  Sucursal : #{$sucursal->id} {$sucursal->nombre}");
        $this->info('  PV Hasar : ' . ($pvHasar ? "#{$pvHasar->id} {$pvHasar->nombre} (P.V. {$pvHasar->numero})" : 'Sin PV Hasar'));
        $this->info('  Modo     : ' . ($dryRun ? 'SIMULACIÓN (--dry-run)' : 'EJECUCIÓN REAL'));
        $this->info('=====================================================================');

        $insertadas = 0;
        $omitidas = 0;
        $unidadesDescontadas = 0.0;
        $resumenTabla = [];

        $procesar = function () use (
            $payload,
            $sucursal,
            $pvHasar,
            $userId,
            $mediosByCod,
            $dryRun,
            &$insertadas,
            &$omitidas,
            &$unidadesDescontadas,
            &$resumenTabla
        ) {
            foreach ($payload['ventas'] as $v) {
                $idOp = (int) ($v['id_operacion'] ?? 0);
                if ($idOp <= 0) {
                    continue;
                }

                $existente = Venta::where('id_operacion', $idOp)->first();
                if ($existente) {
                    $omitidas++;
                    $resumenTabla[] = [
                        $idOp,
                        $existente->comprobante,
                        $existente->cliente_nombre,
                        strtoupper((string) $existente->medio_pago),
                        '$ ' . number_format((float) $existente->total, 2, ',', '.'),
                        'YA EXISTÍA (omitida)',
                    ];
                    continue;
                }

                $cliente = $this->resolverCliente($v['cliente'] ?? null, $sucursal->id, $dryRun);
                $clienteNombre = $cliente ? $cliente->nombre : 'CONSUMIDOR FINAL';
                $clienteDoc = $cliente ? (string) ($cliente->dni ?: $cliente->cuit) : null;

                $tieneCreditoMdb = !empty($v['credito']) && (float) ($v['credito']['valor_cuota'] ?? 0) > 0;
                [$codMedio, $etiquetaPago] = $this->resolverMedioPago(
                    (string) ($v['forma_pago_mdb'] ?? 'EFECTIVO'),
                    (string) ($v['tarjeta_nombre'] ?? ''),
                    $tieneCreditoMdb
                );
                $medioModel = $mediosByCod->get($codMedio) ?? $mediosByCod->get('efectivo');

                $pvNum = max(1, (int) ($v['pv_mdb'] ?? ($pvHasar?->numero ?? 10)));
                $nroComp = max(1, (int) ($v['ncomprobante_mdb'] ?? $idOp));
                $comprobanteProvisorio = sprintf('%05d-%08d', $pvNum, $nroComp);
                if (Venta::where('comprobante', $comprobanteProvisorio)->where('id_sucursal', $sucursal->id)->exists()) {
                    $comprobanteProvisorio = sprintf('CONT-%05d-%08d', $pvNum, $nroComp);
                }

                $fechaVenta = (string) ($v['fecha_hora'] ?? now()->toDateTimeString());
                $fechaDia = substr($fechaVenta, 0, 10);

                $cajaId = null;
                if (!$this->option('sin-caja')) {
                    $cajaAbierta = CajaSesion::where('id_sucursal', $sucursal->id)
                        ->where('estado', 'abierta')
                        ->orderByDesc('id')
                        ->first();
                    if ($cajaAbierta && $cajaAbierta->fecha_apertura && $cajaAbierta->fecha_apertura->format('Y-m-d') === $fechaDia) {
                        $cajaId = $cajaAbierta->id;
                    }
                }

                $itemsRaw = is_array($v['items'] ?? null) ? $v['items'] : [];
                $sumaNetosItems = 0.0;
                $itemsNormalizados = [];
                foreach ($itemsRaw as $it) {
                    $cant = max(0.01, round((float) ($it['cantidad'] ?? 1), 2));
                    $pu = round((float) ($it['precio_unitario'] ?? 0), 2);
                    $brutoIt = round($cant * $pu, 2);
                    $descMonto = round((float) ($it['descuento'] ?? 0), 2);
                    $descPct = ($descMonto > 0 && $brutoIt > 0)
                        ? min(100.0, round(($descMonto / $brutoIt) * 100, 2))
                        : 0.0;
                    $subIt = isset($it['subtotal']) && (float) $it['subtotal'] > 0
                        ? round((float) $it['subtotal'], 2)
                        : max(0.0, round($brutoIt - $descMonto, 2));
                    if ($descMonto >= $brutoIt && $brutoIt > 0) {
                        $subIt = 0.0;
                        $descPct = 100.0;
                    }
                    $sumaNetosItems = round($sumaNetosItems + $subIt, 2);
                    $itemsNormalizados[] = [
                        'codigo'               => trim((string) ($it['codigo'] ?? '')),
                        'descripcion'          => trim((string) ($it['descripcion'] ?? 'ARTÍCULO')),
                        'cantidad'             => $cant,
                        'precio_unitario'      => $pu,
                        'descuento_porcentaje' => $descPct,
                        'descuento'            => $descMonto,
                        'subtotal'             => $subIt,
                    ];
                }

                $totalFinal = round((float) ($v['total'] ?? $sumaNetosItems), 2);
                $descuentoGlobal = max(0.0, round((float) ($v['descuento_global'] ?? 0), 2));
                $subtotalCabecera = $sumaNetosItems > 0 ? $sumaNetosItems : round($totalFinal + $descuentoGlobal, 2);

                $tipoComp = strtoupper((string) ($v['tipo_comprobante'] ?? 'FACTURA_B'));
                if (!in_array($tipoComp, ['FACTURA_A', 'FACTURA_B', 'FACTURA_C', 'REMITO'], true)) {
                    $tipoComp = 'FACTURA_B';
                }

                $codigoFormaHasar = match ($medioModel?->tipo_base ?? 'efectivo') {
                    'tarjeta' => 20,
                    'credito', 'ctacte' => 6,
                    'cheque' => 3,
                    default => 8,
                };

                $pagosLista = [[
                    'id_medio_pago' => $medioModel?->id,
                    'medio_pago'    => $codMedio,
                    'nombre'        => $etiquetaPago,
                    'monto'         => $totalFinal,
                    'cupon'         => $v['cupon'] ?? null,
                    'tipo_base'     => $medioModel?->tipo_base ?? 'efectivo',
                    'codigo_forma'  => $codigoFormaHasar,
                ]];

                if ($dryRun) {
                    $insertadas++;
                    foreach ($itemsNormalizados as $itN) {
                        $prod = $itN['codigo'] !== '' ? Producto::where('codigo', $itN['codigo'])->first() : null;
                        if ($prod && $prod->controla_stock) {
                            $unidadesDescontadas += $itN['cantidad'];
                        }
                    }
                    $resumenTabla[] = [
                        $idOp,
                        $comprobanteProvisorio,
                        $clienteNombre,
                        $etiquetaPago,
                        '$ ' . number_format($totalFinal, 2, ',', '.'),
                        'LISTA PARA IMPORTAR (' . count($itemsNormalizados) . ' ítems)',
                    ];
                    continue;
                }

                // Si hubiera crédito personal en db.mdb, crear Crédito + Cuotas en la presentación TDF activa
                $idCredito = null;
                $cuotasCant = null;
                $valorCuotaRef = null;
                if ($tieneCreditoMdb && $cliente) {
                    $cuotasCant = max(1, (int) ($v['credito']['cuotas'] ?? 1));
                    $valorCuotaRef = round((float) ($v['credito']['valor_cuota'] ?? $totalFinal), 2);
                    $idProvincia = (int) ($sucursal->id_provincia ?: 2);
                    $presActiva = Presentacion::getActivaParaProvincia($idProvincia)
                        ?? Presentacion::where('id_provincia', $idProvincia)->orderByDesc('numero')->first();
                    if ($presActiva) {
                        $nroCred = (string) ($v['credito']['numero'] ?? $idOp);
                        $cred = Credito::create([
                            'id_cliente'       => $cliente->id,
                            'id_sucursal'      => $sucursal->id,
                            'id_presentacion'  => $presActiva->id,
                            'credito'          => $nroCred,
                            'tipo_credito'     => 'C',
                            'importe_original' => $totalFinal,
                            'cantidad_cuotas'  => $cuotasCant,
                            'valor_cuota_ref'  => $valorCuotaRef,
                            'fecha_credito'    => $fechaDia,
                        ]);
                        for ($c = 1; $c <= $cuotasCant; $c++) {
                            Cuota::create([
                                'id_credito'   => $cred->id,
                                'num_cuota'    => $c,
                                'valor_base'   => $valorCuotaRef,
                                'intereses'    => 0,
                                'entrego'      => 0,
                                'saldo_actual' => $valorCuotaRef,
                            ]);
                        }
                        $idCredito = $cred->id;
                    }
                } elseif ($codMedio === 'cuenta_corriente' && $cliente) {
                    $cliente->cargarCuentaCorrienteConCompensacion($totalFinal);
                }

                $obsPartes = ["Contingencia db.mdb (OP #{$idOp})"];
                if (!empty($v['tarjeta_nombre'])) {
                    $obsPartes[] = 'Tarjeta: ' . $v['tarjeta_nombre'];
                }

                $venta = Venta::create([
                    'id_operacion'        => $idOp,
                    'id_sucursal'         => $sucursal->id,
                    'id_punto_venta'      => $pvHasar?->id,
                    'tipo_emision'        => 'fiscal_hasar',
                    'id_usuario'          => $userId,
                    'id_cliente'          => $cliente?->id,
                    'id_caja_sesion'      => $cajaId,
                    'cliente_nombre'      => mb_substr($clienteNombre, 0, 190),
                    'cliente_documento'   => $clienteDoc,
                    'punto_venta'         => $pvNum,
                    'numero_factura'      => $nroComp,
                    'comprobante'         => $comprobanteProvisorio,
                    'tipo_comprobante'    => $tipoComp,
                    'fecha'               => $fechaVenta,
                    'medio_pago'          => $codMedio,
                    'id_medio_pago'       => $medioModel?->id,
                    'pagos'               => $pagosLista,
                    'numero_cupon'        => $v['cupon'] ?? null,
                    'subtotal'            => $subtotalCabecera,
                    'recargo'             => 0,
                    'descuento'           => $descuentoGlobal,
                    'total'               => $totalFinal,
                    'id_credito'          => $idCredito,
                    'cuotas_credito'      => $cuotasCant,
                    'valor_cuota_credito' => $valorCuotaRef,
                    'estado'              => 'completada',
                    'observaciones'       => implode(' | ', $obsPartes),
                    'datos_fiscales'      => [
                        'pendiente_hasar'         => true,
                        'origen_contingencia_mdb' => true,
                        'id_operacion_mdb'        => $idOp,
                        'comprobante_provisorio'  => $comprobanteProvisorio,
                        'condicion_iva_receptor'  => $tipoComp === 'FACTURA_A' ? 1 : 5,
                        'hasar_ip'                => $pvHasar->configuracion['hasar_ip'] ?? null,
                        'modelo'                  => $pvHasar->configuracion['modelo'] ?? 'SMH/PT-250F',
                        'letra'                   => $tipoComp === 'FACTURA_A' ? 'A' : ($tipoComp === 'FACTURA_C' ? 'C' : 'B'),
                        'pagos'                   => $pagosLista,
                        'tarjeta_mdb'             => $v['tarjeta_nombre'] ?? null,
                    ],
                ]);

                // Crear renglones y descontar stock de Ushuaia - San Martín
                $unidVenta = 0.0;
                foreach ($itemsNormalizados as $itN) {
                    $producto = $itN['codigo'] !== ''
                        ? Producto::where('codigo', $itN['codigo'])->first()
                        : null;
                    $descuentaStock = false;

                    if ($producto && $producto->controla_stock) {
                        $stockRow = ProductoStock::firstOrCreate(
                            ['producto_id' => $producto->id, 'sucursal_id' => $sucursal->id],
                            ['stock' => 0, 'precio_venta' => $producto->precio_venta]
                        );
                        $stockAnterior = round((float) $stockRow->stock, 2);
                        $cant = $itN['cantidad'];

                        if ($stockAnterior < $cant) {
                            $faltante = round($cant - $stockAnterior, 2);
                            $stockTrasAlta = round($stockAnterior + $faltante, 2);
                            $stockRow->update(['stock' => $stockTrasAlta]);

                            ProductoMovimiento::create([
                                'producto_id'     => $producto->id,
                                'sucursal_id'     => $sucursal->id,
                                'tipo'            => 'correccion',
                                'cantidad'        => $faltante,
                                'stock_anterior'  => $stockAnterior,
                                'stock_nuevo'     => $stockTrasAlta,
                                'precio_costo'    => $producto->precio_costo ?? 0,
                                'precio_venta'    => $itN['precio_unitario'],
                                'usuario_id'      => $userId,
                                'comprobante'     => $comprobanteProvisorio,
                                'motivo'          => "Ajuste automático por faltante en venta contingencia {$comprobanteProvisorio}",
                                'referencia_type' => Venta::class,
                                'referencia_id'   => $venta->id,
                            ]);
                            $stockAnterior = $stockTrasAlta;
                        }

                        $stockNuevo = round($stockAnterior - $cant, 2);
                        $stockRow->update(['stock' => $stockNuevo]);
                        $descuentaStock = true;
                        $unidVenta += $cant;
                        $unidadesDescontadas += $cant;

                        ProductoMovimiento::create([
                            'producto_id'     => $producto->id,
                            'sucursal_id'     => $sucursal->id,
                            'tipo'            => 'venta',
                            'cantidad'        => -$cant,
                            'stock_anterior'  => $stockAnterior,
                            'stock_nuevo'     => $stockNuevo,
                            'precio_costo'    => $producto->precio_costo ?? 0,
                            'precio_venta'    => $itN['precio_unitario'],
                            'usuario_id'      => $userId,
                            'comprobante'     => $comprobanteProvisorio,
                            'motivo'          => "Venta contingencia db.mdb {$comprobanteProvisorio} (OP #{$idOp})",
                            'referencia_type' => Venta::class,
                            'referencia_id'   => $venta->id,
                        ]);

                        $producto->fecha_ultima_venta = $fechaVenta;
                        $producto->total_ventas_unidades = (float) $producto->total_ventas_unidades + $cant;
                        $producto->total_ventas_operaciones = (int) $producto->total_ventas_operaciones + 1;
                        $producto->save();
                    }

                    VentaItem::create([
                        'id_venta'             => $venta->id,
                        'id_producto'          => $producto?->id,
                        'codigo_producto'      => $itN['codigo'] !== '' ? mb_substr($itN['codigo'], 0, 50) : null,
                        'descripcion'          => mb_substr($itN['descripcion'], 0, 255),
                        'cantidad'             => $itN['cantidad'],
                        'precio_unitario'      => $itN['precio_unitario'],
                        'descuento_porcentaje' => $itN['descuento_porcentaje'],
                        'descuento'            => $itN['descuento'],
                        'subtotal'             => $itN['subtotal'],
                        'descuenta_stock'      => $descuentaStock,
                    ]);
                }

                $insertadas++;
                $resumenTabla[] = [
                    $idOp,
                    "#{$venta->id} ({$venta->comprobante})",
                    $clienteNombre,
                    $etiquetaPago,
                    '$ ' . number_format($totalFinal, 2, ',', '.'),
                    "IMPORTADA (-{$unidVenta} u. stock) | PEND. HASAR",
                ];
            }
        };

        if ($dryRun) {
            $procesar();
        } else {
            DB::transaction($procesar);
        }

        $this->table(
            ['OP MDB', 'Venta / Comprobante', 'Cliente', 'Medio de Pago', 'Total', 'Resultado'],
            $resumenTabla
        );
        $this->info("✓ Resumen: {$insertadas} venta(s) importada(s), {$omitidas} omitida(s) por ya existir, {$unidadesDescontadas} unidad(es) descontada(s) del stock de San Martín.");

        return 0;
    }

    protected function resolverCliente(?array $cliData, int $idSucursal, bool $dryRun): ?Cliente
    {
        if (!$cliData || (int) ($cliData['id_persona'] ?? 0) <= 1) {
            return null;
        }
        $idPersona = (int) $cliData['id_persona'];
        $dniNorm = ltrim(preg_replace('/\D/', '', (string) ($cliData['dni'] ?? '')), '0');

        $porMdb = Cliente::where('obs', 'LIKE', "%MDB IDPERSONA: {$idPersona}%")->first();
        if ($porMdb) {
            return $porMdb;
        }
        if (strlen($dniNorm) >= 6) {
            $porDni = Cliente::where('dni', $dniNorm)->first();
            if ($porDni) {
                return $porDni;
            }
        }
        if ($dryRun || $dniNorm === '') {
            return null;
        }

        $locId = (int) (DB::table('localidades')->where('nombre', 'LIKE', '%Ushuaia%')->value('id')
            ?: DB::table('localidades')->value('id') ?: 1);

        return Cliente::create([
            'id_sucursal'  => $idSucursal,
            'id_localidad' => $locId,
            'dni'          => $dniNorm,
            'cuit'         => $cliData['cuit'] ?? null,
            'nombre'       => trim((string) ($cliData['nombre'] ?? 'CLIENTE CONTINGENCIA')),
            'direccion'    => trim((string) ($cliData['direccion'] ?? '')) ?: 'Sin dirección',
            'tel1'         => trim((string) ($cliData['tel1'] ?? '')) ?: '0',
            'limite'       => (float) ($cliData['limite'] ?? 500000),
            'max_cuotas'   => 3,
            'tipo_haber'   => 1,
            'obs'          => "MDB IDPERSONA: {$idPersona}",
        ]);
    }

    protected function resolverMedioPago(string $fpMdb, string $tarjetaNombre, bool $tieneCredito): array
    {
        if ($tieneCredito) {
            return ['credito_personal', 'Crédito Personal'];
        }
        $fp = strtoupper(trim($fpMdb));
        $tj = strtoupper(trim($tarjetaNombre));

        if (str_contains($fp, 'TARJETA') || $tj !== '') {
            if (str_contains($tj, 'ELECTRON') || str_contains($tj, 'MAESTRO') || str_contains($tj, 'DEBITO') || str_contains($tj, 'DÉBITO') || str_contains($fp, 'DEBITO')) {
                return ['tarjeta_debito', $tj !== '' ? "Tarjeta Débito ({$tj})" : 'Tarjeta Débito'];
            }
            return ['tarjeta_credito', $tj !== '' ? "Tarjeta Crédito ({$tj})" : 'Tarjeta Crédito'];
        }
        if (str_contains($fp, 'DEBITO') || str_contains($fp, 'DÉBITO')) {
            return ['tarjeta_debito', 'Tarjeta Débito'];
        }
        if (str_contains($fp, 'MERCADO') || str_contains($fp, 'TRANSFER') || str_contains($fp, 'QR')) {
            return ['transferencia', 'Transferencia Bancaria / QR'];
        }
        if (str_contains($fp, 'CTA')) {
            return ['cuenta_corriente', 'Cuenta Corriente'];
        }
        if (str_contains($fp, 'CREDITO')) {
            return ['credito_personal', 'Crédito Personal'];
        }
        return ['efectivo', 'Efectivo'];
    }

    protected function exportarDesdeMdb(string $mdbPath, string $password, int $desdeOp, string $jsonPath): bool
    {
        if (!is_file($mdbPath)) {
            $this->error("No existe db.mdb en: {$mdbPath}");
            return false;
        }
        if (!class_exists('COM')) {
            $this->error('COM/ADODB solo está disponible en Windows.');
            return false;
        }

        $pwdClause = $password !== '' ? "Jet OLEDB:Database Password={$password};" : '';
        $conn = null;
        foreach (['Microsoft.ACE.OLEDB.12.0', 'Microsoft.ACE.OLEDB.16.0', 'Microsoft.Jet.OLEDB.4.0'] as $prov) {
            try {
                $c = new COM('ADODB.Connection');
                $c->Open("Provider={$prov};Data Source={$mdbPath};{$pwdClause}Persist Security Info=False;");
                $conn = $c;
                break;
            } catch (\Throwable $e) {
            }
        }
        if (!$conn) {
            $this->error('No se pudo abrir db.mdb mediante ADODB.');
            return false;
        }

        $clean = fn ($v) => trim(preg_replace('/\s+/', ' ', mb_convert_encoding((string) ($v ?? ''), 'UTF-8', 'Windows-1252')));

        try {
            $tarjetasMap = [];
            $rt = $conn->Execute('SELECT idtarjeta, Tarjeta FROM [TARJETAS]');
            while (!$rt->EOF) {
                $tarjetasMap[(int) $rt->Fields('idtarjeta')->Value] = $clean($rt->Fields('Tarjeta')->Value);
                $rt->MoveNext();
            }
            $rt->Close();

            $rs = $conn->Execute("SELECT * FROM [MOVIMIENTO] WHERE Operacion = 'VENTA' AND id_operacion >= {$desdeOp} ORDER BY id_operacion ASC");
            $ventas = [];
            while (!$rs->EOF) {
                $op = (int) $rs->Fields('id_operacion')->Value;
                $idCli = (int) ($rs->Fields('idcliente')->Value ?? 1);
                $rawFecha = (string) ($rs->Fields('fecha')->Value ?? '');
                $rawHora = $clean($rs->Fields('hora')->Value ?? '00:00:00');
                $ts = strtotime(str_replace('/', '-', substr($rawFecha, 0, 10)));
                $fechaYmd = $ts ? date('Y-m-d', $ts) : date('Y-m-d');
                if (!preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $rawHora)) {
                    $rawHora = '12:00:00';
                } elseif (strlen($rawHora) === 5) {
                    $rawHora .= ':00';
                }

                $rawComp = strtoupper($clean($rs->Fields('Comprobante')->Value));
                $tipoComp = str_contains($rawComp, 'FACTURA A') ? 'FACTURA_A'
                    : (str_contains($rawComp, 'FACTURA C') ? 'FACTURA_C'
                    : (str_contains($rawComp, 'REMITO') ? 'REMITO' : 'FACTURA_B'));

                $cliInfo = null;
                if ($idCli > 1) {
                    $rp = $conn->Execute("SELECT * FROM [PERSONAS] WHERE IDPERSONA = {$idCli}");
                    if (!$rp->EOF) {
                        $cliInfo = [
                            'id_persona' => $idCli,
                            'nombre'     => $clean($rp->Fields('RSOCIAL')->Value),
                            'dni'        => preg_replace('/\D/', '', $clean($rp->Fields('CUIT')->Value ?: $rp->Fields('LEGAJO')->Value)),
                            'cuit'       => $clean($rp->Fields('CUIT')->Value),
                            'direccion'  => $clean($rp->Fields('DOMICILIO')->Value ?? ''),
                            'tel1'       => $clean($rp->Fields('TELEFONO')->Value ?? ''),
                        ];
                    }
                    $rp->Close();
                }

                $tarjetaNombre = '';
                $rmt = $conn->Execute("SELECT idtarjeta FROM [MOVIMIENTO_TARJETAS] WHERE ID_OPERACION = {$op}");
                if (!$rmt->EOF) {
                    $idTj = (int) $rmt->Fields('idtarjeta')->Value;
                    $tarjetaNombre = $tarjetasMap[$idTj] ?? '';
                }
                $rmt->Close();

                $creditoInfo = null;
                $rmc = $conn->Execute("SELECT NUMERO, TOTAL, CUOTA FROM [MOVIMIENTO_CREDITOS] WHERE ID_OPERACION = {$op}");
                if (!$rmc->EOF && (float) $rmc->Fields('TOTAL')->Value > 0 && (int) $rmc->Fields('CUOTA')->Value > 0) {
                    $creditoInfo = [
                        'numero'      => $clean($rmc->Fields('NUMERO')->Value),
                        'valor_cuota' => round((float) $rmc->Fields('TOTAL')->Value, 2),
                        'cuotas'      => (int) $rmc->Fields('CUOTA')->Value,
                    ];
                }
                $rmc->Close();

                $ventas[$op] = [
                    'id_operacion'     => $op,
                    'tipo_comprobante' => $tipoComp,
                    'pv_mdb'           => (int) preg_replace('/\D/', '', $clean($rs->Fields('sucursal')->Value)) ?: 10,
                    'ncomprobante_mdb' => (int) preg_replace('/\D/', '', $clean($rs->Fields('ncomprobante')->Value)) ?: $op,
                    'fecha_hora'       => "{$fechaYmd} {$rawHora}",
                    'forma_pago_mdb'   => $clean($rs->Fields('formadepago')->Value),
                    'tarjeta_nombre'   => $tarjetaNombre,
                    'bruto'            => round((float) ($rs->Fields('bruto')->Value ?? 0), 2),
                    'descuento_global' => round((float) ($rs->Fields('descuento')->Value ?? 0), 2),
                    'total'            => round((float) ($rs->Fields('totalneto')->Value ?? 0), 2),
                    'cliente'          => $cliInfo,
                    'credito'          => $creditoInfo,
                    'items'            => [],
                ];
                $rs->MoveNext();
            }
            $rs->Close();

            if (!empty($ventas)) {
                $opsList = implode(',', array_keys($ventas));
                $rd = $conn->Execute("SELECT * FROM [MOVIMIENTO_DETALLE] WHERE id_operacion IN ({$opsList}) ORDER BY id_operacion ASC, IDDETALLE ASC");
                while (!$rd->EOF) {
                    $op = (int) $rd->Fields('id_operacion')->Value;
                    if (isset($ventas[$op])) {
                        $descClean = rtrim($clean($rd->Fields('descripcion')->Value), ' -');
                        $ventas[$op]['items'][] = [
                            'codigo'          => $clean($rd->Fields('idproducto')->Value),
                            'descripcion'     => $descClean !== '' ? $descClean : 'ARTÍCULO',
                            'cantidad'        => round((float) ($rd->Fields('cantidad')->Value ?? 1), 2),
                            'precio_unitario' => round((float) ($rd->Fields('precio_unitario')->Value ?? 0), 2),
                            'descuento'       => round((float) ($rd->Fields('descuento')->Value ?? 0), 2),
                            'subtotal'        => round((float) ($rd->Fields('totalproducto')->Value ?? 0), 2),
                        ];
                    }
                    $rd->MoveNext();
                }
                $rd->Close();
            }

            $dir = dirname($jsonPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            $out = [
                'meta' => [
                    'exported_at'     => now()->toIso8601String(),
                    'mdb_mtime'       => date('Y-m-d H:i:s', filemtime($mdbPath)),
                    'desde_operacion' => $desdeOp,
                    'sucursal'        => 'US',
                    'cantidad_ventas' => count($ventas),
                ],
                'ventas' => array_values($ventas),
            ];
            file_put_contents($jsonPath, json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
            $this->info("✓ Exportadas " . count($ventas) . " venta(s) desde db.mdb hacia {$jsonPath}");
            return true;
        } finally {
            try {
                $conn->Close();
            } catch (\Throwable $e) {
            }
        }
    }
}
