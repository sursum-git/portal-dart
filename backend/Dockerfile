FROM php:8.4-cli

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

RUN apt-get update \
    && apt-get install --no-install-recommends -y git libicu-dev libpq-dev libsqlite3-dev unzip \
    && docker-php-ext-install intl \
    && docker-php-ext-install pdo_pgsql \
    && if ! php -m | grep -qx pdo_sqlite; then docker-php-ext-install pdo_sqlite; fi \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /aplicacao

COPY . /aplicacao

CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
