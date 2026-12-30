# Permisos e identidad

Se comparó la política efectiva con una matriz de resultados esperados escrita independientemente de `AccessPolicy::PERMISSIONS`. Se evaluaron 20 acciones por cada uno de cuatro roles y ocho comprobaciones adicionales de cuentas inactivas/eliminadas. Pasaron las 88 comprobaciones. El rol desconocido no obtuvo ninguna acción.

| Acción | Admin | Jurídicos | Recabador |
|---|:---:|:---:|:---:|
| Ver contratos; marcar y desmarcar desde contrato | Sí | Sí | Sí |
| Panel; crear, editar, eliminar contratos | Sí | Sí | No |
| Firmas (listado, seleccionar, detalle), historial, reportes | Sí | Sí | No |
| Agregar notas | Sí | No | Sí |
| Operaciones de usuarios y restablecimiento | Sí | No | No |

En HTTP, Jurídicos entró al panel y recibió 403 en Usuarios y al agregar notas. Recabador entró a Contratos; recibió 403 en Usuarios, Panel, Firmas, Reportes y Nuevo contrato; sí pudo agregar una nota. El alta y la baja de contratos, el marcado y los reportes se probaron con administrador.

Dos solicitudes de recuperación consecutivas por nombre produjeron una sola pendiente. El restablecimiento administrativo la dejó resuelta y se utilizó la nueva contraseña. Tras cerrar sesión, Usuarios redirigió al acceso. La matriz evalúa **la política** para cada acción; los ensayos HTTP cubrieron un subconjunto, no todas las combinaciones de acción, método y sesión.
