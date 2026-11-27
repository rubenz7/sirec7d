# Revisión de listados, papelera y APK — 30/10/2026

## Panel

- Personal, invitados y áreas tienen búsqueda AJAX con paginación de 25 registros en el servidor. Personal admite clave o nombre. Las acciones muestran icono y texto; eliminar conserva las asignaciones históricas de un área.
- El directorio permite ordenar COM, nombre, grado, distrito, correo y consecutivo mediante una lista permitida de columnas. Cerrar edición limpia su URL y volver con el historial del navegador cierra el modal anterior.
- La consulta del miembro organiza su información por secciones con fotografía, identificación y documentos. La consulta de cuentas agrupa identidad, contacto y permisos en tarjetas de lectura.
- Los botones de acciones comparten medidas y el icono de eliminación es rojo. La vista previa de logos usa fondo transparente; el logo institucional blanco se presenta en tinta oscura sobre fondo claro sin modificar su archivo.
- Guardar ajustes admite dimensiones y posiciones decimales del diseñador. Antes, las medidas predeterminadas de recibos incumplían el paso entero implícito del control numérico y detenían el envío. Un campo inválido ahora abre su pestaña y muestra la causa.

## Papelera

La migración `019_papelera.sql` agrega la papelera para miembros e inscripciones. Se accede desde el menú lateral. Permite abrir el historial y restaurar durante 30 días; el superadministrador puede finalizar antes ese plazo. Restaurar una inscripción conserva sus validaciones y no vuelve a ocupar el asiento liberado. Una edición cancelada no admite restauración de inscripciones.

La eliminación definitiva impide recuperar o modificar el registro operativo. Se conservan las filas necesarias para pagos, asistencia, elecciones y auditoría: **no es un borrado físico de datos personales**. Las bajas repetidas no reinician el mismo plazo. El servidor aplica permisos y alcance por distrito.

`bin/trash-worker.php` finaliza los registros vencidos por lotes con bloqueo de ejecución. La tarea Windows `SIREC7D-LimpiezaPapelera`, instalada mediante `bin/install-trash-task.ps1`, lo ejecuta a las 03:00 con recuperación de ejecuciones omitidas. Requiere que este usuario de Windows tenga sesión iniciada. La restauración se bloquea al cumplir el plazo aunque la tarea aún no se haya ejecutado. Al abrir la papelera como superadministrador también se procesan vencidos.

## Candidatos, resultados y aplicación

Panel: `http://localhost/concilio/public/?page=elections`. Abrir la elección y usar **Proyección pública**. Su enlace es `?page=projection&id=ID&token=TOKEN`; presenta candidatos y, después del cierre, resultados autorizados. Cada elección tiene su propio token. No se activó la publicación de la elección existente: sigue en borrador con proyección desactivada.

APK: `C:/wamp64/www/concilioapp/artifacts/SIREC7D-pruebas.apk`.

Descarga desde el teléfono: `http://192.168.123.182/concilioapp/descargas/SIREC7D-pruebas.apk`.

El teléfono debe estar en la misma red que el equipo con WAMP encendido. El APK carga `http://192.168.123.182/concilioapp/www/`; localhost en el teléfono sería el propio teléfono. Si cambia la IP, recompilar con `build-debug.ps1 -ServerUrl http://NUEVA-IP/concilioapp/www/`. Esta compilación de prueba permite HTTP; la distribución institucional requiere configurar HTTPS y firma de distribución. No se modificaron las reglas del firewall.

Corrección de acceso desde teléfono: el registro Apache confirmó HTTP403 para 192.168.123.61 por `Require local`. Se agregó autorización `Require local` o `Require ip 192.168.123.0/24` exclusivamente en los directorios `concilio/public`, `concilioapp/www` y `concilioapp/descargas` del VirtualHost localhost. El resto de WAMP conserva su restricción local y las reglas privadas de la aplicación siguen vigentes. Configuración respaldada como `httpd-vhosts-antes-red-local-20261030-170149.conf` en el directorio de respaldos; Apache verificó Syntax OK y se reinició correctamente. No requiere recompilar ni reinstalar el APK. La confirmación de acceso desde el teléfono queda pendiente del reintento del usuario.

Android: paquete `mx.org.iglesia7d.concilio`, Android mínimo 7 (SDK24), destino SDK36. APK de 4.519.324 bytes, firma v2 verificada. SHA-256 `C2EE260770867AC183674849C112C3C18ECA9F520173957A2321DF584816774E`.

## Verificación realizada

- 575 verificaciones PHP/MySQL en base aislada, incluidas restauraciones simultáneas, vencimiento, permisos, conservación de pagos, ordenamiento y escenarios electorales existentes. El total incluye eslabones de auditoría.
- 51 comprobaciones HTTP tanto por localhost como por la dirección de red local.
- 51 comprobaciones de interacción sobre HTML real con JSDOM: búsqueda AJAX, consulta agrupada, navegación, ordenamiento y medidas decimales válidas.
- 17 comprobaciones del cliente móvil: candidatos, voto, reintentos y resultados al cierre.
- 20 operaciones prohibidas por permisos MySQL, incluyendo borrar papelera o alterar su plazo y contenido.
- Gradle `assembleDebug`, inspección del servidor dentro del APK, firma y manifiesto. La URL del cliente y la descarga del APK respondieron HTTP200 desde este equipo.

No se probó la interfaz en Chrome ni la instalación en teléfono/emulador durante esta revisión. ADB no detectó dispositivos conectados. Las comprobaciones HTTP desde el propio equipo no demuestran que el firewall permita entrar desde un teléfono. No hay IPA para iOS; requiere macOS/Xcode y firma Apple. No se declara lista para producción.

Respaldo posterior: `C:/Users/LAVP/.codex/backups/concilio/`, archivos SQL, privados y código con sello `20261030-165527`. SQL SHA-256 `DEB45E72317FA6F8530F58B327B4EEC055F17A731D0D70478449FF0F8732907E`. Recuperación aislada completada: **43 tablas, 3.639 archivos privados verificados y 303 firmas de auditoría**. Resultado en `storage/recovery-new-report.json`. Se conservaron las bases originales sin modificaciones.
