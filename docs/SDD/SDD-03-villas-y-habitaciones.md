# SDD-03 · Villas y habitaciones

**Proyecto:** Control de Asistencia  
**Dependencia:** SDD-01 para autenticación y roles. Puede desarrollarse en paralelo con el SDD-02.  
**Ubicación propuesta:** `doc/SDD-03-villas-y-habitaciones.md`

## Objetivo

Permitir que el personal registre y consulte las villas y habitaciones, con su cantidad de camas y una referencia para llegar o ubicarlas. Cada registro será una unidad que el operador podrá seleccionar al asignar una plaza en el SDD-04.

## Maestro de alojamientos

Crear `lodgings` con nombre y dirección obligatorios. Representa un hotel o sede. Añadir `villas.lodging_id` como clave foránea. La jerarquía inicial es **Alojamiento → Villa o habitación**. La dirección pertenece al alojamiento y el campo de ubicación de la unidad conserva su referencia interna. Cada conjunto de camas se cuenta una sola vez.

Agregar la relación de forma incremental y inicialmente nullable. Mostrar «Alojamiento pendiente» para unidades existentes y permitir vincularlas conservando sus identificadores, datos y reservas. Exigir alojamiento en altas nuevas. Impedir mover una unidad a otro alojamiento si eso invalida asignaciones vinculadas a solicitudes.

Añadir listado de alojamientos y filtro por alojamiento en el catálogo de unidades. Al crear una unidad, permitir crear un alojamiento en un modal, seleccionarlo al guardar y conservar lo escrito.

**Entrega del agente 1.** Es dueño de `lodgings`, de `villas.lodging_id` y de la consulta de unidades por alojamiento. Verificar agrupación, filtros, alta desde modal y migración de unidades preexistentes.

## Datos

Usar la tabla `villas` como catálogo común de villas y habitaciones. Cada registro tiene los siguientes campos.

| Campo | Regla |
|---|---|
| Identificador interno (`id`) | Clave estable para las futuras asignaciones. |
| Nombre o código (`name`) | Obligatorio y único. Ejemplos: «Villa 01» o «Habitación B-02». |
| Tipo (`type`) | Seleccionar «Villa» o «Habitación». |
| Cantidad de camas (`capacity`) | Número entero mayor o igual a 1. Por ejemplo, una villa puede tener 4 y otra 6. Cada cama representa una plaza. |
| Referencia interna (`location`) | Texto libre obligatorio. Admite una dirección, una referencia interna o ambas. Ejemplo: «Bloque B, segundo piso». |

La referencia interna se guarda directamente en la unidad. La dirección general se registra en el alojamiento.

Cada villa o habitación registrada representa su propia capacidad. Si una habitación forma parte de una villa registrada como unidad completa, registrar la capacidad al nivel que el operador vaya a asignar para evitar contar las mismas camas dos veces. La asignación futura se realiza por plaza dentro de la unidad. La distribución de camas físicas se coordina al llegar.

## Pantallas y flujo

1. En «Villas y habitaciones», mostrar nombre o código, tipo, cantidad de camas y ubicación. Permitir buscar por nombre, código o ubicación y filtrar por tipo.
2. «Nueva villa o habitación» abre un modal con los cuatro campos. «Editar» abre el mismo formulario con los datos actuales.
3. Al guardar, cerrar el modal, actualizar el listado sin recargar la página y mostrar una confirmación. Si hay errores, mostrarlos junto al campo correspondiente y conservar lo escrito. Al cancelar, conservar la búsqueda y el filtro activos.
4. Usar tarjetas compactas en móvil y etiquetas en español. Consultar primero `diseno/`, especialmente la referencia del maestro de villas, y reutilizar los patrones Blade y Livewire del proyecto.

## Implementación

- Reutilizar la autenticación y la autorización del SDD-01. Permitir el listado, el alta y la edición a operadores y superadministradores activos. Verificar permisos también en las acciones del servidor.
- Usar una ruta interna como `/admin/villas`, según la convención existente. Validar en el servidor los cuatro campos y aplicar la unicidad del nombre o código en MySQL.
- Aplicar migraciones incrementales que preserven datos y relaciones tanto al ejecutarlas como al revertirlas. El catálogo ofrece alta y edición. Conservar los registros para poder vincularlos al historial de asignaciones.
- El SDD-04 usará `villas.id` y `villas.capacity` para validar plazas disponibles. La ocupación actual, la disponibilidad futura y la validación de reducciones de capacidad frente a asignaciones existentes se integrarán con ese módulo.

## Criterios de aceptación

- [ ] El operador registra una villa de seis camas y una habitación de dos, cada una con su ubicación.
- [ ] El formulario rechaza cantidades vacías, cero, negativas o fraccionarias, así como nombres o códigos duplicados.
- [ ] Se puede buscar por nombre, código o ubicación y filtrar por tipo.
- [ ] Se puede crear y editar desde un modal. Guardar actualiza el listado y cancelar conserva la búsqueda activa.
- [ ] Los usuarios sin un rol interno activo quedan excluidos del catálogo y de sus acciones.
- [ ] Las migraciones preservan los datos existentes.

## Trabajo en paralelo

Usar un worktree, una rama y una base MySQL de desarrollo por agente. Integrar en orden SDD-03 → SDD-04 → SDD-05. Dejar rutas, menú y configuración compartida a cargo de una sola persona en la integración. Preservar datos y relaciones en las migraciones. Verificar el flujo completo desde el alojamiento hasta el reporte en dos sesiones.
