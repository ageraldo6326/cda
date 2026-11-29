# SDD-05 · Agenda y resumen operativo

**Proyecto:** Control de Asistencia  
**Dependencias:** SDD-01 a SDD-03 y SDD-04 ya ejecutado. Verificar en el repositorio las consultas y acciones disponibles antes de integrar el tablero.
**Ubicación propuesta:** `doc/SDD-05-agenda-y-resumen-operativo.md`

## Objetivo

Responder desde una sola pantalla quién llega, quién sale, quién sigue alojado y qué villas o habitaciones requieren atención. El operador puede pasar del resumen a la reserva correspondiente y confirmar la operación en el mismo contexto.

## Tablero en vivo por solicitud

Abrir la solicitud con alojamiento, período y evento si aplica. Mantener la agenda general descrita en este documento para la consulta diaria. Los contadores del tablero abren listas de personas cuando corresponda.

| Indicador | Regla |
|---|---|
| Solicitados | Cantidad requerida. |
| Sin persona asignada | Faltante general según los cupos por grupo o el total histórico cuando falta el desglose. |
| Registrados sin plaza | Participantes sin asignación confirmada. |
| Pendientes de llegada | Participantes identificados que aún se esperan. Indicar si les falta plaza. |
| Han llegado | Participantes con check-in, incluidos quienes ya salieron. |
| Alojados ahora | Participantes con check-in y sin check-out. |
| Ya salieron | Participantes con check-out confirmado. |
| No se presentaron | Participantes con inasistencia confirmada. |

Buscar por nombre o cédula y mostrar nombre, rango, grupo, unidad y estado. Confirmar llegada o salida desde la fila mediante las operaciones del SDD-04. Actualizar de inmediato después de guardar y refrescar cada 5 segundos mientras el tablero esté visible para reflejar cambios de otras sesiones. Conservar filtros y búsqueda. Si falla el refresco, mostrar la hora de la última actualización válida.

Incluir vista imprimible por solicitud con totales, listas nominales por estado y desglose por unidad. Conservar el listado para el encargado militar. Aplicar los permisos internos del SDD-01.


## Cupos y ocupación por grupo

El tablero tendrá una vista general y un filtro «Grupo de la solicitud». Usar el grupo registrado para esa solicitud, aunque el miembro haya cambiado de grupo en su ficha. Aplicar el filtro a las listas, los contadores de personal y la vista imprimible. Si una solicitud anterior carece de desglose, mostrar «Sin desglose por grupo» para los cupos. Seguir mostrando sus participantes sin inferir cupos históricos.

| Métrica | Cálculo |
|---|---|
| Registrados | Participantes únicos de la solicitud, con o sin plaza. |
| Con plaza | Participantes con asignación vigente en el alcance consultado. |
| Faltante por grupo | Máximo entre cero y cupo requerido menos registrados del grupo. |
| Excedente por grupo | Máximo entre cero y registrados menos cupo requerido del grupo. |
| Faltante general | Sumar los faltantes por grupo. Para solicitudes sin desglose, usar el total histórico menos registrados, con mínimo de cero. |

Mostrar los excedentes por separado. Para cupos de 60 y 40 con 65 y 30 registrados, mostrar 95 registrados, 10 sin cubrir y 5 excedentes. Una inasistencia de una persona registrada permanece en el total de registrados, sale de pendientes de llegada y aparece en «No se presentaron», tenga plaza o no.

En cada villa o habitación, presentar **ocupación física ahora**, **personas con plaza vigente pendientes de check-in** y **plazas disponibles para el intervalo consultado**. Abrir la lista de llegadas pendientes desde la tarjeta. Por ejemplo, si cuatro camas están comprometidas y dos miembros todavía deben llegar, mostrar dos pendientes y cero plazas reservables para ese tramo. Mantener las cifras de capacidad y disponibilidad de todos los grupos, con etiqueta «Total de la unidad», incluso con un grupo filtrado. En el detalle, mostrar la unidad prevista para quien aún no llega y la unidad registrada para quien está alojado.

## Operación en vivo

Agregar el acceso al tablero desde el detalle de la solicitud. Reutilizar las acciones del SDD-04 para confirmar llegada, salida e inasistencia. Si falta alojamiento o se necesita corregir la unidad durante el check-in, abrir el flujo ya implementado. Si otro operador actualizó la estancia primero, volver a consultar el estado y mostrar el resultado sin duplicar la confirmación.

Actualizar inmediatamente después de guardar y refrescar cada cinco segundos mientras la pantalla esté visible, tanto en la vista general como con el filtro por grupo. Conservar el contexto durante el refresco, incluidos formularios abiertos. Si ocurre un error, conservar la última vista válida, mostrar su antigüedad y permitir reintentar.

El reporte imprimible usa el mismo alcance y los mismos cálculos del tablero. Mostrar totales, desglose por grupo, listas nominales por estado y ocupación por unidad. Incluir fecha, hora y filtros del corte. Las consultas general y por grupo se actualizan en pantalla. La impresión conserva las cifras del corte.

## Diseño y navegación

Usar Blade y Livewire. Consultar primero `diseno/`, especialmente «Inicio del operador y agenda diaria». Mostrar **Hoy** al entrar, con accesos **Mañana**, **Próximos 7 días** y un selector de fecha. Usar la zona horaria de Santo Domingo. Permitir filtrar por grupo y unidad y buscar por nombre del miembro. Mostrar los filtros activos y permitir limpiarlos en una sola acción.

1. **Resumen superior.** Mostrar llegadas pendientes del período, salidas pendientes del período, plazas ocupadas ahora y casos que requieren atención. Etiquetar cada cifra con su alcance. Al tocar una cifra, enfocar el listado correspondiente.
2. **Agenda.** Usar pestañas «Llegadas», «Salidas» y «Atención». Agrupar por día y ordenar por hora, con «Hora por confirmar» al final. Cada fila muestra hora prevista, miembro, grupo, unidad y estado. Mostrar las confirmaciones del período con su hora real mediante un filtro «Ver completadas», con acceso también a las inasistencias.
3. **Vista por villa o habitación.** Mostrar tarjetas con nombre, capacidad y ocupación física actual. Para el día elegido, mostrar el pico proyectado de plazas comprometidas y los tramos con cupo completo. En rangos, mostrar el día y tramo del pico. Al tocar la tarjeta, ver quién está alojado ahora y las entradas y salidas del período. En móvil, usar tarjetas apiladas. En escritorio, colocar la agenda y el resumen por unidad lado a lado.

Ejemplo de tarjeta: «Villa 03 · 3 de 4 plazas ocupadas ahora». Para mañana: «Pico proyectado 4 de 4 · 2:00–5:00 p. m.». Al abrir el tramo, mostrar las estancias que coinciden.

## Reglas de la sumaria

| Indicador | Cómo se obtiene |
|---|---|
| Llegadas pendientes | Una por estancia reservada cuya llegada prevista cae en la fecha o rango seleccionado. |
| Salidas pendientes | Una por estancia alojada cuya salida prevista cae en la fecha o rango seleccionado. |
| Ocupación ahora | Miembros con check-in confirmado y sin check-out, agrupados por unidad actual. El total físico de una unidad considera todos los grupos. |
| Atención | Llegadas pendientes de días anteriores o con hora prevista ya pasada y salidas vencidas. Si falta la hora, marcar el atraso desde el día siguiente. Mostrar cada estancia una vez en el contador y el motivo en el detalle. |
| Proyección por unidad | Usar la disponibilidad del SDD-04, por intervalos individuales. El pico representa el máximo de plazas simultáneamente comprometidas durante el período. |

Los filtros de grupo y unidad se aplican a la agenda y a sus contadores. Si se filtra un grupo, etiquetar la ocupación y proyección por unidad como **capacidad total de la unidad** para incluir a los demás grupos. Mantener visible la indicación «Ahora» aunque se consulte una fecha futura. Marcar las salidas vencidas como ocupación física hasta la confirmación del check-out.

## Acciones y coordinación

- Desde la fila, abrir la ficha de la estancia y reutilizar las acciones del SDD-04. Confirmar check-in, check-out o inasistencia según corresponda. Conservar fecha, pestaña y filtros al cerrar la ficha. Actualizar sumaria y fila tras cada confirmación, sin recargar la página.
- El encargado militar recibe el listado de llegadas programadas para verificar al miembro y remitirlo al agente civil. Como primera entrega, incluir una vista imprimible de «Llegadas programadas» por fecha y unidad, con nombre, rango, grupo, villa o habitación y hora prevista. Permitir que el operador la entregue por el canal interno autorizado.
- El operador o superadministrador puede registrar «Verificado por el encargado» en la ficha, guardando quién lo registró y cuándo. El check-in se confirma con la acción operativa del SDD-04. El envío automático y su destinatario requieren confirmar el canal con el cliente antes de implementarse.

## Integración y confiabilidad

- Reutilizar las estancias, asignaciones, estados y operaciones del SDD-04. Obtener cifras y detalles de las mismas consultas de negocio, con conteos por estancia y cálculos de capacidad por intervalo. Evitar duplicados cuando una estancia tenga varias asignaciones históricas.
- Restringir la agenda y el listado imprimible a operadores y superadministradores activos. Validar los permisos en las rutas y en cada acción de Livewire. Reservar cédula y teléfono para la ficha interna.
- Mostrar la hora de la última actualización y un botón «Actualizar». Refrescar después de guardar y conservar el contexto si otro operador ya confirmó el evento. Si falla la consulta, mostrar el error y la opción de reintentar. Mostrar un estado vacío únicamente cuando la consulta termine correctamente.
- Si hace falta persistir la verificación militar, agregar campos opcionales para fecha y hora y usuario que registró. Usar migraciones incrementales que preserven los datos en ambas direcciones.

## Criterios de aceptación

- [ ] Los totales generales y por grupo coinciden con las listas y el reporte. Un excedente de un grupo no compensa el faltante de otro.
- [ ] Una llegada registrada en una sesión se refleja automáticamente en otras, tanto en la vista general como en la filtrada por grupo.
- [ ] Una unidad completa en reservas puede mostrar llegadas pendientes y cero plazas disponibles para el mismo tramo.
- [ ] El check-out reduce «Alojados ahora» y conserva «Han llegado». Una inasistencia sin plaza aparece en su propia lista.
- [ ] El check-in permite corregir la unidad mediante el flujo del SDD-04, con validación de capacidad y actualización de ambas unidades.
- [ ] Si se solicitan 100, se registran 80, llegan 62 y salen 12, el tablero muestra 62 llegadas, 50 alojados y 12 salidas. Si no hay inasistencias, muestra 18 pendientes. En una solicitud sin desglose muestra 20 sin persona asignada.


- [ ] Al abrir la agenda, el operador ve la sumaria de hoy y puede pasar al detalle tocando un indicador.
- [ ] Cambiar fecha, grupo o unidad actualiza agenda y cifras. El indicador «Ahora» conserva su referencia al momento actual.
- [ ] Una villa con miembros de distintos grupos muestra el cupo total correcto aun con un filtro por grupo.
- [ ] Dos integrantes de un grupo con horas distintas aparecen por separado y afectan la proyección en sus propios tramos.
- [ ] Una salida vencida se muestra en Atención y sigue contando como ocupada hasta que se confirme el check-out.
- [ ] Confirmar un evento actualiza la fila, los contadores y la ocupación. Un reintento no duplica el evento.
- [ ] El listado para el encargado muestra las llegadas del período. Registrar la verificación queda reflejado en la ficha.
- [ ] La vista móvil permite consultar el resumen y abrir el detalle sin depender de una tabla horizontal.

## Implementación secuencial

Trabajar sobre la entrega del SDD-04 en la misma rama de desarrollo. Verificar sus modelos, consultas y acciones reales. Compartir las reglas de capacidad y transiciones existentes con la agenda y el tablero. Conservar los datos históricos y aplicar únicamente migraciones incrementales si se requieren para la verificación del encargado.
