#!/bin/sh
set -e
cd /var/www/html
case "${CB_ROLE:-web}" in
  worker)   # always-on scheduler: same every-minute rhythm as Windows Task Scheduler
    while true; do php cron/expire_bookings.php || echo "scheduled run failed" >&2; sleep 60; done ;;
  cron)     # one run then exit, for Railway Cron
    exec php cron/expire_bookings.php ;;
esac
# the volume starts empty and owned by root
mkdir -p uploads/avatars uploads/proofs uploads/qr
chown -R www-data:www-data uploads
PORT="${PORT:-8080}"
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
# guard against "More than one MPM loaded"
a2dismod -f mpm_event mpm_worker >/dev/null 2>&1 || true
a2enmod mpm_prefork >/dev/null 2>&1 || true
exec apache2-foreground
