# Le guide

## Ce que voit la personne

- Le guide vit sur `www`, à `/guide`. Il s'ouvre avec ou sans session. Le menu du compte porte le lien **Guide utilisateur**.
- L'accueil présente le guide, puis une carte par catégorie avec ses pages.
- Une page montre un fil d'Ariane, son titre et sa phrase de présentation, son texte, puis la page précédente et la suivante.
- L'arbre du guide se tient à gauche à partir de 992 px. En dessous, il s'ouvre derrière le bouton **Sommaire du guide**.
- Le sommaire de la page (ses titres `##` et `###`) se tient à droite à partir de 1200 px.
- Une page qui montre des captures dit en pied : « Captures vérifiées le … ».
- Un lien vers l'ancien guide d'une seule page (`/guide#plans`) mène à la page qui a repris la section.

## La règle

- Une PR ne touche pas au guide. Elle écrit son entrée dans `docs/news/` (voir `docs/architecture/news.md`).
- Le skill `/guide` rattrape le guide environ une fois par jour, en une seule PR, dont le commit porte la ligne `Guide-Until: <sha>`. Il lance aussi les captures et les deux tests de couverture.
- Les règles d'écriture et la marche à suivre sont dans `docs/guide/README.md`.

## Le contenu

- `docs/guide/` : un dossier est une catégorie (avec son `index.md`), un autre `.md` est une page. En-tête YAML : `title`, `slug`, `order`, `description`, `routes`, `verified`.
- `docs/guide/screenshots.yaml` liste chaque capture : fichier, adresse, compte, recadrage, gestes.
- Les captures sont des WebP dans les dossiers `images/`, à côté des pages.

## La mécanique

- `Service/Guide/Folder` lit le dossier et rend un arbre de `Service/Guide/Page`. Il refuse un en-tête mal formé ou deux pages à la même adresse. Le résultat va dans `cache.system`, vidé à chaque déploiement. En debug, il relit le dossier à chaque requête.
- `Service/Guide/Renderer` rend une page avec CommonMark. `Markdown/HeadingRenderer` donne un id `h-…` à chaque titre et construit le sommaire. `Markdown/CalloutRenderer` rend les encadrés `> [!NOTE]`, `[!TIP]`, `[!WARNING]` et `[!IMPORTANT]`. `Markdown/ImageListener` réécrit le chemin d'une image vers `public_guide_image`, avec l'empreinte du fichier dans l'adresse.
- `GuideController` sert l'accueil (`public_guide`), une capture (`public_guide_image`, cache public d'un an) et une page (`public_guide_page`). Une adresse écrite avec le nom du fichier redirige (301) vers le slug. Sa constante `ANCHORS` relie chaque ancre de l'ancien guide à sa page.
- `app:guide:screenshot` (`Command/Guide/ScreenshotCommand`) prend les captures. Elle recrée la base `tarmac_guide`, la remplit par `app:guide:seed`, lance le serveur intégré de PHP sur le port 8041 (`bin/guide-router.php`), sous le domaine `tarmac.localhost`, puis pilote un Chrome sans interface (Panther). Elle refuse un autre environnement que dev. Sa barre d'avancement donne le temps restant et la mémoire ; `--timeout` l'arrête (600 s par défaut).
- `app:guide:seed` (`Command/Guide/SeedCommand`) refuse toute autre base que `tarmac_guide` et un `MAILER_DSN` autre que `null://`. Il écrit `Service/Guide/Seed/DemoSeed` (le Club de Démonstration, aussi utilisé par `app:fixtures:demo` ; il refuse de l'écrire hors de l'environnement dev, car ses comptes ont un mot de passe public), puis `Service/Guide/Seed/GuideSeed` (spécialisations, sous-tâches avancées, contributions, anomalies, achats, une invitation).
- `--check` compare les captures fraîches à celles du dépôt (`Service/Guide/Screenshot/Diff`) sans rien écrire.
- Le chromedriver s'installe dans `drivers/` (ignoré par git) : `vendor/bin/bdi detect drivers`.

## Tests

- `tests/Functional/GuideTest` : accueil, page, encadré, sommaire, image, 404, redirection d'un nom de fichier. En test, `Folder` lit `tests/fixtures/guide` (`config/services.yaml`, `when@test`).
- `tests/Service/Guide/FolderTest` : lecture de l'arbre et refus.
- `tests/Service/Guide/ManifestTest` : le manifeste du dépôt se lit ; la date `verified` s'écrit.
- `tests/Service/Guide/ContentTest` : chaque page de `docs/guide` se lit et se rend.
- Groupe `guide-coverage`, exclu de la suite par `phpunit.dist.xml` : `RouteCoverageTest` (chaque écran a sa page) et `ScreenshotsTest` (chaque image vient d'une capture). `/guide` les lance.
