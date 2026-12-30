# Regresión en una copia desechable

Requisitos: Docker Compose, dependencias de `composer.lock` instaladas en `vendor/` con las de desarrollo, Python 3.10+ con `requests` y `beautifulsoup4`.

```sh
python -m pip install requests beautifulsoup4
python tests/run.py
```

El programa usa un nombre de proyecto aleatorio, un puerto HTTP de loopback, credenciales efímeras y una base nueva. Copia el código y `vendor` sin montar el directorio del proyecto. No importa `.env` del proyecto en la aplicación de pruebas ni restaura `respaldo.sql`. Ejecuta Composer validate, PHPStan, migraciones, reglas de integración, flujos HTTP y reportes. Al terminar retira los contenedores y volúmenes de ese proyecto, incluso si falla una prueba.

Los programas individuales de `integration/` y `functional/` escriben datos. Resérvalos para el entorno aislado. Las pruebas de carga insertan 10 000 contratos una vez por base y verifican tanto las descargas válidas como los mensajes al superar los límites. Los ensayos de concurrencia real, navegador y conteo de consultas se documentan por separado en [la verificación](../docs/auditoria/09-correcciones.md).

Antes de aplicar la migración de estados, `run.py` crea contratos sintéticos con firmas y notas. Verifica que solo se den de baja los de estado «Firmado» y «Cancelado», que se registre la baja y que se conserven los firmantes del contrato concluido.

`functional/navigation.py` comprueba los destinos de Regresar y Cancelar con los tres roles. Usa dos referencias de firma de un mismo contrato, comprueba el regreso tras agregar notas, marcar y desmarcar, cambiar la página del historial y recargar. También prueba el retorno a los listados filtrados, al panel y al historial general.

Con Chrome instalado y el paquete Python `playwright`, `python tests/run.py --browser` comprueba Inicio a 320, 390, 768, 1024 y 1440 píxeles, el acceso por teclado y el regreso desde la actividad reciente. Prueba que **Todos**, **Vencidos** y **Por vencer** cambien sin recargar, respeten los límites de tres y cinco filas y conserven el filtro al volver de un expediente. También añade dos pestañas reales y comprueba la selección de reportes en el navegador.
