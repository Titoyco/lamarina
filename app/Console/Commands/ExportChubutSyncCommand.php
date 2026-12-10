<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use PDO;

class ExportChubutSyncCommand extends Command
{
    protected $signature = 'app:export-chubut-sync
        {--source=lamarina : Base MySQL local donde se importó el SQL actualizado de Chubut}
        {--output=storage/app/chubut_sync.json.gz : Ruta de salida del paquete portable}
        {--creditos-desde=2025-01-01 : Exportar todos los créditos desde esta fecha (además de todos los abiertos, modificados >= 2026-10-01 y todos los RE/DE)}
        {--recibos-desde=2026-09-01 : Exportar recibos desde esta fecha}
        {--novedades-desde=2026-09-01 : Exportar novedades desde esta fecha}
        {--rendis-desde=2026-01-01 : Exportar devoluciones BCH (rendis) desde esta fecha}';

    protected $description = 'Exporta un paquete portable y compacto (.json.gz) desde la BD MySQL actualizada de Chubut para sincronizar Donweb sin afectar Ushuaia.';

    public function handle(): int
    {
        ini_set('memory_limit', '1536M');
        set_time_limit(0);

        $sourceDb = (string) $this->option('source');
        $outRel = (string) $this->option('output');
        $outPath = str_starts_with($outRel, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $outRel)
            ? $outRel
            : base_path($outRel);

        $creditosDesde = (string) $this->option('creditos-desde');
        $recibosDesde = (string) $this->option('recibos-desde');
        $novedadesDesde = (string) $this->option('novedades-desde');
        $rendisDesde = (string) $this->option('rendis-desde');

        $host = config('database.connections.mysql.host', '127.0.0.1');
        $port = config('database.connections.mysql.port', '3306');
        $user = config('database.connections.mysql.username', 'root');
        $pass = config('database.connections.mysql.password', '');

        try {
            $pdo = new PDO("mysql:host={$host};port={$port};dbname={$sourceDb};charset=utf8mb4", $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (\Throwable $e) {
            $this->error("No se pudo conectar a la BD '{$sourceDb}': " . $e->getMessage());
            return 1;
        }

        $this->info("Exportando paquete Chubut desde '{$sourceDb}'...");

        // 1. Variables y terminales
        $var = $pdo->query("SELECT * FROM variables WHERE ID = 1")->fetch() ?: [];
        $terms = $pdo->query("SELECT ID_TERMINAL, NOMBRE_TERMINAL, ID_VENTA_TERMINAL FROM terminales")->fetchAll();
        $maxRecibo = (int) $pdo->query("SELECT MAX(ID_RECIBO) FROM recibos")->fetchColumn();

        $meta = [
            'exported_at'         => now()->toIso8601String(),
            'source_db'           => $sourceDb,
            'presentacion_actual' => (int) ($var['PRESENTACION'] ?? 107),
            'fecha_pres'          => (string) ($var['FECHA_PRES'] ?? date('Y-m-d')),
            'interes'             => (float) ($var['INTERES'] ?? 0.06),
            'interes_mora'        => (float) ($var['INTERES_MORA'] ?? 0.06),
            'ultimo_recibo'       => max($maxRecibo, (int) ($var['N_RECIBO'] ?? 0)),
            'terminales'          => $terms,
        ];

        // 2. Localidades
        $localidades = [];
        foreach ($pdo->query("SELECT ID_LOC, NOMBRE_LOC, CP_LOC FROM localidades ORDER BY ID_LOC ASC") as $l) {
            $localidades[] = [(int) $l['ID_LOC'], mb_strtoupper(trim((string) $l['NOMBRE_LOC']), 'UTF-8'), $l['CP_LOC'] ? (string) $l['CP_LOC'] : null];
        }
        $this->line("  Localidades: " . count($localidades));

        // 3. Contactos (último valor no vacío por DNI)
        $contactosMap = [];
        foreach ($pdo->query("SELECT DNI, DOMICILIO, LOCALIDAD, TEL1, TEL2, MAIL, OBSERVACIONES FROM contactos ORDER BY ID_CONTACTO ASC") as $c) {
            $dni = (int) $c['DNI'];
            if (!isset($contactosMap[$dni])) {
                $contactosMap[$dni] = ['dom' => null, 'loc' => null, 't1' => null, 't2' => null, 'mail' => null, 'obs' => null];
            }
            if (trim((string) ($c['DOMICILIO'] ?? '')) !== '') $contactosMap[$dni]['dom'] = trim((string) $c['DOMICILIO']);
            if ((int) ($c['LOCALIDAD'] ?? 0) > 0) $contactosMap[$dni]['loc'] = (int) $c['LOCALIDAD'];
            if (trim((string) ($c['TEL1'] ?? '')) !== '') $contactosMap[$dni]['t1'] = trim((string) $c['TEL1']);
            if (trim((string) ($c['TEL2'] ?? '')) !== '') $contactosMap[$dni]['t2'] = trim((string) $c['TEL2']);
            if (trim((string) ($c['MAIL'] ?? '')) !== '') $contactosMap[$dni]['mail'] = trim((string) $c['MAIL']);
            if (trim((string) ($c['OBSERVACIONES'] ?? '')) !== '') $contactosMap[$dni]['obs'] = trim((string) $c['OBSERVACIONES']);
        }

        // 4. Clientes (todos los de Chubut, con ESTADO y FECHA_ESTADO bancarios!)
        // Tupla: [dni, nombre, interior, loc_src, dom, t1, t2, mail, saldo, limite, max_cuotas, susp, obs, cbu, medio_pago, tipo_haber, estado_banco, fecha_estado, fecha_alta, fecha_modif]
        $clientes = [];
        foreach ($pdo->query("SELECT * FROM clientes ORDER BY DNI ASC") as $r) {
            $dni = (int) $r['DNI'];
            if ($dni <= 0) continue;
            $ci = $contactosMap[$dni] ?? [];
            $fEst = !empty($r['FECHA_ESTADO']) && $r['FECHA_ESTADO'] !== '0000-00-00' ? substr((string) $r['FECHA_ESTADO'], 0, 10) : null;
            $fAlta = !empty($r['FECHA_ALTA']) && !str_starts_with((string) $r['FECHA_ALTA'], '0000') ? (string) $r['FECHA_ALTA'] : null;
            $fMod = !empty($r['FECHA_MODIF']) && !str_starts_with((string) $r['FECHA_MODIF'], '0000') ? (string) $r['FECHA_MODIF'] : null;
            $est = strtoupper(trim((string) ($r['ESTADO'] ?? '')));

            $clientes[] = [
                $dni,
                trim((string) ($r['RSOCIAL'] ?? '')) ?: ('CLIENTE DNI ' . $dni),
                !empty($r['INTERIOR']) && (int) $r['INTERIOR'] === 1 ? 1 : 0,
                $ci['loc'] ?? null,
                $ci['dom'] ?? 'S/D',
                $ci['t1'] ?? 'S/T',
                $ci['t2'] ?? null,
                $ci['mail'] ?? null,
                round((float) ($r['SALDO'] ?? 0), 2),
                round((float) ($r['LIMITE'] ?? 0) ?: 200000.00, 2),
                (int) ($r['MAX_CUOTAS'] ?? 3),
                !empty($r['SUSPENDIDO']) ? 1 : 0,
                trim((string) ($r['OBSERVACIONES'] ?? '')) !== '' ? trim((string) $r['OBSERVACIONES']) : ($ci['obs'] ?? null),
                trim((string) ($r['CBU'] ?? '')) ?: null,
                (int) ($r['MEDIO_PAGO'] ?? 1),
                (int) ($r['TIPO_HABER'] ?? 1),
                $est !== '' ? $est : null,
                $fEst,
                $fAlta,
                $fMod,
            ];
        }
        $this->line("  Clientes: " . count($clientes));

        // 5. Autorizados
        $autorizados = [];
        foreach ($pdo->query("SELECT DNI_TITULAR, DNI_AUTORIZADO, RELACION_AUT, FECHA_AUTORIZADO, LIMITE_AUT FROM autorizados ORDER BY ID_AUTORIZACION ASC") as $a) {
            $fAut = !empty($a['FECHA_AUTORIZADO']) && $a['FECHA_AUTORIZADO'] !== '0000-00-00' ? (string) $a['FECHA_AUTORIZADO'] : null;
            $autorizados[] = [
                (int) $a['DNI_TITULAR'],
                (int) $a['DNI_AUTORIZADO'],
                trim((string) ($a['RELACION_AUT'] ?? '')) ?: 'Familiar',
                $fAut,
                round((float) ($a['LIMITE_AUT'] ?? 0) ?: 50000.00, 2),
            ];
        }
        $this->line("  Autorizados: " . count($autorizados));

        // 6. Créditos en alcance: >= creditosDesde OR abiertos OR baja >= 2026-10-01 OR RE/DE OR con cuota impaga/cobrada >= 2026-10-01
        // Incluye pres_origen exacto = MIN(cuotas.PRESENTACION - cuotas.CUOTA)
        $stmtPres = $pdo->query("SELECT TERMINAL, ID_VENTA, MIN(CAST(PRESENTACION AS SIGNED) - CAST(CUOTA AS SIGNED)) as pres_origen FROM cuotas GROUP BY TERMINAL, ID_VENTA");
        $presOrigenMap = [];
        while ($pr = $stmtPres->fetch()) {
            $presOrigenMap[trim((string) $pr['TERMINAL']) . '_' . (int) $pr['ID_VENTA']] = (int) $pr['pres_origen'];
        }

        $presActual = (int) ($meta['presentacion_actual'] ?? 107);

        $sqlVentas = "
            SELECT v.DNI, v.ID_VENTA, v.TERMINAL, v.IMPORTE, v.VALOR_CUOTA, v.CANTIDAD_CUOTAS, v.AUTORIZADO, v.FECHA_COMPRA, v.FECHA_BAJA
            FROM ventas v
            WHERE v.FECHA_COMPRA >= :cdesde
               OR v.FECHA_BAJA IS NULL
               OR v.FECHA_BAJA >= '2026-10-01'
               OR v.TERMINAL IN ('RE', 'DE')
               OR EXISTS (
                   SELECT 1 FROM cuotas q
                   WHERE q.ID_VENTA = v.ID_VENTA AND q.TERMINAL = v.TERMINAL
                     AND (
                         q.A_PAGAR > 0
                         OR q.FECHA_COBRO >= '2026-10-01'
                         OR (q.FECHA_COBRO IS NULL AND q.PRESENTACION >= :presActual AND (q.VALOR_CUOTA + q.INTERESES - q.ENTREGO) > 0.01)
                     )
               )
            ORDER BY v.TERMINAL ASC, v.ID_VENTA ASC
        ";
        $stV = $pdo->prepare($sqlVentas);
        $stV->execute([':cdesde' => $creditosDesde, ':presActual' => $presActual]);

        $creditos = [];
        $ventaKeysEnScope = [];
        $ventaCanceladaMap = [];
        while ($v = $stV->fetch()) {
            $term = strtoupper(trim((string) ($v['TERMINAL'] ?: 'T')));
            $idV = (int) $v['ID_VENTA'];
            $key = $term . '_' . $idV;
            $ventaKeysEnScope[$key] = true;

            $fCompra = !empty($v['FECHA_COMPRA']) && !str_starts_with((string) $v['FECHA_COMPRA'], '0000')
                ? substr((string) $v['FECHA_COMPRA'], 0, 10)
                : date('Y-m-d');
            $fBaja = !empty($v['FECHA_BAJA']) && !str_starts_with((string) $v['FECHA_BAJA'], '0000')
                ? substr((string) $v['FECHA_BAJA'], 0, 10)
                : null;
            $ventaCanceladaMap[$key] = ($fBaja !== null);

            $presOrig = $presOrigenMap[$key] ?? ($meta['presentacion_actual'] - 1);
            if ($presOrig < 1) {
                $presOrig = 1;
            }

            // Tupla: [term, id_venta, dni, aut_dni, pres_origen, importe, cant_cuotas, valor_cuota, fecha_compra, fecha_baja]
            $creditos[] = [
                $term,
                $idV,
                (int) $v['DNI'],
                (int) ($v['AUTORIZADO'] ?? 0),
                $presOrig,
                round((float) $v['IMPORTE'], 2),
                (int) $v['CANTIDAD_CUOTAS'],
                round((float) $v['VALOR_CUOTA'], 2),
                $fCompra,
                $fBaja,
            ];
        }
        $this->line("  Créditos en alcance: " . count($creditos));

        // 7. Cuotas de los créditos en alcance
        //    NOTA CRÍTICA: En la BD legacy de Chubut, `cuotas.A_PAGAR` solo se completa al cerrar cada lote
        //    (PRESENTACION < presentacion_actual). Todas las cuotas impagas del lote vigente y futuros
        //    (PRESENTACION >= presentacion_actual, FECHA_COBRO IS NULL, venta sin FECHA_BAJA) figuran con
        //    A_PAGAR = 0.00 aunque todavía deben `VALOR_CUOTA + INTERESES - ENTREGO`.
        $cuotas = [];
        $cuotasFuturasRecuperadas = 0;
        $stQ = $pdo->query("SELECT TERMINAL, ID_VENTA, CUOTA, VALOR_CUOTA, INTERESES, ENTREGO, A_PAGAR, PRESENTACION, FECHA_COBRO, MEDIO_PAGO, BANCO_ENVIO FROM cuotas ORDER BY TERMINAL ASC, ID_VENTA ASC, CUOTA ASC");
        while ($q = $stQ->fetch()) {
            $term = strtoupper(trim((string) ($q['TERMINAL'] ?: 'T')));
            $idV = (int) $q['ID_VENTA'];
            $vKey = $term . '_' . $idV;
            if (!isset($ventaKeysEnScope[$vKey])) {
                continue;
            }
            $fCobro = !empty($q['FECHA_COBRO']) && !str_starts_with((string) $q['FECHA_COBRO'], '0000')
                ? substr((string) $q['FECHA_COBRO'], 0, 10)
                : null;

            $valBase = round((float) $q['VALOR_CUOTA'], 2);
            $intereses = round((float) $q['INTERESES'], 2);
            $entrego = round((float) $q['ENTREGO'], 2);
            $aPagar = round((float) $q['A_PAGAR'], 2);
            $presCuota = (int) ($q['PRESENTACION'] ?? 0);

            if ($aPagar > 0.0) {
                $saldoActual = $aPagar;
            } elseif ($fCobro === null && $presCuota >= $presActual && empty($ventaCanceladaMap[$vKey])) {
                $saldoActual = max(0.0, round($valBase + $intereses - $entrego, 2));
                if ($saldoActual > 0.0) {
                    $cuotasFuturasRecuperadas++;
                }
            } else {
                $saldoActual = 0.0;
            }

            // Tupla: [term, id_venta, num_cuota, valor_base, intereses, entrego, saldo_actual, fecha_cobro, medio_pago, banco_envio]
            $cuotas[] = [
                $term,
                $idV,
                (int) $q['CUOTA'],
                $valBase,
                $intereses,
                $entrego,
                $saldoActual,
                $fCobro,
                trim((string) ($q['MEDIO_PAGO'] ?? '')) ?: null,
                trim((string) ($q['BANCO_ENVIO'] ?? '')) ?: null,
            ];
        }
        $this->line("  Cuotas en alcance: " . count($cuotas) . " (incluye {$cuotasFuturasRecuperadas} cuotas vigentes/futuras con saldo calculado desde VALOR_CUOTA+INTERESES-ENTREGO)");

        // 8. Recibos desde $recibosDesde
        $stR = $pdo->prepare("SELECT ID_RECIBO, DNI_RECIBO, ID_VENTA_REC, TERMINAL_REC, CUOTA_REC, VALOR_COBRADO, TIPO_COBRO, FECHA_REC FROM recibos WHERE FECHA_REC >= :rdesde ORDER BY ID_RECIBO ASC, subID ASC");
        $stR->execute([':rdesde' => $recibosDesde]);
        $recibosGrouped = [];
        while ($r = $stR->fetch()) {
            $rid = (int) $r['ID_RECIBO'];
            if (!isset($recibosGrouped[$rid])) {
                $recibosGrouped[$rid] = [
                    'num'   => $rid,
                    'dni'   => (int) $r['DNI_RECIBO'],
                    'term'  => strtoupper(trim((string) ($r['TERMINAL_REC'] ?: 'T'))),
                    'tipo'  => (int) ($r['TIPO_COBRO'] ?? 1),
                    'fecha' => !empty($r['FECHA_REC']) && !str_starts_with((string) $r['FECHA_REC'], '0000') ? (string) $r['FECHA_REC'] : now()->toDateTimeString(),
                    'items' => [],
                ];
            }
            $recibosGrouped[$rid]['items'][] = [
                strtoupper(trim((string) ($r['TERMINAL_REC'] ?: 'T'))),
                (int) $r['ID_VENTA_REC'],
                (int) $r['CUOTA_REC'],
                round((float) $r['VALOR_COBRADO'], 2),
            ];
        }
        $recibos = array_values($recibosGrouped);
        $this->line("  Recibos (>= {$recibosDesde}): " . count($recibos));

        // 9. Novedades desde $novedadesDesde
        $stN = $pdo->prepare("SELECT DNI_NOVEDAD, NOVEDAD, FECHA, TIPO_NOVEDAD, METODO FROM novedades WHERE FECHA >= :ndesde ORDER BY ID_NOVEDAD ASC");
        $stN->execute([':ndesde' => $novedadesDesde]);
        $novedades = [];
        while ($n = $stN->fetch()) {
            $msg = trim((string) ($n['NOVEDAD'] ?? ''));
            if ($msg === '') continue;
            $novedades[] = [
                (int) $n['DNI_NOVEDAD'],
                $msg,
                !empty($n['FECHA']) && !str_starts_with((string) $n['FECHA'], '0000') ? (string) $n['FECHA'] : now()->toDateTimeString(),
                (int) ($n['TIPO_NOVEDAD'] ?? 1),
                trim((string) ($n['METODO'] ?? '')) ?: 'SISTEMA',
            ];
        }
        $this->line("  Novedades (>= {$novedadesDesde}): " . count($novedades));

        // 10. Rendis BCH desde $rendisDesde (para poblar envios_bancarios BCH + cuotas.estado_bancario)
        $stB = $pdo->prepare("SELECT ID_VENTA, TERMINAL, CUOTA, FECHA_RENDI, DNI, VALOR_COBRADO, ESTADO_RENDI FROM rendis WHERE FECHA_RENDI >= :bdesde ORDER BY FECHA_RENDI ASC, ID_VENTA ASC, CUOTA ASC");
        $stB->execute([':bdesde' => $rendisDesde]);
        $rendis = [];
        while ($b = $stB->fetch()) {
            $est = strtoupper(trim((string) ($b['ESTADO_RENDI'] ?? '')));
            if ($est === '') continue;
            // Tupla: [term, id_venta, cuota, dni, fecha_rendi, valor, estado]
            $rendis[] = [
                strtoupper(trim((string) ($b['TERMINAL'] ?: 'T'))),
                (int) $b['ID_VENTA'],
                (int) $b['CUOTA'],
                (int) $b['DNI'],
                substr((string) $b['FECHA_RENDI'], 0, 10),
                round((float) $b['VALOR_COBRADO'], 2),
                $est,
            ];
        }
        $this->line("  Rendis BCH (>= {$rendisDesde}): " . count($rendis));

        $payload = [
            'meta'        => $meta,
            'localidades' => $localidades,
            'clientes'    => $clientes,
            'autorizados' => $autorizados,
            'creditos'    => $creditos,
            'cuotas'      => $cuotas,
            'recibos'     => $recibos,
            'novedades'   => $novedades,
            'rendis'      => $rendis,
        ];

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        if ($json === false) {
            $this->error('Error codificando JSON: ' . json_last_error_msg());
            return 1;
        }

        $dir = dirname($outPath);
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $gz = gzencode($json, 9);
        file_put_contents($outPath, $gz);

        $mbJson = round(strlen($json) / 1048576, 2);
        $mbGz = round(strlen($gz) / 1048576, 2);
        $this->info("✓ Paquete generado en: {$outPath} ({$mbGz} MB comprimido / {$mbJson} MB JSON)");

        return 0;
    }
}
