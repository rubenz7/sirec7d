# Revisiones de operación — 29 de octubre de 2026

Instalación: `http://localhost/concilio` redirige a `public/`. Base operativa: `concilioid7`, migración 017. El origen `concilioserver` no se modifica. La contraseña vigente del superadministrador se conserva.

## Acceso, panel y cuenta

- Cerrar sesión limpia el mensaje guardado en sesión y en el navegador. No muestra una confirmación de guardado.
- SIREC 7D aparece en la barra superior, con acceso a Mi cuenta y Cerrar sesión. El logo institucional está en el pie. El título del evento tiene mayor tamaño y se retiró el subtítulo del panel.
- Mi cuenta muestra identidad, dirección y cargo; permite modificar teléfono y correo propios. La identidad administrativa se gestiona desde Cuentas por superadministración. La contraseña se cambia en un diálogo independiente.
- Estados: cancelado rojo, pendiente amarillo, en proceso azul y aprobado verde. La fotografía del expediente lleva el color del estado.

## Inscripciones y expediente

- Búsqueda y filtros Ajax con paginación de servidor. Incluyen inscripciones canceladas. La edición y el distrito se comprueban también en el servidor.
- Edición y cancelación en diálogos. La confirmación de cancelación presenta nombre, clave y foto. Las acciones se alinean a la derecha y se separan.
- El expediente presenta foto, datos de contacto y QR. La foto se actualiza en un diálogo con vista previa. El subtítulo muestra la clave sin añadir el prefijo COM.
- Un asiento ya asignado se muestra como texto. Se impide cambiarlo mediante peticiones directas; repetir la misma asignación es inocuo.
- Pagos y fotografía se cargan en diálogos. El pago en efectivo genera un PDF «COMPROBANTE DE PAGO» y queda pendiente de revisión. Depósito/transferencia exige referencia y comprobante inferior a 4 MB.
- La tabla de pagos muestra fecha de CDMX, acceso al comprobante, revisión en línea, descarga de recibo y envío por correo. El nombre descargado es `SIREC-7D recibo CLAVE_N.pdf`. La numeración histórica no se reutiliza al eliminar pagos.
- Eliminar un pago lo retira del saldo y del límite de abonos. No se muestra ni se puede descargar/restaurar desde la aplicación. Se conserva el registro anulado y su evidencia de auditoría. Los respaldos y archivos de custodia requieren acceso restringido.
- Los administradores sólo revisan y eliminan pagos pendientes. Sólo el superadministrador puede cambiar decisiones o retirar pagos revisados. Retirar o revertir un pago confirmado reabre Tesorería para impedir que una inscripción permanezca aprobada con información financiera modificada.
- Secretaría y Tesorería no requieren introducir una referencia manual. Después de aprobar, sólo superadministración puede reabrir. La aplicación registra quién y cuándo validó.
- Asistencia y comidas se encuentran al final del expediente. El expediente de Personal mantiene sus reglas independientes, sin pagos, asientos ni validaciones de conciliares.

## Ajustes

- **Registro y pagos / Documentos solicitados:** añadir o quitar filas y definir sus títulos. Cada documento mantiene un identificador estable; quitarlo de los requisitos conserva el historial. Admite hasta 20 documentos. El expediente muestra título, nombre original, estado e iconos de consulta, eliminación y validación.
- **Acreditación:** diseñador por edición, con dimensiones, fondo, campos dinámicos, texto, imágenes, foto y QR. Arrastrar elementos, ajustar sus propiedades y guardar los ajustes. La vista previa puede seleccionar un participante real. La impresión usa el diseño guardado. Los recursos se guardan de forma privada en `storage/uploads/identidad/acreditaciones`.
- **Correo:** plantillas separadas para inscripción, Secretaría, Tesorería, aprobación, confirmación/rechazo de pago, recibo y mensaje administrativo. Se muestran ejemplos de campos, sintaxis `{nombre}`, `{com}`, etc., y vista previa con logo. El mensaje manual en el expediente muestra datos reales.
- El bloqueo por fila muestra los números 1–54 en el plano. La geometría y los recursos del recinto siguen restringidos al superadministrador. Los permisos de bloqueo y la auditoría se comprueban en el servidor.

## Copia extraordinaria

Después de cancelar una edición, usar **Crear copia extraordinaria** en Ajustes. La operación es transaccional e idempotente: repetirla devuelve la misma edición creada. Copia participantes, Personal, pagos —incluidas anulaciones—, documentos, revisiones, asistencia, comidas, mesas, posiciones, asientos, asignaciones y configuración. Los comprobantes y documentos copiados se verifican por SHA-256 y se guardan como archivos independientes. Los archivos heredados ausentes se contabilizan en la auditoría; la copia no puede reconstruirlos.

Los procesos y candidaturas se copian como borradores con reglas pendientes de aprobación. Votos, rondas, padrones congelados y resultados permanecen en su edición original. La copia no envía correos masivos. Revisar fechas, horarios, apertura del registro y reglas antes de operar la nueva edición.

## Servicio de correo

Se instaló la tarea de Windows **SIREC7D-CorreosOperacion**, cada minuto, sin ventana visible. Se ejecuta con el usuario de Windows actual y requiere que su sesión esté abierta y que MySQL esté disponible. Al apagar el equipo no envía; continúa al volver a iniciar sesión. No procesa retroactivamente las colas antiguas de enlaces de acceso.

Configurar SMTP por edición. Si falta el servidor o remitente, los mensajes permanecen pendientes sin consumir intentos. Los errores SMTP tienen hasta tres intentos; el recibo puede reenviarse desde su icono de correo, o puede enviarse un mensaje administrativo. Los cambios de estado invalidan correos de aprobación o pago que ya no corresponden antes de entregarlos.

Consulta local: `php bin/event-mail-worker.php`. Envío manual: `php bin/event-mail-worker.php --send --limit=25`. Para reinstalar la tarea en otro Windows: `bin/install-event-mail-task.ps1`, ajustando primero la ruta de PHP. Los registros están en `correos_evento`; contienen datos personales y deben permanecer privados. SMTP puede repetir una entrega si se pierde la conexión justo después de que el servidor la acepte; el identificador del mensaje es estable para ayudar a detectar esa situación.

## Verificación y límites

Los resultados finales están en `storage/test-report.json`, `http-report.json`, `operacion-client-report.json` y los informes anteriores del cliente. Las pruebas de servidor usan bases aisladas; los correos se entregan a un receptor SMTP local sin retransmisión a Internet. Se inspeccionó el renderizado del comprobante PDF de efectivo con datos ficticios.

La herramienta de Chrome detectó la ventana, pero bloqueó el acceso al no poder verificar su URL; también informó que el conector de navegador no estaba disponible. Las pruebas de interacción con JSDOM no sustituyen una revisión visual en Chrome. Quedan pendientes esa revisión, impresión física, cámara/lector reales y entrega mediante el SMTP institucional. No se declara esta instalación certificada para producción.
