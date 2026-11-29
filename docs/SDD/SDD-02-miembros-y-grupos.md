# SDD-02 · Miembros y grupos

**Proyecto:** Control de Asistencia  
**Dependencia:** SDD-01 · Usuarios administrativos, ya implementado.  
**Ubicación propuesta:** `doc/SDD-02-miembros-y-grupos.md`

## Objetivo

Registrar miembros y organizar sus grupos desde dos pantallas internas. El operador puede empezar por el miembro o por el grupo y crear los registros relacionados mediante modales, conservando lo que ya escribió.

## Datos

| Tabla | Campos y reglas |
|---|---|
| `groups` | Identificador y nombre del grupo. Como regla inicial, exigir un nombre único. |
| `military_ranks` | Identificador y nombre del rango. Usar un catálogo compartido con nombres únicos. |
| `members` | Identificador, nombre completo, cédula, teléfono, rango (`military_rank_id`) y grupo (`group_id`). Cada miembro pertenece a un grupo. Un grupo puede crearse sin integrantes. |

Guardar la cédula y el teléfono como texto. Normalizar la cédula quitando espacios y guiones antes de validar y guardar, conservar los ceros iniciales y garantizar su unicidad en MySQL. Si la cédula ya existe, ofrecer seleccionar al miembro registrado. Para esta primera versión, los cinco campos del miembro son obligatorios.

La habitación asignada, la fecha y hora de ingreso y el check-in y check-out corresponden a los módulos de estancias. Las credenciales y el acceso digital del miembro se incorporarán desde su ficha en el módulo correspondiente.

## Pantallas y flujos

### Desde Miembros

1. En «Miembros», buscar por nombre o cédula y ver el rango y grupo de cada persona.
2. Abrir «Nuevo miembro», completar sus datos y seleccionar el rango y el grupo.
3. Si falta el grupo o el rango, pulsar «Nuevo grupo» o «Nuevo rango» junto al selector. El modal pide el nombre y, al guardar, cierra y selecciona automáticamente el registro recién creado. Los datos escritos en la ficha se conservan.
4. Guardar la ficha y mostrar una confirmación en la misma pantalla.

### Desde Grupos

1. En «Grupos», crear un grupo con su nombre y abrir su ficha de integrantes.
2. En «Agregar integrante», buscar por nombre o cédula y seleccionar un miembro existente. Si pertenece a otro grupo, mostrar el grupo actual y pedir confirmación antes de reasignarlo. Si ya pertenece al grupo seleccionado, mantener la misma asignación.
3. Si el miembro aún no existe, abrir «Nuevo miembro» desde el mismo contexto. El grupo queda preseleccionado. Al guardar, incorporar el miembro a la lista de integrantes sin recargar la página.
4. Si falta un rango al crear el miembro, permitir crearlo en un paso del mismo modal y regresar a la ficha con el rango seleccionado, conservando los campos digitados.

Permitir editar los datos de un miembro y el nombre de un grupo. Cancelar un modal devuelve al formulario anterior con sus datos intactos. Mostrar los errores en el formulario donde ocurrieron.

## Implementación

- Reutilizar la autenticación y autorización del SDD-01. Permitir acceso a operadores y superadministradores activos, incluidas las acciones de Livewire. Usar rutas internas como `/admin/miembros` y `/admin/grupos`, según la convención del repositorio.
- Implementar las pantallas en Blade y Livewire. Consultar `diseno/` y reutilizar el patrón de ficha de miembro. Mantener los formularios cortos y los selectores fáciles de usar en móvil.
- Reutilizar el mismo formulario de miembro en ambos flujos. Guardar la pertenencia únicamente en `members.group_id`.
- Usar migraciones incrementales con claves foráneas. Preservar los datos y relaciones existentes tanto al aplicar como al revertir los cambios.

## Criterios de aceptación

- [ ] El operador puede crear un miembro y asignarle un grupo existente.
- [ ] El operador puede crear un grupo o rango desde la ficha del miembro y continuar con ese registro seleccionado.
- [ ] Desde un grupo se puede asignar un miembro existente o crear uno mediante un modal con el grupo preseleccionado.
- [ ] Cerrar un modal o corregir un error conserva lo escrito en el formulario de origen.
- [ ] Una cédula existente se detecta aunque se escriba con guiones y se puede reutilizar la ficha.
- [ ] Reasignar a un miembro requiere confirmación y deja una sola pertenencia vigente.
- [ ] Las operaciones requieren un rol interno activo y las migraciones conservan los datos.
