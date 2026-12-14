# Stage 1: Kompilasi Tailwind CSS v4 + Flowbite secara otomatis saat build
FROM node:22-alpine AS css-builder

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN npm run css:build

# Stage 2: Runtime PHP 8.3 + Apache + Ekstensi PostgreSQL & Dompdf
FROM php:8.3-apache-bookworm

# Update & upgrade paket keamanan OS + install ekstensi PostgreSQL, GD, dan Mbstring (untuk Dompdf) + Composer
RUN apt-get update && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends \
        libpq-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libonig-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_pgsql gd mbstring \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Gunakan php.ini-production & sembunyikan informasi versi PHP/Apache dari header publik
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini" \
    && echo "expose_php = Off" >> "$PHP_INI_DIR/conf.d/security.ini" \
    && printf "ServerTokens Prod\nServerSignature Off\n" > /etc/apache2/conf-available/security-custom.conf \
    && a2enconf security-custom

# Aktifkan mod_rewrite Apache agar routing .htaccess berfungsi
RUN a2enmod rewrite

# Pastikan Apache mengizinkan AllowOverride All
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf

WORKDIR /var/www/html

# Salin seluruh kode proyek ke dalam web root Apache
COPY . /var/www/html/

# Salin hasil kompilasi Tailwind CSS terbaru dari stage css-builder
COPY --from=css-builder /app/assets/css/style.css /var/www/html/assets/css/style.css

# Pasang dependensi PHP (termasuk Dompdf) tanpa dev dependencies
RUN composer install --no-dev --optimize-autoloader --no-interaction

# Atur ownership ke www-data
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80
CMD ["apache2-foreground"]
