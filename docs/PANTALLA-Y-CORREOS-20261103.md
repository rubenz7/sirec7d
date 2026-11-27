# Pantalla de conciliares y correos — 3 de noviembre de 2026

Migración 021, aplicada en concilioid7. El origen concilioserver permanece intacto.

## Correos y accesos

Se completaron 1,056 correos ausentes con direcciones únicas consecutivas de correo00001@ejemplo.com a correo01056@ejemplo.com. Se crearon 915 cuentas personales para personas que no tenían acceso, con la contraseña de pruebas solicitada y cambio obligatorio al primer ingreso. Las 141 personas restantes ya tenían cuenta: sus contraseñas se conservaron, comprobando el hash antes y después. No se crearon nuevas inscripciones, pagos, asistencias ni votos. El estado activo original de cada miembro se respeta.

La exportación privada de los 915 accesos está en C:/Users/LAVP/.codex/backups/concilio/nuevos-accesos-correos-20261103.csv. Contiene información de acceso; no colocar en public ni compartirla como un listado público. Los correos son provisionales y no se les envía recuperación de contraseña ni correo transaccional. Administración debe registrar el correo real para habilitar esos envíos. Las cuentas existentes no recibieron una contraseña nueva.

El procedimiento repetible es bin/complete-missing-emails.php; recibe la contraseña mediante una variable de entorno indicada con --password-env y un CSV privado con --output. Omite correos existentes y usa un consecutivo bloqueado transaccionalmente. No escribir la contraseña en un archivo público o en argumentos de consola.

## Miembros y Conciliares

La pestaña Inscripciones se llama Conciliares; se conserva la ruta interna para no romper enlaces existentes. La consulta Ver utiliza los datos canónicos de la persona y del miembro y la ficha ampliada cuando existe. Se incluyen nombre, apellidos completos y consecutivo. Al iniciar esta revisión, fichas_miembro tenía cero registros; el directorio original tampoco contiene los campos ampliados. No se inventaron fechas ni direcciones. La vista explica cuando no existe ficha y agrupa los datos disponibles. Una ficha capturada se muestra incluyendo fechas, domicilio y Estado sin perder campos por el mapeo de nombres de columnas.

## Administración y pantalla independiente

Control privado de ejemplo: http://localhost/concilio/public/?page=presentation&edition=2&id=4

Pantalla de conciliares de la edición 2: http://localhost/concilio/public/?page=screen&edition=2&token=f62ad8485c247fa7b906e37669e08b6278731496bf9a60ce

Abrir la pantalla de conciliares en el monitor o proyector y el control en Administración. La dirección pública es estable para la edición y cambia de contenido automáticamente cada dos segundos. Requiere el enlace completo con token. No contiene botones, formularios ni barra administrativa. Compartirla sólo con la audiencia correspondiente: el modo Votaciones muestra nombres y participación; no muestra el voto elegido, correo o credenciales.

1. Desde Procesos electorales, abrir Presentar candidatos y resultados de la elección deseada.
2. Mostrar todas las candidaturas o presentar individualmente una. Sólo se proyectan encabezado, cargo y contenido seleccionado.
3. Administrar elección / iniciar ronda abre la operación electoral; presentar candidatos no abre una ronda ni habilita votos.
4. Mostrar Votaciones proyecta los conciliares inscritos, ordenados por apellidos y nombre, con X roja o check verde según participación en la ronda. Incluye inscritos no habilitados, identificados como tales; aparecer en pantalla no otorga derecho de voto. El padrón congelado conserva su referencia aun si cambia un registro.
5. Mostrar resultados permanece deshabilitado hasta que la ronda haya cerrado, por tiempo o por un mecanismo de cierre autorizado. El servidor también rechaza publicarlos durante una ronda abierta. El cierre no publica resultados automáticamente: el operador debe pulsar el botón. Se muestran gráficas, votos, umbral cuando corresponde y ganadores certificados por el motor. Empates y elecciones sin ganador no inventan un ganador.
6. Iniciar nueva elección · logo del evento devuelve la pantalla al logo. Después crear o seleccionar otra elección y abrir su control; se proyectará en la misma dirección al pulsar una opción de presentación. Este botón prepara la pantalla: no borra elecciones ni cancela o abre rondas.

Los enlaces anteriores de Proyección pública siguen mostrando la pantalla sin controles. Los resultados no se filtran por la API pública anterior antes de su publicación explícita. Una nueva ronda vuelve a candidaturas para impedir resultados de la ronda anterior en pantalla.

## Integridad y comprobaciones

El control exige sesión con permiso electoral y alcance nacional. Comandos con CSRF, revisión optimista, transacciones, comprobación de pertenencia de candidatura y auditoría. Dos publicaciones simultáneas con la misma revisión no se pisan: sólo una se aplica. Reintentar el mismo comando no duplica auditoría. El usuario MySQL de ejecución no puede borrar el canal, cambiar su token ni reasignar la edición.

Verificado: 711 comprobaciones PHP/MySQL, 64 HTTP, 54 de interacción del panel, 14 de la pantalla con JSDOM y 26 operaciones MySQL prohibidas. Pruebas de servidor y votación en bases aisladas; no se emitieron votos en la edición real. Los resultados cubren acceso privado/público, elección y ronda equivocadas, concurrencia, cierre, publicación manual, participación, orden alfabético, gráfica, ganador, fichas y correos provisionales. No se hizo una revisión visual en Chrome ni instalación en teléfono en esta entrega. SMTP real requiere configuración y correos personales reales; la app y el APK no se modificaron en esta revisión.

## Respaldos

Antes de los cambios se generaron SQL y ZIP de configuración/archivos privados en C:/Users/LAVP/.codex/backups/concilio con sello 20261103130926. bin/backup-private.php crea el ZIP privado y rechaza destinos públicos; bin/rehearsal-new.php permite restaurar SQL y ZIP en una base nueva sin sustituir la base activa. Consultar las bitácoras de storage/qa para la verificación final.

Respaldo final: concilioid7-final-20261103193727.sql y concilio-files-final-20261103193727.zip, junto con codigo-021-20261103193727, en el directorio privado indicado. Restauración final verificada en una base aislada: 45 tablas, 3,814 archivos privados y 605 firmas de auditoría correctas. Bitácora: storage/qa/restauracion-final-20261103.log.
