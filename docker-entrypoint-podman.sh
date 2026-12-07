#!/bin/sh
set -eu

# Solo normalizamos los directorios base de artefactos sin recorrer recursivamente
# miles de comprobantes existentes en cada arranque del contenedor.
root=/var/www/html/storage/app/private/facturacion
mkdir -p "$root/pdf" "$root/xml" "$root/cdr" "$root/zip" "$root/logo"
chown www-data:www-data "$root" "$root/pdf" "$root/xml" "$root/cdr" "$root/zip" "$root/logo"
chmod 750 "$root" "$root/pdf" "$root/xml" "$root/cdr" "$root/zip" "$root/logo"

exec "$@"
