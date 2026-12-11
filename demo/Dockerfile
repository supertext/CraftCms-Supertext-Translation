# Supertext Translation for Craft CMS: public demo (Railway). Build context = repository root:
#   docker build -f demo/Dockerfile -t supertext-craft-demo .
FROM mirror.gcr.io/library/php:8.5-apache@sha256:256c25149bca6639f538ece3c5dda90684409227dec546b87ca174950569b8f1

ADD --chmod=0755 https://github.com/mlocati/docker-php-extension-installer/releases/download/2.13.2/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_pgsql intl gd zip bcmath opcache \
 && (a2dismod -f mpm_event mpm_worker >/dev/null 2>&1 || true) \
 && a2enmod mpm_prefork rewrite headers \
 && printf 'memory_limit=256M\nmax_execution_time=300\nupload_max_filesize=16M\npost_max_size=16M\n' > /usr/local/etc/php/conf.d/craft.ini \
 && sed -ri 's#/var/www/html#/app/demo/project/web#g' /etc/apache2/sites-available/000-default.conf /etc/apache2/apache2.conf \
 && printf '<Directory /app/demo/project/web>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-enabled/craft.conf

COPY --from=mirror.gcr.io/library/composer:2 /usr/bin/composer /usr/bin/composer

# The plugin (repository root) and the demo project, which requires it through a path repository.
WORKDIR /app
COPY composer.json LICENSE README.md CHANGELOG.md /app/
COPY src /app/src
COPY lib /app/lib
COPY demo /app/demo
WORKDIR /app/demo/project
# The demo is built from a branch, so Composer would call the plugin "dev-main" and the demo would report that
# to Plugin Health. Give the copy in the image the newest released version from CHANGELOG.md instead (only here:
# composer.json in the repository has no version, Composer takes it from the Git tag), then let Composer pick it up.
RUN version=$(sed -n 's/^## \([0-9][0-9]*\.[0-9][0-9]*\.[0-9][0-9]*\) .*/\1/p' /app/CHANGELOG.md | head -n 1) \
 && test -n "$version" \
 && VERSION="$version" php -r '$f = "/app/composer.json"; $j = json_decode(file_get_contents($f), true, 512, JSON_THROW_ON_ERROR); $j["version"] = getenv("VERSION"); file_put_contents($f, json_encode($j, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");' \
 && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-dev --no-interaction --no-progress --prefer-dist \
 && COMPOSER_ALLOW_SUPERUSER=1 composer update supertext/craft-supertext-translation --no-dev --no-interaction --no-progress --prefer-dist \
 && grep -q "'version' => '$version'" vendor/craftcms/plugins.php \
 && chown -R www-data:www-data storage web config

ENV CRAFT_ALLOW_ADMIN_CHANGES=true CRAFT_DEV_MODE=false PORT=8080
EXPOSE 8080
# nosemgrep: missing-user -- demo image: Apache starts as root to bind the port and runs PHP as www-data
CMD ["/app/demo/docker/entrypoint.sh"]
