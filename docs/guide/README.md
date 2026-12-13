# Guide : règles d'écriture

Ce dossier est le guide servi sur `www.{domaine}/guide`. Rien ne vit en base. La mécanique est dans `docs/architecture/guide.md`.

## La règle

Une PR ne touche pas au guide : ni page, ni capture, ni `screenshots.yaml`. Elle écrit son entrée dans `docs/news/`. Le skill `/guide` rattrape le guide environ une fois par jour, en une seule PR, dont le commit porte la ligne `Guide-Until: <sha>`. La suite de cette page vaut pour ce passage.

Deux tests disent ce qui manque. La CI ne les lance pas : `php bin/phpunit --group guide-coverage`.

- `tests/Service/Guide/RouteCoverageTest.php` échoue quand un écran n'apparaît dans le champ `routes` d'aucune page. Un écran est une route en GET dont le nom commence par `club_` ou `public_`. Le test échoue aussi quand une page nomme une route qui n'existe plus. Sa constante `EXCLUDED` donne la raison de chaque route qui n'est pas un écran.
- `tests/Service/Guide/ScreenshotsTest.php` échoue quand une image de `docs/guide` n'est la cible d'aucune capture de `screenshots.yaml`, ou qu'une cible manque sur le disque : personne ne prend une capture à la main.

## Organisation

- Un dossier est une catégorie. Il porte un `index.md`, dont le corps présente la catégorie et peut rester vide.
- Tout autre `.md` est une page. Les dossiers `images/` ne comptent pas.
- `index.md` à la racine est l'accueil du guide.
- Le chemin sans `.md` sert d'identifiant à la page (`entretien/taches`).
- Tri : `order` (100 par défaut), puis le titre.

## En-tête

Un bloc YAML entre deux lignes `---`, en tête du fichier :

- `title` : obligatoire.
- `slug` : le nom du fichier sans `.md`, ou celui du dossier, par défaut.
- `order` : 100 par défaut.
- `description` : une phrase, sous le titre de la page et dans les listes de pages.
- `routes` : les écrans que la page explique, par nom de route (`routes: [club_tasks, club_task_show]`). Une page qui n'explique aucun écran omet le champ.
- `verified` : la date de la dernière capture des écrans de la page. `app:guide:screenshot` l'écrit, jamais une personne.

## Écriture

Le guide forme les membres d'un club. Le ton est celui d'un président de club qui explique Tarmac à ses membres. Le guide ne décrit pas le code.

- Partez de la situation du lecteur, puis dites-lui quoi faire.
- Étapes numérotées, une action par étape.
- Citez en gras les libellés de l'interface, tels que `translations/messages+intl-icu.fr.xlf` les donne. Citez un message de l'écran entre guillemets.
- Vouvoiement, phrases courtes, ni point d'exclamation ni emoji.
- Glossaire : Club, Matériel, Planeur, Membre, Gestionnaire, Qualifié, Pilote. Ne traduisez jamais « Tarmac ».
- Laissez de côté la mécanique : routes, jetons, caches. Une limite entre dans le guide quand le lecteur s'y heurte (« le lien reste valable une heure »).
- Un encadré `> [!TIP]` là où il fait gagner du temps, `> [!WARNING]` là où une erreur coûte.
- Invoquez le skill `stop-slop` avant de proposer le texte.

## Contenu

- Markdown GitHub. Le HTML brut passe tel quel : relisez-le comme un gabarit.
- Encadrés : `> [!NOTE]`, `> [!TIP]`, `> [!WARNING]` ou `> [!IMPORTANT]` en première ligne d'une citation.
- Titres à partir de `##` : les `##` et les `###` forment le sommaire de la page.
- Liens entre pages : en relatif, avec les slugs (`../entretien/taches`).
- Images : `images/{nom}.webp` à côté de la page, en lien relatif, prises par la commande de captures. Une capture se nomme comme sa page, suivie d'un numéro : `taches-1.webp` appartient à `taches.md`.

## Les captures

`screenshots.yaml` liste chaque capture : le fichier cible, l'adresse (`{host}` devient l'hôte du serveur de capture, `{club}` celui du club de démo), le compte (`user`), et des options. `selector` recadre sur un élément, `highlight` entoure l'élément à cliquer, `wait` attend un élément, `steps` enchaîne `click`, `wait` et `pause`.

```
vendor/bin/bdi detect drivers                    # une fois : le chromedriver de votre Chrome, dans drivers/
php bin/console app:guide:screenshot             # toutes les captures
php bin/console app:guide:screenshot --only=taches
php bin/console app:guide:screenshot --check     # compare sans rien écrire, liste les captures qui ont bougé
```

La commande ne lit jamais la base locale. Elle recrée la base `tarmac_guide`, joue les migrations et la remplit (`app:guide:seed`). Elle lance son propre serveur sur le port 8041, sous le domaine `tarmac.localhost`, puis pilote un Chrome sans interface. Elle cache la barre de débogage avant chaque capture, écrit les WebP et pose `verified` sur les pages qui les montrent.

Les données fictives : le « Club de Démonstration » (`demo`), ses membres, ses planeurs et ses installations, un plan d'entretien appliqué, des tâches, des anomalies, des achats, une invitation en attente et des spécialisations.

Limite connue : aucun test ne prouve qu'une capture montre l'écran actuel. `--check` a besoin de Chrome : la CI ne le lance pas.
