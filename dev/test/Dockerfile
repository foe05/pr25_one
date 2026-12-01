# Testumgebung: PHP-CLI + WordPress 7.1.5 + WP-Testbibliothek (wordpress-develop 7.1.5)
ARG PHP_VERSION=8.4
FROM php:${PHP_VERSION}-cli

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

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN curl -fsSL -o /usr/local/bin/wp https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar \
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
