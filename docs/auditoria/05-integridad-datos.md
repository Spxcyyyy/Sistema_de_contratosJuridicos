# Migraciones, transacciones y conservación

- **Instalación vacía:** 12/12 migraciones aplicadas. Una segunda ejecución indicó que no había migraciones nuevas.
- **Actualización con datos:** en otra base se aplicaron las primeras nueve migraciones, se insertó un usuario ficticio con rol `usuario` y se ejecutaron las tres restantes. El registro terminó con rol `juridicos`, `status_registro=activo` y referencia pública de 24 caracteres.
- **Esquema:** se comparó el DDL de las siete tablas de `respaldo.sql` (UTF-16 con BOM) con el generado desde cero. Coincidió en las siete al omitir únicamente el contador `AUTO_INCREMENT` y normalizar finales de línea.
- **Restauración:** se generó un dump de la base sintética y se importó en una base separada. `CHECKSUM TABLE` coincidió en las siete tablas; la de solicitudes estaba vacía en esa instantánea. No se restauraron datos identificables del repositorio.
- **Atomicidad:** se forzó un fallo controlado al insertar el firmante en la base desechable, después de iniciar el guardado del contrato. Antes y después: 10 002 contratos, 104 firmantes y 10 022 actividades; el formulario volvió con HTTP 200. Se retiró el disparador de prueba.
- **Eliminación:** se comprobó la desaparición del detalle por URL, la conservación física de los firmantes y del evento de baja, y la exclusión del historial ordinario al eliminar el padre. SQL no encontró firmantes ni notas huérfanos ni códigos duplicados en la muestra.

El control transaccional evita cambios parciales ante un error de escritura. No evita la eliminación lógica desde un formulario antiguo que se guarda correctamente: ese caso es AUD-01.
