FROM php:8.3-cli

WORKDIR /app

# Install MySQL PDO extension in case DB_DRIVER=mysql is configured via env vars
# (pdo_sqlite, mbstring, fileinfo, session, openssl, json are already enabled in php:8.3-cli)
RUN docker-php-ext-install pdo_mysql

COPY . /app

# Ensure SQLite DB directory and upload directories exist and are writable
RUN mkdir -p /app/database /app/public/assets/images/looks /app/public/assets/images/products \
    && chmod -R 775 /app/database /app/public/assets/images

ENV APP_ENV=production
ENV PORT=8080

EXPOSE 8080

CMD ["sh", "-c", "php -S 0.0.0.0:${PORT:-8080} -t public public/router.php"]
