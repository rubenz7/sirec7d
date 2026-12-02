# Análisis preliminar de iglesia.mdb

La fuente estaba abierta o bloqueada durante la primera copia. Posteriormente se obtuvo una segunda copia y se comprobó que su huella SHA-256 coincidía con la del archivo original. Los conteos principales coinciden con la inspección preliminar; la comparación detallada debe repetirse sobre la copia verificada antes de migrar.

## Inventario relevante

La copia contiene 2,841 pastores, 964 iglesias, 167 registros de experiencia pastoral, 17 distritos, 170 sectores, cuatro categorías y 12 estatus. Hay 804 nombramientos de diácono, 614 de ministro, uno de obrero y 231 de pastor. Los recuentos no implican que todas las claves estén vinculadas correctamente.

Con comparación preliminar de COM sin distinguir mayúsculas y quitando espacios extremos: 1,541 claves coinciden con el directorio local, 1,299 están sólo en Access y 54 sólo en SIREC. Hay un pastor sin clave, 14 valores de consecutivo repetidos y dos direcciones de correo repetidas. No se ha comprobado si las coincidencias de COM representan realmente a la misma persona.

Las categorías de Access son MIN., DIAC., O.I. y MISIONERO. Sus estatus incluyen «Encargado», que debe contrastarse con el catálogo actual. La experiencia pastoral guarda el nombre de la congregación, no un identificador verificable de iglesia: su vinculación necesita coincidencias inequívocas y revisión de los casos ambiguos.

## Diseño previsto

Mantener un núcleo único de identidad, COM y cuentas, con módulos separados de directorio ministerial, iglesias, asignaciones pastorales, eventos y elecciones. Usar permisos por capacidad y distrito y registrar acciones sensibles. Mantener por edición las fotografías electorales históricas; no actualizarlas al corregir el directorio actual.

Una importación debe registrar procedencia, generar un informe de conflictos, conservar un respaldo probado y ejecutarse primero en una base aislada. Las modificaciones de datos personales, grados, distritos y autorizaciones de votación exigen pruebas de regresión y verificación humana de conflictos. No se ha aplicado ninguna fusión.

## Decisiones confirmadas

Se utilizarán los 17 distritos de Access. Para datos coincidentes, prevalecen los valores no vacíos de Access; si están vacíos se conserva el dato de SIREC y se registran cambios y procedencia. Los consecutivos duplicados y el pastor sin COM quedan pendientes de revisión. Los correos duplicados se conservan para contacto y no sirven por sí solos para autenticar. Los 1,299 pastores sólo en Access se importarán como miembros, sin activar cuentas. Las congregaciones sin identificación inequívoca permanecen sin vínculo, conservando el texto original. Las credenciales incluirán nombre, COM, grado, foto y dos años de vigencia desde la entrega.

Al repetir el diagnóstico sobre la copia verificada, 1,451 COM coincidentes presentan distrito diferente y 29 pastores tienen un valor de distrito fuera del intervalo 1–17; estos últimos requieren tratamiento de excepción. Los datos actuales ya pasaron de 17 a 7 distritos anteriormente: no se puede invertir esa transformación de forma inequívoca para personas sin correspondencia en Access. Las fotografías electorales de rondas anteriores no se modifican.

El responsable indicó conservar el distrito de SIREC si existe cuando el valor de Access no es válido y conservarlo con marca de revisión para los 54 miembros sin correspondencia inequívoca. El archivo `borrador-directorio-pastoral.sql` es un diseño incompleto de tablas y no es una migración aplicable: faltan campos jurídicos, documentos, catálogos de estatus, nombramientos, relaciones y la integración de la aplicación. Se probó únicamente su sintaxis sobre una base MariaDB aislada.

La implementación posterior está en la migración 029 y en la [guía del directorio pastoral](DIRECTORIO-PASTORAL.md). La fusión de ensayo y la fusión local se completaron. Quedaron pendientes de revisión 57 coincidencias de COM con nombre diferente, cuatro claves sin nombre y un registro sin COM. Se incorporaron 963 iglesias con número y quedó pendiente una sin identificador. Las incidencias se consultan dentro de la plataforma.
