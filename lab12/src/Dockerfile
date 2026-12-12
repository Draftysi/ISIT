ARG PHP_BASE=php:8.4-cli
FROM ${PHP_BASE}

RUN if ! php -m | grep -qx redis; then \
    apt-get update && \
    apt-get install -y --no-install-recommends libpq-dev libcurl4-openssl-dev libonig-dev $PHPIZE_DEPS && \
    docker-php-ext-install -j2 pdo_pgsql && \
    (php -m | grep -qx curl || docker-php-ext-install -j2 curl) && \
    (php -m | grep -qx mbstring || docker-php-ext-install -j2 mbstring) && \
    pecl install redis-6.3.0 && \
    docker-php-ext-enable redis && \
    rm -rf /var/lib/apt/lists/*; \
    fi

RUN php -m | grep -qx pcntl || docker-php-ext-install -j2 pcntl

WORKDIR /work/app
CMD ["php", "-S", "0.0.0.0:8000", "-t", "public"]
