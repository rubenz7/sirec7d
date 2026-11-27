# Revisiones de SIREC 7D — 26 y 27 de octubre de 2026

> La revisión posterior [OBSERVACIONES-20261027.md](OBSERVACIONES-20261027.md) sustituye las indicaciones de esta página sobre QR, expedientes, documentos, recibos y paginación.

Este documento sustituye las indicaciones anteriores sobre permisos del plano, rangos, personal y formularios. El sistema instalado está en `C:/wamp64/www/concilio`, con base `concilioid7`. Se conserva `concilioserver` como origen; no se modificó esa base.

## Acceso y panel

Se corrigió el ancho del contenedor de acceso y se sustituyeron los dos títulos por el PNG proporcionado. Se conserva el archivo original; la presentación recorta mediante CSS la zona vacía y la anotación que incluye arriba. Se tomaron azul y dorado como acentos. Los iconos usan Font Awesome local, sin CDN.

El inicio de sesión redirige sin generar el mensaje «Cambios guardados». Los errores conservan el formulario y el control de mostrar contraseña. La sesión mantiene la duración de 12 horas configurada anteriormente. El dashboard elimina asistencia y las tres tarjetas de acceso repetidas.

La pantalla **Mesa conciliar** presenta asistencia esperada (conciliares aprobados), asistentes aprobados del día y mínimo de quórum. Excluye personal y registros cancelados. Consulta el servidor cada dos segundos mientras la página está visible. Los asistentes aparecen por hora de ingreso. El mínimo se define en Ajustes → Evento; el porcentaje se calcula respecto de ese mínimo, no del total inscrito:

| Porcentaje del mínimo | Indicador |
|---|---|
| Menos de 75% | Rojo |
| Desde 75% hasta menos de 100% | Amarillo |
| 100% o más | Verde |
| Mínimo sin configurar | Sin declaración de quórum |

No se cancela una edición por sí sola. El superadministrador puede cambiar Ordinario/Extraordinario con historial, o cancelar indicando motivo y crear una edición extraordinaria independiente desde Ajustes. La cancelación exige cerrar primero cualquier ronda abierta y conserva inscripciones, pagos y resultados. Cambiar el tipo de una edición no equivale a crear una nueva.

## Tipos de administración

| Tipo | Operación principal |
|---|---|
| Superadministrador | Todas las capacidades; ajustes y distribución del recinto |
| Administrador | Inscripción nacional, directorio, pagos, lectores y bloqueos |
| Secretaría | Inscripción nacional, directorio, revisión de secretaría y bloqueos |
| Tesorería | Inscripción nacional, pagos y revisión de tesorería |
| Sobreveedor | Inscripción de su distrito, obligatorio entre 1 y 17 |
| Mesa conciliar | Consulta de asistencia y quórum |
| Operador de lectores | Lectores expresamente autorizados |

El permiso de elecciones se asigna explícitamente. El alcance distrital se comprueba en el servidor. Los permisos de cuentas existentes se conservan mediante el perfil compatible cuando no se ha asignado un tipo. Un administrador puede tener capacidades adicionales; editar el recinto sigue reservado exclusivamente al superadministrador. La consulta nominal electoral requiere además su permiso específico y la opción de ajustes.

## Personal

Áreas y funciones es un catálogo con nombre, descripción y activación. Agregar personal exige un área activa y admite foto opcional. El listado muestra indicadores de foto y QR y ofrece edición, expediente y retiro del equipo. Retirar conserva historial; restaurar permite reincorporar.

El expediente de personal tiene clave `STAFF0001`, foto, área, gafete y consumos. No muestra COM, pagos, estado de validación, documentos de inscripción ni asientos. El QR contiene exclusivamente la clave STAFF; no es una contraseña ni permite votar. Una cuenta de operador requiere usuario y contraseña por separado.

Para otro evento, seleccionar **Reutilizar voluntario de otra edición** carga sus datos y conserva la misma persona, clave y QR. Se impide duplicarlo en la misma edición. Los gafetes de personal antiguos que contuvieran un token aleatorio deben reimprimirse con el QR de clave STAFF.

## Inscripciones y directorio

Inscripciones muestra primero el listado y filtros en una línea en escritorio; en pantallas pequeñas se acomodan para mantener usabilidad. **Nuevo conciliar** abre un modal con búsqueda Ajax por nombre o COM, datos y fotografía. Si falta foto, permite cargarla.

El registro con costo exige primer importe, referencia y comprobante JPEG/PNG/PDF de **menos de 4 MB**. Se admite fotografía del comprobante desde dispositivos compatibles con cámara. Solicitud y recomendación se cargan por separado. El primer pago queda pendiente de revisión; recibir un archivo no equivale a validarlo. Una cortesía autorizada o una edición gratuita no requieren pago inicial. La carga completa se registra en una transacción, y la clave de reintento impide duplicar la inscripción o el abono.

Miembros usa un modal de cuatro columnas en escritorio y menos columnas en móvil, con los datos agrupados por identidad, familia/contacto, ministerio, iglesia y demás antecedentes. El primer campo es COM de sólo lectura. La vista previa no reserva el consecutivo: la asignación definitiva ocurre dentro de la transacción al guardar.

La COM usa dos primeras vocales del apellido paterno, inicial del materno (X si falta), inicial del primer nombre, nacimiento AAMMDD y consecutivo de cuatro cifras. Ejemplo: `AUBG6005270250`. No se cambian claves existentes.

Se copiaron los consecutivos originales vinculados de `concilioserver` a miembro, persona e inscripción. El origen contiene repetidos y **19 valores fuera del rango de cuatro cifras**; se preservan como históricos, sin renumerar identidades. La secuencia para nuevas altas continúa desde el máximo válido, 7769, y rechaza superar 9999. El dato heredado no se declaró único porque el origen no cumple esa condición; la COM sí permanece única.

El directorio busca por Ajax con filtros combinados de nombre/COM, distrito y grado, con páginas de 25 consultadas al servidor. Los demás listados conservan paginación y ordenación administrativa.

## Mesas y sillas

La distribución original de 31 mesas se conserva y admite movimiento con posiciones persistentes. El superadministrador puede añadir mesas con número y posición, añadir sillas con número global y casilla, retirar elementos libres y restaurarlos. Retirar nunca borra el registro ni permite quitar una reserva activa. Para restaurar una mesa se restaura primero su estructura y luego las sillas deseadas.

La antigua función «Agregar o ajustar un asiento individual» creaba una fila de datos que podía quedar sin posición útil; por eso se veía en el listado y no en el plano. Se sustituyó por **Añadir silla**, que exige mesa activa, número y posición, comprueba colisiones y la integra al mapa.

Los rangos y colores se configuran en Ajustes → Recinto y asientos. Valores iniciales: ministros 1–300, diáconos 301–360 y obreros 361–400. No se permiten rangos solapados. Los lugares 401–430 del plano histórico quedan fuera de rango y no se ofrecen mientras no se incluyan en la configuración. Las reservas históricas se conservan aunque cambie la configuración; deben revisarse antes de la siguiente operación.

La inscripción abre el mapa para seleccionar asiento. Si no tiene lugar, ofrece asignación aleatoria entre lugares libres de su grado; reintentar conserva la asignación obtenida. El servidor comprueba edición, grado, bloqueos y unicidad bajo transacción. El personal no participa en reservas.

Administración y Secretaría pueden bloquear/desbloquear mediante doble clic; no pueden añadir, retirar o mover la distribución. El superadministrador puede además retirar la silla desde ese diálogo. El fondo admite PNG, JPEG o WebP desde Ajustes. La cuadrícula tiene 34 columnas y 54 filas: el editor se adapta a otro plano dentro de esa cuadrícula, no es un programa CAD de dibujo libre.

## Métodos y parámetros electorales

El nombre común se configura en Ajustes → Elecciones; por defecto es **Elección de Administradores AAAA**, tomado del año del evento. El cargo distingue cada elección. Cambiar el nombre actualiza borradores; no reescribe elecciones iniciadas ni fotografías históricas. La interfaz añade explicaciones junto a los campos y oculta parámetros que no corresponden al método.

| Parámetro | Significado |
|---|---|
| Mayoría | Una candidatura debe alcanzar el umbral aprobado. Una marca por boleta. Si no hay ganador se requiere otra ronda. |
| Pluralidad | Ordena por votos para cubrir los puestos de esa ronda. Un empate en el último puesto conserva electos firmes y abre desempate sólo entre empatados. |
| Ratificación | Una boleta Sí/No aprueba o rechaza. El acuerdo indicado es por planilla completa; también existe modalidad individual si se aprueba expresamente. No es un voto por candidato dentro de la planilla. |
| Base de mayoría | **Votos emitidos**, según lo acordado: incluye nulos y abstenciones explícitas, excluye a quien no votó. Otras bases existen como configuración que requiere aprobación documentada. |
| Mayoría absoluta | `floor(N / 2) + 1`. Con 101 votos emitidos se necesitan 51; con 100 se necesitan 51. |
| Votos para umbral fijo | Mínimo entero aprobado, por ejemplo 201. No representa porcentaje. No se utiliza en pluralidad. |
| Máximo de selecciones | Cantidad máxima de candidatos distintos en una boleta de pluralidad. Es independiente de los puestos a cubrir. |
| Puestos de la ronda | Cantidad de ganadores de pluralidad, por ejemplo 3 o 8. |
| Integrantes en rondas sucesivas | Total a renovar por mayoría, por ejemplo dos integrantes del CEG. Cada uno debe ganar su ronda; no declara automáticamente al segundo lugar. |
| Integrantes electos del proceso de origen | Limita candidatos a miembros ya electos en otra elección de la misma edición. Sirve para cargos internos del CEG. No crea candidaturas ni asigna cargos por sí solo. |
| Requisito de candidatura | Exige responsabilidad vigente de Sobreveedor o Ministro asociado. Son responsabilidades distintas del grado Ministro. Se registran en Cargos con auditoría; no se deducen del nombre o grado. |
| Acta o referencia de aprobación | Texto que identifica el acuerdo de las reglas y su procedencia. Se conserva en la fotografía de la ronda; no carga un archivo ni altera la fórmula. |
| Abstención explícita | Boleta sin candidatura mediante el botón Abstenerme. Cuenta como emitida en la base acordada. No equivale a ausencia de voto. |
| Voto nulo | Opción autorizada desde Ajustes; cuenta como emitido, sin votos para candidato. |
| Distrito que vota | Vacío para votación nacional, como se acordó para sobreveedores. No restringe automáticamente al distrito del cargo. |
| Asistencia | Ya no se elige fecha en el formulario: al abrir una ronda se fija el día local y su padrón. La ronda debe abrirse dentro de las fechas del evento. |
| Privacidad identificable | Conserva quién votó por quién. La consulta está restringida, auditada y disponible sólo al cierre cuando está autorizada en permisos y ajustes. No se anuncia como voto secreto. |
| Publicación | Los resultados se entregan al cerrar, por tiempo, participación completa o cierre del administrador. La proyección necesita autorización y token. |

Padrón, reglas, candidaturas y evidencia de requisitos se congelan al abrir la ronda. Cambiar después una inscripción o un ajuste no recalcula rondas anteriores. Los resultados de ratificación muestran a favor/en contra, nulos y abstenciones; no atribuyen ficticiamente votos individuales a cada integrante de la planilla.

## Reportes

Consulta por un día o por un período inclusivo, con PDF y CSV. Asistencia y comidas usan la fecha del acceso/servicio. En listados de inscripciones el período filtra la fecha de registro; en **Detalle de todos los pagos** filtra la fecha de cada movimiento. El resumen de pagos de inscritos suma sus pagos asociados, no sustituye un corte bancario del período.

Se comprobó una muestra de asistencia del 31 de julio al 1 de agosto de 2025: 747 accesos en 26 páginas, con fecha por fila. Se renderizaron y revisaron la primera y última página. La muestra queda en el directorio privado de QA, sin publicar datos personales.

## Organización de recursos

```
public/assets/images/logos/
public/assets/images/icons/
public/assets/images/backgrounds/
public/assets/images/design/
public/assets/vendor/fontawesome/
storage/uploads/fotografias/
storage/uploads/documentos/solicitudes/
storage/uploads/documentos/recomendaciones/
storage/uploads/comprobantes/
storage/uploads/identidad/logos/
storage/uploads/fondos/
storage/uploads/qr/
storage/uploads/archivo/
storage/uploads/otros/
```

Se organizaron 1740 archivos privados existentes verificando SHA-256, conservando sus referencias. Los archivos privados se sirven mediante autorización del controlador; no tienen URL pública directa. Los recursos gráficos planos antiguos se mantienen como compatibilidad para clientes previamente cargados; los recursos nuevos usan subcarpetas. Se incluye licencia de Font Awesome y versiones fijadas en `package-lock.json`.

## Actualización y verificación

La instalación existente ya recibió las migraciones 013–015 y la organización de recursos. Para otro despliegue: respaldar primero, ejecutar `php bin/migrate.php`, y, tras la importación histórica y preparación de directorio/plano, ejecutar una vez `php bin/complete-revisions.php`. Este último requiere acceso de lectura al origen `concilioserver`. No es necesario ejecutarlo en cada acceso ni en cada creación de edición. El instalador aplica el esquema completo para instalaciones nuevas.

Pruebas ejecutadas: suite PHP/MySQL aislada, HTTP real local, JSDOM sobre HTML real, cliente móvil compartido, privilegios de la cuenta MySQL y verificación HMAC. Consultar los JSON de `storage/` y la actualización de `VERIFICACION.md` para los resultados finales. Los respaldos SQL/ZIP permanecen fuera del directorio web y su restauración se prueba en destinos nuevos.

Pendiente: inspección visual de todas las pantallas en navegador real, cámara y lectores USB, carga de asistentes reales, entrega SMTP y dispositivos Android/iOS. La herramienta de control visual de Chrome se detuvo al no poder determinar su URL de forma fiable; no se sustituyó esa revisión por una afirmación de validación visual. El APK anterior no incorpora por sí solo estos cambios: el cliente web y fuentes móviles están sincronizados, y el paquete debe recompilarse para distribuirlos.

Siguen vigentes las incidencias heredadas documentadas en MIGRACION.md y CORRECCIONES.md: nueve archivos ausentes en el origen y una diferencia posterior en `conciliares.idConciliar=1204`, campo asiento. No se sobrescribió esa diferencia. La plataforma permanece para revisión local; estas pruebas no certifican una operación electoral de producción.
