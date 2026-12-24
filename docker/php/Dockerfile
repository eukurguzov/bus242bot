FROM php:8.5-fpm

# Match www-data to your host user so bind-mounted files are writable
ARG WWW_UID=1000
ARG WWW_GID=1000

# Install system dependencies & supervisor
RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    curl \
    libpng-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libpq-dev \
    zip \
    unzip \
    supervisor \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-install pdo_mysql pdo_pgsql mbstring exif pcntl bcmath gd zip

# Get latest Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Give www-data the same UID/GID as the host user (-o allows duplicate IDs, e.g. macOS gid 20)
RUN groupmod -o -g ${WWW_GID} www-data \
    && usermod -o -u ${WWW_UID} -g ${WWW_GID} www-data \
    && chown -R www-data:www-data /var/www

WORKDIR /var/www/html
