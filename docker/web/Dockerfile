FROM php:8.3-apache

# Extension PDO pour MySQL ; zip et git pour que Composer puisse installer les outils de test
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev \
    && docker-php-ext-install pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Configuration PHP de production et site Apache servi depuis app/public
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY php.ini $PHP_INI_DIR/conf.d/zz-notation.ini
COPY site.conf /etc/apache2/sites-available/000-default.conf
RUN a2enmod headers \
    && echo "ServerTokens Prod\nServerSignature Off" > /etc/apache2/conf-available/securite.conf \
    && a2enconf securite

WORKDIR /var/www/app
