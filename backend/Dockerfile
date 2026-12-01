FROM php:8.4-cli

RUN apt-get update \
    && apt-get install --no-install-recommends -y libpq-dev \
    && docker-php-ext-install pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /aplicacao

COPY . /aplicacao

CMD ["php", "-S", "0.0.0.0:8080", "-t", "public"]
