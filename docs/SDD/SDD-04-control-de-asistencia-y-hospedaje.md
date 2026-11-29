# SDD-04 · Control de asistencia de personal y hospedaje opcional

**Proyecto:** Control de Asistencia  
**Ubicación propuesta:** `doc/SDD-04-control-de-asistencia-y-hospedaje.md`  
**Dependencias:** SDD-01 a SDD-03 y flujo de reservas ya implementado por la versión anterior del SDD-04.

## Objetivo

Controlar la asistencia del personal asignado a operativos internos o externos. El flujo principal registra quién se espera, quién llegó, quién sigue en servicio y quién se retiró. Cuando una persona requiere hospedaje, el operador también registra el alojamiento y la villa o habitación específicos, con confirmaciones de llegada y salida independientes.

## Operativos y participantes

1. Crear o seleccionar un evento u operativo. Registrar nombre, motivo, lugar y fechas previstas. El lugar del operativo es independiente del alojamiento.
2. Registrar el requerimiento de personal con origen **interno** o **externo**. Para origen externo, identificar la institución solicitante. Para origen interno, permitir indicar la dependencia que lo requiere.
3. Definir cupos por grupo antes de conocer los nombres. Calcular el total desde los cupos. Mostrar faltantes y excedentes por grupo como indicadores de la demanda.
4. Buscar personas registradas por grupo, nombre o cédula. Reutilizar el alta del SDD-02 cuando haga falta. Mantener una participación única por persona y operativo y conservar el grupo con el que fue registrada, aunque cambie en su ficha.
5. Indicar si cada participante requiere hospedaje. Mostrar «No requiere», «Pendiente de asignar» o «Con plaza asignada». Facilitar la selección en bloque y el ajuste individual.

## Control de asistencia

La vista principal del operativo muestra el listado buscable de participantes, su grupo, estado de asistencia y acción disponible. Usar Blade y Livewire y consultar las referencias de `diseno/`. Actualizar la fila y sus indicadores después de confirmar, conservando los filtros.

| Situación | Acción y resultado |
|---|---|
| Pendiente de primera llegada | Registrar entrada al operativo. Pasa a «En servicio ahora» y cuenta en «Han asistido». |
| En servicio ahora | Registrar salida del operativo. Cierra el período abierto y pasa a «Retirado». |
| Retirado y regresa | Registrar nueva entrada. Abre otro período del mismo operativo. |
| Esperado y sin llegada | Registrar inasistencia manual una vez vencida la presentación prevista. Si llega después, corregir la inasistencia explícitamente y conservar el historial. |

Registrar fecha, hora y operador de cada entrada, salida e inasistencia. La presencia se calcula desde el registro de asistencia abierto. Permitir un solo período abierto por participante y varios períodos cerrados durante el operativo. Validar transiciones en el servidor con una transacción y bloqueo del participante. Un doble toque o reintento del mismo registro no puede duplicar el movimiento ni abrir un período nuevo por error.

La primera versión registra inasistencia al operativo. La planificación de turnos y las inasistencias por turno corresponden a una fase posterior.

## Hospedaje opcional

Reutilizar reservas, calendario, cupos por unidad y asignaciones existentes. Cuando corresponda, seleccionar hotel o sede, villa o habitación y período. Permitir asignar en bloque y ajustar por persona. Una plaza se compromete solo al guardar una asignación válida. La unidad que se muestra para una persona es la prevista o la registrada en su estancia activa, según corresponda.

El check-in de hospedaje ocupa la plaza y el check-out la libera. Aplicar el flujo vigente de corrección de unidad y validación de disponibilidad física y por intervalo. Las confirmaciones y las inasistencias del hospedaje se registran por separado de las del operativo. Una persona puede salir del operativo, seguir alojada y volver a registrar entrada al día siguiente. Una persona que vuelve a su casa puede registrar toda su asistencia sin asignar alojamiento.

## Datos y compatibilidad

| Entidad | Responsabilidad |
|---|---|
| `operations` | Evento u operativo, motivo, lugar y período previsto. |
| Requerimiento y cupos por grupo | Relación con el operativo, origen interno o externo, institución o dependencia y cantidades por grupo. |
| Participantes del operativo | Relación única entre operativo y persona, grupo registrado, requerimiento asociado y necesidad de alojamiento. |
| `operation_attendances` | Períodos de asistencia, con entrada, salida y usuarios responsables. Registrar también la inasistencia y sus correcciones con autor y fecha mediante la estructura de historial que corresponda. |
| `stays` y `stay_villa_assignments` | Hospedaje y asignación a una villa o habitación. Vincular al participante de forma opcional para conservar las reservas existentes. |

Adaptar los nombres propuestos a los modelos del repositorio. Reutilizar el requerimiento y sus cupos existentes si pueden representar solicitudes sin alojamiento. Revisar primero los permisos y acciones del SDD-01 y validar el acceso tanto en rutas como en acciones Livewire.

Aplicar migraciones incrementales que preserven datos y relaciones. Los check-in y check-out históricos conservan su significado de hospedaje. Asociar registros previos a un operativo solo mediante vinculación explícita cuando se conozca su origen.

## Contrato para el SDD-05

Proveer consulta general por operativo y filtro por grupo registrado. El tablero de asistencia muestra requeridos, registrados, faltantes, excedentes, pendientes de primera llegada, inasistencias, **han asistido**, **en servicio ahora** y **retirados**. «Han asistido» cuenta personas únicas aunque hayan entrado varias veces.

Para los participantes que requieren hospedaje, exponer por separado los pendientes de asignar, pendientes de llegada al alojamiento, alojados ahora, salidas de hospedaje y disponibilidad por unidad. El SDD-05 puede consumir ambas consultas sin condicionar el tablero de asistencia a que exista hotel.

## Criterios de aceptación

- [ ] Crear un operativo interno o externo con cupos por grupo sin agregar hospedaje.
- [ ] Registrar entrada y salida para una persona que vuelve a su casa y una segunda entrada al día siguiente.
- [ ] Confirmar desde dos sesiones la misma entrada y comprobar que queda un solo período abierto.
- [ ] Gestionar en el mismo operativo participantes con y sin hospedaje.
- [ ] Ver en la ficha de quien se hospeda el hotel o sede y la villa o habitación específica.
- [ ] Confirmar una salida del operativo y comprobar que la plaza sigue ocupada hasta el check-out de hospedaje.
- [ ] Registrar una inasistencia operativa y corregirla con historial, sin alterar el estado de hospedaje.
- [ ] Comprobar que «Han asistido» cuenta personas únicas y que las cifras por grupo usan el grupo registrado para el operativo.
- [ ] Consultar reservas y confirmaciones históricas de hospedaje después de aplicar las migraciones.

**Orden de implementación:** ampliar el SDD-04 ya ejecutado, verificar un operativo mixto y luego ajustar el SDD-05 para priorizar los indicadores de asistencia.
