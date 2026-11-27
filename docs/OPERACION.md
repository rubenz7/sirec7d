# Instalación y operación

## Instalación que ya existe en esta máquina

Panel `http://localhost/concilio/public/`, app `http://localhost/concilioapp/www/`, base `concilioid7`. Usuario `superadmin`; se conserva su contraseña actual. Una instalación nueva genera credenciales propias, sin contraseña universal en el código. Ver [observaciones actuales](OBSERVACIONES-20261027.md) para QR, documentos, cortesías y recibos.

La edición 2025 se importó cerrada al registro. En Ediciones y ajustes, Nueva edición propone fechas dos años posteriores y reutiliza configuración, costos y recursos de la edición anterior. Revisar todas las fechas antes de activarla; una edición extraordinaria puede usar cualquier año y calendario. El registro de la nueva edición se deja desactivado hasta que el responsable lo habilite.

## Instalación limpia en otro equipo

1. Instalar PHP 8.4+ actualizado, MySQL 8.4, Apache, Composer y las extensiones listadas en README. El código SQL declara InnoDB explícitamente y la aplicación rechaza tablas de otro motor.
2. Copiar `concilio` y `concilioapp`. Instalar PHP con `composer install --no-dev --classmap-authoritative` y móvil con `npm ci`. Conservar los archivos lock.
3. En PowerShell, leer una contraseña larga sin incorporarla a scripts versionados:

```powershell
$secret = Read-Host 'Contraseña inicial (16 a 72 bytes)' -AsSecureString
$env:CONCILIO_INITIAL_PASSWORD = [Net.NetworkCredential]::new('', $secret).Password
php bin/install.php --username=administrador@tu-dominio --password-env=CONCILIO_INITIAL_PASSWORD
Remove-Item Env:/CONCILIO_INITIAL_PASSWORD
php bin/seed-catalog.php
```

El instalador necesita una cuenta MySQL con permisos de creación de base y usuario. Admite `--db-user` y `--db-password-env` para suministrar esa cuenta sin poner su contraseña en argumentos. Aborta si ya existe `concilioid7` o `config/local.php`; no sobrescribe una base. Crea una cuenta MySQL propia con contraseña aleatoria y privilegios limitados. Genera la clave de cifrado/HMAC de la instalación.

4. Ajustar `config/local.php`: `public_origin` con el dominio HTTPS real, `base_url`, `app_url` y `secure_cookie=true`. `--http-local` es únicamente para localhost sin TLS. No publicar esa configuración ni sus respaldos.
5. En Apache usar preferentemente `public/` como raíz pública, con las rutas ajustadas en configuración y cliente. La instalación WAMP actual protege mediante `.htaccess` los directorios privados de la raíz compartida; las comprobaciones HTTP confirmaron 403/404 en config, storage, bin, database, tests y vendor. Replicar estas reglas expresamente si se usa nginx. No confiar en `.htaccess` en un servidor que lo ignore.
6. Crear la primera edición, costos, cupos, logos, colores, horarios de comidas, contactos y mensaje de confirmación. El mensaje es texto seguro editable con `{nombre}` y `{edicion}`; no ejecuta HTML arbitrario.
7. Crear administradores personales, con capacidades mínimas y distrito cuando corresponda. Los responsables electorales deben tener alcance nacional y capacidad Elecciones; el informe nominal exige además Consulta nominal.
8. Configurar SMTP antes de habilitar registro individual. Nunca se reutilizaron las credenciales SMTP incrustadas en el código anterior; deben rotarse/configurarse por separado.

## Actualizaciones

Hacer respaldo, desplegar archivos y ejecutar `php bin/migrate.php` desde consola con credenciales de migración en las variables `CONCILIO_MIGRATION_USER` / `CONCILIO_MIGRATION_PASSWORD`. La cuenta de ejecución carece de DDL y no modifica boletas ni fotografías de rondas. Se aplica cada versión una sola vez. MySQL hace commits implícitos en DDL: si una migración falla, revisar la causa antes de reejecutar; no asumir que toda la migración se deshizo.

La herramienta `repair-storage.php` corresponde a la corrección inicial del servidor MyISAM; las instalaciones nuevas ya crean InnoDB. No ejecutar conversiones indiscriminadas sobre la base original.

## Registro y validaciones

Un miembro tiene una sola identidad/COM y puede participar en múltiples ediciones. Los administradores distritales sólo consultan/registran dentro de su distrito. Un administrador nacional registra cualquier miembro activo del directorio. Staff se puede agregar sin COM y se excluye del padrón electoral.

El registro individual exige COM y el correo que figura en Miembros. Envía un enlace de un uso, válido 24 horas, y activa la cuenta tras su confirmación. El reenvío invalida el enlace anterior y está limitado. Si el directorio carece de correo, administración debe actualizarlo y confirmar la identidad antes de habilitar el acceso. No se entrega una cuenta sólo por conocer una COM pública.

Secretaría y Tesorería tienen capacidades separadas. La inscripción se aprueba tras ambas revisiones; cada una exige una referencia de evidencia. Los documentos se validan separadamente. El costo de una inscripción se conserva aunque cambie el precio de la edición. Los pagos confirmados se conservan; un pago pendiente puede rechazarse y sustituirse con otra solicitud. Los reportes/comprobantes son internos y se pueden imprimir/guardar como PDF desde el navegador.

Mesas y asientos se generan por edición; se pueden agregar, renombrar o deshabilitar sillas individuales. El plano organiza mesas automáticamente en cuadrícula; no es un editor de arrastrar y soltar ni reproduce las posiciones físicas exactas del plano anterior. Los números heredados se conservan bajo la sección Legado. La reserva se realiza al confirmar el asiento, sin reservas temporales abandonadas.

Los lectores funcionan con cámara (BarcodeDetector o ZXing) o lector USB/entrada manual. Requieren sesión autorizada; se comprueba edición, aprobación, fechas, público del servicio y horario en servidor. Los escaneos repetidos informan que ya se habían registrado y no duplican entregas.

## Tareas programadas

Desde el Programador de tareas de Windows, con el ejecutable PHP adecuado:

```text
php C:/wamp64/www/concilio/bin/tick.php
php C:/wamp64/www/concilio/bin/mail-worker.php --send --limit=25
```

Ejecutar cada minuto. Los votos vencidos se rechazan inmediatamente por hora del servidor, aunque el proceso programado se retrase; las consultas también cierran rondas vencidas. `mail-worker.php` sin `--send` sólo muestra pendientes. Usa exclusión mutua en MySQL y un máximo de tres intentos automáticos. Revisar la cola si hay errores SMTP. Un corte después de que SMTP acepte y antes de registrar «sent» puede repetir un correo; el Message-ID es estable, pero no se promete entrega exactamente una vez por SMTP.

No se ejecutó el envío de correos reales durante el desarrollo. Debe verificarse SMTP/TLS y entrega con el servidor institucional antes de abrir registro individual.

## Respaldo y recuperación

`bin/backup.ps1` genera SQL y un ZIP de `storage/uploads` + `config/local.php` fuera de la raíz web. La clave es necesaria para leer SMTP y verificar auditoría: no basta respaldar la base.

Para consistencia de archivos/base al hacer un corte de producción, entrar en mantenimiento, detener nuevas inscripciones, cambios y votos, esperar solicitudes en curso y respaldar. Cifrar los respaldos, guardar copias externas, restringir accesos y probar la recuperación. Para la fuente MyISAM se obtuvo además un dump con `--lock-all-tables`; `--single-transaction` por sí solo no garantiza consistencia en MyISAM.

Recuperar primero en una base aislada: restaurar SQL y archivos, copiar la clave original, ajustar DSN/rutas a esa base, volver a establecer permisos de la cuenta de ejecución y ejecutar verificaciones de conteos, importes, accesos y `verify-audit.php`. Sólo después, con el sistema en mantenimiento, cambiar la configuración del sitio. Nunca restaurar un dump de prueba encima de la base actual sin un respaldo verificado y un procedimiento de corte.

`bin/restore-rehearsal.php` restauró el respaldo del origen en una base nueva y comprobó sus 16 tablas. `bin/rehearsal-new.php --sql=RUTA_SQL --files=RUTA_ZIP` también restauró 33 tablas, 1,736 archivos y verificó la auditoría con la clave recuperada, en destinos aislados. El sistema anterior y la fuente `concilioserver` siguen disponibles; no se sustituyó su punto de entrada.

Para recuperar una cuenta sin acceso al panel, el responsable del servidor puede ejecutar `bin/reset-account.php --username=USUARIO --password-env=VARIABLE`. La variable contiene una contraseña temporal de 16 a 72 bytes; se invalidan las sesiones previas y se exige cambiarla al entrar. El restablecimiento no activa cuentas deshabilitadas ni envía la contraseña anterior por correo.
