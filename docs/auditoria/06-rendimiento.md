# Rendimiento observado

Medición HTTP local, una muestra por escenario, sin usuarios concurrentes durante la serie de exportación. Los tiempos incluyen el procesamiento y la transferencia local; los de reporte incluyen abrir el formulario. Son mediciones del entorno descrito, no percentiles ni capacidad garantizada.

| Contratos activos | Listado (10 filas) | Panel | XLSX general, solo código |
|---:|---:|---:|---:|
| 100 | 15 ms | 8 ms | 0,022 s |
| 1 000 | 13 ms | 8 ms | 0,045 s |
| 10 000 | 31 ms | 11 ms | 0,335 s |

- **Mismas 10 000 filas, ocho columnas:** XLSX devolvió 500 en 2,54 s y PDF devolvió 500 en 3,21 s. Dos errores de memoria con límite de 128 MiB. Comprobar solo el número de filas o probar una sola columna subestima el problema.
- **Selección:** PDF de 500 filas y una columna: válido, 0,305 s. La carga de 500 seleccionados no representa el reporte general.
- **Detalle con 100 firmantes:** 30 ms; incremento observado de 112 `SELECT` del servidor. **Historial con 10 000 eventos de carga:** primera página en 12 ms.
- Listado de contratos: incremento de 17 `SELECT` por petición; usuarios, con tres cuentas en el momento de medir: 10. El contador global es orientativo y no un perfil por sentencia.

Para verificar una corrección, repetir la combinación de volumen **y anchura**, medir memoria máxima y varias repeticiones. Requerir un archivo completo que se pueda abrir o un límite informado antes de iniciar la exportación; un 500 o una descarga parcial no cumplen.
