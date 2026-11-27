# Contactos, accesos personales y menú — 02/11/2026

La migración vigente es `020_recuperacion_accesos.sql`. Añade la tabla en español `recuperaciones_acceso`, con huellas de enlaces, vencimiento, versión de cuenta y consumo; el usuario MySQL de ejecución sólo puede insertar, consultar y marcar consumo. No puede cambiar huellas ni extender vencimientos.

## Registro y contactos

Inscripciones → Nuevo conciliar muestra una fila de **COM, correo y teléfono**. Al seleccionar al miembro se cargan los datos del directorio. Correo y teléfono son editables, se validan en el servidor y se guardan en `personas`, vinculada con `miembros`. Se conservan en la fotografía de la nueva inscripción. El cambio es transaccional con el pago y los documentos: un fallo no deja contactos parcialmente guardados. Los datos participan en la huella de idempotencia para detectar reintentos con contenido distinto.

Mi cuenta de un conciliar también utiliza este contacto del directorio y actualiza el mismo origen al guardar. Los datos de una cuenta administrativa permanecen separados de los del miembro vinculado.

## Contraseñas y restablecimiento

- Un acceso nuevo usa COM como usuario, o la clave asignada para invitados. Su contraseña temporal aleatoria tiene **8 caracteres**, generados con `random_int`; sólo se conserva el hash en la base.
- El expediente muestra la contraseña recién emitida una vez, durante cinco minutos, en la sesión del operador que la generó. No se incluye en el QR, en URLs, auditoría ni respuestas generales de consulta. Si ya no está visible, se genera otra.
- Las cuentas personales con contraseña propia activa conservan su acceso entre ediciones. La nueva inscripción no reemplaza una contraseña ya elegida. Las cuentas administrativas vinculadas a miembros conservan su contraseña y permisos.
- Inscripciones → Ver expediente → **Acceso del conciliar** permite restablecer el acceso. Vacío genera ocho caracteres; también permite una contraseña temporal indicada por administración. Se revocan sesiones y enlaces previos, se obliga a cambiar la temporal y se audita al responsable. El sobreveedor se limita a su distrito; no puede restablecer cuentas administrativas mediante esta herramienta.
- El primer inicio lleva al cambio de contraseña. En la app aparece el formulario directamente; en web abre el diálogo de Mi cuenta. La contraseña personal mantiene el mínimo de **12 caracteres/bytes según la validación del servidor** y máximo de 72 bytes.

Para las pruebas solicitadas se actualizó la contraseña de **32 cuentas personales** de todos los conciliares activos de la edición 2, incluidos invitados y personas pendientes de validación. **Una cuenta administrativa vinculada a una inscripción se excluyó**. No se modificaron aprobaciones, pagos, asistencia ni votos. El cambio obligatorio permanece activo.

La lista privada vigente es `C:/Users/LAVP/.codex/backups/concilio/accesos-conciliares-completos-20261102.csv`. Las listas previas de contraseñas temporales quedaron sustituidas. La contraseña común solicitada para pruebas no está incorporada como valor predeterminado ni como excepción en el código de autenticación. `bin/reset-participant-tests.php` recibe esa contraseña mediante una variable de entorno y exige superadministrador, edición explícita y archivo de salida fuera de la raíz web.

## Recuperación por correo

Página: `http://localhost/concilio/public/?page=recover_access`. También se accede desde «¿Olvidaste tu contraseña?» en web y app. Se solicita COM/clave de invitado y correo registrado; la respuesta no confirma si la cuenta existe. El enlace dura 30 minutos, es de un solo uso y queda invalidado al cambiar la contraseña, al restablecer administrativamente o al cambiar el correo destinatario. Se limita la solicitud por dirección IP. Dos consumos simultáneos permiten un único cambio.

La tarea Windows `SIREC7D-RecuperacionAccesos` ejecuta cada minuto `bin/mail-worker.php --send --recovery-only`. Reutiliza el envío SMTP con PHPMailer, omite enlaces vencidos/invalidados y no procesa los demás correos pendientes. Se instala con `bin/install-recovery-mail-task.ps1`; requiere la sesión de este usuario de Windows abierta, como el resto de tareas WAMP.

**La edición actual no tiene servidor SMTP configurado.** El formulario y la cola están implementados, pero la entrega real necesita completar SMTP en Ediciones y ajustes. Mientras tanto, administración puede restablecer desde el expediente. No se enviaron correos reales durante esta revisión.

## Presentación y resultados

Selector: `http://localhost/concilio/public/?page=presentations&edition=2`.

Un administrador con permiso de elecciones ve sus procesos y puede abrir **Presentar candidatos y resultados**, también disponible dentro de cada elección. La dirección es `?page=presentation&id=ID&edition=2`, requiere sesión administrativa, ocupa la pantalla de proyección, permite presentar candidatos individualmente y no muestra controles de voto. Los resultados siguen sujetos al cierre de la ronda.

La proyección pública conserva su enlace `?page=projection&id=ID&token=TOKEN`, sólo cuando esté habilitada en Reglas y publicación. El selector sin sesión sólo enumera procesos cuya proyección esté habilitada. No se activaron publicaciones ni rondas para proporcionar la vista administrativa.

## Navegación

Menú reconstruido con Vista general primero, grupos de Participantes, Operación del evento, Elecciones y Administración, accesos personales y Papelera al final. Personal e Invitados utilizan los mismos enlaces e iconos Font Awesome. La navegación tiene desplazamiento vertical independiente y altura de viewport, por lo que sus últimas opciones siguen accesibles en pantallas bajas. En móviles se abre con el botón Menú.

La barra utiliza el recurso institucional blanco transparente ya existente en `public/assets/images/logos/institucion.png`; no usa el archivo cargado con fondo blanco. El logo configurado para documentos y otros usos se conserva.

## Comprobaciones y límites

Pruebas PHP/MySQL en base aislada: contactos, reintentos, hash y longitud temporal, permisos por distrito, protección de cuentas administrativas, destinatario de recuperación, vencimiento, revocación, uso único y recuperación simultánea, además de las pruebas electorales existentes. Ver resultados actuales en `storage/test-report.json`, `http-report.json`, `operacion-client-report.json`, `revision-client-report.json`, `client-report.json` y `privileges-report.json`.

Resultado final automatizado: **631 verificaciones de servidor**, **58 HTTP**, **97 de interacción del panel** (13 + 15 + 15 + 54), **22 del cliente móvil** y **23 operaciones SQL prohibidas**. El total de servidor incluye los eslabones de auditoría generados por las pruebas. Sintaxis PHP comprobada y tareas de recuperación instaladas con última ejecución correcta.

Se probaron por HTTP los 32 accesos personales con la contraseña solicitada: sesión personal, cambio obligatorio y bloqueo del voto antes de cambiarla, sin alterar contraseñas durante la comprobación ni emitir votos. SMTP real, interfaz física Android y revisión visual en Chrome no están incluidos en las comprobaciones automatizadas.

Respaldo anterior: sello `20261102-133408` en `C:/Users/LAVP/.codex/backups/concilio/`; SHA-256 del SQL `4CB0C48BA3217E10D33E3EFF8B9E40C2CA9E5C48E488491AB1373D913DBED532`. La fuente concilioserver permanece sin cambios.

Respaldo posterior de SQL, configuración y archivos privados: sello **20261102-135612**, SQL SHA-256 `35670CCE575395DF1BA1F1382ABDDBEB1BDBD16B0FCF6F19A73F89CA79E4C25C`. El CSV de accesos permanece privado fuera de la raíz web.
