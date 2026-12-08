# La Marina — Monitor y Servicio de Impresión Unificado (Go)

Servicio local en **Go** (100% biblioteca estándar + Win32 `winspool.drv`, sin dependencias externas) que unifica en un solo ejecutable (`HTTP :8585` / `HTTPS :8586`):

1. **🖨️ Controlador Fiscal Hasar 2G** (XML/HTTP oficial, retrocompatible 100% con `/imprimir`, `/cierre-z`, `/test`, `/proximo-numero`, `/cancelar`).
2. **🏷️ Impresoras de Etiquetas Zebra** (`TLP 2844` en **EPL2** y `GC420t` en **EPL2** o **ZPL II**, 203 DPI, RAW directo a Windows Spooler o TCP `:9100`).
3. **🧾 Comanderas Térmicas** (58mm / 80mm, **ESC/POS** nativo con código QR ARCA y corte automático, o impresión PDF silenciosa).
4. **📄 Impresoras de Documentos / Pagarés** (HP Láser, Epson sistema continuo, Samsung, etc.: impresión silenciosa HTML → PDF con Edge/Chrome headless + motor nativo Windows `Windows.Data.Pdf` / `PrintDocument`, sin abrir diálogo ni cambiar la impresora predeterminada).

## Uso rápido
- Ejecutar **`INICIAR_MONITOR.bat`** o directamente **`LaMarina-PrintMonitor.exe`**.
- Se abre automáticamente la ventana gráfica del Monitor (`http://127.0.0.1:8585/`).
- Para iniciarlo sin abrir la ventana gráfica: `LaMarina-PrintMonitor.exe --no-ui`.

## Compilación desde código fuente
```powershell
go vet ./...
go test -v ./...
go build -o LaMarina-PrintMonitor.exe .
```
