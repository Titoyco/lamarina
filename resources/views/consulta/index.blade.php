<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <title>Consulta de Estado de Cuenta — Tiendas La Marina</title>
    <link rel="icon" type="image/x-icon" href="{{ asset('img/favicon.ico') }}">
    <style>
        *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(160deg, #0f172a 0%, #1e3a8a 45%, #0f172a 100%);
            min-height: 100vh;
            color: #0f172a;
            padding: 18px 14px 36px;
        }
        .wrap {
            max-width: 720px;
            margin: 0 auto;
        }
        .header {
            text-align: center;
            color: #ffffff;
            margin-bottom: 18px;
        }
        .logo-box {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #ffffff;
            padding: 8px 18px;
            border-radius: 14px;
            box-shadow: 0 10px 25px rgba(0, 0, 0, .28);
            margin-bottom: 10px;
        }
        .logo-box img {
            height: 40px;
            width: auto;
            display: block;
        }
        .header h1 {
            font-size: 1.25rem;
            font-weight: 900;
            letter-spacing: -0.01em;
            text-transform: uppercase;
        }
        .header p {
            font-size: 0.8rem;
            color: #cbd5e1;
            margin-top: 4px;
        }
        .card {
            background: #ffffff;
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, .32);
            padding: 20px;
        }
        .search-form {
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
        }
        .honeypot {
            position: absolute;
            left: -9999px;
            width: 1px;
            height: 1px;
            overflow: hidden;
            opacity: 0;
            pointer-events: none;
        }
        .dni-input {
            flex: 1 1 220px;
            font-size: 1.15rem;
            font-weight: 800;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            letter-spacing: 0.06em;
            padding: 13px 16px;
            border: 2px solid #cbd5e1;
            border-radius: 14px;
            background: #f8fafc;
            color: #0f172a;
            outline: none;
            transition: border-color .15s, box-shadow .15s, background .15s;
        }
        .dni-input:focus {
            border-color: #2563eb;
            background: #ffffff;
            box-shadow: 0 0 0 4px rgba(37, 99, 235, .15);
        }
        .btn-buscar {
            flex: 0 0 auto;
            padding: 13px 26px;
            font-size: 0.95rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #ffffff;
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%);
            border: none;
            border-radius: 14px;
            cursor: pointer;
            box-shadow: 0 6px 18px rgba(37, 99, 235, .35);
            transition: transform .1s, filter .15s;
        }
        .btn-buscar:hover { filter: brightness(1.06); }
        .btn-buscar:active { transform: scale(0.98); }

        .alert-error {
            margin-top: 14px;
            padding: 12px 15px;
            border-radius: 12px;
            background: #fff1f2;
            border: 1.5px solid #fda4af;
            color: #9f1239;
            font-size: 0.88rem;
            font-weight: 700;
            text-align: center;
        }

        .resultado {
            margin-top: 20px;
            padding-top: 18px;
            border-top: 2px dashed #e2e8f0;
        }
        .cliente-banner {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 14px;
            padding: 12px 16px;
            margin-bottom: 16px;
        }
        .cliente-label {
            font-size: 0.68rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            color: #64748b;
            display: block;
        }
        .cliente-nombre {
            font-size: 1.25rem;
            font-weight: 900;
            color: #0f172a;
            text-transform: uppercase;
            letter-spacing: -0.01em;
            line-height: 1.2;
        }
        .btn-limpiar {
            display: inline-block;
            font-size: 0.74rem;
            font-weight: 800;
            text-transform: uppercase;
            color: #475569;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            padding: 7px 12px;
            border-radius: 10px;
            text-decoration: none;
        }
        .btn-limpiar:hover { background: #e2e8f0; color: #0f172a; }

        /* 4 CUADRADOS DE COLORES (2x2) */
        .grid-4 {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
            margin-bottom: 16px;
        }
        .tile {
            border-radius: 16px;
            padding: 18px 16px;
            color: #ffffff;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            min-height: 112px;
            box-shadow: 0 8px 20px rgba(15, 23, 42, .12);
        }
        .tile-deuda {
            background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%);
        }
        .tile-atrasado {
            background: linear-gradient(135deg, #dc2626 0%, #991b1b 100%);
        }
        .tile-atrasado-cero {
            background: linear-gradient(135deg, #0d9488 0%, #0f766e 100%);
        }
        .tile-intereses {
            background: linear-gradient(135deg, #d97706 0%, #b45309 100%);
        }
        .tile-pagar {
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
        }
        .tile-title {
            font-size: 0.78rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.08em;
            opacity: 0.92;
        }
        .tile-amount {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 1.55rem;
            font-weight: 900;
            letter-spacing: -0.02em;
            margin-top: 8px;
            word-break: break-word;
        }
        .tile-sub {
            font-size: 0.7rem;
            opacity: 0.85;
            margin-top: 4px;
            font-weight: 600;
        }

        /* LÍMITE Y DISPONIBLE */
        .limite-box {
            background: #f8fafc;
            border: 1.5px solid #cbd5e1;
            border-radius: 16px;
            padding: 14px 16px;
            margin-bottom: 16px;
        }
        .limite-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 12px;
        }
        .limite-item-label {
            font-size: 0.72rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #475569;
        }
        .limite-item-val {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 1.25rem;
            font-weight: 900;
            margin-top: 2px;
        }
        .val-limite { color: #0f172a; }
        .val-disp-ok { color: #059669; }
        .val-disp-cero { color: #dc2626; }
        .barra-track {
            margin-top: 10px;
            height: 8px;
            background: #e2e8f0;
            border-radius: 999px;
            overflow: hidden;
        }
        .barra-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, #2563eb 0%, #0ea5e9 100%);
        }
        .barra-fill-alto {
            background: linear-gradient(90deg, #f59e0b 0%, #dc2626 100%);
        }

        /* PROYECCIÓN PRÓXIMOS 4 MESES */
        .meses-titulo {
            font-size: 0.76rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.07em;
            color: #334155;
            margin-bottom: 10px;
        }
        .meses-lista {
            display: grid;
            grid-template-columns: 1fr;
            gap: 8px;
        }
        .mes-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 12px 15px;
            border-radius: 13px;
            background: #ffffff;
            border: 1.5px solid #e2e8f0;
        }
        .mes-row-1 { border-left: 5px solid #2563eb; background: #eff6ff; border-color: #bfdbfe; border-left-color: #2563eb; }
        .mes-row-2 { border-left: 5px solid #4f46e5; }
        .mes-row-3 { border-left: 5px solid #7c3aed; }
        .mes-row-4 { border-left: 5px solid #64748b; }
        .mes-badge {
            font-size: 0.78rem;
            font-weight: 900;
            text-transform: uppercase;
            color: #0f172a;
            display: block;
        }
        .mes-calendario {
            font-size: 0.72rem;
            font-weight: 600;
            color: #64748b;
        }
        .mes-monto {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 1.15rem;
            font-weight: 900;
            color: #0f172a;
            white-space: nowrap;
        }
        .mes-monto-cero { color: #94a3b8; font-weight: 700; }

        /* ÚLTIMOS INFORMES DEL BANCO */
        .banco-section {
            margin-top: 18px;
            padding-top: 16px;
            border-top: 1.5px solid #e2e8f0;
        }
        .banco-header {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 6px;
            margin-bottom: 10px;
        }
        .banco-fecha-pill {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.72rem;
            font-weight: 800;
            background: #e0e7ff;
            color: #3730a3;
            padding: 3px 9px;
            border-radius: 999px;
        }
        .banco-lista {
            display: grid;
            grid-template-columns: 1fr;
            gap: 8px;
        }
        .banco-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            padding: 11px 14px;
            border-radius: 12px;
            border: 1.5px solid #e2e8f0;
            background: #f8fafc;
        }
        .banco-item-ok {
            background: #ecfdf5;
            border-color: #a7f3d0;
            border-left: 5px solid #059669;
        }
        .banco-item-err {
            background: #fff1f2;
            border-color: #fecdd3;
            border-left: 5px solid #dc2626;
        }
        .banco-estado {
            font-size: 0.78rem;
            font-weight: 900;
            text-transform: uppercase;
            display: inline-block;
        }
        .banco-estado-ok { color: #047857; }
        .banco-estado-err { color: #be123c; }
        .banco-cod {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.72rem;
            font-weight: 800;
            padding: 1px 6px;
            border-radius: 6px;
            background: rgba(15, 23, 42, .08);
            color: #0f172a;
            margin-left: 4px;
        }
        .banco-desc {
            font-size: 0.74rem;
            color: #475569;
            margin-top: 2px;
            font-weight: 600;
        }
        .banco-monto {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 1rem;
            font-weight: 900;
            white-space: nowrap;
        }
        .banco-empty {
            font-size: 0.8rem;
            color: #64748b;
            font-style: italic;
            text-align: center;
            padding: 12px;
            border: 1px dashed #cbd5e1;
            border-radius: 12px;
            background: #f8fafc;
        }

        /* ENVÍO POR MAIL */
        .mail-box {
            margin-top: 18px;
            padding: 15px 16px;
            border-radius: 16px;
            background: #eff6ff;
            border: 1.5px solid #bfdbfe;
        }
        .mail-title {
            font-size: 0.76rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.06em;
            color: #1e3a8a;
            margin-bottom: 4px;
        }
        .mail-sub {
            font-size: 0.73rem;
            color: #475569;
            margin-bottom: 10px;
        }
        .mail-form {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .mail-input {
            flex: 1 1 220px;
            font-size: 0.9rem;
            font-weight: 600;
            padding: 10px 13px;
            border: 1.5px solid #93c5fd;
            border-radius: 12px;
            background: #ffffff;
            color: #0f172a;
            outline: none;
        }
        .mail-input:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, .15);
        }
        .btn-mail {
            flex: 0 0 auto;
            padding: 10px 18px;
            font-size: 0.82rem;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #ffffff;
            background: linear-gradient(135deg, #059669 0%, #047857 100%);
            border: none;
            border-radius: 12px;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(5, 150, 105, .28);
        }
        .btn-mail:hover { filter: brightness(1.06); }
        .alert-success {
            margin-top: 10px;
            padding: 10px 13px;
            border-radius: 10px;
            background: #ecfdf5;
            border: 1.5px solid #6ee7b7;
            color: #065f46;
            font-size: 0.82rem;
            font-weight: 700;
        }

        .footer-note {
            margin-top: 16px;
            text-align: center;
            font-size: 0.7rem;
            color: #94a3b8;
        }

        @media (max-width: 480px) {
            .card { padding: 15px; }
            .btn-buscar { width: 100%; }
            .tile { padding: 14px 12px; min-height: 98px; }
            .tile-amount { font-size: 1.2rem; }
            .limite-item-val { font-size: 1.05rem; }
            .cliente-nombre { font-size: 1.05rem; }
        }
    </style>
</head>
<body>
    <div class="wrap">
        <header class="header">
            <div class="logo-box">
                <img src="{{ asset('img/logo.png') }}" alt="Tiendas La Marina">
            </div>
            <h1>Consulta Rápida de Estado de Cuenta</h1>
            <p>Ingresá tu número de DNI para ver tu saldo, límite disponible y próximos vencimientos</p>
        </header>

        <main class="card">
            <form method="POST" action="{{ route('consulta.publica.buscar') }}" class="search-form" autocomplete="off">
                @csrf
                {{-- Campo trampa anti-bots (honeypot) --}}
                <div class="honeypot" aria-hidden="true">
                    <label for="website">No completar</label>
                    <input type="text" id="website" name="website" value="" tabindex="-1" autocomplete="off">
                </div>

                <input type="text"
                       name="dni"
                       value="{{ $dniIngresado ?? '' }}"
                       inputmode="numeric"
                       pattern="[0-9.\s-]{6,20}"
                       maxlength="20"
                       placeholder="Ingresá tu DNI (sin puntos)"
                       required
                       autofocus
                       class="dni-input"
                       aria-label="Número de DNI">

                <button type="submit" class="btn-buscar">
                    🔍 Buscar
                </button>
            </form>

            @if(!empty($errorMsg))
                <div class="alert-error" role="alert">
                    {{ $errorMsg }}
                </div>
            @endif

            @if(!empty($resultado))
                <section class="resultado" aria-label="Resumen de Estado de Cuenta">

                    {{-- Nombre del Cliente --}}
                    <div class="cliente-banner">
                        <div>
                            <span class="cliente-label">Titular de la Cuenta</span>
                            <div class="cliente-nombre">{{ $resultado['nombre'] }}</div>
                        </div>
                        <a href="{{ route('consulta.publica.index') }}" class="btn-limpiar">
                            ✕ Nueva consulta
                        </a>
                    </div>

                    {{-- 4 CUADRADOS DE COLORES --}}
                    <div class="grid-4">
                        <div class="tile tile-deuda">
                            <span class="tile-title">Total Deuda</span>
                            <div class="tile-amount">$ {{ number_format($resultado['total_deuda'], 2, ',', '.') }}</div>
                            <span class="tile-sub">Saldo total pendiente</span>
                        </div>

                        <div class="tile {{ $resultado['atrasado'] > 0 ? 'tile-atrasado' : 'tile-atrasado-cero' }}">
                            <span class="tile-title">Atrasado</span>
                            <div class="tile-amount">$ {{ number_format($resultado['atrasado'], 2, ',', '.') }}</div>
                            <span class="tile-sub">{{ $resultado['atrasado'] > 0 ? 'Cuotas vencidas' : 'Sin atrasos' }}</span>
                        </div>

                        <div class="tile tile-intereses">
                            <span class="tile-title">Intereses</span>
                            <div class="tile-amount">$ {{ number_format($resultado['intereses'], 2, ',', '.') }}</div>
                            <span class="tile-sub">Intereses / mora acumulada</span>
                        </div>

                        <div class="tile tile-pagar">
                            <span class="tile-title">A Pagar</span>
                            <div class="tile-amount">$ {{ number_format($resultado['a_pagar'], 2, ',', '.') }}</div>
                            <span class="tile-sub">Atrasado + Mes actual</span>
                        </div>
                    </div>

                    {{-- LÍMITE Y DISPONIBLE --}}
                    <div class="limite-box">
                        <div class="limite-grid">
                            <div>
                                <div class="limite-item-label">Límite Asignado</div>
                                <div class="limite-item-val val-limite">
                                    $ {{ number_format($resultado['limite'], 2, ',', '.') }}
                                </div>
                            </div>
                            <div style="text-align: right;">
                                <div class="limite-item-label">Disponible</div>
                                <div class="limite-item-val {{ $resultado['disponible'] > 0 ? 'val-disp-ok' : 'val-disp-cero' }}">
                                    $ {{ number_format($resultado['disponible'], 2, ',', '.') }}
                                </div>
                            </div>
                        </div>
                        <div class="barra-track" aria-hidden="true">
                            <div class="barra-fill {{ $resultado['porcentaje_uso'] >= 85 ? 'barra-fill-alto' : '' }}"
                                 style="width: {{ (int) $resultado['porcentaje_uso'] }}%;"></div>
                        </div>
                    </div>

                    {{-- PRÓXIMOS DESCUENTOS: MES 1, MES 2, MES 3 Y MES 4 --}}
                    <div class="meses-titulo">Próximos Descuentos Programados</div>
                    <div class="meses-lista">
                        @foreach($resultado['proximos_meses'] as $mes)
                            <div class="mes-row mes-row-{{ $mes['numero'] }}">
                                <div>
                                    <span class="mes-badge">{{ $mes['titulo'] }}</span>
                                    <span class="mes-calendario">{{ $mes['nombre'] }}</span>
                                </div>
                                <div class="mes-monto {{ $mes['monto'] <= 0 ? 'mes-monto-cero' : '' }}">
                                    $ {{ number_format($mes['monto'], 2, ',', '.') }}
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- ÚLTIMOS INFORMES DEL BANCO (ÚLTIMA FECHA REGISTRADA) --}}
                    <div class="banco-section">
                        <div class="banco-header">
                            <div class="meses-titulo" style="margin-bottom: 0;">🏦 Últimos Informes del Banco</div>
                            @if(!empty($resultado['banco_ultima_fecha']))
                                <span class="banco-fecha-pill">Última fecha: {{ $resultado['banco_ultima_fecha'] }}</span>
                            @endif
                        </div>

                        @if(!empty($resultado['informes_banco']))
                            <div class="banco-lista">
                                @foreach($resultado['informes_banco'] as $inf)
                                    <div class="banco-item {{ $inf['es_ok'] ? 'banco-item-ok' : 'banco-item-err' }}">
                                        <div>
                                            <div>
                                                <span class="banco-estado {{ $inf['es_ok'] ? 'banco-estado-ok' : 'banco-estado-err' }}">
                                                    {{ $inf['es_ok'] ? '✓' : '✕' }} {{ $inf['estado_label'] }}
                                                </span>
                                                @if(!empty($inf['codigo']))
                                                    <span class="banco-cod">{{ $inf['codigo'] }}</span>
                                                @endif
                                                <span style="font-size: 0.7rem; color: #64748b; font-weight: 700; margin-left: 4px;">
                                                    {{ $inf['banco'] }}
                                                </span>
                                            </div>
                                            @if(!empty($inf['descripcion']))
                                                <div class="banco-desc">{{ $inf['descripcion'] }}</div>
                                            @endif
                                        </div>
                                        @if($inf['monto'] !== null)
                                            <div class="banco-monto {{ $inf['es_ok'] ? 'banco-estado-ok' : 'banco-estado-err' }}">
                                                $ {{ number_format($inf['monto'], 2, ',', '.') }}
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <div class="banco-empty">
                                Sin informes bancarios registrados hasta la fecha.
                            </div>
                        @endif
                    </div>

                    {{-- ENVIAR RESUMEN POR MAIL --}}
                    <div class="mail-box">
                        <div class="mail-title">📧 Recibir este Estado de Cuenta por Mail</div>
                        <div class="mail-sub">
                            @if(!empty($resultado['email_sugerido']))
                                Completamos el correo registrado en tu cuenta, podés modificarlo antes de enviar si lo deseás.
                            @else
                                Ingresá una dirección de correo electrónico para enviarte este resumen.
                            @endif
                        </div>
                        <form method="POST" action="{{ route('consulta.publica.enviar-mail') }}" class="mail-form" autocomplete="off">
                            @csrf
                            <div class="honeypot" aria-hidden="true">
                                <input type="text" name="website" value="" tabindex="-1" autocomplete="off">
                            </div>
                            <input type="hidden" name="dni" value="{{ $dniIngresado }}">
                            <input type="hidden" name="mail_ts" value="{{ $mailTs }}">
                            <input type="hidden" name="mail_token" value="{{ $mailToken }}">

                            <input type="email"
                                   name="email"
                                   value="{{ $emailInput !== '' ? $emailInput : ($resultado['email_sugerido'] ?? '') }}"
                                   maxlength="191"
                                   required
                                   placeholder="ejemplo@correo.com"
                                   class="mail-input"
                                   aria-label="Correo electrónico">

                            <button type="submit" class="btn-mail">
                                📧 Enviar por Mail
                            </button>
                        </form>

                        @if(!empty($mailSuccess))
                            <div class="alert-success" role="status">{{ $mailSuccess }}</div>
                        @endif
                        @if(!empty($mailError))
                            <div class="alert-error" style="margin-top: 10px; text-align: left;" role="alert">{{ $mailError }}</div>
                        @endif
                    </div>

                    <p class="footer-note">
                        Consulta actualizada al {{ $resultado['consultado_en'] }} hs • Tiendas La Marina
                    </p>
                </section>
            @endif
        </main>

        <p class="footer-note" style="color: #94a3b8; margin-top: 14px;">
            Tiendas La Marina — Consulta informativa de saldo sujeta a confirmación en sucursal.
        </p>
    </div>
</body>
</html>
