#!/usr/bin/env bash
# Install the local WordPress and activate Bobuild when the plugin file exists.
set -euo pipefail

cd /var/www/html

echo "Waiting for WordPress files..."
for _ in $(seq 1 60); do
  if [[ -f wp-includes/version.php ]]; then
    break
  fi
  sleep 2
done

if [[ ! -f wp-includes/version.php ]]; then
  echo "WordPress files did not appear. Start the stack with: docker compose up -d" >&2
  exit 1
fi

echo "Waiting for the database..."
ready=0
for _ in $(seq 1 30); do
  if wp db check >/dev/null 2>&1; then
    ready=1
    break
  fi
  sleep 2
done

if [[ "${ready}" -ne 1 ]]; then
  echo "The database did not become ready." >&2
  exit 1
fi

if ! wp core is-installed >/dev/null 2>&1; then
  wp core install \
    --url="${WORDPRESS_URL:-http://localhost:8080}" \
    --title="Bobuild" \
    --admin_user="${WORDPRESS_ADMIN_USER:-admin}" \
    --admin_password="${WORDPRESS_ADMIN_PASSWORD:-admin}" \
    --admin_email="${WORDPRESS_ADMIN_EMAIL:-admin@example.com}" \
    --skip-email
fi

if [[ -f wp-content/plugins/bobuild/bobuild.php ]]; then
  wp plugin activate bobuild
  echo "Bobuild is active."
else
  echo "WordPress is installed. bobuild.php is not in this checkout yet, so there is no plugin to activate."
fi

echo "Open ${WORDPRESS_URL:-http://localhost:8080}"
echo "Admin user: ${WORDPRESS_ADMIN_USER:-admin}"
