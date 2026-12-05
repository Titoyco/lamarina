<x-app-layout>
    <div class="max-w-4xl mx-auto py-3 space-y-4">
        <!-- Header -->
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-200 dark:border-slate-800">
            <div class="flex items-center gap-3">
                <a href="{{ route('sistema.index') }}" class="p-2 rounded-lg bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 hover:bg-slate-50">
                    ←
                </a>
                <div>
                    <h1 class="text-lg font-black text-slate-900 dark:text-white uppercase tracking-tight flex items-center gap-2">
                        <span>📧 Configuración de Correo (Gmail)</span>
                        @if($configurado)
                            <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-emerald-100 text-emerald-800 border border-emerald-300">✓ Activo</span>
                        @else
                            <span class="px-2 py-0.5 rounded text-[10px] font-black uppercase bg-amber-100 text-amber-800 border border-amber-300">Pendiente</span>
                        @endif
                    </h1>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Configurá la cuenta de Gmail de la empresa para enviar las facturas electrónicas en PDF directamente a los clientes.
                    </p>
                </div>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 bg-emerald-50 dark:bg-emerald-950/60 border-l-4 border-emerald-500 rounded-r-lg text-emerald-800 dark:text-emerald-200 text-xs font-bold">
                {{ session('success') }}
            </div>
        @endif

        @if(session('error'))
            <div class="p-3 bg-rose-50 dark:bg-rose-950/60 border-l-4 border-rose-500 rounded-r-lg text-rose-800 dark:text-rose-200 text-xs font-bold">
                {{ session('error') }}
            </div>
        @endif

        <!-- Guía rápida Gmail App Password -->
        <div class="p-3.5 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800 text-xs text-sky-900 dark:text-sky-100 space-y-1">
            <div class="font-black uppercase text-[11px]">ℹ️ ¿Cómo obtener la Contraseña de Aplicación de Gmail? (1 minuto)</div>
            <ol class="list-decimal list-inside space-y-0.5 text-[11px]">
                <li>Ingresá con el Gmail de la empresa a <strong>Cuenta de Google → Seguridad</strong> y asegurate de tener activa la <strong>Verificación en 2 pasos</strong>.</li>
                <li>Entrá a <strong>Contraseñas de aplicaciones</strong> (<span class="font-mono">myaccount.google.com/apppasswords</span>), creá una llamada <em>"Sistema La Marina"</em> y copiá la clave de 16 letras.</li>
                <li>Pegala abajo en <strong>Contraseña de Aplicación</strong> (no uses tu clave normal de Gmail; Google exige Contraseña de Aplicación para envíos SMTP).</li>
            </ol>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <!-- Formulario Principal -->
            <form action="{{ route('sistema.correo.update') }}" method="POST"
                  class="lg:col-span-2 bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm space-y-3">
                @csrf

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Cuenta de Gmail de la Empresa *
                        </label>
                        <input type="email" name="username" value="{{ old('username', $config['username']) }}" required
                               placeholder="ej: ventas.lamarina@gmail.com"
                               class="w-full text-xs font-mono py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Contraseña de Aplicación Gmail (16 caracteres) {{ $config['has_password'] ? '(dejar vacía para mantener la actual)' : '*' }}
                        </label>
                        <input type="password" name="password" value="" {{ $config['has_password'] ? '' : 'required' }}
                               placeholder="{{ $config['has_password'] ? '•••••••••••••••• (guardada y cifrada)' : 'xxxx xxxx xxxx xxxx' }}"
                               class="w-full text-xs font-mono py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Nombre Remitente *
                        </label>
                        <input type="text" name="from_name" value="{{ old('from_name', $config['from_name']) }}" required
                               placeholder="La Marina"
                               class="w-full text-xs py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>

                    <div>
                        <label class="block text-[11px] font-black uppercase text-slate-700 dark:text-slate-200 mb-1">
                            Email Remitente (From)
                        </label>
                        <input type="email" name="from_address" value="{{ old('from_address', $config['from_address']) }}"
                               placeholder="Mismo que la cuenta Gmail"
                               class="w-full text-xs font-mono py-2 px-3 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>
                </div>

                <div class="pt-2 border-t border-slate-100 dark:border-slate-700 grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Servidor SMTP</label>
                        <input type="text" name="host" value="{{ old('host', $config['host']) }}" required
                               class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Puerto</label>
                        <input type="number" name="port" value="{{ old('port', $config['port']) }}" required
                               class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Seguridad</label>
                        <select name="encryption" class="w-full text-xs font-mono py-1.5 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-slate-50 dark:bg-slate-900 text-slate-800 dark:text-slate-200">
                            <option value="tls" {{ old('encryption', $config['encryption']) === 'tls' ? 'selected' : '' }}>TLS (587 - Gmail)</option>
                            <option value="ssl" {{ old('encryption', $config['encryption']) === 'ssl' ? 'selected' : '' }}>SSL (465)</option>
                            <option value="none" {{ old('encryption', $config['encryption']) === 'none' ? 'selected' : '' }}>Sin cifrado</option>
                        </select>
                    </div>
                </div>

                <div class="flex justify-end pt-2">
                    <button type="submit" class="px-5 py-2 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-black text-xs uppercase shadow-sm cursor-pointer">
                        💾 Guardar Configuración
                    </button>
                </div>
            </form>

            <!-- Prueba de Envío -->
            <div class="bg-white dark:bg-slate-800 rounded-xl border border-slate-200 dark:border-slate-700 p-4 shadow-sm space-y-3">
                <h2 class="text-xs font-black uppercase text-slate-800 dark:text-white">✉️ Probar Envío Real</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    Guardá primero tus datos de Gmail y mandá un mail de prueba para verificar que sale sin errores.
                </p>
                <form action="{{ route('sistema.correo.probar') }}" method="POST" class="space-y-2.5">
                    @csrf
                    <div>
                        <label class="block text-[10px] font-bold uppercase text-slate-600 dark:text-slate-300 mb-1">Enviar prueba a:</label>
                        <input type="email" name="email_destino" required
                               value="{{ old('email_destino', $config['username']) }}"
                               placeholder="tu-correo@gmail.com"
                               class="w-full text-xs font-mono py-2 px-2.5 rounded-lg border-slate-300 dark:border-slate-600 bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                    </div>
                    <button type="submit" {{ $configurado ? '' : 'disabled' }}
                            class="w-full py-2 px-3 rounded-lg font-black text-xs uppercase transition {{ $configurado ? 'bg-emerald-600 hover:bg-emerald-700 text-white shadow-sm cursor-pointer' : 'bg-slate-200 text-slate-400 cursor-not-allowed' }}">
                        🚀 Enviar Correo de Prueba
                    </button>
                </form>
                @if($config['updated_at'])
                    <p class="text-[10px] text-slate-400 pt-2 border-t border-slate-100 dark:border-slate-700">
                        Última actualización: {{ \Carbon\Carbon::parse($config['updated_at'])->format('d/m/Y H:i') }}
                    </p>
                @endif
            </div>
        </div>
    </div>
</x-app-layout>
