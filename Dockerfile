FROM php:8.3-apache
RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev \
 && docker-php-ext-configure gd --with-jpeg --with-webp \
 && docker-php-ext-install -j"$(nproc)" pdo_mysql gd \
 && rm -rf /var/lib/apt/lists/*
RUN a2enmod rewrite remoteip setenvif headers \
 && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/zz-courtbook.ini"
COPY docker/apache.conf /etc/apache2/conf-available/courtbook.conf
COPY docker/entrypoint.sh /usr/local/bin/courtbook-entrypoint
RUN a2enconf courtbook \
 && sed -i 's/\r$//' /usr/local/bin/courtbook-entrypoint \
 && chmod +x /usr/local/bin/courtbook-entrypoint
COPY . /var/www/html/
RUN rm -rf /var/www/html/docker
ENV CB_REQUIRE_ENV=1 TZ=Asia/Manila
ENTRYPOINT ["courtbook-entrypoint"]
