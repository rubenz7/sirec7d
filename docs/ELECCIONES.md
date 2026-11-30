# Elecciones: guía de operación

## Preparación

En Ajustes, el superadministrador configura los grados con derecho a voto, el quórum y el tratamiento de quienes no votan. Los ministros mexicanos pueden votar; diáconos y obreros mexicanos sólo cuando se habilitan. Los invitados no votan. Una sanción individual impide votar y debe tener un motivo. El padrón de cada ronda se obtiene de las inscripciones aprobadas y de la asistencia del día; abrir una ronda conserva una fotografía de los datos y reglas usados.

Antes de comenzar, compruebe que las personas habilitadas pueden entrar a su cuenta, que la asistencia y el quórum están correctos y que la asamblea aprobó las reglas. Una cuenta pendiente de activación puede estar en el padrón, pero necesita acceso activo para votar. Los cambios posteriores de asistencia, permisos o datos no modifican una ronda ya abierta.

## Bases y umbrales

La **base** es el número N usado para calcular el umbral. Por ejemplo, con 100 personas habilitadas, 80 boletas emitidas, de ellas 70 válidas, 6 nulas y 4 abstenciones explícitas:

| Base elegida | N | Mayoría absoluta |
| --- | ---: | ---: |
| Padrón habilitado | 100 | 51 |
| Votos emitidos | 80 | 41 |
| Votos válidos | 70 | 36 |

Si se configura incluir a quienes no votaron en la base de emitidos, en este ejemplo N pasa a 100. La opción de reportarlos como abstenciones sin incluirlos conserva N=80. No votar y emitir una abstención siguen siendo eventos distintos. Las reglas de cada ronda congelan esta configuración.

La mayoría absoluta se calcula como `⌊N/2⌋ + 1`. Para dos tercios, tres cuartos o un porcentaje personalizado se redondea hacia arriba el mínimo necesario para alcanzar el porcentaje: con N=80, dos tercios requieren 54 votos y 75 % requiere 60. El umbral fijo requiere el número de votos indicado. En pluralidad se ordenan las candidaturas por votos y se elige el número de puestos configurado; un empate en el límite requiere una ronda adicional, no un desempate alfabético.

## Candidaturas y rondas

Una elección de administradores permite registrar candidaturas; una elección general permite, según su configuración, opciones Sí/No o A favor/En contra. No hay opción de escribir otro candidato. Las reglas deben guardarse y aprobarse antes de iniciar.

**Integrantes a elegir en rondas sucesivas** sirve para elegir por mayoría más de una persona, una por ronda. Por ejemplo, para renovar dos integrantes del CEG se configura 2: tras elegir al primero, se inicia otra ronda para el puesto pendiente; el segundo lugar no resulta electo automáticamente. Si no se alcanza el umbral o hay empate, se abre la siguiente ronda con las candidaturas que correspondan según el acuerdo de la asamblea.

**Integrantes electos del proceso** limita las candidaturas a quienes ya ganaron una elección anterior de la misma edición. Por ejemplo, tras elegir dos integrantes del CEG, se puede usar esa elección como origen para elegir entre ellos al presidente. Esto no asigna automáticamente cargos a otros integrantes.

En **Iniciar elección / siguiente ronda** el administrador selecciona expresamente las candidaturas participantes y abre la ronda. Verifique la selección, la asistencia y las reglas antes de confirmarla: la fotografía de la ronda no se actualiza por cambios posteriores. El sistema conserva los resultados y no decide arbitrariamente un empate.

La **referencia de aprobación** es opcional y permite identificar el acuerdo que autorizó las reglas, por ejemplo «Acta del 15 de noviembre, punto 4». Es texto de referencia: no adjunta una minuta ni cambia el cálculo. Se conserva junto a las reglas de la ronda.

## Proyección y consulta

La pantalla de administración controla la presentación de candidatos, participación y resultados. La pantalla de conciliares muestra lo que se proyecta y no revela quién anuló su voto. Los resultados se publican desde administración; la consulta nominal es diferente de la pantalla pública.

Para consultar quién votó por quién, la ronda debe estar cerrada, ser identificable y tener autorizada esa consulta al abrirse; además, la opción debe continuar habilitada en Ajustes y la cuenta necesita los permisos electorales y de consulta nominal. Cada consulta se audita. Una ronda sin vínculo nominal consultable no es una garantía de anonimato criptográfico.

La **fotografía** de una ronda es el conjunto conservado de padrón, reglas y candidaturas de ese momento, no necesariamente una imagen. Permite comprobar con qué información se tomó una decisión, aunque después se editen datos actuales. La **huella de auditoría** ayuda a detectar cambios en la cadena de registros y a reconstruir acciones; no impide por sí sola que alguien con control del servidor y sus claves manipule datos.

## Archivo y minutas

El archivo conserva la elección, sus boletas y su trazabilidad; no equivale a borrarla físicamente. Para una elección cerrada, la autorización conjunta solicita los usuarios y contraseñas de dos administradores nacionales distintos con permiso electoral. También existe el procedimiento de dos sesiones distintas. Cada autorización y el motivo quedan registrados.

En Reportes se puede cargar una minuta por fecha de la edición. Para retirarla y poder cargar otra se necesitan dos administradores nacionales distintos con permiso de registros y sus contraseñas. El archivo retirado se conserva para trazabilidad. Las cuentas administrativas pueden pertenecer a personal externo: no necesitan estar vinculadas a un miembro ni tener COM. El sistema avisa si no hay suficientes cuentas elegibles. No comparta contraseñas por chat.
