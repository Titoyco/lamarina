# La Marina — Monitor y Servicio de Impresión Unificado (Go v2.3)

Servicio local en **Go** (100% biblioteca estándar + Win32 `winspool.drv` nativo, **sin dependencia de PowerShell** para detectar impresoras) compilado como binario universal **32 bits (`x86`, NT 6.1)** compatible con **Windows 7, Windows 8, Windows 10 y Windows 11 (32 y 64 bits)** (`HTTP :8585` / `HTTPS :8586`):

1. **🖨️ Controlador Fiscal Hasar 2G** (XML/HTTP oficial, retrocompatible 100% con `/imprimir`, `/cierre-z`, `/test`, `/proximo-numero`, `/cancelar`).
2. **🏷️ Impresoras de Etiquetas Zebra** (`TLP 2844` en **EPL2** y `GC420t` en **EPL2** o **ZPL II**, 203 DPI, RAW directo a Windows Spooler o TCP `:9100`).
3. **🧾 Comanderas Térmicas** (58mm / 80mm, **ESC/POS** nativo con código QR ARCA y corte automático, o impresión PDF silenciosa).
4. **📄 Impresoras de Documentos / Pagarés** (HP Láser, Epson sistema continuo, Samsung, etc.): impresión silenciosa HTML → PDF con Edge/Chrome headless (`--headless=new` con fallback `--headless`, timeout 25s) + motor principal universal **`SumatraPDF.exe` (32 bits portable incluido en el paquete)** sin PowerShell ni errores WOW64/drivers, con fallback automático a PowerShell nativo 64-bit (`Sysnative`) WinRT `Windows.Data.Pdf` o Adobe/Foxit Reader.
5. **🔍 Detección Win32 Instantánea (`OpenPrinterW` + `GetPrinterW` / `EnumPrintersW`) y Consola Anti-Congelamiento:** consulta únicamente la impresora destino en `< 2 ms` sin recorrer impresoras de red desconectadas, deshabilita automáticamente **QuickEdit Mode** de `cmd.exe` vía Win32 `SetConsoleMode` y usa canal `stdout` asíncrono no-bloqueante para que hacer clic o escribir en la consola negra nunca trabe ninguna impresión.

## Uso rápido
- Ejecutar **`INICIAR_MONITOR.bat`** o directamente **`LaMarina-PrintMonitor.exe`**.
- Se abre automáticamente la ventana gráfica del Monitor (`http://127.0.0.1:8585/`).
- Si se cierra la ventana del navegador, reabrir con **`ABRIR_VENTANA_MONITOR.bat`** o entrando a `http://127.0.0.1:8585/`.
- Para iniciarlo sin abrir la ventana gráfica: `LaMarina-PrintMonitor.exe --no-ui`.

## Compilación universal compatible con Windows 7–11 (32 y 64 bits)
> **Importante:** Go 1.21+ abandonó el soporte de Windows 7 (marca el PE con `OS=10.0` y usa APIs de Win10). Para generar un ejecutable compatible desde Windows 7 32-bit hasta Windows 11 64-bit, compilar siempre con **Go 1.20.14** y `GOARCH=386`:

```powershell
$env:GOTOOLCHAIN='go1.20.14'
$env:GOOS='windows'
$env:GOARCH='386'
$env:CGO_ENABLED='0'
go vet ./...
go test -v ./...
go build -trimpath -ldflags="-s -w" -o LaMarina-PrintMonitor.exe .
```
