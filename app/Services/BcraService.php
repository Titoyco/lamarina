<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class BcraService
{
    protected const BASE_URL = 'https://api.bcra.gob.ar/centraldedeudores/v1.0';

    public const SITUACIONES = [
        0 => ['label' => 'Sin deuda', 'detalle' => 'Sin deuda / Cancelado / No informado', 'severidad' => 'neutral'],
        1 => ['label' => 'Normal', 'detalle' => 'Situación normal (atraso hasta 31 días)', 'severidad' => 'ok'],
        2 => ['label' => 'Seguimiento especial', 'detalle' => 'Con seguimiento especial / riesgo bajo (31 a 90 días de atraso)', 'severidad' => 'warning'],
        3 => ['label' => 'Con problemas', 'detalle' => 'Con problemas / riesgo medio (90 a 180 días de atraso)', 'severidad' => 'danger'],
        4 => ['label' => 'Alto riesgo insolvencia', 'detalle' => 'Alto riesgo de insolvencia (180 días a 1 año de atraso)', 'severidad' => 'critical'],
        5 => ['label' => 'Irrecuperable', 'detalle' => 'Irrecuperable (atraso mayor a 1 año)', 'severidad' => 'critical'],
        6 => ['label' => 'Irrec. disp. técnica', 'detalle' => 'Irrecuperable por disposición técnica', 'severidad' => 'critical'],
    ];

    /**
     * Consulta integral en la API oficial de la Central de Deudores del BCRA (v1.0):
     * - Deuda actual por entidad financiera
     * - Historial de los últimos 24 meses
     * - Cheques rechazados
     * Y calcula el semáforo de riesgo y alertas de morosidad (situación > 1).
     */
    public function consultar(string $cuit, bool $forzar = false): array
    {
        $cuitLimpio = preg_replace('/[^0-9]/', '', trim($cuit));

        if (strlen($cuitLimpio) !== 11) {
            return [
                'exito' => false,
                'error' => 'El CUIT/CUIL debe tener exactamente 11 dígitos numéricos (recibido: "' . $cuit . '").',
            ];
        }

        if (!$this->validarDigitoVerificadorCuit($cuitLimpio)) {
            return [
                'exito' => false,
                'error' => "El CUIT/CUIL {$cuitLimpio} no supera la validación del dígito verificador. Verifique que esté bien escrito.",
            ];
        }

        $cacheKey = "bcra_central_deudores_{$cuitLimpio}";
        if ($forzar) {
            Cache::forget($cacheKey);
        }

        try {
            return Cache::remember($cacheKey, now()->addMinutes(15), function () use ($cuitLimpio) {
                return $this->ejecutarConsultaRemota($cuitLimpio);
            });
        } catch (Throwable $e) {
            Log::error("Error consultando API BCRA para CUIT {$cuitLimpio}: " . $e->getMessage());

            return [
                'exito' => false,
                'error' => 'No se pudo conectar con la API del BCRA: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Ejecuta las 3 consultas al BCRA y construye la respuesta normalizada con análisis de riesgo.
     */
    protected function ejecutarConsultaRemota(string $cuit): array
    {
        $respActual    = $this->getJson(self::BASE_URL . "/Deudas/{$cuit}");
        $respHistorica = $this->getJson(self::BASE_URL . "/Deudas/Historicas/{$cuit}");
        $respCheques   = $this->getJson(self::BASE_URL . "/Deudas/ChequesRechazados/{$cuit}");

        if ($respActual['error_conexion'] && $respHistorica['error_conexion']) {
            throw new Exception($respActual['error_mensaje'] ?? 'Timeout o error de comunicación con api.bcra.gob.ar.');
        }

        $denominacion = $respActual['data']['results']['denominacion']
            ?? $respHistorica['data']['results']['denominacion']
            ?? $respCheques['data']['results']['denominacion']
            ?? null;

        // 1. Procesar Deuda Actual
        $periodosActuales = $respActual['data']['results']['periodos'] ?? [];
        $periodoActualObj = $periodosActuales[0] ?? null;
        $periodoActualRaw = (string) ($periodoActualObj['periodo'] ?? '');
        $entidadesActuales = [];

        $peorSituacionActual = 0;
        $totalDeudaActual = 0.0;
        $totalDeudaEnMora = 0.0;
        $entidadesIrregularesActual = 0;
        $maxDiasAtraso = 0;
        $tieneProcesoJudicial = false;
        $tieneSituacionJuridica = false;
        $tieneRefinanciaciones = false;
        $tieneIrrecDispTecnica = false;

        foreach ($periodoActualObj['entidades'] ?? [] as $ent) {
            $sit = (int) ($ent['situacion'] ?? 0);
            $montoMiles = (float) ($ent['monto'] ?? 0);
            $montoPesos = round($montoMiles * 1000, 2);
            $diasAtraso = (int) ($ent['diasAtrasoPago'] ?? 0);

            $refinanciaciones = (bool) ($ent['refinanciaciones'] ?? false);
            $recategorizacion = (bool) ($ent['recategorizacionOblig'] ?? false);
            $sitJuridica      = (bool) ($ent['situacionJuridica'] ?? false);
            $irrecDispTec     = (bool) ($ent['irrecDisposicionTecnica'] ?? false);
            $enRevision       = (bool) ($ent['enRevision'] ?? false);
            $procesoJud       = (bool) ($ent['procesoJud'] ?? false);

            $totalDeudaActual += $montoPesos;
            if ($sit > $peorSituacionActual) {
                $peorSituacionActual = $sit;
            }
            if ($sit >= 2) {
                $entidadesIrregularesActual++;
                $totalDeudaEnMora += $montoPesos;
            }
            if ($diasAtraso > $maxDiasAtraso) {
                $maxDiasAtraso = $diasAtraso;
            }
            if ($procesoJud) {
                $tieneProcesoJudicial = true;
            }
            if ($sitJuridica) {
                $tieneSituacionJuridica = true;
            }
            if ($refinanciaciones) {
                $tieneRefinanciaciones = true;
            }
            if ($irrecDispTec) {
                $tieneIrrecDispTecnica = true;
            }

            $metaSit = self::SITUACIONES[$sit] ?? self::SITUACIONES[0];

            $entidadesActuales[] = [
                'entidad'                  => (string) ($ent['entidad'] ?? 'Entidad no informada'),
                'situacion'                => $sit,
                'situacion_label'          => $metaSit['label'],
                'situacion_detalle'        => $metaSit['detalle'],
                'severidad'                => $metaSit['severidad'],
                'monto_miles'              => $montoMiles,
                'monto_pesos'              => $montoPesos,
                'dias_atraso'              => $diasAtraso,
                'fecha_sit1'               => $ent['fechaSit1'] ?? null,
                'refinanciaciones'         => $refinanciaciones,
                'recategorizacion_oblig'   => $recategorizacion,
                'situacion_juridica'       => $sitJuridica,
                'irrec_disp_tecnica'       => $irrecDispTec,
                'en_revision'              => $enRevision,
                'proceso_judicial'         => $procesoJud,
                'es_irregular'             => $sit >= 2 || $sitJuridica || $procesoJud || $irrecDispTec,
            ];
        }

        // Ordenar entidades actuales: peor situación primero, luego mayor monto
        usort($entidadesActuales, function ($a, $b) {
            if ($b['situacion'] !== $a['situacion']) {
                return $b['situacion'] <=> $a['situacion'];
            }
            return $b['monto_pesos'] <=> $a['monto_pesos'];
        });

        // 2. Procesar Historial 24 Meses
        $periodosHistoricos = [];
        $peorSituacionHistorica = $peorSituacionActual;
        $periodosConMoraHistorica = 0;

        foreach ($respHistorica['data']['results']['periodos'] ?? [] as $per) {
            $perRaw = (string) ($per['periodo'] ?? '');
            $perPeorSit = 0;
            $perTotalPesos = 0.0;
            $perCantEntidades = 0;
            $perCantIrregulares = 0;
            $perEntidades = [];

            foreach ($per['entidades'] ?? [] as $ent) {
                $sit = (int) ($ent['situacion'] ?? 0);
                $montoMiles = (float) ($ent['monto'] ?? 0);
                $montoPesos = round($montoMiles * 1000, 2);
                $procesoJud = (bool) ($ent['procesoJud'] ?? false);

                if ($sit === 0 && $montoPesos <= 0 && !$procesoJud) {
                    continue;
                }

                $perCantEntidades++;
                $perTotalPesos += $montoPesos;
                if ($sit > $perPeorSit) {
                    $perPeorSit = $sit;
                }
                if ($sit >= 2) {
                    $perCantIrregulares++;
                }
                if ($procesoJud) {
                    $tieneProcesoJudicial = true;
                }

                $metaSit = self::SITUACIONES[$sit] ?? self::SITUACIONES[0];
                $perEntidades[] = [
                    'entidad'          => (string) ($ent['entidad'] ?? 'Entidad'),
                    'situacion'        => $sit,
                    'situacion_label'  => $metaSit['label'],
                    'severidad'        => $metaSit['severidad'],
                    'monto_pesos'      => $montoPesos,
                    'en_revision'      => (bool) ($ent['enRevision'] ?? false),
                    'proceso_judicial' => $procesoJud,
                ];
            }

            if ($perPeorSit > $peorSituacionHistorica) {
                $peorSituacionHistorica = $perPeorSit;
            }
            if ($perPeorSit >= 2) {
                $periodosConMoraHistorica++;
            }

            usort($perEntidades, fn ($a, $b) => $b['situacion'] <=> $a['situacion'] ?: ($b['monto_pesos'] <=> $a['monto_pesos']));

            $metaPer = self::SITUACIONES[$perPeorSit] ?? self::SITUACIONES[0];

            $periodosHistoricos[] = [
                'periodo'            => $perRaw,
                'periodo_formateado' => $this->formatearPeriodo($perRaw),
                'peor_situacion'     => $perPeorSit,
                'situacion_label'    => $metaPer['label'],
                'severidad'          => $metaPer['severidad'],
                'total_pesos'        => round($perTotalPesos, 2),
                'cantidad_entidades' => $perCantEntidades,
                'cant_irregulares'   => $perCantIrregulares,
                'entidades'          => $perEntidades,
            ];
        }

        // 3. Procesar Cheques Rechazados (soporta tanto results.causales[].entidades[].detalle[] como results.chequesRechazados[])
        $cheques = $this->extraerChequesRechazados($respCheques['data']['results'] ?? []);
        $chequesImpagos = array_values(array_filter($cheques, fn ($ch) => empty($ch['fecha_pago'])));
        $chequesTotalMonto = array_sum(array_column($cheques, 'monto'));
        $chequesImpagosMonto = array_sum(array_column($chequesImpagos, 'monto'));

        // 4. Evaluar Semáforo de Riesgo y Alertas Concretas
        $alertas = [];

        if ($peorSituacionActual >= 3) {
            $meta = self::SITUACIONES[$peorSituacionActual] ?? self::SITUACIONES[5];
            $alertas[] = "MOROSIDAD GRAVE ACTUAL: Registra Situación {$peorSituacionActual} ({$meta['label']}) en {$entidadesIrregularesActual} entidad(es) por $" . number_format($totalDeudaEnMora, 2, ',', '.') . '.';
        } elseif ($peorSituacionActual === 2) {
            $alertas[] = "ATRASO ACTIVO: Registra Situación 2 (Seguimiento especial / 31 a 90 días) en {$entidadesIrregularesActual} entidad(es) por $" . number_format($totalDeudaEnMora, 2, ',', '.') . '.';
        }

        if ($maxDiasAtraso > 30) {
            $alertas[] = "Días de atraso informados por entidades financieras: hasta {$maxDiasAtraso} días.";
        }
        if ($tieneProcesoJudicial) {
            $alertas[] = 'Registra marca de PROCESO JUDICIAL en al menos una entidad financiera.';
        }
        if ($tieneSituacionJuridica) {
            $alertas[] = 'Registra marca de SITUACIÓN JURÍDICA (concurso/quiebra o gestión legal).';
        }
        if ($tieneIrrecDispTecnica) {
            $alertas[] = 'Registra marca de IRRECUPERABLE POR DISPOSICIÓN TÉCNICA (Situación 6).';
        }
        if ($tieneRefinanciaciones) {
            $alertas[] = 'Registra deudas con REFINANCIACIONES activas en el sistema financiero.';
        }
        if ($peorSituacionActual <= 1 && $peorSituacionHistorica >= 2) {
            $metaHist = self::SITUACIONES[$peorSituacionHistorica] ?? self::SITUACIONES[2];
            $alertas[] = "ANTECEDENTE DE MOROSIDAD: Aunque actualmente figura en Situación {$peorSituacionActual}, en los últimos 24 meses alcanzó Situación {$peorSituacionHistorica} ({$metaHist['label']}) durante {$periodosConMoraHistorica} período(s).";
        } elseif ($peorSituacionActual >= 2 && $periodosConMoraHistorica > 1) {
            $alertas[] = "Mora recurrente: registra situación irregular (> 1) en {$periodosConMoraHistorica} de los últimos " . count($periodosHistoricos) . ' meses informados.';
        }

        if (count($chequesImpagos) > 0) {
            $alertas[] = 'CHEQUES RECHAZADOS IMPAGOS: ' . count($chequesImpagos) . ' cheque(s) sin levantar por $' . number_format($chequesImpagosMonto, 2, ',', '.') . '.';
        } elseif (count($cheques) > 0) {
            $alertas[] = 'Registra ' . count($cheques) . ' cheque(s) rechazado(s) en el historial (ya abonados/levantados).';
        }

        // Clasificación del Semáforo Global
        $sinRegistros = empty($entidadesActuales) && empty($periodosHistoricos) && empty($cheques);

        if ($sinRegistros) {
            $nivelRiesgo    = 'SIN_REGISTROS';
            $etiquetaRiesgo = 'SIN REGISTROS EN BCRA';
            $resumenTexto   = 'El CUIT/CUIL consultado no registra deudas ni cheques rechazados informados en la Central de Deudores del BCRA.';
        } elseif (
            $peorSituacionActual >= 3
            || $tieneProcesoJudicial
            || $tieneSituacionJuridica
            || $tieneIrrecDispTecnica
            || count($chequesImpagos) >= 2
            || $entidadesIrregularesActual >= 3
        ) {
            $nivelRiesgo    = 'ALTO_RIESGO';
            $etiquetaRiesgo = 'ALTO RIESGO CREDITICIO (SIT. ' . max($peorSituacionActual, $peorSituacionHistorica) . ')';
            $resumenTexto   = 'Se detecta morosidad grave, incobrabilidad, situación judicial o múltiples rechazos en el sistema financiero. Precaución extrema antes de otorgar crédito.';
        } elseif ($peorSituacionActual === 2 || count($chequesImpagos) > 0) {
            $nivelRiesgo    = 'MOROSIDAD_MODERADA';
            $etiquetaRiesgo = 'MOROSIDAD ACTIVA (SIT. ' . max($peorSituacionActual, 2) . ')';
            $resumenTexto   = 'Presenta atrasos actuales fuera de Situación 1 o cheques rechazados impagos. Evaluar límite y exigir autorización.';
        } elseif ($peorSituacionHistorica >= 2 || count($cheques) > 0 || $tieneRefinanciaciones) {
            $nivelRiesgo    = 'ALERTA_HISTORICA';
            $etiquetaRiesgo = 'NORMAL ACTUAL — CON ANTECEDENTES';
            $resumenTexto   = 'Hoy figura en Situación Normal (1), pero registra antecedentes de mora o cheques rechazados en los últimos 24 meses.';
        } else {
            $nivelRiesgo    = 'NORMAL';
            $etiquetaRiesgo = 'SITUACIÓN NORMAL (SIT. 1)';
            $resumenTexto   = 'Sin morosidad actual ni histórica en los últimos 24 meses y sin cheques rechazados.';
        }

        return [
            'exito'              => true,
            'consultado_en'      => now()->format('d/m/Y H:i'),
            'cuit'               => $cuit,
            'cuit_formateado'    => substr($cuit, 0, 2) . '-' . substr($cuit, 2, 8) . '-' . substr($cuit, 10, 1),
            'denominacion'       => $denominacion,
            'periodo_actual'     => $this->formatearPeriodo($periodoActualRaw),
            'resumen'            => [
                'nivel_riesgo'                 => $nivelRiesgo,
                'etiqueta_riesgo'              => $etiquetaRiesgo,
                'resumen_texto'                => $resumenTexto,
                'peor_situacion_actual'        => $peorSituacionActual,
                'peor_situacion_actual_label'  => (self::SITUACIONES[$peorSituacionActual] ?? self::SITUACIONES[0])['label'],
                'peor_situacion_historica'     => $peorSituacionHistorica,
                'peor_situacion_historica_label' => (self::SITUACIONES[$peorSituacionHistorica] ?? self::SITUACIONES[0])['label'],
                'tiene_mora_actual'            => $peorSituacionActual >= 2,
                'tiene_mora_historica'         => $peorSituacionHistorica >= 2,
                'entidades_actuales_total'     => count($entidadesActuales),
                'entidades_irregulares_actual' => $entidadesIrregularesActual,
                'periodos_analizados'          => count($periodosHistoricos),
                'periodos_con_mora_historica'  => $periodosConMoraHistorica,
                'total_deuda_actual'           => round($totalDeudaActual, 2),
                'total_deuda_en_mora'          => round($totalDeudaEnMora, 2),
                'max_dias_atraso'              => $maxDiasAtraso,
                'cheques_total_cantidad'       => count($cheques),
                'cheques_impagos_cantidad'     => count($chequesImpagos),
                'cheques_total_monto'          => round($chequesTotalMonto, 2),
                'cheques_impagos_monto'        => round($chequesImpagosMonto, 2),
                'tiene_proceso_judicial'       => $tieneProcesoJudicial,
                'tiene_situacion_juridica'     => $tieneSituacionJuridica,
                'tiene_refinanciaciones'       => $tieneRefinanciaciones,
                'alertas'                      => $alertas,
            ],
            'entidades_actuales' => $entidadesActuales,
            'historial'          => $periodosHistoricos,
            'cheques_rechazados' => $cheques,
        ];
    }

    /**
     * Realiza una petición GET JSON a la API pública del BCRA, manejando cURL error 60 en entornos Windows/WAMP
     * sin almacén CA configurado y tratando 404 como "sin datos".
     */
    protected function getJson(string $url): array
    {
        try {
            $response = Http::timeout(12)
                ->acceptJson()
                ->withHeaders(['User-Agent' => 'LaMarina-Creditos/1.0'])
                ->get($url);
        } catch (Throwable $e) {
            if (str_contains($e->getMessage(), 'cURL error 60') || str_contains($e->getMessage(), 'SSL certificate')) {
                try {
                    $response = Http::withoutVerifying()
                        ->timeout(12)
                        ->acceptJson()
                        ->withHeaders(['User-Agent' => 'LaMarina-Creditos/1.0'])
                        ->get($url);
                } catch (Throwable $e2) {
                    return [
                        'status'         => 0,
                        'data'           => null,
                        'error_conexion' => true,
                        'error_mensaje'  => $e2->getMessage(),
                    ];
                }
            } else {
                return [
                    'status'         => 0,
                    'data'           => null,
                    'error_conexion' => true,
                    'error_mensaje'  => $e->getMessage(),
                ];
            }
        }

        if ($response->status() === 404) {
            return [
                'status'         => 404,
                'data'           => null,
                'error_conexion' => false,
                'error_mensaje'  => null,
            ];
        }

        if ($response->failed()) {
            $body = $response->json();
            $msg = is_array($body) && !empty($body['errorMessages'])
                ? implode(' | ', (array) $body['errorMessages'])
                : "HTTP {$response->status()} desde api.bcra.gob.ar";

            return [
                'status'         => $response->status(),
                'data'           => null,
                'error_conexion' => $response->status() >= 500,
                'error_mensaje'  => $msg,
            ];
        }

        return [
            'status'         => $response->status(),
            'data'           => $response->json(),
            'error_conexion' => false,
            'error_mensaje'  => null,
        ];
    }

    /**
     * Normaliza la estructura de cheques rechazados devuelta por BCRA v1.0.
     */
    protected function extraerChequesRechazados(array $results): array
    {
        $lista = [];

        // Formato oficial BCRA v1.0: results.causales[].entidades[].detalle[]
        if (!empty($results['causales']) && is_array($results['causales'])) {
            foreach ($results['causales'] as $c) {
                $causal = (string) ($c['causal'] ?? 'Sin especificar');
                foreach ($c['entidades'] ?? [] as $e) {
                    $entidad = (string) ($e['entidad'] ?? '-');
                    foreach ($e['detalle'] ?? [] as $d) {
                        $lista[] = [
                            'causal'           => $causal,
                            'entidad'          => $entidad,
                            'nro_cheque'       => (string) ($d['nroCheque'] ?? '-'),
                            'fecha_rechazo'    => $d['fechaRechazo'] ?? null,
                            'monto'            => (float) ($d['monto'] ?? 0),
                            'fecha_pago'       => $d['fechaPago'] ?? null,
                            'fecha_pago_multa' => $d['fechaPagoMulta'] ?? null,
                            'estado_multa'     => $d['estadoMulta'] ?? null,
                            'en_revision'      => (bool) ($d['enRevision'] ?? false),
                            'proceso_judicial' => (bool) ($d['procesoJud'] ?? false),
                        ];
                    }
                }
            }
        }

        // Formato alternativo plano: results.chequesRechazados[]
        if (empty($lista) && !empty($results['chequesRechazados']) && is_array($results['chequesRechazados'])) {
            foreach ($results['chequesRechazados'] as $d) {
                $lista[] = [
                    'causal'           => (string) ($d['causal'] ?? 'Sin especificar'),
                    'entidad'          => (string) ($d['entidad'] ?? '-'),
                    'nro_cheque'       => (string) ($d['nroCheque'] ?? '-'),
                    'fecha_rechazo'    => $d['fechaRechazo'] ?? null,
                    'monto'            => (float) ($d['monto'] ?? 0),
                    'fecha_pago'       => $d['fechaPago'] ?? null,
                    'fecha_pago_multa' => $d['fechaPagoMulta'] ?? null,
                    'estado_multa'     => $d['estadoMulta'] ?? null,
                    'en_revision'      => (bool) ($d['enRevision'] ?? false),
                    'proceso_judicial' => (bool) ($d['procesoJud'] ?? false),
                ];
            }
        }

        usort($lista, fn ($a, $b) => strcmp((string) ($b['fecha_rechazo'] ?? ''), (string) ($a['fecha_rechazo'] ?? '')));

        return $lista;
    }

    /**
     * Formatea período YYYYMM (ej. 202610) a MM/YYYY (10/2026).
     */
    protected function formatearPeriodo(string $periodo): string
    {
        if (preg_match('/^(\d{4})(\d{2})$/', $periodo, $m)) {
            return "{$m[2]}/{$m[1]}";
        }
        return $periodo ?: '-';
    }

    /**
     * Valida el dígito verificador módulo 11 de un CUIT/CUIL argentino de 11 dígitos.
     */
    public function validarDigitoVerificadorCuit(string $cuit): bool
    {
        if (!preg_match('/^\d{11}$/', $cuit)) {
            return false;
        }

        $mult = [5, 4, 3, 2, 7, 6, 5, 4, 3, 2];
        $suma = 0;
        for ($i = 0; $i < 10; $i++) {
            $suma += ((int) $cuit[$i]) * $mult[$i];
        }

        $resto = $suma % 11;
        $dv = $resto === 0 ? 0 : ($resto === 1 ? 9 : 11 - $resto);

        return (int) $cuit[10] === $dv;
    }
}
