#!/usr/bin/env bash
#
# Despliegue de OpoTime (Plesk → Git → "Acciones de despliegue adicionales").
#
#   1. Instala las dependencias PHP de producción (composer) y aplica las
#      migraciones pendientes de la base de datos (php spark deploy:migrate).
#   2. Compila el frontend (Vite) y lo publica en public/app/ (https://opotime.com/app/).
#
# Requisitos en el servidor:
#   - Extensión Node.js de Plesk (o node/npm en el PATH).
#   - frontend/.env.production con VITE_API_URL y VITE_GOOGLE_CLIENT_ID.
#     Está en el .gitignore: se crea una sola vez a mano y el pull no lo toca.
#
# Variables opcionales:
#   PHP_BIN    directorio con php (si no se indica se busca en /opt/plesk/php)
#   NODE_BIN   directorio con node y npm (si no se indica se busca en /opt/plesk/node)
#   SKIP_PHP=1 saltarse composer y las migraciones
#   SKIP_MIGRATE=1 saltarse solo las migraciones
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT"

log() { printf '\n==> %s\n' "$*"; }
die() { printf '\nERROR: %s\n' "$*" >&2; exit 1; }

# ---------------------------------------------------------------------------
# 1. Backend (PHP)
# ---------------------------------------------------------------------------
if [ "${SKIP_PHP:-0}" != "1" ]; then
  # Localizar PHP (composer es un script PHP y falla si `php` no está en el PATH):
  # PHP_BIN > PATH actual > última versión de /opt/plesk/php
  if [ -n "${PHP_BIN:-}" ]; then
    export PATH="$PHP_BIN:$PATH"
  elif ! command -v php >/dev/null 2>&1; then
    PLESK_PHP="$(ls -d /opt/plesk/php/*/bin 2>/dev/null | sort -V | tail -n 1 || true)"
    [ -n "$PLESK_PHP" ] && export PATH="$PLESK_PHP:$PATH"
  fi
  command -v php >/dev/null 2>&1 || die "No se encuentra php. Define PHP_BIN (p. ej. PHP_BIN=/opt/plesk/php/8.2/bin) o usa SKIP_PHP=1."
  php -r 'exit(PHP_VERSION_ID >= 80200 ? 0 : 1);' || die "Se necesita PHP >= 8.2 y el PATH usa $(php -v | head -n 1). Define PHP_BIN."

  if command -v composer >/dev/null 2>&1; then
    log "Composer: instalando dependencias de producción (PHP $(php -r 'echo PHP_VERSION;'))"
    composer install --no-dev --optimize-autoloader --no-interaction
  else
    echo "AVISO: composer no está en el PATH, se omite (usa SKIP_PHP=1 para silenciar)."
  fi

  # Migraciones: antes del frontend, para que la app nueva encuentre ya sus tablas.
  # Usa la base de datos del .env del servidor. Si falla, el despliegue se detiene.
  if [ "${SKIP_MIGRATE:-0}" != "1" ]; then
    log "Base de datos: aplicando migraciones pendientes"
    php spark deploy:migrate || die "Las migraciones han fallado. Revisa el error de arriba; el frontend no se ha publicado."
  fi
fi

# ---------------------------------------------------------------------------
# 2. Frontend (Vite → public/app/)
# ---------------------------------------------------------------------------
# Localizar Node: NODE_BIN > PATH actual > última versión de la extensión de Plesk
if [ -n "${NODE_BIN:-}" ]; then
  export PATH="$NODE_BIN:$PATH"
elif ! command -v npm >/dev/null 2>&1; then
  PLESK_NODE="$(ls -d /opt/plesk/node/*/bin 2>/dev/null | sort -V | tail -n 1 || true)"
  [ -n "$PLESK_NODE" ] && export PATH="$PLESK_NODE:$PATH"
fi
command -v npm >/dev/null 2>&1 || die "No se encuentra npm. Instala la extensión Node.js de Plesk o define NODE_BIN."

[ -f "$ROOT/frontend/.env.production" ] || die "Falta frontend/.env.production (VITE_API_URL y VITE_GOOGLE_CLIENT_ID). Créalo una vez en el servidor."

log "Frontend: node $(node -v), npm $(npm -v)"
cd "$ROOT/frontend"

log "Frontend: instalando dependencias"
npm ci --no-audit --no-fund

log "Frontend: compilando"
npm run build

[ -f dist/index.html ] || die "El build no ha generado dist/index.html"

# Publicar sin dejar la app a medias: copiar a una carpeta temporal y cambiarla de golpe.
# cp -a incluye el .htaccess oculto (fallback de la SPA).
log "Frontend: publicando en public/app/"
cd "$ROOT/public"
rm -rf app.new app.old
cp -a "$ROOT/frontend/dist" app.new
[ -d app ] && mv app app.old
mv app.new app
rm -rf app.old

[ -f app/.htaccess ] || echo "AVISO: public/app/.htaccess no existe; las rutas internas de la SPA darán 404 al recargar."

log "Despliegue terminado"
