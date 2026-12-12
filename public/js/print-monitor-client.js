/**
 * Cliente unificado del Monitor de Impresión La Marina (HTTP :8585 / HTTPS :8586)
 * Permite elegir por cada tipo de comprobante si imprime vía Servicio Propio (Monitor)
 * o mediante el diálogo clásico de impresión de Windows (window.print).
 */
(function (window) {
    'use strict';

    const STORAGE_KEY = 'lamarina_print_config_v1';

    const DEFAULT_CONFIG = {
        host: '127.0.0.1',
        puerto_http: 8585,
        puerto_https: 8586,
        fallback_windows: true,
        rutas: {
            etiquetas: 'windows',        // 'monitor' | 'windows'
            facturas_a4: 'windows',      // 'monitor' | 'windows'
            facturas_ticket: 'windows',  // 'monitor' | 'windows'
            pagares: 'windows',          // 'monitor' | 'windows'
            recibos: 'windows',          // 'monitor' | 'windows'
            cierre_z: 'windows',         // 'monitor' | 'windows'
            fiscal_hasar: 'monitor',     // 'monitor' | 'windows'
        }
    };

    function getConfig() {
        try {
            const raw = window.localStorage.getItem(STORAGE_KEY);
            if (!raw) return JSON.parse(JSON.stringify(DEFAULT_CONFIG));
            const parsed = JSON.parse(raw);
            return {
                host: parsed.host || DEFAULT_CONFIG.host,
                puerto_http: parseInt(parsed.puerto_http, 10) || DEFAULT_CONFIG.puerto_http,
                puerto_https: parseInt(parsed.puerto_https, 10) || DEFAULT_CONFIG.puerto_https,
                fallback_windows: parsed.fallback_windows !== false,
                rutas: Object.assign({}, DEFAULT_CONFIG.rutas, parsed.rutas || {}),
            };
        } catch (e) {
            return JSON.parse(JSON.stringify(DEFAULT_CONFIG));
        }
    }

    function saveConfig(cfg) {
        const merged = {
            host: (cfg.host || DEFAULT_CONFIG.host).trim(),
            puerto_http: parseInt(cfg.puerto_http, 10) || DEFAULT_CONFIG.puerto_http,
            puerto_https: parseInt(cfg.puerto_https, 10) || DEFAULT_CONFIG.puerto_https,
            fallback_windows: cfg.fallback_windows !== false,
            rutas: Object.assign({}, DEFAULT_CONFIG.rutas, cfg.rutas || {}),
        };
        window.localStorage.setItem(STORAGE_KEY, JSON.stringify(merged));
        return merged;
    }

    function getBaseUrls() {
        const cfg = getConfig();
        const httpUrl = `http://${cfg.host}:${cfg.puerto_http}`;
        const httpsUrl = `https://${cfg.host}:${cfg.puerto_https}`;
        // En Chrome/Edge/Brave, http://127.0.0.1 es "potentially trustworthy" incluso desde HTTPS,
        // por lo que intentamos HTTP local primero (evita errores de certificado autofirmado) y HTTPS como respaldo.
        return [httpUrl, httpsUrl];
    }

    function getMonitorPageUrl() {
        const cfg = getConfig();
        return `http://${cfg.host}:${cfg.puerto_http}/`;
    }

    async function requestMonitor(path, options) {
        const urls = getBaseUrls();
        let lastErr = null;
        for (const base of urls) {
            try {
                const controller = new AbortController();
                const timeoutMs = (options && options.timeoutMs) || 15000;
                const timer = setTimeout(() => controller.abort(), timeoutMs);
                const res = await fetch(base + path, Object.assign({
                    signal: controller.signal,
                    headers: { 'Content-Type': 'application/json; charset=utf-8' },
                }, options || {}));
                clearTimeout(timer);

                const data = await res.json().catch(() => ({}));
                if (!res.ok || data.exito === false) {
                    const err = new Error(data.mensaje || `Error HTTP ${res.status}`);
                    err.fromMonitor = true;
                    err.codigo = data.codigo || null;
                    err.disponible = data.disponible;
                    err.status = res.status;
                    err.data = data;
                    throw err;
                }
                return { base, data };
            } catch (e) {
                if (e && e.fromMonitor) {
                    throw e; // El monitor respondió con un error de impresora/negocio: no reintentar otro protocolo
                }
                lastErr = e;
            }
        }
        const errConn = new Error('No se pudo conectar con La Marina Print Monitor (verifique que LaMarina-PrintMonitor.exe esté abierto en esta PC).');
        errConn.connectionError = true;
        errConn.cause = lastErr;
        throw errConn;
    }

    function tieneConfigGuardada() {
        try {
            return window.localStorage.getItem(STORAGE_KEY) !== null;
        } catch (e) {
            return false;
        }
    }

    function usaMonitor(tipoDoc) {
        const cfg = getConfig();
        return (cfg.rutas && cfg.rutas[tipoDoc]) === 'monitor';
    }

    /**
     * Determina si debe auto-imprimirse un documento por el Monitor Local cuando éste está activo:
     * - Si el usuario guardó una configuración en /sistema/impresion:
     *     - 'monitor' => true (si el canal no está en 'ninguna')
     *     - 'windows' => false (respeta elección explícita del usuario)
     * - Si el usuario aún no guardó preferencias en localStorage pero el Monitor está corriendo
     *   y tiene el canal configurado y disponible => true (funciona automáticamente apenas se activa el Monitor).
     */
    function debeAutoImprimirMonitor(tipoDoc, canalMonitor, estadoMonitor) {
        if (!estadoMonitor || !estadoMonitor.canales) return false;
        const canal = estadoMonitor.canales[canalMonitor];
        if (!canal || canal.modo_conexion === 'ninguna' || canal.habilitada === false) {
            return false;
        }
        if (tieneConfigGuardada()) {
            return usaMonitor(tipoDoc);
        }
        return !!canal.disponible;
    }

    function capturarHtmlDeDocumento(doc, formato) {
        const clone = doc.documentElement.cloneNode(true);

        // 1. Incrustar imágenes ya cargadas (logos, códigos QR) como data:image/png;base64
        // para que el motor PDF local renderice 100% offline en <150ms (0 peticiones HTTPS externas).
        try {
            const liveImgs = Array.from(doc.querySelectorAll('img'));
            const cloneImgs = Array.from(clone.querySelectorAll('img'));
            if (liveImgs.length > 0 && liveImgs.length === cloneImgs.length) {
                const canvas = document.createElement('canvas');
                const ctx = canvas.getContext('2d');
                for (let i = 0; i < liveImgs.length; i++) {
                    const im = liveImgs[i];
                    const cim = cloneImgs[i];
                    const src = cim.getAttribute('src') || '';
                    if (!src || src.startsWith('data:')) continue;
                    if (im.complete && im.naturalWidth > 0 && im.naturalHeight > 0 && im.naturalWidth <= 1600) {
                        try {
                            canvas.width = im.naturalWidth;
                            canvas.height = im.naturalHeight;
                            ctx.clearRect(0, 0, canvas.width, canvas.height);
                            ctx.drawImage(im, 0, 0);
                            const dataUrl = canvas.toDataURL('image/png');
                            if (dataUrl && dataUrl.startsWith('data:image/')) {
                                cim.setAttribute('src', dataUrl);
                                cim.removeAttribute('srcset');
                                continue;
                            }
                        } catch (_) {}
                    }
                    if (src.startsWith('/')) {
                        cim.setAttribute('src', window.location.origin + src);
                    }
                }
            }
        } catch (_) {}

        // 2. Incrustar hojas de estilo CSS locales ya cargadas en memoria (elimina descargas CSS en el Monitor)
        let cssIncrustado = '';
        try {
            const sheets = Array.from(doc.styleSheets || []);
            for (const sheet of sheets) {
                if (!sheet.href) continue; // Los <style> inline ya están en el clon
                try {
                    const rules = Array.from(sheet.cssRules || []);
                    if (rules.length > 0) {
                        cssIncrustado += rules.map(r => r.cssText).join('\n') + '\n';
                    }
                } catch (_) {}
            }
        } catch (_) {}

        // Remover toolbars de pantalla, botones no-print y scripts antes de enviar al motor PDF
        clone.querySelectorAll('.no-print, .toolbar, script, [data-no-print]').forEach(el => el.remove());

        if (cssIncrustado) {
            clone.querySelectorAll('link[rel="stylesheet"]').forEach(lnk => lnk.remove());
        } else {
            const origin = window.location.origin;
            clone.querySelectorAll('link[href]').forEach(lnk => {
                const href = lnk.getAttribute('href') || '';
                if (href.startsWith('/')) lnk.setAttribute('href', origin + href);
            });
        }

        // Asegurar limpieza de padding/fondo de pantalla en el clon
        const styleFix = doc.createElement('style');
        styleFix.textContent = cssIncrustado + `
            body { background: #ffffff !important; padding: 0 !important; margin: 0 !important; }
            .no-print, .toolbar { display: none !important; }
        `;
        const head = clone.querySelector('head');
        if (head) head.appendChild(styleFix);

        return '<!DOCTYPE html>\n' + clone.outerHTML;
    }

    function capturarHtmlImprimible(formato) {
        return capturarHtmlDeDocumento(document, formato);
    }

    function mostrarAviso(mensaje, esError) {
        let el = document.getElementById('lamarina-print-toast');
        if (!el) {
            el = document.createElement('div');
            el.id = 'lamarina-print-toast';
            el.className = 'no-print';
            el.style.cssText = 'position:fixed;bottom:18px;right:18px;z-index:99999;padding:10px 16px;border-radius:10px;font-family:system-ui,sans-serif;font-size:12.5px;font-weight:700;box-shadow:0 12px 30px rgba(0,0,0,.35);max-width:420px;transition:opacity .2s;';
            document.body.appendChild(el);
        }
        el.style.background = esError ? '#9f1239' : '#065f46';
        el.style.color = '#ffffff';
        el.style.border = esError ? '1px solid #fb7185' : '1px solid #34d399';
        el.textContent = mensaje;
        el.style.display = 'block';
        clearTimeout(el._t);
        el._t = setTimeout(() => { el.style.display = 'none'; }, 4500);
    }

    async function consultarEstado(refresh, timeoutMs) {
        const q = refresh ? '?refresh=1&ping=1' : '';
        const { base, data } = await requestMonitor('/api/estado' + q, { method: 'GET', timeoutMs: timeoutMs || 8000 });
        return Object.assign({ base_url: base }, data);
    }

    async function consultarEstadoRapido(timeoutMs) {
        try {
            return await consultarEstado(false, timeoutMs || 1800);
        } catch (e) {
            return null;
        }
    }

    async function guardarCanalMonitor(canalId, canalObj) {
        const { data } = await requestMonitor('/api/config', {
            method: 'POST',
            body: JSON.stringify({ canal_id: canalId, canal: canalObj }),
        });
        return data;
    }

    async function abrirPropiedadesWindows(impresora, preferencias) {
        const { data } = await requestMonitor('/api/impresora/propiedades', {
            method: 'POST',
            body: JSON.stringify({ impresora: impresora, preferencias: !!preferencias }),
        });
        return data;
    }

    async function probarCanal(canalId) {
        const { data } = await requestMonitor('/api/prueba', {
            method: 'POST',
            body: JSON.stringify({ canal: canalId }),
            timeoutMs: 25000,
        });
        return data;
    }

    async function imprimirEtiquetas(payload) {
        const { data } = await requestMonitor('/imprimir/etiqueta', {
            method: 'POST',
            body: JSON.stringify(payload),
            timeoutMs: 20000,
        });
        return data;
    }

    async function imprimirTicket(payload) {
        const { data } = await requestMonitor('/imprimir/ticket', {
            method: 'POST',
            body: JSON.stringify(payload),
            timeoutMs: 25000,
        });
        return data;
    }

    async function imprimirDocumentoActual(opts) {
        opts = opts || {};
        const tipoDoc = opts.tipoDoc || 'facturas_a4';
        const html = opts.html || capturarHtmlImprimible(opts.formato || 'a4');
        const endpoint = (tipoDoc === 'facturas_ticket' || opts.canal === 'comandera')
            ? '/imprimir/ticket'
            : '/imprimir/documento';

        const payload = endpoint === '/imprimir/ticket'
            ? Object.assign({ titulo: opts.titulo || document.title, html: html }, opts.ticketData || {})
            : {
                titulo: opts.titulo || document.title,
                formato: opts.formato || 'a4',
                html: html,
                copias: opts.copias || 1,
            };

        const { data } = await requestMonitor(endpoint, {
            method: 'POST',
            body: JSON.stringify(payload),
            timeoutMs: 30000,
        });
        return data;
    }

    /**
     * Despachador inteligente: si el usuario configuró 'monitor' para este tipoDoc,
     * envía al Monitor Local; si eligió 'windows', llama a window.print().
     */
    async function despacharImpresion(tipoDoc, opts) {
        opts = opts || {};
        const forzarMonitor = !!opts.forzarMonitor;
        const forzarWindows = !!opts.forzarWindows;

        if (forzarWindows || (!forzarMonitor && !usaMonitor(tipoDoc))) {
            window.print();
            return { modo: 'windows', exito: true };
        }

        try {
            mostrarAviso('⏳ Enviando impresión al Monitor La Marina...', false);
            let res;
            if (tipoDoc === 'etiquetas' && opts.etiquetasPayload) {
                res = await imprimirEtiquetas(opts.etiquetasPayload);
            } else {
                res = await imprimirDocumentoActual(Object.assign({ tipoDoc: tipoDoc }, opts));
            }
            mostrarAviso('✅ ' + (res.mensaje || 'Impresión enviada correctamente.'), false);
            return { modo: 'monitor', exito: true, data: res };
        } catch (err) {
            const cfg = getConfig();
            mostrarAviso('❌ ' + err.message, true);
            const esNoDisponible = err.connectionError || ['SIN_IMPRESORA', 'IMPRESORA_NO_DISPONIBLE', 'IMPRESORA_NO_EXISTE'].includes(err.codigo);
            if (esNoDisponible && cfg.fallback_windows && !forzarMonitor) {
                if (window.confirm(err.message + '\n\n¿Desea imprimir ahora usando el diálogo clásico de Windows?')) {
                    window.print();
                    return { modo: 'windows_fallback', exito: true };
                }
            }
            return { modo: 'monitor', exito: false, codigo: err.codigo || 'ERROR', error: err.message };
        }
    }

    /**
     * Carga silenciosamente una URL imprimible de la app en un iframe oculto (para que se resuelvan
     * estilos Tailwind/CSS e imágenes QR), captura el HTML limpio y lo envía directo al Monitor.
     */
    async function imprimirDesdeUrl(tipoDoc, url, opts) {
        opts = opts || {};
        if (!url || url === '#' || url === 'about:blank') {
            throw new Error('URL de comprobante inválida.');
        }

        let targetUrl = url;
        if (targetUrl.indexOf('embed=1') === -1) {
            targetUrl += (targetUrl.indexOf('?') === -1 ? '?embed=1' : '&embed=1');
        }

        const iframe = document.createElement('iframe');
        iframe.setAttribute('aria-hidden', 'true');
        iframe.style.cssText = 'position:fixed;left:-9999px;top:0;width:920px;height:1280px;visibility:hidden;pointer-events:none;border:0;';

        try {
            await new Promise((resolve, reject) => {
                const timer = setTimeout(() => reject(new Error('Tiempo de espera agotado al preparar comprobante para imprimir.')), 12000);
                iframe.onload = () => {
                    clearTimeout(timer);
                    // Breve pausa de layout (ya no usa Tailwind CDN externo)
                    setTimeout(resolve, 40);
                };
                iframe.onerror = () => {
                    clearTimeout(timer);
                    reject(new Error('No se pudo cargar el comprobante para enviar al Monitor.'));
                };
                document.body.appendChild(iframe);
                iframe.src = targetUrl;
            });

            const doc = iframe.contentDocument;
            const win = iframe.contentWindow;
            if (!doc || !doc.documentElement) {
                throw new Error('No se pudo leer el contenido HTML del comprobante.');
            }

            const html = capturarHtmlDeDocumento(doc, opts.formato || 'a4');
            let ticketData = opts.ticketData || null;
            if (!ticketData && tipoDoc === 'facturas_ticket' && win && win.VENTA_TICKET_DATA) {
                ticketData = win.VENTA_TICKET_DATA;
            }

            const res = await imprimirDocumentoActual({
                tipoDoc: tipoDoc,
                canal: opts.canal,
                titulo: opts.titulo || doc.title || 'Comprobante La Marina',
                formato: opts.formato || (tipoDoc === 'facturas_ticket' ? 'ticket' : 'a4'),
                copias: opts.copias || 1,
                html: html,
                ticketData: ticketData,
            });
            return { modo: 'monitor', exito: true, data: res };
        } finally {
            if (iframe.parentNode) {
                iframe.parentNode.removeChild(iframe);
            }
        }
    }

    window.LaMarinaPrint = {
        STORAGE_KEY,
        DEFAULT_CONFIG,
        getConfig,
        saveConfig,
        getBaseUrls,
        getMonitorPageUrl,
        tieneConfigGuardada,
        usaMonitor,
        debeAutoImprimirMonitor,
        consultarEstado,
        consultarEstadoRapido,
        guardarCanalMonitor,
        abrirPropiedadesWindows,
        probarCanal,
        imprimirEtiquetas,
        imprimirTicket,
        imprimirDocumentoActual,
        imprimirDesdeUrl,
        despacharImpresion,
        mostrarAviso,
    };
})(window);
