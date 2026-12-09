# Production image for Render (or any Docker host). Local development keeps using Laragon.
FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev libzip-dev libpng-dev libjpeg-dev libfreetype6-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql intl gd zip opcache \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Render routes traffic to $PORT (default 10000); Apache reads ${PORT} from the environment at start.
ENV PORT=10000
RUN sed -i 's/Listen 80/Listen ${PORT}/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/; s#DocumentRoot /var/www/html#DocumentRoot /app/web#' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /app/web>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/app.conf

# Production php.ini. EGPCS fills $_ENV from the host's environment variables, which the config reads.
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && printf 'variables_order = "EGPCS"\nexpose_php = Off\nupload_max_filesize = 4M\npost_max_size = 8M\nopcache.validate_timestamps = 0\n' > "$PHP_INI_DIR/conf.d/app.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-scripts --no-autoloader --prefer-dist

COPY . .
RUN composer dump-autoload --no-dev --optimize \
    && mkdir -p runtime web/assets \
    && chown -R www-data:www-data runtime web/assets
