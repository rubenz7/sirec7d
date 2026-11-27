# Arquitectura

Monolito modular con una API del mismo origen. Facilita la operación en WAMP sin mantener servidores Node o servicios distribuidos. El cliente web y los contenedores móviles consumen exactamente los mismos servicios PHP.

```mermaid
flowchart LR
  A[Panel y portal PHP] --> C[Controller + Auth + CSRF]
  B[Cliente móvil / Android / iOS] --> C
  Q[Lectores QR] --> C
  P[Proyección pública con token] --> E[Elections]
  C --> R[Registry]
  C --> S[Events]
  C --> E
  R --> D[(MySQL InnoDB)]
  E --> D
  S --> D
  D --> H[Auditoría HMAC]
  D --> M[Cola SMTP]
```

`public/index.php` es el punto de entrada. `Controller` valida acciones y conduce a servicios; `View` presenta HTML con escape y consume consultas con nombre de `ReadModel`, sin SQL de negocio en la presentación; `Auth` resuelve autenticación y permisos; `Registry`, `Events` y `Elections` contienen reglas compartidas; `Kernel` concentra PDO, transacciones y auditoría. `Upload` valida y guarda archivos fuera del directorio público. Los scripts de instalación/migración y pruebas sólo se ejecutan por CLI.

## Entidades

| Entidad | Responsabilidad |
|---|---|
| persons | Identidad y contacto, país, fotografía |
| members | COM única, grado y pertenencia al directorio |
| accounts | Acceso, hash de contraseña, rol, capacidades y alcance |
| editions | Identidad/configuración/fechas/costo del encuentro |
| registrations | Participación por persona y edición; fotografía de datos, tipo conciliar/staff |
| payments / registration_documents / registration_reviews | Evidencia, revisión y validación separada de secretaría y tesorería |
| seats / seat_assignments | Lugares configurables y asignaciones únicas en la misma edición |
| attendance / meal_services / meal_claims | Asistencia por día y consumo por servicio/público/horario |
| positions / member_qualifications | Cargos y calidad ministerial documentada |
| elections / candidates / rounds | Proceso, candidaturas y rondas con reglas/candidatos congelados |
| round_voters | Padrón y estado de participación congelados por ronda |
| ballots / vote_receipts | Boletas y control de reintentos/voto único |
| election_awards | Integrantes electos por cada ronda del proceso |
| archive_approvals / audit_log | Doble autorización e historial sensible |
| legacy_imports / legacy_records / legacy_links | Archivo íntegro sin contraseñas y correspondencias verificables |

No hay columnas `pago1/pago2/pago3` ni `dia1…dia7` en el modelo nuevo. Se conservan arbitrariamente muchas ediciones y tantos días/pagos como se configuren. Desde las observaciones del 27/10/2026, el QR contiene la COM, clave STAFF o clave temporal del invitado y usa un PNG persistente. No contiene contraseña ni autorización electoral. Los lectores aceptan también tokens históricos para compatibilidad; ver OBSERVACIONES-20261027.md.

## Integridad y seguridad

- Consultas preparadas nativas; importes enteros en centavos; claves únicas y foráneas; comprobaciones de edición en servidor.
- Todas las tablas son explícitamente InnoDB. El arranque rechaza una instalación con tablas MyISAM. La máquina tenía MyISAM por defecto: se convirtió únicamente la base nueva y se restauraron sus claves foráneas, sin cambiar la configuración global de MySQL.
- Inscripciones serializadas por edición para cupos/duplicados. Asientos bloqueados y con restricción única. Pagos serializados por inscripción y clave idempotente. Escaneos diarios/servicios únicos.
- Apertura de ronda serializada por elección. Emisión/cierre serializados por ronda con `FOR UPDATE`; boleta, comprobante, participación y eventual cierre se confirman en una sola transacción. Un reintento con la misma clave/contenido recibe el mismo comprobante; otra clave o contenido para la misma persona se rechaza.
- Sesión con regeneración al acceder/cambiar contraseña, versión revocable por cuenta, cookie HttpOnly/SameSite Strict y caducidad de 30 minutos de inactividad. Cambios administrativos de cuenta y restablecimientos revocan sesiones anteriores. CSRF en todos los POST, incluyendo acceso. Cinco errores bloquean 15 minutos la combinación cuenta/IP. Se deben añadir controles de perímetro contra ataques distribuidos.
- Archivos aleatorios fuera de `public`, límites MIME/tamaño/píxeles, reescritura de imágenes, descarga autenticada y alcance por distrito. Los logos autorizados y las fotos de candidaturas publicadas son las excepciones de acceso público.
- SMTP cifrado con libsodium y clave local. Sin secretos en configuración de ejemplo. Usuario MySQL de ejecución sin DDL; auditoría permite SELECT/INSERT y cabecera SELECT/UPDATE.
- La bitácora conserva los bytes originales del JSON firmado para evitar que la normalización de JSON de MySQL cambie las firmas verificables. `bin/verify-audit.php` verifica cada registro y la cabecera.

La bitácora detecta alteraciones frente a una clave conservada; alguien con acceso simultáneo a la base y a la clave de aplicación puede reconstruirla. Exportar periódicamente su cabecera a un repositorio externo con retención inmutable y separar acceso operativo, base de datos y respaldos. No existe garantía absoluta frente a compromiso del servidor.

## Rendimiento y operación

Actualizaciones electorales cada 2 segundos y lista de procesos cada 4 segundos. Son consultas de lectura sin caché de datos privados. No hay colas de votos sin conexión. Los servicios de correo y cierre programado se ejecutan por CLI. Para un evento real debe medirse la capacidad con la cantidad prevista de teléfonos y la red del recinto; las pruebas realizadas no sustituyen una prueba de carga del evento completo.
