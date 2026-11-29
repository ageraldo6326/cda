# SDD-01 · Usuarios administrativos

**Proyecto:** Control de Asistencia  
**Ubicación propuesta:** `doc/SDD-01-usuarios-administrativos.md`  
**Estado:** Propuesta para desarrollo

## Objetivo y alcance

Permitir que el superadministrador cree y gestione las cuentas internas del sistema. El operador, también llamado usuario de registro, utiliza los módulos operativos conforme se implementen.

Este SDD cubre el inicio y cierre de sesión del personal, la creación del primer superadministrador y el listado, alta, edición y desactivación o reactivación de cuentas internas. La gestión de cuentas de miembros tendrá su propia pantalla y rutas en un módulo posterior, desde la ficha del miembro. Se reutilizará la tabla de usuarios con un vínculo opcional entre esa cuenta y la ficha.

## Dependencias

Revisar `AGENTS.md` de la raíz, `doc/AGENTS.md`, el starter kit instalado, `composer.json` y `composer.lock`. El stack previsto es Laravel 12, PHP 8.2, MySQL y Apache. Verificar las versiones instaladas antes de implementar. Usar Blade y Livewire con la autenticación por sesión de Laravel y sin agregar paquetes de usuarios o permisos.

## Roles y acceso

| Acción | Superadministrador | Operador | Miembro |
|---|---|---|---|
| Entrar al área interna con cuenta activa | Sí | Sí | Sin acceso |
| Listar, crear, editar o cambiar el estado de cuentas internas | Sí | Sin acceso | Sin acceso |
| Gestionar cuentas de miembros | Se define en el módulo correspondiente | Se define en el módulo correspondiente | Sin acceso |

Definir los valores fijos `superadmin`, `operator` y `member` en código, con un rol por cuenta. La gestión administrativa acepta solo los dos roles internos. La consulta del listado y la carga de una cuenta para editarla deben limitarse a cuentas internas, incluso si se solicita directamente el identificador de una cuenta de miembro.

## Rutas propuestas

| Método | Ruta | Acceso |
|---|---|---|
| GET / POST | `/admin/login` | Entrada del personal con nombre de usuario y contraseña. |
| POST | `/admin/logout` | Cierre de sesión del personal autenticado. |
| GET | `/admin` | Inicio interno para ambos roles activos. |
| GET | `/admin/usuarios` | Listado para el superadministrador. |
| GET | `/admin/usuarios/crear` | Formulario para el superadministrador. |
| GET | `/admin/usuarios/{usuario}/editar` | Formulario para el superadministrador. |

Las acciones de guardar y cambiar el estado pueden ejecutarse mediante Livewire. Verificar autenticación, estado, rol y cuenta objetivo en el servidor tanto al abrir una pantalla como al ejecutar cada acción. Los usuarios sin sesión van al inicio de sesión correspondiente. Una cuenta autenticada sin permiso recibe una denegación de acceso. Reservar el prefijo `/miembro` para el módulo posterior. Revisar las rutas del starter kit y deshabilitar el registro público y cualquier entrada alternativa que permita eludir las restricciones del área interna.

## Datos y migraciones

| Campo en `users` | Regla |
|---|---|
| `id` | Conservar la clave primaria existente. |
| `name` | Nombre visible del usuario. |
| `username` | Obligatorio para cuentas internas. Normalizar espacios y mayúsculas según una regla única y aplicar unicidad en MySQL. |
| `password` | Guardar el hash generado por Laravel. Solicitar confirmación al crear o cambiar la contraseña. En edición, dejar el campo vacío conserva la contraseña actual. |
| `role` | Rol fijo validado en el servidor. El alta y la edición internas admiten `superadmin` y `operator`. |
| `is_active` | Controla si la cuenta puede iniciar sesión y realizar solicitudes autenticadas. |
| Campos existentes | Conservar el correo, los identificadores y los demás campos del starter kit. Si el esquema exige correo, recogerlo en el formulario hasta definir su uso. |

Aplicar migraciones incrementales sobre la tabla existente. Si ya hay cuentas, agregar los campos de forma compatible, revisar colisiones y asignar de forma explícita los nombres de usuario y roles antes de exigir restricciones sobre esos datos. Una cuenta existente sin rol asignado queda sin acceso al área interna. Verificar en un entorno de prueba que los datos y relaciones se conservan. Tanto `up` como `down` deben preservar registros y valores existentes. En producción quedan prohibidos `migrate:fresh`, `migrate:reset`, `migrate:refresh` y `db:wipe`.

## Flujos y pantallas

- **Primer superadministrador.** Habilitar una inicialización controlada por CLI. Pedir la contraseña sin mostrarla y permitir designar explícitamente una cuenta existente cuando corresponda. Si ya existe un superadministrador activo, el alta de otros se realiza desde la interfaz.
- **Inicio de sesión.** Adaptar la autenticación del starter kit para recibir nombre de usuario y contraseña. Limitar intentos, regenerar la sesión al autenticar y usar un mensaje genérico ante credenciales inválidas o cuentas sin acceso.
- **Listado.** Mostrar nombre, usuario, rol y estado. Incluir búsqueda por nombre o usuario y filtros por rol y estado.
- **Alta y edición.** Mostrar campos de identificación, rol y credenciales. Permitir desactivar y reactivar cuentas mediante una acción explícita. Conservar la cuenta desactivada y su historial. Invalidar sus sesiones al desactivarla.
- **Continuidad administrativa.** Impedir desactivar o degradar al último superadministrador activo. Aplicar la comprobación y la modificación con control de concurrencia para mantener al menos un superadministrador activo.
- **Diseño.** Revisar primero `diseno/` para usar las referencias de Stitch. Diseñar en español, con prioridad móvil, mensajes de validación junto a los campos y estados claros al guardar. Para pantallas sin referencia directa, reutilizar los patrones visuales disponibles en la carpeta.

## Criterios de aceptación

- [ ] Se puede inicializar el primer superadministrador con credenciales propias.
- [ ] Un superadministrador crea, busca, edita, desactiva y reactiva cuentas internas.
- [ ] Un operador entra al área interna y queda excluido de la gestión de usuarios, incluso mediante URL directa o una acción Livewire.
- [ ] Una cuenta de miembro queda excluida de la entrada y la gestión internas. Su identificador tampoco permite cargarla ni editarla desde el módulo.
- [ ] Un usuario duplicado, incluso por diferencias de mayúsculas, se rechaza sin alterar la cuenta existente.
- [ ] Una cuenta desactivada pierde el acceso con sesiones nuevas o ya abiertas. La reactivación permite un nuevo inicio de sesión.
- [ ] El sistema impide desactivar o degradar al último superadministrador activo, incluso ante solicitudes concurrentes.
- [ ] Las migraciones conservan las cuentas, sus credenciales y los datos y relaciones preexistentes.
