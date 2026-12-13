# Licence du dépôt Tarmac (13/12/2026)

## Intention

Tarmac fonctionne comme un service associatif unique pour tous les clubs. Le dépôt est public mais sans licence. Thibault veut un texte qui laisse lire, auditer et contribuer, et qui interdit tout hébergement, pour soi comme pour d'autres, et toute revente.

## Décisions de Thibault

- Un club ne peut pas héberger Tarmac, même pour lui seul.
- Les droits appartiennent à Thibault Henry, en son nom.
- Chaque contributeur accorde à Thibault une licence large (utiliser, modifier, héberger, placer sous d'autres conditions). Il l'accepte par une case cochée dans la pull request.
- Les commits signés `Deltaalpha92` et `deltaalphaDA` sont de Thibault, écrits sur l'ordinateur de son père. Une confirmation de Julien Henry dans la PR lève le doute, sans bloquer la fusion.

## Approches écartées

- Business Source License 1.1 : le code passe en GPL au plus tard 4 ans après chaque version.
- PolyForm Strict 1.0.0 : interdit toute modification, donc toute contribution, et permet l'usage par toute association.
- PolyForm Noncommercial 1.0.0 : permet à une association d'héberger Tarmac pour d'autres clubs.
- PolyForm Shield 1.0.0 et Elastic License 2.0 : laissent un club héberger Tarmac pour lui seul.

## Choix retenu

Licence maison en français, sous droit français, construite sur la structure de PolyForm Strict (sans le nom « PolyForm », comme l'exige la licence des textes PolyForm). Liste fermée d'usages permis : lire, auditer, tester sur sa machine sans donnée réelle, modifier pour ces usages, dupliquer sur GitHub et proposer des contributions.

## Fichiers

- `LICENSE` : la licence.
- `CONTRIBUTING.md` : la règle de contribution.
- `.github/pull_request_template.md` : la case à cocher.
- `README.md` : deux lignes sur ce que la licence permet.

## Hors périmètre

- La page d'accueil et le guide (autres sous-sessions). La page d'accueil pourra citer la licence ensuite.
- `composer.json` garde `"license": "proprietary"`, la valeur Composer pour une licence non libre.

## À faire relire par un avocat

- La valeur de l'interdiction d'hébergement pour soi.
- La licence de contribution acceptée par case cochée, au regard de l'article L131-3 du Code de la propriété intellectuelle.
- Le choix des tribunaux compétents.
