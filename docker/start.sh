#!/usr/bin/env bash
# Installs WordPress on the first start, then runs SSH and Apache.
set -euo pipefail
cd /var/www/html
as_wp() { runuser -u www-data -- env HOME=/home/www-data "$@"; }

# Bind-mounted files have the wrong owner for sshd, so the key is copied in.
if [ -s "/keys/$SITE_KEY.pub" ]; then
  install -o www-data -g www-data -m 600 "/keys/$SITE_KEY.pub" /home/www-data/.ssh/authorized_keys
else
  echo "No SSH key for $SITE_KEY: run 'php artisan fleet:demo', then restart this container."
fi

if [ ! -f wp-config.php ]; then
  cp -a /usr/src/wordpress/. . && rm -f wp-config-docker.php && chown -R www-data:www-data .
  # A real wp-config.php: the image's own one reads variables that SSH sessions do not have.
  until as_wp wp config create --dbname="$DB_NAME" --dbuser=root --dbpass="$DB_PASSWORD" --dbhost=db --force; do sleep 2; done
fi

if ! as_wp wp core is-installed 2>/dev/null; then
  until as_wp wp db create 2>/dev/null || as_wp wp db check >/dev/null 2>&1; do sleep 2; done
  as_wp wp core install --url="$SITE_URL" --title="$SITE_TITLE" --admin_user=admin --admin_password=admin --admin_email=admin@example.com --skip-email
  mkdir -p wp-content/mu-plugins && cp /opt/fleet-mu-plugin.php wp-content/mu-plugins/fleet-demo.php
  for plugin in fleet-demo-safe fleet-demo-broken; do
    cp -r "/opt/fleet-plugins/$plugin" "wp-content/plugins/$plugin"
    # The "new" release that WordPress will offer as an update.
    mkdir -p "/tmp/new/$plugin" && cp "/opt/fleet-plugins/$plugin/new-version.txt" "/tmp/new/$plugin/$plugin.php"
    (cd /tmp/new && zip -qr "/opt/$plugin.zip" "$plugin")
    rm "wp-content/plugins/$plugin/new-version.txt"
  done
  chown -R www-data:www-data wp-content
  as_wp wp plugin activate fleet-demo-safe fleet-demo-broken
  # Real plugins in old versions, so there is something real to update.
  as_wp wp plugin install classic-widgets --version=0.2 --activate || true
  as_wp wp plugin install contact-form-7 --version=5.9 --activate || true
fi

/usr/sbin/sshd
exec apache2-foreground
