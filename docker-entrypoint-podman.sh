#!/bin/sh
set -eu

# Solo normalizamos los directorios base de artefactos sin recorrer recursivamente
# miles de comprobantes existentes en cada arranque del contenedor.
root=/var/www/html/storage/app/private/facturacion
certs=/var/www/html/storage/app/private/certificates
mkdir -p "$root/logo" "$root/operations" "$certs" /var/www/html/storage/framework/cache /var/www/html/storage/framework/sessions /var/www/html/storage/framework/views /var/www/html/storage/logs
chown -R www-data:www-data /var/www/html/storage/framework /var/www/html/storage/logs
chown www-data:www-data "$root" "$root/logo" "$root/operations" "$certs"
chmod 750 "$root" "$root/logo" "$root/operations" "$certs"

exec "$@"
