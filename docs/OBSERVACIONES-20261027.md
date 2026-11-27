# Observaciones aplicadas — 27 de octubre de 2026

Estas indicaciones sustituyen las anteriores sobre QR, expedientes, cortesías, paginación y recibos. La instalación local sigue en `http://localhost/concilio/public/`, base `concilioid7`. Se conserva la contraseña actual del superadministrador y no se modifica `concilioserver`.

## Acceso y presentación

- Logo del acceso reducido a un máximo de 310 px, formulario compacto y centrado, fondo claro y pie separado. El logo puede ser mayor en Vista general.
- Botones de operación en turquesa, acción Nuevo conciliar en dorado y colores distintos para aprobados, pendientes, proceso y cancelados. Font Awesome sigue instalado localmente.
- Vista general muestra cantidades por grado en formato `Ministros: N`, todos los distritos 1–17, cancelados y gráfico por distrito. Los enlaces abren el listado filtrado. La consulta mantiene el alcance de cada administrador.
- Personal, invitados, inscripciones y directorio presentan los registros nuevos primero, con desempate por ID. Los pagos muestran primero el más reciente conservando su número de pago original. La asistencia de Mesa conciliar conserva el orden de ingreso solicitado.
- Paginación compacta numerada, con Anterior/Siguiente pequeños. El total y tamaño de página están arriba de la tabla; debajo quedan las páginas. El directorio conserva paginación de servidor.

## Formularios y mensajes

Los formularios operativos envían datos por Ajax y muestran errores resaltados en el mismo formulario, conservando entradas y archivos seleccionados. Las acciones correctas muestran confirmación. El acceso y los lectores conservan su tratamiento específico de mensajes. Para envíos normales sin Ajax, el servidor vuelve a presentar el formulario con los datos no secretos; no intenta repoblar contraseñas ni archivos.

El error al inscribir tenía una causa concreta: `SELECT ... FOR UPDATE` sobre `solicitudes_inscripcion` requería un privilegio de actualización que esa tabla deliberadamente no concede. Se eliminó ese bloqueo redundante: el bloqueo de la edición ya serializa la inscripción, y la clave única protege los reintentos. **No se amplió el permiso de escritura** de la tabla idempotente. Se probó el registro completo con la misma cuenta MySQL restringida de ejecución, dentro de una base aislada.

Inscripciones incluye Ver lista para quitar filtros y un filtro por General/Cortesía/Invitado. La casilla de cancelados usa tamaño normal. Nuevo conciliar abre un modal destacado.

Después de elegir un miembro, sus datos aparecen sólo en el recuadro: nombre, grado, COM, distrito, correo, teléfono y foto mayor. Se puede cargar o cambiar la foto; sin foto aparece la silueta SVG incluida en los recursos. Cambiar de miembro limpia una foto que todavía no se haya guardado, para evitar asociarla a otra persona.

Los pagos aceptan sólo dígitos de pesos enteros, sin `$`, separadores ni decimales; se comprueba en navegador y servidor. Se conservan los importes históricos con centavos. Los comprobantes nuevos siguen limitados a JPEG/PNG/PDF de menos de 4 MB.

Tomar foto abre una cámara real mediante `getUserMedia`, sin pedir audio. Permite encuadrar, capturar, revisar, repetir y adjuntar un JPEG. Cerrar libera la cámara. Se muestra vista previa del comprobante. La cámara necesita permiso, dispositivo y HTTPS o localhost; si no están disponibles, se informa el motivo y se mantiene la carga desde archivo. La cámara se probó con simulación de interfaz, no con un dispositivo físico.

## QR e invitados

El contenido del QR es la COM del miembro, la clave STAFF del personal o la clave temporal del invitado. Un mismo identificador conserva su PNG entre ediciones; la lectura de asistencia/comidas siempre se limita a la edición elegida.

Los PNG se guardan en `storage/uploads/qr/<sha256-de-clave>.png`. Consultar una imagen válida no la regenera ni cambia su fecha. Si falta o está incompleta, se reconstruye con la misma clave. La escritura está protegida por bloqueo de archivo para evitar PNG parciales ante solicitudes simultáneas. Los iconos reflejan si existe un PNG completo. El QR abre centrado en modal desde los listados; se ofrece Generar QR faltante en expediente, personal o edición de miembro cuando corresponde.

La acción de reemplazar o rotar una clave fue retirada. Regenerar la imagen no cambia la identidad. Se prepararon los PNG de 1641 identificadores existentes; no se cambiaron las COM ministeriales ni claves STAFF.

Según la última indicación, **todos los invitados nuevos** reciben:

```
Primera letra y primera vocal del primer apellido
+ primera letra del nombre
+ 0101XX
+ dos letras y un número aleatorios
```

Ejemplo de forma: `PUJ0101XXAB7`. Si coincide, se genera otra combinación antes de guardar. El país se conserva en su campo, no en el sufijo. Las claves históricas existentes vinculadas a miembros no se renumeran. Una clave temporal que se había preparado con sufijo numérico durante esta revisión se ajustó al formato final, con auditoría.

Para compatibilidad de gafetes históricos, los lectores siguen aceptando el token antiguo almacenado, además de la clave canónica. Los nuevos PNG contienen únicamente la clave. Un QR identifica una acreditación: no inicia sesión ni permite votar; los operadores cotejan la identidad del gafete y su lectura queda auditada.

## Expediente, pagos y documentos

- QR a la izquierda y fotografía a su derecha, con estado, tipo y asiento en la cabecera. El botón de asiento muestra la asignación obtenida. Actualizar fotografía y el cambio administrativo se presentan en una línea en escritorio.
- Invitados exentos muestran esa condición, sin formulario de abonos. Cortesía es una inscripción con tarifa especial configurable en Ajustes → Registro y pagos. La nueva tarifa se aplica a inscripciones nuevas; no reescribe costos históricos. El valor inicial cero conserva las exenciones anteriores hasta que se configure una tarifa reducida.
- Una validación aprobada muestra **En proceso**; ambas muestran **Aprobada**. Las áreas se rotulan **SECRETARÍA** y **TESORERÍA**. Aprobada usa verde, no aprobada rojo y proceso amarillo, en negritas.
- Pagos incluye Ver comprobante entre Estado y Revisar, eliminación del comprobante y recibo individual. Retirar un comprobante no elimina el pago ni altera su importe; queda auditado y el archivo deja de ofrecerse como comprobante activo.
- Documentos va debajo de Pagos y antes de Validaciones. Cada solicitud/carta tiene su propia carga; al existir un documento activo, la carga se deshabilita. Para sustituirlo se retira primero el anterior. La base garantiza un solo documento vigente de cada tipo por inscripción, incluso con solicitudes simultáneas. Los retirados y sus archivos se conservan como historial protegido.
- Eliminar un miembro lo retira del directorio activo, sin borrar inscripciones, cuentas, pagos o votos históricos.

Los recibos son PDF de **media carta, 139.7 × 215.9 mm**, con logo institucional, folio, fecha CDMX, nombre, COM, distrito/país, concepto, referencia, importe y estado. El concepto distingue abono numerado, inscripción completa y exención. Los pendientes se identifican como pendientes; no se presentan como pagos confirmados. Son comprobantes internos, no fiscales.

Se renderizaron y revisaron muestras de pago y exención: una página cada una. Se probó también que un recibo con nombre, título y referencia de longitud máxima conserve una página. Las muestras de QA permanecen privadas.

## Recinto y horarios

Las herramientas del plano se ubican al lado derecho en escritorio y se acomodan debajo en pantallas pequeñas. El superadministrador puede dibujar una mesa sobre una cuadrícula de vista previa antes de añadirla, o indicar posición, ancho, alto y forma rectangular/cuadrada. No se permiten superposiciones con otras mesas o sillas; mover conserva dimensiones y posiciones.

Administración, Secretaría y Superadministración pueden bloquear/liberar rangos, listas de números, filas de la cuadrícula o mesas completas. Si la selección contiene una reserva activa, se rechaza la operación completa. El resto de cambios de distribución sigue reservado al superadministrador. La cuadrícula mantiene sus límites de 34 columnas y 54 filas.

Las horas visibles del panel, lectores, recibos, reportes y cliente electoral usan **America/Mexico_City**. La base y las fotografías/auditorías conservan sus instantes UTC para integridad histórica; se convierten al presentar. No se modificaron marcas históricas firmadas.

Se añadió una restricción de consulta: Mesa conciliar y operadores sin permiso de inscripciones/pagos no pueden abrir expedientes financieros ni descargar recibos o documentos de pago mediante enlaces directos. Esto complementa los permisos de navegación.

## Migración y verificación

Aplicada migración **016**: retirada lógica y unicidad de documentos activos, más dimensiones/forma de mesas. Si había duplicados históricos, conserva todos y deja vigente el más reciente de cada tipo. El esquema mantiene 40 tablas y ahora 61 claves foráneas.

En otro despliegue existente: respaldar, ejecutar `php bin/migrate.php`, después `php bin/prepare-badges.php` y verificar `php bin/verify-audit.php`. El instalador nuevo aplica todas las migraciones. `bin/sync-assets.ps1` mantiene los recursos compartidos con el cliente móvil; el APK anterior requiere recompilación para incorporar cambios.

Informes privados de comprobación:

- `storage/test-report.json`: suite PHP/MySQL, incluidos permisos reales de ejecución, concurrencia, pagos, documentos, QR, cortesía, bloqueos y auditoría.
- `storage/http-report.json`: HTTP real local; incluye conservación del formulario, decodificación real del PNG y recibo descargable.
- `storage/admin-client-report.json`, `revision-client-report.json`, `observaciones-client-report.json`: comportamiento administrativo con JSDOM.
- `storage/client-report.json`: cliente móvil compartido.
- `storage/privileges-report.json` y `recovery-new-report.json`: permisos y recuperación.

La revisión visual de las pantallas no se completó: el control de Chrome se detuvo porque no pudo determinar su URL con suficiente certeza. JSDOM verifica comportamiento, no apariencia. Siguen pendientes cámara/USB físicos, SMTP real, carga del recinto, Android/iOS en dispositivos y demás controles de despliegue ya documentados. No se declara la instalación lista para una elección de producción.

Siguen vigentes las incidencias históricas documentadas: nueve archivos ausentes en el origen y una diferencia externa de asiento en `conciliares.idConciliar=1204`. Esta revisión no sobrescribe esos datos.
