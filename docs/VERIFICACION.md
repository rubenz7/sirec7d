# Verificación y preparación para producción

## Acceso por código y presentación — 5 de noviembre de 2026

759 comprobaciones de servidor, 69 HTTP, 30 restricciones MySQL, 54 de panel, 14 de pantalla, 11 de acceso y proyección, 19 de cliente y 13 de voto HTTP. SMTP real no configurado y teléfono físico pendiente. [Detalles](ACCESO-CODIGO-Y-PROYECCION-20261105.md).


## Voto móvil y acceso web — 4 de noviembre de 2026

726 comprobaciones de servidor, 5 de selección de edición, 67 HTTP, 54 de panel, 14 de pantalla, 4 de historial, 24 del cliente móvil, 13 de voto HTTP y 26 restricciones MySQL. Se probaron el usuario real de ejecución, reintentos y participación. No se emitieron votos en la edición real ni se realizó una prueba física en teléfono. [Alcance y operación](VOTO-Y-ACCESO-WEB-20261104.md).


## Pantalla y correos — 3 de noviembre de 2026

Migración 021. 711 comprobaciones de servidor, 64 HTTP, 54 de interacción del panel, 14 de pantalla (JSDOM) y 26 restricciones MySQL. Se completaron 1,056 correos y se crearon 915 accesos; se preservaron las contraseñas existentes. No se emitieron votos en la edición real. No hay revisión visual en Chrome ni prueba en teléfono en esta entrega. [Alcance, enlaces y operación](PANTALLA-Y-CORREOS-20261103.md).


## Contactos y accesos personales — 2 de noviembre de 2026

Migración 020. **631 verificaciones de servidor, 58 HTTP, 97 de interacción del panel, 22 del cliente móvil y 23 restricciones MySQL**. Se probaron 32 accesos personales reales con la contraseña de pruebas solicitada, sin cambiarla durante la comprobación ni emitir votos. La recuperación contempla expiración, revocación y consumo concurrente de un único enlace. SMTP real sigue pendiente de configuración. Ver [alcance y procedimiento](ACCESOS-Y-MENU-20261102.md). Las secciones posteriores son históricas.

## Actualización — 2 de noviembre de 2026

583 verificaciones PHP/MySQL, 51 HTTP por la IP actual 192.168.123.203, 20 del cliente móvil y 5 pruebas unitarias nativas de direcciones. APK 1.1-pruebas (código 2) compilado y firma v2 verificada; no se instaló en dispositivo real. Se verificaron por HTTP los 25 accesos individuales del lote creado: aprobación, cuenta activa y cambio obligatorio de contraseña. No se registraron pagos, asistencia ni votos ficticios. Ver [procedimiento, credenciales privadas y límites](PRUEBAS-VOTACION-20261102.md).

## Verificación vigente — 30 de octubre de 2026

Migración 019 aplicada. **575 comprobaciones de servidor, 51 HTTP por localhost y red local, 51 de interacción integrada del panel, 17 del cliente móvil y 20 operaciones SQL prohibidas**. Las pruebas de servidor usan una base aislada; las de interfaz usan JSDOM y no equivalen a revisión visual en Chrome. Se compiló y verificó el APK de pruebas para la IP local 192.168.123.182; no se instaló en teléfono ni emulador. Sintaxis PHP comprobada. Ver [instrucciones y límites vigentes](CONTINUIDAD-20261030.md). Las secciones posteriores describen verificaciones anteriores.

Respaldo `20261030-120039` restaurado correctamente en `concilioid7_recovery_20261030180127`: **42 tablas, 3,583 archivos privados comprobados por SHA-256 y 273 firmas de auditoría verificadas**. El esquema tiene 72 claves foráneas. SHA-256 del SQL: `B8875AB166C60FC510CA4EE4FA5EBF4F73EE1242837968C64D644006E4C11A72`. SQL, archivos/configuración y copia del código están fuera del directorio web, en `C:/Users/LAVP/.codex/backups/concilio`.

## Verificación vigente — 29 de octubre de 2026

Migración 017 aplicada. Suite aislada: **509 comprobaciones de servidor**, incluidas concurrencia electoral, pagos simultáneos, reintentos, permisos, anulación de pagos, validaciones, copia extraordinaria y correo contra un receptor SMTP local. **46 HTTP**, **64 de interacción del panel** (JSDOM), **17 del cliente móvil**, y **15 operaciones SQL prohibidas** al usuario de ejecución. Sintaxis PHP comprobada. Comprobante PDF de efectivo renderizado e inspeccionado con datos ficticios. Resultados privados en `storage/*report.json` y `storage/qa/*20261029.txt`.

Respaldo final `20261029-093139`: SQL, archivos privados/configuración y código en `C:/Users/LAVP/.codex/backups/concilio`. El SQL tiene SHA-256 `FBB610362EA15F7C72DDC5A1765D66DE3C99EDF08952E3880CE1443A08CD3805`. Ensayo de recuperación correcto en `concilioid7_recovery_20261029153229`: **41 tablas, 3,542 archivos verificados por SHA-256 y 193 firmas de auditoría**. El esquema operativo tiene 69 claves foráneas. El respaldo contiene datos y claves privados; conservarlo cifrado y fuera del directorio web.

La tarea `SIREC7D-CorreosOperacion` quedó instalada y su última ejecución comprobada terminó con código 0. Requiere sesión de Windows abierta; el equipo apagado no procesa mensajes. Falta verificar la entrega con el SMTP institucional.

Chrome fue detectado, pero la herramienta detuvo el acceso porque no logró identificar la URL con suficiente certeza y el conector de navegador figuraba como no disponible. **No se declara revisión visual en Chrome**. Las pruebas JSDOM, el renderizado PDF y las comprobaciones HTTP son verificaciones diferentes. Ver [instrucciones de operación](OBSERVACIONES-20261029.md) y las limitaciones restantes de despliegue abajo. Los números de las secciones históricas corresponden a verificaciones anteriores.

> Actualización 27/10/2026: consultar primero [OBSERVACIONES-20261027.md](OBSERVACIONES-20261027.md), además de [REVISIONES-20261026.md](REVISIONES-20261026.md) y los reportes JSON vigentes. Los cierres anteriores se conservan como historial; el más reciente aparece al final.

La plataforma está instalada para revisión local. No se declara certificada ni lista para operar una elección real sin completar las verificaciones de despliegue indicadas abajo.

## Comprobado

- **221 aserciones PHP/MySQL** en una base aislada por ejecución. Incluyen permisos, distritos, ediciones, registro repetido, inscripción individual con enlace de un uso, reenvío de verificación, costos/pagos, revisión de secretaría/tesorería, límites, QR por edición, duplicados de asistencia/comidas, staff, asientos deshabilitados y reservas simultáneas, padrón, votantes extranjeros/ausentes/diáconos, máxima selección, votos repetidos, reintentos simultáneos, cierre automático/por tiempo/administrador, carrera cierre-voto, mayorías, pluralidad, desempates, CEG con dos integrantes, requisitos de CA, candidaturas internas, ratificación, privacidad pública, archivo con dos cuentas y encadenamiento HMAC. El total incluye las comprobaciones de cada eslabón de la auditoría generada en la prueba; no son 221 escenarios independientes.
- La concurrencia ejecuta procesos PHP separados con conexiones PDO independientes: dos reservas simultáneas de un asiento, votos y cierre compitiendo, y seis series de tres reintentos concurrentes de la misma boleta. No equivale a una prueba de carga con el total de asistentes.
- **25 comprobaciones HTTP** contra Apache/WAMP: acceso con hash y renovación de sesión, CSRF obligatorio, vistas administrativas y de participación, expediente integrado, generación real de QR PNG, cliente móvil y bloqueo de directorios privados.
- **17 comprobaciones del cliente con JSDOM**: API común, cuenta activa, candidatos, resultados ocultos, emisión/clave de reintento/comprobante, presentación individual y resultado público. JSDOM comprueba comportamiento de DOM/JS; no dibuja la interfaz ni verifica accesibilidad, tamaños de pantalla, cámara o WebView real.
- **7 comprobaciones de privilegios MySQL** de la cuenta real de ejecución. La base deniega modificar/borrar boletas, modificar fotografías de reglas/padrón, modificar/borrar auditoría y alterar tablas.
- Migración: conteos, valores y SHA-256 de 16 tablas archivadas y comparación de importes de pagos. Ocho invitados conservaron sus países: 3 Guatemala, 3 Estados Unidos, 1 Honduras y 1 Reino Unido.
- Recuperación del origen en una base nueva y comparación de las 16 tablas. También se restauró el respaldo de la plataforma nueva en una base y carpeta aisladas: **33 tablas, 1,736 archivos privados verificados por SHA-256 y 18 firmas de auditoría verificadas con la clave recuperada**. Resultado en `storage/recovery-new-report.json`.
- Tablas de la aplicación: **33 InnoDB y 50 claves foráneas**. El código rechaza otros motores. Las boletas identificables tienen además unicidad por ronda/votante y referencia al padrón congelado.
- Sintaxis de los archivos PHP del proyecto y JS del cliente. Composer y npm terminaron sin avisos de vulnerabilidad conocidos en la verificación final. Se corrigió una dependencia vulnerable de las herramientas de compilación mediante `npm audit fix`; los archivos lock reflejan la resolución final.
- Android: Gradle completó `assembleDebug` con JDK 21 y SDK 36; se verificó la firma APK v2 y se inspeccionó el paquete `mx.org.iglesia7d.concilio`, mínimo SDK 24 y destino 36. El APK de 4,107,112 bytes es sólo para emulador local. SHA-256: `363458f406ff3f7e7de184e0fcb7f5329730a05b5a7f6cd86630e7ceb3e1ecbb`.

Los informes ejecutables están en `storage/test-report.json`, `http-report.json`, `client-report.json`, `privileges-report.json`, `import-verification.json`, `restore-report.json`, `android-build-report.json` y `recovery-new-report.json`. Los archivos privados no se publican por HTTP.

## Pendientes antes de una elección real

1. Actualizar PHP/WAMP y parches de infraestructura; publicar sólo detrás de HTTPS con `secure_cookie=true`, dominio real en configuración y hora del servidor sincronizada. La instalación actual es de desarrollo y admite HTTP local. No se alteró la configuración global de otros proyectos WAMP.
2. Configurar y verificar SMTP/TLS, remitente y entrega de correos institucionales. Durante las pruebas se verificó la cola y el flujo de enlaces sin enviar correos reales.
3. Revisar visualmente escritorio, móvil y proyección en navegadores reales, así como accesibilidad, impresión y lectura de cámara/USB. El inventario de la herramienta de navegador disponible en esta sesión estaba vacío; no se ejecutó una revisión visual mediante navegador conectado.
4. Probar Android en emulador/dispositivos físicos y crear una versión release con dominio HTTPS y firma institucional. La compilación debug conecta al equipo WAMP mediante `10.0.2.2`, no a un servidor apto para teléfonos externos. No se instaló ni ejecutó su UI. iOS requiere macOS/Xcode, equipo Apple, firma y prueba en dispositivos; se entregó el proyecto, sin IPA compilado.
5. Medir carga y red del recinto con la cantidad real de teléfonos, tiempos de consulta y condiciones de caída/reconexión. No se simuló una asamblea completa concurrente.
6. Resolver las seis incidencias del padrón heredado y recuperar/reponer nueve archivos faltantes del origen. Ver MIGRACION.md e informes privados.
7. Aprobar operativamente las reglas/acta de cada proceso, verificar los integrantes vigentes del CEG, la calidad de candidatos al CA, activar cuentas y asegurar que cada votante tiene acceso antes de abrir la ronda. Las reglas no se consideran aprobadas sólo por crear un borrador.
8. Completar el ensayo del respaldo de producción durante mantenimiento, definir responsables y custodiar una copia externa cifrada con retención. Conservar la clave original; no cambiarla arbitrariamente, porque afecta SMTP y verificación histórica.

## Controles recomendados para el despliegue

MFA para administradores, cuentas personales sin compartir, separación de operación/DB/respaldos, restricción por red o VPN del panel administrativo, alertas de cambios de permisos y cierres, revisión por dos responsables del acta y padrón antes de abrir, exportación periódica de cabeceras de auditoría a almacenamiento externo inmutable, plan documentado de incidentes y simulacro con la mesa electoral. Estas medidas adicionales no se presentan como implementadas por completo en este desarrollo local.

El voto autorizado es identificable. El sistema limita y audita la consulta nominal; una persona con control del servidor y sus claves tiene un nivel de acceso superior al de un administrador del panel. No se promete invulnerabilidad ni anonimato criptográfico.

## Cierre de revisiones — 27/10/2026

- **348 verificaciones PHP/MySQL** en base aislada, incluidas las comprobaciones de la cadena de auditoría. Se agregaron pruebas de quórum, perfiles, inscripción con pago/documentos, reintentos incompatibles, comprobante de menos de 4 MB, personal reutilizado entre ediciones, retiro/restauración, QR de clave STAFF, rangos y asignación aleatoria de asiento, restauración de sillas, consultas por período y fecha automática del padrón al abrir ronda.
- **39 comprobaciones HTTP** sobre la instalación local: acceso, CSRF, pantallas, directorio paginado, quórum, expediente de personal, PDF/CSV, QR real y protección de directorios privados.
- **28 comprobaciones administrativas JSDOM** (14 existentes y 14 de revisiones): seis pestañas, búsqueda, popup, contraseña, modal de inscripción, foto, comprobantes, asiento aleatorio, filtros, paginación de servidor, vista previa de COM y reutilización de personal. No representan una inspección visual.
- **17 comprobaciones del cliente móvil compartido**, después de sincronizar los recursos. No se recompiló ni se volvió a firmar el APK anterior durante estas revisiones.
- **11 restricciones MySQL** comprobadas con la cuenta de ejecución, incluidas las nuevas solicitudes idempotentes e historial de edición, que sólo admiten inserción/lectura.
- **57 archivos PHP** y los tres scripts principales de interfaz sin errores de sintaxis. Auditoría operativa: **75 firmas verificadas** antes del respaldo final.
- Esquema actual: **40 tablas y 60 claves foráneas**. Migraciones aplicadas hasta 015. Se mantienen el origen y las identidades existentes.
- Muestra de PDF de asistencia por período: 747 accesos, 26 páginas; primera y última página renderizadas con Poppler e inspeccionadas. Se corrigió el total que quedaba aislado en una página vacía.

Informes actualizados: `test-report.json`, `http-report.json`, `admin-client-report.json`, `revision-client-report.json`, `client-report.json`, `privileges-report.json` y `recovery-new-report.json`, dentro del directorio privado `storage`.

Respaldo definitivo: `C:/Users/LAVP/.codex/backups/concilio/concilioid7-20261027-094753.sql` y `concilio-files-20261027-094753.zip`. SHA-256 del SQL: `F28526E645BF5DAFA177081D4D623062DFD128ED4CF152D57B459896FE76B219`. Restauración comprobada en `concilioid7_recovery_20261027154931` y carpeta aislada: **40 tablas, 1756 archivos privados con SHA-256 coincidente y 75 firmas de auditoría verificadas**.

La revisión visual de las pantallas sigue pendiente: la herramienta de control de Chrome se detuvo por no poder determinar la URL de manera fiable. También siguen pendientes cámara/USB físicos, SMTP real, carga del recinto y pruebas Android/iOS en dispositivos. Ver [REVISIONES-20261026.md](REVISIONES-20261026.md) para instrucciones y límites actuales.

## Cierre de observaciones — 27/10/2026

- **399 verificaciones PHP/MySQL**, incluidas firmas de auditoría. Se probó el registro completo con la cuenta real restringida de ejecución en base aislada: pago inicial, documentos y reintento sin duplicar. También se comprobaron la cortesía con tarifa reducida, retiro/sustitución de documentos, retiro de comprobantes, estado de una/dos validaciones, enteros en pagos, identificadores de invitados, PNG persistente y reparación de un PNG incompleto, restricciones de recibos, bloqueo masivo, colisiones del plano y recibo de una página con campos de longitud máxima.
- **42 comprobaciones HTTP**. Incluyen error que conserva formulario y valores, decodificación real del PNG para comprobar su contenido COM, y recibo descargable con MediaBox de 396 × 612 puntos.
- **43 comprobaciones administrativas JSDOM** (14 + 14 + 15). La nueva suite comprueba error sin navegación, QR modal, paginación, números enteros y cámara simulada con captura, vista previa, repetición, adjunto JPEG y liberación del dispositivo. No certifica una cámara física ni la apariencia de la pantalla.
- **17 comprobaciones del cliente móvil compartido**, **11 restricciones MySQL** y **64 archivos PHP** sin errores de sintaxis. Los recursos compartidos están sincronizados; el APK no se recompiló en esta revisión.
- Esquema hasta migración **016**: **40 tablas, 61 claves foráneas**. Los documentos tienen unicidad de tipo vigente y retirada lógica; las mesas conservan ancho, alto y forma.
- Recibos de pago y exención en media carta: una página por muestra, renderizados e inspeccionados. Las muestras quedan privadas en QA.

Respaldo final: `C:/Users/LAVP/.codex/backups/concilio/concilioid7-20261027-145759.sql` y `concilio-files-20261027-145759.zip`. SHA-256 del SQL: `BB3A9006B13AB06F2700793BF0FF492A4F412DACCCBBC9884731146A173824AC`.

Restauración comprobada en `concilioid7_recovery_20261027205934` y carpeta aislada: **40 tablas, 3439 archivos privados con SHA-256 coincidente y 120 firmas de auditoría verificadas**. Se incluyen los PNG persistentes de acreditación y archivos conservados para trazabilidad. El origen `concilioserver` no fue modificado.

La herramienta visual de Chrome volvió a detenerse por no poder determinar la URL con suficiente certeza. Permanecen pendientes la revisión visual del panel en navegador, cámaras y lectores físicos, SMTP, carga del recinto y dispositivos Android/iOS. Se conservan las incidencias heredadas ya identificadas; no se declara lista para producción una elección real.
