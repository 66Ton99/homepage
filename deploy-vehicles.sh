#!/usr/bin/env bash
# Deploy the vehicles wiki to nixos-micro.
#
#   ./deploy-vehicles.sh    build locally, rsync, migrate, reload
#
# Everything is built here, in `nix develop`, and shipped as files. The host is
# a micro VM with no general outbound internet, so it runs neither Composer nor
# npm — what arrives is what this shell produced.
#
# Migrations run before php-fpm is reloaded. Opcache on the host holds the old
# code until that reload, so the new schema is in place before the new code
# serves a single request.
#
# Secrets are never in this repository. The host reads them from
# /var/lib/vehicles/env, which homepage-infra's site.nix names and which is
# written by hand, once, on the host:
#
#   APP_ENV=prod
#   APP_SECRET=<32 random bytes, hex>
#   DATABASE_URL=mysql://vehicles:<password>@127.0.0.1:3306/vehicles?serverVersion=8.0&charset=utf8mb4
#   MAILER_DSN=smtp://<smtp-relay-host>:587
#   DEFAULT_URI=https://66ton99.org.ua

set -euo pipefail

HERE_EARLY="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# Re-enter through the flake if we are not already in it. The repository's rule
# is that nothing runs against a system PHP, and a deploy script is the worst
# place to discover that it did: composer would resolve against the wrong
# platform and ship a vendor tree the host cannot load.
if [ -z "${IN_NIX_SHELL:-}" ]; then
  exec nix develop "$HERE_EARLY" --command "${BASH_SOURCE[0]}" "$@"
fi

HOST=nixos-micro
APPROOT=/var/www/vehicles
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
APP="$HERE/src/vehicles"

echo "==> building (dependencies without dev, assets for production)"
cd "$APP"

# APP_ENV=prod for the whole build, not just for the host. Composer's
# post-install script clears the cache, and clearing the *dev* cache after
# --no-dev has removed the dev-only bundles is a fatal error every time.
export APP_ENV=prod

# --no-dev strips phpunit and phpstan out of the working tree, so a deploy
# would otherwise leave the checkout unable to run its own tests. Put them
# back on the way out, whether the deploy succeeded or not.
restore_dev_dependencies() {
  echo "==> restoring dev dependencies in the working tree"
  ( cd "$APP" && APP_ENV=dev composer install --no-interaction --quiet )
}
trap restore_dev_dependencies EXIT

composer install --no-dev --optimize-autoloader --classmap-authoritative --no-interaction
npm ci --no-audit --no-fund
npm run build

echo "==> rsync src/vehicles/ -> $HOST:$APPROOT"
# var/ is the application's own writable state and belongs to the host; .env.local
# would be a secret and does not exist here; node_modules is a build input.
rsync -az --delete \
  --exclude '.DS_Store' \
  --exclude '/var/' \
  --exclude '/node_modules/' \
  --exclude '/.env.local' \
  --exclude '/tests/' \
  --exclude '/.phpunit.cache/' \
  --rsync-path="sudo rsync" \
  "$APP/" "$HOST:$APPROOT/"

echo "==> ownership and writable state"
ssh "$HOST" "sudo install -d -o vehicles -g vehicles -m 0750 $APPROOT/var $APPROOT/var/cache $APPROOT/var/log $APPROOT/var/sources"
ssh "$HOST" "sudo chown -R vehicles:vehicles $APPROOT"

# There is no `php` on the host's PATH — it lives in the php-fpm pool's own
# package. And the environment file cannot be sourced: DATABASE_URL contains
# `&`, which a shell would read as an operator. Both are read the careful way.
console() {
  ssh "$HOST" "
    PHP=\$(sudo sh -c 'ls -1 /nix/store/*php-with-extensions*/bin/php | head -1')
    sudo -u vehicles bash -c '
      cd $APPROOT
      while IFS== read -r k v; do [ -n \"\$k\" ] && export \"\$k=\$v\"; done < /var/lib/vehicles/env
      exec '\"\$PHP\"' bin/console $*
    '"
}

echo "==> migrations, before the new code serves traffic"
console doctrine:migrations:migrate --no-interaction --allow-no-migration

echo "==> attribute registry"
console app:registry:sync

echo "==> seed vehicles (idempotent — unchanged fixtures append no revision)"
console app:import:fixture

echo "==> warm the cache, then reload"
console cache:clear
ssh "$HOST" "sudo systemctl reload phpfpm-vehicles"

echo "==> smoke test"
# The static site and Passly are in this list on purpose: this deployment
# touches a host that also fronts a password manager, and "the wiki is up" is
# not the question worth answering.
for url in \
  https://66ton99.org.ua/ \
  https://66ton99.org.ua/uk \
  https://66ton99.org.ua/awg-to-amps \
  https://66ton99.org.ua/robots.txt \
  https://66ton99.org.ua/sitemap.xml \
  https://66ton99.org.ua/vehicles \
  https://66ton99.org.ua/uk/vehicles \
  https://66ton99.org.ua/vehicles/irc_top \
  https://66ton99.org.ua/uk/vehicles/irc_top \
  https://66ton99.org.ua/vehicles/ktm/freeride-e-2027 \
  https://66ton99.org.ua/uk/vehicles/stark/varg-ex-2025 \
  https://66ton99.org.ua/vehicles/compare?a=ktm/freeride-e-2027\&b=stark/varg-ex-2025 \
  https://66ton99.org.ua/vehicles/api/v1/vehicles \
  https://66ton99.org.ua/vehicles/sitemap.xml \
  https://pass.66ton99.org.ua/
do
  printf '  %-64s %s\n' "${url#https://}" \
    "$(curl -sS -o /dev/null -w '%{http_code}' "$url")"
done

echo "done."
