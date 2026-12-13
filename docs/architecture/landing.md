# Page d'accueil (`www`)

La page présente Tarmac aux visiteurs et les amène à créer un club ou à se connecter.

- Route `public_landing` : `src/Controller/Public/LandingController.php`
- Template : `templates/public/landing.html.twig` (le CSS vit dans le template)
- Textes : clés `landing*` de `translations/messages+intl-icu.fr.xlf`

## Vocabulaire sur le code

Le site dit « code ouvert » : chacun peut consulter le code, l'auditer et proposer des améliorations.

Les textes visibles n'emploient ni « logiciel libre » ni « open source » : le dépôt n'a aucune licence, ces deux termes sont donc faux au sens juridique.

Ils ne proposent pas non plus d'héberger sa propre instance. Le porteur du projet refuse l'auto-hébergement, contraire à l'esprit associatif de Tarmac.

La clé `landingValueOpenSource` garde son nom. Seule sa valeur a changé.
