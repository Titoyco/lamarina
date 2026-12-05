<?php

namespace App\Services;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;

class MailConfigService
{
    public const CONFIG_FILE = 'app/mail_settings.json';

    /**
     * Devuelve la configuración efectiva de correo (prioriza archivo del panel; si no existe, cae en .env).
     */
    public static function getConfig(): array
    {
        $path = storage_path(self::CONFIG_FILE);
        $stored = [];

        if (File::exists($path)) {
            $decoded = json_decode(File::get($path), true);
            if (is_array($decoded)) {
                $stored = $decoded;
            }
        }

        $password = (string) env('MAIL_PASSWORD', '');
        if (!empty($stored['password_enc'])) {
            try {
                $password = Crypt::decryptString($stored['password_enc']);
            } catch (\Throwable $e) {
                $password = '';
            }
        }

        $username = $stored['username'] ?? (string) env('MAIL_USERNAME', '');
        $fromAddress = $stored['from_address'] ?? (string) env('MAIL_FROM_ADDRESS', '');
        if ($fromAddress === '' || $fromAddress === 'hello@example.com') {
            $fromAddress = $username;
        }

        return [
            'host'          => $stored['host'] ?? (env('MAIL_HOST') && env('MAIL_HOST') !== '127.0.0.1' ? env('MAIL_HOST') : 'smtp.gmail.com'),
            'port'          => (int) ($stored['port'] ?? (env('MAIL_PORT') && (int) env('MAIL_PORT') !== 2525 ? env('MAIL_PORT') : 587)),
            'encryption'    => $stored['encryption'] ?? (env('MAIL_ENCRYPTION') ?: 'tls'),
            'username'      => trim((string) $username),
            'password'      => (string) $password,
            'has_password'  => $password !== '',
            'from_address'  => trim((string) $fromAddress),
            'from_name'     => trim((string) ($stored['from_name'] ?? (env('MAIL_FROM_NAME') && env('MAIL_FROM_NAME') !== 'Laravel' && env('MAIL_FROM_NAME') !== 'Example' ? env('MAIL_FROM_NAME') : 'La Marina'))),
            'updated_at'    => $stored['updated_at'] ?? null,
        ];
    }

    /**
     * Indica si el correo SMTP (Gmail u otro) tiene usuario y clave listos para enviar.
     */
    public static function isConfigured(): bool
    {
        $cfg = self::getConfig();
        return $cfg['host'] !== '' && $cfg['username'] !== '' && $cfg['password'] !== '';
    }

    /**
     * Guarda la configuración de correo cifrando la contraseña de aplicación en disco.
     */
    public static function saveConfig(array $data): void
    {
        $current = self::getConfig();
        $path = storage_path(self::CONFIG_FILE);

        $newPassword = isset($data['password']) && trim((string) $data['password']) !== ''
            ? preg_replace('/\s+/', '', trim((string) $data['password']))
            : $current['password'];

        $payload = [
            'host'         => trim((string) ($data['host'] ?? 'smtp.gmail.com')),
            'port'         => (int) ($data['port'] ?? 587),
            'encryption'   => trim((string) ($data['encryption'] ?? 'tls')),
            'username'     => trim((string) ($data['username'] ?? '')),
            'password_enc' => $newPassword !== '' ? Crypt::encryptString($newPassword) : null,
            'from_address' => trim((string) (($data['from_address'] ?? '') ?: ($data['username'] ?? ''))),
            'from_name'    => trim((string) ($data['from_name'] ?? 'La Marina')),
            'updated_at'   => now()->toIso8601String(),
        ];

        $dir = dirname($path);
        if (!File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        File::put($path, json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Aplica dinámicamente la configuración SMTP activa al Mailer de Laravel antes de enviar.
     */
    public static function applyRuntimeConfig(): array
    {
        $cfg = self::getConfig();

        if ($cfg['username'] === '' || $cfg['password'] === '') {
            throw new \RuntimeException('El correo de la empresa (Gmail SMTP) aún no está configurado. Ingresá a Sistema → Configuración de Correo (Gmail) para cargar la cuenta y la Contraseña de Aplicación.');
        }

        config([
            'mail.default'                 => 'smtp',
            'mail.mailers.smtp.host'       => $cfg['host'],
            'mail.mailers.smtp.port'       => $cfg['port'],
            'mail.mailers.smtp.encryption' => $cfg['encryption'] === 'none' ? null : $cfg['encryption'],
            'mail.mailers.smtp.username'   => $cfg['username'],
            'mail.mailers.smtp.password'   => $cfg['password'],
            'mail.mailers.smtp.timeout'    => 20,
            'mail.from.address'            => $cfg['from_address'] ?: $cfg['username'],
            'mail.from.name'               => $cfg['from_name'] ?: 'La Marina',
        ]);

        // Purgar mailer cacheado para que tome las credenciales recién aplicadas
        Mail::purge('smtp');

        return $cfg;
    }
}
