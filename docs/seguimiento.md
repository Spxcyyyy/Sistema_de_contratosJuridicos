# Panel, vencimientos e historial

## Regresar a la pantalla de origen

Desde el contrato, **Regresar** vuelve a la firma concreta, al panel, a la página
del historial general o al listado desde el que se abrió. Si entraste desde
Firmas, pulsa **Regresar** una segunda vez para volver a la tabla de firmas.
Agregar notas, marcar o desmarcar firmas y paginar el historial del contrato
mantiene el origen. Cada detalle de firma tiene su propia referencia de sesión.
Si ha caducado, la firma ya no pertenece al contrato o el origen no está
permitido para tu rol, el contrato ofrece volver al listado de contratos.

Los enlaces desde listados guardan los filtros, el orden y la página. En
reportes, **Cambiar selección**, **Cancelar** y **Regresar a contratos** vuelven
al mismo listado. La selección se conserva en la pestaña del navegador.

## Reportes de contratos seleccionados

En **Contratos**, marca las casillas y pulsa **Reporte de seleccionados**.
La casilla del encabezado marca únicamente la página visible. Puedes acumular
hasta 500 contratos entre páginas y filtros en la misma pestaña; **Limpiar
selección** vacía el conjunto. Antes de descargar se muestran los códigos
seleccionados y puedes elegir columnas y formato PDF o Excel.
Este reporte usa exactamente la selección, sin aplicar fechas adicionales.
El botón **Generar reporte** conserva la opción general por rango de fechas.

Las selecciones vacías, inválidas o con contratos eliminados se rechazan sin
exportar otros contratos. Excel utiliza PhpSpreadsheet (instalado con
Composer).

Los reportes PDF admiten hasta 500 contratos. En Excel se admiten hasta
10 000 contratos y 20 000 celdas de datos (2 500 filas con ocho columnas).
Si se supera el límite se conserva la pantalla de opciones con un aviso.
Divide el rango de fechas o selecciona grupos de contratos desde el listado.

## Seguimiento

Al iniciar sesión, **Inicio** muestra contratos totales, contratos en proceso,
firmas pendientes, contratos concluidos, vencidos y próximos a vencer. Las
tarjetas abren el listado con el filtro correspondiente. La tarjeta de firmas
cuenta firmas individuales; su enlace muestra los contratos que las contienen.

La **fecha límite** es opcional y se captura al crear o editar un contrato.
Los contratos existentes mantienen la fecha vacía hasta que se les asigne una.
Los avisos internos aparecen desde siete días antes, incluyendo el día límite.
Al día siguiente se consideran vencidos. Se utiliza la zona horaria del sistema
(America/Mexico_City). Solo se generan avisos para contratos en «En proceso de firmas».
Los avisos se recalculan al abrir el panel o el contrato;
no se envían correos ni notificaciones del navegador.

El **historial** registra altas, modificaciones y eliminaciones del contrato,
sus firmantes y sus notas realizadas mediante los modelos de la aplicación.
Muestra usuario, fecha y valores anteriores/nuevos. El detalle del contrato
muestra 20 eventos por página; el historial general se abre desde Inicio.
Se conserva el código del contrato y el nombre del usuario aun si se eliminan.
El registro comienza al instalar esta actualización: no reconstruye actividad
anterior ni captura cambios directos en SQL, `updateAll` o `deleteAll`.

Editar un contrato conserva los identificadores, estados y fechas de sus
firmantes. Quitar un firmante de la edición lo elimina y deja registro.
Los únicos estados del contrato son «En proceso de firmas» y «Todas las firmas
recabadas». El segundo requiere al menos un firmante y ninguna firma pendiente.
Agregar una firma pendiente reabre el contrato. «Firmado» sigue siendo un
estado de una firma individual.
En el detalle del contrato, desmarcar una firma la devuelve a Pendiente, borra
su fecha de firma y registra el cambio en el historial. Si el contrato estaba
en «Todas las firmas recabadas», vuelve a «En proceso de firmas».

El código de alta es provisional hasta confirmar el guardado. En edición,
si otra persona cambia el contrato o sus firmantes, el sistema descarta
el envío desactualizado y muestra una advertencia con la versión vigente.
Vuelve a aplicar los cambios deseados sobre esa versión.

## Instalación en otro entorno

```sh
docker compose exec -T php php yii migrate --interactive=0
docker compose restart php
```

La migración de seguimiento agrega `contratos.fecha_vencimiento` y `contrato_actividad`, con
índices para vencimientos e historial. Revertirla elimina la fecha y el historial.

La migración `m261229_000001_retirar_estados_contrato` da de baja lógica los
contratos activos en «Cancelado» o «Firmado», con sus firmas y notas. Registra
las bajas en el historial y bloquea esos dos estados en contratos activos
desde MariaDB. Revertir la restricción no reactiva los registros.
