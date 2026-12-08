<x-app-layout>
    <div class="max-w-7xl mx-auto py-4 space-y-4">
        <!-- Encabezado -->
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-slate-200 dark:border-slate-700 pb-3">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('bancos.envios.index') }}" class="px-2 py-1 rounded border border-slate-300 text-xs font-bold text-slate-600 hover:bg-slate-100">← Volver</a>
                    <h1 class="text-lg font-black text-slate-900 dark:text-white uppercase">
                        🏦 {{ $envio->banco_nombre }} — Período {{ $envio->periodo }} @if($envio->lote_numero)(Lote #{{ $envio->lote_numero }})@endif
                    </h1>
                    @if($envio->esBorrador())
                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 text-[10px] font-black uppercase">📝 Borrador (Sin confirmar)</span>
                    @elseif($envio->estado === 'enviado')
                        <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-900 border border-sky-300 text-[10px] font-black uppercase">📤 Enviado al Banco</span>
                    @elseif($envio->estado === 'parcial')
                        <span class="px-2 py-0.5 rounded bg-violet-100 text-violet-900 border border-violet-300 text-[10px] font-black uppercase">⏳ Conciliación Parcial</span>
                    @else
                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-300 text-[10px] font-black uppercase">✅ Conciliado</span>
                    @endif
                </div>
                <p class="text-xs text-slate-500 mt-1">
                    Presentación: <strong class="font-mono">{{ ($envio->fecha_presentacion ?? $envio->fecha_envio)?->format('d/m/Y') ?? '-' }}</strong>
                    @if($envio->fecha_vto_1)
                        • Vencimientos BCH: <strong class="font-mono text-emerald-700">{{ $envio->fecha_vto_1->format('d/m/Y') }}</strong>
                        @if($envio->fecha_vto_2) / <strong class="font-mono">{{ $envio->fecha_vto_2->format('d/m/Y') }}</strong> @endif
                        @if($envio->fecha_vto_3) / <strong class="font-mono">{{ $envio->fecha_vto_3->format('d/m/Y') }}</strong> @endif
                    @endif
                    @if($envio->tope_envio)
                        • Tope: <strong class="font-mono">$ {{ number_format((float) $envio->tope_envio, 2, ',', '.') }}</strong>
                    @endif
                    @if($envio->fecha_confirmacion)
                        • Confirmado: <strong class="font-mono">{{ $envio->fecha_confirmacion->format('d/m/Y H:i') }}</strong>
                    @endif
                </p>
            </div>

            <!-- Acciones de exportación e impresión -->
            <div class="flex flex-wrap items-center gap-2">
                @if($envio->cantidad_registros > 0)
                    <a href="{{ route('bancos.envios.archivo-bancario', $envio->id) }}"
                       class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white font-black text-xs uppercase shadow-sm">
                        🏦 {{ $envio->banco === 'BTF' ? 'Descargar BTF (.prn 132 chars)' : 'Descargar BCH (.txt 250 chars)' }}
                    </a>
                    <a href="{{ route('bancos.envios.nota-presentacion', $envio->id) }}" data-app-modal="Nota de Presentación — {{ $envio->banco }} {{ $envio->periodo }}"
                       class="px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 border border-slate-300 text-slate-800 font-bold text-xs uppercase shadow-sm">
                        🖨️ Nota de Presentación
                    </a>
                @endif
                <a href="{{ route('bancos.envios.exportar', $envio->id) }}"
                   class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs uppercase shadow-sm">
                    📊 Exportar CSV
                </a>
                @if($envio->esBorrador() || $envio->cantidad_registros === 0)
                    <form action="{{ route('bancos.envios.destroy', $envio->id) }}" method="POST"
                          onsubmit="return confirm('¿Eliminar definitivamente este envío?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-100 hover:bg-rose-600 hover:text-white text-rose-800 border border-rose-300 font-bold text-xs uppercase cursor-pointer">
                            🗑️ Eliminar {{ $envio->esBorrador() ? 'Borrador' : 'Envío Vacío' }}
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 border-l-4 border-emerald-500 rounded text-xs font-bold text-emerald-900">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="p-3 bg-rose-50 border-l-4 border-rose-500 rounded text-xs font-bold text-rose-800">{{ session('error') }}</div>
        @endif

        <!-- BANNER DE CONFIRMACIÓN SEGURA (SOLO EN BORRADOR) -->
        @if($envio->esBorrador())
            <div class="p-4 rounded-xl border-2 {{ $conflictoConfirmacion ? 'bg-rose-50 border-rose-300' : 'bg-amber-50 border-amber-400' }} shadow-sm flex flex-wrap items-center justify-between gap-3">
                <div class="max-w-3xl">
                    <div class="text-xs font-black uppercase {{ $conflictoConfirmacion ? 'text-rose-900' : 'text-amber-950' }}">
                        {{ $conflictoConfirmacion ? '⛔ Bloqueo de Seguridad Activo — Envío Anterior Sin Conciliar' : '📝 Este envío está en BORRADOR (aún NO afecta las cuotas ni el Estado de Cuenta)' }}
                    </div>
                    <p class="text-xs mt-1 {{ $conflictoConfirmacion ? 'text-rose-800' : 'text-amber-900' }}">
                        @if($conflictoConfirmacion)
                            Existe un envío confirmado de <strong>{{ $conflictoConfirmacion->banco }}</strong> pendiente de devolución
                            (<a href="{{ route('bancos.envios.show', $conflictoConfirmacion->id) }}" class="underline font-black">Período {{ $conflictoConfirmacion->periodo }} · Lote #{{ $conflictoConfirmacion->lote_numero }}</a>).
                            Puede revisar y descargar este borrador de prueba, pero debe conciliar el envío anterior antes de confirmar uno nuevo.
                        @else
                            Puede revisar el listado, descargar el archivo oficial <strong>{{ $envio->nombre_archivo }}</strong> y probar los totales sin riesgo.
                            Cuando presente el archivo en el banco, presione <strong>«Confirmar Envío al Banco»</strong> para marcar estas cuotas como <strong>«Enviado al cobro»</strong> y congelar la foto de intereses antes del cierre de lote.
                        @endif
                    </p>
                </div>
                <div class="flex items-center gap-2">
                    <form action="{{ route('bancos.envios.confirmar', $envio->id) }}" method="POST"
                          onsubmit="return confirm('¿Confirmar oficialmente este envío al banco? Las cuotas quedarán marcadas como ENVIADO AL COBRO en el Estado de Cuenta de cada cliente.');">
                        @csrf
                        <button type="submit"
                                @if($conflictoConfirmacion || $envio->cantidad_registros === 0) disabled @endif
                                class="px-4 py-2 rounded-lg font-black text-xs uppercase shadow-sm cursor-pointer {{ ($conflictoConfirmacion || $envio->cantidad_registros === 0) ? 'bg-slate-300 text-slate-500 cursor-not-allowed' : 'bg-indigo-600 hover:bg-indigo-700 text-white' }}">
                            📤 Confirmar Envío al Banco
                        </button>
                    </form>
                </div>
            </div>
        @endif

        <!-- KPIs -->
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3">
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <span class="text-[10px] font-bold uppercase text-slate-500 block">Registros</span>
                <span class="text-xl font-mono font-black text-slate-900 dark:text-white">{{ $envio->cantidad_registros }}</span>
                @if($pendientesCount > 0 && !$envio->esBorrador())
                    <span class="block text-[10px] text-amber-700 font-bold">{{ $pendientesCount }} pendientes</span>
                @endif
            </div>
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <span class="text-[10px] font-bold uppercase text-slate-500 block">Total Enviado</span>
                <span class="text-xl font-mono font-black text-slate-900 dark:text-white">$ {{ number_format((float) $envio->importe_enviado, 2, ',', '.') }}</span>
            </div>
            <div class="bg-emerald-50 p-3 rounded-xl border border-emerald-200">
                <span class="text-[10px] font-bold uppercase text-emerald-700 block">Total Cobrado</span>
                <span class="text-xl font-mono font-black text-emerald-800">$ {{ number_format((float) $envio->importe_cobrado, 2, ',', '.') }}</span>
            </div>
            <div class="bg-rose-50 p-3 rounded-xl border border-rose-200">
                <span class="text-[10px] font-bold uppercase text-rose-700 block">Total Rechazado</span>
                <span class="text-xl font-mono font-black text-rose-800">$ {{ number_format((float) $envio->importe_rechazado, 2, ',', '.') }}</span>
            </div>
            <div class="bg-sky-50 p-3 rounded-xl border border-sky-200">
                <span class="text-[10px] font-bold uppercase text-sky-800 block">Mora Bonif. / A Favor</span>
                <span class="text-sm font-mono font-black text-sky-900 block">Mora: $ {{ number_format($totalMoraCondonada, 2, ',', '.') }}</span>
                <span class="text-[11px] font-mono font-bold text-emerald-700 block">Favor: $ {{ number_format($totalFavorGenerado, 2, ',', '.') }}</span>
            </div>
        </div>

        <!-- Desglose por Prioridad (solo BCH) -->
        @if($envio->banco === 'BCH' && count($resumenPrioridades) > 0)
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-emerald-200 dark:border-emerald-800">
                <div class="text-[10px] font-black uppercase text-emerald-800 dark:text-emerald-300 mb-2">
                    🎯 Distribución Estratégica por Prioridad (Banco del Chubut)
                </div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($resumenPrioridades as $rp)
                        <span class="px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-900 font-bold">
                            P{{ $rp->prioridad }} · {{ $rp->regla_aplicada }}:
                            <strong>{{ $rp->cant }}</strong>
                            <span class="font-mono text-[10px]">(${{ number_format((float) $rp->total_env, 0, ',', '.') }})</span>
                        </span>
                    @endforeach
                </div>
            </div>
        @endif

        <!-- Resumen de Motivos + Importador Oficial de Devolución -->
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="text-[10px] font-black uppercase text-slate-500 mb-2">Desglose por Motivo de Devolución</div>
                <div class="flex flex-wrap gap-1.5">
                    @foreach($resumenMotivos as $rm)
                        <a href="{{ route('bancos.envios.show', ['envio' => $envio->id, 'resultado' => $rm->resultado, 'motivo' => $rm->codigo_motivo ?: 'all']) }}"
                           class="px-2 py-1 rounded-lg border text-[11px] font-bold {{ $rm->resultado === 'rechazado' ? 'bg-rose-50 border-rose-200 text-rose-800' : ($rm->resultado === 'pendiente' ? 'bg-amber-50 border-amber-200 text-amber-800' : 'bg-emerald-50 border-emerald-200 text-emerald-800') }}">
                            {{ $rm->codigo_motivo ?: strtoupper($rm->resultado) }}: <strong>{{ $rm->cant }}</strong>
                            <span class="font-mono text-[10px]">(${{ number_format((float) $rm->total_env, 0, ',', '.') }})</span>
                        </a>
                    @endforeach
                </div>
            </div>

            <div class="bg-white dark:bg-slate-800 p-3 rounded-xl border border-slate-200 dark:border-slate-700">
                <div class="text-[10px] font-black uppercase text-slate-500 mb-1">
                    Importar Devolución Bancaria Oficial ({{ $envio->banco === 'BTF' ? 'OUTDBE 132 chars o CSV' : 'Archivo .rendi 250 chars o CSV' }})
                </div>
                <p class="text-[10px] text-slate-500 mb-2">
                    Detección automática de formato. Si la devolución llega tras el cierre de lote (día 20), la mora agregada después del envío se bonifica automáticamente para los cobrados.
                </p>
                @if($envio->esBorrador())
                    <div class="p-2 rounded bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-900">
                        🔒 Confirme primero el envío al banco para habilitar la carga de devoluciones.
                    </div>
                @else
                    <form action="{{ route('bancos.envios.importar-devolucion', $envio->id) }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                        @csrf
                        <input type="file" name="archivo" required class="text-xs flex-1">
                        <input type="date" name="fecha_resultado" value="{{ date('Y-m-d') }}"
                               class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1 px-2">
                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-bold text-xs uppercase cursor-pointer">
                            📥 Procesar Devolución
                        </button>
                    </form>
                @endif
            </div>
        </div>

        <!-- Registros Omitidos / Excluidos (Colapsable) -->
        @php $omitidos = is_array($envio->omitidos_json) ? $envio->omitidos_json : []; @endphp
        @if(count($omitidos) > 0)
            <div x-data="{ openOmitidos: false }" class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 overflow-hidden">
                <button type="button" @click="openOmitidos = !openOmitidos"
                        class="w-full px-3 py-2 bg-slate-50 dark:bg-slate-900 flex items-center justify-between text-xs font-bold text-slate-700 dark:text-slate-200 cursor-pointer">
                    <span>⚠️ Registros Omitidos / Excluidos del Archivo ({{ count($omitidos) }})</span>
                    <span x-text="openOmitidos ? '▲ Ocultar' : '▼ Ver detalle'"></span>
                </button>
                <div x-show="openOmitidos" x-cloak class="max-h-60 overflow-y-auto">
                    <table class="w-full text-left text-[11px] border-collapse">
                        <thead class="bg-slate-100 text-[9px] uppercase text-slate-600">
                            <tr>
                                <th class="py-1.5 px-3">Cliente / DNI</th>
                                <th class="py-1.5 px-3">Crédito / Cuotas</th>
                                <th class="py-1.5 px-3 text-right">Importe</th>
                                <th class="py-1.5 px-3">Motivo de Exclusión</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($omitidos as $om)
                                <tr>
                                    <td class="py-1 px-3 font-bold">{{ $om['cliente'] ?? '-' }} <span class="font-mono text-slate-500">({{ $om['dni'] ?? '-' }})</span></td>
                                    <td class="py-1 px-3 font-mono">{{ $om['credito'] ?? (($om['cuotas'] ?? '-') . ' cuota/s') }}</td>
                                    <td class="py-1 px-3 text-right font-mono font-bold">$ {{ number_format((float) ($om['importe'] ?? 0), 2, ',', '.') }}</td>
                                    <td class="py-1 px-3 text-rose-700">{{ $om['motivo'] ?? '-' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        <!-- Filtros -->
        <form method="GET" class="flex flex-wrap items-center gap-2 bg-white dark:bg-slate-800 p-2.5 rounded-xl border border-slate-200 dark:border-slate-700">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar cliente, DNI, cuenta o CBU..."
                   class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1.5 px-3 flex-1 min-w-[200px]">
            <select name="resultado" class="text-xs rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-1.5 px-2.5">
                <option value="all">Todos los resultados</option>
                <option value="pendiente" {{ request('resultado') === 'pendiente' ? 'selected' : '' }}>Pendientes</option>
                <option value="cobrado" {{ request('resultado') === 'cobrado' ? 'selected' : '' }}>Cobrados</option>
                <option value="doble_cobro_favor" {{ request('resultado') === 'doble_cobro_favor' ? 'selected' : '' }}>Doble Cobro (A Favor)</option>
                <option value="rechazado" {{ request('resultado') === 'rechazado' ? 'selected' : '' }}>Rechazados</option>
            </select>
            <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-800 text-white font-bold text-xs uppercase cursor-pointer">Filtrar</button>
            <a href="{{ route('bancos.envios.show', $envio->id) }}" class="text-xs text-slate-500 underline ml-1">Limpiar</a>
        </form>

        <!-- Tabla de Registros -->
        <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead class="bg-slate-100 dark:bg-slate-900 text-[10px] uppercase font-black text-slate-600 dark:text-slate-300 border-b border-slate-200 dark:border-slate-700">
                        <tr>
                            <th class="py-2 px-3">Cliente / Cuenta</th>
                            <th class="py-2 px-3">Créditos / Cuotas Enviadas</th>
                            <th class="py-2 px-3 text-right">Importe</th>
                            <th class="py-2 px-3 text-center">Resultado / Motivo</th>
                            <th class="py-2 px-3 text-right">Acciones / Imputar</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-700">
                        @foreach($items as $it)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-700/40">
                                <td class="py-2 px-3">
                                    @if($it->cliente)
                                        <a href="{{ route('clientes.estado-cuenta', $it->cliente->id) }}" class="font-bold uppercase text-indigo-700 dark:text-indigo-400 hover:underline block">
                                            {{ $it->cliente->nombre }}
                                        </a>
                                        <span class="text-[10px] font-mono text-slate-500 dark:text-slate-400">
                                            DNI: {{ $it->cliente->dni }}
                                            @if($envio->banco === 'BCH' && $it->cbu) • CBU: {{ $it->cbu }}
                                            @elseif($it->nro_cuenta_banco) • Cta: {{ $it->nro_cuenta_banco }} @endif
                                        </span>
                                    @else
                                        <span class="text-slate-400">Cliente #{{ $it->id_cliente }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-[11px]">
                                    @if($it->regla_aplicada)
                                        <span class="inline-block mb-1 px-1.5 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-indigo-800 text-[9.5px] font-bold">
                                            @if($it->prioridad) P{{ $it->prioridad }} · @endif {{ $it->regla_aplicada }}
                                        </span>
                                    @endif
                                    @if(!empty($it->cuotas_enviadas))
                                        <div class="flex flex-wrap gap-1">
                                            @foreach($it->cuotas_enviadas as $cRow)
                                                <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-slate-900 border border-slate-200 dark:border-slate-700 text-slate-700 dark:text-slate-200 font-mono text-[10px]">
                                                    {{ $cRow['identificador'] ?? ('#' . ($cRow['credito_id'] ?? '')) }} C{{ $cRow['num_cuota'] ?? '' }} (${{ number_format((float) ($cRow['importe'] ?? 0), 0, ',', '.') }})
                                                </span>
                                            @endforeach
                                        </div>
                                    @elseif($it->credito)
                                        <span class="font-mono font-bold">{{ $it->credito->full_identificador }}</span>
                                    @else
                                        <span class="text-slate-400 italic">Débito consolidado del mes</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold whitespace-nowrap">
                                    $ {{ number_format((float) $it->importe_enviado, 2, ',', '.') }}
                                    @if((float) ($it->mora_condonada ?? 0) > 0)
                                        <span class="block text-[9.5px] text-sky-700 font-black">★ Mora bonif.: ${{ number_format((float) $it->mora_condonada, 2, ',', '.') }}</span>
                                    @endif
                                    @if((float) $it->importe_a_favor_generado > 0)
                                        <span class="block text-[9.5px] text-emerald-700 font-black">+${{ number_format((float) $it->importe_a_favor_generado, 2, ',', '.') }} a favor</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($it->resultado === 'cobrado')
                                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-black text-[10px] uppercase">✓ COBRADO ({{ $it->codigo_motivo ?: 'OK' }})</span>
                                    @elseif($it->resultado === 'doble_cobro_favor')
                                        <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 font-black text-[10px] uppercase">💰 DOBLE COBRO → A FAVOR</span>
                                    @elseif($it->resultado === 'rechazado')
                                        <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-black text-[10px] uppercase">{{ $it->codigo_motivo }}</span>
                                        <span class="block text-[10px] text-rose-700 mt-0.5">{{ $it->motivo_legible }}</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-black text-[10px] uppercase">{{ $envio->esBorrador() ? 'BORRADOR' : 'PENDIENTE' }}</span>
                                    @endif
                                    @if($it->fecha_resultado)
                                        <span class="block text-[9px] font-mono text-slate-400">{{ $it->fecha_resultado->format('d/m/Y') }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1">
                                        @if(!$envio->esBorrador() && $it->resultado === 'pendiente')
                                            <form action="{{ route('bancos.envios.item.resultado', [$envio->id, $it->id]) }}" method="POST">
                                                @csrf
                                                <input type="hidden" name="resultado" value="cobrado">
                                                <input type="hidden" name="codigo_motivo" value="{{ $envio->banco === 'BCH' ? 'ACE' : '099' }}">
                                                <button type="submit" class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10px] uppercase cursor-pointer">
                                                    ✓ Cobrado
                                                </button>
                                            </form>
                                            <form action="{{ route('bancos.envios.item.resultado', [$envio->id, $it->id]) }}" method="POST" class="inline-flex items-center gap-1">
                                                @csrf
                                                <input type="hidden" name="resultado" value="rechazado">
                                                <select name="codigo_motivo" class="text-[10px] font-bold rounded border-rose-300 dark:border-rose-700 bg-white dark:bg-slate-950 text-slate-900 dark:text-white py-0.5 px-1">
                                                    @if($envio->banco === 'BTF')
                                                        <option value="006">006 - Sin Fondos</option>
                                                        <option value="001">001 - Sin Contrato</option>
                                                        <option value="002">002 - No Hay Cuenta</option>
                                                        <option value="003">003 - Bloqueada</option>
                                                        <option value="004">004 - Cerrada</option>
                                                        <option value="008">008 - Embargada</option>
                                                        <option value="009">009 - Fallecido</option>
                                                    @else
                                                        <option value="R10">R10 - Sin Fondos</option>
                                                        <option value="R08">R08 - Stop Debit</option>
                                                        <option value="R02">R02 - Cta Cerrada</option>
                                                        <option value="R03">R03 - Cta Inexistente</option>
                                                        <option value="R04">R04 - CBU Inválido</option>
                                                        <option value="R15">R15 - Sin Convenio</option>
                                                        <option value="R29">R29 - Reversión</option>
                                                    @endif
                                                </select>
                                                <button type="submit" class="px-2 py-1 rounded bg-rose-600 hover:bg-rose-700 text-white font-bold text-[10px] uppercase cursor-pointer">
                                                    ✕ Rechazar
                                                </button>
                                            </form>
                                        @endif

                                        <!-- Quitar registro (borrador o limpieza de registro histórico erróneo cobrado en sucursal) -->
                                        <form action="{{ route('bancos.envios.item.destroy', [$envio->id, $it->id]) }}" method="POST"
                                              onsubmit="return confirm('¿Quitar este registro del envío bancario? (No modifica pagos ya registrados en cuotas)');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-1.5 py-1 rounded bg-slate-100 hover:bg-rose-600 hover:text-white text-slate-500 text-[10px] font-bold cursor-pointer"
                                                    title="Quitar registro del envío">
                                                🗑️
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-3">{{ $items->links() }}</div>
        </div>
    </div>
</x-app-layout>
