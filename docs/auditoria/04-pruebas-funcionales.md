# Pruebas funcionales y repetición

| Prueba | Resultado |
|---|---|
| [Flujo HTTP](../../tests/functional/audit_contracts.py) | 14/16. Fallaron la conservación del firmante en edición antigua y la recuperación del código en altas concurrentes. |
| [Reglas e integración](../../tests/integration/audit_rules.php) | 114/116. Fallaron la validación del día inexistente y la del estado fuera de catálogo. |
| Formularios | Una fila extra con nombre inválido dejó 101 filas visibles para corregir y conservó solo las 100 originales en BD. Los límites de 49, 50 y 51 caracteres se comportaron correctamente. |
| Firmas | Marcar la última pendiente concluyó el contrato; desmarcar reabrió el proceso. Repetir el marcado conservó fecha; desmarcar la limpió. Firmado y Cancelado manuales se conservaron. |
| Seguimiento | Se probaron ayer, hoy, mañana, +7 y +8 días, y supresión en los tres estados excluidos. El grupo de firmas devolvió los contratos con pendientes; un filtro por código devolvió solo el contrato esperado. Rango invertido en listado: cero resultados. |
| Reportes | Selección de 0 y 501: sin XLSX; 1, 10, 100, 499 y 500: archivo válido. Contrato eliminado: selección rechazada por el modelo. Para un seleccionado se abrió el PDF y se leyó el XML del XLSX: ambos contenían `TEST-1` y el encargado esperado. |
| Chrome 159 y Edge 159 | Login, selección en dos páginas y preparación del reporte: dos contratos. En el listado no se detectó desbordamiento horizontal del documento a 390, 768 ni 1440 px; sin excepciones JS en esos recorridos. |
| Firefox 162 | Login, 10 filas en el listado, selección de una fila y contador correcto. |
| Teclado y conexión limitada | En Chrome, con 150 ms de latencia simulada, Enter agregó y retiró una fila dinámica. El campo Encargado expuso su etiqueta; el campo de firmante nuevo usó la instrucción de caracteres como nombre accesible. «Limpiar selección» devolvió el contador a cero. |

## Repetir las dos pruebas entregadas

Usar una **instancia desechable** con la base migrada y una cuenta administrativa ficticia. La prueba HTTP crea, modifica y elimina lógicamente contratos; la de integración ejecuta sus escrituras dentro de una transacción que revierte. La prueba HTTP espera `requests` y `beautifulsoup4` en el intérprete Python anfitrión.

1. En el contenedor de la copia, desde `/app`: `AUDIT_DISPOSABLE=1 php tests/integration/audit_rules.php`.
2. En el anfitrión, establecer `AUDIT_DISPOSABLE=1`, `AUDIT_URL` con el puerto loopback de esa copia, `AUDIT_USER` y `AUDIT_PASSWORD` con su cuenta sintética. Ejecutar `python tests/functional/audit_contracts.py`.
3. Ambas imprimen cada comprobación y devuelven un código distinto de cero si hay fallos. En esta revisión el resultado esperado del diagnóstico son los cuatro fallos indicados; el criterio después de corregir es cero.
