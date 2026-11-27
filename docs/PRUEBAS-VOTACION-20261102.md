# Conexión móvil y 25 inscripciones para pruebas — 02/11/2026

## Conexión y APK

La dirección Ethernet del equipo cambió por asignación de red: antes era 192.168.123.182 y ahora es **192.168.123.203**. Apache y MySQL estaban encendidos. La autorización de Apache para 192.168.123.0/24 continúa vigente. No se cambiaron direcciones de Windows, firewall ni configuración del router.

- Cliente web: `http://192.168.123.203/concilioapp/www/`.
- Descarga del APK actualizado: `http://192.168.123.203/concilioapp/descargas/SIREC7D-pruebas.apk`.
- APK privado de compilación: `C:/wamp64/www/concilioapp/artifacts/SIREC7D-pruebas.apk`.

El APK es la versión **1.1-pruebas**, código 2, mismo identificador de aplicación y firma debug. Se instala como actualización. Cuando falla la carga de la página principal, muestra un diálogo nativo para reintentar y cambiar el servidor. Acepta HTTPS o, en compilaciones debug, HTTP a una IP privada de red local. Rechaza credenciales en la URL, parámetros, fragmentos y rutas diferentes al cliente. Guarda la dirección elegida en las preferencias privadas de la app; las cookies siguen vinculadas al servidor de destino.

El script `concilioapp/build-debug.ps1` detecta la IP privada actual si sólo hay una. Con varias interfaces, exige `-ServerUrl`. Esto corrige el valor predeterminado de nuevas compilaciones; no asigna una IP fija al equipo.

## Lote creado

Se agregaron **25 ministros mexicanos activos**, seleccionados aleatoriamente, no finados, sin inscripción previa en la edición 2 y sin cuenta previa. Edición: **Concilio Ministerial 2026**. Inscripciones **452–476**; 25 cuentas personales activas, usuario COM, contraseña temporal diferente y cambio obligatorio al primer acceso.

Las 50 validaciones de Secretaría y Tesorería indican expresamente que son aprobaciones de prueba autorizadas por el usuario. Los expedientes muestran un aviso de prueba. Se mantuvo el costo configurado y no se inventaron depósitos, comprobantes, documentos ni asistencia. No se enviaron correos ni se abrieron rondas. No se modificaron las contraseñas de cuentas anteriores.

El período ordinario de registro ya había cerrado; el lote registra en auditoría la excepción autorizada y mantiene intactas las fechas y los interruptores de registro de la edición.

Archivo de accesos **fuera de la raíz web**: `C:/Users/LAVP/.codex/backups/concilio/accesos-prueba-concilio2026-20261102.csv`. Contiene las contraseñas temporales para su entrega individual por el responsable. No se publica por HTTP ni se incluye en la documentación pública.

La herramienta CLI `bin/register-voting-tests.php` exige superadministrador, una edición programada, destino privado y clave de lote. El lote `pruebas-votacion-20261102` es de una sola ejecución: repetirlo se rechaza. Usa transacción, consultas preparadas, QR, hashes de contraseña y auditoría. No cambia el flujo normal de inscripción.

## Identificación y voto único

1. Administración registra al miembro y verifica COM, fotografía y credencial al acreditarlo. La COM identifica al miembro, pero conocerla no autentica al votante.
2. Cada persona usa una cuenta individual vinculada de manera única a su registro de persona. Debe recibir su acceso de forma individual y cambiar la contraseña temporal; también existe el flujo de alta con correo verificado cuando esté habilitado y SMTP configurado.
3. Un operador registra la asistencia real mediante el QR del gafete. El QR contiene la clave de identificación; no inicia sesión ni autoriza votar.
4. Al abrir una ronda se congela el padrón: inscripción aprobada, México, grado autorizado, asistencia del día aplicable, cuenta activa, contraseña temporal ya cambiada y miembro activo. Las nuevas activaciones posteriores no alteran esa ronda.
5. Al votar, el servidor comprueba sesión, padrón, ronda abierta, selecciones y permisos. Una transacción y la restricción única `votos(ronda_id,votante_id)` impiden dos boletas de una misma cuenta por ronda. También hay unicidad de persona por cuenta y de inscripción por padrón de ronda. Un reintento con la misma clave recupera el comprobante existente; otra petición no crea otro voto.

**El límite es un voto por ronda.** Una segunda ronda o un desempate abre una nueva oportunidad de voto a los habilitados. Dos teléfonos con la misma cuenta no obtienen votos adicionales. Esto no demuestra por sí solo quién sostiene el teléfono: la entrega individual y la verificación presencial de identidad siguen siendo necesarias. La votación configurada es identificable con consulta restringida, no secreta.

Para estas 25 personas faltan el cambio individual de contraseña y su asistencia real antes de abrir una ronda. Sus credenciales temporales funcionan, pero no se habilitó un atajo para saltar esos requisitos.

## Verificaciones

- 25 accesos reales por HTTP en la dirección 192.168.123.203: inicio y cierre de sesión, rol personal, cambio obligatorio y rechazo del voto antes del cambio. Se conservaron las contraseñas temporales; no se emitieron votos.
- 583 verificaciones PHP/MySQL en base aislada: se agregaron casos de cuentas inactivas y contraseñas temporales excluidas del padrón, y de activaciones posteriores que no cambian la fotografía. Incluye concurrencia, reintentos y votos duplicados ya existentes; el total cuenta comprobaciones de auditoría.
- 20 comprobaciones del cliente móvil con JSDOM: incluye el formulario de cambio obligatorio y la conservación del formulario al fallar.
- 51 comprobaciones HTTP del panel/API en la dirección de red actual.
- 5 pruebas unitarias nativas de direcciones de servidor; Gradle compiló `testDebugUnitTest assembleDebug`. Firma v2 y manifiesto comprobados. La descarga y el cliente responden HTTP200 desde el equipo.
- Sin dispositivos conectados a ADB: el diálogo nativo y la instalación se deben confirmar en el teléfono. La respuesta HTTP desde este equipo no sustituye esa comprobación.

Respaldo anterior a los cambios: `C:/Users/LAVP/.codex/backups/concilio/`, sello **20261102-123520**, SQL SHA-256 `CA6D30DB00B598AF623D9ECCEF385BFAD35D8B86355051A3A2577A67270CCE8D`. Se preservó la base original concilioserver.

Respaldo posterior de base, configuración y archivos privados: sello **20261102-124207**, SQL SHA-256 `B539A78E3EDD92878CA81D00119B89E8319A046276B878B0E09F2E98A237A62D`. El CSV privado de contraseñas queda separado de los respaldos web. APK verificado: 4.513.482 bytes, SHA-256 `983BAF946E543D8A6FE9BC42063936975A45CCD287E7266EB4DB2D7EE8A0440B`.
