package main

import (
	"bytes"
	"encoding/json"
	"fmt"
	"net"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"
	"unsafe"
)

// ImpresoraWindows describe una impresora instalada en Windows y su estado en tiempo real
type ImpresoraWindows struct {
	Nombre        string `json:"nombre"`
	Driver        string `json:"driver"`
	Puerto        string `json:"puerto"`
	EstadoCodigo  string `json:"estado_codigo"`
	EstadoTexto   string `json:"estado_texto"`
	Disponible    bool   `json:"disponible"`
	Predeterminada bool  `json:"predeterminada"`
	Compartida    bool   `json:"compartida"`
	TipoSugerido  string `json:"tipo_sugerido"` // etiquetas | comandera | documentos | otro
}

var (
	printersCache   []ImpresoraWindows
	printersCacheAt time.Time
	printersMu      sync.Mutex
)

// Win32 winspool.drv para envío RAW directo a Zebra (EPL2/ZPL) y Comanderas (ESC/POS)
var (
	winspool             = syscall.NewLazyDLL("winspool.drv")
	procOpenPrinterW     = winspool.NewProc("OpenPrinterW")
	procClosePrinter     = winspool.NewProc("ClosePrinter")
	procStartDocPrinterW = winspool.NewProc("StartDocPrinterW")
	procEndDocPrinter    = winspool.NewProc("EndDocPrinter")
	procStartPagePrinter = winspool.NewProc("StartPagePrinter")
	procEndPagePrinter   = winspool.NewProc("EndPagePrinter")
	procWritePrinter     = winspool.NewProc("WritePrinter")
)

type docInfo1W struct {
	DocName    *uint16
	OutputFile *uint16
	Datatype   *uint16
}

func enviarRawWindows(nombreImpresora, tituloDoc string, datos []byte) error {
	if strings.TrimSpace(nombreImpresora) == "" {
		return fmt.Errorf("no se configuró ninguna impresora de Windows para este canal")
	}

	pName, err := syscall.UTF16PtrFromString(nombreImpresora)
	if err != nil {
		return err
	}

	var hPrinter uintptr
	r1, _, lastErr := procOpenPrinterW.Call(
		uintptr(unsafe.Pointer(pName)),
		uintptr(unsafe.Pointer(&hPrinter)),
		0,
	)
	if r1 == 0 || hPrinter == 0 {
		return fmt.Errorf("no se pudo abrir la impresora '%s' en Windows: %v", nombreImpresora, lastErr)
	}
	defer procClosePrinter.Call(hPrinter)

	if tituloDoc == "" {
		tituloDoc = "LaMarina PrintJob"
	}
	pDocName, _ := syscall.UTF16PtrFromString(tituloDoc)
	pDatatype, _ := syscall.UTF16PtrFromString("RAW")

	di := docInfo1W{
		DocName:    pDocName,
		OutputFile: nil,
		Datatype:   pDatatype,
	}

	r2, _, lastErr := procStartDocPrinterW.Call(
		hPrinter,
		1,
		uintptr(unsafe.Pointer(&di)),
	)
	if r2 == 0 {
		return fmt.Errorf("StartDocPrinter falló en '%s': %v", nombreImpresora, lastErr)
	}
	defer procEndDocPrinter.Call(hPrinter)

	r3, _, lastErr := procStartPagePrinter.Call(hPrinter)
	if r3 == 0 {
		return fmt.Errorf("StartPagePrinter falló en '%s': %v", nombreImpresora, lastErr)
	}
	defer procEndPagePrinter.Call(hPrinter)

	var written uint32
	if len(datos) > 0 {
		r4, _, lastErr := procWritePrinter.Call(
			hPrinter,
			uintptr(unsafe.Pointer(&datos[0])),
			uintptr(len(datos)),
			uintptr(unsafe.Pointer(&written)),
		)
		if r4 == 0 {
			return fmt.Errorf("WritePrinter falló en '%s': %v", nombreImpresora, lastErr)
		}
	}

	return nil
}

func enviarRawIP(ip string, puerto int, datos []byte) error {
	if strings.TrimSpace(ip) == "" {
		return fmt.Errorf("no se configuró la dirección IP para este canal")
	}
	if puerto <= 0 {
		puerto = 9100
	}
	addr := net.JoinHostPort(strings.TrimSpace(ip), strconv.Itoa(puerto))
	conn, err := net.DialTimeout("tcp", addr, 4*time.Second)
	if err != nil {
		return fmt.Errorf("no se pudo conectar por TCP a %s: %w", addr, err)
	}
	defer conn.Close()
	_ = conn.SetWriteDeadline(time.Now().Add(8 * time.Second))
	_, err = conn.Write(datos)
	if err != nil {
		return fmt.Errorf("error enviando datos a %s: %w", addr, err)
	}
	return nil
}

func sugerirTipoImpresora(nombre, driver string) string {
	s := strings.ToLower(nombre + " " + driver)
	if strings.Contains(s, "zebra") || strings.Contains(s, "zdesigner") || strings.Contains(s, "tlp") || strings.Contains(s, "gc420") || strings.Contains(s, "gk420") || strings.Contains(s, "zd") || strings.Contains(s, "etiquet") || strings.Contains(s, "label") {
		return "etiquetas"
	}
	if strings.Contains(s, "pos58") || strings.Contains(s, "pos80") || strings.Contains(s, "pos-") || strings.Contains(s, "tm-t") || strings.Contains(s, "receipt") || strings.Contains(s, "termica") || strings.Contains(s, "thermal") || strings.Contains(s, "xp-80") || strings.Contains(s, "xp-58") || strings.Contains(s, "bixolon") || strings.Contains(s, "epson tm") || strings.Contains(s, "hasar") {
		return "comandera"
	}
	if strings.Contains(s, "laser") || strings.Contains(s, "hp ") || strings.Contains(s, "epson") || strings.Contains(s, "samsung") || strings.Contains(s, "brother") || strings.Contains(s, "canon") || strings.Contains(s, "ricoh") || strings.Contains(s, "xerox") || strings.Contains(s, "pdf") {
		return "documentos"
	}
	return "otro"
}

func traducirEstadoImpresora(status string, workOffline bool) (string, bool) {
	st := strings.TrimSpace(status)
	low := strings.ToLower(st)
	if workOffline || strings.Contains(low, "offline") {
		return "Desconectada / Offline", false
	}
	if strings.Contains(low, "error") {
		return "Error de impresora", false
	}
	if strings.Contains(low, "paperout") || strings.Contains(low, "no paper") {
		return "Sin papel", false
	}
	if strings.Contains(low, "paperjam") {
		return "Atasco de papel", false
	}
	if strings.Contains(low, "paused") {
		return "En pausa", false
	}
	if strings.Contains(low, "dooropen") {
		return "Tapa abierta", false
	}
	if strings.Contains(low, "printing") || strings.Contains(low, "busy") {
		return "Imprimiendo", true
	}
	if low == "" || low == "normal" || low == "idle" || low == "0" || low == "3" {
		return "Disponible", true
	}
	return st, true
}

// listarImpresorasWindows consulta las impresoras instaladas y su estado real
func listarImpresorasWindows(forzar bool) ([]ImpresoraWindows, error) {
	printersMu.Lock()
	defer printersMu.Unlock()

	if !forzar && len(printersCache) > 0 && time.Since(printersCacheAt) < 4*time.Second {
		out := make([]ImpresoraWindows, len(printersCache))
		copy(out, printersCache)
		return out, nil
	}

	psScript := `
$ErrorActionPreference = 'SilentlyContinue'
$wmi = @{}
Get-CimInstance Win32_Printer | ForEach-Object { $wmi[$_.Name] = $_ }
$list = @()
Get-Printer | Sort-Object Name | ForEach-Object {
    $w = $wmi[$_.Name]
    $list += [PSCustomObject]@{
        Name           = [string]$_.Name
        DriverName     = [string]$_.DriverName
        PortName       = [string]$_.PortName
        PrinterStatus  = [string]$_.PrinterStatus
        Shared         = [bool]$_.Shared
        WorkOffline    = if ($w) { [bool]$w.WorkOffline } else { $false }
        Default        = if ($w) { [bool]$w.Default } else { $false }
    }
}
$list | ConvertTo-Json -Compress
`
	cmd := exec.Command("powershell.exe", "-NoProfile", "-NonInteractive", "-Command", psScript)
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	var stdout, stderr bytes.Buffer
	cmd.Stdout = &stdout
	cmd.Stderr = &stderr

	if err := cmd.Run(); err != nil {
		return printersCache, fmt.Errorf("error consultando impresoras Windows: %v (%s)", err, stderr.String())
	}

	raw := strings.TrimSpace(stdout.String())
	if raw == "" {
		printersCache = []ImpresoraWindows{}
		printersCacheAt = time.Now()
		return printersCache, nil
	}

	type psPrinter struct {
		Name          string `json:"Name"`
		DriverName    string `json:"DriverName"`
		PortName      string `json:"PortName"`
		PrinterStatus string `json:"PrinterStatus"`
		Shared        bool   `json:"Shared"`
		WorkOffline   bool   `json:"WorkOffline"`
		Default       bool   `json:"Default"`
	}

	var parsed []psPrinter
	if strings.HasPrefix(raw, "{") {
		var single psPrinter
		if err := json.Unmarshal([]byte(raw), &single); err == nil {
			parsed = append(parsed, single)
		}
	} else {
		_ = json.Unmarshal([]byte(raw), &parsed)
	}

	res := make([]ImpresoraWindows, 0, len(parsed))
	for _, p := range parsed {
		estTxt, disp := traducirEstadoImpresora(p.PrinterStatus, p.WorkOffline)
		res = append(res, ImpresoraWindows{
			Nombre:         p.Name,
			Driver:         p.DriverName,
			Puerto:         p.PortName,
			EstadoCodigo:   p.PrinterStatus,
			EstadoTexto:    estTxt,
			Disponible:     disp,
			Predeterminada: p.Default,
			Compartida:     p.Shared,
			TipoSugerido:   sugerirTipoImpresora(p.Name, p.DriverName),
		})
	}

	printersCache = res
	printersCacheAt = time.Now()
	out := make([]ImpresoraWindows, len(res))
	copy(out, res)
	return out, nil
}

// probarDisponibilidadIP verifica conectividad rápida por TCP hacia una impresora en red
func probarDisponibilidadIP(ip string, puerto int) (bool, string) {
	ip = strings.TrimSpace(ip)
	if ip == "" {
		return false, "Sin IP configurada"
	}
	if puerto <= 0 {
		puerto = 9100
	}
	addr := net.JoinHostPort(ip, strconv.Itoa(puerto))
	conn, err := net.DialTimeout("tcp", addr, 1200*time.Millisecond)
	if err != nil {
		return false, fmt.Sprintf("Inaccesible (%s)", addr)
	}
	_ = conn.Close()
	return true, fmt.Sprintf("Disponible (%s)", addr)
}

// abrirPropiedadesWindows abre el diálogo nativo de Windows de Propiedades (/p) o Preferencias (/e)
func abrirPropiedadesWindows(nombreImpresora string, preferencias bool) error {
	nombreImpresora = strings.TrimSpace(nombreImpresora)
	if nombreImpresora == "" {
		return fmt.Errorf("seleccione primero una impresora de Windows")
	}
	flag := "/p"
	if preferencias {
		flag = "/e"
	}
	cmd := exec.Command("rundll32.exe", "printui.dll,PrintUIEntry", flag, "/n", nombreImpresora)
	return cmd.Start()
}

func buscarNavegadorHeadless() string {
	pf86 := os.Getenv("ProgramFiles(x86)")
	pf := os.Getenv("ProgramFiles")
	candidatos := []string{
		filepath.Join(pf86, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(pf, "Microsoft", "Edge", "Application", "msedge.exe"),
		filepath.Join(pf, "Google", "Chrome", "Application", "chrome.exe"),
		filepath.Join(pf86, "Google", "Chrome", "Application", "chrome.exe"),
	}
	for _, c := range candidatos {
		if c != "" {
			if _, err := os.Stat(c); err == nil {
				return c
			}
		}
	}
	return ""
}

func buscarSumatraPDF() string {
	if exe, err := os.Executable(); err == nil {
		cand := filepath.Join(filepath.Dir(exe), "SumatraPDF.exe")
		if _, err := os.Stat(cand); err == nil {
			return cand
		}
	}
	if _, err := os.Stat("SumatraPDF.exe"); err == nil {
		if abs, err := filepath.Abs("SumatraPDF.exe"); err == nil {
			return abs
		}
	}
	return ""
}

// imprimirHTMLSilencioso convierte HTML (o URL) a PDF con Edge/Chrome headless y lo envía silenciosamente a la impresora Windows elegida
func imprimirHTMLSilencioso(nombreImpresora, htmlContenido, urlOrigen string, copias int) error {
	if strings.TrimSpace(nombreImpresora) == "" {
		return fmt.Errorf("no se configuró impresora de Windows para documentos")
	}
	if copias < 1 {
		copias = 1
	}

	tmpDir, err := os.MkdirTemp("", "lamarina-print-*")
	if err != nil {
		return fmt.Errorf("no se pudo crear directorio temporal: %w", err)
	}
	defer os.RemoveAll(tmpDir)

	pdfPath := filepath.Join(tmpDir, "documento.pdf")
	targetInput := urlOrigen

	if strings.TrimSpace(htmlContenido) != "" {
		htmlPath := filepath.Join(tmpDir, "documento.html")
		if err := os.WriteFile(htmlPath, []byte(htmlContenido), 0644); err != nil {
			return fmt.Errorf("error guardando HTML temporal: %w", err)
		}
		targetInput = "file:///" + strings.ReplaceAll(htmlPath, "\\", "/")
	}
	if strings.TrimSpace(targetInput) == "" {
		return fmt.Errorf("debe enviar 'html' o 'url' para imprimir el documento")
	}

	// 1. Renderizar HTML -> PDF respetando exactamente CSS @page (A4, Media A4 210x148mm, etc.)
	browser := buscarNavegadorHeadless()
	if browser == "" {
		return fmt.Errorf("no se encontró Microsoft Edge ni Google Chrome para renderizar el documento")
	}

	profileDir := filepath.Join(tmpDir, "edge-profile")
	args := []string{
		"--headless=new",
		"--disable-gpu",
		"--no-first-run",
		"--no-default-browser-check",
		"--no-pdf-header-footer",
		"--disable-extensions",
		"--user-data-dir=" + profileDir,
		"--print-to-pdf=" + pdfPath,
		targetInput,
	}
	cmdRender := exec.Command(browser, args...)
	cmdRender.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	var renderErr bytes.Buffer
	cmdRender.Stderr = &renderErr
	if err := cmdRender.Run(); err != nil {
		return fmt.Errorf("error generando PDF con navegador headless: %v (%s)", err, strings.TrimSpace(renderErr.String()))
	}

	if st, err := os.Stat(pdfPath); err != nil || st.Size() == 0 {
		return fmt.Errorf("el PDF generado resultó vacío")
	}

	// 2. Ruta rápida opcional: SumatraPDF.exe junto al monitor
	if sumatra := buscarSumatraPDF(); sumatra != "" {
		settings := fmt.Sprintf("%dx,noscale", copias)
		cmdPrint := exec.Command(sumatra, "-print-to", nombreImpresora, "-print-settings", settings, "-silent", pdfPath)
		cmdPrint.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
		if err := cmdPrint.Run(); err == nil {
			return nil
		}
	}

	// 3. Motor nativo Windows 10/11 (cero dependencias): WinRT Windows.Data.Pdf + System.Drawing.Printing.PrintDocument
	return imprimirPDFNativoWindows(pdfPath, nombreImpresora, copias)
}

func imprimirPDFNativoWindows(pdfPath, nombreImpresora string, copias int) error {
	psPath := pdfPath + ".ps1"
	psCode := `
param(
    [Parameter(Mandatory=$true)][string]$PdfPath,
    [Parameter(Mandatory=$true)][string]$PrinterName,
    [int]$Copies = 1
)
$ErrorActionPreference = 'Stop'

Add-Type -AssemblyName System.Drawing
Add-Type -AssemblyName System.Runtime.WindowsRuntime

$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation` + "`1" + `'
})[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object {
    $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction'
})[0]

function Await-Op($WinRtTask, $ResultType) {
    $netTask = $asTaskGeneric.MakeGenericMethod($ResultType).Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
    return $netTask.Result
}
function Await-Act($WinRtTask) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtTask))
    $netTask.Wait(-1) | Out-Null
}

[void][Windows.Storage.StorageFile, Windows.Storage, ContentType=WindowsRuntime]
[void][Windows.Data.Pdf.PdfDocument, Windows.Data.Pdf, ContentType=WindowsRuntime]
[void][Windows.Data.Pdf.PdfPageRenderOptions, Windows.Data.Pdf, ContentType=WindowsRuntime]
[void][Windows.Storage.Streams.InMemoryRandomAccessStream, Windows.Storage.Streams, ContentType=WindowsRuntime]

$file = Await-Op ([Windows.Storage.StorageFile]::GetFileFromPathAsync($PdfPath)) ([Windows.Storage.StorageFile])
$pdf  = Await-Op ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])

$pageCount = [int]$pdf.PageCount
if ($pageCount -le 0) { throw "El PDF no tiene páginas" }

$images = New-Object System.Collections.Generic.List[System.Drawing.Image]
try {
    for ($i = 0; $i -lt $pageCount; $i++) {
        $page = $pdf.GetPage([uint32]$i)
        $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
        # 240 DPI para nitidez perfecta de códigos QR y textos pequeños
        $scale = 240.0 / 96.0
        $opts.DestinationWidth  = [uint32][Math]::Round($page.Size.Width * $scale)
        $opts.DestinationHeight = [uint32][Math]::Round($page.Size.Height * $scale)
        $mem = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
        Await-Act ($page.RenderToStreamAsync($mem, $opts))
        $mem.Seek(0)
        $netStream = [System.IO.WindowsRuntimeStreamExtensions]::AsStreamForRead($mem)
        $ms = New-Object System.IO.MemoryStream
        $netStream.CopyTo($ms)
        $ms.Position = 0
        $img = [System.Drawing.Image]::FromStream($ms)
        $images.Add($img)
        $page.Dispose()
    }

    $doc = New-Object System.Drawing.Printing.PrintDocument
    $doc.DocumentName = "LaMarina - Documento"
    $doc.PrinterSettings.PrinterName = $PrinterName
    if (-not $doc.PrinterSettings.IsValid) {
        throw "La impresora '$PrinterName' no es válida o no está disponible en Windows."
    }
    $doc.PrinterSettings.Copies = [int16][Math]::Max(1, $Copies)
    $doc.OriginAtMargins = $false
    $doc.DefaultPageSettings.Margins = New-Object System.Drawing.Printing.Margins(0, 0, 0, 0)

    $script:currentIndex = 0
    $doc.add_QueryPageSettings({
        param($sender, $e)
        $img = $images[$script:currentIndex]
        $e.PageSettings.Landscape = ($img.Width -gt $img.Height)
    })
    $doc.add_PrintPage({
        param($sender, $e)
        $img = $images[$script:currentIndex]
        $bounds = $e.PageBounds
        # Mantener proporción exacta dentro de la página sin recortar
        $ratioX = $bounds.Width / [double]$img.Width
        $ratioY = $bounds.Height / [double]$img.Height
        $ratio = [Math]::Min($ratioX, $ratioY)
        $drawW = [int][Math]::Round($img.Width * $ratio)
        $drawH = [int][Math]::Round($img.Height * $ratio)
        $e.Graphics.InterpolationMode = [System.Drawing.Drawing2D.InterpolationMode]::HighQualityBicubic
        $e.Graphics.DrawImage($img, 0, 0, $drawW, $drawH)
        $script:currentIndex++
        $e.HasMorePages = ($script:currentIndex -lt $images.Count)
    })
    $doc.Print()
    $doc.Dispose()
} finally {
    foreach ($im in $images) { $im.Dispose() }
}
`
	if err := os.WriteFile(psPath, []byte(psCode), 0644); err != nil {
		return err
	}

	cmd := exec.Command("powershell.exe",
		"-NoProfile", "-NonInteractive", "-ExecutionPolicy", "Bypass",
		"-File", psPath,
		"-PdfPath", pdfPath,
		"-PrinterName", nombreImpresora,
		"-Copies", fmt.Sprintf("%d", copias),
	)
	cmd.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	var outBuf, errBuf bytes.Buffer
	cmd.Stdout = &outBuf
	cmd.Stderr = &errBuf
	if err := cmd.Run(); err != nil {
		msg := strings.TrimSpace(errBuf.String())
		if msg == "" {
			msg = strings.TrimSpace(outBuf.String())
		}
		return fmt.Errorf("error imprimiendo PDF en '%s': %v %s", nombreImpresora, err, msg)
	}
	return nil
}

// imprimirPDFRawIP envía PDF/PS directo por TCP :9100 si la láser es de red por IP
func imprimirHTMLPorIP(ip string, puerto int, htmlContenido, urlOrigen string) error {
	tmpDir, err := os.MkdirTemp("", "lamarina-ip-print-*")
	if err != nil {
		return err
	}
	defer os.RemoveAll(tmpDir)

	pdfPath := filepath.Join(tmpDir, "documento.pdf")
	targetInput := urlOrigen
	if strings.TrimSpace(htmlContenido) != "" {
		htmlPath := filepath.Join(tmpDir, "documento.html")
		if err := os.WriteFile(htmlPath, []byte(htmlContenido), 0644); err != nil {
			return err
		}
		targetInput = "file:///" + strings.ReplaceAll(htmlPath, "\\", "/")
	}
	browser := buscarNavegadorHeadless()
	if browser == "" {
		return fmt.Errorf("no se encontró Edge/Chrome para generar PDF")
	}
	profileDir := filepath.Join(tmpDir, "edge-profile")
	cmdRender := exec.Command(browser,
		"--headless=new", "--disable-gpu", "--no-first-run", "--no-pdf-header-footer",
		"--user-data-dir="+profileDir, "--print-to-pdf="+pdfPath, targetInput,
	)
	cmdRender.SysProcAttr = &syscall.SysProcAttr{HideWindow: true}
	if err := cmdRender.Run(); err != nil {
		return err
	}
	pdfBytes, err := os.ReadFile(pdfPath)
	if err != nil {
		return err
	}
	return enviarRawIP(ip, puerto, pdfBytes)
}
