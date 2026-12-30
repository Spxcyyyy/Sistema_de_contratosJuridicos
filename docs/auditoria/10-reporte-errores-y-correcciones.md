# Reporte de errores y correcciones aplicadas

**Sistema para manejo de contratos jurídicos** · 24 de diciembre de 2026 · Revisión inicial: `ddd168d`

Se corrigieron y verificaron los ocho hallazgos de la auditoría y el problema de navegación reportado después. Los cambios están aplicados en el entorno local. Las pruebas usaron datos sintéticos en Docker, sin modificar la base original ni su esquema.

## Errores, correcciones y resultados

| Referencia | Error observado | Corrección y evidencia |
|---|---|---|
| AUD-01 · P0 | Guardar un formulario antiguo podía dar de baja a un firmante agregado por otra persona. | El sistema compara la versión del contrato y sus firmantes antes de guardar. En dos sesiones, rechazó el envío desactualizado, mostró un aviso y conservó al firmante. |
| AUD-02 · P1 | Un cambio de rol podía dejar al sistema sin administradores activos. | Se protegen las bajas, desactivaciones y cambios de rol. Ante dos cambios simultáneos, se aceptó uno y quedó un administrador activo. |
| AUD-03 · P1 | PDF y Excel agotaban la memoria y devolvían un error 500 con 10 000 filas y ocho columnas. | Se comprueba el tamaño antes de generar el archivo y se dibuja el PDF por filas. Ambos formatos mostraron un aviso al superar el límite y exportaron 500 filas correctamente. |
| AUD-04 · P2 | Dos altas podían mostrar el mismo código y bloquear el segundo guardado. | El servidor asigna el consecutivo al guardar y reintenta si hay una colisión. Tres pares de altas simultáneas generaron seis códigos distintos. |
| AUD-05 · P2 | El formulario aceptaba fechas inexistentes y el guardado fallaba con un mensaje genérico. | Se valida la fecha del documento antes de guardar. El modelo rechazó el 30 de febrero sin enviar el dato a MariaDB. |
| AUD-06 · P2 | Se aceptaban estados ajenos al catálogo del formulario. | Las altas y los cambios de estado quedan limitados a las cuatro opciones vigentes. Se rechazó un valor desconocido y se permite conservar un estado histórico sin modificarlo. |
| AUD-07 · P2 | Al recargar una pestaña podía aparecer la firma abierta en otra. | Cada detalle recibe una referencia temporal independiente. Dos pestañas de la misma sesión conservaron su firma al recargar. |
| AUD-08 · P2 | Al crear enlaces se repetían consultas por cada firmante. | Se reutilizan las referencias ya cargadas. Con 100 firmantes, las consultas SQL bajaron de 112 a 11. En el listado bajaron de 17 a 7. |
| NAV-01 | Desde una firma, al abrir el contrato y pulsar Regresar se perdía la firma de origen. | Regresar vuelve al detalle de la firma y, en el siguiente paso, a la tabla filtrada. Chrome confirmó el recorrido en dos pestañas distintas. |

P0: riesgo de pérdida de información operativa. P1: afecta la continuidad o una operación principal. P2: incidencia recuperable. NAV-01 identifica el caso posterior a la auditoría.

## Verificación y alcance

Pasaron **147 de 147 comprobaciones**: 122 de integración, 20 de flujos HTTP y 5 de reportes. Las pruebas de navegación se ejecutaron por separado para los tres roles, según sus permisos. Las 12 migraciones se aplicaron en una base nueva. PHPStan y PHP_CodeSniffer terminaron sin errores.

### Navegación

- **Firmas.** El recorrido contrato → detalle de firma → listado conserva filtros, orden y página. Marcar, desmarcar, agregar una nota o paginar el historial del contrato mantiene el destino de regreso.
- **Otras pantallas.** Se conserva el origen al entrar desde Inicio, el historial general y los listados de contratos y usuarios. Chrome comprobó que la selección del reporte sigue marcada al regresar al listado.
- **Referencias temporales.** Se conservan las últimas 50 selecciones de firma por sesión. Si la referencia caduca o el rol ya no permite volver a la firma, Regresar desde el contrato lleva al listado de contratos.

### Límites de exportación

| Opción | Límite aplicado | Resultado verificado |
|---|---|---|
| PDF | 500 contratos | 500 códigos distintos en 42 páginas con ocho columnas. |
| Excel | 10 000 contratos y 20 000 celdas de datos | Con ocho columnas se exportaron 2 500 filas más el encabezado. |
| Selección manual | 500 contratos por pestaña | La selección se mantuvo al volver desde el reporte y el detalle del contrato. |

Si la selección supera el límite, el sistema muestra un aviso. Para exportar más registros, divide el intervalo de fechas o genera varios archivos.

### Seguridad y datos

- **Dependencias.** Tras actualizar Yii, PhpSpreadsheet y Masterminds HTML5, los avisos de Composer pasaron de 17 a 0 en la fecha de verificación.
- **Configuración.** Las credenciales se trasladaron a un archivo local `.env` excluido de Git y se renovó la clave de cookies. El respaldo SQL y la captura HTML se retiraron del índice de Git. Sus copias locales y las de revisiones anteriores permanecen.
- **Conservación.** La baja lógica oculta los contratos eliminados en las consultas habituales y mantiene los registros en la base. Sus códigos no se reutilizan. Los costos se validan con la precisión de `DECIMAL(12,2)`.

### Pendientes

- **Administración técnica:** coordinar la rotación de las contraseñas de MariaDB conservadas para el volumen existente y revisar el acceso a las copias históricas del repositorio.
- **Área jurídica:** definir quién puede consultar el historial tras una baja y si deben permitirse costos negativos o vencimientos anteriores a la fecha del documento. Se conservan las reglas actuales.

La verificación corresponde al entorno local. No se desplegó en producción ni se repararon datos históricos.

**Evidencia:** [Inventario original](02-inventario-hallazgos.md) · [Verificación técnica](09-correcciones.md) · [Pruebas reproducibles](../../tests/README.md) · [Guía de navegación](../seguimiento.md)
