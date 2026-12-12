@php
    $devolucionesPrevias = $venta->datos_fiscales['devoluciones'] ?? [];
    $cantDevueltaPorItem = [];
    foreach ($devolucionesPrevias as $dev) {
        foreach ($dev['items'] ?? [] as $di) {
            $iid = (int) ($di['item_id'] ?? 0);
            $cantDevueltaPorItem[$iid] = ($cantDevueltaPorItem[$iid] ?? 0.0) + (float) ($di['cantidad'] ?? 0);
        }
    }
    $ratioNetoDev = ((float) $venta->subtotal > 0 && (float) $venta->total > 0 && (float) $venta->total < (float) $venta->subtotal)
        ? ((float) $venta->total / (float) $venta->subtotal)
        : 1.0;

    $itemsDevolucionInit = [];
    $tieneItemsDevolvibles = false;
    foreach ($venta->items as $it) {
        $yaDev = (float) ($cantDevueltaPorItem[$it->id] ?? 0);
        $disp = max(0, round((float) $it->cantidad - $yaDev, 2));
        if ($disp > 0) {
            $tieneItemsDevolvibles = true;
        }
        $unitNeto = ((float) $it->cantidad > 0)
            ? round(((float) $it->subtotal / (float) $it->cantidad) * $ratioNetoDev, 2)
            : round((float) $it->precio_unitario * $ratioNetoDev, 2);
        $itemsDevolucionInit[] = [
            'item_id'         => $it->id,
            'codigo'          => $it->codigo_producto ?? '-',
            'descripcion'     => $it->descripcion,
            'cant_original'   => (float) $it->cantidad,
            'ya_devuelta'     => $yaDev,
            'disponible'      => $disp,
            'unit_neto'       => $unitNeto,
            'seleccionado'    => false,
            'cantidad'        => 0,
        ];
    }
    $creditoTienePagos = $venta->credito
        ? $venta->credito->cuotas->contains(fn($c) => (float) $c->entrego > 0)
        : false;
    $cajaCerrada = ($venta->cajaSesion && $venta->cajaSesion->estado === 'cerrada');
    $puedeReasignarArca = ($venta->estado === 'completada' && $venta->isFiscal() && !$venta->isNotaCredito() && empty($venta->cae));
    $sucursalActivaId = config('app.sucursal_activa.id') ?? null;
    $pvArcaLista = $puntosVentaArca ?? collect();
    $pvArcaDefault = $pvArcaLista->first(fn($p) => (int) $p->id_sucursal === (int) $sucursalActivaId)
        ?? $pvArcaLista->first(fn($p) => (int) $p->id_sucursal !== (int) $venta->id_sucursal)
        ?? $pvArcaLista->first();
    $pvArcaDefaultId = $pvArcaDefault ? (int) $pvArcaDefault->id : '';

    // Trazabilidad de Presupuesto (origen en facturas o facturación parcial/total en presupuestos)
    $presupuestoOrigen = $venta->datos_fiscales['presupuesto_origen'] ?? null;
    $resumenPresup = $venta->isPresupuesto() ? $venta->resumenFacturacionPresupuesto() : null;
    $presupTieneDescGeneral = $venta->isPresupuesto() && (float) $venta->descuento > 0 && (float) $venta->subtotal > 0;
    $presupItemsInit = [];
    if ($venta->isPresupuesto()) {
        foreach ($venta->items as $it) {
            $yaFact = (float) ($resumenPresup['cant_facturada_por_item'][$it->id] ?? 0.0);
            $pend = max(0.0, round((float) $it->cantidad - $yaFact, 2));
            $precioNeto = $venta->precioNetoPresupuestadoItem($it);
            $presupItemsInit[] = [
                'item_id'       => $it->id,
                'codigo'        => $it->codigo_producto ?? '-',
                'descripcion'   => $it->descripcion,
                'cant_original' => (float) $it->cantidad,
                'ya_facturada'  => $yaFact,
                'pendiente'     => $pend,
                'precio_lista'  => (float) $it->precio_unitario,
                'desc_porc'     => (float) ($it->descuento_porcentaje ?? 0),
                'precio_neto'   => $precioNeto,
                'seleccionado'  => $pend > 0.001,
                'cantidad'      => $pend,
            ];
        }
    }
@endphp

<x-app-layout>
    <div class="max-w-6xl mx-auto py-3 space-y-4" x-data="{
        modalAnular: false,
        motivoAnulacion: '',
        modalEnviarEmail: false,
        emailDestinoShow: @js($venta->cliente?->email ?? ''),
        modalReasignarArca: false,
        raPvId: '{{ $pvArcaDefaultId }}',
        raTipoCbte: '{{ in_array($venta->tipo_comprobante, ['FACTURA_A', 'FACTURA_B', 'FACTURA_C'], true) ? $venta->tipo_comprobante : 'FACTURA_B' }}',
        raMoverStock: true,
        raMotivo: '',
        raEnviando: false,
        modalCambiarPago: false,
        cpMedio: '{{ $venta->medio_pago && $venta->medio_pago !== 'multipago' ? $venta->medio_pago : 'efectivo' }}',
        cpCuotas: {{ (int) ($venta->cuotas_credito ?: 1) }},
        cpCupon: @js($venta->numero_cupon ?? ''),
        cpMotivo: '',
        cpAutorizadoVendedor: false,
        cpClienteId: {{ $venta->id_cliente ? (int) $venta->id_cliente : 'null' }},
        cpClienteNombre: @js($venta->cliente ? ($venta->cliente->nombre . ($venta->cliente->dni ? ' (DNI ' . $venta->cliente->dni . ')' : '')) : ''),
        cpClienteSaldoFavor: {{ (float) ($venta->cliente?->saldo_a_favor ?? 0) }},
        cpClienteQuery: '',
        cpClienteSugerencias: [],
        cpInfoCredito: null,
        cpCargandoCredito: false,
        cpTasaInteres: {{ (float) ($tasaInteresCredito ?? 0) }},
        cpPrimeraSinInteres: {{ ($primeraSinInteres ?? true) ? 'true' : 'false' }},
        cpTotalVenta: {{ (float) $venta->total }},
        cpTeniasCredito: {{ $venta->credito ? 'true' : 'false' }},
        cpCreditoTienePagos: {{ $creditoTienePagos ? 'true' : 'false' }},
        get cpEsCredito() {
            return this.cpMedio === 'credito_personal';
        },
        get cpEsCtaCte() {
            return this.cpMedio === 'cuenta_corriente';
        },
        get cpEsSaldoFavor() {
            return this.cpMedio === 'saldo_a_favor';
        },
        get cpRequiereCupon() {
            return ['tarjeta_debito', 'tarjeta_credito', 'transferencia', 'cheque'].includes(this.cpMedio);
        },
        get cpMaxCuotas() {
            let m = parseInt(this.cpInfoCredito?.estado_crediticio?.max_cuotas ?? {{ (int) ($venta->cliente?->max_cuotas ?? 4) }}, 10);
            if (isNaN(m) || m < 1) return 1;
            return Math.min(12, m);
        },
        get cpCuotasLista() {
            let arr = [];
            for (let i = 1; i <= this.cpMaxCuotas; i++) arr.push(i);
            return arr;
        },
        cpPorcentajeInteres(n) {
            let q = Math.max(1, parseInt(n, 10) || 1);
            let tramos = this.cpPrimeraSinInteres ? (q - 1) : q;
            return Math.round(this.cpTasaInteres * tramos * 100) / 100;
        },
        cpTotalPagare(n) {
            let pct = this.cpPorcentajeInteres(n);
            return Math.round(this.cpTotalVenta * (1 + pct / 100) * 100) / 100;
        },
        cpValorCuota(n) {
            let q = Math.max(1, parseInt(n, 10) || 1);
            return Math.round((this.cpTotalPagare(q) / q) * 100) / 100;
        },
        async abrirModalCambiarPago() {
            this.modalCambiarPago = true;
            if (this.cpClienteId) {
                await this.cargarInfoCreditoCambio(this.cpClienteId);
            }
        },
        async cargarInfoCreditoCambio(clienteId) {
            if (!clienteId) { this.cpInfoCredito = null; return; }
            this.cpCargandoCredito = true;
            try {
                let res = await fetch(`{{ url('/ventas/clientes') }}/${clienteId}/info-credito?monto=${this.cpTotalVenta}&sucursal_id={{ $venta->id_sucursal }}`);
                if (res.ok) {
                    this.cpInfoCredito = await res.json();
                    this.cpClienteSaldoFavor = parseFloat(this.cpInfoCredito?.cliente?.saldo_a_favor ?? 0) || 0;
                    if (this.cpCuotas > this.cpMaxCuotas) {
                        this.cpCuotas = this.cpMaxCuotas;
                    }
                }
            } catch (e) {
                this.cpInfoCredito = null;
            } finally {
                this.cpCargandoCredito = false;
            }
        },
        async buscarClienteCambioPago() {
            let q = (this.cpClienteQuery || '').trim();
            if (q.length < 2) { this.cpClienteSugerencias = []; return; }
            try {
                let res = await fetch(`{{ route('clientes.buscar') }}?q=${encodeURIComponent(q)}`);
                let data = await res.json();
                this.cpClienteSugerencias = Array.isArray(data) ? data : [];
            } catch (e) {
                this.cpClienteSugerencias = [];
            }
        },
        async elegirClienteCambioPago(cl) {
            this.cpClienteId = cl.id;
            this.cpClienteNombre = cl.nombre + (cl.dni ? ' (DNI ' + cl.dni + ')' : '');
            this.cpClienteSaldoFavor = parseFloat(cl.saldo_a_favor ?? 0) || 0;
            this.cpClienteQuery = '';
            this.cpClienteSugerencias = [];
            this.cpAutorizadoVendedor = false;
            await this.cargarInfoCreditoCambio(cl.id);
        },
        get cpPuedeConfirmar() {
            if (this.cpCreditoTienePagos) return false;
            if ((this.cpMotivo || '').trim().length < 3) return false;
            if (this.cpEsCredito) {
                if (!this.cpClienteId) return false;
                if (this.cpInfoCredito && this.cpInfoCredito.estado_crediticio && !this.cpInfoCredito.estado_crediticio.habilitado && !this.cpAutorizadoVendedor) {
                    return false;
                }
            }
            if (this.cpEsCtaCte) {
                if (!this.cpClienteId) return false;
            }
            if (this.cpEsSaldoFavor) {
                if (!this.cpClienteId) return false;
                if (this.cpTotalVenta > (this.cpClienteSaldoFavor + 0.01)) return false;
            }
            return true;
        },
        modalDevolver: false,
        devMotivo: '',
        devDestino: '{{ $venta->id_cliente ? 'saldo_a_favor' : 'efectivo' }}',
        devClienteId: {{ $venta->id_cliente ? (int) $venta->id_cliente : 'null' }},
        devClienteNombre: @js($venta->cliente?->nombre ?? ''),
        devClienteQuery: '',
        devClienteSugerencias: [],
        devItems: @js($itemsDevolucionInit),
        toggleDevItem(item) {
            if (item.disponible <= 0) return;
            item.seleccionado = !item.seleccionado;
            item.cantidad = item.seleccionado ? item.disponible : 0;
        },
        seleccionarTodosDev() {
            this.devItems.forEach(it => {
                if (it.disponible > 0) {
                    it.seleccionado = true;
                    it.cantidad = it.disponible;
                }
            });
        },
        limpiarTodosDev() {
            this.devItems.forEach(it => {
                it.seleccionado = false;
                it.cantidad = 0;
            });
        },
        get totalDevolucionCalc() {
            return Math.round(this.devItems.reduce((acc, it) => {
                let c = Math.max(0, Math.min(it.disponible, parseFloat(it.cantidad) || 0));
                return acc + (c * it.unit_neto);
            }, 0) * 100) / 100;
        },
        async buscarClienteDevolucion() {
            let q = (this.devClienteQuery || '').trim();
            if (q.length < 2) { this.devClienteSugerencias = []; return; }
            try {
                let res = await fetch(`{{ route('clientes.buscar') }}?q=${encodeURIComponent(q)}`);
                let data = await res.json();
                this.devClienteSugerencias = Array.isArray(data) ? data : [];
            } catch (e) {
                this.devClienteSugerencias = [];
            }
        },
        elegirClienteDevolucion(cl) {
            this.devClienteId = cl.id;
            this.devClienteNombre = cl.nombre + (cl.dni ? ' (DNI ' + cl.dni + ')' : '');
            this.devClienteQuery = '';
            this.devClienteSugerencias = [];
        },
        modalFacturarRemito: false,
        tipoFacturaRemito: 'FACTURA_B',
        presupItems: @js($presupItemsInit),
        presupToggle(it) {
            if (it.pendiente <= 0) return;
            it.seleccionado = !it.seleccionado;
            it.cantidad = it.seleccionado ? it.pendiente : 0;
        },
        presupSeleccionarTodos() {
            this.presupItems.forEach(it => {
                if (it.pendiente > 0) {
                    it.seleccionado = true;
                    it.cantidad = it.pendiente;
                }
            });
        },
        presupLimpiarTodos() {
            this.presupItems.forEach(it => {
                it.seleccionado = false;
                it.cantidad = 0;
            });
        },
        presupNormalizarCantidad(it) {
            let c = parseFloat(it.cantidad) || 0;
            if (c <= 0) {
                it.cantidad = 0;
                it.seleccionado = false;
            } else {
                if (c > it.pendiente) c = it.pendiente;
                it.cantidad = Math.round(c * 100) / 100;
                it.seleccionado = true;
            }
        },
        get presupCantidadSeleccionada() {
            return this.presupItems.filter(it => it.seleccionado && (parseFloat(it.cantidad) || 0) > 0).length;
        },
        get presupTotalSeleccionado() {
            return Math.round(this.presupItems.reduce((acc, it) => {
                if (!it.seleccionado) return acc;
                let c = Math.max(0, Math.min(it.pendiente, parseFloat(it.cantidad) || 0));
                return acc + (c * it.precio_neto);
            }, 0) * 100) / 100;
        },
        facturarPresupuestoSeleccionados() {
            let params = new URLSearchParams();
            params.append('presupuesto_id', '{{ $venta->id }}');
            let count = 0;
            this.presupItems.forEach(it => {
                if (it.seleccionado && it.pendiente > 0) {
                    let c = Math.max(0, Math.min(it.pendiente, parseFloat(it.cantidad) || 0));
                    if (c > 0) {
                        params.append(`sel[${it.item_id}]`, c);
                        count++;
                    }
                }
            });
            if (count === 0) {
                alert('Seleccioná al menos un artículo del presupuesto para facturar.');
                return;
            }
            window.location.href = `{{ route('ventas.create') }}?${params.toString()}`;
        },
        async enviarAHasar() {
            const yaEmitidaHasar = @json($venta->tipo_emision === 'fiscal_hasar' && empty($venta->datos_fiscales['pendiente_hasar']));
            const msgConfirm = yaEmitidaHasar
                ? '⚠️ Este comprobante ya figura como emitido en Hasar (#{{ $venta->comprobante }}).\n\n¿Está seguro de emitir OTRO ticket fiscal en la Impresora Hasar?'
                : '¿Desea emitir este comprobante ahora en la Impresora Fiscal Hasar 2G?';
            if (!confirm(msgConfirm)) return;
            try {
                let resPayload = await fetch('{{ route("ventas.hasar-payload", $venta->id) }}');
                if (!resPayload.ok) throw new Error('No se pudo generar el payload fiscal de la venta.');
                let payload = await resPayload.json();

                let bases = ['http://127.0.0.1:8585', 'https://127.0.0.1:8586'];
                let pvDetectado = null;
                const tipoParam = encodeURIComponent(payload.tipo_comprobante || 'B');
                const ipParam = payload.hasar_ip ? '&hasar_ip=' + encodeURIComponent(payload.hasar_ip) : '';
                for (let b of bases) {
                    try {
                        let rp = await fetch(`${b}/proximo-numero?tipo=${tipoParam}${ipParam}`);
                        if (rp.ok) {
                            let dp = await rp.json();
                            if (dp && dp.punto_venta) pvDetectado = parseInt(dp.punto_venta) || null;
                            break;
                        }
                    } catch (_) {}
                }

                let urls = bases.map(b => `${b}/imprimir`);

                let exito = false;
                let resData = null;
                let errorFiscalMsg = null;

                for (let u of urls) {
                    try {
                        let r = await fetch(u, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json; charset=utf-8' },
                            body: JSON.stringify(payload)
                        });
                        let rawText = await r.text();
                        let parsed = null;
                        try { parsed = JSON.parse(rawText); } catch (_) {}

                        if (r.ok && (!parsed || parsed.exito !== false)) {
                            resData = parsed || { exito: true };
                            exito = true;
                            break;
                        } else {
                            errorFiscalMsg = (parsed && parsed.mensaje) ? parsed.mensaje : `Error HTTP ${r.status}: ${rawText}`;
                            break;
                        }
                    } catch (err) {
                        // probar siguiente URL
                    }
                }

                if (exito) {
                    const nroOficial = parseInt(resData.numero_comprobante) || null;
                    try {
                        await fetch('{{ route("ventas.confirmar-emision-hasar", $venta->id) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}'
                            },
                            body: JSON.stringify({
                                numero_comprobante: nroOficial,
                                punto_venta: pvDetectado
                            })
                        });
                    } catch (_) {}
                    alert('✅ Comprobante emitido exitosamente en la Hasar 2G. Comprobante Oficial N° ' + (nroOficial || ''));
                    window.location.reload();
                } else if (errorFiscalMsg) {
                    alert('⚠️ La Impresora Fiscal Hasar devolvió un error:\n\n' + errorFiscalMsg);
                } else {
                    alert('⚠️ No se pudo comunicar con el Monitor de Impresión Hasar (127.0.0.1:8585).\n\nVerifique que LaMarina-PrintMonitor.exe esté abierto en esta PC.');
                }
            } catch (e) {
                alert('Error: ' + e.message);
            }
        }
    }">
        
        <!-- Header con Acciones (2 filas limpias: Título/Badges + Barra de Acciones) -->
        <div class="bg-white dark:bg-slate-800/90 border border-slate-200 dark:border-slate-700 rounded-xl p-3.5 shadow-sm space-y-3">
            <!-- Fila 1: Volver + Título + Badges de Estado/Fiscal en una línea limpia -->
            <div class="flex flex-wrap items-start justify-between gap-2.5">
                <div class="flex items-start gap-3 min-w-0">
                    <a href="{{ route('ventas.index') }}" title="Volver a Comprobantes"
                       class="mt-0.5 bg-slate-50 dark:bg-slate-900 p-2 rounded-lg border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-slate-700 transition shrink-0">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                    </a>
                    <div class="min-w-0 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-lg sm:text-xl font-black text-slate-900 dark:text-white uppercase tracking-tight whitespace-nowrap">
                                {{ $venta->tipo_comprobante_nombre }} <span class="font-mono">#{{ $venta->comprobante }}</span>
                            </h1>

                            @if($venta->estado === 'completada')
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-300 dark:bg-emerald-950 dark:text-emerald-300">
                                    ✓ Completada
                                </span>
                            @elseif($venta->estado === 'remito')
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-950 dark:text-amber-300" title="Mercadería entregada sin comprobante fiscal. Debe facturarse posteriormente.">
                                    Remito Pendiente
                                </span>
                            @elseif($venta->estado === 'presupuesto')
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-purple-100 text-purple-800 border border-purple-300 dark:bg-purple-950 dark:text-purple-300" title="Cotización previa. No afecta stock ni es fiscal.">
                                    Presupuesto
                                </span>
                                @if(($resumenPresup['estado_facturacion'] ?? '') === 'completo')
                                    <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 border border-emerald-300 dark:bg-emerald-950 dark:text-emerald-300">
                                        ✓ Facturado Completo
                                    </span>
                                @elseif(($resumenPresup['estado_facturacion'] ?? '') === 'parcial')
                                    <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-950 dark:text-amber-300">
                                        ◐ Facturado Parcial
                                    </span>
                                @else
                                    <span class="inline-flex items-center whitespace-nowrap text-[10px] font-bold uppercase px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 border border-slate-300 dark:bg-slate-900 dark:text-slate-300">
                                        ⏳ Pendiente de Facturar
                                    </span>
                                @endif
                            @else
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 border border-rose-300 dark:bg-rose-950 dark:text-rose-300">
                                    Anulada
                                </span>
                            @endif

                            @if($venta->esExentoIva())
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-bold uppercase px-2 py-0.5 rounded-md bg-teal-100 text-teal-800 border border-teal-300 dark:bg-teal-950 dark:text-teal-300" title="Operación Exenta por Ley 19.640">
                                    🌴 Exento Ley 19.640
                                </span>
                            @endif

                            @if($venta->cae)
                                <span class="inline-flex items-center whitespace-nowrap text-[10px] font-mono font-bold uppercase px-2 py-0.5 rounded-md bg-sky-100 text-sky-800 border border-sky-300 dark:bg-sky-950 dark:text-sky-300">
                                    CAE: {{ $venta->cae }} • Vto: {{ $venta->cae_vencimiento?->format('d/m/Y') }}
                                </span>
                            @elseif($venta->tipo_emision === 'fiscal_hasar')
                                @if(!empty($venta->datos_fiscales['pendiente_hasar']))
                                    <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-rose-100 text-rose-800 border border-rose-300 dark:bg-rose-950 dark:text-rose-300 animate-pulse">
                                        ⏳ Pendiente Emitir en Hasar
                                    </span>
                                @else
                                    <span class="inline-flex items-center whitespace-nowrap text-[10px] font-black uppercase px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 border border-amber-300 dark:bg-amber-950 dark:text-amber-300">
                                        🖨️ Hasar 2G
                                    </span>
                                @endif
                            @endif
                        </div>

                        <p class="text-xs text-slate-500 dark:text-slate-400">
                            Emitida el {{ $venta->fecha ? $venta->fecha->format('d/m/Y \a \l\a\s H:i') : '-' }} hs • Terminal: <strong class="text-slate-700 dark:text-slate-300">{{ $venta->sucursal?->nombre }}</strong>
                        </p>
                    </div>
                </div>
            </div>

            <!-- Fila 2: Barra de Acciones -->
            <div class="flex flex-wrap items-center gap-2 pt-2.5 border-t border-slate-100 dark:border-slate-700/80">
                @if($venta->credito)
                    <a href="{{ route('creditos.pagare', $venta->credito->id) }}" data-app-modal="📋 Pagaré Crédito #{{ $venta->credito->full_identificador }}"
                       class="bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap">
                        <span>📋 Pagaré de Crédito</span>
                    </a>
                @endif

                @if($venta->isPresupuesto() && $venta->estado !== 'anulada' && ($resumenPresup['tiene_pendientes'] ?? false))
                    <button type="button" @click="facturarPresupuestoSeleccionados()"
                            class="bg-purple-600 hover:bg-purple-700 text-white font-black text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer">
                        <span>🧾 Facturar Seleccionados (<span x-text="presupCantidadSeleccionada"></span>)</span>
                    </button>
                    <a href="{{ route('ventas.create', ['presupuesto_id' => $venta->id]) }}"
                       class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap"
                       title="Cargar todos los ítems pendientes en el POS con los precios del presupuesto">
                        <span>🛒 Facturar Todo Pendiente</span>
                    </a>
                @endif

                @if($venta->isRemito() && $venta->estado === 'remito')
                    <button type="button" @click="modalFacturarRemito = true"
                            class="bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer">
                        <span>🧾 Facturar Remito</span>
                    </button>
                @endif

                <a href="{{ route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'a5']) }}" data-app-modal="📄 Comprobante #{{ $venta->comprobante }} (Media A4)"
                   class="bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap"
                   title="Imprimir Factura en Media Hoja A4 (210×148 mm — Solo Original)">
                    <span>📄 Imprimir Media A4</span>
                </a>

                <a href="{{ route('ventas.imprimir', ['venta' => $venta->id, 'formato' => 'ticket']) }}" data-app-modal="🖨️ Ticket #{{ $venta->comprobante }} (80mm)"
                   class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap">
                    <span>🖨️ Ticket (80mm)</span>
                </a>

                <button type="button" @click="modalEnviarEmail = true"
                        class="bg-blue-600 hover:bg-blue-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer">
                    <span>📧 Enviar por Mail</span>
                </button>

                @if($puedeReasignarArca)
                    <button type="button" @click="modalReasignarArca = true"
                            class="bg-teal-600 hover:bg-teal-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer"
                            title="Cambiar la sucursal / punto de venta y emitir esta factura ante ARCA (WSFE)">
                        <span>🏛️ Cambiar Sucursal / Facturar en ARCA</span>
                    </button>
                @endif

                @if($venta->tipo_emision !== 'arca_wsfe' && !$venta->isPresupuesto())
                    <button type="button" @click="enviarAHasar()"
                            class="bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer"
                            title="Mandar impresión física a la controladora fiscal Hasar">
                        <span>🖨️ Mandar a Hasar</span>
                    </button>
                @endif

                @if($venta->estado === 'completada' && !$venta->isNotaCredito() && !$venta->isPresupuesto())
                    <button type="button" @click="abrirModalCambiarPago()"
                            class="bg-slate-700 hover:bg-slate-800 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer">
                        <span>💳 Cambiar Medio de Pago</span>
                    </button>
                @endif

                @if($venta->estado === 'completada' && !$venta->isNotaCredito() && !$venta->isPresupuesto() && $tieneItemsDevolvibles)
                    <button type="button" @click="modalDevolver = true"
                            class="bg-sky-600 hover:bg-sky-700 text-white font-bold text-xs py-1.5 px-3 rounded-lg shadow-sm transition inline-flex items-center gap-1.5 uppercase whitespace-nowrap cursor-pointer">
                        <span>🔄 Cambio / Devolución (NC)</span>
                    </button>
                @endif

                @if($venta->estado === 'completada' || $venta->estado === 'remito' || $venta->estado === 'presupuesto')
                    <button type="button" @click="modalAnular = true"
                            class="sm:ml-auto bg-rose-50 dark:bg-rose-950/60 hover:bg-rose-100 text-rose-700 dark:text-rose-300 border border-rose-300 dark:border-rose-800 font-bold text-xs py-1.5 px-3 rounded-lg transition inline-flex items-center gap-1 uppercase whitespace-nowrap cursor-pointer">
                        <span>🚫 Anular</span>
                    </button>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 dark:bg-emerald-950/60 border-l-4 border-emerald-500 rounded-r-lg text-emerald-800 dark:text-emerald-200 text-xs font-bold shadow-xs">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="p-3 bg-rose-50 dark:bg-rose-950/60 border-l-4 border-rose-500 rounded-r-lg text-rose-800 dark:text-rose-200 text-xs font-bold shadow-xs">
                {{ session('error') }}
            </div>
        @endif

        @if(session('pagare_nuevo_url'))
            <div class="p-3.5 bg-amber-50 dark:bg-amber-950/50 border border-amber-300 dark:border-amber-700 rounded-xl flex flex-wrap items-center justify-between gap-3 shadow-sm">
                <div class="text-xs text-amber-900 dark:text-amber-100">
                    <span class="font-black uppercase block">✓ Crédito Personal #{{ session('pagare_nuevo_codigo') }} generado por cambio de medio de pago</span>
                    <span>La factura fiscal no se modificó. Imprimí el Pagaré para que firme el cliente.</span>
                </div>
                <a href="{{ session('pagare_nuevo_url') }}" data-app-modal="📋 Imprimir Pagaré de Crédito"
                   class="px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-black text-xs uppercase shadow-sm transition">
                    🖨️ Imprimir Pagaré de Crédito
                </a>
            </div>
        @endif

        @if(session('nc_generada_id'))
            <div class="p-3.5 bg-sky-50 dark:bg-sky-950/50 border border-sky-300 dark:border-sky-700 rounded-xl flex flex-wrap items-center justify-between gap-3 shadow-sm">
                <div class="text-xs text-sky-900 dark:text-sky-100">
                    <span class="font-black uppercase block">✓ Nota de Crédito {{ session('nc_generada_comprobante') }} emitida</span>
                    @if((float) session('nc_monto_acreditado') > 0)
                        <span>Se acreditaron <strong class="font-mono">$ {{ number_format((float) session('nc_monto_acreditado'), 2, ',', '.') }}</strong> en el Saldo a Favor del cliente. Ya podés usar ese saldo como parte de pago en el facturador.</span>
                    @else
                        <span>El stock devuelto ya fue reingresado en la sucursal.</span>
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('ventas.imprimir', ['venta' => session('nc_generada_id'), 'formato' => 'a4']) }}" data-app-modal="🖨️ Imprimir Nota de Crédito"
                       class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs uppercase shadow-sm transition">
                        🖨️ Imprimir Nota de Crédito
                    </a>
                    <a href="{{ session('nc_cliente_id') ? route('ventas.create', ['id_cliente' => session('nc_cliente_id')]) : route('ventas.create') }}"
                       class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs uppercase shadow-sm transition">
                        🛒 Ir al POS a Facturar el Cambio
                    </a>
                </div>
            </div>
        @endif

        @if(($venta->datos_fiscales['es_cambio_directo'] ?? false) && (!empty($venta->datos_fiscales['cambio_nc_vinculada_id']) || !empty($venta->datos_fiscales['cambio_venta_vinculada_id'])))
            @php
                $dfCambio = $venta->datos_fiscales ?? [];
                $vincId = $dfCambio['cambio_nc_vinculada_id'] ?? $dfCambio['cambio_venta_vinculada_id'] ?? null;
                $vincComp = $dfCambio['cambio_nc_vinculada_comprobante'] ?? $dfCambio['cambio_venta_vinculada_comprobante'] ?? ('#' . $vincId);
                $vincEsNc = !empty($dfCambio['cambio_nc_vinculada_id']);
            @endphp
            <div class="p-3.5 bg-teal-50 dark:bg-teal-950/40 border border-teal-300 dark:border-teal-800 rounded-xl flex flex-wrap items-center justify-between gap-3 shadow-sm">
                <div class="text-xs text-teal-950 dark:text-teal-100 space-y-0.5">
                    <span class="font-black uppercase block">
                        🔄 Operación de Cambio / Devolución — {{ $venta->isNotaCredito() ? 'Nota de Crédito (Mercadería devuelta)' : 'Nueva Venta (Mercadería que lleva)' }}
                    </span>
                    <div class="text-[11px] text-teal-800 dark:text-teal-300 flex flex-wrap items-center gap-x-3 gap-y-0.5">
                        <span>Devuelto: <strong class="font-mono">$ {{ number_format((float) ($dfCambio['total_devuelve'] ?? 0), 2, ',', '.') }}</strong></span>
                        <span>• Llevado: <strong class="font-mono">$ {{ number_format((float) ($dfCambio['total_lleva'] ?? 0), 2, ',', '.') }}</strong></span>
                        <span>• {{ $vincEsNc ? 'Nota de Crédito vinculada:' : 'Nueva Venta vinculada:' }} <strong class="font-mono">{{ $vincComp }}</strong></span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('ventas.show', $vincId) }}"
                       class="px-3 py-1.5 rounded-lg bg-teal-600 hover:bg-teal-700 text-white font-black text-xs uppercase shadow-sm transition">
                        {{ $vincEsNc ? '📄 Ver Nota de Crédito (' . $vincComp . ')' : '🛒 Ver Nueva Venta (' . $vincComp . ')' }}
                    </a>
                    <a href="{{ route('ventas.imprimir', ['venta' => $vincId, 'formato' => 'a5']) }}" data-app-modal="🖨️ Imprimir Comprobante Vinculado"
                       class="px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 hover:bg-teal-100 text-teal-800 dark:text-teal-200 border border-teal-300 dark:border-teal-700 font-bold text-xs uppercase transition">
                        🖨️ Imprimir
                    </a>
                </div>
            </div>
        @endif

        @if($venta->medio_pago === 'cuenta_corriente' && $venta->estado === 'completada' && $venta->id_cliente)
            <div class="p-3.5 bg-violet-50 dark:bg-violet-950/40 border border-violet-300 dark:border-violet-700 rounded-xl flex flex-wrap items-center justify-between gap-3 shadow-sm">
                <div class="text-xs text-violet-950 dark:text-violet-100 space-y-0.5">
                    <span class="font-black uppercase block">📒 Operación cargada en Cuenta Corriente (Facturada — Pendiente de Pago)</span>
                    <span class="text-[11px] text-violet-800 dark:text-violet-300">
                        Este comprobante ya fue facturado y sumado al saldo de Cuenta Corriente de <strong class="uppercase">{{ $venta->cliente?->nombre }}</strong>. El cliente puede pagarlo total o parcialmente cuando decida con Efectivo, Tarjeta, Transferencia, Dinero en Cuenta o Crédito Personal.
                    </span>
                </div>
                <a href="{{ route('clientes.estado-cuenta', $venta->id_cliente) }}"
                   class="px-3.5 py-1.5 rounded-lg bg-violet-600 hover:bg-violet-700 text-white font-black text-xs uppercase shadow-sm transition whitespace-nowrap">
                    💵 Ir a Pagar / Cobrar Cta. Cte. →
                </a>
            </div>
        @endif

        @if($presupuestoOrigen)
            <div class="p-3 bg-purple-50 dark:bg-purple-950/40 border border-purple-300 dark:border-purple-700 rounded-xl flex flex-wrap items-center justify-between gap-2 text-xs shadow-xs">
                <div class="text-purple-900 dark:text-purple-100">
                    <span class="font-black uppercase">📋 Facturada desde Presupuesto #{{ $presupuestoOrigen['comprobante'] ?? '' }}</span>
                    @if(!empty($presupuestoOrigen['fecha']))
                        <span class="text-purple-700 dark:text-purple-300 ml-1">(emitido el {{ $presupuestoOrigen['fecha'] }})</span>
                    @endif
                </div>
                @if(!empty($presupuestoOrigen['id']))
                    <a href="{{ route('ventas.show', $presupuestoOrigen['id']) }}"
                       class="px-3 py-1 rounded-lg bg-purple-600 hover:bg-purple-700 text-white font-bold text-[11px] uppercase transition">
                        Ver Presupuesto Origen →
                    </a>
                @endif
            </div>
        @endif

        @if($venta->isPresupuesto() && count($resumenPresup['facturas'] ?? []) > 0)
            <div class="bg-purple-50 dark:bg-purple-950/30 border border-purple-200 dark:border-purple-800 rounded-xl p-3 space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-[11px] font-black uppercase text-purple-800 dark:text-purple-300 tracking-wide">
                        🧾 Facturas emitidas desde este presupuesto ({{ count($resumenPresup['facturas']) }})
                    </span>
                    <span class="text-[11px] font-bold text-purple-700 dark:text-purple-300">
                        Facturadas {{ number_format($resumenPresup['total_unidades_facturadas'], 2, ',', '.') }} de {{ number_format($resumenPresup['total_unidades_presupuestadas'], 2, ',', '.') }} unidades
                    </span>
                </div>
                <div class="space-y-1.5">
                    @foreach($resumenPresup['facturas'] as $fp)
                        <div class="bg-white dark:bg-slate-800 border border-purple-200 dark:border-purple-800 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="space-y-0.5">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('ventas.show', $fp['venta_id']) }}" class="font-mono font-black text-indigo-600 dark:text-indigo-400 hover:underline">
                                        {{ $fp['comprobante'] }}
                                    </a>
                                    @if(!empty($fp['cae']))
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-mono font-bold">CAE: {{ $fp['cae'] }}</span>
                                    @endif
                                    <span class="text-[10px] text-slate-500">{{ $fp['fecha'] ?? '' }}</span>
                                </div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">
                                    {{ collect($fp['items'] ?? [])->map(fn($x) => ($x['cantidad'] ?? 1) . '× ' . ($x['descripcion'] ?? ''))->implode(' • ') }}
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-black text-emerald-700 dark:text-emerald-400">$ {{ number_format((float) ($fp['total'] ?? 0), 2, ',', '.') }}</span>
                                <a href="{{ route('ventas.imprimir', ['venta' => $fp['venta_id'], 'formato' => 'a5']) }}" data-app-modal="🖨️ Imprimir Comprobante (1/2 A4)"
                                   class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[10px] font-bold">
                                    🖨️ 1/2 A4
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if(count($devolucionesPrevias) > 0)
            <div class="bg-sky-50 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800 rounded-xl p-3 space-y-2">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-black uppercase text-sky-800 dark:text-sky-300 tracking-wide">
                        🔄 Notas de Crédito / Devoluciones registradas sobre esta factura ({{ count($devolucionesPrevias) }})
                    </span>
                </div>
                <div class="space-y-1.5">
                    @foreach($devolucionesPrevias as $dev)
                        <div class="bg-white dark:bg-slate-800 border border-sky-200 dark:border-sky-800 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="space-y-0.5">
                                <div class="flex items-center gap-2">
                                    <a href="{{ route('ventas.show', $dev['nc_id']) }}" class="font-mono font-black text-indigo-600 dark:text-indigo-400 hover:underline">
                                        {{ $dev['nc_comprobante'] }}
                                    </a>
                                    @if(!empty($dev['cae']))
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-mono font-bold">CAE: {{ $dev['cae'] }}</span>
                                    @endif
                                    <span class="text-[10px] text-slate-500">{{ $dev['fecha'] ?? '' }}</span>
                                </div>
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">
                                    {{ $dev['motivo'] ?? '' }}
                                    @if(($dev['destino'] ?? '') === 'saldo_a_favor')
                                        <span class="ml-1 font-bold text-emerald-700 dark:text-emerald-400">• Acreditado en Saldo a Favor</span>
                                    @elseif(($dev['destino'] ?? '') === 'efectivo')
                                        <span class="ml-1 font-bold text-amber-700 dark:text-amber-400">• Devuelto en Efectivo</span>
                                    @endif
                                </div>
                            </div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-black text-sky-700 dark:text-sky-300">$ {{ number_format((float) ($dev['total'] ?? 0), 2, ',', '.') }}</span>
                                <a href="{{ route('ventas.imprimir', ['venta' => $dev['nc_id'], 'formato' => 'a4']) }}" data-app-modal="🖨️ Imprimir Nota de Crédito (A4)"
                                   class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200 text-[10px] font-bold">
                                    🖨️ A4
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        @if($venta->estado === 'anulada')
            <div class="p-3 bg-rose-50 dark:bg-rose-950/60 border border-rose-300 dark:border-rose-800 rounded-xl text-rose-800 dark:text-rose-200 text-xs">
                <span class="font-black uppercase block mb-1">Comprobante Anulado</span>
                <p>{{ $venta->observaciones }}</p>
            </div>
        @endif

        <!-- Tarjetas de Información Consolidada -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            
            {{-- Tarjeta 1: Cliente --}}
            <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs space-y-2">
                <span class="text-[10px] font-black uppercase text-slate-400 block tracking-wider">Cliente de la Operación</span>
                @if($venta->es_consumidor_final)
                    <div>
                        <span class="text-sm font-black text-slate-800 dark:text-white uppercase block">CONSUMIDOR FINAL</span>
                        <span class="text-xs text-slate-500">Venta anónima de mostrador</span>
                    </div>
                @else
                    <div>
                        <a href="{{ route('clientes.show', $venta->id_cliente) }}" class="text-sm font-black text-indigo-700 dark:text-indigo-400 hover:underline uppercase block" title="Abrir legajo del cliente">
                            {{ $venta->cliente_nombre }} ↗
                        </a>
                        <div class="text-xs text-slate-500 dark:text-slate-400 font-mono mt-0.5 space-y-0.5">
                            <div>DNI: {{ $venta->cliente_documento ?? $venta->cliente?->dni ?? '-' }}</div>
                            @if($venta->cliente?->nro_cuenta)
                                <div>Cuenta Corriente: {{ $venta->cliente->nro_cuenta }}</div>
                            @endif
                        </div>
                        <div class="mt-2.5 pt-2 border-t border-slate-100 dark:border-slate-700 flex flex-wrap items-center gap-1.5">
                            <a href="{{ route('clientes.show', $venta->id_cliente) }}"
                               class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-slate-100 dark:bg-slate-700 hover:bg-slate-200 dark:hover:bg-slate-600 text-slate-700 dark:text-slate-200 text-[10px] font-bold uppercase transition">
                                👤 Legajo
                            </a>
                            <a href="{{ route('clientes.estado-cuenta', $venta->id_cliente) }}"
                               class="inline-flex items-center gap-1 px-2 py-1 rounded-md bg-indigo-50 dark:bg-indigo-950/70 hover:bg-indigo-100 dark:hover:bg-indigo-900/70 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800 text-[10px] font-black uppercase transition">
                                📊 Estado de Cuenta →
                            </a>
                        </div>
                    </div>
                @endif
            </div>

            {{-- Tarjeta 2: Sucursal y Operador --}}
            <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs space-y-2">
                <span class="text-[10px] font-black uppercase text-slate-400 block tracking-wider">Terminal de Emisión</span>
                <div>
                    <span class="text-sm font-black text-slate-800 dark:text-white uppercase block">
                        {{ $venta->sucursal?->nombre }}
                    </span>
                    <p class="text-xs text-slate-500">
                        {{ $venta->sucursal?->direccion }} ({{ $venta->sucursal?->provincia?->nombre ?? 'N/A' }})
                    </p>
                    <div class="text-[11px] text-slate-600 dark:text-slate-400 mt-1 space-y-0.5">
                        <div><strong class="text-slate-700 dark:text-slate-300">Fiscal:</strong> {{ $venta->sucursal?->razon_social }}</div>
                        <div><strong class="text-slate-700 dark:text-slate-300">CUIT:</strong> <span class="font-mono">{{ $venta->sucursal?->cuit }}</span> • {{ $venta->sucursal?->condicion_iva }}</div>
                    </div>
                    <div class="text-[11px] text-slate-600 dark:text-slate-400 font-bold mt-2 pt-1.5 border-t border-slate-100 dark:border-slate-700 flex flex-wrap items-center justify-between gap-1">
                        <span>Cajero: <span class="text-slate-800 dark:text-slate-200">{{ $venta->usuario?->name ?? 'Operador' }}</span></span>
                        @if($venta->id_caja_sesion)
                            <a href="{{ route('cajas.show', $venta->id_caja_sesion) }}"
                               class="text-[10px] font-mono font-bold text-indigo-600 dark:text-indigo-400 hover:underline"
                               title="Ver turno de caja donde se registró este comprobante">
                                💵 Caja #{{ $venta->id_caja_sesion }} ↗
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Tarjeta 3: Resumen Financiero --}}
            <div class="bg-white dark:bg-slate-800 p-4 rounded-xl border border-slate-200 dark:border-slate-700 shadow-xs space-y-2">
                <span class="text-[10px] font-black uppercase text-slate-400 block tracking-wider">Forma de Pago & Totales</span>
                <div>
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-xs font-bold text-slate-600 dark:text-slate-400">Medio:</span>
                        @if(in_array($venta->medio_pago, ['credito_personal', 'cuenta_corriente', 'saldo_a_favor'], true) && $venta->id_cliente)
                            <a href="{{ route('clientes.estado-cuenta', $venta->id_cliente) }}"
                               title="Ir al Estado de Cuenta del cliente"
                               class="font-black text-xs uppercase px-2 py-0.5 rounded transition {{ $venta->medio_pago === 'credito_personal' ? 'bg-indigo-100 hover:bg-indigo-200 dark:bg-indigo-900/70 text-indigo-800 dark:text-indigo-200 border border-indigo-300 dark:border-indigo-700' : ($venta->medio_pago === 'cuenta_corriente' ? 'bg-violet-100 hover:bg-violet-200 dark:bg-violet-900/70 text-violet-800 dark:text-violet-200 border border-violet-300 dark:border-violet-700' : 'bg-emerald-100 hover:bg-emerald-200 dark:bg-emerald-900/70 text-emerald-800 dark:text-emerald-200 border border-emerald-300 dark:border-emerald-700') }}">
                                {{ $venta->medio_pago_formateado }} ↗
                            </a>
                        @else
                            <span class="font-black text-xs uppercase px-2 py-0.5 rounded {{ $venta->medio_pago === 'credito_personal' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' }}">
                                {{ $venta->medio_pago_formateado }}
                            </span>
                        @endif
                    </div>

                    <div class="flex items-center justify-between text-xs mt-1">
                        <span class="text-slate-500">Subtotal:</span>
                        <span class="font-mono tabular-nums text-slate-700 dark:text-slate-300">$ {{ number_format((float)$venta->subtotal, 2, ',', '.') }}</span>
                    </div>

                    @if((float)$venta->descuento > 0)
                        <div class="flex items-center justify-between text-xs text-emerald-600 dark:text-emerald-400 font-bold">
                            <span>Descuento / Bonificación:</span>
                            <span class="font-mono tabular-nums">-$ {{ number_format((float)$venta->descuento, 2, ',', '.') }}</span>
                        </div>
                    @endif

                    @if($venta->esExentoIva())
                        <div class="flex items-center justify-between text-xs text-teal-700 dark:text-teal-400">
                            <span>Tratamiento Fiscal:</span>
                            <span class="font-bold">Exento de IVA (Ley 19.640)</span>
                        </div>
                    @elseif($venta->isFacturaA())
                        <div class="flex items-center justify-between text-xs text-slate-600 dark:text-slate-400">
                            <span>Neto Gravado:</span>
                            <span class="font-mono tabular-nums font-bold">$ {{ number_format($venta->netoGravado(), 2, ',', '.') }}</span>
                        </div>
                        <div class="flex items-center justify-between text-xs text-indigo-700 dark:text-indigo-400">
                            <span>IVA Liquidado (21%):</span>
                            <span class="font-mono tabular-nums font-bold">$ {{ number_format($venta->ivaLiquidado(), 2, ',', '.') }}</span>
                        </div>
                    @endif

                    <div class="flex items-center justify-between text-base font-black pt-1.5 border-t border-slate-200 dark:border-slate-700 mt-1">
                        <span class="text-slate-900 dark:text-white uppercase">Total Facturado:</span>
                        <span class="font-mono tabular-nums text-emerald-700 dark:text-emerald-400 text-lg">
                            $ {{ number_format((float)$venta->total, 2, ',', '.') }}
                        </span>
                    </div>
                    @if((float)$venta->recargo > 0)
                        <div class="flex items-center justify-between text-[11px] text-indigo-700 dark:text-indigo-300 pt-1">
                            <span>Interés Financiación (Pagaré / no facturado):</span>
                            <span class="font-mono tabular-nums font-bold">$ {{ number_format((float)$venta->recargo, 2, ',', '.') }}</span>
                        </div>
                    @endif
                </div>
            </div>

        </div>

        {{-- Tarjeta de Crédito Personal Asociado (Si aplica) --}}
        @if($venta->credito)
            <div class="bg-indigo-50/70 dark:bg-indigo-950/40 p-4 rounded-xl border border-indigo-200 dark:border-indigo-800 shadow-xs">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-indigo-200 dark:border-indigo-800/80 pb-2.5 mb-3">
                    <div class="flex items-center gap-2">
                        <span class="text-lg">📄</span>
                        <div>
                            <span class="text-xs font-black uppercase text-indigo-950 dark:text-indigo-200 block">
                                Crédito Personal Generado: {{ $venta->credito->full_identificador }}
                            </span>
                            <span class="text-[11px] text-indigo-700 dark:text-indigo-400">
                                Liquidado en {{ $venta->cuotas_credito }} cuota(s) de ${{ number_format((float)$venta->valor_cuota_credito, 2, ',', '.') }} • Lote #{{ $venta->credito->presentacion?->numero ?? '-' }}
                            </span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        @if($venta->id_cliente)
                            <a href="{{ route('clientes.estado-cuenta', $venta->id_cliente) }}" class="inline-flex items-center px-3 py-1 bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs rounded-lg transition uppercase">
                                📊 Estado de Cuenta →
                            </a>
                        @endif
                        <a href="{{ route('creditos.pagare', $venta->credito->id) }}" data-app-modal="📋 Pagaré Crédito #{{ $venta->credito->full_identificador }}" class="inline-flex items-center px-3 py-1 bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs rounded-lg transition uppercase">
                            Imprimir Pagaré 📋
                        </a>
                        <a href="{{ route('creditos.show', $venta->credito->id) }}" class="inline-flex items-center px-3 py-1 bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs rounded-lg transition uppercase">
                            Ver Ficha del Crédito →
                        </a>
                    </div>
                </div>

                {{-- Tabla de Cuotas --}}
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead>
                            <tr class="text-[10px] uppercase font-bold text-slate-500 border-b border-indigo-200 dark:border-indigo-800">
                                <th class="py-1 px-2">Cuota</th>
                                <th class="py-1 px-2 text-right">Valor Base</th>
                                <th class="py-1 px-2 text-right">Intereses</th>
                                <th class="py-1 px-2 text-right">Cobrado (Entregó)</th>
                                <th class="py-1 px-2 text-right">Saldo Actual</th>
                                <th class="py-1 px-2 text-center">Estado</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-indigo-100 dark:divide-indigo-900/60 font-mono">
                            @foreach($venta->credito->cuotas as $cuota)
                                <tr>
                                    <td class="py-1.5 px-2 font-bold font-sans">Cuota {{ $cuota->num_cuota }} / {{ $venta->credito->cantidad_cuotas }}</td>
                                    <td class="py-1.5 px-2 text-right">$ {{ number_format((float)$cuota->valor_base, 2, ',', '.') }}</td>
                                    <td class="py-1.5 px-2 text-right text-amber-600">$ {{ number_format((float)$cuota->intereses, 2, ',', '.') }}</td>
                                    <td class="py-1.5 px-2 text-right text-emerald-600 font-bold">$ {{ number_format((float)$cuota->entrego, 2, ',', '.') }}</td>
                                    <td class="py-1.5 px-2 text-right font-black {{ (float)$cuota->saldo_actual > 0 ? 'text-slate-900 dark:text-white' : 'text-slate-400' }}">
                                        $ {{ number_format((float)$cuota->saldo_actual, 2, ',', '.') }}
                                    </td>
                                    <td class="py-1.5 px-2 text-center font-sans">
                                        @if((float)$cuota->saldo_actual <= 0)
                                            <span class="text-[10px] font-bold text-emerald-700 bg-emerald-100 px-1.5 py-0.5 rounded">Saldada</span>
                                        @else
                                            <span class="text-[10px] font-bold text-amber-700 bg-amber-100 px-1.5 py-0.5 rounded">Pendiente</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Tabla de Renglones / Artículos Facturados (con selector interactivo si es Presupuesto) -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            @if($venta->isPresupuesto() && $venta->estado !== 'anulada' && ($resumenPresup['tiene_pendientes'] ?? false))
                <div class="p-3 bg-purple-50 dark:bg-purple-950/50 border-b border-purple-200 dark:border-purple-800 flex flex-wrap items-center justify-between gap-2.5">
                    <div>
                        <h3 class="text-xs font-black uppercase text-purple-900 dark:text-purple-200 tracking-wider">
                            📋 Seleccioná qué artículos del presupuesto facturar ({{ $venta->items->count() }})
                        </h3>
                        <p class="text-[11px] text-purple-700 dark:text-purple-300 mt-0.5">
                            Tildá los artículos y ajustá la cantidad a facturar. Se mantendrá exactamente el precio presupuestado
                            @if($presupTieneDescGeneral)
                                (incluyendo el <strong>-{{ number_format($resumenPresup['porcentaje_descuento_general'], 2, ',', '.') }}% de descuento general</strong>).
                            @else
                                (incluyendo los descuentos por artículo).
                            @endif
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button type="button" @click="presupSeleccionarTodos()"
                                class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-800 border border-purple-300 dark:border-purple-700 text-purple-700 dark:text-purple-300 font-bold text-[10px] uppercase hover:bg-purple-100 cursor-pointer">
                            ✓ Todos
                        </button>
                        <button type="button" @click="presupLimpiarTodos()"
                                class="px-2.5 py-1 rounded-lg bg-white dark:bg-slate-800 border border-slate-300 dark:border-slate-600 text-slate-600 dark:text-slate-300 font-bold text-[10px] uppercase hover:bg-slate-100 cursor-pointer">
                            Limpiar
                        </button>
                        <div class="px-3 py-1 rounded-lg bg-white dark:bg-slate-900 border border-purple-300 dark:border-purple-700 text-xs">
                            <span class="text-slate-500 text-[10px] uppercase font-bold mr-1">Selección:</span>
                            <span class="font-mono font-black text-purple-800 dark:text-purple-300" x-text="'$ ' + presupTotalSeleccionado.toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></span>
                        </div>
                        <button type="button" @click="facturarPresupuestoSeleccionados()"
                                :disabled="presupCantidadSeleccionada === 0"
                                :class="presupCantidadSeleccionada === 0 ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-purple-600 hover:bg-purple-700 text-white shadow cursor-pointer'"
                                class="px-3.5 py-1.5 rounded-lg font-black text-xs uppercase transition">
                            🧾 Facturar en POS →
                        </button>
                    </div>
                </div>
            @else
                <div class="p-3 bg-slate-100 dark:bg-slate-900/90 border-b border-slate-200 dark:border-slate-700">
                    <h3 class="text-xs font-black uppercase text-slate-700 dark:text-slate-200 tracking-wider">
                        {{ $venta->isPresupuesto() ? 'Detalle de Artículos Presupuestados' : 'Detalle de Mercaderías / Ítems Facturados' }} ({{ $venta->items->count() }})
                    </h3>
                </div>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900 text-slate-500 dark:text-slate-400 border-b border-slate-200 dark:border-slate-700 text-[10px] uppercase font-bold">
                            @if($venta->isPresupuesto() && $venta->estado !== 'anulada')
                                <th class="py-2.5 px-2.5 text-center w-10">Fact.</th>
                            @else
                                <th class="py-2.5 px-3 w-12">#</th>
                            @endif
                            <th class="py-2.5 px-3">Código</th>
                            <th class="py-2.5 px-3">Descripción</th>
                            <th class="py-2.5 px-3 text-center">{{ $venta->isPresupuesto() ? 'Cant. / A Facturar' : 'Cantidad' }}</th>
                            <th class="py-2.5 px-3 text-right">{{ $presupTieneDescGeneral ? 'P. Lista / Neto Presup.' : 'P. Unitario' }}</th>
                            <th class="py-2.5 px-3 text-center">Desc / Promo</th>
                            <th class="py-2.5 px-3 text-right">Subtotal</th>
                            <th class="py-2.5 px-3 text-center">{{ $venta->isPresupuesto() ? 'Estado' : 'Stock' }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @foreach($venta->items as $idx => $it)
                            @php
                                $yaFactIt = $venta->isPresupuesto() ? (float) ($resumenPresup['cant_facturada_por_item'][$it->id] ?? 0.0) : 0.0;
                                $pendIt = $venta->isPresupuesto() ? max(0.0, round((float) $it->cantidad - $yaFactIt, 2)) : 0.0;
                                $precioNetoIt = $venta->isPresupuesto() ? $venta->precioNetoPresupuestadoItem($it) : (float) $it->precio_unitario;
                            @endphp
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-slate-700/30 transition"
                                @if($venta->isPresupuesto() && $venta->estado !== 'anulada')
                                    :class="presupItems[{{ $idx }}] && presupItems[{{ $idx }}].seleccionado ? 'bg-purple-50/40 dark:bg-purple-950/20' : ''"
                                @endif>
                                @if($venta->isPresupuesto() && $venta->estado !== 'anulada')
                                    <td class="py-2 px-2.5 text-center">
                                        @if($pendIt > 0.001)
                                            <input type="checkbox"
                                                   :checked="presupItems[{{ $idx }}].seleccionado"
                                                   @change="presupToggle(presupItems[{{ $idx }}])"
                                                   class="rounded border-purple-400 text-purple-600 focus:ring-purple-500 cursor-pointer">
                                        @else
                                            <span class="text-emerald-600 font-black text-xs" title="Ya facturado en su totalidad">✓</span>
                                        @endif
                                    </td>
                                @else
                                    <td class="py-2 px-3 font-mono text-slate-400 text-[10px]">{{ $idx + 1 }}</td>
                                @endif
                                <td class="py-2 px-3 font-mono text-slate-600 dark:text-slate-300 font-bold">
                                    @if($it->producto)
                                        <a href="{{ route('productos.show', $it->producto->id) }}"
                                           class="text-indigo-700 dark:text-indigo-400 hover:underline"
                                           title="Abrir ficha del producto">
                                            {{ $it->codigo_producto ?? $it->producto->codigo ?? '-' }}
                                        </a>
                                    @else
                                        {{ $it->codigo_producto ?? '-' }}
                                    @endif
                                </td>
                                <td class="py-2 px-3">
                                    @if($it->producto)
                                        <a href="{{ route('productos.show', $it->producto->id) }}"
                                           class="font-bold text-slate-900 dark:text-white hover:text-indigo-700 dark:hover:text-indigo-400 hover:underline block"
                                           title="Ver ficha y stock del producto">
                                            {{ $it->descripcion }} ↗
                                        </a>
                                        <a href="{{ route('productos.show', $it->producto->id) }}" class="text-[10px] text-indigo-600 dark:text-indigo-400 hover:underline">
                                            📦 Ver Producto / Stock →
                                        </a>
                                    @else
                                        <span class="font-bold text-slate-900 dark:text-white block">{{ $it->descripcion }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center font-mono font-bold text-slate-900 dark:text-white">
                                    @if($venta->isPresupuesto() && $venta->estado !== 'anulada' && $pendIt > 0.001)
                                        <div class="inline-flex flex-col items-center gap-0.5">
                                            <div class="inline-flex items-center gap-1">
                                                <input type="number" step="1" min="0" max="{{ $pendIt }}" lang="en-US"
                                                       x-model.number="presupItems[{{ $idx }}].cantidad"
                                                       @input="presupNormalizarCantidad(presupItems[{{ $idx }}])"
                                                       class="w-16 text-center text-xs font-mono font-black py-0.5 px-1 rounded border border-purple-300 dark:border-purple-700 bg-white dark:bg-slate-900 text-purple-900 dark:text-purple-100">
                                                <span class="text-[10px] text-slate-400">/ {{ number_format($pendIt, 2, ',', '.') }}</span>
                                            </div>
                                            @if($yaFactIt > 0)
                                                <span class="text-[9px] font-sans font-bold text-emerald-700 dark:text-emerald-400">
                                                    Ya facturado: {{ number_format($yaFactIt, 2, ',', '.') }} de {{ number_format((float)$it->cantidad, 2, ',', '.') }}
                                                </span>
                                            @endif
                                        </div>
                                    @else
                                        {{ number_format((float)$it->cantidad, 2, ',', '.') }}
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right font-mono text-slate-700 dark:text-slate-300">
                                    <div>$ {{ number_format((float)$it->precio_unitario, 2, ',', '.') }}</div>
                                    @if($presupTieneDescGeneral)
                                        <div class="text-[10px] font-black text-purple-700 dark:text-purple-300" title="Precio unitario neto incluyendo descuento individual y descuento general del presupuesto">
                                            Neto: $ {{ number_format($precioNetoIt, 2, ',', '.') }}
                                        </div>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if((float)$it->descuento > 0 || (float)$it->descuento_porcentaje > 0)
                                        @if((float)$it->descuento_porcentaje >= 100 || (float)$it->subtotal <= 0)
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300 border border-emerald-300">
                                                🎁 2x1 / 100%
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300 border border-amber-300">
                                                -{{ number_format((float)$it->descuento_porcentaje, 0) }}% (-${{ number_format((float)$it->descuento, 2, ',', '.') }})
                                            </span>
                                        @endif
                                    @else
                                        <span class="text-slate-400 text-[10px]">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-black tabular-nums">
                                    @if((float)$it->subtotal <= 0 && ((float)$it->descuento > 0 || (float)$it->descuento_porcentaje >= 100))
                                        <span class="text-emerald-600 dark:text-emerald-400">$ 0,00</span>
                                        <span class="block text-[10px] text-slate-400 line-through">$ {{ number_format((float)$it->cantidad * (float)$it->precio_unitario, 2, ',', '.') }}</span>
                                    @else
                                        <span class="text-slate-900 dark:text-white">$ {{ number_format((float)$it->subtotal, 2, ',', '.') }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($venta->isPresupuesto())
                                        @if($pendIt <= 0.001)
                                            <span class="inline-flex items-center text-[10px] font-black text-emerald-700 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-300">
                                                ✓ Facturado
                                            </span>
                                        @elseif($yaFactIt > 0)
                                            <span class="inline-flex items-center text-[10px] font-bold text-amber-700 bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 rounded border border-amber-300">
                                                ◐ Parcial
                                            </span>
                                        @else
                                            <span class="inline-flex items-center text-[10px] font-bold text-purple-700 bg-purple-50 dark:bg-purple-950/60 px-2 py-0.5 rounded border border-purple-300">
                                                Pendiente
                                            </span>
                                        @endif
                                    @elseif($it->descuenta_stock)
                                        <span class="inline-flex items-center text-[10px] font-bold text-emerald-700 bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 rounded border border-emerald-300" title="Descontado del stock de la sucursal">
                                            ✓ Descontado
                                        </span>
                                    @else
                                        <span class="inline-flex items-center text-[10px] font-bold text-slate-400 bg-slate-100 dark:bg-slate-800 px-2 py-0.5 rounded">
                                            No controlado
                                        </span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <!-- MODAL ENVIAR FACTURA POR EMAIL (GMAIL) -->
        <div x-show="modalEnviarEmail"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full p-5 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="modalEnviarEmail = false">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <h3 class="text-base font-black text-blue-700 dark:text-blue-300 uppercase flex items-center gap-2">
                        <span>📧 Enviar Factura #{{ $venta->comprobante }}</span>
                    </h3>
                    <button type="button" @click="modalEnviarEmail = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Se adjuntará automáticamente el comprobante en formato <strong>PDF</strong> (Original con QR y CAE de ARCA).
                </p>

                <form action="{{ route('ventas.enviar-email', $venta->id) }}" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Email del destinatario *
                        </label>
                        <input type="email" name="email" x-model="emailDestinoShow" required
                               placeholder="cliente@gmail.com"
                               class="w-full text-xs font-mono py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white focus:ring-blue-500">
                    </div>

                    @if($venta->cliente)
                        <label class="flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" name="guardar_en_cliente" value="1" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                            <span>Guardar/actualizar este email en el legajo de <strong class="uppercase">{{ $venta->cliente->nombre }}</strong></span>
                        </label>
                    @endif

                    <div class="flex items-center justify-between pt-2 border-t border-slate-200 dark:border-slate-700">
                        <a href="{{ route('sistema.correo.index') }}" class="text-[10px] font-bold text-slate-500 hover:text-blue-600 underline">
                            ⚙️ Configurar Gmail
                        </a>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="modalEnviarEmail = false"
                                    class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase cursor-pointer">
                                Cancelar
                            </button>
                            <button type="submit"
                                    class="bg-blue-600 hover:bg-blue-700 text-white font-black text-xs py-2 px-5 rounded-lg shadow uppercase cursor-pointer">
                                🚀 Enviar PDF
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL CAMBIAR MEDIO DE PAGO -->
        @if($venta->estado === 'completada' && !$venta->isNotaCredito() && !$venta->isPresupuesto())
        <div x-show="modalCambiarPago"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-xl w-full p-5 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="modalCambiarPago = false">

                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <div>
                        <h3 class="text-base font-black text-slate-800 dark:text-white uppercase flex items-center gap-2">
                            <span>💳 Cambiar Medio de Pago — Factura #{{ $venta->comprobante }}</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Medio actual: <strong class="uppercase text-slate-700 dark:text-slate-200">{{ $venta->medio_pago_formateado }}</strong> • Total facturado: <strong class="font-mono">$ {{ number_format((float) $venta->total, 2, ',', '.') }}</strong> (el comprobante ARCA no cambia).
                        </p>
                    </div>
                    <button type="button" @click="modalCambiarPago = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                @if($creditoTienePagos)
                    <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/50 border border-rose-300 dark:border-rose-800 text-rose-800 dark:text-rose-200 text-xs font-bold">
                        🚫 Esta venta tiene un Crédito Personal (#{{ $venta->credito?->full_identificador }}) que ya registra cuotas cobradas. Debe anular primero los recibos/pagos antes de cambiar el medio de pago.
                    </div>
                @endif

                @if($cajaCerrada)
                    <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-800 text-amber-900 dark:text-amber-200 text-[11px] font-semibold">
                        ⚠️ Atención: La sesión de Caja (#{{ $venta->id_caja_sesion }}) de esta venta ya fue cerrada. Si el cambio involucra Efectivo, recordá registrar el ajuste manual correspondiente en la caja del día si corresponde.
                    </div>
                @endif

                <form action="{{ route('ventas.cambiar-medio-pago', $venta->id) }}" method="POST" class="space-y-3.5">
                    @csrf

                    <!-- Selector de Nuevo Medio de Pago -->
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            1. Nuevo Medio de Pago:
                        </label>
                        <select name="medio_pago" x-model="cpMedio"
                                @change="if ((cpEsCredito || cpEsSaldoFavor || cpEsCtaCte) && cpClienteId) { cargarInfoCreditoCambio(cpClienteId); }"
                                class="w-full text-xs font-bold py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                            @foreach($mediosPago ?? [] as $mp)
                                <option value="{{ $mp->codigo }}">{{ ($mp->icono ?: '💳') . ' ' . $mp->nombre }}</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- Aviso si da de baja un Crédito Personal existente -->
                    <div x-show="cpTeniasCredito && !cpEsCredito && !cpCreditoTienePagos"
                         class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-300 dark:border-amber-700 text-amber-900 dark:text-amber-200 text-xs">
                        <strong>⚠ Baja automática de crédito:</strong> Al cambiar de Crédito Personal a otro medio, se dará de baja el Crédito <strong>#{{ $venta->credito?->full_identificador }}</strong> y sus cuotas pendientes, dejando registro en el legajo del cliente.
                    </div>

                    <!-- Bloque Cliente (cuando pasa a Crédito Personal, Cuenta Corriente o Saldo a Favor) -->
                    <div x-show="cpEsCredito || cpEsSaldoFavor || cpEsCtaCte" class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 space-y-2">
                        <input type="hidden" name="id_cliente" :value="cpClienteId || ''">
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200">
                            2. Cliente de la cuenta:
                        </label>

                        <div x-show="cpClienteId" class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-white dark:bg-slate-800 border border-indigo-300 dark:border-indigo-700 text-xs">
                            <div>
                                <span class="font-black text-slate-900 dark:text-white uppercase block" x-text="cpClienteNombre"></span>
                                <span x-show="cpClienteSaldoFavor > 0" class="text-[10px] font-mono font-bold text-emerald-700 dark:text-emerald-400"
                                      x-text="'💰 Saldo a Favor disponible: $ ' + Number(cpClienteSaldoFavor).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></span>
                            </div>
                            <button type="button" @click="cpClienteId = null; cpClienteNombre = ''; cpInfoCredito = null; cpClienteSaldoFavor = 0;"
                                    class="text-[10px] font-bold text-slate-500 hover:text-rose-600 cursor-pointer">
                                Cambiar
                            </button>
                        </div>

                        <div x-show="!cpClienteId" class="relative">
                            <input type="text" x-model="cpClienteQuery" @input.debounce.250ms="buscarClienteCambioPago()"
                                   placeholder="Buscar cliente por DNI, Nombre o N° Cuenta..."
                                   class="w-full text-xs py-1.5 px-2.5 rounded-lg border-indigo-400 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                            <div x-show="cpClienteSugerencias.length > 0"
                                 class="absolute left-0 right-0 top-full mt-1 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg shadow-xl z-50 max-h-44 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                <template x-for="cl in cpClienteSugerencias" :key="'cpcl-' + cl.id">
                                    <button type="button" @click="elegirClienteCambioPago(cl)"
                                            class="w-full text-left px-2.5 py-1.5 hover:bg-indigo-50 dark:hover:bg-slate-800 text-xs flex items-center justify-between cursor-pointer">
                                        <div>
                                            <span class="font-bold uppercase text-slate-800 dark:text-white block" x-text="cl.nombre"></span>
                                            <span class="font-mono text-[10px] text-slate-500" x-text="'DNI: ' + (cl.dni || '-') + ' • Máx ' + (cl.max_cuotas || 4) + 'c'"></span>
                                        </div>
                                        <span class="text-[10px] font-bold px-1.5 py-0.5 rounded"
                                              :class="cl.habilitado ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800'"
                                              x-text="cl.habilitado ? 'Habilitado' : 'Revisar'"></span>
                                    </button>
                                </template>
                            </div>
                        </div>

                        <!-- Aviso informativo si pasa a Cuenta Corriente -->
                        <div x-show="cpEsCtaCte && cpClienteId"
                             class="p-2 rounded-lg bg-violet-50 dark:bg-violet-950/40 border border-violet-300 dark:border-violet-700 text-violet-900 dark:text-violet-200 text-[11px]">
                            📒 El importe de esta factura ($ {{ number_format((float) $venta->total, 2, ',', '.') }}) quedará cargado como saldo pendiente en la <strong>Cuenta Corriente</strong> del cliente, sin cuotas ni pagaré, para ser cobrado luego con cualquier medio de pago.
                        </div>

                        <!-- Aviso si Saldo a Favor no alcanza -->
                        <div x-show="cpEsSaldoFavor && cpClienteId && cpTotalVenta > (cpClienteSaldoFavor + 0.01)"
                             class="p-2 rounded-lg bg-rose-50 border border-rose-300 text-rose-800 text-[11px] font-bold">
                            ⚠ El Saldo a Favor del cliente ($ <span class="font-mono" x-text="Number(cpClienteSaldoFavor).toLocaleString('es-AR', {minimumFractionDigits: 2})"></span>) no alcanza para cubrir el total de $ {{ number_format((float) $venta->total, 2, ',', '.') }}.
                        </div>
                    </div>

                    <!-- Plan de Cuotas Dinámico (solo si nuevo medio es Crédito Personal) -->
                    <div x-show="cpEsCredito && cpClienteId" class="p-3 rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <span class="font-black text-indigo-950 dark:text-indigo-200 uppercase text-[10px]"
                                  x-text="'3. Plan de Cuotas (Habilitado: 1 a ' + cpMaxCuotas + (cpMaxCuotas === 1 ? ' pago' : ' cuotas') + '):'"></span>
                            <template x-if="cpInfoCredito && cpInfoCredito.estado_crediticio">
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-black uppercase border"
                                      :class="cpInfoCredito.estado_crediticio.habilitado ? 'bg-emerald-100 text-emerald-800 border-emerald-300' : 'bg-rose-100 text-rose-800 border-rose-300'"
                                      x-text="cpInfoCredito.estado_crediticio.habilitado ? ('✓ HABILITADO • Disp: $' + Number(cpInfoCredito.estado_crediticio.limite_disponible).toLocaleString('es-AR', {minimumFractionDigits: 2})) : '⚠ NO HABILITADO'"></span>
                            </template>
                        </div>

                        <input type="hidden" name="cuotas" :value="cpCuotas">
                        <div class="grid gap-1.5"
                             :class="cpCuotasLista.length === 1 ? 'grid-cols-1' : (cpCuotasLista.length === 2 ? 'grid-cols-2' : (cpCuotasLista.length === 3 ? 'grid-cols-3' : 'grid-cols-3 sm:grid-cols-4'))">
                            <template x-for="n in cpCuotasLista" :key="'cp-c-' + n">
                                <button type="button" @click="cpCuotas = n"
                                        :class="cpCuotas === n ? 'bg-indigo-600 text-white font-black shadow-sm' : 'bg-white dark:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 hover:bg-indigo-50'"
                                        class="py-1.5 px-2 rounded-lg text-center transition cursor-pointer">
                                    <span class="text-xs font-bold block" x-text="n + (n === 1 ? ' Pago' : ' Cuotas')"></span>
                                    <span class="text-[10px] font-mono block opacity-90" x-text="'$' + Number(cpValorCuota(n)).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></span>
                                </button>
                            </template>
                        </div>

                        <div class="flex flex-wrap items-center justify-between text-[11px] pt-1 border-t border-indigo-200 dark:border-indigo-800 text-indigo-900 dark:text-indigo-200">
                            <span>
                                Total Pagaré: <strong class="font-mono" x-text="'$ ' + Number(cpTotalPagare(cpCuotas)).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></strong>
                                <span class="text-[10px] text-indigo-600 dark:text-indigo-300" x-text="' (Interés: ' + cpPorcentajeInteres(cpCuotas) + '% — aparte de la factura)'"></span>
                            </span>
                            <span class="text-[10px] font-bold text-amber-700 dark:text-amber-300">Se habilitará impresión de Pagaré</span>
                        </div>

                        <template x-if="cpInfoCredito && cpInfoCredito.estado_crediticio && !cpInfoCredito.estado_crediticio.habilitado">
                            <div class="p-2 rounded-lg bg-rose-50 dark:bg-rose-950/40 border border-rose-300 dark:border-rose-800 space-y-1.5 text-[11px] text-rose-800 dark:text-rose-200">
                                <div class="font-bold" x-text="'Motivo: ' + (cpInfoCredito.estado_crediticio.motivos_bloqueo || []).join(' ')"></div>
                                <label class="flex items-center gap-2 cursor-pointer font-black">
                                    <input type="checkbox" name="autorizado_vendedor" value="1" x-model="cpAutorizadoVendedor" class="rounded border-rose-400 text-rose-600 focus:ring-rose-500">
                                    <span>Autorizar excepcionalmente por vendedor para esta operación</span>
                                </label>
                            </div>
                        </template>
                    </div>

                    <!-- N° Cupón / Referencia (Tarjetas / Transferencia / Cheque) -->
                    <div x-show="cpRequiereCupon">
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            N° Cupón / Referencia Bancaria (Opcional):
                        </label>
                        <input type="text" name="numero_cupon" x-model="cpCupon"
                               placeholder="Ej: Cupón #12345 / Transferencia..."
                               class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <!-- Motivo obligatorio -->
                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Motivo del cambio (Obligatorio):
                        </label>
                        <input type="text" name="motivo" x-model="cpMotivo" required
                               placeholder="Ej: Cliente pidió cambiar de efectivo a crédito personal en 3 cuotas..."
                               class="w-full text-xs py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <button type="button" @click="modalCambiarPago = false"
                                class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                :disabled="!cpPuedeConfirmar"
                                :class="!cpPuedeConfirmar ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-indigo-600 hover:bg-indigo-700 text-white shadow cursor-pointer'"
                                class="font-black text-xs py-2 px-5 rounded-lg uppercase transition">
                            ✓ Confirmar Cambio de Pago
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- MODAL DE ANULACIÓN DE VENTA -->
        <div x-show="modalAnular" 
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/70 backdrop-blur-xs flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="modalAnular = false">
                
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <h3 class="text-base font-black text-rose-600 uppercase flex items-center gap-2">
                        <span>🚫 Anular Factura #{{ $venta->comprobante }}</span>
                    </h3>
                    <button type="button" @click="modalAnular = false" class="text-slate-400 hover:text-slate-600 text-lg">✕</button>
                </div>

                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Al anular la factura se revertirá el stock de las mercaderías (en Ushuaia) y se dará de baja el crédito asociado si no registra cobros.
                </p>

                <form action="{{ route('ventas.anular', $venta->id) }}" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label for="motivo" class="block text-xs font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">
                            Motivo de la anulación (Obligatorio):
                        </label>
                        <textarea name="motivo" id="motivo" rows="3" required
                                  placeholder="Indique el motivo de la anulación o devolución..."
                                  class="w-full text-xs p-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 focus:ring-rose-500 focus:border-rose-500"></textarea>
                    </div>

                    @if($venta->id_cliente && !$venta->credito)
                        <label class="flex items-start gap-2 p-2.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 cursor-pointer text-xs">
                            <input type="checkbox" name="acreditar_saldo_favor" value="1" class="mt-0.5 rounded border-emerald-400 text-emerald-600 focus:ring-emerald-500">
                            <span class="text-emerald-900 dark:text-emerald-200 font-semibold">
                                💰 Acreditar el importe abonado en el <strong>Saldo a Favor</strong> de {{ $venta->cliente?->nombre ?? $venta->cliente_nombre }} (para usar en una compra nueva).
                            </span>
                        </label>
                    @endif

                    <div class="flex items-center justify-end gap-2 pt-2">
                        <button type="button" @click="modalAnular = false"
                                class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="bg-rose-600 hover:bg-rose-700 text-white font-black text-xs py-2 px-5 rounded-lg shadow uppercase">
                            Confirmar Anulación
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- MODAL DE CAMBIO / DEVOLUCIÓN PARCIAL O TOTAL (NOTA DE CRÉDITO) -->
        @if($venta->estado === 'completada' && !$venta->isNotaCredito() && !$venta->isPresupuesto() && $tieneItemsDevolvibles)
        <div x-show="modalDevolver"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-900/75 backdrop-blur-sm flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-3xl w-full p-5 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="modalDevolver = false">

                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <div>
                        <h3 class="text-base font-black text-sky-700 dark:text-sky-300 uppercase flex items-center gap-2">
                            <span>🔄 Cambio / Devolución — Factura #{{ $venta->comprobante }}</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                            Emite Nota de Crédito vinculada{{ $venta->tipo_emision === 'arca_wsfe' && $venta->cae ? ' en ARCA (con CAE y Cbte Asociado)' : '' }}, reingresa solo los productos devueltos al stock y acredita el importe para el cambio.
                        </p>
                    </div>
                    <button type="button" @click="modalDevolver = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <form action="{{ route('ventas.devolver', $venta->id) }}" method="POST" class="space-y-4">
                    @csrf

                    <!-- Tabla de productos a devolver -->
                    <div class="space-y-2">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-black uppercase text-slate-600 dark:text-slate-300">1. Seleccioná los productos y cantidades que devuelve el cliente:</span>
                            <div class="flex items-center gap-2 text-[11px]">
                                <button type="button" @click="seleccionarTodosDev()" class="text-sky-600 hover:underline font-bold cursor-pointer">Seleccionar todos</button>
                                <span class="text-slate-300">|</span>
                                <button type="button" @click="limpiarTodosDev()" class="text-slate-500 hover:underline font-bold cursor-pointer">Limpiar</button>
                            </div>
                        </div>

                        <div class="border border-slate-200 dark:border-slate-700 rounded-xl overflow-hidden max-h-60 overflow-y-auto">
                            <table class="min-w-full divide-y divide-slate-200 dark:divide-slate-700 text-xs">
                                <thead class="bg-slate-50 dark:bg-slate-900/70 text-[10px] font-black uppercase text-slate-500">
                                    <tr>
                                        <th class="px-2.5 py-2 text-center w-10">Dev.</th>
                                        <th class="px-2.5 py-2 text-left">Producto</th>
                                        <th class="px-2.5 py-2 text-center">Disp.</th>
                                        <th class="px-2.5 py-2 text-center w-24">Cant. a Dev.</th>
                                        <th class="px-2.5 py-2 text-right">P. Unit.</th>
                                        <th class="px-2.5 py-2 text-right">Subtotal NC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-700/60 bg-white dark:bg-slate-800">
                                    <template x-for="(it, idx) in devItems" :key="'dev-' + it.item_id">
                                        <tr :class="it.disponible <= 0 ? 'opacity-45 bg-slate-50 dark:bg-slate-900/40' : (it.cantidad > 0 ? 'bg-sky-50 dark:bg-sky-950/30' : '')">
                                            <td class="px-2.5 py-2 text-center">
                                                <input type="hidden" :name="'items[' + idx + '][item_id]'" :value="it.item_id">
                                                <input type="checkbox"
                                                       :checked="it.cantidad > 0"
                                                       :disabled="it.disponible <= 0"
                                                       @change="toggleDevItem(it)"
                                                       class="rounded border-slate-300 text-sky-600 focus:ring-sky-500">
                                            </td>
                                            <td class="px-2.5 py-2">
                                                <span class="font-bold text-slate-800 dark:text-white block" x-text="it.descripcion"></span>
                                                <span class="text-[10px] font-mono text-slate-400" x-text="'Cód: ' + it.codigo + (it.ya_devuelta > 0 ? ' • Ya devuelto: ' + it.ya_devuelta : '')"></span>
                                            </td>
                                            <td class="px-2.5 py-2 text-center font-mono font-bold text-slate-600 dark:text-slate-300" x-text="it.disponible"></td>
                                            <td class="px-2.5 py-2 text-center">
                                                <input type="number" step="0.01" min="0" :max="it.disponible"
                                                       :name="'items[' + idx + '][cantidad]'"
                                                       x-model.number="it.cantidad"
                                                       @input="it.seleccionado = (parseFloat(it.cantidad) || 0) > 0"
                                                       :disabled="it.disponible <= 0"
                                                       class="w-20 text-center text-xs font-mono font-bold py-1 px-1.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                                            </td>
                                            <td class="px-2.5 py-2 text-right font-mono tabular-nums text-slate-600 dark:text-slate-300"
                                                x-text="'$ ' + Number(it.unit_neto).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></td>
                                            <td class="px-2.5 py-2 text-right font-mono tabular-nums font-black text-sky-700 dark:text-sky-300"
                                                x-text="'$ ' + Number((Math.max(0, Math.min(it.disponible, parseFloat(it.cantidad) || 0))) * it.unit_neto).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Resumen importe + Destino -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-slate-900/60 border border-slate-200 dark:border-slate-700 space-y-2">
                            <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200">
                                2. ¿Qué hacer con el importe de la Nota de Crédito?
                            </label>
                            <select name="destino_importe" x-model="devDestino"
                                    class="w-full text-xs font-bold py-2 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                                <option value="saldo_a_favor">💰 Acreditar en Saldo a Favor del Cliente (para usar en el cambio)</option>
                                <option value="efectivo">💵 Devolver en Efectivo (egreso de Caja actual)</option>
                                <option value="sin_movimiento">🧾 Solo Nota de Crédito + Stock (sin saldo ni efectivo)</option>
                            </select>

                            <!-- Cliente destino para acreditar Saldo a Favor -->
                            <div x-show="devDestino === 'saldo_a_favor'" class="space-y-1.5 pt-1">
                                <input type="hidden" name="id_cliente_acreditar" :value="devClienteId || ''">
                                <div x-show="devClienteId" class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-300 dark:border-emerald-700 text-xs">
                                    <div>
                                        <span class="text-[10px] font-black uppercase text-emerald-700 dark:text-emerald-300 block">Se acreditará a:</span>
                                        <span class="font-black text-emerald-950 dark:text-emerald-100 uppercase" x-text="devClienteNombre"></span>
                                    </div>
                                    <button type="button" @click="devClienteId = null; devClienteNombre = '';" class="text-[10px] font-bold text-slate-500 hover:text-rose-600 cursor-pointer">
                                        Cambiar
                                    </button>
                                </div>

                                <div x-show="!devClienteId" class="relative">
                                    <label class="block text-[10px] font-bold uppercase text-amber-700 dark:text-amber-300 mb-1">
                                        Esta factura era Consumidor Final — buscá el cliente donde acreditar el Saldo a Favor:
                                    </label>
                                    <input type="text" x-model="devClienteQuery" @input.debounce.250ms="buscarClienteDevolucion()"
                                           placeholder="Buscar cliente por DNI, Nombre o Cuenta..."
                                           class="w-full text-xs py-1.5 px-2.5 rounded-lg border-amber-400 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                                    <div x-show="devClienteSugerencias.length > 0"
                                         class="absolute left-0 right-0 top-full mt-1 bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-lg shadow-xl z-50 max-h-40 overflow-y-auto divide-y divide-slate-100 dark:divide-slate-800">
                                        <template x-for="cl in devClienteSugerencias" :key="'devcl-' + cl.id">
                                            <button type="button" @click="elegirClienteDevolucion(cl)"
                                                    class="w-full text-left px-2.5 py-1.5 hover:bg-emerald-50 dark:hover:bg-slate-800 text-xs flex items-center justify-between cursor-pointer">
                                                <span class="font-bold uppercase text-slate-800 dark:text-white" x-text="cl.nombre"></span>
                                                <span class="font-mono text-[10px] text-slate-500" x-text="'DNI: ' + (cl.dni || '-')"></span>
                                            </button>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 flex flex-col justify-between space-y-2">
                            <div>
                                <span class="text-[10px] font-black uppercase text-sky-700 dark:text-sky-300 block">Importe Total Nota de Crédito</span>
                                <span class="text-2xl font-mono font-black tabular-nums text-sky-900 dark:text-sky-100"
                                      x-text="'$ ' + Number(totalDevolucionCalc).toLocaleString('es-AR', {minimumFractionDigits: 2, maximumFractionDigits: 2})"></span>
                            </div>

                            <div>
                                <label class="block text-[10px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                                    3. Motivo del cambio / devolución (Obligatorio):
                                </label>
                                <input type="text" name="motivo" x-model="devMotivo" required
                                       placeholder="Ej: Cambio por talle / devolución de prenda..."
                                       class="w-full text-xs py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <button type="button" @click="modalDevolver = false"
                                class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase cursor-pointer">
                            Cancelar
                        </button>
                        <button type="submit"
                                :disabled="totalDevolucionCalc <= 0 || (devDestino === 'saldo_a_favor' && !devClienteId)"
                                :class="(totalDevolucionCalc <= 0 || (devDestino === 'saldo_a_favor' && !devClienteId)) ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-sky-600 hover:bg-sky-700 text-white shadow cursor-pointer'"
                                class="font-black text-xs py-2 px-5 rounded-lg uppercase transition">
                            ✓ Emitir Nota de Crédito y Reingresar Stock
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- Modal Facturar Remito -->
        @if($venta->isRemito() && $venta->estado === 'remito')
        <div x-show="modalFacturarRemito" 
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-md w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="modalFacturarRemito = false">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <h3 class="text-base font-black text-amber-600 uppercase flex items-center gap-2">
                        <span>🧾 Facturar Remito #{{ $venta->comprobante }}</span>
                    </h3>
                    <button type="button" @click="modalFacturarRemito = false" class="text-slate-400 hover:text-slate-600 text-lg">✕</button>
                </div>

                <p class="text-xs text-slate-600 dark:text-slate-300">
                    Se generará la factura fiscal correspondiente. La mercadería ya fue descontada de inventario, por lo que este paso <strong>NO alterará el stock</strong> nuevamente.
                </p>

                <form action="{{ route('ventas.facturar-remito', $venta->id) }}" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">
                            Tipo de Factura a emitir:
                        </label>
                        <select name="tipo_comprobante" x-model="tipoFacturaRemito" 
                                class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 font-bold focus:ring-amber-500 focus:border-amber-500">
                            <option value="FACTURA_B">Factura B (Consumidor Final)</option>
                            <option value="FACTURA_A">Factura A (Responsable Inscripto con CUIT)</option>
                            <option value="FACTURA_C">Factura C (Régimen Simplificado)</option>
                        </select>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                        <button type="button" @click="modalFacturarRemito = false"
                                class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase">
                            Cancelar
                        </button>
                        <button type="submit"
                                class="bg-amber-600 hover:bg-amber-700 text-white font-black text-xs py-2 px-5 rounded-lg shadow uppercase">
                            Confirmar Emisión
                        </button>
                    </div>
                </form>
            </div>
        </div>
        @endif

        <!-- Modal Reasignar Sucursal / Facturar en ARCA -->
        @if($puedeReasignarArca)
        <div x-show="modalReasignarArca"
             class="fixed inset-0 z-50 overflow-y-auto bg-slate-950/80 backdrop-blur-xs flex items-center justify-center p-4"
             x-cloak>
            <div class="bg-white dark:bg-slate-800 rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200 dark:border-slate-700 space-y-4"
                 @click.away="if (!raEnviando) modalReasignarArca = false">
                <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-700 pb-3">
                    <h3 class="text-base font-black text-teal-700 dark:text-teal-400 uppercase flex items-center gap-2">
                        <span>🏛️ Cambiar Sucursal y Facturar en ARCA</span>
                    </h3>
                    <button type="button" @click="if (!raEnviando) modalReasignarArca = false" class="text-slate-400 hover:text-slate-600 text-lg cursor-pointer">✕</button>
                </div>

                <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-xs text-amber-900 dark:text-amber-100 space-y-1">
                    <div class="font-bold">Comprobante actual sin CAE: <span class="font-mono">#{{ $venta->comprobante }}</span></div>
                    <div>Sucursal actual: <strong>{{ $venta->sucursal?->nombre ?? '-' }}</strong> • Emisión actual: <strong>{{ $venta->tipo_emision === 'fiscal_hasar' ? 'Hasar 2G' : ($venta->tipo_emision ?: 'Sin emisión') }}</strong> • Total: <strong class="font-mono">$ {{ number_format((float) $venta->total, 2, ',', '.') }}</strong></div>
                    <p class="text-[11px] opacity-90 pt-0.5">
                        Al confirmar, la venta pasará al Punto de Venta ARCA elegido, se solicitará el <strong>CAE oficial</strong> en ARCA, se actualizará la caja de la sucursal y (si corresponde) se moverá el stock y el crédito asociado. Si ARCA rechaza la solicitud, no se modificará nada.
                    </p>
                </div>

                @if($pvArcaLista->isEmpty())
                    <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-800 text-xs text-rose-800 dark:text-rose-200 font-semibold">
                        No hay ningún Punto de Venta ARCA WSFE activo configurado en el sistema. Configuralo primero en <strong>Sistema → Puntos de Venta</strong>.
                    </div>
                @else
                    <form action="{{ route('ventas.reasignar-facturar-arca', $venta->id) }}" method="POST" class="space-y-3.5" @submit="raEnviando = true">
                        @csrf
                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">
                                Sucursal y Punto de Venta ARCA destino:
                            </label>
                            <select name="id_punto_venta" x-model="raPvId" required
                                    class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 font-bold focus:ring-teal-500 focus:border-teal-500">
                                @foreach($pvArcaLista as $pvOpt)
                                    @php
                                        $ambLabel = ($pvOpt->configuracion['ambiente'] ?? 'homologacion') === 'produccion' ? 'PRODUCCIÓN' : 'HOMOLOGACIÓN';
                                    @endphp
                                    <option value="{{ $pvOpt->id }}">
                                        {{ $pvOpt->sucursal?->nombre ?? 'Sucursal' }} — PV {{ $pvOpt->numero_formateado }} ({{ $pvOpt->nombre }} · {{ $ambLabel }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">
                                Tipo de Comprobante ARCA:
                            </label>
                            <select name="tipo_comprobante" x-model="raTipoCbte" required
                                    class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100 font-bold focus:ring-teal-500 focus:border-teal-500">
                                <option value="FACTURA_B">Factura B (Consumidor Final / Exento)</option>
                                <option value="FACTURA_A">Factura A (Responsable Inscripto con CUIT)</option>
                                <option value="FACTURA_C">Factura C (Monotributo / Régimen Simplificado)</option>
                            </select>
                        </div>

                        <label class="flex items-start gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer bg-slate-50 dark:bg-slate-900/60 p-2.5 rounded-lg border border-slate-200 dark:border-slate-700">
                            <input type="hidden" name="mover_stock" value="0">
                            <input type="checkbox" name="mover_stock" value="1" x-model="raMoverStock" class="mt-0.5 rounded text-teal-600 focus:ring-teal-500">
                            <span>
                                <strong class="block">Transferir movimiento de stock a la sucursal destino</strong>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400">Devuelve los artículos al stock de {{ $venta->sucursal?->nombre ?? 'la sucursal origen' }} y los descuenta de la sucursal elegida arriba.</span>
                            </span>
                        </label>

                        <div>
                            <label class="block text-xs font-bold text-slate-700 dark:text-slate-200 uppercase mb-1">
                                Motivo (opcional):
                            </label>
                            <input type="text" name="motivo" x-model="raMotivo"
                                   placeholder="Ej: Facturada por error en San Martín, corresponde a Antártida"
                                   class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-800 dark:text-slate-100">
                        </div>

                        <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-200 dark:border-slate-700">
                            <button type="button" @click="modalReasignarArca = false" :disabled="raEnviando"
                                    class="bg-slate-200 dark:bg-slate-700 hover:bg-slate-300 text-slate-700 dark:text-slate-200 font-bold text-xs py-2 px-4 rounded-lg uppercase cursor-pointer">
                                Cancelar
                            </button>
                            <button type="submit" :disabled="raEnviando || !raPvId"
                                    class="bg-teal-600 hover:bg-teal-700 disabled:opacity-50 text-white font-black text-xs py-2 px-5 rounded-lg shadow uppercase cursor-pointer">
                                <span x-show="!raEnviando">🏛️ Reasignar y Facturar en ARCA</span>
                                <span x-show="raEnviando" x-cloak>⏳ Conectando con ARCA...</span>
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
        @endif

    </div>
</x-app-layout>
