FROM php:8.5-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends \
      git unzip libzip-dev libicu-dev \
      libjpeg62-turbo-dev libpng-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install pdo_mysql zip intl bcmath gd exif \
 && rm -rf /var/lib/apt/lists/*

RUN { \
      echo 'error_reporting = E_ALL & ~E_DEPRECATED'; \
      echo 'display_errors = Off'; \
      echo 'log_errors = On'; \
    } > /usr/local/etc/php/conf.d/zz-errors.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
