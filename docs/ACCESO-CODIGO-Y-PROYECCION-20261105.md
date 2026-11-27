# Acceso con correo y presentación electoral — 5 de noviembre de 2026

Migraciones 022 y 023 aplicadas en concilioid7. Se conserva la base de origen concilioserver.

## Acceso de conciliares

La aplicación y la página web comparten el formulario de http://192.168.123.216/concilioapp/www/ y el portal /concilio/public/?page=portal. La app instalada carga el cliente del servidor; si la IP guardada en Android es otra, corrígela en el diálogo de conexión. No se generó ni instaló otro APK.

El inicio de sesión admite la clave COM o el correo personal con contraseña. Alternativamente, «Ingresar con un código por correo» solicita una dirección y recibe un código de seis dígitos. Tras validarlo se abre el portal sin pedir contraseña. El código vence a los cinco minutos, sólo puede usarse una vez, está vinculado a la sesión que lo solicitó y admite cinco intentos; las solicitudes están limitadas por IP y dirección. Sólo se conserva una huella HMAC y nunca se registra el código en auditoría. Si cambia el correo, se restablece la cuenta o se invalida la versión de sesión, el código o la sesión correspondiente dejan de servir.

Para evitar confundir personas, la dirección debe ser única entre las personas registradas. Un correo duplicado no permite identificar una cuenta mediante correo: la persona puede usar su COM mientras Administración corrige el contacto. Los correos provisionales correoNNNNN@ejemplo.com no reciben códigos; deben sustituirse por correos reales. Los errores de solicitud no confirman si una cuenta existe.

La autenticación mediante código verifica la posesión del correo en esa sesión. Si la cuenta tenía contraseña temporal, no se modifica su hash ni se autoriza el uso de la contraseña temporal sin cambio; la sesión obtenida con código puede participar sin crear una contraseña. En una nueva ronda, el padrón puede incluir a una cuenta activa con contraseña temporal y correo personal registrado, para que el titular pueda identificarse con el código. La ronda sigue congelando el padrón; cambios posteriores no agregan votantes a una ronda abierta. Para usar la contraseña temporal debe establecerse una contraseña personal como antes.

El SMTP se configura por edición en Ediciones y ajustes → Correo. En la edición real 2026 estaban vacíos tanto el servidor SMTP como el remitente; mientras no se configuren, el formulario informa que no puede enviar el código y ofrece el acceso con contraseña. No se enviaron correos a personas reales en esta revisión. Para producción se requiere HTTPS con certificado válido, porque en HTTP las credenciales y códigos viajan sin cifrado entre teléfono y servidor.

## Elecciones y acreditación

«Elecciones disponibles» muestra elecciones activas con ronda abierta; cuando se cierra la ronda, retira la elección de la vista personal. El portal es el mismo en navegador y Android. En Mi expediente y asiento se oculta «Imprimir acreditación» al conciliar por defecto; Superadministración puede habilitarlo desde Ediciones y ajustes → Registro y pagos. El servidor también verifica la opción cuando se abre el enlace directamente. Administración conserva la impresión.

En la pantalla de conciliares, la vista general muestra foto, nombre y grado, en una cuadrícula para ocho candidaturas; las adicionales se alcanzan desplazándose. La reseña se muestra al presentar un candidato individual. La foto individual permanece visible al desplazarse. La presentación y resultados mantienen el control administrativo separado de la pantalla del público.

Al revisar inicialmente la elección 5, la regla guardada era «Ministro asociado acreditado», sin acreditaciones activas para las personas candidatas; posteriormente se observaron cambios hechos durante las pruebas. Se requiere grado Ministro y una responsabilidad ya reconocida, registrada en Cargos → Responsabilidades ministeriales vigentes para candidaturas. Para permitir candidaturas sin esa condición, el administrador debe seleccionar «Sin requisito adicional», mantener las reglas aprobadas y pulsar «Guardar reglas» antes de iniciar. El formulario indica el requisito realmente guardado y bloquea el inicio si detecta cambios sin guardar; el servidor sigue validando las reglas almacenadas.

«Se requiere una ronda cerrada» provenía del botón de desempate o siguiente integrante. Ese botón se usa después de una ronda cerrada cuando su resultado requiere otra votación; no inicia la primera ronda. Ahora se ofrece sólo cuando corresponde. Para la primera ronda se seleccionan las candidaturas y se pulsa «Iniciar elección». El padrón requiere conciliares aprobados, con el grado y país permitidos, cuenta activa y asistencia del día de apertura. No se modificaron las reglas ni se abrió una ronda real de prueba.

## Verificación

759 verificaciones PHP/MySQL en una base aislada, incluyendo inicio con correo y contraseña, entrega de código a un servidor SMTP local de prueba, huella sin código en texto, vencimiento, límite de intentos, uso simultáneo, revocación por cambio de correo y voto de una cuenta autenticada por código. Se verificaron también ocultar/habilitar acreditación y la denegación por URL directa.

69 comprobaciones HTTP, 30 restricciones de permisos MySQL, 54 de interfaz administrativa, 14 de pantalla pública y 11 de acceso y presentación mediante JSDOM; además, 19 de cliente y 13 de voto HTTP tras adaptar las pruebas al portal. Se comprobó que el servidor real devuelve un mensaje claro cuando SMTP no está configurado. No se realizó una prueba de entrega a un buzón real ni una prueba física en Android o iPhone. Se observó en Chrome la pantalla de participación existente, con un voto marcado en verde. La vista de ocho candidaturas se comprobó con JSDOM; no se hizo una revisión visual de esa vista.

Respaldo anterior a los cambios: C:/Users/LAVP/.codex/backups/concilio/antes-codigo-20261104200804 .

Respaldo final de base, código, app y archivos privados: C:/Users/LAVP/.codex/backups/concilio/codigo-final-20261105153548. El ZIP contiene 3,943 archivos y su SHA-256 es 6ba31b9bee01e052c534c6a058444901e40308ee662230749171b4e16cb9d62e. No se efectuó un nuevo ensayo de restauración en esta revisión.
