# Guide et nouveautés : design

Date : 13 décembre 2026. Décisions de Thibault du même jour.

## Intention

Tarmac quitte Headway.app. Ses nouveautés vivent dans Tarmac, sur une page publique, avec les 9 entrées publiées sur Headway et leur date. Le guide quitte son template unique : il passe en pages Markdown, avec des captures prises par une commande, des tests qui listent les écrans sans page, et le skill `/guide` qui le rattrape une fois par jour.

## Décisions de Thibault

1. La page des nouveautés est publique, sur `www`. Une pastille dans la barre du club signale un article non lu.
2. `/guide` rattrape le guide de Tarmac une fois par jour. Une PR écrit seulement son entrée de nouveautés. La règle « Guide utilisateur — règle d'entretien » du CLAUDE.md devient une ligne qui renvoie à `docs/architecture/guide.md`.
3. Le guide reprend toute la stratégie du modèle, captures comprises. Rien de plus n'est demandé.

## Objectifs, non-objectifs

- Objectif : aucun lien vers Headway ne reste dans le code (widget, script, skill `.cursor/skills/headway`).
- Objectif : chaque écran en GET du club a une page du guide, et chaque page qui montre un écran a sa capture.
- Non-objectif : une deuxième langue. Tarmac reste en français.
- Non-objectif : des pages réservées à l'administration. Le super-admin, c'est Thibault : le guide ne l'explique pas.
- Non-objectif : un back-office d'édition. Le texte vit dans le dépôt et passe en relecture avec le code.
- Anti-objectif : une pastille qui s'allume pour tous les membres le jour du déploiement, à cause des 9 anciennes entrées.

## Approches

- **Fichiers dans le dépôt, Markdown et YAML (retenue).** Une PR relit le texte avec le code, `/guide` lit les entrées pour rattraper le guide, aucun écran d'édition à construire.
- Entrées en base, saisies dans l'administration : un écran de plus à construire et à tester, et `/guide` ne lit plus les entrées dans `git log`.
- Garder le guide en Twig, découpé en plusieurs templates : `/guide` et les tests de couverture lisent un en-tête YAML par page, qu'un template n'a pas.

## Deux PR

1. **Nouveautés** : la page, l'import Headway, la pastille, le retrait de Headway, la fiche `docs/architecture/news.md`.
2. **Guide** : les pages Markdown, les captures, les tests, la fiche `docs/architecture/guide.md`, la ligne du CLAUDE.md.

Après la fusion de la PR 2, la session ajoute la colonne de Tarmac au skill global `~/.claude/skills/guide`.

## Noms (à valider par Thibault)

| Nom | Ce qu'il désigne |
|---|---|
| `News` (`Service/News/`, `NewsController`, `docs/news/`) | Le journal des nouveautés. L'écran dit « Nouveautés ». |
| `public_news`, `/news` | La liste des entrées, sur `www`. |
| `public_news_article`, `/news/{slug}` | Un article. `slug` porte la date : `2026-09-03-import-de-fichiers`. |
| `User::newsReadAt` | La date à laquelle le membre a ouvert la page des nouveautés pour la dernière fois. |
| `Service/Markdown.php` | Le rendu Markdown commun aux nouveautés et au guide. Un outil à la racine de `Service/`. |
| `Guide` (`Service/Guide/`, `docs/guide/`) | Le guide. Les routes gardent `public_guide`, et ajoutent `public_guide_page` et `public_guide_image`. |
| `app:guide:seed`, `app:guide:screenshot` | La base de démo des captures, et la commande des captures. |

## PR 1 : nouveautés

### Ce que voit la personne

- `https://www.tarmac.wip/news` liste les entrées, la plus récente en tête. Un article montre sa date, son titre et son résumé, et mène à sa page. Une ligne montre sa date et sa phrase, et mène à sa page du guide quand elle en a une.
- La page s'ouvre avec ou sans session.
- Le menu du compte porte le lien **Nouveautés**, sur `www` comme dans le club, à côté de **Guide**.
- Dans le club, la cloche Headway laisse la place à un lien vers `/news`. Une pastille s'y allume quand un article public est plus récent que `User::newsReadAt`. Une ligne n'allume jamais la pastille.
- Ouvrir `/news` connecté éteint la pastille : `UserManager::markNewsRead()` (dans `Service/User/`) écrit la date du jour.
- `UserManager` porte seulement `markNewsRead()` dans cette PR. Le constructeur de `User` pose `newsReadAt`. Les autres écritures de `User` restent où elles sont : les déplacer est un autre chantier. (Choix de la session.)

### Le contenu

- Le format du modèle, sans les langues : `text`, `title` et `summary` sont des chaînes ; le corps d'un article est `article.md`.
  - Ligne : `docs/news/AAAA-MM-JJ-slug.yaml`, avec `scope: public`, `text`, `guide` facultatif.
  - Interne : même fichier, `scope: internal`. Personne ne la voit dans l'app.
  - Article : dossier `docs/news/AAAA-MM-JJ-slug/` avec `entry.yaml` (`scope`, `title`, `summary`, `guide`, `cover` facultatifs) et `article.md`.
- `docs/news/README.md` donne les règles d'écriture, adaptées du modèle : quelle forme pour quel changement, le nom, les champs.
- `Service/News/Folder` lit le dossier, `Service/News/Entry` porte une entrée. Le résultat va dans `cache.system`, relu à chaque requête en debug.

### L'import Headway

- Les 9 entrées deviennent 9 articles, à la date de publication Headway (attribut `datetime`, en UTC) :

| Date | Titre Headway |
|---|---|
| 2026-09-03 | Importez votre matériel et vos membres depuis un fichier |
| 2026-09-03 | Créez votre club sur Tarmac en quelques minutes |
| 2026-07-28 | Organisez vos sous-tâches dans le bon ordre |
| 2026-07-28 | Signalez les anomalies sur votre matériel |
| 2026-04-04 | Plans de maintenance : créer d'abord, remplir après |
| 2026-03-21 | Améliorations diverses |
| 2026-03-16 | Actions en masse sur les sous-tâches |
| 2026-03-15 | Votre carnet mécano personnel |
| 2026-03-15 | Spécialisations |

- Les entrées Headway n'ont aucune image : la seule image est l'avatar de l'auteur. Aucun lien vers Headway n'entre dans le dépôt.
- Le texte passe tel quel, de HTML en Markdown. Le résumé reprend la première phrase. Les étiquettes Headway (New, Improvement, Fix) et l'avatar disparaissent : le modèle n'en a pas.
- Pour l'anti-objectif : la migration pose `newsReadAt` à la date de la migration pour chaque compte existant. Un compte créé ensuite reçoit sa date à la création.

### Retraits

- Le widget, son script et le `<span class="js-headway-badge">` de `templates/club/base.html.twig`.
- `.cursor/skills/headway/`.
- La CSP, si elle cite `headwayapp.co`.

### Tests

- `News\ContentTest` : chaque entrée se lit, son nom suit `AAAA-MM-JJ-slug`, son `guide` et son `cover` existent quand ils sont posés (après la PR 2).
- `NewsTest` (fonctionnel) : la liste et un article répondent 200 sans session ; une entrée interne n'apparaît pas ; la pastille s'allume puis s'éteint après la visite.

## PR 2 : guide

### Ce que voit la personne

- `/guide` ouvre l'accueil : la liste des catégories et de leurs pages. `/guide/{chemin}` ouvre une page. Le fil d'Ariane part du guide.
- Une page montre l'arbre du guide, son texte et son sommaire, sur grand écran. Sur mobile, l'arbre passe dans un menu repliable en tête.
- Les anciens liens à ancre (`/guide#plans`) redirigent vers leur page, par un petit script sur l'accueil : le serveur ne voit pas l'ancre.

### Le contenu

- Les 17 sections du template deviennent des pages Markdown dans `docs/guide/`, rangées en catégories (dossiers avec `index.md`). Découpage proposé : prise en main (à quoi sert Tarmac, créer son club, rôles, premiers pas), matériel, entretien (plans, appliquer un plan, tâches, anomalies, contribuer, terminer, inspection), carnet, achats, membres (membres et invitations, spécialisations), questions fréquentes.
- L'en-tête de chaque page suit le modèle : `title`, `slug`, `order`, `description`, `routes`, `verified`. Pas de `access`.
- `docs/guide/README.md` donne les règles d'écriture du modèle, avec le ton du CLAUDE.md : un président de club qui explique à ses membres, vouvoiement, le glossaire de Tarmac.
- Les images sont des WebP dans `images/` de chaque catégorie, servies par `public_guide_image`.

### La mécanique

- `Service/Guide/Folder` lit l'arbre, `Service/Guide/Page` porte une page, `Service/Markdown` rend le texte (encadrés `[!NOTE]`, `[!TIP]`, `[!WARNING]`, titres avec ancre et sommaire, images réécrites).
- Arbre et HTML dans `cache.system`.

### Les captures

- `app:guide:seed` remplit la base `tarmac_guide`, et refuse toute autre base et tout `MAILER_DSN` autre que `null://`. Il reprend les données de `app:fixtures:demo`. `LoadDemoFixturesCommand` écrit par l'`EntityManager` ; le seed passe ce code dans `Service/Guide/Seed`, appelé par la commande, sans créer de manager pour chaque entité. (Choix de la session.)
- `app:guide:screenshot` recrée `tarmac_guide`, joue les migrations et le seed, sert l'app sur le port 8041 avec `DOMAIN=tarmac.localhost` (Chrome résout `*.localhost` sans DNS), et pilote un Chrome sans interface par Panther. Il écrit les WebP de `docs/guide/screenshots.yaml` et pose `verified`. `--check` compare sans écrire. `--only` filtre.
- Dépendances de dev : `symfony/panther`, `dbrekelmans/bdi`.

### Tests

- `Guide\ContentTest` (CI) : chaque en-tête se lit, chaque image existe.
- `GuideTest` (CI) : accueil, une page, une image, un 404.
- `RouteCoverageTest` et `ScreenshotsTest`, groupe `guide-coverage`, exclus de `phpunit.dist.xml` : `/guide` les lance.

### Règle

- `docs/architecture/guide.md` décrit la brique. La section du CLAUDE.md devient une ligne : « Guide et nouveautés : voir `docs/architecture/guide.md` et `docs/architecture/news.md`. Une PR écrit son entrée dans `docs/news/` et ne touche pas au guide. »

## Laissé au constructeur

- Le style des pages, dans la charte de Tarmac (Tabler, mobile-first, cibles de 44 px).
- La liste exacte des écrans à capturer, tant que `RouteCoverageTest` et `ScreenshotsTest` passent.
- Les données de démo qui manquent pour un écran : le constructeur les ajoute au seed.
