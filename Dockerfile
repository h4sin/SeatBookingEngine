FROM php:8.4-fpm-alpine

# Cài đặt các gói hệ thống cần thiết cho PostgreSQL, GD, Zip, Intl và Reverb

RUN apk add --no-cache bash curl git unzip icu-dev libpq-dev libzip-dev libpng-dev libjpeg-turbo-dev freetype-dev oniguruma-dev linux-headers $PHPIZE_DEPS

# Cài đặt PHP extensions

RUN docker-php-ext-configure gd --with-freetype --with-jpeg && docker-php-ext-install -j$(nproc) pdo pdo_pgsql pgsql intl zip gd bcmath pcntl sockets opcache

# Cài đặt Composer

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Cấu hình tối ưu PHP-FPM & OPcache cơ bản

RUN { echo 'opcache.enable=1'; echo 'opcache.validate_timestamps=1'; echo 'opcache.revalidate_freq=2'; echo 'memory_limit=256M'; echo 'upload_max_filesize=20M'; echo 'post_max_size=20M'; } > /usr/local/etc/php/conf.d/custom.ini

EXPOSE 9000

CMD ["php-fpm"]
