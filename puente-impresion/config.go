package main

import (
	"encoding/json"
	"log"
	"os"
	"path/filepath"
	"sync"
)

// CanalConfig define la configuración de cada canal de impresión (fiscal, etiquetas, comandera, documentos)
type CanalConfig struct {
	ID               string                 `json:"id"`
	Nombre           string                 `json:"nombre"`
	Habilitado       bool                   `json:"habilitado"`
	ModoConexion     string                 `json:"modo_conexion"`     // "windows" | "ip"
	ImpresoraWindows string                 `json:"impresora_windows"` // Nombre exacto en Windows
	IP               string                 `json:"ip"`                // IP para conexión de red
	Puerto           int                    `json:"puerto"`            // Puerto TCP (ej: 80 para Hasar, 9100 para Zebra/Comandera)
	Propiedades      map[string]interface{} `json:"propiedades"`       // Propiedades específicas del canal
}

// Config representa el archivo config.json retrocompatible con puente-hasar
type Config struct {
	PuntoVentaID     int                     `json:"punto_venta_id"`
	PuntoVentaNumero int                     `json:"punto_venta_numero"`
	Sucursal         string                  `json:"sucursal"`
	PuertoLocal      int                     `json:"puerto_local"`
	PuertoLocalHTTPS int                     `json:"puerto_local_https"`
	HasarIP          string                  `json:"hasar_ip"`
	HasarPuerto      int                     `json:"hasar_puerto"`
	Modelo           string                  `json:"modelo"`
	AbrirUIAlIniciar *bool                   `json:"abrir_ui_al_iniciar,omitempty"`
	Canales          map[string]*CanalConfig `json:"canales,omitempty"`
}

var (
	appConfig     Config
	configMu      sync.RWMutex
	configPathAbs string
)

func boolPtr(b bool) *bool { return &b }

func resolverRutaConfig() string {
	if configPathAbs != "" {
		return configPathAbs
	}
	// Preferir config.json en el directorio de trabajo si existe; si no, junto al ejecutable
	if _, err := os.Stat("config.json"); err == nil {
		if abs, err := filepath.Abs("config.json"); err == nil {
			configPathAbs = abs
			return configPathAbs
		}
	}
	if exe, err := os.Executable(); err == nil {
		cand := filepath.Join(filepath.Dir(exe), "config.json")
		configPathAbs = cand
		return configPathAbs
	}
	configPathAbs = "config.json"
	return configPathAbs
}

func canalesPorDefecto(cfg *Config) map[string]*CanalConfig {
	hasarIP := cfg.HasarIP
	if hasarIP == "" {
		hasarIP = "192.168.0.199"
	}
	hasarPuerto := cfg.HasarPuerto
	if hasarPuerto <= 0 {
		hasarPuerto = 80
	}
	modelo := cfg.Modelo
	if modelo == "" {
		modelo = "SMH/PT-250F"
	}

	return map[string]*CanalConfig{
		"fiscal": {
			ID:           "fiscal",
			Nombre:       "Controlador Fiscal (Hasar 2G)",
			Habilitado:   true,
			ModoConexion: "ip",
			IP:           hasarIP,
			Puerto:       hasarPuerto,
			Propiedades: map[string]interface{}{
				"modelo":             modelo,
				"punto_venta_numero": cfg.PuntoVentaNumero,
				"sucursal":           cfg.Sucursal,
				"timeout_seg":        8,
			},
		},
		"etiquetas": {
			ID:           "etiquetas",
			Nombre:       "Impresora de Etiquetas (Zebra TLP 2844 / GC420t)",
			Habilitado:   false,
			ModoConexion: "ninguna",
			Puerto:       9100,
			Propiedades: map[string]interface{}{
				"lenguaje":       "EPL2", // EPL2 (TLP 2844 y GC420t) o ZPL (GC420t / TLP 2844-Z)
				"ancho_mm":       50.0,
				"alto_mm":        23.5,
				"gap_mm":         3.0,
				"dpi":            203,
				"oscuridad":      10, // 0..15 en EPL2 / 0..30 en ZPL
				"velocidad":      3,  // 2..6
				"offset_x":       0,  // ajuste fino en dots
				"offset_y":       0,
				"columnas":       1,
				"mostrar_precio": true,
				"cabecera":       "LA MARINA",
			},
		},
		"comandera": {
			ID:           "comandera",
			Nombre:       "Comandera Térmica (Tickets / Factura Digital)",
			Habilitado:   false,
			ModoConexion: "ninguna",
			Puerto:       9100,
			Propiedades: map[string]interface{}{
				"modo_impresion":    "escpos", // escpos | pdf_silencioso
				"ancho_mm":          80,       // 80 o 58
				"caracteres_linea":  48,       // 48 para 80mm, 32 para 58mm
				"cortar_papel":      true,
				"abrir_cajon":       false,
				"imprimir_qr":       true,
				"lineas_avance_fin": 4,
			},
		},
		"documentos": {
			ID:           "documentos",
			Nombre:       "Impresora de Documentos / Pagarés (Láser / Chorro)",
			Habilitado:   false,
			ModoConexion: "ninguna",
			Puerto:       9100,
			Propiedades: map[string]interface{}{
				"formato_defecto": "a4", // a4 | a5
				"copias":          1,
				"orientacion":     "vertical",
				"margen_mm":       0,
			},
		},
	}
}

func asegurarCanales(cfg *Config) {
	defaults := canalesPorDefecto(cfg)
	if cfg.Canales == nil {
		cfg.Canales = make(map[string]*CanalConfig)
	}
	for k, def := range defaults {
		c, ok := cfg.Canales[k]
		if !ok || c == nil {
			cfg.Canales[k] = def
			continue
		}
		if c.ID == "" {
			c.ID = def.ID
		}
		if c.Nombre == "" {
			c.Nombre = def.Nombre
		}
		if c.ModoConexion == "" {
			if c.ImpresoraWindows != "" {
				c.ModoConexion = "windows"
			} else if c.IP != "" && k == "fiscal" {
				c.ModoConexion = "ip"
			} else {
				c.ModoConexion = "ninguna"
			}
		}
		if c.ModoConexion == "windows" && c.ImpresoraWindows == "" {
			c.ModoConexion = "ninguna"
			c.Habilitado = false
		}
		if c.Puerto <= 0 {
			c.Puerto = def.Puerto
		}
		if c.Propiedades == nil {
			c.Propiedades = make(map[string]interface{})
		}
		for pk, pv := range def.Propiedades {
			if _, exists := c.Propiedades[pk]; !exists {
				c.Propiedades[pk] = pv
			}
		}
	}

	// Sincronizar campos legacy Hasar con canal fiscal (sin reactivar si se dejó explícitamente en "ninguna")
	if f := cfg.Canales["fiscal"]; f != nil {
		if f.ModoConexion != "ninguna" && f.IP == "" && cfg.HasarIP != "" {
			f.IP = cfg.HasarIP
		}
		if f.IP != "" {
			cfg.HasarIP = f.IP
		}
		if f.Puerto > 0 {
			cfg.HasarPuerto = f.Puerto
		}
	}
}

func cargarConfiguracion() {
	configMu.Lock()
	defer configMu.Unlock()

	appConfig = Config{
		PuertoLocal:      8585,
		PuertoLocalHTTPS: 8586,
		HasarIP:          "192.168.0.199",
		HasarPuerto:      80,
		Modelo:           "SMH/PT-250F",
		PuntoVentaNumero: 3,
		Sucursal:         "Trelew",
		AbrirUIAlIniciar: boolPtr(true),
	}

	ruta := resolverRutaConfig()
	data, err := os.ReadFile(ruta)
	if err != nil {
		log.Printf("⚠️  No se encontró %s, usando valores por defecto", ruta)
		asegurarCanales(&appConfig)
		return
	}

	if err := json.Unmarshal(data, &appConfig); err != nil {
		log.Printf("⚠️  Error leyendo %s: %v", ruta, err)
	}

	if appConfig.PuertoLocal <= 0 {
		appConfig.PuertoLocal = 8585
	}
	if appConfig.PuertoLocalHTTPS <= 0 {
		appConfig.PuertoLocalHTTPS = 8586
	}
	if appConfig.AbrirUIAlIniciar == nil {
		appConfig.AbrirUIAlIniciar = boolPtr(true)
	}

	asegurarCanales(&appConfig)
}

func guardarConfiguracionLocked() error {
	asegurarCanales(&appConfig)
	// Mantener campos legacy sincronizados desde el canal fiscal
	if f := appConfig.Canales["fiscal"]; f != nil {
		if f.IP != "" {
			appConfig.HasarIP = f.IP
		}
		if f.Puerto > 0 {
			appConfig.HasarPuerto = f.Puerto
		}
		if m, ok := f.Propiedades["modelo"].(string); ok && m != "" {
			appConfig.Modelo = m
		}
		if s, ok := f.Propiedades["sucursal"].(string); ok && s != "" {
			appConfig.Sucursal = s
		}
		if pv, ok := f.Propiedades["punto_venta_numero"].(float64); ok && pv > 0 {
			appConfig.PuntoVentaNumero = int(pv)
		}
	}

	raw, err := json.MarshalIndent(appConfig, "", "  ")
	if err != nil {
		return err
	}
	return os.WriteFile(resolverRutaConfig(), raw, 0644)
}

func obtenerConfigCopia() Config {
	configMu.RLock()
	defer configMu.RUnlock()
	raw, _ := json.Marshal(appConfig)
	var copia Config
	_ = json.Unmarshal(raw, &copia)
	asegurarCanales(&copia)
	return copia
}

func obtenerCanal(id string) CanalConfig {
	cfg := obtenerConfigCopia()
	if c, ok := cfg.Canales[id]; ok && c != nil {
		return *c
	}
	return CanalConfig{ID: id, ModoConexion: "windows", Puerto: 9100, Propiedades: map[string]interface{}{}}
}

func propString(m map[string]interface{}, key, def string) string {
	if m == nil {
		return def
	}
	if v, ok := m[key]; ok && v != nil {
		if s, ok := v.(string); ok {
			return s
		}
	}
	return def
}

func propFloat(m map[string]interface{}, key string, def float64) float64 {
	if m == nil {
		return def
	}
	if v, ok := m[key]; ok && v != nil {
		switch n := v.(type) {
		case float64:
			return n
		case int:
			return float64(n)
		}
	}
	return def
}

func propInt(m map[string]interface{}, key string, def int) int {
	return int(propFloat(m, key, float64(def)))
}

func propBool(m map[string]interface{}, key string, def bool) bool {
	if m == nil {
		return def
	}
	if v, ok := m[key]; ok && v != nil {
		if b, ok := v.(bool); ok {
			return b
		}
	}
	return def
}
