# SDD-00 · Pantalla inicial y acceso de desarrollo

**Proyecto:** Control de Asistencia  
**Dependencia:** SDD-01 · Usuarios administrativos, ya implementado.

## Objetivo

Mostrar directamente el inicio de sesión del personal al abrir `/`, con la identidad visual de Control de Asistencia. Habilitar el registro y dos cuentas iniciales únicamente en desarrollo local.

## Pantalla inicial

- Tomar la referencia de autenticación de la carpeta `diseno/` y adaptarla a las vistas Blade y Livewire existentes, en español y con prioridad móvil.
- Mostrar «Control de Asistencia», los campos «Usuario» y «Contraseña», un control para mostrar u ocultar la contraseña y el botón «Iniciar sesión».
- Reutilizar el formulario y las validaciones del SDD-01. Mantener los mensajes de error existentes.
- En desarrollo local, mostrar «Registrarse» debajo del formulario como acción secundaria.

## Integración con el SDD-01

| Entrada | Comportamiento |
|---|---|
| `GET /` sin sesión | Renderiza directamente la vista de login interno. |
| `GET /` con sesión interna activa y autorizada | Dirige al inicio administrativo existente. |
| Ruta de login del SDD-01 | Se conserva y comparte la misma vista con `/`. |
| Envío del formulario | Usa el flujo de autenticación ya implementado, con sus controles de credenciales, estado de cuenta y rol. |

Antes de editar, revisar las rutas y los componentes que realmente quedaron en el repositorio. Compartir la vista y conservar el flujo de autenticación y los permisos existentes. El portal de miembros mantiene sus propias rutas.

## Registro de desarrollo

- Habilitar el botón y el registro únicamente con `APP_ENV=local`. Aplicar la comprobación en el servidor al abrir el formulario y al guardar, incluida cualquier acción Livewire.
- Fuera de local, la URL de registro debe responder `404` y cualquier otro punto de entrada equivalente debe quedar bloqueado.
- Solicitar nombre, usuario, contraseña y confirmación. Solicitar correo si el esquema actual lo requiere.
- Crear la cuenta activa con rol `operator`, asignado en el servidor. El formulario carece de selector de rol.
- Reutilizar las reglas de validación, unicidad y hash del módulo administrativo.

## Cuentas iniciales de desarrollo

| Usuario | Contraseña | Rol existente |
|---|---|---|
| `admin` | `admin` | `superadmin` |
| `anfitrion` | `anfitrion` | `operator` |

Crear las cuentas mediante un seeder exclusivo para desarrollo local que verifique el entorno antes de escribir. Guardar las contraseñas con hash. Al volver a ejecutar el seeder, conservar las cuentas que ya existan con esos nombres, incluidas sus contraseñas, roles y estados. Si hay una colisión con una cuenta existente, informar que se omitió.

El seeder debe operar sobre la base de desarrollo. El primer superadministrador de producción se crea mediante el mecanismo del SDD-01 con credenciales propias.

## Datos y migraciones

Reutilizar `users` y los campos ya incorporados por el SDD-01. El alcance del SDD-00 no requiere cambios de esquema. Preservar los usuarios y demás datos existentes.

## Criterios de aceptación

- [ ] `/` muestra el formulario de login directamente en móvil y escritorio.
- [ ] La entrada del SDD-01 y la portada comparten la vista, y el login del personal funciona desde ambas.
- [ ] Una sesión interna activa dirige al inicio administrativo al visitar `/`.
- [ ] Las restricciones del SDD-01 siguen vigentes para cuentas inactivas, miembros y operadores.
- [ ] En local, «Registrarse» crea un operador activo. Enviar otro rol desde el navegador no cambia esa asignación.
- [ ] Fuera de local, el botón está oculto, el registro directo queda bloqueado y el seeder no escribe cuentas de prueba.
- [ ] En una base local nueva, `admin / admin` y `anfitrion / anfitrion` permiten entrar con sus roles respectivos.
- [ ] Volver a ejecutar el seeder conserva las cuentas y las contraseñas modificadas.
