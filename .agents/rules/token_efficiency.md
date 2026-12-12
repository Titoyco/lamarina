# Regla Permanente: Optimización Máxima de Tokens

1. **Lecturas y búsquedas quirúrgicas:** Usar `Select-String` / rangos acotados (`StartLine`–`EndLine`) en lugar de leer archivos completos cuando solo se necesita una sección. Agrupar llamadas independientes en paralelo.
2. **Pensamiento y respuestas concisas:** Ir directo a la causa raíz y a la solución sin repetir código ni resúmenes extensos en el chat.
3. **Ediciones precisas:** Preferir `edit_file` puntual sobre reescrituras completas; evitar salidas largas de consola filtrando logs de tests a las líneas relevantes.
4. **Cumplimiento sin desperdicio:** Mantener intacto el protocolo de calidad (código seguro PHP 8.1+, tests verificados, espejo dual `creditos`/`app` y actualización de `/docs`) con la menor cantidad posible de turnos y tokens.
