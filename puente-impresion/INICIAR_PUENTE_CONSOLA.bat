@echo off
title PUENTE FISCAL HASAR 2G - MONITOR DE COMUNICACION EN VIVO
color 0A
cd /d "D:\Desktop\Puente-hassar"

echo ==========================================================
echo    INICIANDO PUENTE FISCAL HASAR 2G CON MONITOR EN VIVO
echo ==========================================================
echo.
echo Cerrando instancias previas del puente si existieran...
taskkill /f /im "puente-hasar.exe" >nul 2>&1
taskkill /f /im "puente-hasar prog.exe" >nul 2>&1
timeout /t 1 /nobreak >nul

echo Iniciando monitor de comunicacion en tiempo real...
echo.
"puente-hasar prog.exe"

pause
