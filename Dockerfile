FROM php:8.2-apache

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpng-dev \
        libjpeg62-turbo-dev \
        libwebp-dev \
        libfreetype6-dev \
        default-mysql-client \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Allow .htaccess rules (directory index, access protection for config/includes/views/uploads)
RUN sed -i 's/AllowOverride None/AllowOverride All/g' /etc/apache2/apache2.conf

# Match app MAX_UPLOAD_SIZE (3 Mo) with headroom for form fields
RUN printf "upload_max_filesize = 6M\npost_max_size = 8M\n" > /usr/local/etc/php/conf.d/lqitha-uploads.ini

WORKDIR /var/www/html
COPY . /var/www/html

RUN mkdir -p uploads/posts uploads/avatars uploads/chat \
    && chown -R www-data:www-data uploads \
    && cp docker/entrypoint.sh /usr/local/bin/lqitha-entrypoint.sh \
    && chmod +x /usr/local/bin/lqitha-entrypoint.sh

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/lqitha-entrypoint.sh"]
CMD ["apache2-foreground"]
