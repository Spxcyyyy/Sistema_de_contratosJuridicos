# Inventario de hallazgos

Severidades: P0 bloquea la liberación por retirar información sin autorización funcional; P1 afecta operación principal o continuidad; P2 afecta un flujo recuperable. La baja del firmante es **lógica**, no destrucción física.

| ID | Severidad / evidencia | Esperado → observado | Fuente |
|---|---|---|---|
| AUD-01 | P0 · reproducido HTTP | Dos sesiones abren el mismo contrato. A agrega a Ana; B cambia solo el costo desde el formulario anterior. Ana debe conservarse o B recibir un conflicto. Desapareció de la tabla de firmantes y quedó una baja en el historial. | `controllers/ContratoController.php:164-192`, `guardarFirmas()` |
| AUD-02 | P1 · reproducido HTTP y SQL | El único administrador cambia su propio rol a Jurídicos en el formulario normal. Se aceptó el cambio (302); quedaron **0** administradores activos. La protección de autoeliminación sí funcionó. | `controllers/UserController.php:64-95` |
| AUD-03 | P1 · reproducido HTTP y logs | Reporte general con 10 000 filas y ocho columnas. PDF y XLSX devolvieron 500; PHP registró dos agotamientos de 134 217 728 bytes. No se entregó archivo válido. | `controllers/ContratoController.php:249-258,283-345` |
| AUD-04 | P2 · reproducido HTTP | Dos formularios de alta abiertos antes de guardar muestran el mismo consecutivo. El segundo guardado no crea un duplicado, pero devuelve el mismo código de solo lectura; reenviar sin reabrir no resuelve el conflicto. | `models/Contrato.php:121-135`, `views/contrato/_form.php:18` |
| AUD-05 | P2 · reproducido en modelo y HTTP | El modelo acepta el 30 de febrero como `fecha_documento`. MariaDB estricta rechazó el guardado; no se persistió. El usuario recibe el error general del guardado, no la validación del campo. El 29 de febrero de 2024 sí se guardó. | `models/Contrato.php:78-86`, `controllers/ContratoController.php:156-160` |
| AUD-06 | P2 · reproducido en modelo | Un estado ajeno a las cuatro opciones del formulario supera la validación del modelo. Las consultas de seguimiento clasifican como «en proceso» por exclusión; revisar compatibilidad con estados históricos antes de restringir el catálogo. | `models/Contrato.php:80-87`, `models/ContratoQuery.php:9-12` |
| AUD-07 | P2 · reproducido HTTP | En la misma sesión se abrió «Firma de Alfa», luego «Firma de Beta». Al volver a cargar la URL del primer detalle apareció Beta. El registro no cambió en BD; cambió el objeto mostrado. | `controllers/FirmaController.php:64-88` |
| AUD-08 | P2 · medido | Un detalle con 100 firmantes produjo un incremento de 112 `SELECT` en MariaDB. La generación de URLs consulta la referencia la primera vez por cada registro. | `components/PublicRecordUrlRule.php:33-40`, `views/contrato/view.php:83-100` |

**Otros riesgos confirmados por inspección:** dependencias con avisos, material de configuración y respaldo en Git, cobertura de análisis incompleta: ver [diagnóstico](01-diagnostico-tecnico.md).

**Decisiones funcionales, no bugs confirmados:** quién puede ver el historial de un contrato eliminado; si se admiten costos negativos o vencimientos anteriores al documento. La recuperación repetida secuencialmente produjo una sola solicitud; no se demostró duplicación concurrente. Las consultas repetidas y el fallo de exportación son hallazgos distintos.
