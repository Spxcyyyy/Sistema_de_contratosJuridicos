# Entorno y diagnóstico

- Docker Desktop. Imágenes del proyecto: PHP 8.5.7/Apache, Yii 2.0.55 y MariaDB 11.8.6. Código y `vendor/` copiados a un volumen Linux; HTTP publicado únicamente en loopback, base sin puerto público. Mismo punto de entrada `web/index.php` en producción. A diferencia del Compose habitual, el entorno de medición usó OPcache con comprobación de fechas habilitada y no un montaje Windows.
- `composer validate` y `composer check-platform-reqs` satisfactorios para las dependencias instaladas. Sintaxis correcta en los 77 PHP versionados y el ejecutable `yii`.
- PHPStan 2.2.8, nivel 5: 149 diagnósticos de archivo y un patrón de exclusión sin coincidencia. Predominan propiedades dinámicas de ActiveRecord, referencias a `components/` fuera del alcance y anotaciones `Firmas`/`Contratos` inexistentes. Un pase separado sobre `components/` y `migrations/` dio cinco diagnósticos de archivo. No equivalen a 154 bugs de ejecución.
- En la revisión original, PHP_CodeSniffer no arrancaba con su configuración por la ruta `tests/` inexistente. Ejecutado mediante PHP sobre `assets commands controllers models`, reportó 69 errores de estilo y 13 advertencias en 21 archivos. La copia Windows también requirió invocar el binario con `php` por los permisos del archivo copiado.
- El log local preexistente contenía 720 advertencias de escritura de caché y 807 del módulo de depuración. Son datos históricos: no permiten atribuir esos incidentes a esta versión. Los errores de memoria del informe sí se observaron en el entorno nuevo.

## Dependencias y configuración

`composer audit --locked`: 17 avisos publicados para las versiones fijadas, **7 altos, 9 medios y 1 bajo**.

| Paquete | Versión | Altos | Medios | Bajos |
|---|---:|---:|---:|---:|
| `yiisoft/yii2` | 2.0.55 | 4 | 6 | 1 |
| `phpoffice/phpspreadsheet` | 5.9.0 | 3 | 1 | 0 |
| `masterminds/html5` | 2.10.1 | 0 | 2 | 0 |

La comprobación es contra el archivo de bloqueo. La aplicación observada escribe XLSX; no se identificó una función de importación que use los lectores afectados. Revisar la aplicabilidad de los avisos al actualizar, sin asumir que los 17 son fallos demostrados en el sistema.

`config/web.php:29-31` contiene una clave de validación de cookies fija. `docker-compose.yml` y `config/db.php` contienen credenciales de desarrollo. El directorio público de Apache sí es `/app/web`. El respaldo SQL versionado contiene filas de las tablas de negocio y usuarios; el HTML versionado incluye metadatos CSRF. No se verificó que fueran datos reales, que un token siguiera vigente ni que estos archivos fueran públicos por HTTP. Clasificar los archivos y configurar claves propias por despliegue.
