# Voto móvil, acceso web y portal — 4 de noviembre de 2026

Se trabaja en concilio y concilioapp; no se modifica concilioserver. Esta revisión no requiere una migración nueva.

## Diagnóstico y corrección del voto

En la base activa había dos rondas cerradas y cero votos/comprobantes: el intento señalado no había sido recibido. ROSALINO OTERO GONZALEZ sí aparece habilitado en ambas fotografías de padrón, pero con fecha_voto vacía; por eso correspondía una X roja.

Se corrigieron dos fallos independientes:

- En HTTP de red local no está disponible crypto.randomUUID. Ahora se utiliza getRandomValues cuando corresponde, y la preparación del envío queda dentro del manejo de errores. No se usa Math.random para la clave de reintento.
- MySQL 8 rechazaba SELECT FOR UPDATE sobre comprobantes_voto porque el usuario de ejecución sólo puede consultar e insertar comprobantes. La ronda ya está bloqueada transaccionalmente y serializa voto, reintento y cierre: se retiró el bloqueo redundante del comprobante, conservando su protección contra cambios y borrados.

El cliente conserva la solicitud exacta antes de enviarla y permite reintentar después de una pérdida de respuesta, sin emitir una segunda boleta. Las limitaciones del almacenamiento del navegador no interrumpen el envío. Sólo se muestra confirmación si el servidor devuelve comprobante. El padrón se actualiza en la misma transacción y la pantalla de participación consulta el estado cada dos segundos. Se corrigió también la falta de consultas periódicas en la app después del ingreso.

Las rondas reales cerradas no se reabrieron y no se agregaron votos retroactivos. Para volver a probar se necesita una ronda nueva, creada por Administración con los candidatos y el padrón correspondientes. Cada persona puede votar una vez por ronda; las siguientes rondas requieren un nuevo voto deliberado.

## Acceso web y QR

El cliente web es el mismo que carga el contenedor Android: http://192.168.123.216/concilioapp/www/ . Funciona en Safari/iPhone y Chrome/Android sin instalar un APK. En esta red de pruebas, el teléfono y WAMP deben estar conectados a la misma red.

En Administración → Procesos electorales → Acceso web y QR se puede mostrar o descargar el QR. También: http://localhost/concilio/public/?page=mobile_access . La imagen dinámica está en ?page=web_access_qr . Si se abre desde localhost, se utiliza la IP local detectada del servidor; si se abre por dominio o IP, se respeta ese origen. La IP puede cambiar por DHCP: volver a abrir el apartado permite obtener un QR actualizado.

Copia PNG generada para esta revisión: public/assets/images/qr/acceso-conciliares.png. Para regenerarla: php bin/web-access-qr.php. Sólo contiene la dirección de acceso, sin cuentas, contraseñas o autorización para votar.

La IP observada ahora es 192.168.123.216. Si el APK conserva otra dirección, en el diálogo No se pudo conectar con SIREC 7D se debe escribir la dirección web anterior y pulsar Conectar. El APK 1.1-pruebas permite ese cambio y carga los recursos actualizados del servidor; no se recompiló ni se instaló un nuevo APK en esta revisión.

## Edición y presentación personal

La edición personal se resuelve en el servidor por la fecha local de México: se prioriza un evento no cancelado en sus fechas; si no hay evento en curso, se admite la edición próxima cuyo registro esté habilitado y dentro de su horario. Si coinciden eventos, se elige el que comenzó más recientemente. No se selecciona automáticamente una edición futura con registro cerrado ni un evento cancelado.

No hay selector de edición al entrar desde app o navegador. Las API de elecciones y estado y el envío de voto comprueban la edición permitida; cambiar edition en una URL no concede acceso. Administración conserva su selector. El historial personal permanece consultable desde los expedientes propios y sólo se pagina cuando supera cinco ediciones, de cinco en cinco.

Mi cuenta tiene sus acciones en filas individuales. El listado electoral conserva el botón azul con título/cargo y elimina el encabezado duplicado y las estadísticas generales solicitadas en la vista personal; la proyección de resultados de Administración conserva su información electoral. Las candidaturas sin foto usan la silueta del sistema, incluidos los electos.

Los conciliares pueden subir sus documentos y comprobantes, pero no eliminarlos. Se ocultan las acciones correspondientes y se exige permiso administrativo en el servidor. Los documentos validados y pagos revisados mantienen sus restricciones adicionales de superadministración. No se cambió ninguna contraseña con esta revisión.

## Verificación

- 726 comprobaciones PHP/MySQL en una base aislada: incluye envío por Controller con los permisos reales de ejecución, comprobante, segundo voto, reintento, cierre, padrón y cambio de indicador sin revelar selección.
- 5 comprobaciones específicas de selección de edición, incluyendo registro abierto antes del evento, prioridad del evento en curso y cancelación.
- 67 comprobaciones HTTP; se decodifica el QR generado y se comprueba que contenga el acceso web, sin credenciales.
- 54 de interacción del panel, 14 de pantalla pública y 4 de paginación del historial con JSDOM.
- 24 del cliente móvil y 13 específicas de HTTP sin randomUUID, almacenamiento no disponible y pérdida de respuesta sin duplicar el voto.
- 26 operaciones MySQL prohibidas siguen rechazadas. No se ampliaron permisos de comprobantes ni de votos.

Se comprobó HTTP 200 en el cliente web y API por la IP 192.168.123.216 desde el servidor. Las pruebas de interfaz utilizan JSDOM; no se realizó una prueba física en el teléfono ni revisión visual en Chrome en esta entrega. El envío de correos y el acceso HTTPS de producción conservan las necesidades de configuración documentadas anteriormente.

Respaldo previo de base y archivos en C:/Users/LAVP/.codex/backups/concilio/revision-movil-20261104152801 . Los registros de pruebas están en storage/qa/personal-*-20261104.log.

Respaldo final de código, cliente web, SQL y archivos privados: C:/Users/LAVP/.codex/backups/concilio/revision-movil-final-20261104154039 . ZIP privado verificado al generarse: 3,871 archivos, SHA-256 faa0b8328dcf33e90cf373f03398c9d7cbf6f3098e6d996e61550d5b8bdecb1f. No se realizó otra restauración en esta revisión; el procedimiento se verificó el 03/11/2026.
