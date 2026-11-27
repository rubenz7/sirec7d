# Reglas electorales y operación

Decisiones confirmadas por el responsable durante la implementación:

1. Mayoría sobre **votos emitidos**. El sistema cuenta en esa base los votos de candidatura/Sí/No, los votos nulos y las abstenciones explícitamente emitidas. Quien no vota se muestra por separado y no forma parte de esa base.
2. Mayoría absoluta: `floor(N / 2) + 1`, incluyendo N impar. La configuración permite un número fijo de votos aprobado y documentado.
3. CEG: tres integrantes en total; cada dos años se renuevan dos. Se eligen sucesivamente y se pueden crear procesos internos limitados a integrantes previamente electos. El cargo de quien continúa no se reasigna automáticamente.
4. Pluralidad: puestos y máximo de candidatos marcables configurables. Si hay empate en el último puesto, se conservan los electos firmes y se abre una ronda sólo entre empatados por los puestos pendientes.
5. Todos los votantes habilitados a nivel nacional votan por cada sobreveedor. No se aplica filtro distrital por defecto. «Habilitados» mantiene la restricción inicial a ministros mexicanos con asistencia y, cuando se activa, diáconos mexicanos.
6. Ratificación por **planilla**, Sí/No, con abstención y voto nulo sólo si están habilitados. Umbral por defecto de mayoría absoluta de emitidos, modificable por aprobación documentada.
7. Voto **identificable**, con consulta nominal restringida. No se anuncia como voto secreto.

Los cambios se documentan mediante referencia al acta. La aprobación de reglas exige completar base, privacidad, asistencia de referencia, puestos, selecciones y umbral. No se abre una ronda en borrador sin esta aprobación.

## Padrón

Inscripción aprobada en la edición, tipo conciliar, nacionalidad mexicana y grado permitido, con asistencia en la fecha seleccionada. Se fotografía COM, nombre, grado, país, distrito, inscripción y cuenta. Los inscritos tienen cuenta pendiente reservada aunque no hayan completado su activación: no se excluyen silenciosamente del total esperado por no tener acceso activado. Para emitir necesitan una cuenta activa y contraseña actualizada. Conviene resolver accesos antes de abrir la ronda.

Los cambios posteriores de persona, asistencia, país, grado, ajustes o candidatos no alteran la ronda abierta. La fecha y hora de cierre son del servidor. El padrón no se incrementa durante una ronda si llegan nuevas personas; una ronda nueva genera otra fotografía.

## Procedimiento

1. El superadministrador crea una edición y habilita el permiso `elections` en cuentas nacionales autorizadas. El permiso adicional `vote_identity` autoriza la consulta nominal.
2. En Cargos, crear/editar las responsabilidades necesarias. Se incluyen 23 cargos iniciales; los títulos se pueden modificar por edición/proceso.
3. Crear el proceso desde Elecciones y agregar candidaturas de personas inscritas y aprobadas. La fotografía se carga en Miembros; la reseña en la candidatura.
4. Completar y aprobar las reglas. Para el CEG indicar dos integrantes en rondas sucesivas. Para CA configurar procesos separados de 3 sobreveedores y 8 ministros asociados, con el requisito de calidad ministerial correspondiente. La calidad y su evidencia se registran en Miembros; no se presume por un nombre de cargo.
5. Antes de abrir la primera ronda, la proyección autorizada permite presentar candidaturas sin recibir votos. Seleccionar candidaturas e INICIAR ELECCIÓN habilita la nueva ronda en el portal y la app en aproximadamente 2 segundos.
6. Abrir Proyección pública y la página de Participación en pantallas separadas. La proyección requiere activación y su enlace con token. Permite presentar una candidatura individual con foto/reseña y volver al conjunto. Participación requiere sesión electoral; muestra rojo/verde y no publica la selección individual.
7. Cada votante confirma una sola boleta. Los reintentos con la misma clave son seguros; una confirmación del servidor acredita recepción. Los resultados permanecen ocultos hasta cierre por todos los habilitados, vencimiento de tiempo o administrador autorizado.
8. Si no hay mayoría, iniciar el desempate/siguiente ronda según resultados. En mayoría se consideran las siguientes dos candidaturas; un empate en la frontera incluye a los empatados y no se elimina arbitrariamente. Después de elegir al primer integrante CEG, la siguiente ronda excluye al ya electo. Las fotos/nombres de integrantes electos se conservan entre rondas.
9. Para cargos internos, seleccionar el proceso de origen. El servidor rechaza candidaturas que no hayan resultado electas allí. No se asigna el tesorero por menor votación automáticamente: la aclaración confirmó renovación de dos integrantes y asignación de dos cargos; el integrante cuyo período continúa requiere que el responsable documente su cargo vigente.
10. La consulta nominal sólo funciona después de cerrar, en rondas identificables, cuando estaba autorizada al abrir y continúa autorizada en ajustes, y con permiso electoral + nominal. Cada consulta queda auditada y se puede imprimir.

## Archivo y privacidad

Una elección no se borra físicamente. Un administrador electoral solicita archivo con su contraseña y motivo; otro administrador distinto inicia su propia sesión y lo autoriza con su contraseña. No se acepta autoaprobación ni archivo durante una ronda abierta. Se conserva la elección, boletas, participantes, resultados y ambas autorizaciones; se retira la proyección.

Existe una opción técnica de no vincular boleta a cuenta para futuras reglas, pero no es un protocolo criptográfico de voto secreto: servidor, horarios y registros pueden permitir correlación. La modalidad autorizada en este proyecto es identificable. Para privacidad criptográfica real se necesita otro diseño revisado por especialistas.
