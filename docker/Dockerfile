# A small WordPress server like the ones agencies manage: Apache, WP-CLI and SSH.
# For the local demo only.
FROM wordpress:6-php8.3-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends openssh-server mariadb-client less zip \
 && rm -rf /var/lib/apt/lists/* \
 && curl -fsSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
 && chmod +x /usr/local/bin/wp \
 && mkdir -p /run/sshd /home/www-data/.ssh \
 && usermod -d /home/www-data -s /bin/bash www-data \
 && usermod -p '*' www-data \
 && chown -R www-data:www-data /home/www-data && chmod 700 /home/www-data/.ssh \
 && printf 'PasswordAuthentication no\nPermitRootLogin no\nAllowUsers www-data\n' > /etc/ssh/sshd_config.d/fleet.conf

COPY plugins /opt/fleet-plugins
COPY mu-plugin.php /opt/fleet-mu-plugin.php
COPY start.sh /usr/local/bin/fleet-start
RUN sed -i 's/\r$//' /usr/local/bin/fleet-start && chmod +x /usr/local/bin/fleet-start

ENTRYPOINT ["fleet-start"]
