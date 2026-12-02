# Control de Asistencia

## Actualizar el servidor de producción

Conéctate al servidor por SSH y ejecuta los siguientes comandos en este orden:

```bash
cd /var/www/html/cda

git pull --ff-only origin main
composer install --no-dev --optimize-autoloader --no-interaction
npm ci
npm run build
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
```

El parámetro `--ff-only` evita crear un merge accidental durante la actualización. El parámetro `--force` permite ejecutar las migraciones en el entorno de producción.

### Verificación

Después de actualizar, confirma el estado de la aplicación:

```bash
php artisan about
php artisan migrate:status
```

También conviene abrir la aplicación y comprobar el inicio de sesión, el panel administrativo y los archivos CSS y JavaScript compilados.

### Modo de mantenimiento opcional

Si la actualización incluye migraciones extensas o cambios incompatibles durante el despliegue, activa el modo de mantenimiento antes de actualizar:

```bash
cd /var/www/html/cda
php artisan down
```

Al terminar correctamente todos los pasos, vuelve a habilitar la aplicación:

```bash
php artisan up
```

No cierres la sesión SSH sin ejecutar `php artisan up` cuando hayas activado el modo de mantenimiento.

# como actualizar

git pull origin main
composer install --no-dev --optimize-autoloader

npm ci
npm run build

php artisan migrate 


php artisan optimize:clear
php artisan optimize
