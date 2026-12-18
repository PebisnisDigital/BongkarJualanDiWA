#!/bin/sh
set -eu
tries=0
while ! php /opt/bongkarwa/migrate.php; do
  tries=$((tries+1))
  [ "$tries" -lt 24 ] || exit 1
  sleep 3
done
exec apache2-foreground
