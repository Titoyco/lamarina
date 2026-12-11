<?php

namespace App\Http\Controllers;

use App\Models\Cliente;
use App\Models\Cuota;
use App\Models\EnvioBancarioItem;
use App\Models\EstadoBanco;
use App\Models\Presentacion;
use App\Services\MailConfigService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Consulta pública de Estado de Cuenta por DNI (sin login).
 *
 * Medidas de seguridad aplicadas en profundidad:
 * - Solo acepta búsqueda y envío de correo por POST con token CSRF válido (nunca expone el DNI en URLs GET).
 * - Rate limiting por IP (máx. 15 consultas/minuto) y anti-spam estricto en envío de mail (3/5min por IP y 3/10min por DNI).
 * - Firma HMAC con vencimiento (15 min) vinculando DNI + IP para autorizar el envío de mail solo tras una consulta válida.
 * - Honeypot anti-bots silencioso.
 * - Validación estricta: solo dígitos numéricos (6 a 11 cifras); rechaza cualquier carácter especial antes de tocar la BD.
 * - Consultas 100% parametrizadas con coincidencia exacta (sin LIKE ni SQL crudo).
 * - Minimización estricta de datos: jamás consulta ni expone CBU, Nro. de Cuenta, domicilio, teléfono ni comentarios.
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
            'mailSuccess'  => null,
            'mailError'    => null,
            'emailInput'   => '',
            'mailToken'    => '',
            'mailTs'       => '',
        ]);
    }

    public function buscar(Request $request): Response
    {
        // 1. Honeypot anti-bots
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

        // 3. Validación estricta de DNI (solo números)
        [$dniLimpio, $errDni] = $this->validarDni($request->input('dni'));
        if ($errDni !== null) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => $errDni,
            ], 422);
        }

        $cliente = $this->buscarClientePorDni($dniLimpio);
        if (!$cliente) {
            usleep(120000);
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => 'No encontramos una cuenta registrada con el DNI ingresado.',
            ]);
        }

        $resultado = $this->calcularEstadoPublico($cliente);
        [$mailTs, $mailToken] = $this->firmarTokenEnvio($dniLimpio, $ip);

        return $this->renderSecure([
            'dniIngresado' => $dniLimpio,
            'resultado'    => $resultado,
            'errorMsg'     => null,
            'emailInput'   => $resultado['email_sugerido'],
            'mailToken'    => $mailToken,
            'mailTs'       => (string) $mailTs,
        ]);
    }

    /**
     * Envía por correo electrónico el resumen consultado (al email registrado o al ingresado por el usuario).
     * Operación de solo lectura sobre la BD del cliente, protegida con firma HMAC + rate limiting anti-spam.
     */
    public function enviarMail(Request $request): Response
    {
        if (trim((string) $request->input('website', '')) !== '') {
            usleep(250000);
            return $this->renderSecure([
                'dniIngresado' => '',
                'resultado'    => null,
                'errorMsg'     => 'Solicitud no válida.',
            ]);
        }

        $ip = (string) ($request->ip() ?? 'unknown');
        [$dniLimpio, $errDni] = $this->validarDni($request->input('dni'));
        if ($errDni !== null) {
            return $this->renderSecure([
                'dniIngresado' => '',
                'resultado'    => null,
                'errorMsg'     => $errDni,
            ], 422);
        }

        // Validar firma HMAC y ventana de tiempo (15 minutos)
        $mailTs = (int) $request->input('mail_ts', 0);
        $mailToken = trim((string) $request->input('mail_token', ''));
        if (!$this->verificarTokenEnvio($dniLimpio, $ip, $mailTs, $mailToken)) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => 'La sesión de consulta expiró. Por favor volvé a buscar tu DNI antes de enviar el correo.',
            ], 422);
        }

        $cliente = $this->buscarClientePorDni($dniLimpio);
        if (!$cliente) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => null,
                'errorMsg'     => 'No encontramos una cuenta registrada con el DNI ingresado.',
            ]);
        }

        $resultado = $this->calcularEstadoPublico($cliente);
        [$nuevoTs, $nuevoToken] = $this->firmarTokenEnvio($dniLimpio, $ip);
        $emailDestino = trim((string) $request->input('email', ''));

        // Validación estricta de formato de correo electrónico
        if ($emailDestino === '' || strlen($emailDestino) > 191 || !filter_var($emailDestino, FILTER_VALIDATE_EMAIL)) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailError'    => 'Ingresá una dirección de correo electrónico válida.',
            ], 422);
        }

        // Anti-spam: máx. 3 envíos cada 5 min por IP y máx. 3 envíos cada 10 min por DNI
        $ipKey = 'consulta-publica-mail-ip:' . sha1($ip);
        $dniKey = 'consulta-publica-mail-dni:' . sha1($dniLimpio);
        if (RateLimiter::tooManyAttempts($ipKey, 3)) {
            $seg = RateLimiter::availableIn($ipKey);
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailError'    => "Alcanzaste el límite temporal de envíos por correo. Esperá {$seg} segundos e intentá nuevamente.",
            ], 429);
        }
        if (RateLimiter::tooManyAttempts($dniKey, 3)) {
            $seg = RateLimiter::availableIn($dniKey);
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailError'    => "Ya se enviaron varios correos recientemente para este DNI. Esperá {$seg} segundos e intentá nuevamente.",
            ], 429);
        }

        if (!MailConfigService::isConfigured()) {
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailError'    => 'El servicio de correo electrónico no está configurado en el servidor todavía.',
            ], 503);
        }

        try {
            $cfg = MailConfigService::applyRuntimeConfig();
            $fromName = $cfg['from_name'] ?? 'Tiendas La Marina';

            Mail::send('emails.consulta-estado-cuenta', ['resultado' => $resultado], function ($message) use ($emailDestino, $fromName, $resultado) {
                $message->to($emailDestino)
                    ->subject("Estado de Cuenta — {$resultado['nombre']} | {$fromName}");
            });

            RateLimiter::hit($ipKey, 300);
            RateLimiter::hit($dniKey, 600);

            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailSuccess'  => "✓ Enviamos tu resumen de estado de cuenta a {$emailDestino}.",
            ]);
        } catch (\Throwable $e) {
            Log::error('Error enviando mail en consulta publica DNI: ' . $e->getMessage());
            return $this->renderSecure([
                'dniIngresado' => $dniLimpio,
                'resultado'    => $resultado,
                'emailInput'   => $emailDestino,
                'mailToken'    => $nuevoToken,
                'mailTs'       => (string) $nuevoTs,
                'mailError'    => 'No se pudo enviar el correo en este momento. Intentá nuevamente en unos minutos.',
            ], 500);
        }
    }

    /**
     * Valida que el DNI contenga únicamente dígitos (permitiendo puntos/espacios/guiones de formato).
     *
     * @return array{0: string, 1: ?string}
     */
    private function validarDni(mixed $raw): array
    {
        $rawDni = trim((string) ($raw ?? ''));
        if ($rawDni === '' || strlen($rawDni) > 20 || !preg_match('/^[\d.\s-]+$/', $rawDni)) {
            return ['', 'Ingresá un número de DNI válido (solo números, sin letras ni símbolos).'];
        }
        $dniLimpio = preg_replace('/\D+/', '', $rawDni) ?? '';
        if (!preg_match('/^\d{6,11}$/', $dniLimpio)) {
            return [$dniLimpio, 'El DNI debe tener entre 6 y 11 dígitos numéricos.'];
        }
        return [$dniLimpio, null];
    }

    /**
     * Consulta parametrizada con coincidencia exacta y selección estrictamente mínima de columnas.
     */
    private function buscarClientePorDni(string $dniLimpio): ?Cliente
    {
        return Cliente::select([
                'id',
                'dni',
                'nombre',
                'email',
                'id_sucursal',
                'limite',
                'saldo',
                'saldo_a_favor',
                'suspendido',
                'estado_banco',
                'fecha_estado_banco',
            ])
            ->where('dni', '=', $dniLimpio)
            ->first();
    }

    /**
     * Firma HMAC efímera vinculada al DNI + IP + timestamp.
     *
     * @return array{0: int, 1: string}
     */
    private function firmarTokenEnvio(string $dni, string $ip): array
    {
        $ts = time();
        $key = (string) config('app.key', 'lamarina-consulta');
        $sig = hash_hmac('sha256', $dni . '|' . $ip . '|' . $ts, $key);
        return [$ts, $sig];
    }

    private function verificarTokenEnvio(string $dni, string $ip, int $ts, string $token): bool
    {
        if ($ts <= 0 || $token === '' || abs(time() - $ts) > 900) {
            return false;
        }
        $key = (string) config('app.key', 'lamarina-consulta');
        $expected = hash_hmac('sha256', $dni . '|' . $ip . '|' . $ts, $key);
        return hash_equals($expected, $token);
    }

    /**
     * Calcula los indicadores numéricos, proyección MES 1..4 y últimos informes del banco (última fecha).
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

        // Últimos informes del banco correspondientes a la ÚLTIMA fecha registrada del cliente (sin exponer CBU/cuenta)
        [$bancoUltimaFecha, $informesBanco] = $this->obtenerUltimosInformesBanco($cliente);

        $rawEmail = trim((string) ($cliente->email ?? ''));
        $emailSugerido = ($rawEmail !== '' && filter_var($rawEmail, FILTER_VALIDATE_EMAIL)) ? $rawEmail : '';

        return [
            'nombre'             => (string) $cliente->nombre,
            'email_sugerido'     => $emailSugerido,
            'total_deuda'        => $totalDeuda,
            'atrasado'           => $atrasado,
            'intereses'          => $intereses,
            'a_pagar'            => $aPagar,
            'este_mes'           => $esteMes,
            'limite'             => $limite,
            'disponible'         => $disponible,
            'porcentaje_uso'     => $porcentajeUso,
            'proximos_meses'     => $proximosMeses,
            'banco_ultima_fecha' => $bancoUltimaFecha,
            'informes_banco'     => $informesBanco,
            'consultado_en'      => $ahora->format('d/m/Y H:i'),
        ];
    }

    /**
     * Obtiene los estados bancarios de la última fecha registrada para el cliente.
     *
     * @return array{0: ?string, 1: array<int, array<string, mixed>>}
     */
    private function obtenerUltimosInformesBanco(Cliente $cliente): array
    {
        $items = EnvioBancarioItem::with('envio')
            ->where('id_cliente', '=', $cliente->id)
            ->where('resultado', '!=', 'pendiente')
            ->whereHas('envio', function ($q) {
                $q->whereNotIn('estado', ['borrador', 'generado', 'anulado']);
            })
            ->orderByDesc('fecha_resultado')
            ->orderByDesc('id')
            ->limit(30)
            ->get(['id', 'id_envio', 'resultado', 'codigo_motivo', 'motivo_descripcion', 'importe_enviado', 'importe_cobrado', 'fecha_resultado']);

        if ($items->isNotEmpty()) {
            // Determinar la fecha más reciente real entre los informes devueltos
            $ultimaFechaIso = null;
            $conFecha = [];
            foreach ($items as $it) {
                $f = $it->fecha_resultado ?? $it->envio?->fecha_devolucion ?? $it->envio?->fecha_envio;
                $iso = $f ? $f->format('Y-m-d') : null;
                if ($iso !== null && ($ultimaFechaIso === null || strcmp($iso, $ultimaFechaIso) > 0)) {
                    $ultimaFechaIso = $iso;
                }
                $conFecha[] = ['item' => $it, 'fecha' => $f, 'iso' => $iso];
            }

            $filtrados = array_values(array_filter($conFecha, fn ($x) => $x['iso'] === $ultimaFechaIso));
            $fechaLabel = $ultimaFechaIso ? Carbon::parse($ultimaFechaIso)->format('d/m/Y') : null;

            $codigosUnicos = array_values(array_unique(array_filter(array_map(
                fn ($x) => strtoupper(trim((string) ($x['item']->codigo_motivo ?? ''))),
                $filtrados
            ))));
            $catalogoDb = !empty($codigosUnicos)
                ? EstadoBanco::whereIn('codigo', $codigosUnicos)->pluck('descripcion', 'codigo')->all()
                : [];

            $salida = [];
            foreach ($filtrados as $row) {
                $it = $row['item'];
                $cod = strtoupper(trim((string) ($it->codigo_motivo ?? '')));
                $esOk = in_array($it->resultado, ['cobrado', 'doble_cobro_favor'], true)
                    || in_array($cod, ['ACE', '099', 'PAGADO', 'COB'], true);

                $desc = $catalogoDb[$cod]
                    ?? EnvioBancarioItem::describirMotivo($cod, $it->motivo_descripcion);
                if (strtoupper(trim($desc)) === $cod || $desc === '-') {
                    $desc = $esOk ? 'Débito aplicado correctamente' : 'Débito rechazado por el banco';
                }

                $monto = $esOk && (float) $it->importe_cobrado > 0
                    ? (float) $it->importe_cobrado
                    : (float) $it->importe_enviado;

                $estadoLabel = match ($it->resultado) {
                    'cobrado'           => 'COBRADO',
                    'doble_cobro_favor' => 'COBRADO (A FAVOR)',
                    'rechazado'         => 'RECHAZADO',
                    default             => strtoupper((string) $it->resultado),
                };

                $bancoNombre = match (strtoupper((string) ($it->envio?->banco ?? ''))) {
                    'BTF'   => 'Banco TDF',
                    'BCH'   => 'Banco del Chubut',
                    default => strtoupper((string) ($it->envio?->banco ?? 'Banco')),
                };

                $salida[] = [
                    'fecha'        => $row['fecha'] ? $row['fecha']->format('d/m/Y') : '-',
                    'banco'        => $bancoNombre,
                    'codigo'       => $cod,
                    'estado_label' => $estadoLabel,
                    'descripcion'  => $desc,
                    'monto'        => round($monto, 2),
                    'es_ok'        => $esOk,
                ];
            }

            return [$fechaLabel, $salida];
        }

        // Respaldo: si no hay ítems en envios_bancarios_items, usar estado_banco del cliente
        $codFallback = strtoupper(trim((string) ($cliente->estado_banco ?? '')));
        if ($codFallback !== '') {
            $fechaFb = $cliente->fecha_estado_banco
                ? Carbon::parse($cliente->fecha_estado_banco)->format('d/m/Y')
                : null;
            $esOk = in_array($codFallback, ['ACE', '099', 'PAGADO', 'COB'], true);
            $desc = EstadoBanco::where('codigo', $codFallback)->value('descripcion')
                ?: EnvioBancarioItem::describirMotivo($codFallback);

            return [$fechaFb, [[
                'fecha'        => $fechaFb ?? '-',
                'banco'        => 'Banco',
                'codigo'       => $codFallback,
                'estado_label' => $esOk ? 'COBRADO' : 'INFORMADO',
                'descripcion'  => $desc,
                'monto'        => null,
                'es_ok'        => $esOk,
            ]]];
        }

        return [null, []];
    }

    /**
     * Renderiza la vista con cabeceras HTTP de endurecimiento (anti-XSS, anti-clickjacking, no-cache, noindex).
     */
    private function renderSecure(array $data, int $status = 200): Response
    {
        $defaults = [
            'dniIngresado' => '',
            'resultado'    => null,
            'errorMsg'     => null,
            'mailSuccess'  => null,
            'mailError'    => null,
            'emailInput'   => '',
            'mailToken'    => '',
            'mailTs'       => '',
        ];

        return response()
            ->view('consulta.index', array_merge($defaults, $data), $status)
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
