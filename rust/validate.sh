#!/usr/bin/env bash
# Ejecutar como usuario normal en un checkout de pruebas desechable.
set -euo pipefail
cd "$(dirname "$0")/.."
[[ ! -e .env && ! -e bootstrap/cache/config.php ]] || { echo 'Usar checkout aislado sin .env ni configuración cacheada'; exit 1; }
export APP_ENV=testing APP_DEBUG=false APP_KEY="base64:$(openssl rand -base64 32)"
export DB_HOST=127.0.0.1 DB_PORT=3399 DB_CONNECTION=mysql DB_DATABASE=sistoficiolibertades_test
export DB_USERNAME=runner DB_PASSWORD="$(openssl rand -hex 18)" MAIL_MAILER=array
export CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync
unset TOP_RUST_READS DB_URL DATABASE_URL DB_SOCKET DB_READ_HOST DB_WRITE_HOST
work=$(mktemp -d)
cleanup(){
    if [[ -n ${server:-} ]]; then kill "$server" 2>/dev/null || true; wait "$server" || true; fi
    rm -rf "$work"
    if [[ -n ${created:-} ]]; then rm -f .env.testing; fi
}
trap cleanup EXIT
if [[ ! -e .env.testing ]]; then touch .env.testing; created=1; fi
(
    cd rust
    cargo fmt --check
    cargo clippy --locked --all-targets -- -D warnings
    cargo test --locked
    cargo build --locked
)
./vendor/bin/pint --test
python rust/tests/routes.py
base=${MARIADB_BASE:-/usr}
reader=$(openssl rand -hex 18)
cat >"$work/init.sql" <<SQL
CREATE DATABASE sistoficiolibertades_test;
CREATE DATABASE top_e2e_test;
CREATE USER 'runner'@'127.0.0.1' IDENTIFIED BY '$DB_PASSWORD';
GRANT ALL ON sistoficiolibertades_test.* TO 'runner'@'127.0.0.1';
GRANT ALL ON top_e2e_test.* TO 'runner'@'127.0.0.1';
CREATE USER 'reader'@'127.0.0.1' IDENTIFIED BY '$reader';
GRANT SELECT ON top_e2e_test.* TO 'reader'@'127.0.0.1';
SQL
mariadb-install-db --no-defaults --basedir="$base" --datadir="$work/data" >"$work/init.log"
mariadbd --no-defaults --basedir="$base" --datadir="$work/data" --bind-address=127.0.0.1 --port="$DB_PORT" --socket='' --default-time-zone='+00:00' --pid-file="$work/db.pid" --init-file="$work/init.sql" >"$work/db.log" 2>&1 &
server=$!
export MYSQL_PWD="$DB_PASSWORD"
client=(mariadb --no-defaults -h127.0.0.1 -P"$DB_PORT" -urunner)
for _ in {1..60}; do
    kill -0 "$server"
    "${client[@]}" -e 'SELECT 1' >/dev/null 2>&1 && break
    sleep 0.25
done
"${client[@]}" -e 'SELECT 1'
./vendor/bin/pest tests/Feature/RustPublicReadsTest.php tests/Feature/CumpleanosTest.php tests/Feature/FrontOfficeListsTest.php tests/Feature/FrontOfficeTablesTest.php tests/Feature/TtyppPageTest.php tests/Unit/SecurityHeadersTest.php tests/Feature/Security/PublicTablesHardeningTest.php
export DB_DATABASE=top_e2e_test
php artisan migrate --no-interaction
"${client[@]}" "$DB_DATABASE" <rust/tests/fixtures.sql
export TOP_READ_URL="mysql://reader:$reader@127.0.0.1:$DB_PORT/$DB_DATABASE"
python rust/tests/e2e.py
