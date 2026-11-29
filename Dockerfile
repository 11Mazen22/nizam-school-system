# Nizam -- Railway / container image.
#
# One PHP/Apache service serves the public document root; PostgreSQL and
# object/file storage are provided by the platform. Attachments live under
# /var/www/html/storage, which must be a mounted Railway volume -- a container
# filesystem is replaced on every redeploy.
#
# The image deliberately does NOT bake in config/config.php, a database
# password, or any other secret. docker/entrypoint.sh generates that file from
# the platform environment at start-up.

FROM php:8.2-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends libicu-dev libzip-dev unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install pdo pdo_mysql pdo_pgsql mbstring intl zip \
    && a2enmod rewrite headers expires

COPY docker/php.ini /usr/local/etc/php/conf.d/nizam.ini
COPY docker/entrypoint.sh /usr/local/bin/nizam-entrypoint
RUN chmod +x /usr/local/bin/nizam-entrypoint

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html

# Never ship a developer's real credentials inside the image.
RUN rm -f config/config.php config/config.supabase.php config/*.local.php \
    && sed -ri -e 's!/var/www/html!/var/www/html/public!g' \
        /etc/apache2/sites-available/*.conf /etc/apache2/apache2.conf \
    && printf 'ServerName localhost\n' > /etc/apache2/conf-available/servername.conf \
    && a2enconf servername

ENV APACHE_DOCUMENT_ROOT=/var/www/html/public
ENV PORT=8080
EXPOSE 8080

ENTRYPOINT ["nizam-entrypoint"]
CMD ["apache2-foreground"]
