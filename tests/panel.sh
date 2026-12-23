#!/usr/bin/env bash
# Starts a throwaway panel in Docker with this plugin installed, for the end-to-end tests.
#   tests/panel.sh up|sync|down
set -euo pipefail
export MSYS_NO_PATHCONV=1

name="${PANEL_NAME:-mcp-connect-test}"
port="${PANEL_PORT:-8099}"
image="${PANEL_IMAGE:-ghcr.io/pelican/panel:latest}"
root="$(cd "$(dirname "$0")/.." && pwd)"
target=/var/www/html/plugins/mcp-connect
packs=minecraft-resourcepack-provider
packs_commit=00f7fc8dc1529f9d62f3d10f8c76bd840e8b7110

sync() {
    # A copy, because the panel writes the state of the plugin into its plugin.json. Later calls keep that file.
    docker exec "$name" sh -c "mkdir -p $target && cd $target && rm -rf config database lang resources src"
    tar -C "$root" -cf - config database lang resources src "$@" | docker exec -i "$name" tar -C "$target" -xf -
    docker exec "$name" chown -R www-data:www-data "$target"
}

case "${1:-}" in
    up)
        docker rm -f "$name" >/dev/null 2>&1 || true
        docker run -d --name "$name" -p "127.0.0.1:$port:$port" --add-host host.docker.internal:host-gateway \
            -e APP_URL="http://localhost:$port" -e APP_ENV=local -e APP_INSTALLED=true -e DB_CONNECTION=sqlite \
            -e CACHE_STORE=file -e SESSION_DRIVER=file -e QUEUE_CONNECTION=sync -e MAIL_MAILER=log \
            "$image" >/dev/null
        for _ in $(seq 60); do curl -fs "http://localhost:$port/up" >/dev/null && break; sleep 1; done
        docker exec -u www-data "$name" php artisan db:seed --force >/dev/null
        sync plugin.json
        tar -C "$root/tests/fixtures" -cf - mcp-example | docker exec -i "$name" tar -C /var/www/html/plugins -xf -
        # The plugin that ResourcePackTools works with, at a fixed commit.
        curl -fsSL "https://github.com/FreshDoktor/Pelican-RessourcePack-Provider/archive/$packs_commit.tar.gz" \
            | docker exec -i "$name" sh -c "mkdir plugins/$packs && tar -xzf - --strip-components=1 -C plugins/$packs"
        docker exec -u www-data "$name" php artisan p:plugin:install mcp-connect
        docker exec -u www-data "$name" php artisan p:plugin:install mcp-example
        docker exec -u www-data "$name" php artisan p:plugin:install "$packs"
        ;;
    sync) sync ;;
    down) docker rm -f "$name" ;;
    *) echo "usage: $0 up|sync|down" >&2; exit 2 ;;
esac
