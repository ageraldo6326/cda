# SDD-04 · Reservas, check-in y check-out

**Proyecto:** Control de Asistencia  
**Dependencias:** SDD-01 (acceso interno), SDD-02 (miembros y grupos) y SDD-03 (villas y habitaciones).  
**Ubicación propuesta:** `doc/SDD-04-reservas-check-in-check-out.md`

## Solicitudes de hospedaje

Una solicitud registra **un alojamiento, cantidad requerida, fechas previstas, cupos por grupo y evento opcional**. La demanda se registra aunque todavía no se conozcan los nombres. Agregar personal por etapas, reutilizando la búsqueda por grupo, nombre o cédula y el modal de alta de miembro. Distinguir personas registradas, con plaza y pendientes de asignación.

| Entidad | Contrato |
|---|---|
| `lodging_requests` | `id`, `lodging_id`, cantidad requerida positiva, fechas previstas y referencia opcional al evento. |
| `lodging_request_group_quotas` | Solicitud, grupo y cantidad requerida entera positiva. Una fila única por solicitud y grupo. |
| `lodging_request_participants` | Solicitud y miembro, con combinación única. En solicitudes desglosadas, referencia al cupo del grupo con el que participa. Puede existir sin plaza. Registrar aquí la fecha, hora y operador de la inasistencia para participantes de una solicitud. |
| `stays` | Agregar vínculo opcional y único al participante. Conservar las reservas individuales y los registros previos. |
| `stay_villa_assignments` | Unidad e intervalo por estancia. La unidad debe pertenecer al alojamiento de la solicitud. |

### Cupos por grupo

En una solicitud nueva, agregar una fila por grupo con su cantidad requerida. Mostrar el total calculado como suma de los cupos. Si se conserva el total en la cabecera, actualizarlo en la misma transacción y evitar que se edite por separado. Mantener las solicitudes anteriores sin desglose con su total original y mostrar «Sin desglose por grupo» hasta que el operador las clasifique. Evitar asignar grupos históricos por inferencia.

Al registrar a una persona, seleccionar el grupo de la solicitud cuyo cupo cubre. La búsqueda puede sugerir el grupo de la ficha. Un cambio posterior en esa ficha conserva la pertenencia registrada en la solicitud. Validar que el cupo pertenezca a la misma solicitud. Tratar la cantidad solicitada como meta de personal: si se registra más personal, mostrar el excedente. La capacidad de camas se valida de forma independiente y sigue siendo un límite.

Aplicar valores comunes a varias personas y permitir editar unidad, fechas y horas por persona. Una plaza queda comprometida al guardar un intervalo válido en una unidad. Validar en la misma transacción el cupo, los solapamientos y la pertenencia al alojamiento. Un conflicto deja el lote sin cambios y conserva el formulario. La importación desde Excel queda para una fase posterior.

**Entrega del agente 2.** Es dueño del esquema de solicitudes, participantes y estancias. Entregar al agente 3 la consulta por solicitud con participantes, unidad, estado, fechas previstas y eventos reales, y las operaciones de check-in, check-out e inasistencia del módulo. Verificar creación sin evento, registro sin plaza, asignación a varias unidades, rechazo de unidad de otro alojamiento y conservación de reservas existentes.

## 1. Crear una reserva

Usar una sola pantalla en Blade y Livewire, pensada primero para móvil. Tomar como referencia las pantallas de reserva y agenda de `diseno/`.

1. **Buscar por grupo o miembro.** Desde un grupo, mostrar sus integrantes y permitir seleccionar uno, varios o todos. Desde la búsqueda individual, buscar por nombre o cédula y mostrar rango, nombre, cédula, teléfono y grupo. Si falta el miembro, reutilizar el modal del SDD-02 y seleccionarlo al guardar, conservando lo escrito.
2. **Aplicar datos comunes.** Elegir una villa o habitación y un período inicial para los seleccionados. Mostrar una fila por persona con su unidad, fecha de ingreso y fecha prevista de salida obligatorias, y horas previstas de entrada y salida opcionales. Permitir ajustar cualquier fila sin afectar las demás. Si hace falta repartir al grupo, permitir cambiar la unidad por persona.
3. **Revisar y guardar.** Recalcular la disponibilidad al cambiar personas, unidades, fechas u horas. Si hay conflicto, señalar la unidad, el tramo y cuántas plazas faltan. Guardar todas las filas en una sola operación. Si alguna falla la validación definitiva, conservar el formulario completo para corregirlo y guardar de nuevo. Crear una estancia y una asignación por persona.

El listado permite buscar por nombre del miembro, cédula, grupo o unidad y filtrar por fecha y estado. La vista de detalle reúne los datos del miembro, el grupo registrado para esa estancia, la unidad asignada, el ingreso previsto y la salida prevista, y las horas reales de check-in y check-out cuando existan.

## 2. Confirmar eventos

Cada tarjeta muestra la acción principal que corresponde a su estado. La confirmación debe identificar al miembro y la unidad, con una acción para cancelar y otra para confirmar. Al terminar, actualizar la tarjeta, la ocupación y las acciones disponibles en la misma pantalla.

| Estado | Acción | Resultado |
|---|---|---|
| **Reservada** | **Confirmar check-in** | Registra fecha, hora real y usuario que confirma. Pasa a **Alojado** y la plaza comprometida pasa a estar ocupada. Verificar capacidad real antes de confirmar. |
| **Alojado** | **Confirmar check-out** | Registra fecha, hora real y usuario que confirma. Pasa a **Finalizada** y libera esa plaza. Mostrar cuántas personas siguen alojadas en la unidad. |
| **Reservada** | **Marcar «No se presentó»** | El operador confirma manualmente, a partir del día previsto de llegada. Libera la plaza y conserva la reserva en el historial. |
| **Reservada** | **Reprogramar** | Permite cambiar fechas, hora o unidad. Valida la nueva disponibilidad antes de guardar. Si hay conflicto, conserva la reserva anterior. |

El check-in y el check-out son individuales. Si un representante completa varias salidas de la misma unidad, permitir seleccionar a los miembros alojados y confirmar sus nombres en un solo modal. Registrar cada salida por separado dentro de una misma transacción. Si alguna ya cambió de estado, actualizar la selección antes de confirmar. Evitar que un doble toque o un reintento vuelva a registrar un evento.

### Corrección de unidad e inasistencia

- En el mismo diálogo de check-in, mostrar la unidad prevista y permitir cambiarla. Para un participante sin plaza, solicitar unidad e intervalo en el mismo flujo antes de confirmar. Validar en el servidor que la unidad pertenece al alojamiento, que el calendario admite el intervalo, que existe cupo físico y que la persona no tiene otra estancia activa. Guardar asignación y check-in de forma atómica. Si hay conflicto, conservar los datos previos. Los cambios posteriores al check-in siguen el SDD-06.
- Para un participante identificado que sigue esperado y carece de estancia, permitir marcar «No se presentó» manualmente a partir del día previsto de llegada de la solicitud. Registrar quién, cuándo y el participante afectado, sin crear una estancia ficticia. Si tiene reserva, usar su fecha prevista, liberar la plaza y registrar la transición de la estancia en la misma transacción. Usar la inasistencia del participante como fuente del estado en el tablero por solicitud. Los registros de inasistencia previos en estancias y las reservas individuales siguen siendo consultables.
- Impedir marcar inasistencia si ya existen registros de llegada, e impedir confirmar una llegada mientras la inasistencia esté vigente. Revalidar la transición en el servidor para que dos acciones simultáneas no produzcan estados incompatibles.

## 3. Calendario y disponibilidad

- Mostrar un calendario por villa o habitación, con filtro por fecha o rango. En móvil, presentar los días como tarjetas con plazas comprometidas y libres. Al tocar un día, mostrar las entradas, salidas y tramos horarios. Mostrar la ocupación física actual por separado. Permitir iniciar una reserva desde un día del calendario con unidad y fecha preseleccionadas.
- Cada persona compromete una plaza de `villas.capacity` durante su propio intervalo. La entrada es inclusiva y la salida exclusiva. Dos intervalos contiguos pueden usar la misma plaza proyectada. La cama física se distribuye al llegar. Una unidad puede recibir personas de distintos grupos.
- Usar la zona de Santo Domingo. Si falta la hora prevista de ingreso, para el cálculo usar las 00:00 del día de ingreso. Si falta la hora prevista de salida, mantener la plaza comprometida hasta las 00:00 del día siguiente a la salida. Mostrar «Hora por confirmar» en la ficha y hacer visible el efecto en el calendario. Para ingreso y salida el mismo día, exigir ambas horas y que la salida sea posterior. Con horas explícitas, una salida a las 09:00 permite proyectar otra entrada desde las 09:00 si el resto de la capacidad lo permite.
- Calcular el máximo de plazas simultáneamente comprometidas por unidad en cada tramo, incluidas todas las filas del formulario y las reservas vigentes. Validar también que un mismo miembro no tenga estancias simultáneas, incluso en unidades distintas.
- Al guardar, reprogramar, confirmar una entrada o reducir la capacidad, revalidar en el servidor dentro de la transacción. Usar el mismo orden estable de bloqueos para las fichas y las unidades que intervengan. Si el lote excede el cupo, guardar cero filas. Al reprocesar una solicitud ya confirmada, evitar duplicados.
- Una estancia con check-in y sin check-out sigue físicamente ocupada aunque pase su hora o fecha prevista de salida. Mostrar «Salida vencida» y bloquear el siguiente check-in si la unidad sigue llena. El check-out libera la plaza real y el saldo de su intervalo futuro. Una inasistencia confirmada libera la plaza prevista.

## 4. Datos y acceso

| Tabla | Datos |
|---|---|
| `stays` | `member_id`, `group_id` al reservar, fecha de ingreso, hora prevista opcional, fecha prevista de salida, hora prevista de salida opcional, estado, usuario que registra y fecha, hora y usuario de cada confirmación, incluida la inasistencia si ocurre. |
| `stay_villa_assignments` | `stay_id`, `villa_id` e inicio y fin del período de asignación. Crear una asignación inicial con la reserva y conservar los registros para el historial de traslados. Registrar los eventos reales por separado de las fechas previstas. |

Reutilizar los datos de identificación de `members` y proteger la consulta de cédulas y teléfonos mediante el acceso interno del SDD-01. Los operadores y superadministradores activos pueden registrar reservas y confirmar eventos. Validar permisos y transiciones en el servidor, también en acciones de Livewire. Aplicar migraciones incrementales que preserven los registros y sus relaciones al avanzar o revertir.

Este SDD incorpora las confirmaciones operativas al módulo de reservas. La agenda consolidada y la notificación al encargado militar se desarrollan en el SDD-05. Los cambios de unidad durante una estancia activa se tramitan mediante el flujo de traslados del SDD-06.

## Datos para el SDD-05

Entregar totales de solicitud y por grupo, capacidad y ocupación física por unidad, y listas de participantes con grupo registrado, unidad prevista o actual, estado y fechas aplicables. Exponer solicitados, registrados, con plaza, sin persona asignada, pendientes de llegada, inasistencias, llegadas acumuladas, alojados ahora y salidas. Las categorías de asignación y asistencia pueden superponerse. Las llegadas acumuladas incluyen a quienes ya salieron. Calcular los faltantes de personal por grupo y mostrar los excedentes por separado para que un sobrante de un grupo no oculte un faltante en otro. Para cada unidad distinguir las personas con plaza vigente pendientes de check-in de las plazas libres en el intervalo consultado. Reutilizar las mismas reglas del calendario.

## 5. Criterios de aceptación

- [ ] Una solicitud nueva con cupos de 60 y 40 muestra un total de 100 y se puede guardar sin evento ni participantes.
- [ ] Un excedente de un grupo queda visible y no oculta el faltante de otro.
- [ ] Cambiar el grupo de la ficha de un miembro no cambia su grupo registrado en la solicitud.
- [ ] Una inasistencia sin plaza registra operador y hora sin crear una estancia. Si existe una reserva, la inasistencia libera esa plaza una sola vez.
- [ ] Corregir la unidad durante el check-in actualiza asignación y llegada juntas. Si la nueva unidad no tiene cupo, ambas quedan sin cambios.
- [ ] El check-out reduce «Alojados ahora» y conserva «Han llegado».

- [ ] El operador puede crear una reserva desde una pantalla, incluso si debe registrar primero al miembro desde un modal.
- [ ] Cambiar fechas u horas actualiza las plazas disponibles sin borrar los datos escritos.
- [ ] Dos operadores que intentan reservar la última plaza simultáneamente obtienen una sola reserva confirmada.
- [ ] Una salida prevista a las 09:00 permite proyectar una llegada a las 09:00. Si el miembro anterior sigue alojado y la unidad está llena, se bloquea el check-in.
- [ ] Confirmar entrada o salida registra el usuario y la hora real, cambia el estado y actualiza la ocupación sin recargar la página. Repetir la solicitud no duplica el evento.
- [ ] La salida individual o múltiple libera solo las plazas de las personas confirmadas y muestra cuántas siguen alojadas.
- [ ] Marcar una inasistencia libera la plaza y deja el registro consultable.
- [ ] Si una reprogramación falla por capacidad, la reserva previa sigue vigente.
- [ ] Cambiar al miembro de grupo conserva el grupo registrado en la estancia. Los usuarios ajenos al área interna no pueden consultarla ni modificarla.
- [ ] Buscar un grupo permite reservar para uno, varios o todos sus integrantes. Buscar por nombre permite añadir a una persona al mismo flujo.
- [ ] Tres integrantes pueden compartir una unidad con distintas fechas u horas previstas de salida. Editar una fila conserva los datos de las demás.
- [ ] Un lote de cinco personas con intervalos superpuestos en una villa de cuatro camas señala el conflicto y guarda cero reservas.
- [ ] El calendario muestra la plaza comprometida hasta el fin del día de salida cuando no se indicó hora, y refleja el tramo exacto al indicarla.

## Orden de implementación

Completar el catálogo del SDD-03, implementar y verificar este SDD en la misma rama de desarrollo y después conectar el tablero del SDD-05. Probar el flujo completo con dos sesiones y mantener los datos existentes en las migraciones.
