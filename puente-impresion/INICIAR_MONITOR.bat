@echo off
title LA MARINA - MONITOR DE IMPRESION UNIFICADO
color 0B
cd /d "%~dp0"

echo ==============================================================
echo    INICIANDO LA MARINA - MONITOR DE IMPRESION UNIFICADO v2.10
echo    Compatible con Windows 7 / 8 / 10 / 11 (32 y 64 bits)
echo ==============================================================
echo.
echo Cerrando instancias previas si existieran...
taskkill /f /im "LaMarina-PrintMonitor.exe" >nul 2>&1
taskkill /f /im "puente-hasar.exe" >nul 2>&1
taskkill /f /im "puente-hasar prog.exe" >nul 2>&1
ping -n 2 127.0.0.1 >nul

echo Iniciando servicio (HTTP :8585 / HTTPS :8586) y ventana Monitor...
echo.
"LaMarina-PrintMonitor.exe"

pause
