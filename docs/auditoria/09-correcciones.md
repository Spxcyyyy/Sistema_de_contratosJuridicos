# Correcciones aplicadas y verificación · 24 de diciembre de 2026

La revisión de origen es `ddd168d`. Se corrigieron los ocho hallazgos del [inventario](02-inventario-hallazgos.md). Las pruebas usaron bases desechables; no se ejecutó una reparación de datos históricos ni se modificó el esquema.

| ID | Cambio aplicado | Evidencia posterior |
|---|---|---|
| AUD-01 | Versión del formulario calculada con el contrato y las filas de firmantes. Bloqueo del contrato antes de releer y escribir en edición, baja y marcado. | Dos sesiones: el formulario anterior mostró el aviso y conservó a Ana. Una edición vigente sí pudo retirarla. Los formularios abiertos antes del despliegue deben recargarse. |
| AUD-02 | Lectura bloqueante de los administradores activos en la misma transacción que el cambio o baja. | Se rechazaron baja, desactivación y cambio de rol del único administrador. Ante dos cambios de rol simultáneos, uno se guardó y el otro recibió el aviso; SQL confirmó un administrador activo. |
| AUD-03 | Conteo previo y consulta acotada. PDF dibujado por filas en el lienzo de Dompdf. Máximos: 500 contratos en PDF; 10 000 contratos y 20 000 celdas de datos en Excel. | Con 10 000 × 8, ambos formatos dieron aviso sin HTTP 500. Con 500 × 8 se descargaron ambos. Se extrajeron 500 códigos distintos en 42 páginas PDF con encabezados y nombres acentuados. El XLSX de 2 500 × 8 contenía 2 500 filas más encabezado. |
| AUD-04 | Código provisional, recalculado en el servidor al guardar sobre el mayor consecutivo anual, incluyendo eliminados. Restricción única y hasta tres intentos. | Dos formularios abiertos con el mismo código terminaron en contratos distintos. Además, tres pares de solicitudes paralelas produjeron seis códigos diferentes. |
| AUD-05 y 06 | Validación de fecha documental y catálogo de estados. Se admite conservar un estado histórico sin modificarlo. Costos limitados a la precisión de `DECIMAL(12,2)`. | El modelo rechazó el 30 de febrero, un estado ajeno al catálogo, tres decimales y un monto superior a la capacidad de la columna. |
| AUD-07 | Selecciones independientes por referencia temporal, conservando las 50 últimas por sesión. | Abrir y recargar dos detalles en la misma sesión mantuvo cada nombre y enlace. |
| AUD-08 | Uso de referencias ya cargadas al crear enlaces de firmantes, contratos y usuarios. | Detalle con 100 firmantes: el incremento de `Com_select` pasó de 112 a 11. Sin firmantes fueron 10. El listado de contratos pasó de 17 a 7. |

## Verificación reproducible

`python tests/run.py` levantó un proyecto aislado, aplicó las 12 migraciones y retiró sus volúmenes al terminar. Pasaron **122 controles de integración, 20 de flujo HTTP y 5 de reportes**. PHPStan nivel 5 terminó sin errores y se comprobó PHP_CodeSniffer con `composer cs`. En Chrome se creó y editó un contrato sin errores de JavaScript. Las pruebas adicionales de concurrencia real, extracción de PDF y conteo de consultas se realizaron por separado.

## Dependencias y operación

- Yii 2.0.56, PhpSpreadsheet 5.13.0 y `masterminds/html5` 2.13.0 instalados y fijados en `composer.lock`. `composer audit --locked` pasó de 17 avisos a 0 en la fecha de comprobación.
- Clave de cookies nueva por entorno; contraseñas de desarrollo existentes trasladadas al `.env` local ignorado para conservar el acceso al volumen. La rotación de contraseñas en bases existentes requiere coordinación con su responsable. Al desplegar se deben recrear los contenedores con `docker compose up -d` para cargar el entorno; un simple reinicio no incorpora variables nuevas.
- El respaldo y la instantánea HTML se clasificaron como archivos locales de acceso restringido. Se retiraron del índice de Git y permanecen en disco. Esto no borra copias en commits anteriores. No se reescribió el historial del repositorio.
- Se conservó la política vigente de ocultar actividad de contratos eliminados en consultas ordinarias. No se cambió la admisión de costos negativos ni la relación temporal entre fecha documental y fecha límite. Cambiar esas reglas requiere un criterio institucional.
