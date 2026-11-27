# SIREC 7D

Revisión vigente: [Acceso por correo y código, portal compartido y presentación electoral — 05/11/2026](docs/ACCESO-CODIGO-Y-PROYECCION-20261105.md), migraciones 022 y 023.

Revisión vigente: [Voto móvil, acceso web con QR, edición actual y portal personal — 04/11/2026](docs/VOTO-Y-ACCESO-WEB-20261104.md).

Revisión vigente: [Pantalla independiente de conciliares, publicación electoral y correos provisionales — 03/11/2026](docs/PANTALLA-Y-CORREOS-20261103.md), migración 021.

Revisión vigente: [Contactos de inscripción, accesos personales, recuperación y menú — 02/11/2026](docs/ACCESOS-Y-MENU-20261102.md), migración 020.

Actualización: [Conexión móvil y 25 inscripciones de prueba — 02/11/2026](docs/PRUEBAS-VOTACION-20261102.md). APK con servidor actualizable y acceso en red `192.168.123.203`.

Revisiones vigentes: [Listados, papelera, corrección de ajustes y APK — 30/10/2026](docs/CONTINUIDAD-20261030.md), migración 019. Se mantienen los [formularios y diseños de impresión](docs/OBSERVACIONES-20261030.md) y las [revisiones de operación y correo](docs/OBSERVACIONES-20261029.md).

Sistema de Registro y Elecciones del Concilio. Plataforma PHP/PDO y MySQL para ediciones, registro, operación del encuentro y elecciones. Se reconstruyó separado del sistema original, que permanece en `C:/wamp64/www/concilio25`.

- Panel: **http://localhost/concilio/public/**
- Aplicación web móvil: **http://localhost/concilioapp/www/**
- Base nueva: `concilioid7`. Origen importado: `concilioserver`.
- Superadministrador: `superadmin`. Se conserva su contraseña actual; no se restableció durante estas revisiones. El instalador genera una contraseña aleatoria para instalaciones nuevas, sin credenciales universales. Las contraseñas heredadas no sirven en el sistema nuevo.

## Documentación

- [Observaciones actuales: diseño, cámara, expedientes, QR y recibos](docs/OBSERVACIONES-20261027.md)

- [Revisiones de octubre: formularios, personal, quórum, recinto y parámetros electorales](docs/REVISIONES-20261026.md)

- [Correcciones actuales: acceso, directorio, plano y reportes](docs/CORRECCIONES.md)

- [Instalación y operación](docs/OPERACION.md)
- [Arquitectura y decisiones](docs/ARQUITECTURA.md)
- [Reglas electorales aprobadas y uso](docs/ELECCIONES.md)
- [Análisis y migración del sistema anterior](docs/MIGRACION.md)
- [Pruebas, límites y preparación para producción](docs/VERIFICACION.md)
- Aplicación Android/iOS: `../concilioapp/README.md`.

## Funcionalidad integrada

Ediciones ordinarias y extraordinarias, identidad visual, fechas, cupos por grado, costos y pagos, SMTP por edición, registro individual con verificación de correo, directorio de miembros, cuentas con permisos y alcance distrital, inscripciones históricas, QR fijo con PNG persistente, documentos y fotos privados, revisiones de secretaría y tesorería, mesas/asientos configurables, asistencia y comidas con lectores de cámara/USB, reportes imprimibles, acreditaciones y comprobantes internos.

Elecciones por mayoría, pluralidad y ratificación; selección máxima configurable; padrón por asistencia y nacionalidad; voto nulo y abstención configurables; rondas sucesivas y desempates; fotografías de padrón/reglas/candidaturas; resultados al cierre; presentación individual de candidatos y electos; página separada de participación; consulta nominal con permiso adicional; archivo con dos administradores distintos y auditoría HMAC.

## Requisitos y dependencias

PHP 8.4 o superior con `pdo_mysql`, `intl`, `mbstring`, `sodium`, `fileinfo`, `gd`, `openssl`; MySQL 8.4 y tablas **InnoDB**. En esta máquina se usó PHP CLI 8.4.15 y MySQL 8.4.7. Actualizar el runtime a una revisión con soporte y parches antes de exponerlo a Internet; consultar [soporte oficial de PHP](https://www.php.net/supported-versions.php) y [descargas](https://www.php.net/downloads.php).

Composer fija versiones en `composer.lock`: [PHPMailer](https://github.com/PHPMailer/PHPMailer) para SMTP con verificación TLS y [chillerlan/php-qrcode](https://github.com/chillerlan/php-qrcode) para generar QR localmente, sin enviar acreditaciones a un tercero. El cliente usa JavaScript nativo, ZXing como respaldo del lector y [Capacitor](https://capacitorjs.com/docs) para los contenedores Android/iOS. `package-lock.json` fija las dependencias móviles. No se usa el PHPMailer ni los lectores antiguos del proyecto anterior.

No se presenta esta instalación local como una liberación certificada para producción. Las condiciones y comprobaciones pendientes están en VERIFICACION.md.
