# Revisiones — 30 de octubre de 2026

Instalación: `http://localhost/concilio`, base `concilioid7`. Migración 018 aplicada: documentos de miembros y retiro de cuentas. El origen `concilioserver` y la contraseña actual del superadministrador se conservan.

## Pantallas y formularios

- Pie del acceso de ancho completo: derechos a la izquierda, logo al centro y aviso a la derecha; adaptación vertical en teléfonos pequeños. Se conserva la transparencia del logo.
- Logo lateral ampliado al ancho disponible. Debajo de SIREC 7D aparece «Sistema de Registro y Elecciones del Concilio Ministerial».
- Personal, Invitados, Áreas, Cargos y Cuentas usan botones para abrir sus formularios en modal. Las ediciones por enlace abren el modal con el registro elegido. Las candidaturas también se editan en modal. El directorio mantiene su formulario modal y la edición de inscripciones conserva su diálogo.
- En Personal, expediente, editar y retirar están en la misma fila; retirar es un icono. El expediente muestra únicamente la clave debajo del QR, y la actualización de foto está junto al selector de archivo.
- Las fotografías del expediente y la consulta de miembros pueden ampliarse en un modal. El enlace Actualizar fotografía conserva el contraste y se subraya al pasar el cursor.
- Inscripciones muestra «Registro de participantes en esta edición del Concilio Ministerial». Nuevo conciliar usa el mismo color turquesa que Agregar miembro.
- Los confirmatorios son modales con botón de confirmación rojo y cancelación secundaria. Esto incluye elegir asiento, asignar al azar, retirar registros y confirmar el voto en el cliente compartido.

## Estados, validaciones y documentos

En proceso es un estado derivado: existe una validación aprobada de las dos requeridas. El selector administrativo sólo lo ofrece cuando es el estado actual; repetirlo no produce «Estado inválido». Los errores se muestran debajo de los controles, sin mezclarse entre los botones.

Secretaría sólo puede validarse por cuentas de tipo **Secretaría**, Tesorería sólo por tipo **Tesorería**. Las capacidades antiguas no permiten que un tipo diferente valide esas áreas. El superadministrador conserva el control integral. Se sustituyen los selectores por **Validar**; después aparece **Volver a En proceso**, habilitado para el superadministrador, que sigue siendo quien puede reabrir aprobaciones.

Los documentos de inscripción muestran el nombre como vínculo y las acciones en orden **Ver, Validar, Eliminar**. Validar queda deshabilitado después de la aprobación. Un documento validado sólo puede eliminarlo el superadministrador, también al intentar hacerlo mediante una petición directa.

## Miembros y cuentas

- El directorio muestra «Registro de Pastores», acciones separadas y una opción Ver que abre una página de consulta sin campos editables.
- Se corrigió el elemento faltante del total del directorio y la asignación a un nodo nulo. La búsqueda y los filtros siguen consultando por Ajax.
- El confirmatorio de retiro de miembros muestra foto, COM, nombre y apellidos, grado y distrito.
- Debajo de Estudios, ocupación y datos adicionales se pueden agregar documentos, cada uno con nombre y archivo. Admiten JPG, PNG, WebP y PDF inferiores a 4 MB. Se almacenan en `storage/uploads/documentos/miembros`, con consulta autenticada y alcance distrital. Los retiros quedan auditados.
- Nuevo usuario y Editar abren formularios modales; Ver abre una consulta sin edición. Sólo el superadministrador crea o modifica las cuentas administrativas y puede eliminarlas del listado. El retiro desactiva la cuenta, invalida sesiones y conserva las referencias históricas; no destruye la auditoría. No se permite eliminar la cuenta propia ni dejar el sistema sin superadministración activa.

## Asientos y ajustes

- Pasar sobre un número de fila o un asiento resalta los asientos de esa misma coordenada de fila, de acuerdo con el criterio del bloqueo por fila. El resaltado no modifica reservas ni bloqueos.
- Cancelación/edición extraordinaria y Horarios de comidas sólo se muestran en Evento. Sus formularios se mantienen independientes para evitar formularios anidados.
- Imagen y pie de página muestra las imágenes actualmente cargadas para los logos. La pestaña de ajustes elegida se conserva en esa sesión del navegador, por edición, después de guardar.

## Diseños de impresión

**Acreditación** ofrece diseños independientes para conciliares y personal. **Recibos** ofrece Recibo de pago, Comprobante de efectivo y Recibo de exención.

Cada diseño permite medidas, color, texto, campos dinámicos, imágenes, foto, QR, imagen de fondo, posición y tamaño, alineación, ajuste de imagen y orden de capas. Enviar al fondo permite colocar un plano o imagen detrás de los demás elementos. Guardar ajustes aplica el diseño a esa edición. El diseñador de personal usa sus propias claves y datos; no le asigna una clave COM.

Los recibos descargados y los adjuntos nuevos de correo usan el diseño guardado. Los comprobantes ya almacenados conservan su contenido histórico. Las imágenes se limitan a recursos autorizados de la edición; no se aceptan rutas arbitrarias. El PDF adapta el texto al espacio configurado; si el contenido excede incluso el tamaño mínimo, lo acorta con puntos suspensivos. Para mostrarlo completo se debe ampliar el campo en el diseñador.

## Auditoría

Cuenta muestra número y usuario. La Huella es una firma **HMAC-SHA-256**, calculada con los datos del registro y la huella anterior. Permite comprobar integridad y secuencia, junto con la clave de instalación. La clave y los respaldos deben custodiarse aparte; alguien que obtenga tanto los datos como la clave podría reconstruir firmas. El acceso sigue restringido al superadministrador.

## Verificación

- 536 comprobaciones de servidor en una base aislada, incluidas reglas electorales, concurrencia, permisos, documentos protegidos, retiro de cuentas y diseños PDF.
- 47 comprobaciones HTTP, 85 de interacción del panel mediante JSDOM y 17 del cliente móvil compartido.
- 17 operaciones SQL prohibidas al usuario de ejecución. Sintaxis PHP comprobada.
- Tres recibos personalizados generados con datos ficticios, renderizados e inspeccionados. Se conserva el procedimiento de respaldo y restauración.

Estas pruebas no sustituyen una inspección visual en Chrome ni la impresión física. Se mantienen pendientes la prueba de los dispositivos reales y la entrega por el SMTP institucional. No se presenta la instalación local como certificada para producción.
