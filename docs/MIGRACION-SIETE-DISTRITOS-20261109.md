# Migración a siete distritos

La equivalencia aprobada para los distritos anteriores es: 1 y 2 → 1; 6 y 7 → 2; 3, 4 y 5 → 3; 8, 11, 14 y 17 → 4; 9 y 10 → 5; 12 y 13 → 6; 15 y 16 → 7. El antiguo distrito 10 corresponde al nuevo 5.

El procedimiento `bin/migrate-seven-districts.php` exige que no haya rondas abiertas, bloquea las elecciones durante la transacción y rechaza una segunda aplicación. Migra personas, inscripciones y cuentas, y las reglas configuradas de elecciones con distrito. El evento de auditoría `districts.seven_migration` contiene los identificadores y valores anteriores. Las fotografías de inscripciones, auditoría previa y reglas y padrones congelados de rondas no se reescriben.

Los códigos históricos 98 y 99 designaban invitados extranjeros. Se clasificaron como invitados, con distrito sin asignar y país `ZZ` («País por confirmar»), sin suponer su procedencia. La página Invitados muestra los registros sin inscripción en la edición actual y permite consultar el historial vinculado. El país real debe verificarse antes de usar esos registros operativamente; el catálogo actual no permite editar estos invitados históricos sin inscripción desde esa lista.

La copia previa a la aplicación está en `C:/Users/LAVP/.codex/backups/concilio/distritos-20261109/antes-aplicacion-final.sql`. Contiene información personal y debe mantenerse protegida. Antes de una restauración hay que detener las escrituras, proteger una copia del estado actual y verificar la restauración en otra base; una restauración completa reemplaza los cambios posteriores.

Los importes financieros siguen almacenados como enteros en centavos y se presentan en pesos con dos decimales para evitar redondeos binarios.
