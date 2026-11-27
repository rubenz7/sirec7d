# Análisis y migración

## Alcance de la inspección

Se inventariaron automáticamente **424 archivos** PHP/JS/SQL/CSS con tamaño, SHA-256, dependencias include/require, tablas referenciadas y presencia de sesión/CSRF. El resultado está en `legacy-inventory.json`. No equivale a una revisión manual línea por línea de las bibliotecas y copias antiguas. Se inspeccionaron directamente los flujos principales de acceso, panel, registro público/administrativo, generación QR, selección/guardado de asiento, validaciones, asistencia, comidas, reportes y recibos; además se inspeccionaron estructuras y conteos de las bases locales.

El sistema anterior era PHP procedural con PDO y librerías copiadas dentro del proyecto: PHPMailer, FPDF, PHP QR Code y lectores JS de distintas épocas. Múltiples copias `- copia`/`orig` mantienen comportamientos antiguos. `admin/conexion.php` seleccionaba `concilioserver`, no `concilio25`.

Hallazgos directamente observados:

- Fechas de julio/agosto 2025, costo, cupos y textos de distintas ediciones escritos en PHP.
- Contraseñas de cuentas en texto plano; secretos SMTP dentro de los scripts.
- Consultas que concatenan búsquedas/identificadores, validación de sesión comentada en lectores y mutaciones de asientos por GET.
- Validación de archivos basada en información del cliente y condiciones de tamaño/tipo incorrectas.
- Asientos sin unicidad ni bloqueo simultáneo y pagos/asistencia distribuidos en columnas numeradas.
- Lectores con AJAX síncrono y dependencias de hospedajes antiguos; generadores QR que usaban la COM o servicios externos.
- El recibo antiguo contiene una COM y un pago fijos; no se copió esa conducta.
- El servidor MySQL tiene MyISAM por defecto. La base nueva declara InnoDB y verifica ese motor; la fuente no se convirtió ni se modificó.

## Fuente y destino

Se utilizó **concilioserver para toda la migración**, según la confirmación del responsable. Sus registros y asistencias actuales corresponden a 2025 (registro mayo-julio; asistencia del 27 de julio al 2 de agosto), a diferencia de datos 2023 presentes en algunos dumps de la carpeta. Se creó la edición histórica Concilio Ministerial 2025 y se dejó cerrada al registro.

| Dato | Destino importado |
|---|---:|
| Personas | 1,637 |
| Miembros normalizados | 1,595 |
| Inscripciones conciliares | 395 |
| Inscripciones staff | 42 |
| Pagos individuales | 560 |
| Importe de pagos conservado | $590,900.00 MXN |
| Asistencias diarias | 2,610 |
| Entregas de comidas | 2,460 |
| Documentos de inscripción copiados | 782 |
| Documentos/comprobantes privados copiados en total | 1,341 |
| Fotos copiadas y reescritas | 395 |
| Revisiones históricas por área | 790 |
| Filas del archivo histórico | 3,773 |

Los importes se verificaron contra el origen; no se recalcularon a partir del precio nuevo. El costo histórico de referencia se tomó del registro administrativo de 2025 (1650 MXN), con cortesías para invitados; los datos originales quedan en el archivo para aclaraciones. Las fechas heredadas sin hora no representan instantes precisos: el archivo conserva el valor original y la normalización usa una hora de referencia donde el modelo exige DATETIME.

Los distritos especiales se interpretaron mediante el catálogo de la propia fuente: 90 Guatemala, 91 Estados Unidos, 92 Honduras, 93 Inglaterra/Reino Unido. Se presentan como Invitado y país; no se les asignó nacionalidad mexicana por defecto ni derecho de voto.

Las cuentas administrativas anteriores se importaron desactivadas con prefijo `legacy:` y contraseñas aleatorias inutilizables hasta restablecimiento. Los niveles 2 y 3 conservan capacidades operativas y el distrito cuando corresponde; no se otorgó permiso electoral heredado. El superadministrador inicial es una cuenta nueva segura. Se reservó una cuenta pendiente por participante para no perder personas del total esperado electoral; su activación exige verificación o intervención administrativa.

## Incidencias conservadas

El informe privado `storage/import-report.json` contiene seis incidencias: tres grados de miembro no reconocidos, dos COM repetidas y un asiento repetido. Las filas no normalizables permanecen en `legacy_records`; la COM normalizada en conflicto se inhabilitó para revisión, y el asiento duplicado no se asignó a dos personas. No se inventaron grados ni se fusionaron silenciosamente personas distintas.

`storage/import-files-report.json` detalla nueve archivos referenciados que no existen en las carpetas originales. Se conserva su referencia de origen; hace falta recuperarlos del respaldo del responsable o solicitar su reposición. No se fabricaron archivos sustitutos.

## Herramientas verificables

```text
php bin/import-legacy.php
php bin/import-legacy.php --apply
php bin/complete-import.php
php bin/import-reviews.php
php bin/check-import.php
php bin/verify-audit.php
```

Sin `--apply`, el importador sólo genera diagnóstico. El origen se abre para lectura. La aplicación en destino se realiza en una transacción InnoDB; una segunda importación de la misma fuente se rechaza. Si una copia de archivos falla, pueden quedar archivos huérfanos privados pero no inscripciones parcialmente confirmadas. La copia complementaria es idempotente.

`check-import.php` compara conteos, valores y hashes SHA-256 de las filas archivadas con el origen, y verifica el importe total de pagos. Se confirmó que el contenido de las 16 tablas de origen no cambió desde la importación. `verify-audit.php` verifica bytes firmados, encadenamiento y cabecera; no necesita acceso a las contraseñas antiguas.

Los respaldos están fuera de la carpeta pública en `C:/Users/LAVP/.codex/backups/concilio/`. Se produjo un dump del origen con bloqueo para consistencia MyISAM y se ensayó su recuperación en una base nueva. La base original, sus archivos y el sistema anterior no se borraron.
