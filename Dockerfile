FROM php:8.3-cli

# system deps and PHP extensions Laravel + dompdf need (mbstring, gd, sqlite, zip, bcmath)
RUN apt-get update && apt-get install -y \
      libzip-dev libonig-dev libpng-dev libjpeg-dev libfreetype-dev libxml2-dev unzip git \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo pdo_sqlite zip mbstring gd bcmath \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY . .

RUN composer install --no-dev --optimize-autoloader --no-interaction \
    && cp -n .env.example .env \
    && touch database/database.sqlite \
    && php artisan key:generate --force

ENV APP_ENV=production
ENV APP_DEBUG=false

EXPOSE 8080
CMD php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=${PORT:-8080}
