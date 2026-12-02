# Directorio pastoral

En el menú **Directorio pastoral** se administran iglesias y misiones, documentos PDF, grados e incidencias de la importación. **Miembros → Ver** permite consultar los folios y el historial pastoral, actualizar los datos pastorales e imprimir la credencial a partir de la fecha de entrega. La vigencia se calcula a dos años.

Las iglesias y los grados personalizados se archivan para conservar sus referencias. Los cuatro grados de las reglas electorales mantienen una clave estable, aunque su nombre y abreviatura se puedan editar. Los grados nuevos no conceden derecho a votar de forma automática.

El importador conserva los ID de los miembros existentes y deja sin vincular los casos sin identidad clara. Los cambios de distrito se aplican al directorio. Las inscripciones y los padrones de rondas conservan sus datos históricos. Las cuentas distritales activas anteriores requieren revisión en **Cuentas y permisos** antes de reactivarlas y asignarles su nuevo distrito. Las cuentas nacionales conservan su alcance.

Los datos de Access y las fotografías exportadas son privados. El código de migración y el esquema se versionan sin incorporar esas fuentes. Para ensayar una importación, aplica la migración 029 a una copia de `concilioid7` y ejecuta `php bin/fusionar-access.php --base=concilioid7_test_NUMERO --archivo=EXPORTACION.json --fotos=CARPETA_PRIVADA`. Con `--aplicar` se confirma la transacción y se guardan las fotos recuperadas. Una base que ya recibió la importación no admite repetirla. Verifica el respaldo y procesa el cambio fuera del horario de operación.
