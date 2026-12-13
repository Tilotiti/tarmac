# Tarmac

Ce code est ouvert : vous pouvez le lire, l'auditer, le tester sur votre ordinateur et proposer des contributions ([CONTRIBUTING.md](CONTRIBUTING.md)).
Vous ne pouvez pas l'héberger, ni pour vous ni pour d'autres, ni le revendre : voir [LICENSE](LICENSE).

## Déploiement

Heroku Scheduler, une fois par jour : `php bin/console app:users:purge-unverified`. L'add-on s'active depuis le dashboard Heroku ; ce n'est pas automatisable depuis le dépôt.

Une fois par jour également : `php bin/console app:imports:purge`.

Après chaque déploiement qui touche la table `aerodrome` (première mise en production incluse) : `heroku run php bin/console app:aerodromes:import`. La commande est idempotente.
