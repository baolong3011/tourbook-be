#!/bin/sh
set -eu
cd /var/www/html
php docker/preflight.php
apache2ctl -t
exec apache2-foreground
