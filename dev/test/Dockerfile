# Testumgebung: PHP-CLI + WordPress 7.1.5 + WP-Testbibliothek (wordpress-develop 7.1.5)
#
# Gepinnt auf die bisher benutzten Staende (Version + Digest der lokal verwendeten Images, 02.12.2026):
# php:8.4-cli war 8.4.28, php:7.4-cli war 7.4.33, composer:2 war 2.11.3, WP-CLI-Phar war 3.0.1.
# Auswahl der PHP-Basis per Build-Argument PHP_VERSION (8.4 | 7.4), wie bisher aus compose.test.yml.
ARG PHP_VERSION=8.4
FROM php:8.4.28-cli@sha256:150f2510d8d74a01a9dffa2fcaf1ec59050b9b8d6cf5c29ffa32b668f4fa0f01 AS php-8.4
FROM php:7.4.33-cli@sha256:620a6b9f4d4feef2210026172570465e9d0c1de79766418d3affd09190a7fda5 AS php-7.4
FROM php-${PHP_VERSION}

ARG WP_VERSION=7.1.5

# php:7.4 basiert auf Debian bullseye (EOL): Paketquellen liegen auf archive.debian.org.
RUN if grep -q bullseye /etc/os-release; then \
      sed -i 's|deb.debian.org|archive.debian.org|g; s|security.debian.org|archive.debian.org|g; /bullseye-updates/d' /etc/apt/sources.list; \
      echo 'Acquire::Check-Valid-Until "false";' > /etc/apt/apt.conf.d/99archive; \
    fi \
 && apt-get update \
 && apt-get install -y --no-install-recommends git unzip libzip-dev curl ca-certificates \
 && docker-php-ext-install mysqli zip \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11.3@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365 /usr/bin/composer /usr/local/bin/composer

# WP-CLI 3.0.1 (Release-Phar, sha256 identisch mit dem bisher von gh-pages geladenen Phar)
RUN curl -fsSL -o /usr/local/bin/wp https://github.com/wp-cli/wp-cli/releases/download/v3.0.1/wp-cli-3.0.1.phar \
 && echo "9fa301a5a49818abc77f5a0c70656978487cefc53150c1abc3ac2562d733a161  /usr/local/bin/wp" | sha256sum -c - \
 && chmod +x /usr/local/bin/wp

# WordPress-Core
RUN mkdir -p /wp/core \
 && curl -fsSL https://wordpress.org/wordpress-${WP_VERSION}.tar.gz | tar -xz -C /wp/core --strip-components=1

# WP-Testbibliothek (nur includes, data und Beispiel-Konfiguration)
RUN git clone --depth 1 --branch ${WP_VERSION} --filter=blob:none --sparse https://github.com/WordPress/wordpress-develop.git /tmp/wpd \
 && cd /tmp/wpd && git sparse-checkout set --no-cone /tests/phpunit/includes /tests/phpunit/data /wp-tests-config-sample.php \
 && mkdir -p /wp/tests \
 && cp -r tests/phpunit/includes tests/phpunit/data /wp/tests/ \
 && cp wp-tests-config-sample.php /wp/tests/wp-tests-config-sample.php \
 && rm -rf /tmp/wpd

COPY wp-tests-config.php /wp/tests/wp-tests-config.php

# Eingefrorene Uhr fuer PHPUnit (R8): bin/test.sh setzt LD_PRELOAD=/usr/local/lib/libfaketime.so.1
# nur fuer den phpunit-Aufruf. Fester Pfad, weil Debian die Bibliothek unter dem Arch-Triplet ablegt.
RUN apt-get update \
 && apt-get install -y --no-install-recommends libfaketime \
 && ln -s "$(dpkg -L libfaketime | grep '/libfaketime\.so\.1$')" /usr/local/lib/libfaketime.so.1 \
 && test -e /usr/local/lib/libfaketime.so.1 \
 && rm -rf /var/lib/apt/lists/*

WORKDIR /repo

# Container laeuft als Host-Benutzer: WP schreibt zur Laufzeit nach wp-content/uploads.
RUN mkdir -p /wp/core/wp-content/uploads && chmod -R a+rwX /wp/core/wp-content /wp/tests
