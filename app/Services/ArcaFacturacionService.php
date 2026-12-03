<?php

namespace App\Services;

use App\Models\PuntoVenta;
use DateTime;
use Exception;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ArcaFacturacionService
{
    protected const WSAA_WSDL_HOMO = 'https://wsaahomo.afip.gov.ar/ws/services/LoginCms?WSDL';
    protected const WSAA_WSDL_PROD = 'https://wsaa.afip.gov.ar/ws/services/LoginCms?WSDL';

    protected const WSFE_WSDL_HOMO = 'https://wswhomo.afip.gov.ar/wsfev1/service.asmx?WSDL';
    protected const WSFE_WSDL_PROD = 'https://servicios1.afip.gov.ar/wsfev1/service.asmx?WSDL';

    /**
     * Resuelve CUIT, ambiente, rutas de certificado/clave y carpeta de tokens para el Punto de Venta.
     */
    protected function resolverConfiguracion(PuntoVenta $puntoVenta): array
    {
        if ($puntoVenta->tipo_emision !== 'arca_wsfe') {
            throw new Exception("El Punto de Venta #{$puntoVenta->numero} no tiene modalidad 'arca_wsfe'. Modalidad actual: '{$puntoVenta->tipo_emision}'.");
        }

        $config = $puntoVenta->configuracion ?? [];
        $ambiente = $config['ambiente'] ?? 'homologacion';
        $esProduccion = $ambiente === 'produccion';

        $cuit = !empty($config['cuit'])
            ? (int) preg_replace('/[^0-9]/', '', (string) $config['cuit'])
            : (int) env('ARCA_CUIT', 20114745244);

        $certFileName = $esProduccion
            ? env('ARCA_CERT_PROD', 'arca_prod.crt')
            : env('ARCA_CERT_HOMO', 'arca_homo.crt');

        $keyFileName = $esProduccion
            ? env('ARCA_KEY_PROD', 'arca_prod.key')
            : env('ARCA_KEY_HOMO', 'arca_homo.key');

        $certPath = $this->resolverRutaCredencial($config['certificado_path'] ?? null, $certFileName);
        $keyPath  = $this->resolverRutaCredencial($config['clave_privada_path'] ?? null, $keyFileName);

        if (!$certPath) {
            $esperado = storage_path('app/arca/' . $certFileName);
            throw new Exception("No se encontró el certificado de ARCA en: {$esperado}. Coloque su archivo .crt en storage/app/arca/ (o súbalo en el Punto de Venta) y defina ARCA_CERT_HOMO/PROD en .env.");
        }

        if (!$keyPath) {
            $esperado = storage_path('app/arca/' . $keyFileName);
            throw new Exception("No se encontró la clave privada de ARCA en: {$esperado}. Coloque su archivo .key en storage/app/arca/ (o súbala en el Punto de Venta) y defina ARCA_KEY_HOMO/PROD en .env.");
        }

        $tokensFolder = storage_path('app/arca/tokens');
        if (!File::isDirectory($tokensFolder)) {
            File::makeDirectory($tokensFolder, 0755, true);
        }

        return [
            'cuit'          => $cuit,
            'ambiente'      => $ambiente,
            'es_produccion' => $esProduccion,
            'cert_path'     => $certPath,
            'key_path'      => $keyPath,
            'tokens_folder' => $tokensFolder,
            'wsaa_wsdl'     => $esProduccion ? self::WSAA_WSDL_PROD : self::WSAA_WSDL_HOMO,
            'wsfe_wsdl'     => $esProduccion ? self::WSFE_WSDL_PROD : self::WSFE_WSDL_HOMO,
        ];
    }

    /**
     * Busca la credencial (.crt / .key) priorizando el archivo subido al Punto de Venta
     * y luego la ubicación oficial storage/app/arca/ definida por .env.
     */
    protected function resolverRutaCredencial(?string $configPath, string $envFileName): ?string
    {
        $candidatos = [];

        if (!empty($configPath)) {
            $candidatos[] = $configPath;
            $candidatos[] = storage_path('app/' . ltrim($configPath, '/\\'));
            $candidatos[] = storage_path('app/private/' . ltrim($configPath, '/\\'));
            try {
                $candidatos[] = Storage::path($configPath);
            } catch (Throwable $e) {
                // Ignorar si el disco no soporta path absoluto
            }
        }

        $candidatos[] = storage_path('app/arca/' . $envFileName);
        $candidatos[] = storage_path('app/arca/tokens/' . $envFileName);

        foreach ($candidatos as $ruta) {
            if ($ruta && File::isFile($ruta)) {
                return $ruta;
            }
        }

        return null;
    }

    /**
     * Obtiene Token y Sign válidos desde WSAA de ARCA (con caché persistente en storage/app/arca/tokens/).
     */
    protected function obtenerAuthWsaa(array $cfg, bool $forzarRenovacion = false): array
    {
        $cacheFile = rtrim($cfg['tokens_folder'], '/\\')
            . DIRECTORY_SEPARATOR
            . "TA_{$cfg['cuit']}_{$cfg['ambiente']}_wsfe.json";

        if (!$forzarRenovacion && File::isFile($cacheFile)) {
            $cached = json_decode((string) File::get($cacheFile), true);
            if (
                is_array($cached)
                && !empty($cached['token'])
                && !empty($cached['sign'])
                && !empty($cached['expiration'])
                && strtotime($cached['expiration']) > (time() + 600)
            ) {
                return [
                    'Token' => $cached['token'],
                    'Sign'  => $cached['sign'],
                    'Cuit'  => $cfg['cuit'],
                ];
            }
        }

        // Generar TRA (Ticket de Requerimiento de Acceso)
        $uniqueId = time();
        $genTime  = date('c', time() - 300);
        $expTime  = date('c', time() + 36000);

        $traXml = "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
            . "<loginTicketRequest version=\"1.0\">\n"
            . "  <header>\n"
            . "    <uniqueId>{$uniqueId}</uniqueId>\n"
            . "    <generationTime>{$genTime}</generationTime>\n"
            . "    <expirationTime>{$expTime}</expirationTime>\n"
            . "  </header>\n"
            . "  <service>wsfe</service>\n"
            . "</loginTicketRequest>";

        $tempTra = tempnam(sys_get_temp_dir(), 'ARCA_TRA_');
        $tempCms = tempnam(sys_get_temp_dir(), 'ARCA_CMS_');
        File::put($tempTra, $traXml);

        $firmado = openssl_pkcs7_sign(
            $tempTra,
            $tempCms,
            'file://' . $cfg['cert_path'],
            ['file://' . $cfg['key_path'], ''],
            [],
            !PKCS7_DETACHED
        );

        if (!$firmado) {
            @unlink($tempTra);
            @unlink($tempCms);
            $err = openssl_error_string() ?: 'Error OpenSSL desconocido';
            throw new Exception("No se pudo firmar el TRA de ARCA con el certificado/clave privada: {$err}");
        }

        $cmsContent = (string) File::get($tempCms);
        @unlink($tempTra);
        @unlink($tempCms);

        $parts = preg_split("/\r?\n\r?\n/", $cmsContent, 2);
        $cmsBase64 = isset($parts[1]) ? trim($parts[1]) : trim($cmsContent);

        $wsaaResp = ArcaSoapTransport::call(
            $cfg['wsaa_wsdl'],
            'loginCms',
            ['in0' => $cmsBase64],
            ArcaSoapTransport::NS_WSAA,
            ''
        );

        if (empty($wsaaResp->loginCmsReturn)) {
            throw new Exception('WSAA de ARCA devolvió una respuesta vacía.');
        }

        $taXml = simplexml_load_string((string) $wsaaResp->loginCmsReturn);
        if (!$taXml || empty($taXml->credentials->token) || empty($taXml->credentials->sign)) {
            throw new Exception('No se pudieron interpretar las credenciales (Token/Sign) devueltas por WSAA de ARCA.');
        }

        $token      = (string) $taXml->credentials->token;
        $sign       = (string) $taXml->credentials->sign;
        $expiration = (string) $taXml->header->expirationTime;

        File::put($cacheFile, json_encode([
            'token'      => $token,
            'sign'       => $sign,
            'expiration' => $expiration,
            'cuit'       => $cfg['cuit'],
            'ambiente'   => $cfg['ambiente'],
        ], JSON_PRETTY_PRINT));

        return [
            'Token' => $token,
            'Sign'  => $sign,
            'Cuit'  => $cfg['cuit'],
        ];
    }

    /**
     * Crea una instancia SoapClient configurada para los Web Services de ARCA.
     */
    protected function crearSoapClient(string $wsdl): SoapClient
    {
        if (!extension_loaded('soap')) {
            throw new Exception('La extensión PHP ext-soap no está habilitada en el servidor.');
        }

        return new SoapClient($wsdl, [
            'soap_version'       => SOAP_1_2,
            'trace'              => 1,
            'exceptions'         => true,
            'cache_wsdl'         => WSDL_CACHE_NONE,
            'connection_timeout' => 20,
        ]);
    }

    /**
     * Emite un comprobante digital en ARCA (WSFEv1) y obtiene CAE y Vencimiento.
     *
     * @param PuntoVenta $puntoVenta
     * @param array $datos [
     *      'cbte_tipo'                 => 1|6|11|'FACTURA_A'|'FACTURA_B'|'FACTURA_C',
     *      'concepto'                  => 1|2|3 (1: Productos, 2: Servicios, 3: Prod. y Serv.),
     *      'doc_tipo'                  => 80|96|99 (80: CUIT, 96: DNI, 99: Consumidor Final),
     *      'doc_nro'                   => numeric|string,
     *      'condicion_iva_receptor_id' => 5 (Consumidor Final), 1 (RI), 6 (Monotributo),
     *      'total'                     => float (monto total bruto / cobrado),
     *      'imp_neto'                  => float (opcional),
     *      'imp_iva'                   => float (opcional),
     *      'imp_op_ex'                 => float (opcional, ej: Ley 19.640 TDF),
     * ]
     * @return array
     */
    public function emitirComprobante(PuntoVenta $puntoVenta, array $datos): array
    {
        $ambiente = $puntoVenta->configuracion['ambiente'] ?? 'homologacion';

        try {
            if ($puntoVenta->tipo_emision !== 'arca_wsfe') {
                throw new Exception("El Punto de Venta #{$puntoVenta->numero} no tiene modalidad 'arca_wsfe'. Modalidad actual: '{$puntoVenta->tipo_emision}'.");
            }

            if ($puntoVenta->activo !== true) {
                throw new Exception("El Punto de Venta #{$puntoVenta->numero} ({$puntoVenta->nombre}) no se encuentra activo.");
            }

            $cfg = $this->resolverConfiguracion($puntoVenta);
            $auth = $this->obtenerAuthWsaa($cfg);

            $cbteTipo = $this->resolverTipoComprobante($datos['cbte_tipo'] ?? 6);
            $concepto = (int) ($datos['concepto'] ?? 1); // 1 = Productos

            // 1. Consultar el último comprobante autorizado en ARCA (FECompUltimoAutorizado)
            $ultimoResp = ArcaSoapTransport::call(
                $cfg['wsfe_wsdl'],
                'FECompUltimoAutorizado',
                [
                    'Auth'     => $auth,
                    'PtoVta'   => (int) $puntoVenta->numero,
                    'CbteTipo' => $cbteTipo,
                ]
            );
            $ultimoResult = $ultimoResp->FECompUltimoAutorizadoResult ?? null;
            $this->verificarErroresArca($ultimoResult, 'FECompUltimoAutorizado');

            $ultimoCbte = (int) ($ultimoResult->CbteNro ?? 0);
            $nuevoNro = $ultimoCbte + 1;

            // 2. Resolver Documento y Condición IVA del Receptor (RG 5616)
            $docTipo = (int) ($datos['doc_tipo'] ?? 99);
            $docNro  = $docTipo === 99 ? 0 : (float) preg_replace('/[^0-9]/', '', (string) ($datos['doc_nro'] ?? '0'));
            $condicionIvaReceptorId = (int) ($datos['condicion_iva_receptor_id'] ?? 5); // 5 = Consumidor Final, 1 = RI, 6 = Monotributo

            // 3. Resolver Importes y Alícuotas de IVA
            $impTotal = round((float) ($datos['total'] ?? $datos['imp_total'] ?? 0), 2);
            if ($impTotal <= 0) {
                throw new Exception("El importe total del comprobante debe ser mayor a 0 (recibido: {$impTotal}).");
            }

            $impOpEx = round((float) ($datos['imp_op_ex'] ?? 0), 2);

            if ($impOpEx > 0 && abs($impOpEx - $impTotal) < 0.01) {
                // Operación 100% Exenta (ej. Ley 19.640 Tierra del Fuego)
                $impNeto = 0.00;
                $impIVA  = 0.00;
                $ivaPayload = null;
            } elseif (in_array($cbteTipo, [11, 12, 13], true)) {
                // Factura/ND/NC C (Monotributo / Exento) no discrimina IVA
                $impNeto = $impTotal;
                $impIVA  = 0.00;
                $ivaPayload = null;
            } else {
                // Facturas A y B (IVA 21%)
                if (isset($datos['imp_neto']) && isset($datos['imp_iva'])) {
                    $impNeto = round((float) $datos['imp_neto'], 2);
                    $impIVA  = round((float) $datos['imp_iva'], 2);
                } else {
                    $impNeto = round($impTotal / 1.21, 2);
                    $impIVA  = round($impTotal - $impNeto, 2);
                }

                $ivaPayload = $impIVA > 0
                    ? [
                        'AlicIva' => [
                            [
                                'Id'      => 5, // IVA 21%
                                'BaseImp' => $impNeto,
                                'Importe' => $impIVA,
                            ],
                        ],
                    ]
                    : null;
            }

            // 4. Armar payload oficial FECAESolicitar
            $detRequest = [
                'Concepto'               => $concepto,
                'DocTipo'                => $docTipo,
                'DocNro'                 => $docNro,
                'CbteDesde'              => $nuevoNro,
                'CbteHasta'              => $nuevoNro,
                'CbteFch'                => (int) date('Ymd'),
                'ImpTotal'               => $impTotal,
                'ImpTotConc'             => 0,
                'ImpNeto'                => $impNeto,
                'ImpOpEx'                => $impOpEx,
                'ImpTrib'                => 0,
                'ImpIVA'                 => $impIVA,
                'MonId'                  => 'PES',
                'MonCotiz'               => 1,
                'CondicionIVAReceptorId' => $condicionIvaReceptorId,
            ];

            if ($ivaPayload !== null) {
                $detRequest['Iva'] = $ivaPayload;
            }

            $feReq = [
                'Auth'     => $auth,
                'FeCAEReq' => [
                    'FeCabReq' => [
                        'CantReg'  => 1,
                        'PtoVta'   => (int) $puntoVenta->numero,
                        'CbteTipo' => $cbteTipo,
                    ],
                    'FeDetReq' => [
                        'FECAEDetRequest' => $detRequest,
                    ],
                ],
            ];

            // 5. Enviar solicitud a ARCA WSFEv1
            $resp = ArcaSoapTransport::call($cfg['wsfe_wsdl'], 'FECAESolicitar', $feReq);
            $result = $resp->FECAESolicitarResult ?? null;
            $this->verificarErroresArca($result, 'FECAESolicitar');

            $detResp = $result->FeDetResp->FECAEDetResponse ?? null;
            if (is_array($detResp)) {
                $detResp = $detResp[0] ?? null;
            }

            if (!$detResp || ($detResp->Resultado ?? '') !== 'A' || empty($detResp->CAE)) {
                $obsMsg = $this->extraerObservaciones($detResp);
                throw new Exception('ARCA rechazó el comprobante.' . ($obsMsg ? ' ' . $obsMsg : ''));
            }

            $cae = (string) $detResp->CAE;
            $caeVtoRaw = (string) ($detResp->CAEFchVto ?? '');
            $caeVto = $this->formatearFechaArca($caeVtoRaw);

            return [
                'exito'              => true,
                'ambiente'           => $cfg['ambiente'],
                'punto_venta'        => (int) $puntoVenta->numero,
                'tipo_comprobante'   => $cbteTipo,
                'cbte_tipo'          => $cbteTipo,
                'numero_comprobante' => $nuevoNro,
                'cae'                => $cae,
                'cae_vencimiento'    => $caeVto,
                'total'              => $impTotal,
                'neto'               => $impNeto,
                'iva'                => $impIVA,
                'fecha'              => date('Y-m-d'),
            ];
        } catch (Throwable $e) {
            Log::error("Error en Facturación Digital ARCA (PV #{$puntoVenta->numero}): " . $e->getMessage(), [
                'pv'    => $puntoVenta->id,
                'datos' => $datos,
                'trace' => $e->getTraceAsString(),
            ]);

            return [
                'exito'    => false,
                'error'    => $e->getMessage(),
                'ambiente' => $ambiente,
            ];
        }
    }

    /**
     * Consulta el último número de comprobante autorizado en ARCA para un Punto de Venta.
     */
    public function consultarUltimoComprobante(PuntoVenta $puntoVenta, int|string $cbteTipo = 6): array
    {
        $ambiente = $puntoVenta->configuracion['ambiente'] ?? 'homologacion';

        try {
            $cfg = $this->resolverConfiguracion($puntoVenta);
            $auth = $this->obtenerAuthWsaa($cfg);
            $tipoNum = $this->resolverTipoComprobante($cbteTipo);

            $resp = ArcaSoapTransport::call(
                $cfg['wsfe_wsdl'],
                'FECompUltimoAutorizado',
                [
                    'Auth'     => $auth,
                    'PtoVta'   => (int) $puntoVenta->numero,
                    'CbteTipo' => $tipoNum,
                ]
            );
            $result = $resp->FECompUltimoAutorizadoResult ?? null;
            $this->verificarErroresArca($result, 'FECompUltimoAutorizado');

            $ultimo = (int) ($result->CbteNro ?? 0);

            return [
                'exito'              => true,
                'punto_venta'        => (int) $puntoVenta->numero,
                'cbte_tipo'          => $tipoNum,
                'ultimo_comprobante' => $ultimo,
                'siguiente_numero'   => $ultimo + 1,
                'ambiente'           => $cfg['ambiente'],
            ];
        } catch (Throwable $e) {
            return [
                'exito'    => false,
                'error'    => $e->getMessage(),
                'ambiente' => $ambiente,
            ];
        }
    }

    /**
     * Consulta el estado de los servidores de ARCA (AppServer, DbServer, AuthServer).
     */
    public function consultarEstadoServidores(PuntoVenta $puntoVenta): array
    {
        $ambiente = $puntoVenta->configuracion['ambiente'] ?? 'homologacion';

        try {
            $cfg = $this->resolverConfiguracion($puntoVenta);
            $dummy = ArcaSoapTransport::call($cfg['wsfe_wsdl'], 'FEDummy');
            $serverStatus = $dummy->FEDummyResult ?? null;

            return [
                'exito'       => true,
                'app_server'  => $serverStatus->AppServer ?? 'OK',
                'db_server'   => $serverStatus->DbServer ?? 'OK',
                'auth_server' => $serverStatus->AuthServer ?? 'OK',
                'ambiente'    => $cfg['ambiente'],
            ];
        } catch (Throwable $e) {
            return [
                'exito'    => false,
                'error'    => $e->getMessage(),
                'ambiente' => $ambiente,
            ];
        }
    }

    /**
     * Emite un comprobante de prueba en modo Homologación a Consumidor Final ($1.210,00 total: $1.000,00 Neto + $210,00 IVA).
     */
    public function emitirComprobantePrueba(PuntoVenta $puntoVenta, int|string $cbteTipo = 6, float $total = 1210.00): array
    {
        return $this->emitirComprobante($puntoVenta, [
            'cbte_tipo'                 => $cbteTipo,
            'concepto'                  => 1, // Productos
            'doc_tipo'                  => 99, // Consumidor Final
            'doc_nro'                   => 0,
            'condicion_iva_receptor_id' => 5, // Consumidor Final
            'total'                     => $total,
        ]);
    }

    /**
     * Mapea identificadores de comprobantes (código numérico o string) a códigos oficiales de AFIP / ARCA.
     */
    public function resolverTipoComprobante(int|string $tipo): int
    {
        if (is_numeric($tipo)) {
            return (int) $tipo;
        }

        $upper = strtoupper(trim((string) $tipo));

        return match ($upper) {
            'FACTURA_A', 'FACTURA A', 'A' => 1,
            'NOTA_DEBITO_A', 'DEBITO_A'   => 2,
            'NOTA_CREDITO_A', 'CREDITO_A' => 3,
            'FACTURA_B', 'FACTURA B', 'B' => 6,
            'NOTA_DEBITO_B', 'DEBITO_B'   => 7,
            'NOTA_CREDITO_B', 'CREDITO_B' => 8,
            'FACTURA_C', 'FACTURA C', 'C' => 11,
            'NOTA_DEBITO_C', 'DEBITO_C'   => 12,
            'NOTA_CREDITO_C', 'CREDITO_C' => 13,
            default                       => 6,
        };
    }

    /**
     * Verifica si el resultado SOAP de WSFEv1 contiene errores y lanza excepción legible.
     */
    protected function verificarErroresArca(?object $result, string $operacion): void
    {
        if (!$result) {
            throw new Exception("Respuesta SOAP vacía en operación {$operacion}.");
        }

        if (isset($result->Errors->Err)) {
            $errs = is_array($result->Errors->Err) ? $result->Errors->Err : [$result->Errors->Err];
            $msgs = array_map(fn ($e) => "({$e->Code}) {$e->Msg}", $errs);
            throw new Exception('Error ARCA: ' . implode(' | ', $msgs));
        }
    }

    /**
     * Extrae observaciones de rechazo de FECAEDetResponse.
     */
    protected function extraerObservaciones(?object $detResp): string
    {
        if (!$detResp || !isset($detResp->Observaciones->Obs)) {
            return '';
        }
        $obs = is_array($detResp->Observaciones->Obs) ? $detResp->Observaciones->Obs : [$detResp->Observaciones->Obs];
        return implode(' | ', array_map(fn ($o) => "({$o->Code}) {$o->Msg}", $obs));
    }

    /**
     * Convierte fecha ARCA YYYYMMDD a YYYY-MM-DD.
     */
    protected function formatearFechaArca(string $fechaYmd): string
    {
        $dt = DateTime::createFromFormat('Ymd', $fechaYmd);
        return $dt ? $dt->format('Y-m-d') : $fechaYmd;
    }
}
