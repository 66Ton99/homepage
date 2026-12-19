#!/usr/bin/env bash
# The restore drill, run against a throwaway MySQL rather than described.
#
#   ./bin/restore-drill.sh
#
# A backup nobody has restored is a hope. This dumps a seeded database, drops
# it, restores it, and then asks the application to render both seed vehicles
# in both languages from the restored data — because a database that comes back
# but renders nothing is a restore that did not work.
#
# It uses a container so it can be run on a laptop before it is run on the
# host. The procedure it performs is the one written out in homepage-infra's
# site.nix, step for step.

set -euo pipefail

HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
CONTAINER=${CONTAINER:-vehicles-restore-drill}
PORT=${PORT:-33399}
PASSWORD=drill
DUMP=$(mktemp -t vehicles-drill-XXXXXX).sql.gz

cleanup() {
  docker rm -f "$CONTAINER" >/dev/null 2>&1 || true
  rm -f "$DUMP"
}
trap cleanup EXIT

echo "==> MySQL 8.0, tuned the way site.nix tunes it"
docker run -d --name "$CONTAINER" \
  -e MYSQL_ROOT_PASSWORD="$PASSWORD" -e MYSQL_DATABASE=vehicles \
  -p "$PORT:3306" mysql:8.0 \
  --performance-schema=OFF --innodb-buffer-pool-size=64M >/dev/null

for _ in $(seq 1 60); do
  docker exec "$CONTAINER" mysqladmin ping -uroot -p"$PASSWORD" --silent >/dev/null 2>&1 && break
  sleep 1
done

export DATABASE_URL="mysql://root:${PASSWORD}@127.0.0.1:${PORT}/vehicles?serverVersion=8.0&charset=utf8mb4"
export APP_ENV=prod
export APP_SECRET=drill-only-not-a-secret

echo "==> migrations, registry, seeds"
php "$HERE/bin/console" doctrine:migrations:migrate --no-interaction -q
php "$HERE/bin/console" doctrine:schema:validate
php "$HERE/bin/console" app:registry:sync -q
mkdir -p "$HERE/var/sources"
[ -f "$HERE/var/sources/KTM-technical-specifications.pdf" ] || \
  printf 'stand-in for the KTM spec sheet\n' > "$HERE/var/sources/KTM-technical-specifications.pdf"
php "$HERE/bin/console" app:import:fixture -q

before=$(docker exec "$CONTAINER" mysql -uroot -p"$PASSWORD" -N -e \
  "SELECT CONCAT((SELECT COUNT(*) FROM vehicles.vehicle),'/',(SELECT COUNT(*) FROM vehicles.vehicle_spec_value));" 2>/dev/null)
echo "    vehicles/values before: $before"

echo "==> dump"
docker exec "$CONTAINER" mysqldump -uroot -p"$PASSWORD" --single-transaction --routines --events vehicles 2>/dev/null | gzip > "$DUMP"

echo "==> drop and recreate"
docker exec "$CONTAINER" mysql -uroot -p"$PASSWORD" -e "DROP DATABASE vehicles; CREATE DATABASE vehicles;" 2>/dev/null

echo "==> restore"
gzip -dc "$DUMP" | docker exec -i "$CONTAINER" mysql -uroot -p"$PASSWORD" vehicles 2>/dev/null

after=$(docker exec "$CONTAINER" mysql -uroot -p"$PASSWORD" -N -e \
  "SELECT CONCAT((SELECT COUNT(*) FROM vehicles.vehicle),'/',(SELECT COUNT(*) FROM vehicles.vehicle_spec_value));" 2>/dev/null)
echo "    vehicles/values after:  $after"

[ "$before" = "$after" ] || { echo "row counts differ"; exit 1; }

echo "==> and the part that actually matters: does it render?"
php "$HERE/bin/render-check.php"

echo "restore drill passed."
