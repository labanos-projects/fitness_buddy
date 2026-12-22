# Workout composer and exercise pictures (php/) as a container on Google Cloud Run. Same pattern as the di repo.
FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev \
 && rm -rf /var/lib/apt/lists/* \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install gd mbstring \
 && a2enmod headers remoteip \
 && { echo 'Listen ${PORT}'; } > /etc/apache2/ports.conf \
 && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/' /etc/apache2/sites-available/000-default.conf \
 && { \
      echo '<Directory /var/www/html>'; \
      echo '  AllowOverride None'; \
      echo '  Options -Indexes'; \
      echo '</Directory>'; \
      echo 'RemoteIPHeader X-Forwarded-For'; \
      echo 'ServerTokens Prod'; \
      echo 'ServerSignature Off'; \
      echo 'RedirectMatch 302 ^/$ https://fitnessbuddy.labanos.dk/'; \
    } > /etc/apache2/conf-enabled/fitness-buddy.conf \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
 && { echo 'memory_limit = 256M'; echo 'max_execution_time = 160'; echo 'expose_php = Off'; \
      echo 'post_max_size = 64K'; } > "$PHP_INI_DIR/conf.d/fitness-buddy.ini"

ENV PORT=8080 FILES_DIR=/data
COPY php/ /var/www/html/
