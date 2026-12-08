#!/bin/sh
set -e

# Database is already healthy (see depends_on in compose.yaml).
php bin/console doctrine:database:create --if-not-exists --no-interaction
php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
php bin/console app:demo:seed --no-interaction

# PHP's built-in server keeps the assignment to one command.
# In production this would be FrankenPHP or Nginx + PHP-FPM.
exec php -S 0.0.0.0:8000 -t public
