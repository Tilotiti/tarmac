# CI

Le workflow `.github/workflows/ci.yml` tourne sur chaque pull request et sur chaque push sur `main`.

## Ce qu'il lance

1. `composer install`, avec ses scripts : `cache:clear`, `assets:install`, `importmap:install`.
2. `lint:xliff translations/` puis `lint:twig templates/`.
3. La création de la base de test, puis toutes les migrations.
4. `bin/phpunit`.

PHP 8.5, `memory_limit` à 512M, job coupé après 10 minutes. Les tests fonctionnels ont besoin des fichiers de `assets/vendor/` (`importmap:install`), pas d'`asset-map:compile`.

## Base de données

PostgreSQL 17, la version de production (17.10 le 13/12/2026), que déclare aussi `config/packages/doctrine.yaml`. La base s'appelle `tarmac_test` : Doctrine ajoute le suffixe `_test`. Elle n'a pas de mot de passe et disparaît avec le job.

Le workflow définit deux variables, `APP_ENV` et `DATABASE_URL`. Les autres viennent de `.env` et `.env.test`.

## Reproduire en local

`DATABASE_URL` vient de `.env.test.local` (non versionné), ou du shell. Il faut un PostgreSQL qui tourne.

```bash
composer install
php bin/console importmap:install
php bin/console doctrine:database:create --env=test --if-not-exists
php bin/console doctrine:migrations:migrate --env=test --no-interaction
bin/phpunit
```

Si PHP manque de mémoire, lance la commande avec `php -d memory_limit=512M`.
