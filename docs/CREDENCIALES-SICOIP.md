# Credenciales de miembros desde SICOIP

En SIREC, abre **Miembros → Ver → Imprimir credencial PDF**. El PDF tiene frente y reverso, con la vigencia calculada a dos años de la fecha de emisión. Cada emisión queda registrada en la auditoría. El QR contiene la clave COM y sirve para identificar la credencial.

## Importación local

1. Respalda la base de destino y conserva los archivos existentes en `storage/uploads`.
2. Con una cuenta de migración que pueda leer `sicoip.membresia`, ejecuta `php bin/migrate.php`.
3. Ejecuta `php bin/importar-sicoip.php --base=concilioid7 --origen=C:/wamp64/www/sicoip` para clasificar los registros y revisar los conteos.
4. Añade `--aplicar` para registrar el resultado. El comando omite filas ya procesadas y señala cambios posteriores en el origen.

La importación usa COM y coteja el nombre antes de vincular imágenes. Los casos dudosos aparecen en **Revisión de importación** con tipos que comienzan por `sicoip_`. Para los registros vinculados se completan campos vacíos y se da prioridad a la fotografía válida de SICOIP. La versión anterior de la foto sigue disponible en el almacenamiento privado si se restaura la base previa.

Si una importación anterior dejó acentos o eñes dañados, ejecuta `php bin/reparar-codificacion-directorio.php --base=concilioid7` para ver cuántos registros se corregirían. Respalda la base antes de añadir `--aplicar`. El comando corrige el directorio y los nombres visibles en la revisión de SICOIP. Los datos originales de la importación sirven como respaldo para el cotejo.

Tras corregir los caracteres, ejecuta `php bin/importar-sicoip.php --base=concilioid7 --revisar-nombres` para reevaluar los casos pendientes por nombre. Con `--aplicar` se enlazan las fotos y firmas del registro con mayor `idmb` para cada COM cuando coinciden nombres y apellidos. Los casos sin archivos válidos se muestran bajo `sicoip_archivos_no_disponibles`. Las discrepancias de identidad siguen pendientes y las incidencias resueltas quedan en el historial.

Para las COM duplicadas que quedaron en revisión, usa `php bin/importar-sicoip.php --base=concilioid7 --resolver-duplicados`. Con `--aplicar` los registros con un `idmb` inferior salen de pendientes y el historial registra el `idmb` conservado. Se coteja la identidad del registro preferido antes de vincular sus archivos. Este comando conserva la tabla original de SICOIP.

Las plantillas institucionales se instalan en `storage/credenciales/plantillas`, las fotos en `storage/uploads/fotografias` y las firmas en `storage/uploads/firmas/miembros`. Para mover la instalación, transfiere los recursos y la base por un canal privado y conserva la protección del directorio `storage`.
