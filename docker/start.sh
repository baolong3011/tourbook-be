#!/bin/sh
set -eu
cd /var/www/html
# Existing installations must not wait for TiDB before Apache can listen.
# Only enable this for the first deployment to a new database. media.php
# already runs preflight before provisioning the public media table.
if [ "${TOURBOOK_INIT_MEDIA:-0}" = "1" ]; then
    php docker/media.php
else
    php docker/preflight.php
fi
apache2ctl -t
# Do not delay the health endpoint while TiDB opens a connection.
php docker/booking-history.php &
php docker/ai-usage.php &
exec apache2-foreground
