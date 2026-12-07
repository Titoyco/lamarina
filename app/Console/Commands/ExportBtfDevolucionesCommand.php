<?php

namespace App\Console\Commands;

use COM;
use Exception;
use Illuminate\Console\Command;

class ExportBtfDevolucionesCommand extends Command
{
    protected $signature = 'app:export-btf-devoluciones
                            {--path= : Ruta a db.mdb (por defecto base_path/db.mdb)}
                            {--password=namuncura230874 : Clave de db.mdb}
                            {--desde=2026-01-01 : Fecha mínima (YYYY-MM-DD)}
                            {--output= : Ruta de salida (por defecto storage/app/btf_devoluciones_2026.json.gz)}';

    protected $description = 'Exporta el histórico mensual de devoluciones/acreditaciones BTF (PAGADO, S/FONDOS, S/CONTRATO, NO HAY CUENTA, etc.) desde db.mdb a un archivo portátil .json.gz';

    public function handle(): int
    {
        $dbPath = $this->option('path') ?: base_path('db.mdb');
        $password = (string) ($this->option('password') ?? '');
        $desde = (string) ($this->option('desde') ?: '2026-01-01');
        $outputPath = $this->option('output') ?: storage_path('app/btf_devoluciones_2026.json.gz');

        if (!file_exists($dbPath)) {
            $this->error("No se encontró db.mdb en: {$dbPath}");
            return 1;
        }
        if (!class_exists('COM')) {
            $this->error('Se requiere la extensión PHP COM/ADODB en Windows para leer db.mdb.');
            return 1;
        }

        $conn = null;
        $pwdClause = $password !== '' ? "Jet OLEDB:Database Password={$password};" : '';
        foreach ([
            "Provider=Microsoft.ACE.OLEDB.12.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
            "Provider=Microsoft.ACE.OLEDB.16.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
            "Provider=Microsoft.Jet.OLEDB.4.0;Data Source={$dbPath};{$pwdClause}Persist Security Info=False;",
        ] as $cs) {
            try {
                $c = new COM('ADODB.Connection');
                $c->Open($cs);
                $conn = $c;
                break;
            } catch (\Throwable $e) {
            }
        }

        if (!$conn) {
            $this->error('No se pudo conectar a db.mdb.');
            return 1;
        }

        try {
            $sql = "SELECT m.id_operacion, m.ncomprobante, m.fecha, m.idcliente, m.totalneto, m.estado, p.Cuit, cp.[NRO CTA] AS NRO_CTA
                    FROM (MOVIMIENTO m
                    LEFT JOIN PERSONAS p ON m.idcliente = p.IDPERSONA)
                    LEFT JOIN CREDITOS_PERSONAS cp ON m.idcliente = cp.IDPERSONA
                    WHERE m.Comprobante = 'ACREDITACION' AND m.fecha >= #{$desde}#
                    ORDER BY m.fecha ASC, m.id_operacion ASC";

            $rs = $conn->Execute($sql);
            $rows = [];
            while (!$rs->EOF) {
                $rawFecha = (string) ($rs->Fields('fecha')->Value ?? '');
                $fecha = null;
                if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})/', trim($rawFecha), $m)) {
                    $fecha = sprintf('%04d-%02d-%02d', (int) $m[3], (int) $m[2], (int) $m[1]);
                } elseif ($rawFecha !== '') {
                    try {
                        $fecha = (new \DateTime($rawFecha))->format('Y-m-d');
                    } catch (\Throwable $e) {
                    }
                }
                if (!$fecha) {
                    $rs->MoveNext();
                    continue;
                }

                $rawCuit = preg_replace('/\D/', '', (string) ($rs->Fields('Cuit')->Value ?? ''));
                $dni = $rawCuit;
                if (strlen($rawCuit) === 11 && in_array(substr($rawCuit, 0, 2), ['20', '23', '24', '27', '30', '33', '34'], true)) {
                    $dni = substr($rawCuit, 2, 8);
                }

                $estado = trim((string) ($rs->Fields('estado')->Value ?? ''));
                if (!mb_check_encoding($estado, 'UTF-8')) {
                    $estado = mb_convert_encoding($estado, 'UTF-8', 'Windows-1252');
                }

                $rows[] = [
                    'op'    => (string) $rs->Fields('id_operacion')->Value,
                    'ncomp' => trim((string) ($rs->Fields('ncomprobante')->Value ?? '')),
                    'fecha' => $fecha,
                    'pers'  => (int) $rs->Fields('idcliente')->Value,
                    'dni'   => ltrim($dni, '0') ?: '0',
                    'cta'   => trim((string) ($rs->Fields('NRO_CTA')->Value ?? '')),
                    'imp'   => round((float) ($rs->Fields('totalneto')->Value ?? 0), 2),
                    'est'   => strtoupper($estado),
                ];
                $rs->MoveNext();
            }
            $rs->Close();
            $conn->Close();

            $payload = [
                'meta' => [
                    'generated_at' => now()->toIso8601String(),
                    'desde'        => $desde,
                    'count'        => count($rows),
                ],
                'devoluciones' => $rows,
            ];

            $dir = dirname($outputPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            $gz = gzencode(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE), 6);
            file_put_contents($outputPath, $gz);

            $kb = round(strlen($gz) / 1024, 1);
            $this->info("✓ Exportadas " . count($rows) . " acreditaciones/devoluciones BTF desde {$desde} ({$kb} KB) -> {$outputPath}");
            return 0;
        } catch (\Throwable $e) {
            try { $conn->Close(); } catch (\Throwable $ignored) {}
            $this->error('Error exportando devoluciones BTF: ' . $e->getMessage());
            return 1;
        }
    }
}
