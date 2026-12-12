<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use ZipArchive;

class SistemaImpresionController extends Controller
{
    public function index()
    {
        $exePath = base_path('puente-impresion/LaMarina-PrintMonitor.exe');
        $sumatraPath = base_path('puente-impresion/SumatraPDF.exe');
        $monitorDisponible = is_file($exePath);
        $totalBytes = ($monitorDisponible ? filesize($exePath) : 0) + (is_file($sumatraPath) ? filesize($sumatraPath) : 0);
        // Peso aproximado del ZIP comprimido (~50% de binarios PE)
        $monitorSizeMb = $monitorDisponible ? round(($totalBytes * 0.52) / 1048576, 1) : null;
        $monitorFecha = $monitorDisponible ? date('d/m/Y H:i', filemtime($exePath)) : null;

        return view('sistema.impresion.index', compact(
            'monitorDisponible',
            'monitorSizeMb',
            'monitorFecha'
        ));
    }

    /**
     * Empaqueta y descarga en 1 clic todos los archivos necesarios del Monitor de Impresión
     * para instalarlo y ejecutarlo en cualquier PC Windows (exe, bat, config.json, README).
     */
    public function descargarMonitor()
    {
        $baseDir = base_path('puente-impresion');
        $exePath = $baseDir . DIRECTORY_SEPARATOR . 'LaMarina-PrintMonitor.exe';

        if (!is_file($exePath)) {
            return back()->with('error', 'No se encontró el ejecutable del Monitor (puente-impresion/LaMarina-PrintMonitor.exe) en el servidor.');
        }

        if (!class_exists(ZipArchive::class)) {
            return back()->with('error', 'La extensión PHP ZipArchive no está habilitada en el servidor.');
        }

        $tmpDir = storage_path('app/tmp');
        if (!is_dir($tmpDir)) {
            mkdir($tmpDir, 0775, true);
        }

        $zipPath = $tmpDir . DIRECTORY_SEPARATOR . 'LaMarina-PrintMonitor-' . uniqid('', true) . '.zip';
        $zip = new ZipArchive();

        if ($zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'No se pudo generar el archivo ZIP del Monitor.');
        }

        $carpeta = 'LaMarina-PrintMonitor/';
        $archivos = [
            'LaMarina-PrintMonitor.exe',
            'SumatraPDF.exe',
            'INICIAR_MONITOR.bat',
            'config.json',
            'README.md',
        ];

        foreach ($archivos as $nombre) {
            $full = $baseDir . DIRECTORY_SEPARATOR . $nombre;
            if (is_file($full)) {
                $zip->addFile($full, $carpeta . $nombre);
            }
        }

        // Helper rápido para reabrir la ventana gráfica del monitor si el operador la cerró sin querer
        $abrirBat = "@echo off\r\n"
            . "start \"\" \"http://127.0.0.1:8585/\"\r\n";
        $zip->addFromString($carpeta . 'ABRIR_VENTANA_MONITOR.bat', $abrirBat);

        // Guía rápida de instalación en la PC
        $leeme = "LA MARINA - MONITOR DE IMPRESION UNIFICADO v2.11\r\n"
            . "Compatible con Windows 7 / 8 / 10 / 11 (32 y 64 bits)\r\n"
            . "=====================================================\r\n\r\n"
            . "1. Descomprima TODOS los archivos de esta carpeta (incluyendo SumatraPDF.exe)\r\n"
            . "   en una ruta fija de la PC (ej: C:\\LaMarina-PrintMonitor\\).\r\n"
            . "2. Haga doble clic en INICIAR_MONITOR.bat para iniciar el servicio (HTTP :8585 / HTTPS :8586).\r\n"
            . "3. Si cierra la ventana del navegador sin querer, haga doble clic en ABRIR_VENTANA_MONITOR.bat\r\n"
            . "   (el servicio sigue corriendo en segundo plano).\r\n"
            . "4. Cada PC guarda su propia configuracion de impresoras en config.json.\r\n"
            . "   Las impresoras no configuradas quedan en 'Sin impresora' (no disponible).\r\n"
            . "5. Incluye SumatraPDF.exe (32 bits portable) para impresion silenciosa instantanea de\r\n"
            . "   Facturas A4/Media A4, Pagares y Recibos en Windows 7, 8, 10 y 11 sin errores de drivers.\r\n";
        $zip->addFromString($carpeta . 'LEEME_INSTALACION.txt', $leeme);

        $zip->close();

        return response()->download($zipPath, 'LaMarina-PrintMonitor-Windows.zip', [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }
}
