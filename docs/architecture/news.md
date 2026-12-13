# Les nouveautés

## Ce que voit la personne

- La page `/news` sur `www` liste les nouveautés publiques, la plus récente en tête. Elle s'ouvre avec ou sans session.
- Un article montre sa date, son titre et son résumé, et mène à sa page (`/news/{nom}`). Une ligne montre sa date et sa phrase.
- Le menu du compte porte le lien **Nouveautés**, sur `www` comme dans un club.
- Chaque barre de navigation porte l'icône des nouveautés, juste à gauche du menu du compte : `www`, administration et clubs. Sans session, elle précède les liens de connexion.
- Pour un membre connecté, l'icône porte une pastille rouge quand un article est plus récent que sa dernière visite sur `/news`. Une visite l'éteint. Sans session, la pastille reste éteinte. Sur la page, le badge **Nouveau** marque les articles de cette période.

## Le contenu

- Les entrées vivent dans `docs/news/`, en YAML et Markdown. Les règles d'écriture sont dans `docs/news/README.md`.
- Les neuf premiers articles (mars à septembre 2026) reprennent le journal publié avant la page : texte et date de publication.

## La mécanique

- `Service/News/Folder` lit le dossier et rend des `Service/News/Entry`. Il refuse un nom, un champ ou un fichier mal formé par une `\InvalidArgumentException`. Le résultat va dans `cache.system`, vidé à chaque déploiement. En debug, il relit le dossier à chaque requête.
- `Service/Markdown` rend le corps d'un article avec CommonMark (GitHub). Le HTML brut passe : le texte vient du dépôt et passe en relecture.
- `templates/component/newsLink.html.twig` porte l'icône. `layout/base.html.twig` l'inclut hors de tout bloc, pour qu'aucun gabarit enfant ne la retire. Un gabarit qui vide le bloc `header` n'a pas de barre (`/design-lab`).
- `NewsController` sert la liste (`public_news`) et un article (`public_news_article`). Une ligne ou une entrée interne répond 404 à l'adresse d'un article.
- `User::newsReadAt` porte la dernière visite de `/news`. `Service/User/UserManager::markNewsRead()` l'écrit à chaque visite avec session. Un compte neuf reçoit la date de sa création. La migration du 13/12/2026 a posé cette date sur chaque compte existant : les anciens articles n'allument pas la pastille.
- `Twig/NewsExtension` fournit `has_unread_news()`. Une entrée illisible éteint la pastille et écrit une erreur dans le journal, sans casser la page.
- Un article porte une date sans heure : un article du jour ne s'allume pas pour un membre déjà venu ce jour-là.

## Tests

- `tests/Service/News/FolderTest` : ordre, filtre des entrées internes, noms refusés (fixtures `tests/fixtures/news`).
- `tests/Service/News/ContentTest` : chaque entrée de `docs/news` se lit.
- `tests/Functional/NewsTest` : la page sans session, un article, les 404, la pastille, la place de l'icône dans chaque espace. En test, `Folder` lit `tests/fixtures/news` (`config/services.yaml`, `when@test`).
- `tests/Service/User/UserManagerTest` : la date de lecture.
