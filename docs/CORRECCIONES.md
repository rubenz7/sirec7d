# Correcciones SIREC 7D · 23 de octubre de 2026

## Acceso y configuración

La raíz pública muestra únicamente el acceso, con logo sobre «Concilio Ministerial», nombre SIREC 7D, error dentro del formulario, usuario conservado y opción de mostrar contraseña. La recuperación elegida es administrativa: el usuario solicita una contraseña temporal al superadministrador; se ofrece el correo de contacto cuando está configurado. No se implementó recuperación automática por enlace de correo. Los cambios de contraseña revocan sesiones anteriores.

Las sesiones admiten 12 horas de inactividad y una cookie de 12 horas. Sus archivos están en `storage/sessions`, separado de las otras aplicaciones WAMP. La modificación del directorio requiere iniciar sesión una vez después de actualizar una instalación anterior.

Los ajustes tienen pestañas de evento, registro/pagos, elecciones, imagen/pie y correo. El pie izquierdo sustituye `{year}` en el servidor. El derecho admite texto y un vínculo HTTP/HTTPS al aviso de privacidad. La visibilidad de ingresos del dashboard se controla con «Mostrar ingresos a Secretaría y Tesorería»; también requiere el permiso de alguna de esas áreas.

## Base e historial

Las migraciones 009–012 dejan tablas y columnas físicas en español: `personas`, `miembros`, `cuentas`, `ediciones`, `inscripciones`, `pagos`, `asientos`, `asistencias`, `servicios_comida`, `consumos_comida`, `elecciones`, `rondas`, `votos`, `auditoria`, entre otras. Se añadieron `fichas_miembro`, `consecutivos` y `posiciones_mesa`.

`app/Schema.php` contiene la correspondencia entre identificadores SQL internos y nombres físicos. Las consultas siguen usando parámetros PDO; la traducción sólo afecta identificadores, no literales ni valores. Las claves de API y los JSON históricos se conservan para no invalidar fotografías electorales ni firmas de auditoría. La ficha ampliada usa columnas españolas directamente y consultas preparadas.

Los COM existentes no se modifican. Las altas desde el panel generan la clave con las dos primeras vocales del apellido paterno, inicial materna (X si falta), inicial del nombre, nacimiento AAMMDD y consecutivo con al menos cuatro cifras. Se normalizan acentos y se completa con X si falta una vocal. El consecutivo se bloquea dentro de la transacción y la clave tiene restricción única. Se continuó desde el mayor sufijo válido encontrado, 7769; no se usó el valor anómalo 1111111111 del campo antiguo `consecutivo`.

La ficha incorpora los datos personales, bautismo, domicilio, nombramientos, situación ministerial, iglesias, estudios, ocupación, discapacidad, diezmos, observaciones e IMSS solicitados. Las altas nuevas exigen los campos obligatorios. Los registros heredados pueden completarse gradualmente sin inventar datos ni separar automáticamente sus apellidos. Los distritos seleccionables son 1–17 y se añadió Misionero.

Los ocho invitados históricos se distinguen de los miembros en las pantallas; sus vínculos históricos se conservan. Las altas de invitados no crean un miembro ni un COM. Personal tiene claves STAFF0001 en adelante; los 42 registros históricos quedaron STAFF0001–STAFF0042. Se pueden crear cuentas individuales de lectores desde Personal, sólo por el superadministrador, con acceso a asistencia, comidas de conciliares o comidas de staff.

> Actualización 27/10/2026: [REVISIONES-20261026.md](REVISIONES-20261026.md) sustituye las instrucciones de esta página sobre personal, permisos de edición del recinto, rangos y formularios.

## Operación

El dashboard cuenta pendientes sin revisiones, en proceso con una revisión y aprobados con las dos. Excluye cancelados y staff del total de conciliares. Muestra grados, invitados y distritos con enlaces a los listados filtrados.

Inscripciones usa búsqueda Ajax por nombre/COM con alcance distrital y selección explícita del resultado. El listado incluye pago confirmado, palomitas por abono, fecha y expediente. La edición de nombre/contacto abre un popup y actualiza la fila sin recargar. Grado y demás datos del miembro se mantienen en su ficha; el expediente permite actualizar la inscripción desde el directorio y solicitar nuevas validaciones. Eliminar cancela con auditoría y conserva pagos/historial; se puede consultar mediante «Incluir inscripciones canceladas».

Los listados tienen ordenación por columna y paginación de 25, 50 o 100 filas. Los filtros y permisos se aplican en el servidor; la paginación de presentación se realiza con JavaScript.

Se copió el plano del proyecto original: 31 mesas y 430 posiciones de silla, con accesos, presidium y cabina. Se conservaron las 394 reservas históricas. La selección abre un popup. Las zonas iniciales son 300 ministros delante, 60 diáconos y 40 obreros detrás; los 30 lugares restantes no tienen restricción inicial. Se pueden ajustar los números antes de reservar y configurar el grado o bloqueo de cada silla con doble clic. El servidor rechaza reservas de otro grado, asientos bloqueados y duplicados concurrentes.

Administradores nacionales con permiso de asientos pueden arrastrar mesas o sillas, con guardado transaccional, límites del plano y comprobación de colisiones. El arrastre está pensado para PC; su interacción visual/táctil debe comprobarse en el navegador de operación. Los identificadores y las reservas se conservan al mover. Sustituir una distribución diferente exige que no tenga reservas.

Los lectores admiten cámara y lector USB; quedan listos para la siguiente lectura. El horario de cada servicio se valida en el servidor y diferencia «aún no comienza» de «ha terminado». La pantalla de asistencia muestra el nombre y bienvenida.

Reportes incluye inscritos, estados de validación, asistencia por día, comidas de conciliares/staff por día, personal, distritos, grados, resumen de pagos y detalle de todos los movimientos. Admite ordenación, PDF real y CSV. El resumen muestra los tres primeros abonos y el total; «Detalle de todos los pagos» incluye cada movimiento aunque la edición permita más de tres. El CSV neutraliza fórmulas. El PDF usa [FPDF](https://www.fpdf.org/) 1.9 mediante Composer, con encabezado institucional, filas alternadas y número de página.

Cuentas y permisos oculta las cuentas de rol User sin borrarlas: se necesitan para conservar historial, inscripciones y votación. Las cuentas técnicas de pruebas HTTP se desactivan y quedan fuera de ese listado.

## Migraciones e instalación

Para una instalación existente: respaldar, ejecutar `php bin/migrate.php` y verificar `php bin/verify-audit.php`. La migración SQL cambia nombres y conserva datos; debe ejecutarse en mantenimiento durante un despliegue real porque el cambio de nombres y los privilegios se aplican en pasos separados. El instalador nuevo aplica todas las migraciones antes de crear el superadministrador.

Después de una importación nueva, ejecutar `php bin/finalize-directory.php` y `php bin/upgrade-seat-plans.php` para asignar claves de personal, clasificar invitados, continuar el consecutivo y convertir el plano heredado conservando reservas. `bin/build-seat-reference.php` documenta la extracción del plano original; el JSON y la imagen ya están incluidos para que el despliegue no dependa de la carpeta antigua.

## Verificación y límites

Se agregaron pruebas aisladas de COM concurrente e inmutable, permisos de lectores, invitados sin COM, ficha, zonas y rechazo de grado, movimientos fuera del plano, edición de inscripción, estados del dashboard, reportes y PDF. Los resultados vigentes están en `storage/test-report.json`, `http-report.json`, `admin-client-report.json` y `privileges-report.json`.

El HTML real se comprobó con JSDOM para pestañas, paginación, búsqueda, popup y mostrar/ocultar contraseña. El PDF de pagos de 395 inscritos se generó y se inspeccionaron su primera y última página renderizadas con Poppler. No hubo navegador conectado disponible para revisar visualmente las pantallas; faltan las comprobaciones en PCs, lectores USB, cámaras y teléfonos reales. Los límites de producción anteriores siguen aplicando.

La comparación actual con `concilioserver` detectó una diferencia externa respecto del archivo inicial: `conciliares.idConciliar=1204`, campo `asiento`. Los 16 conteos archivados y los importes de pagos coinciden; la comparación de valores de esa tabla queda pendiente de conciliación. No se sobrescribió el archivo histórico ni la reserva del sistema nuevo. `bin/source-diff.php` identifica los campos distintos sin imprimir datos personales. La auditoría de la plataforma sigue verificando correctamente.

Se corrigió además la conservación del canal alfa al guardar PNG/WebP. Los dos logos configurados se recuperaron copiando sus archivos originales coincidentes, sin redibujarlos; los archivos anteriores se conservaron. Dos regresiones verifican transparencia y color opaco al pasar por el almacenamiento de imágenes.

Cierre de verificación: 273 aserciones PHP/MySQL (incluyen los eslabones de auditoría), 32 comprobaciones HTTP, 14 de interfaz administrativa con JSDOM, 17 del cliente móvil y 7 restricciones de privilegios MySQL. Se restauró el respaldo concilioid7-20261023-215809.sql junto con concilio-files-20261023-215809.zip en destinos aislados: 36 tablas, 1,740 archivos privados y 55 firmas de auditoría verificados. El respaldo permanece fuera de la raíz web, en C:/Users/LAVP/.codex/backups/concilio.
