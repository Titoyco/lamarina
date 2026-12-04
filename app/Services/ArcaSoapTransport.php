<?php

namespace App\Services;

use Exception;
use Illuminate\Support\Facades\Http;
use SimpleXMLElement;
use SoapClient;
use stdClass;
use Throwable;

/**
 * Transporte SOAP híbrido para los Web Services de ARCA (WSAA y WSFEv1).
 *
 * - Si la extensión PHP `ext-soap` está habilitada, utiliza `SoapClient` nativo.
 * - Si `ext-soap` NO está instalada en el servidor (ej. VPS/hosting sin php-soap),
 *   envía sobres SOAP 1.1 directamente por HTTPS/cURL vía Laravel HTTP Client
 *   y parsea la respuesta XML en el mismo objeto `stdClass`, garantizando
 *   operación ininterrumpida en cualquier entorno PHP 8.x.
 */
class ArcaSoapTransport
{
    public const NS_WSAA = 'http://wsaa.view.sua.dvadac.desein.afip.gov';
    public const NS_WSFE = 'http://ar.gov.afip.dif.FEV1/';

    /**
     * Ejecuta una operación SOAP en WSAA o WSFEv1 de ARCA.
     *
     * Incluye `DEFAULT@SECLEVEL=1` (requerido por OpenSSL 3 en Ubuntu 22.04+ para
     * conectarse a `servicios1.afip.gov.ar`, que usa claves DH de 1024 bits) y
     * fallback automático a transporte HTTP/cURL directo sin WSDL si `SoapClient`
     * falla al descargar el WSDL externo.
     */
    public static function call(
        string $wsdlUrl,
        string $operation,
        array $params = [],
        string $namespace = self::NS_WSFE,
        ?string $soapAction = null,
        bool $forceHttp = false
    ): object {
        if (!$forceHttp && extension_loaded('soap')) {
            try {
                $context = stream_context_create([
                    'ssl' => [
                        'ciphers'           => 'DEFAULT@SECLEVEL=1',
                        'verify_peer'       => false,
                        'verify_peer_name'  => false,
                        'allow_self_signed' => true,
                    ],
                    'http' => [
                        'timeout'    => 25,
                        'user_agent' => 'LaMarina-ARCA-Client/1.0',
                    ],
                ]);

                $client = new SoapClient($wsdlUrl, [
                    'soap_version'       => SOAP_1_2,
                    'trace'              => 1,
                    'exceptions'         => true,
                    'cache_wsdl'         => WSDL_CACHE_DISK,
                    'connection_timeout' => 25,
                    'stream_context'     => $context,
                ]);

                $res = empty($params)
                    ? $client->{$operation}()
                    : $client->{$operation}($params);

                return is_object($res) ? $res : (object) $res;
            } catch (Throwable $e) {
                $msg = $e->getMessage();
                $esErrorTransporteWsdl = str_contains($msg, 'Parsing WSDL')
                    || str_contains($msg, "Couldn't load from")
                    || str_contains($msg, 'failed to load external entity')
                    || str_contains($msg, 'Could not connect to host')
                    || str_contains($msg, 'dh key too small')
                    || str_contains($msg, 'Error Fetching http headers');

                if (!$esErrorTransporteWsdl) {
                    throw $e;
                }
                // Si falló la descarga del WSDL o el handshake SSL de libxml, continuar por HTTP/cURL directo (sin WSDL)
            }
        }

        // Transporte directo HTTP/cURL (sin depender de descargar ?WSDL)
        $endpoint = preg_replace('/\?wsdl$/i', '', $wsdlUrl);
        $action = $soapAction !== null
            ? $soapAction
            : ($namespace === self::NS_WSAA ? '' : rtrim($namespace, '/') . '/' . $operation);

        $innerXml = self::arrayToXml($params);
        $bodyTag = $innerXml === ''
            ? "<{$operation} xmlns=\"{$namespace}\" />"
            : "<{$operation} xmlns=\"{$namespace}\">{$innerXml}</{$operation}>";

        $envelope = "<?xml version=\"1.0\" encoding=\"utf-8\"?>\n"
            . "<soap:Envelope xmlns:soap=\"http://schemas.xmlsoap.org/soap/envelope/\">\n"
            . "  <soap:Body>\n"
            . "    {$bodyTag}\n"
            . "  </soap:Body>\n"
            . "</soap:Envelope>";

        $headers = [
            'SOAPAction'   => '"' . $action . '"',
            'Content-Type' => 'text/xml; charset=utf-8',
        ];

        $curlOptions = [];
        if (defined('CURLOPT_SSL_CIPHER_LIST')) {
            $curlOptions[CURLOPT_SSL_CIPHER_LIST] = 'DEFAULT@SECLEVEL=1';
        }
        $httpOptions = !empty($curlOptions) ? ['curl' => $curlOptions] : [];

        try {
            $response = Http::timeout(25)
                ->withOptions($httpOptions)
                ->withHeaders($headers)
                ->withBody($envelope, 'text/xml; charset=utf-8')
                ->post($endpoint);
        } catch (Throwable $e) {
            $errMsg = $e->getMessage();
            if (
                str_contains($errMsg, 'cURL error 60')
                || str_contains($errMsg, 'cURL error 35')
                || str_contains($errMsg, 'SSL')
                || str_contains($errMsg, 'dh key too small')
            ) {
                $response = Http::withoutVerifying()
                    ->timeout(25)
                    ->withOptions($httpOptions)
                    ->withHeaders($headers)
                    ->withBody($envelope, 'text/xml; charset=utf-8')
                    ->post($endpoint);
            } else {
                throw new Exception("Error de red conectando con ARCA ({$operation}): " . $errMsg, 0, $e);
            }
        }

        $rawXml = (string) $response->body();
        if (trim($rawXml) === '') {
            throw new Exception("ARCA devolvió una respuesta vacía (HTTP {$response->status()}) en {$operation}.");
        }

        return self::parseSoapResponse($rawXml, $operation, $response->status());
    }

    /**
     * Serializa un array asociativo/secuencial de PHP a fragmentos XML compatibles con WSAA/WSFEv1.
     */
    protected static function arrayToXml(array $data): string
    {
        $xml = '';
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_array($value)) {
                if (array_is_list($value)) {
                    foreach ($value as $item) {
                        $content = is_array($item)
                            ? self::arrayToXml($item)
                            : htmlspecialchars((string) $item, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                        $xml .= "<{$key}>{$content}</{$key}>";
                    }
                } else {
                    $xml .= "<{$key}>" . self::arrayToXml($value) . "</{$key}>";
                }
            } elseif (is_bool($value)) {
                $xml .= "<{$key}>" . ($value ? 'true' : 'false') . "</{$key}>";
            } else {
                $escaped = htmlspecialchars((string) $value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
                $xml .= "<{$key}>{$escaped}</{$key}>";
            }
        }

        return $xml;
    }

    /**
     * Parsea el sobre SOAP devuelto por ARCA, detecta SOAP Faults y devuelve stdClass equivalente a SoapClient.
     */
    protected static function parseSoapResponse(string $rawXml, string $operation, int $httpStatus): object
    {
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($rawXml);
        if ($xml === false) {
            $err = implode('; ', array_map(fn ($e) => trim($e->message), libxml_get_errors()));
            libxml_clear_errors();
            throw new Exception("Respuesta XML inválida de ARCA (HTTP {$httpStatus}) en {$operation}: {$err}");
        }

        $namespaces = $xml->getNamespaces(true);
        $soapNs = $namespaces['soap']
            ?? $namespaces['soapenv']
            ?? $namespaces['s']
            ?? 'http://schemas.xmlsoap.org/soap/envelope/';

        $body = $xml->children($soapNs)->Body ?? null;
        if (!$body) {
            // Fallback por XPath ignorando prefijos
            $bodyNodes = $xml->xpath('//*[local-name()="Body"]');
            $body = $bodyNodes[0] ?? null;
        }

        if (!$body) {
            throw new Exception("No se encontró el nodo SOAP Body en la respuesta de ARCA ({$operation}).");
        }

        // Detectar SOAP Fault (tanto SOAP 1.1 como SOAP 1.2)
        $faultNodes = $body->xpath('.//*[local-name()="Fault"]');
        if (!empty($faultNodes)) {
            $fault = $faultNodes[0];
            $faultString = trim((string) (
                ($fault->xpath('.//*[local-name()="faultstring"]')[0] ?? null)
                ?: ($fault->xpath('.//*[local-name()="Text"]')[0] ?? null)
                ?: 'Error SOAP devuelto por ARCA'
            ));
            throw new Exception($faultString);
        }

        // Extraer el nodo *Response dentro del Body
        $responseNodes = $body->xpath('./*');
        if (empty($responseNodes)) {
            return new stdClass();
        }

        $responseNode = $responseNodes[0];
        $obj = self::xmlNodeToObject($responseNode);

        return is_object($obj) ? $obj : (object) [$operation . 'Result' => $obj];
    }

    /**
     * Convierte recursivamente un SimpleXMLElement (ignorando namespaces) en stdClass/array/string
     * respetando el formato devuelto por PHP SoapClient.
     */
    protected static function xmlNodeToObject(SimpleXMLElement $node): mixed
    {
        $children = $node->xpath('./*');
        if (empty($children)) {
            return (string) $node;
        }

        $result = new stdClass();
        $counts = [];

        foreach ($children as $child) {
            $name = $child->getName();
            $val = self::xmlNodeToObject($child);

            if (!isset($counts[$name])) {
                $counts[$name] = 1;
                $result->{$name} = $val;
            } elseif ($counts[$name] === 1) {
                $counts[$name] = 2;
                $result->{$name} = [$result->{$name}, $val];
            } else {
                $counts[$name]++;
                $result->{$name}[] = $val;
            }
        }

        return $result;
    }
}
