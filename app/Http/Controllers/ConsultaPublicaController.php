<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Cuota;
use App\Models\Presentacion;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Consulta pública de Estado de Cuenta por DNI (sin login).
 *
 * Medidas de seguridad aplicadas en profundidad:
 * - Solo acepta búsqueda por POST con token CSRF válido (nunca expone el DNI en URLs GET).
 * - Rate limiting por IP (máx. 15 consultas/minuto) + middleware throttle.
 * - Honeypot anti-bots silencioso.
 * - Validación estricta: solo dígitos numéricos (6 a 11 cifras); rechaza cualquier carácter especial antes de tocar la BD.
 * - Consultas 100% parametrizadas con coincidencia exacta (sin LIKE ni SQL crudo).
 * - Minimización estricta de datos: jamás consulta ni expone CBU, Nro. de Cuenta, domicilio, teléfono, email ni comentarios.
 * - Cabeceras HTTP de seguridad estrictas (CSP script-src 'none', X-Frame-Options DENY, no-store, noindex).
 */
class ConsultaPublicaController extends Controller
{
    private const MESES_ES = [
        1  => 'Enero',
        2  => 'Febrero',
        3  => 'Marzo',
        4  => 'Abril',
        5  => 'Mayo',
        6  => 'Junio',
        7  => 'Julio',
        8  => 'Agosto',
        9  => 'Septiembre',
        10 => 'Octubre',
        11 => 'Noviembre',
        12 => 'Diciembre',
    ];

    public function index(): Response
    {
        return $this->renderSecure([
            'dniIngresado' => '',
            'resultado'    => null,
            'errorMsg'     => null,
        ]);
    }

    public function buscar(Request $request): Response
    {
        // 1. Honeypot anti-bots: si un bot completa el campo oculto, responder genéricamente sin consultar la BD
        if (trim((string) $request->input('website', '')) !== '') {
            usleep(250000);
            return $this->renderSecure([
                'dniIngresado' => '',
                'resultado'    => null,
                'errorMsg'     => 'No se encontraron datos para el DNI ingresado.',
            ]);
        }

        // 2. Rate limiting por IP (15 consultas por minuto por IP)
        $ip = (string) ($request->ip() ?? 'unknown');
        $rateKey = 'consulta-publica-dni:' . sha1($ip);
        if (RateLimiter::tooManyAttempts($rateKey, 15)) {
            $segundos = RateLimiter::availableIn($rateKey);
            return $this->renderSecure([
                'dniIngresado' => '',
                'resultado'    => null,
                'errorMsg'     => "Realizaste demasiadas consultas seguidas. Por seguridad, esperá {$segundos} segundos e intentá nuevamente.",
            ], 429);
        }
        RateLimiter::hit($rateKey, 60);

        // 3. Validación estricta: aceptar únicamente dígitos (permitiendo que el usuario escriba puntos o espacios habituales)
        $rawDni = trim((string) $request->input('dni', ''));
        if ($rawDni === '' || strlen($rawDni) > 20 || !preg_match('/^[\d.\s-]+$/', $rawDni)) {
            return $this->renderSecure([
                'dniIngresado' => '',
                'resultado'    => null,
                'errorMsg'     => 'Ingresá un número de DNI válido (solo números, sin letras ni símbolos).',
            ], 422);
        }

        $dniLimpio = preg_replace('/\D+/', '', $rawDni) ?? '';
        if (!preg_match('/^\d{6,11}$/', $dniLimpio)) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => 'El DNI debe tener entre 6 y 11 dígitos numéricos.',
            ], 422);
        }

        // 4. Consulta 100% parametrizada con coincidencia exacta y selección mínima de columnas (sin PII sensible)
        $cliente = Cliente::select([
                'id',
                'dni',
                'nombre',
                'id_sucursal',
                'limite',
                'saldo',
                'saldo_a_favor',
                'suspendido',
            ])
            ->where('dni', '=', $dniLimpio)
            ->first();

        if (!$cliente) {
            // Pequeña demora uniforme para dificultar enumeración rápida
            usleep(120000);
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => 'No encontramos una cuenta registrada con el DNI ingresado.',
            ]);
        }

        $resultado = $this->calcularEstadoPublico($cliente);

        return $this->renderSecure([
            'dniIngresado' => $dniLimpio,
            'resultado'    => $resultado,
            'errorMsg'     => null,
        ]);
    }

    /**
     * Calcula únicamente los indicadores numéricos autorizados para visualización pública:
     * - Nombre del cliente
     * - 4 cuadros principales: TOTAL DEUDA, ATRASADO, INTERESES, A PAGAR
     * - LÍMITE y DISPONIBLE
     * - Proyección de descuentos de los próximos 4 meses: MES 1, MES 2, MES 3, MES 4
     */
    private function calcularEstadoPublico(Cliente $cliente): array
    {
        $sucursalId = (int) ($cliente->id_sucursal ?? 1);
        $presentacionActiva = Presentacion::activaParaSucursal($sucursalId);
        $loteActivo = $presentacionActiva ? (int) $presentacionActiva->numero : 0;

        $cuotasPendientes = Cuota::whereHas('credito', function ($q) use ($cliente) {
                $q->where('id_cliente', '=', $cliente->id)
                  ->whereNull('fecha_cancelacion');
            })
            ->where('saldo_actual', '>', 0)
            ->whereNull('fecha_cobro')
            ->with(['credito.presentacion'])
            ->get(['id', 'id_credito', 'num_cuota', 'valor_base', 'intereses', 'entrego', 'saldo_actual']);

        $deudaCuotas = 0.0;
        $intereses = 0.0;
        $atrasado = 0.0;
        $esteMes = 0.0;
        $mesesTotales = [1 => 0.0, 2 => 0.0, 3 => 0.0, 4 => 0.0];

        $ahora = Carbon::now();

        foreach ($cuotasPendientes as $c) {
            $saldo = (float) $c->saldo_actual;
            $deudaCuotas += $saldo;
            $intereses += max(0.0, (float) ($c->intereses ?? 0));

            $nroCuota = (int) ($c->num_cuota ?? 1);
            $loteCuota = (int) ($c->lote_calculado ?? (($c->credito?->presentacion?->numero ?? 0) + $nroCuota));

            if ($loteActivo > 0) {
                if ($loteCuota < $loteActivo) {
                    $atrasado += $saldo;
                } elseif ($loteCuota === $loteActivo) {
                    $esteMes += $saldo;
                } else {
                    $diff = $loteCuota - $loteActivo;
                    if ($diff >= 1 && $diff <= 4) {
                        $mesesTotales[$diff] += $saldo;
                    }
                }
            } else {
                $venc = $c->fecha_vencimiento;
                if ($venc && $venc->lt($ahora->copy()->startOfMonth())) {
                    $atrasado += $saldo;
                } elseif ($venc && $venc->between($ahora->copy()->startOfMonth(), $ahora->copy()->endOfMonth())) {
                    $esteMes += $saldo;
                } elseif ($venc) {
                    $diffMeses = ($venc->year - $ahora->year) * 12 + ($venc->month - $ahora->month);
                    if ($diffMeses >= 1 && $diffMeses <= 4) {
                        $mesesTotales[$diffMeses] += $saldo;
                    }
                }
            }
        }

        $deudaCuotas = round($deudaCuotas, 2);
        $intereses = round($intereses, 2);
        $atrasado = round($atrasado, 2);
        $esteMes = round($esteMes, 2);

        $deudaCtaCte = $cliente->deuda_cuenta_corriente;
        $saldoFavor = max(0.0, round((float) ($cliente->saldo_a_favor ?? 0), 2));
        $deudaCtaCteNeta = round(max(0.0, $deudaCtaCte - min($deudaCtaCte, $saldoFavor)), 2);

        $totalDeuda = round($deudaCuotas + $deudaCtaCteNeta, 2);
        $aPagar = round($atrasado + $esteMes + $deudaCtaCteNeta, 2);

        $limite = round((float) $cliente->limite_efectivo, 2);
        $disponible = round(max(0.0, $limite - $totalDeuda), 2);
        $porcentajeUso = $limite > 0 ? min(100, (int) round(($totalDeuda / $limite) * 100)) : ($totalDeuda > 0 ? 100 : 0);

        // Etiquetas de calendario para MES 1..4 (a partir del mes siguiente al actual)
        $baseMes = $ahora->copy()->startOfMonth();
        $proximosMeses = [];
        for ($i = 1; $i <= 4; $i++) {
            $fechaMes = $baseMes->copy()->addMonths($i);
            $nombreMes = (self::MESES_ES[(int) $fechaMes->month] ?? '') . ' ' . $fechaMes->year;
            $proximosMeses[] = [
                'numero' => $i,
                'titulo' => 'MES ' . $i,
                'nombre' => $nombreMes,
                'monto'  => round($mesesTotales[$i], 2),
            ];
        }

        return [
            'nombre'         => (string) $cliente->nombre,
            'total_deuda'    => $totalDeuda,
            'atrasado'       => $atrasado,
            'intereses'      => $intereses,
            'a_pagar'        => $aPagar,
            'este_mes'       => $esteMes,
            'limite'         => $limite,
            'disponible'     => $disponible,
            'porcentaje_uso' => $porcentajeUso,
            'proximos_meses' => $proximosMeses,
            'consultado_en'  => $ahora->format('d/m/Y H:i'),
        ];
    }

    /**
     * Renderiza la vista con cabeceras HTTP de endurecimiento (anti-XSS, anti-clickjacking, no-cache, noindex).
     */
    private function renderSecure(array $data, int $status = 200): Response
    {
        return response()
            ->view('consulta.index', $data, $status)
            ->withHeaders([
                'X-Robots-Tag'            => 'noindex, nofollow, noarchive',
                'Cache-Control'           => 'no-store, no-cache, must-revalidate, max-age=0, private',
                'Pragma'                  => 'no-cache',
                'Expires'                 => '0',
                'X-Content-Type-Options'  => 'nosniff',
                'X-Frame-Options'         => 'DENY',
                'Referrer-Policy'         => 'no-referrer',
                'Permissions-Policy'      => 'camera=(), microphone=(), geolocation=()',
                'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src 'self' data:; font-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'self';",
            ]);
    }
}
