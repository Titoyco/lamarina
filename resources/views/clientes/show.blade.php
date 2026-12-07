<x-app-layout>
    <div x-data="bcraLegajoModal()">
    <!-- Encabezado y Navegación de Pestañas -->
    <div class="mb-3 flex flex-col md:flex-row md:items-center md:justify-between gap-3 border-b border-slate-200 pb-2">
        <div class="flex items-center space-x-3">
            @if(!request()->boolean('embed'))
            <a href="{{ url()->previous() }}" class="bg-white p-1.5 rounded-md border border-slate-200 text-slate-600 hover:bg-slate-50 transition-all shadow-sm">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" /></svg>
            </a>
            @endif
            <div>
                <h1 class="text-lg font-bold text-slate-800 tracking-tight flex items-center space-x-2">
                    <span class="uppercase">{{ $cliente->nombre }}</span>
                    @if($cliente->suspendido)
                        <span class="bg-rose-100 text-rose-800 text-[9px] font-black px-2 py-0.5 rounded border border-rose-200 uppercase">SUSPENDIDO</span>
                    @else
                        <span class="bg-emerald-100 text-emerald-800 text-[9px] font-black px-2 py-0.5 rounded border border-emerald-200 uppercase">HABILITADO</span>
                    @endif
                </h1>
                <p class="text-xs text-slate-500 font-medium">
                    Sucursal: <span class="font-bold text-slate-700">{{ $cliente->sucursal?->nombre }} ({{ $cliente->sucursal?->codigo_sucursal }})</span> &bull; 
                    Alta: {{ $cliente->created_at ? $cliente->created_at->format('d/m/Y') : '-' }}
                </p>
            </div>
        </div>

        <div class="flex bg-slate-100 p-0.5 rounded-md border border-slate-200">
            <a href="{{ route('clientes.show', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="px-3 py-1 rounded text-[11px] font-black bg-white text-blue-900 shadow-sm border border-slate-200 transition-all">
                📄 Legajo Personal
            </a>
            <a href="{{ route('clientes.estado-cuenta', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="px-3 py-1 rounded text-[11px] font-bold text-slate-600 hover:text-slate-900 transition-all">
                💳 Estado de Cuenta
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="mb-3 p-2.5 bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs rounded-md font-semibold">
            {{ session('success') }}
        </div>
    @endif

    <div class="flex flex-col lg:flex-row gap-3 items-start">
        
        <!-- Columna Izquierda: Información Detallada -->
        <div class="w-full lg:w-[66.6%] space-y-3">
            
            <!-- 1. Datos Personales y Sucursal -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5 flex justify-between items-center">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">1. Identificación y Sucursal</h2>
                    <a href="{{ route('clientes.edit', array_merge(['cliente' => $cliente], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="text-[10px] font-bold text-blue-600 hover:text-blue-800 uppercase flex items-center space-x-1">
                        <svg class="w-3 h-3" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                        <span>Editar</span>
                    </a>
                </div>
                <div class="p-3 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Nombre Completo / Razón Social</span>
                        <span class="font-bold text-slate-800 text-xs uppercase">{{ $cliente->nombre }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">DNI</span>
                        <span class="font-mono font-black text-blue-900 text-xs tabular-nums">{{ $cliente->dni }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">CUIT / CUIL</span>
                        <div class="flex items-center gap-1.5">
                            <span class="font-mono font-bold text-slate-800 text-xs tabular-nums" x-text="cuitMostrado">{{ $cliente->cuit ?? 'No registrado' }}</span>
                            <button type="button" @click="abrirModal()"
                                    title="Consultar estado crediticio e historial en Central de Deudores BCRA"
                                    class="text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-600 hover:text-white transition cursor-pointer">
                                BCRA ↗
                            </button>
                        </div>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Nro. Cuenta / Legajo</span>
                        <span class="font-mono font-bold text-blue-700 text-xs">{{ $cliente->nro_cuenta ?? 'Sin Asignar' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Sucursal de Alta</span>
                        <span class="font-bold text-slate-700 text-xs">{{ $cliente->sucursal?->nombre ?? 'Sucursal' }} ({{ $cliente->sucursal?->codigo_sucursal }})</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Medio Preferido</span>
                        <span class="font-semibold text-slate-700 text-xs">
                            {{ $cliente->medio_pago_preferido == 1 ? 'Débito Bancario en CBU' : 'Cobranza en Sucursal (Cta. Cte.)' }}
                        </span>
                    </div>
                </div>
            </div>

            <!-- 2. Ubicación y Contacto -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">2. Ubicación y Contacto</h2>
                </div>
                <div class="p-3 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Dirección Particular</span>
                        <span class="font-bold text-slate-800 text-xs uppercase">{{ $cliente->direccion ?? 'Sin dirección' }}</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Localidad y Provincia</span>
                        <span class="font-bold text-slate-700 text-xs uppercase">
                            {{ $cliente->localidad?->nombre ?? 'S/D' }} 
                            @if($cliente->localidad?->provincia)
                                ({{ $cliente->localidad->provincia->nombre }})
                            @endif
                        </span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Tel. Principal (Celular)</span>
                        <span class="font-mono font-bold text-slate-800 text-xs">{{ $cliente->tel1 ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Tel. Alternativo</span>
                        <span class="font-mono font-medium text-slate-700 text-xs">{{ $cliente->tel2 ?? '-' }}</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Email</span>
                        <span class="font-medium text-slate-700 text-xs truncate">{{ $cliente->email ?? '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- 3. Información Laboral y Bancaria -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">3. Laboral y Bancaria</h2>
                </div>
                <div class="p-3 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Lugar de Trabajo / Empleador</span>
                        <span class="font-bold text-slate-800 text-xs uppercase">{{ $cliente->trabajo ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Tipo Haber (ID)</span>
                        <span class="font-bold text-slate-700 text-xs font-mono">{{ $cliente->tipo_haber ?? '1' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Máx Cuotas</span>
                        <span class="font-bold text-slate-700 text-xs">{{ $cliente->max_cuotas ?? 4 }} Cuotas</span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Dirección Laboral</span>
                        <span class="font-medium text-slate-700 text-xs uppercase">
                            {{ $cliente->direccion_trabajo ?? '-' }} 
                            @if($cliente->localidadTrabajo)
                                ({{ $cliente->localidadTrabajo->nombre }})
                            @endif
                        </span>
                    </div>
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Tel. Laboral</span>
                        <span class="font-mono font-medium text-slate-700 text-xs">{{ $cliente->tel_trabajo ?? '-' }}</span>
                    </div>
                </div>
            </div>

            <!-- 4. Familiar de Contacto / Referencia -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">4. Referencia Familiar / Contacto</h2>
                </div>
                <div class="p-3 grid grid-cols-2 md:grid-cols-4 gap-3">
                    <div class="col-span-2">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Familiar</span>
                        <span class="font-bold text-slate-800 text-xs uppercase">
                            {{ $cliente->familiar ?? '-' }} 
                            @if($cliente->tipo_familiar)
                                <span class="text-[10px] font-normal text-slate-500">({{ $cliente->tipo_familiar }})</span>
                            @endif
                        </span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Teléfono Familiar</span>
                        <span class="font-mono font-bold text-slate-700 text-xs">{{ $cliente->tel_familiar ?? '-' }}</span>
                    </div>
                    <div>
                        <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-1">Localidad Familiar</span>
                        <span class="font-medium text-slate-700 text-xs uppercase">{{ $cliente->localidadFamiliar?->nombre ?? '-' }}</span>
                    </div>
                    @if($cliente->direccion_familiar)
                        <div class="col-span-4 border-t border-slate-100 pt-1.5">
                            <span class="text-[9px] font-bold text-slate-400 uppercase block leading-none mb-0.5">Dirección Familiar</span>
                            <span class="font-medium text-slate-700 text-xs uppercase">{{ $cliente->direccion_familiar }}</span>
                        </div>
                    @endif
                </div>
                @if(!empty($cliente->obs))
                    <div class="px-3 pb-3">
                        <span class="text-[9px] font-bold text-slate-400 uppercase block mb-1">Observaciones Generales</span>
                        <p class="text-[11px] text-slate-700 bg-amber-50 p-2.5 rounded border border-amber-200 italic leading-snug">
                            {{ $cliente->obs }}
                        </p>
                    </div>
                @endif
            </div>

            <!-- Firmas Autorizadas -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5 flex justify-between items-center">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">Firmas Autorizadas ({{ $cliente->autorizados ? $cliente->autorizados->count() : 0 }})</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 border-b border-slate-200 text-[9px] uppercase text-slate-500">
                            <tr>
                                <th class="py-1.5 px-3">Nombre</th>
                                <th class="py-1.5 px-3">DNI</th>
                                <th class="py-1.5 px-3">Relación</th>
                                <th class="py-1.5 px-3 text-right">Límite ($)</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($cliente->autorizados as $autorizado)
                                <tr class="hover:bg-slate-50">
                                    <td class="py-1.5 px-3 font-bold text-slate-800 uppercase">{{ $autorizado->nombre }}</td>
                                    <td class="py-1.5 px-3 font-mono font-bold">{{ $autorizado->dni }}</td>
                                    <td class="py-1.5 px-3">
                                        <span class="bg-blue-100 text-blue-800 text-[9px] font-bold px-1.5 py-0.5 rounded">{{ $autorizado->pivot->relacion_aut ?? 'ADICIONAL' }}</span>
                                    </td>
                                    <td class="py-1.5 px-3 text-right font-mono font-semibold tabular-nums">{{ number_format($autorizado->pivot->limite_aut ?? 0, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-3 px-3 text-center text-slate-400 italic text-[10px]">No hay adicionales autorizados vinculados a este titular.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

        </div>

        <!-- Columna Derecha: Tarjeta Financiera, Acciones y Novedades -->
        <div class="w-full lg:w-[33.3%] space-y-3">
            
            <!-- Resumen Financiero -->
            <div class="bg-blue-950 text-white p-4 rounded-xl shadow-md border border-blue-900 relative overflow-hidden">
                <div class="relative z-10">
                    <div class="flex justify-between items-start mb-2">
                        <div>
                            <span class="text-[9px] font-bold text-blue-300 uppercase tracking-widest block">Límite de Crédito</span>
                            <div class="text-2xl font-black text-white font-mono tabular-nums tracking-tight">
                                $ {{ number_format($cliente->limite ?? 0, 2, ',', '.') }}
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="text-[9px] font-bold text-amber-300 uppercase tracking-widest block">Saldo Deudor</span>
                            <div class="text-lg font-black text-amber-400 font-mono tabular-nums">
                                $ {{ number_format($cliente->saldo ?? 0, 2, ',', '.') }}
                            </div>
                        </div>
                    </div>

                    <div class="border-t border-blue-800/80 mt-3 pt-2.5 space-y-1.5">
                        @if(isset($resumenCuotas))
                            <div class="grid grid-cols-2 gap-1.5 bg-blue-900/60 p-2 rounded-lg border border-blue-800 text-[10px] font-mono mb-2">
                                <div>
                                    <span class="text-blue-300 block text-[9px] uppercase font-sans">Deuda Total:</span>
                                    <strong class="text-white text-xs">$ {{ number_format($resumenCuotas['deuda_total'], 2, ',', '.') }}</strong>
                                </div>
                                <div>
                                    <span class="text-rose-300 block text-[9px] uppercase font-sans">Atrasado:</span>
                                    <strong class="{{ $resumenCuotas['atrasado'] > 0 ? 'text-rose-400' : 'text-slate-300' }} text-xs">$ {{ number_format($resumenCuotas['atrasado'], 2, ',', '.') }}</strong>
                                </div>
                                <div>
                                    <span class="text-sky-300 block text-[9px] uppercase font-sans">Este Mes:</span>
                                    <strong class="text-sky-200 text-xs">$ {{ number_format($resumenCuotas['este_mes'], 2, ',', '.') }}</strong>
                                </div>
                                <div>
                                    <span class="text-amber-300 block text-[9px] uppercase font-sans">Total a Pagar:</span>
                                    <strong class="text-amber-400 text-xs">$ {{ number_format($resumenCuotas['total_a_pagar'], 2, ',', '.') }}</strong>
                                </div>
                                <div class="col-span-2 pt-1 border-t border-blue-800/70 flex justify-between">
                                    <span class="text-blue-300 text-[9px] uppercase font-sans">Próx. 3 Meses:</span>
                                    <strong class="text-emerald-300">$ {{ number_format($resumenCuotas['total_proximos_3_meses'], 2, ',', '.') }}</strong>
                                </div>
                            </div>
                        @endif
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-blue-300 font-medium">Nro. de Cuenta:</span>
                            <span class="font-mono font-bold text-white">{{ $cliente->nro_cuenta ?? 'Sin asignar' }}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-blue-300 font-medium">CBU Bancario:</span>
                            <span class="font-mono text-[10px] text-blue-100 truncate max-w-[180px]" title="{{ $cliente->cbu }}">{{ $cliente->cbu ?? 'No especificado' }}</span>
                        </div>
                        <div class="flex justify-between items-center text-[11px]">
                            <span class="text-blue-300 font-medium">Medio de Pago:</span>
                            <span class="font-bold text-emerald-400 uppercase text-[10px]">
                                {{ $cliente->medio_pago_preferido == 1 ? 'Débito CBU' : 'Sucursal / Cta Cte' }}
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Acciones Directas -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm p-3 space-y-2">
                @if($cliente->suspendido)
                    <div class="bg-rose-50 border border-rose-200 text-rose-800 p-2.5 rounded text-center">
                        <span class="font-black text-xs uppercase block">⛔ CLIENTE SUSPENDIDO</span>
                        <span class="text-[9px] text-rose-600 block mt-0.5">Operaciones de crédito bloqueadas</span>
                    </div>
                @else
                    <a href="{{ route('ventas.create', ['id_cliente' => $cliente->id, 'medio_pago' => 'credito_personal']) }}" 
                       target="_top"
                       class="w-full bg-emerald-600 hover:bg-emerald-700 text-white font-black text-xs py-2 px-3 rounded-md uppercase transition-all flex items-center justify-center space-x-1.5 shadow-sm">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M12 4v16m8-8H4"></path></svg>
                        <span>+ INICIAR VENTA / CRÉDITO</span>
                    </a>
                @endif
                <a href="{{ route('clientes.estado-cuenta', array_merge(['cliente' => $cliente->id], request()->boolean('embed') ? ['embed' => 1] : [])) }}" class="w-full bg-slate-700 hover:bg-slate-800 text-white font-bold text-xs py-2 px-3 rounded-md uppercase transition-all flex items-center justify-center space-x-1.5 shadow-sm">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 10h18M7 15h1m4 0h1m-7 4h12a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"></path></svg>
                    <span>Ver Estado de Cuenta</span>
                </a>
                <button type="button" @click="abrirModal()"
                        class="w-full bg-indigo-700 hover:bg-indigo-800 text-white font-bold text-xs py-2 px-3 rounded-md uppercase transition-all flex items-center justify-center space-x-1.5 shadow-sm cursor-pointer">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/>
                    </svg>
                    <span>Consultar Estado Crediticio BCRA</span>
                </button>
            </div>

            <!-- Historial / Novedades -->
            <div class="bg-white rounded-md border border-slate-300 shadow-sm flex flex-col h-[380px]">
                <div class="bg-slate-100 border-b border-slate-300 px-3 py-1.5 flex justify-between items-center">
                    <h2 class="font-bold text-[10px] text-slate-700 uppercase tracking-wider">Historial / Novedades</h2>
                    <span class="bg-slate-300 text-slate-700 font-bold text-[9px] px-1.5 py-0.5 rounded">{{ $cliente->novedades ? $cliente->novedades->count() : 0 }}</span>
                </div>
                
                <div class="flex-1 overflow-y-auto p-2.5 space-y-2 bg-slate-50/60">
                    @if($cliente->novedades && $cliente->novedades->count() > 0)
                        @foreach($cliente->novedades as $novedad)
                            <div class="p-2.5 rounded-md text-xs shadow-sm bg-white border border-slate-200 border-l-4 border-l-blue-600">
                                <div class="flex justify-between items-center mb-1">
                                    <span class="font-bold text-slate-800 uppercase text-[10px]">{{ $novedad->user?->name ?? $novedad->usuario_nombre ?? 'Operador' }}</span>
                                    <span class="text-[9px] font-mono text-slate-400">{{ \Carbon\Carbon::parse($novedad->created_at)->format('d/m/Y H:i') }}</span>
                                </div>
                                <p class="text-slate-600 text-[11px] leading-relaxed">{{ $novedad->mensaje }}</p>
                            </div>
                        @endforeach
                    @else
                        <div class="h-full flex items-center justify-center">
                            <span class="text-xs text-slate-400 font-medium italic">Sin novedades registradas.</span>
                        </div>
                    @endif
                </div>

                <div class="border-t border-slate-200 dark:border-slate-700 p-2 bg-white dark:bg-slate-800">
                    <form action="{{ route('clientes.novedades.store', $cliente->id) }}" method="POST" class="flex flex-col space-y-1.5">
                        @csrf
                        @if(request()->boolean('embed'))
                            <input type="hidden" name="embed" value="1">
                        @endif
                        <textarea name="mensaje" rows="2" placeholder="Agregar nota, llamada o acuerdo..." required class="w-full text-xs rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:border-blue-500 focus:ring-blue-500 p-1.5 resize-none"></textarea>
                        <button type="submit" class="bg-blue-800 hover:bg-blue-900 text-white font-bold text-[10px] py-1.5 px-3 rounded uppercase transition-all shadow-sm w-full">
                            + Registrar Novedad
                        </button>
                    </form>
                </div>
            </div>

        </div>
    </div>

    <!-- =================================================================== -->
    <!-- MODAL: CONSULTA CENTRAL DE DEUDORES BCRA (HISTORIAL CREDITICIO)     -->
    <!-- =================================================================== -->
    <div x-show="modalAbierto"
         @keydown.window.escape="cerrarModal()"
         class="fixed inset-0 z-50 overflow-y-auto"
         x-cloak
         style="display: none;">
        <div class="fixed inset-0 bg-slate-900/70 backdrop-blur-sm transition-opacity" @click="cerrarModal()"></div>

        <div class="flex min-h-full items-center justify-center p-3 sm:p-4">
            <div class="relative bg-white dark:bg-slate-800 rounded-xl max-w-5xl w-full shadow-2xl border border-slate-300 dark:border-slate-700 overflow-hidden flex flex-col max-h-[90vh]">

                <!-- Header Modal -->
                <div class="bg-blue-950 text-white px-4 py-3 flex items-center justify-between border-b border-blue-900 shrink-0">
                    <div class="flex items-center space-x-2.5">
                        <span class="p-1.5 rounded-md bg-blue-800 text-blue-200">
                            <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 14v3m4-3v3m4-3v3M3 21h18M3 10h18M3 7l9-4 9 4M4 10h16v11H4V10z"/>
                            </svg>
                        </span>
                        <div>
                            <h3 class="text-sm font-black uppercase tracking-wider leading-tight">
                                Central de Deudores BCRA — Informe Crediticio
                            </h3>
                            <p class="text-[11px] text-blue-200 uppercase font-medium">
                                {{ $cliente->nombre }} &bull; DNI: <span class="font-mono font-bold">{{ $cliente->dni }}</span>
                            </p>
                        </div>
                    </div>
                    <button type="button" @click="cerrarModal()"
                            class="text-blue-200 hover:text-white hover:bg-blue-900 rounded-md p-1.5 text-sm font-bold transition cursor-pointer">
                        ✕
                    </button>
                </div>

                <!-- Barra de Consulta CUIT -->
                <div class="bg-slate-50 dark:bg-slate-900 border-b border-slate-200 dark:border-slate-700 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <label for="bcra_cuit_input" class="text-[10px] font-bold text-slate-600 dark:text-slate-300 uppercase">CUIT / CUIL (11 dígitos):</label>
                        <input id="bcra_cuit_input" type="text" x-model="cuitInput"
                               @keydown.enter.prevent="consultar(false)"
                               placeholder="Ej: 20114745244" maxlength="14"
                               class="w-40 text-xs font-mono font-bold py-1 px-2.5 rounded border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-950 text-slate-900 dark:text-white focus:border-indigo-500 focus:ring-indigo-500 shadow-sm tabular-nums">

                        <label class="inline-flex items-center space-x-1.5 text-[10px] font-semibold text-slate-600 dark:text-slate-300 cursor-pointer select-none">
                            <input type="checkbox" x-model="guardarCuit"
                                   class="rounded border-slate-400 text-indigo-600 focus:ring-indigo-500 h-3 w-3">
                            <span>Guardar CUIT en legajo</span>
                        </label>
                    </div>

                    <div class="flex items-center gap-2">
                        <button type="button" @click="consultar(false)" :disabled="cargando"
                                class="bg-indigo-700 hover:bg-indigo-800 text-white font-bold text-[11px] py-1 px-3.5 rounded uppercase tracking-wider transition shadow-sm disabled:opacity-50 cursor-pointer">
                            <span x-show="!cargando">🔍 Consultar BCRA</span>
                            <span x-show="cargando">Consultando...</span>
                        </button>
                        <button type="button" @click="consultar(true)" :disabled="cargando" x-show="datos"
                                title="Ignorar caché de 15 min y consultar en vivo al BCRA"
                                class="bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-[10px] py-1 px-2.5 rounded uppercase transition shadow-sm disabled:opacity-50 cursor-pointer">
                            🔄 Refrescar
                        </button>
                    </div>
                </div>

                <!-- Cuerpo con Scroll -->
                <div class="p-4 overflow-y-auto space-y-3 flex-1 bg-white">

                    <!-- Estado: Cargando -->
                    <div x-show="cargando" class="py-12 flex flex-col items-center justify-center space-y-2.5 text-indigo-700">
                        <svg class="animate-spin h-8 w-8 text-indigo-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path>
                        </svg>
                        <span class="text-xs font-bold uppercase tracking-wider text-slate-600">
                            Consultando Central de Deudores del BCRA (Actual, Historial 24m y Cheques)...
                        </span>
                    </div>

                    <!-- Estado: Error -->
                    <div x-show="!cargando && errorMensaje" class="p-3 bg-rose-50 border border-rose-300 rounded-md text-rose-800 text-xs space-y-1">
                        <div class="font-black uppercase flex items-center gap-1.5">
                            <span>⚠️ No se pudo completar la consulta</span>
                        </div>
                        <p class="text-[11px]" x-text="errorMensaje"></p>
                    </div>

                    <!-- Feedback de Novedad Asentada -->
                    <div x-show="!cargando && mensajeExitoAccion" class="p-2.5 bg-emerald-50 border border-emerald-300 rounded-md text-emerald-800 text-xs font-semibold">
                        <span x-text="mensajeExitoAccion"></span>
                    </div>

                    <!-- Resultados BCRA -->
                    <template x-if="!cargando && datos && datos.exito">
                        <div class="space-y-3">

                            <!-- Banner Semáforo de Riesgo -->
                            <div class="p-3 rounded-md border-2 shadow-sm space-y-2"
                                 :class="clasesBannerRiesgo(datos.resumen.nivel_riesgo)">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-black uppercase px-2 py-0.5 rounded border"
                                              :class="clasesChipRiesgo(datos.resumen.nivel_riesgo)"
                                              x-text="datos.resumen.etiqueta_riesgo"></span>
                                        <span class="text-xs font-bold uppercase text-slate-800"
                                              x-show="datos.denominacion"
                                              x-text="'BCRA: ' + datos.denominacion"></span>
                                    </div>
                                    <span class="text-[10px] font-mono text-slate-600">
                                        CUIT: <strong x-text="datos.cuit_formateado"></strong> &bull;
                                        Últ. período: <strong x-text="datos.periodo_actual"></strong> &bull;
                                        Consultado: <span x-text="datos.consultado_en"></span>
                                    </span>
                                </div>

                                <p class="text-xs font-medium text-slate-700" x-text="datos.resumen.resumen_texto"></p>

                                <!-- Lista de Alertas de Morosidad / Irregularidades (> Sit. 1) -->
                                <template x-if="datos.resumen.alertas && datos.resumen.alertas.length > 0">
                                    <ul class="pt-1.5 border-t border-black/10 space-y-1 text-[11px] font-bold">
                                        <template x-for="(alerta, idx) in datos.resumen.alertas" :key="idx">
                                            <li class="flex items-start gap-1.5">
                                                <span class="shrink-0">⚠️</span>
                                                <span x-text="alerta"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                            </div>

                            <!-- Cinta KPI Financiera BCRA -->
                            <div class="grid grid-cols-2 lg:grid-cols-5 gap-2">
                                <div class="bg-white p-2 rounded-md border border-slate-200 shadow-sm flex flex-col justify-between">
                                    <span class="text-[9px] font-bold text-slate-500 uppercase">Situación Actual</span>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-black font-mono border"
                                              :class="clasesSituacion(datos.resumen.peor_situacion_actual)"
                                              x-text="'SIT. ' + datos.resumen.peor_situacion_actual"></span>
                                        <span class="text-[10px] font-bold text-slate-700 truncate" x-text="datos.resumen.peor_situacion_actual_label"></span>
                                    </div>
                                </div>

                                <div class="bg-white p-2 rounded-md border border-slate-200 shadow-sm flex flex-col justify-between">
                                    <span class="text-[9px] font-bold text-slate-500 uppercase">Peor Histórica (24m)</span>
                                    <div class="mt-1 flex items-center gap-1.5">
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-black font-mono border"
                                              :class="clasesSituacion(datos.resumen.peor_situacion_historica)"
                                              x-text="'SIT. ' + datos.resumen.peor_situacion_historica"></span>
                                        <span class="text-[10px] font-bold text-slate-700 truncate" x-text="datos.resumen.peor_situacion_historica_label"></span>
                                    </div>
                                </div>

                                <div class="bg-white p-2 rounded-md border border-slate-200 shadow-sm flex flex-col justify-between">
                                    <span class="text-[9px] font-bold text-slate-500 uppercase">Deuda Total Actual</span>
                                    <span class="font-mono font-black text-slate-900 text-sm tabular-nums mt-0.5"
                                          x-text="'$ ' + formatDinero(datos.resumen.total_deuda_actual)"></span>
                                    <span class="text-[8px] text-slate-400" x-text="datos.resumen.entidades_actuales_total + ' entidad(es) informadas'"></span>
                                </div>

                                <div class="p-2 rounded-md border shadow-sm flex flex-col justify-between"
                                     :class="datos.resumen.total_deuda_en_mora > 0 ? 'bg-rose-50 border-rose-300' : 'bg-white border-slate-200'">
                                    <span class="text-[9px] font-bold uppercase"
                                          :class="datos.resumen.total_deuda_en_mora > 0 ? 'text-rose-700' : 'text-slate-500'">
                                        Deuda en Mora (&gt; Sit. 1)
                                    </span>
                                    <span class="font-mono font-black text-sm tabular-nums mt-0.5"
                                          :class="datos.resumen.total_deuda_en_mora > 0 ? 'text-rose-700' : 'text-emerald-700'"
                                          x-text="'$ ' + formatDinero(datos.resumen.total_deuda_en_mora)"></span>
                                    <span class="text-[8px] text-slate-500"
                                          x-text="datos.resumen.entidades_irregulares_actual + ' entidad(es) fuera de Sit. 1'"></span>
                                </div>

                                <div class="p-2 rounded-md border shadow-sm flex flex-col justify-between"
                                     :class="datos.resumen.cheques_impagos_cantidad > 0 ? 'bg-amber-50 border-amber-300' : 'bg-blue-900 border-blue-950 text-white'">
                                    <span class="text-[9px] font-bold uppercase"
                                          :class="datos.resumen.cheques_impagos_cantidad > 0 ? 'text-amber-800' : 'text-blue-200'">
                                        Cheques Rechazados
                                    </span>
                                    <span class="font-mono font-black text-sm tabular-nums mt-0.5"
                                          :class="datos.resumen.cheques_impagos_cantidad > 0 ? 'text-rose-700' : 'text-white'"
                                          x-text="datos.resumen.cheques_total_cantidad + ' (' + datos.resumen.cheques_impagos_cantidad + ' imp.)'"></span>
                                    <span class="text-[8px] font-mono"
                                          :class="datos.resumen.cheques_impagos_cantidad > 0 ? 'text-amber-900' : 'text-blue-200'"
                                          x-text="'$ ' + formatDinero(datos.resumen.cheques_total_monto)"></span>
                                </div>
                            </div>

                            <!-- Pestañas de Detalle -->
                            <div class="flex items-center justify-between border-b border-slate-200">
                                <div class="flex space-x-1">
                                    <button type="button" @click="tabActiva = 'actual'"
                                            :class="tabActiva === 'actual' ? 'bg-blue-800 text-white border-blue-800' : 'bg-slate-100 text-slate-600 border-slate-200 hover:bg-slate-200'"
                                            class="px-3 py-1.5 rounded-t-md border border-b-0 text-[10px] font-bold uppercase tracking-wider transition cursor-pointer">
                                        Deuda Actual (<span x-text="datos.entidades_actuales.length"></span>)
                                    </button>
                                    <button type="button" @click="tabActiva = 'historial'"
                                            :class="tabActiva === 'historial' ? 'bg-blue-800 text-white border-blue-800' : 'bg-slate-100 text-slate-600 border-slate-200 hover:bg-slate-200'"
                                            class="px-3 py-1.5 rounded-t-md border border-b-0 text-[10px] font-bold uppercase tracking-wider transition cursor-pointer">
                                        Historial 24 Meses (<span x-text="datos.historial.length"></span>)
                                    </button>
                                    <button type="button" @click="tabActiva = 'cheques'"
                                            :class="tabActiva === 'cheques' ? 'bg-blue-800 text-white border-blue-800' : 'bg-slate-100 text-slate-600 border-slate-200 hover:bg-slate-200'"
                                            class="px-3 py-1.5 rounded-t-md border border-b-0 text-[10px] font-bold uppercase tracking-wider transition cursor-pointer">
                                        Cheques Rechazados (<span x-text="datos.cheques_rechazados.length"></span>)
                                    </button>
                                </div>
                                <span class="text-[9px] text-slate-400 italic hidden sm:inline">
                                    * Montos de deuda informados por el BCRA expresados en pesos (miles × 1.000).
                                </span>
                            </div>

                            <!-- TAB 1: DEUDA ACTUAL POR ENTIDAD -->
                            <div x-show="tabActiva === 'actual'" class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                                <div class="overflow-x-auto">
                                    <table class="w-full text-left border-collapse font-sans text-xs">
                                        <thead>
                                            <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                                                <th class="py-1.5 px-3 border-r border-slate-200">Entidad Financiera</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 text-center w-36">Situación</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 text-right w-28">Monto ($)</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 text-center w-24">Días Atraso</th>
                                                <th class="py-1.5 px-3">Observaciones / Alertas</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200">
                                            <template x-for="(ent, i) in datos.entidades_actuales" :key="i">
                                                <tr :class="ent.es_irregular ? 'bg-rose-50/70 hover:bg-rose-100/80' : 'bg-white hover:bg-blue-50/40'" class="transition-colors">
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 font-bold text-slate-800 uppercase text-[11px]" x-text="ent.entidad"></td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center">
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase border font-mono"
                                                              :class="clasesSituacion(ent.situacion)"
                                                              x-text="'SIT. ' + ent.situacion + ' — ' + ent.situacion_label"></span>
                                                    </td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-right font-mono font-bold tabular-nums text-slate-900"
                                                        x-text="'$ ' + formatDinero(ent.monto_pesos)"></td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center font-mono font-bold tabular-nums"
                                                        :class="ent.dias_atraso > 30 ? 'text-rose-700' : 'text-slate-600'"
                                                        x-text="ent.dias_atraso + ' d'"></td>
                                                    <td class="py-1.5 px-3 text-[10px]">
                                                        <div class="flex flex-wrap gap-1">
                                                            <template x-if="ent.proceso_judicial">
                                                                <span class="px-1.5 py-0.5 rounded bg-rose-700 text-white font-black uppercase text-[8px]">Proceso Judicial</span>
                                                            </template>
                                                            <template x-if="ent.situacion_juridica">
                                                                <span class="px-1.5 py-0.5 rounded bg-rose-600 text-white font-black uppercase text-[8px]">Sit. Jurídica</span>
                                                            </template>
                                                            <template x-if="ent.irrec_disp_tecnica">
                                                                <span class="px-1.5 py-0.5 rounded bg-red-900 text-white font-black uppercase text-[8px]">Irrec. Disp. Téc.</span>
                                                            </template>
                                                            <template x-if="ent.refinanciaciones">
                                                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 font-bold uppercase text-[8px]">Refinanciado</span>
                                                            </template>
                                                            <template x-if="ent.recategorizacion_oblig">
                                                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 border border-amber-300 font-bold uppercase text-[8px]">Recat. Oblig.</span>
                                                            </template>
                                                            <template x-if="ent.en_revision">
                                                                <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-700 font-bold uppercase text-[8px]">En Revisión</span>
                                                            </template>
                                                            <template x-if="!ent.proceso_judicial && !ent.situacion_juridica && !ent.irrec_disp_tecnica && !ent.refinanciaciones && !ent.recategorizacion_oblig && !ent.en_revision">
                                                                <span class="text-slate-400 italic" x-text="ent.situacion <= 1 ? 'Sin observaciones' : ent.situacion_detalle"></span>
                                                            </template>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </template>
                                            <template x-if="datos.entidades_actuales.length === 0">
                                                <tr>
                                                    <td colspan="5" class="py-6 text-center text-slate-400 italic bg-slate-50">
                                                        No registra deudas vigentes informadas en el último período del BCRA.
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- TAB 2: HISTORIAL 24 MESES -->
                            <div x-show="tabActiva === 'historial'" class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                                <div class="overflow-x-auto max-h-80 overflow-y-auto">
                                    <table class="w-full text-left border-collapse font-sans text-xs">
                                        <thead class="sticky top-0 z-10">
                                            <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-24 text-center">Período</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-36 text-center">Peor Situación</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-24 text-center">Entidades</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-28 text-right">Deuda Total ($)</th>
                                                <th class="py-1.5 px-3">Detalle por Entidad</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200">
                                            <template x-for="(per, pIdx) in datos.historial" :key="pIdx">
                                                <tr :class="per.peor_situacion >= 2 ? 'bg-rose-50/70 hover:bg-rose-100/80' : 'bg-white hover:bg-blue-50/40'" class="transition-colors">
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center font-mono font-bold text-slate-800" x-text="per.periodo_formateado"></td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center">
                                                        <span class="inline-block px-1.5 py-0.5 rounded text-[9px] font-black uppercase border font-mono"
                                                              :class="clasesSituacion(per.peor_situacion)"
                                                              x-text="'SIT. ' + per.peor_situacion + ' — ' + per.situacion_label"></span>
                                                    </td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center font-mono text-[11px]">
                                                        <span class="font-bold text-slate-700" x-text="per.cantidad_entidades"></span>
                                                        <template x-if="per.cant_irregulares > 0">
                                                            <span class="text-rose-700 font-black" x-text="' (' + per.cant_irregulares + ' mora)'"></span>
                                                        </template>
                                                    </td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-right font-mono font-bold tabular-nums text-slate-900"
                                                        x-text="'$ ' + formatDinero(per.total_pesos)"></td>
                                                    <td class="py-1.5 px-3 text-[10px]">
                                                        <div class="flex flex-wrap gap-1">
                                                            <template x-for="(e, eIdx) in per.entidades" :key="eIdx">
                                                                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded border text-[9px]"
                                                                      :class="e.situacion >= 2 ? 'bg-rose-100 border-rose-300 text-rose-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'">
                                                                    <span class="uppercase truncate max-w-[160px]" x-text="e.entidad"></span>
                                                                    <span class="font-mono font-black" x-text="'[S' + e.situacion + ']'"></span>
                                                                    <span class="font-mono" x-text="'$' + formatDinero(e.monto_pesos)"></span>
                                                                </span>
                                                            </template>
                                                        </div>
                                                    </td>
                                                </tr>
                                            </template>
                                            <template x-if="datos.historial.length === 0">
                                                <tr>
                                                    <td colspan="5" class="py-6 text-center text-slate-400 italic bg-slate-50">
                                                        Sin historial crediticio registrado en los últimos 24 meses en el BCRA.
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- TAB 3: CHEQUES RECHAZADOS -->
                            <div x-show="tabActiva === 'cheques'" class="bg-white rounded-md border border-slate-300 shadow-sm overflow-hidden">
                                <div class="overflow-x-auto max-h-80 overflow-y-auto">
                                    <table class="w-full text-left border-collapse font-sans text-xs">
                                        <thead>
                                            <tr class="bg-slate-100 text-slate-700 font-bold uppercase tracking-wider text-[10px] border-b border-slate-300">
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-28">N° Cheque</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-24 text-center">Fecha Rech.</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200">Causal / Entidad</th>
                                                <th class="py-1.5 px-3 border-r border-slate-200 w-28 text-right">Monto ($)</th>
                                                <th class="py-1.5 px-3 text-center w-36">Estado Pago / Multa</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-slate-200">
                                            <template x-for="(ch, cIdx) in datos.cheques_rechazados" :key="cIdx">
                                                <tr :class="!ch.fecha_pago ? 'bg-rose-50/70 hover:bg-rose-100/80' : 'bg-white hover:bg-blue-50/40'" class="transition-colors">
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 font-mono font-bold text-slate-800" x-text="ch.nro_cheque"></td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-center font-mono text-[10px]" x-text="ch.fecha_rechazo || '-'"></td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60">
                                                        <div class="font-bold text-slate-800 text-[11px] uppercase" x-text="ch.causal"></div>
                                                        <div class="text-[9px] text-slate-500 font-mono" x-text="'Entidad cód.: ' + ch.entidad"></div>
                                                    </td>
                                                    <td class="py-1.5 px-3 border-r border-slate-200/60 text-right font-mono font-bold tabular-nums text-slate-900"
                                                        x-text="'$ ' + formatDinero(ch.monto)"></td>
                                                    <td class="py-1.5 px-3 text-center">
                                                        <template x-if="!ch.fecha_pago">
                                                            <span class="px-1.5 py-0.5 rounded bg-rose-700 text-white font-black uppercase text-[9px]">IMPAGO</span>
                                                        </template>
                                                        <template x-if="ch.fecha_pago">
                                                            <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 border border-emerald-200 font-bold text-[9px]" x-text="'Pagado ' + ch.fecha_pago"></span>
                                                        </template>
                                                        <template x-if="ch.estado_multa">
                                                            <div class="text-[8px] font-bold text-amber-800 mt-0.5 uppercase" x-text="'Multa: ' + ch.estado_multa"></div>
                                                        </template>
                                                    </td>
                                                </tr>
                                            </template>
                                            <template x-if="datos.cheques_rechazados.length === 0">
                                                <tr>
                                                    <td colspan="5" class="py-6 text-center text-emerald-700 font-bold bg-emerald-50/40">
                                                        ✓ No registra cheques rechazados en el BCRA.
                                                    </td>
                                                </tr>
                                            </template>
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Referencia de Escala BCRA -->
                            <div class="p-2 bg-slate-50 rounded border border-slate-200 text-[9px] text-slate-500 flex flex-wrap gap-x-3 gap-y-1">
                                <span class="font-bold text-slate-700 uppercase">Escala BCRA:</span>
                                <span><strong class="text-emerald-700">1:</strong> Normal (≤31d)</span>
                                <span><strong class="text-amber-700">2:</strong> Seg. Especial (31-90d)</span>
                                <span><strong class="text-orange-700">3:</strong> Con Problemas (90-180d)</span>
                                <span><strong class="text-rose-700">4:</strong> Alto Riesgo (180d-1a)</span>
                                <span><strong class="text-red-800">5:</strong> Irrecuperable (&gt;1a)</span>
                                <span><strong class="text-red-900">6:</strong> Irrec. Disp. Técnica</span>
                            </div>
                        </div>
                    </template>
                </div>

                <!-- Footer Modal -->
                <div class="bg-slate-50 border-t border-slate-200 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 shrink-0">
                    <div>
                        <button type="button" x-show="datos && datos.exito" @click="asentarEnNovedades()" :disabled="asentando"
                                class="bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[11px] py-1.5 px-3.5 rounded uppercase tracking-wider transition shadow-sm disabled:opacity-50 cursor-pointer">
                            <span x-show="!asentando">📝 Asentar Resultado en Novedades del Legajo</span>
                            <span x-show="asentando">Guardando novedad...</span>
                        </button>
                    </div>
                    <button type="button" @click="cerrarModal()"
                            class="bg-slate-200 hover:bg-slate-300 text-slate-700 font-bold text-[11px] py-1.5 px-4 rounded uppercase tracking-wider transition cursor-pointer">
                        Cerrar
                    </button>
                </div>
            </div>
        </div>
    </div>
    </div>

    <script>
        function bcraLegajoModal() {
            return {
                modalAbierto: false,
                cargando: false,
                asentando: false,
                cuitInput: '{{ preg_replace("/[^0-9]/", "", (string) ($cliente->cuit ?? "")) }}',
                cuitMostrado: '{{ $cliente->cuit ?? "No registrado" }}',
                guardarCuit: {{ empty($cliente->cuit) ? 'true' : 'false' }},
                datos: null,
                errorMensaje: '',
                mensajeExitoAccion: '',
                tabActiva: 'actual',

                abrirModal() {
                    this.modalAbierto = true;
                    this.errorMensaje = '';
                    this.mensajeExitoAccion = '';
                    const limpio = (this.cuitInput || '').replace(/[^0-9]/g, '');
                    if (limpio.length === 11 && !this.datos) {
                        this.consultar(false);
                    }
                },

                cerrarModal() {
                    this.modalAbierto = false;
                },

                async consultar(forzar = false, registrarNovedad = false) {
                    const limpio = (this.cuitInput || '').replace(/[^0-9]/g, '');
                    if (limpio.length !== 11) {
                        this.errorMensaje = 'Ingrese un CUIT/CUIL válido de 11 dígitos numéricos (sin guiones ni espacios) para consultar en el BCRA.';
                        return;
                    }

                    if (registrarNovedad) {
                        this.asentando = true;
                    } else {
                        this.cargando = true;
                        this.errorMensaje = '';
                        this.mensajeExitoAccion = '';
                    }

                    try {
                        const res = await fetch('{{ route("clientes.consultar-bcra", $cliente->id) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            },
                            body: JSON.stringify({
                                cuit: limpio,
                                forzar: !!forzar,
                                guardar_cuit: !!this.guardarCuit,
                                registrar_novedad: !!registrarNovedad,
                            }),
                        });

                        const data = await res.json();
                        if (!res.ok || !data.exito) {
                            this.errorMensaje = data.error || data.message || 'No se pudo obtener respuesta de la API del BCRA.';
                            if (!registrarNovedad) this.datos = null;
                        } else {
                            this.datos = data;
                            if (data.cuit_guardado) {
                                this.cuitMostrado = data.cuit;
                                this.guardarCuit = false;
                            }
                            if (data.novedad_registrada) {
                                this.mensajeExitoAccion = '✓ Consulta BCRA asentada correctamente en el historial de novedades del legajo. Recargue la página para verla en el panel lateral.';
                            }
                        }
                    } catch (err) {
                        this.errorMensaje = 'Error de comunicación con el servidor: ' + err.message;
                    } finally {
                        this.cargando = false;
                        this.asentando = false;
                    }
                },

                asentarEnNovedades() {
                    this.consultar(false, true);
                },

                formatDinero(val) {
                    return Number(val || 0).toLocaleString('es-AR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                },

                clasesSituacion(sit) {
                    const n = parseInt(sit, 10) || 0;
                    if (n === 1) return 'bg-emerald-100 text-emerald-800 border-emerald-300';
                    if (n === 2) return 'bg-amber-100 text-amber-900 border-amber-300';
                    if (n === 3) return 'bg-orange-100 text-orange-900 border-orange-300';
                    if (n >= 4) return 'bg-rose-700 text-white border-rose-800';
                    return 'bg-slate-100 text-slate-600 border-slate-300';
                },

                clasesBannerRiesgo(nivel) {
                    if (nivel === 'ALTO_RIESGO') return 'bg-rose-50 border-rose-400 text-rose-900';
                    if (nivel === 'MOROSIDAD_MODERADA') return 'bg-orange-50 border-orange-400 text-orange-900';
                    if (nivel === 'ALERTA_HISTORICA') return 'bg-amber-50 border-amber-400 text-amber-900';
                    if (nivel === 'NORMAL') return 'bg-emerald-50 border-emerald-400 text-emerald-900';
                    return 'bg-slate-50 border-slate-300 text-slate-800';
                },

                clasesChipRiesgo(nivel) {
                    if (nivel === 'ALTO_RIESGO') return 'bg-rose-700 text-white border-rose-800';
                    if (nivel === 'MOROSIDAD_MODERADA') return 'bg-orange-600 text-white border-orange-700';
                    if (nivel === 'ALERTA_HISTORICA') return 'bg-amber-500 text-white border-amber-600';
                    if (nivel === 'NORMAL') return 'bg-emerald-600 text-white border-emerald-700';
                    return 'bg-slate-600 text-white border-slate-700';
                },
            };
        }
    </script>
</x-app-layout>