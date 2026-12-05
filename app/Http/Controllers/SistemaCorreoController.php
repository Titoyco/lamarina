<?php

namespace App\Http\Controllers;

use App\Services\MailConfigService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class SistemaCorreoController extends Controller
{
    public function index()
    {
        $config = MailConfigService::getConfig();
        $configurado = MailConfigService::isConfigured();

        return view('sistema.correo.index', compact('config', 'configurado'));
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'host'         => 'required|string|max:150',
            'port'         => 'required|integer|min:1|max:65535',
            'encryption'   => 'required|in:tls,ssl,none',
            'username'     => 'required|email|max:150',
            'password'     => 'nullable|string|max:150',
            'from_address' => 'nullable|email|max:150',
            'from_name'    => 'required|string|max:120',
        ], [
            'username.required' => 'Debe ingresar el correo Gmail de la empresa.',
            'username.email'    => 'El correo Gmail ingresado no tiene un formato válido.',
        ]);

        $current = MailConfigService::getConfig();
        if (empty($validated['password']) && !$current['has_password']) {
            return back()->withInput()->with('error', 'Debe ingresar la Contraseña de Aplicación de Gmail (16 caracteres).');
        }

        MailConfigService::saveConfig($validated);

        return redirect()->route('sistema.correo.index')
            ->with('success', 'Configuración de correo Gmail guardada correctamente (contraseña cifrada).');
    }

    public function probar(Request $request)
    {
        $validated = $request->validate([
            'email_destino' => 'required|email|max:150',
        ]);

        try {
            $cfg = MailConfigService::applyRuntimeConfig();

            Mail::raw(
                "Hola,\n\nEste es un correo de prueba enviado desde el Sistema de Facturación de {$cfg['from_name']}.\n\nSi recibiste este mensaje, el envío de facturas electrónicas por Gmail está 100% operativo.\n\nFecha: " . now()->format('d/m/Y H:i:s'),
                function ($message) use ($validated, $cfg) {
                    $message->to($validated['email_destino'])
                        ->subject("Prueba de Envío de Facturas — {$cfg['from_name']}");
                }
            );

            return redirect()->route('sistema.correo.index')
                ->with('success', "✓ Correo de prueba enviado exitosamente a {$validated['email_destino']}. Revisá tu bandeja de entrada.");
        } catch (\Throwable $e) {
            return redirect()->route('sistema.correo.index')
                ->with('error', 'No se pudo enviar el correo de prueba: ' . $e->getMessage());
        }
    }
}
