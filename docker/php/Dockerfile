FROM php:8.4-fpm

# Instalación de dependencias críticas y modernas
RUN apt-get update && apt-get install -y \
    libpng-dev libjpeg-dev libfreetype6-dev \
    libzip-dev libicu-dev libxml2-dev \
    zip unzip git curl \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-configure intl \
    && docker-php-ext-install gd pdo pdo_mysql zip intl bcmath soap pcntl sockets

# Composer oficial
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Configuración de usuario para evitar problemas de permisos (www-data)
WORKDIR /var/www/html

EXPOSE 9000
CMD ["php-fpm"]