<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Pagaré - Crédito #{{ $credito->full_identificador }}</title>
    <script src="{{ asset('js/print-monitor-client.js') }}"></script>
    <script type="text/javascript">
        function imprimirPagare(extra) {
            if (window.LaMarinaPrint) {
                return window.LaMarinaPrint.despacharImpresion('pagares', Object.assign({
                    titulo: 'Pagaré Crédito #{{ $credito->full_identificador }}',
                    formato: 'a4'
                }, extra || {}));
            }
            window.print();
            return Promise.resolve({ modo: 'windows', exito: true });
        }
        function imprimir() {
            setTimeout(function(){
                imprimirPagare();
            }, 400);
        }
    </script>
    <style type="text/css">
        @media print {
            @page {
                size: 210mm 297mm;
                margin: 10mm 15mm;
            }
            .no-print {
                display: none !important;
            }
        }
        body {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            color: #000;
            margin: 0;
            padding: 10px;
            background-color: #f8fafc;
        }
        .contenedor {
            width: 780px;
            margin: 0 auto;
            background-color: #fff;
            padding: 18px 24px;
            box-shadow: 0 0 10px rgba(0,0,0,0.05);
        }
        @media print {
            body {
                background-color: #fff;
                padding: 0;
            }
            .contenedor {
                box-shadow: none;
                padding: 0;
                width: 100%;
            }
        }
        .barra-acciones {
            width: 780px;
            margin: 0 auto 10px auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        .btn-accion {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 14px;
            font-size: 11px;
            font-weight: bold;
            text-decoration: none;
            border-radius: 6px;
            cursor: pointer;
            text-transform: uppercase;
            border: 1px solid transparent;
        }
        .btn-imprimir {
            background-color: #0284c7;
            color: #fff;
        }
        .btn-imprimir:hover { background-color: #0369a1; }
        .btn-volver {
            background-color: #e2e8f0;
            color: #334155;
            border-color: #cbd5e1;
        }
        .btn-volver:hover { background-color: #cbd5e1; }
        .tabla-border {
            width: 100%;
            border-collapse: collapse;
        }
        .tabla-border td, .tabla-border th {
            border: 1px solid #ccc;
            padding: 4px;
        }
        .bg-gris {
            background-color: #E2E2E2;
            font-size: 10px;
            text-align: center;
            font-weight: bold;
        }
        .text-center { text-align: center; }
        .text-right { text-align: right; }
        .texto-manuscrito {
            font-family: "Brush Script MT", cursive, serif;
            font-size: 13.5px;
            line-height: 20px;
            text-align: justify;
        }
        .box-firma {
            border: 2px solid #E2E2E2;
            text-align: center;
            vertical-align: bottom;
            height: 70px;
            font-size: 10px;
            padding: 4px;
        }
        hr.linea-punteada {
            border: none;
            border-top: 2px dashed #000;
            margin: 12px 0;
        }
    </style>
</head>
<body @if(!request('embed')) onload="imprimir();" @endif style="{{ request('embed') ? 'padding: 4px;' : '' }}">

@if(!request('embed'))
<div class="barra-acciones no-print">
    <a href="javascript:window.history.back()" class="btn-accion btn-volver">
        ← Volver
    </a>
    <div style="display:flex;gap:6px;align-items:center;">
        <button type="button" onclick="imprimirPagare()" class="btn-accion btn-imprimir">
            🖨️ Imprimir Pagaré
        </button>
        <button type="button" onclick="imprimirPagare({ forzarMonitor: true })" class="btn-accion" style="background:#059669;color:#fff;" title="Enviar silencioso a la Láser/Epson vía Monitor">
            🟢 Directo Monitor
        </button>
        <button type="button" onclick="imprimirPagare({ forzarWindows: true })" class="btn-accion btn-volver" title="Abrir diálogo clásico de Windows">
            🪟 Windows
        </button>
    </div>
</div>
@endif

<div class="contenedor">

    <!-- Encabezado -->
    <table style="width: 100%;">
        <tr>
            <td rowspan="2" style="width: 58%;">
                <div style="display: flex; align-items: center; gap: 10px;">
                    <img src="{{ asset('img/logo.png') }}" alt="Logo" height="48" onerror="this.style.display='none'" />
                    <div>
                        <strong style="font-size: 17px; letter-spacing: 1px;">LA MARINA</strong><br/>
                        <span style="font-size: 10px; color: #475569;">{{ $credito->sucursal?->nombre ?? 'Sucursal' }} • {{ $credito->sucursal?->direccion ?? '' }}</span>
                    </div>
                </div>
            </td>
            <td class="bg-gris" style="width: 18%;">Id Venta / Crédito:</td>
            <td style="border: 1px solid #ccc; padding: 4px; width: 24%;">&nbsp;<strong>{{ $credito->full_identificador }}</strong></td>
        </tr>
        <tr>
            <td class="bg-gris">Fecha/Hora:</td>
            <td style="border: 1px solid #ccc; padding: 4px;">&nbsp;{{ $credito->fecha_credito ? \Carbon\Carbon::parse($credito->fecha_credito)->format('d/m/Y') : now()->format('d/m/Y') }}</td>
        </tr>
    </table>

    <p style="font-size: 10.5px; margin-top: 8px; line-height: 1.35; margin-bottom: 2px;">
        Autorizo a GUILLERMO BARZINI, “LA MARINA”, y/o “TIENDAS LA MARINA SAS”, a debitar de mi cuenta bancaria el importe que surge de la siguiente compra. Si el débito no fuese posible por alguna causa ajena a la EMPRESA, me comprometo a realizar el pago en el local comercial de {{ $credito->sucursal?->direccion ?? 'RIVADAVIA 249' }} – {{ $credito->sucursal?->nombre ?? 'Trelew' }}.
    </p>
    <p style="font-size: 9.5px; font-style: italic; color: #b91c1c; margin-top: 0; margin-bottom: 8px;">
        * El incumplimiento de los pagos pactados, generará intereses mensuales por mora y dará vía al COBRO JUDICIAL.
    </p>

    <!-- Datos Cliente -->
    <table class="tabla-border" style="margin-top: 4px;">
        <tr>
            <td class="bg-gris" style="width: 35%;">Nombres y Apellidos</td>
            <td class="bg-gris" style="width: 15%;">DNI</td>
            <td class="bg-gris" style="width: 20%;">Teléfono</td>
            <td class="bg-gris" style="width: 30%;">Dirección</td>
        </tr>
        <tr>
            <td><strong>{{ $credito->cliente?->nombre }}</strong></td>
            <td class="text-center font-bold">{{ $credito->cliente?->dni }}</td>
            <td class="text-center">{{ $credito->cliente?->tel1 ?: ($credito->cliente?->tel2 ?: '-') }}</td>
            <td>{{ $credito->cliente?->direccion ?: '-' }}{{ $credito->cliente?->localidad ? ' (' . $credito->cliente->localidad->nombre . ')' : '' }}</td>
        </tr>
    </table>

    <!-- Plan y Firma Autorizado -->
    <table style="width: 100%; margin-top: 10px;">
        <tr>
            <td style="width: 60%; vertical-align: top; font-size: 11px; line-height: 1.4;">
                Son <strong>{{ $credito->cantidad_cuotas }}</strong> cuotas mensuales consecutivas de <strong>$ {{ number_format((float)$credito->valor_cuota_ref, 2, ',', '.') }}</strong><br/><br/>
                {{ $concepto }}
            </td>
            <td style="width: 40%;" class="box-firma">
                <strong>FIRMA DEL TITULAR</strong>
                @if($credito->autorizado && $credito->autorizado->cliente)
                    <p style="margin: 3px 0 0 0; font-size: 9px;">
                        AUTORIZADO: {{ $credito->autorizado->cliente->nombre }}<br>
                        DNI: {{ $credito->autorizado->cliente->dni }}
                    </p>
                @endif
            </td>
        </tr>
    </table>

    <hr style="border: none; border-top: 1px solid #ccc; margin: 10px 0;" />

    <!-- Datos del Pagaré -->
    <table style="width: 100%;">
        <tr>
            <td class="bg-gris" style="width: 20%;">SELLADO</td>
            <td class="bg-gris" style="width: 20%;">NUMERO</td>
            <td class="bg-gris" style="width: 20%;">VENCIMIENTO</td>
            <td class="text-right" style="width: 15%; font-size: 16px; font-weight: bold;">Por:</td>
            <td style="border: 2px solid #94a3b8; font-size: 15px; font-weight: bold; padding: 4px; width: 25%;" class="text-center">
                $ {{ number_format($totalMonto, 2, ',', '.') }}.-
            </td>
        </tr>
        <tr>
            <td style="border: 1px solid #ccc; height: 20px;"></td>
            <td style="border: 1px solid #ccc; height: 20px;"></td>
            <td style="border: 1px solid #ccc; height: 20px;"></td>
            <td colspan="2"></td>
        </tr>
    </table>

    <p class="texto-manuscrito" style="margin-top: 10px; margin-bottom: 4px;">
        El _____________ de ______________________ de ___________________ pagaré / mes a ________________
    </p>
    <p class="texto-manuscrito" style="margin-top: 0; margin-bottom: 4px;">
        _________________________________________________________________________________ a su orden 
    </p>
    
    <table style="width: 100%;">
        <tr>
            <td class="texto-manuscrito" style="width: 150px;">la cantidad de pesos:</td>
            <td style="background-color: #E2E2E2; padding: 4px; font-weight: bold; font-size: 12px;">
                &nbsp;{{ $montoEnLetras }} PESOS.-
            </td>
        </tr>
    </table>

    <p class="texto-manuscrito" style="margin-top: 6px; margin-bottom: 6px;">
        por igual valor recibido en ___________________________________________ a _____________________ entera satisfacción pagadero sin protesto (art. 50 Ley 5965/63) en {{ $credito->sucursal?->direccion ?? 'Rivadavia 249' }} de {{ $credito->sucursal?->nombre ?? 'Trelew' }}.
    </p>

    <!-- Firmante y Cuadro de Firma -->
    <table style="width: 100%; margin-top: 6px;">
        <tr>
            <td style="width: 60%; vertical-align: top;">
                <table style="width: 100%; font-size: 10.5px;">
                    <tr>
                        <td style="width: 75px; padding: 2px 0;"><strong>Firmante:</strong></td>
                        <td style="border-bottom: 1px solid #ccc;">{{ $credito->cliente?->nombre }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 0;"><strong>Documento:</strong></td>
                        <td style="border-bottom: 1px solid #ccc;">{{ $credito->cliente?->dni }}</td>
                    </tr>
                    <tr>
                        <td style="padding: 2px 0;"><strong>Domicilio:</strong></td>
                        <td style="border-bottom: 1px solid #ccc;">{{ $credito->cliente?->direccion ?: '' }}{{ $credito->cliente?->localidad ? ' (' . $credito->cliente->localidad->nombre . ')' : '' }}</td>
                    </tr>
                </table>
            </td>
            <td style="width: 40%;" class="box-firma">
                <strong>FIRMA DEL FIRMANTE</strong>
                @if($credito->autorizado && $credito->autorizado->cliente)
                    <p style="margin: 2px 0 0 0; font-size: 9px;">
                        AUTORIZADO: {{ $credito->autorizado->cliente->nombre }}<br>
                        DNI: {{ $credito->autorizado->cliente->dni }}
                    </p>
                @endif
            </td>
        </tr>
    </table>

    <hr class="linea-punteada" />

    <!-- Talón Cortable / Copia Inferior -->
    <table style="width: 100%;">
        <tr>
            <td style="width: 65%; border: 1px solid #ccc; padding: 6px; font-size: 10.5px; vertical-align: top;">
                Son <strong>{{ $credito->cantidad_cuotas }}</strong> cuotas mensuales consecutivas de <strong>$ {{ number_format((float)$credito->valor_cuota_ref, 2, ',', '.') }}</strong>.<br />
                {{ $concepto }}
            </td>
            <td style="width: 35%; padding-left: 8px; vertical-align: top;">
                <table style="width: 100%; font-size: 10.5px;">
                    <tr>
                        <td class="bg-gris" style="width: 40%;">Id venta:</td>
                        <td style="border: 1px solid #ccc; padding: 2px 4px;">&nbsp;<strong>{{ $credito->full_identificador }}</strong></td>
                    </tr>
                    <tr>
                        <td class="bg-gris">Fecha/hora:</td>
                        <td style="border: 1px solid #ccc; padding: 2px 4px;">&nbsp;{{ $credito->fecha_credito ? \Carbon\Carbon::parse($credito->fecha_credito)->format('d/m/Y') : now()->format('d/m/Y') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <!-- Resumen de Cuenta Corriente y Cuotas a Pagar (Referencia Oficial La Marina) -->
    @if(!empty($resumenCuotas) || !empty($estadoCrediticio))
        @php
            $r = $resumenCuotas ?? [
                'deuda_total' => $estadoCrediticio['deuda_acumulada'] ?? 0,
                'atrasado' => $estadoCrediticio['total_mora'] ?? 0,
                'este_mes' => 0,
                'total_a_pagar' => ($estadoCrediticio['total_mora'] ?? 0),
                'proximos_meses' => $proximosMeses ?? [],
                'total_proximos_3_meses' => 0,
                'limite_disponible' => $estadoCrediticio['limite_disponible'] ?? 0,
            ];
        @endphp
        <div style="margin-top: 8px; font-size: 10.5px; border-top: 1px solid #cbd5e1; padding-top: 6px;">
            <p style="font-size: 11px; margin: 2px 0 5px 0; font-weight: bold; text-transform: uppercase;">
                <u>Resumen de Cuenta Corriente y Cuotas a Pagar:</u>
            </p>

            <!-- Cuadrícula Resumen Financiero: Deuda Total, Atrasado, Este Mes, Total a Pagar -->
            <table class="tabla-border" style="width: 100%; font-size: 10px; margin-bottom: 5px;">
                <tr class="bg-gris">
                    <th style="width: 25%;">DEUDA TOTAL<br/><span style="font-size: 8.5px; font-weight: normal;">(Todo lo que falta pagar)</span></th>
                    <th style="width: 25%;">ATRASADO<br/><span style="font-size: 8.5px; font-weight: normal;">(Meses anteriores)</span></th>
                    <th style="width: 25%;">ESTE MES<br/><span style="font-size: 8.5px; font-weight: normal;">(Mes actual)</span></th>
                    <th style="width: 25%; background-color: #fef08a; color: #854d0e;">TOTAL A PAGAR<br/><span style="font-size: 8.5px; font-weight: normal;">(Atrasado + Actual)</span></th>
                </tr>
                <tr>
                    <td class="text-center font-bold" style="font-size: 11.5px; padding: 3px;">
                        $ {{ number_format($r['deuda_total'], 2, ',', '.') }}
                    </td>
                    <td class="text-center font-bold" style="font-size: 11.5px; padding: 3px; color: {{ $r['atrasado'] > 0 ? '#dc2626' : '#1e293b' }};">
                        $ {{ number_format($r['atrasado'], 2, ',', '.') }}
                    </td>
                    <td class="text-center font-bold" style="font-size: 11.5px; padding: 3px; color: {{ $r['este_mes'] > 0 ? '#0369a1' : '#1e293b' }};">
                        $ {{ number_format($r['este_mes'], 2, ',', '.') }}
                    </td>
                    <td class="text-center font-bold" style="font-size: 12.5px; padding: 3px; background-color: #fef9c3; color: #a16207;">
                        $ {{ number_format($r['total_a_pagar'], 2, ',', '.') }}
                    </td>
                </tr>
            </table>

            <!-- Próximos 3 Meses -->
            <div style="margin-top: 3px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2px;">
                    <span style="font-size: 10px; font-weight: bold; text-transform: uppercase;">
                        <u>Próximos 3 Meses:</u>
                    </span>
                    <span style="font-size: 9.5px; color: #475569;">
                        Límite Disponible: <strong>$ {{ number_format($r['limite_disponible'] ?? 0, 2, ',', '.') }}</strong>
                    </span>
                </div>

                <table class="tabla-border" style="width: 100%; font-size: 9.5px;">
                    <thead>
                        <tr class="bg-gris">
                            <th style="width: 33.3%;">1° Mes Próx. (Lote {{ $r['proximos_meses'][1]['lote'] ?? '-' }})</th>
                            <th style="width: 33.3%;">2° Mes Próx. (Lote {{ $r['proximos_meses'][2]['lote'] ?? '-' }})</th>
                            <th style="width: 33.3%;">3° Mes Próx. (Lote {{ $r['proximos_meses'][3]['lote'] ?? '-' }})</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            @for($i = 1; $i <= 3; $i++)
                                <td style="vertical-align: top; height: 30px; padding: 2px;">
                                    @php
                                        $cuotasCol = $r['proximos_meses'][$i]['cuotas'] ?? [];
                                    @endphp
                                    @if(!empty($cuotasCol) && (is_array($cuotasCol) ? count($cuotasCol) > 0 : $cuotasCol->isNotEmpty()))
                                        <table style="width: 100%; border-collapse: collapse; font-size: 9px;">
                                            @foreach($cuotasCol as $c)
                                                @php
                                                    $ident = is_array($c) ? ($c['identificador'] ?? '') : ($c->credito?->full_identificador ?? '');
                                                    $numC = is_array($c) ? ($c['num_cuota'] ?? '') : $c->num_cuota;
                                                    $saldoC = is_array($c) ? ($c['saldo'] ?? 0) : $c->saldo_actual;
                                                @endphp
                                                <tr>
                                                    <td>{{ $ident }} C/{{ $numC }}</td>
                                                    <td class="text-right font-mono">$ {{ number_format($saldoC, 2, ',', '.') }}</td>
                                                </tr>
                                            @endforeach
                                        </table>
                                    @else
                                        <div class="text-center" style="color: #94a3b8; padding-top: 5px;">-</div>
                                    @endif
                                </td>
                            @endfor
                        </tr>
                        <tr class="bg-gris">
                            @for($i = 1; $i <= 3; $i++)
                                <td class="text-center font-bold" style="font-size: 9.5px;">
                                    Total: $ {{ number_format($r['proximos_meses'][$i]['total'] ?? 0, 2, ',', '.') }}
                                </td>
                            @endfor
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>
</body>
</html>