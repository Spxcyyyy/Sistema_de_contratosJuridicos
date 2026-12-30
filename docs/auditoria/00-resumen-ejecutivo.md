# Auditoría de convenios y contratos · 24 de diciembre de 2026

> Este diagnóstico corresponde a la revisión original. Consulta las [correcciones aplicadas y los resultados posteriores](09-correcciones.md).

**Dictamen: corregir antes de liberar la revisión `ddd168d`.** Una edición desde un formulario anterior retiró un firmante sin que el usuario lo pidiera. También fue posible dejar la aplicación sin administradores activos y ambos formatos de reporte fallaron con un volumen alcanzable de contratos.

La auditoría se ejecutó con el código de `main`, dos contenedores exclusivos y datos sintéticos. No se aplicaron correcciones a la aplicación. Las dos pruebas de regresión entregadas suman **128 comprobaciones satisfactorias de 132**; ese número no incluye los ensayos adicionales de migración, navegadores, carga y administración.

| Documento | Contenido |
|---|---|
| [Diagnóstico técnico](01-diagnostico-tecnico.md) | Versiones, análisis estático, dependencias y configuración |
| [Inventario](02-inventario-hallazgos.md) | Evidencia, impacto y ubicación de cada hallazgo |
| [Permisos](03-matriz-permisos.md) | Matriz comprobada y alcance HTTP |
| [Pruebas funcionales](04-pruebas-funcionales.md) | Flujos, navegadores y repetición de las pruebas |
| [Integridad](05-integridad-datos.md) | Transacciones, migraciones, respaldo y eliminación |
| [Rendimiento](06-rendimiento.md) | Volúmenes, consultas, tiempos y fallas de exportación |
| [Correcciones](07-plan-correcciones.md) | Orden recomendado y prueba de aceptación |
| [Informe final](08-informe-final.md) | Criterios de salida y cobertura pendiente |
