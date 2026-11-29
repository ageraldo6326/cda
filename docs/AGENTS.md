# Control de Asistencia

Instrucciones de trabajo para el proyecto `control-de-asistencia`. Ubicar este archivo en la raíz del repositorio.

## Stack y convenciones

- Objetivo de despliegue acordado hasta ahora: Laravel 12, PHP 8.2, MySQL y Apache. El proyecto se inició con un starter kit. Antes de implementar, revisar `composer.json`, `composer.lock` y la versión de PHP del entorno. Si el starter kit exige otra versión, documentar la incompatibilidad y confirmar el stack definitivo antes de cambiar los requisitos.
- Usar Blade y Livewire para una interfaz reactiva, en español y pensada primero para móvil. Adaptar las referencias de Stitch a componentes reutilizables y respetar las reglas de negocio de este proyecto.
- Seguir las convenciones de Laravel. Mantener el código legible, usar las relaciones de Eloquent y aprovechar el código del starter kit cuando sea compatible con el alcance.
- Adaptar la autenticación existente al inicio de sesión por nombre de usuario y contraseña. Usar los mecanismos de autenticación, hash de contraseñas y autorización de Laravel. Mantener tres roles fijos en el código y evitar paquetes adicionales de usuarios o permisos.
- Validar en el servidor los datos, el rol, el estado de la cuenta y el acceso al registro, incluso en las acciones de Livewire. En operaciones que afectan la capacidad, validar y guardar dentro de la misma transacción para evitar sobrecupos concurrentes.

## Reglas del dominio

- Cada miembro pertenece a un grupo y tiene un rango militar. Un grupo puede ocupar varias villas. Una villa admite hasta cuatro miembros simultáneos, incluso de grupos distintos. El operador asigna una plaza en la villa. La cama física se decide al llegar.
- La estancia representa la visita de un miembro. Su asignación identifica la villa durante un período. Conservar el historial de asignaciones, incluidas las reversiones. Guardar en la estancia el grupo con el que se registró la visita para conservar los reportes históricos.
- Para reservar, solicitar fecha de llegada y fecha prevista de salida. La hora de llegada es opcional. Validar la capacidad durante todo el período y distinguir las plazas comprometidas de las efectivamente ocupadas.
- Registrar el check-in y el check-out por miembro. Un representante puede tramitar varias salidas y cada salida debe quedar registrada individualmente. Mostrar los miembros que siguen alojados. El operador marca manualmente «No se presentó» y esa acción libera la plaza. Una llegada se puede reprogramar con una nueva validación de disponibilidad.
- Notificar al encargado militar las llegadas programadas. Él verifica al miembro en su listado y lo remite al agente civil. Definir en el SDD-05 el canal de notificación y cómo se refleja la verificación en el sistema.
- Distinguir una solicitud de traslado de un traslado sin autorización que ya ocurrió. En este último caso, el operador registra la ubicación física y la incidencia queda visible para ambos roles internos. El superadministrador resuelve los casos y puede añadir una nota, registrar una decisión sobre una sanción o revertir el traslado. Conservar el historial de decisiones.
- Los reportes internos deben permitir consultar por grupo o villa y por período quiénes estuvieron alojados, quiénes están alojados, quiénes tienen llegada programada y quiénes no se presentaron. En la vista por villa, mostrar el grupo de cada persona.

## Roles

| Rol | Responsabilidad |
|---|---|
| Operador | Registra y consulta la operación, incluidas las incidencias de traslado. |
| Superadministrador | Aprueba o rechaza solicitudes de traslado y resuelve las incidencias. |
| Miembro | Consulta sus propias asignaciones en «Mis estancias», filtrando por fecha o rango. Ve la villa, la fecha de llegada, la hora si está registrada y la fecha prevista de salida. |

El acceso digital del miembro es opcional. La cuenta se vincula a su ficha mediante una relación uno a uno opcional. La ficha permite habilitar o deshabilitar el acceso. Al deshabilitarlo, bloquear también las sesiones abiertas y conservar la ficha y el historial. El personal crea las cuentas de miembros.

## Orden de los SDD

| SDD | Módulo | Dependencias |
|---|---|---|
| 01 | Usuarios y permisos | `users` y autenticación del proyecto. |
| 02 | Grupos y miembros | `groups` y `members`. `members.user_id` es opcional y único, y referencia `users`. |
| 03 | Maestro de villas | `villas`. Puede avanzar en paralelo con el SDD-02. |
| 04 | Reservas y disponibilidad | `stays` depende de miembros y grupos. `stay_villa_assignments` relaciona estancias y villas. |
| 05 | Llegadas y salidas | Utiliza las estancias y asignaciones del SDD-04. |
| 06 | Traslados e incidencias | `villa_transfers` referencia la estancia, las villas y las cuentas del personal que intervino. |
| 07 | Consultas y reportes | Lee los registros de los módulos anteriores y habilita «Mis estancias». |

## Cómo redactar e implementar cada SDD

- Incluir objetivo, alcance, dependencias, esquema de datos, permisos, pantallas, reglas de negocio y criterios de aceptación comprobables.
- Marcar como pendientes las decisiones de negocio que aún requieran definición. Usar ejemplos con datos ficticios para los flujos y las pruebas.
- Crear migraciones con claves foráneas en orden de dependencia. Proteger el historial al cambiar datos del catálogo o desactivar accesos.
- Implementar y verificar cada módulo con sus flujos normales y sus casos límite relevantes antes de usarlo como dependencia. Comprobar especialmente los accesos por rol, las reservas concurrentes, las salidas parciales y los traslados reversibles.
