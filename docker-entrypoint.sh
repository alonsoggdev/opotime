#!/bin/sh
set -e

mkdir -p /var/www/html/writable/logs
cron
exec apache2-foreground
