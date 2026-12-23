#!/usr/bin/env bash
# Starts a throwaway panel in Docker with this plugin installed, for the end-to-end tests.
#   tests/panel.sh up|sync|down
# PANEL_DB chooses the database: sqlite (default), pgsql or mariadb.
set -euo pipefail
export MSYS_NO_PATHCONV=1

name="${PANEL_NAME:-mcp-connect-test}"
port="${PANEL_PORT:-8099}"
db="${PANEL_DB:-sqlite}"
image="${PANEL_IMAGE:-ghcr.io/pelican/panel:latest}"
root="$(cd "$(dirname "$0")/.." && pwd)"
target=/var/www/html/plugins/mcp-connect
packs=minecraft-resourcepack-provider
packs_commit=00f7fc8dc1529f9d62f3d10f8c76bd840e8b7110

remove() {
    docker rm -fv "$name" "$name-db" >/dev/null 2>&1 || true
    docker network rm "$name" >/dev/null 2>&1 || true
}

# Starts the database and waits until it answers over the network, not only during its own setup.
database() {
    case "$db" in
        sqlite) return ;;
        pgsql)
            docker run -d --name "$name-db" --network "$name" -e POSTGRES_DB=panel -e POSTGRES_USER=panel -e POSTGRES_PASSWORD=panel postgres:17-alpine >/dev/null
            ready=(pg_isready -h "$name-db" -U panel) ;;
        mariadb)
            docker run -d --name "$name-db" --network "$name" -e MARIADB_DATABASE=panel -e MARIADB_USER=panel -e MARIADB_PASSWORD=panel -e MARIADB_RANDOM_ROOT_PASSWORD=1 mariadb:11 >/dev/null
            ready=(mariadb -h "$name-db" -upanel -ppanel -e 'select 1' panel) ;;
        *) echo "unknown PANEL_DB: $db" >&2; exit 2 ;;
    esac
    for _ in $(seq 60); do docker exec "$name-db" "${ready[@]}" >/dev/null 2>&1 && return; sleep 1; done
    echo "the database did not start" >&2; exit 1
}

sync() {
    # A copy, because the panel writes the state of the plugin into its plugin.json. Later calls keep that file.
    docker exec "$name" sh -c "mkdir -p $target && cd $target && rm -rf config database lang resources src"
    tar -C "$root" -cf - config database lang resources src "$@" | docker exec -i "$name" tar -C "$target" -xf -
    docker exec "$name" chown -R www-data:www-data "$target"
}

case "${1:-}" in
    up)
        remove
        docker network create "$name" >/dev/null
        database
        docker run -d --name "$name" --network "$name" -p "127.0.0.1:$port:$port" --add-host host.docker.internal:host-gateway \
            -e APP_URL="http://localhost:$port" -e APP_ENV=local -e APP_INSTALLED=true -e DB_CONNECTION="$db" \
            $([ "$db" = sqlite ] || echo "-e DB_HOST=$name-db -e DB_DATABASE=panel -e DB_USERNAME=panel -e DB_PASSWORD=panel") \
            $([ "$db" != pgsql ] || echo "-e DB_PORT=5432") $([ "$db" != mariadb ] || echo "-e DB_PORT=3306") \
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
    down) remove ;;
    *) echo "usage: $0 up|sync|down" >&2; exit 2 ;;
esac
