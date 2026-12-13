# Nouveautés (PR 1) : plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** une page publique `/news` qui remplace Headway, avec les 9 anciennes entrées et une pastille pour un article non lu.

**Architecture:** les entrées vivent en fichiers dans `docs/news/`. `Service/News/Folder` les lit et les garde en cache, `NewsController` les montre sur `www`, `User::newsReadAt` porte la dernière lecture et une extension Twig allume la pastille.

**Tech Stack:** Symfony 7.4, Twig, Tabler, `league/commonmark` (déjà installé), `symfony/yaml`, PostgreSQL, PHPUnit + DAMA.

**Spec:** `docs/superpowers/specs/2026-12-13-guide-et-nouveautes-design.md`, sections « Noms » et « PR 1 ».

## Global Constraints

- Français seul. Chaque texte d'interface passe par une clé `lowerCamelCase` ajoutée à la main dans `translations/messages+intl-icu.fr.xlf`. Jamais `translation:extract`.
- Templates en camelCase. Mobile-first, cibles de 44 px. Pas de soulignement au survol d'une carte cliquable.
- Les contrôleurs étendent `App\Controller\ExtendedController`. Un contrôleur n'écrit jamais en base.
- Noms validés : `News`, `public_news` (`/news`), `public_news_article` (`/news/{slug}`), `User::newsReadAt`, `Service/Markdown.php`, `Service/User/UserManager`.
- Rien ne cite AutoBrikks.

## Review Focus

- Un fichier de `docs/news/` mal formé (YAML cassé, nom sans date) : la page ne casse pas en prod ; `ContentTest` échoue en CI.
- Une adresse d'article inconnue, ou celle d'une ligne ou d'une entrée interne : 404.
- Un membre qui n'a jamais ouvert `/news` (`newsReadAt` nul) : la pastille s'allume s'il existe un article.
- Deux articles du même jour : ordre stable, le plus récent nom d'abord.
- La page ouverte sans session : 200, et aucune écriture.

---

### Task 1: lire les entrées

**Files:**
- Create: `src/Service/News/Entry.php`, `src/Service/News/Folder.php`, `src/Service/Markdown.php`
- Modify: `config/services.yaml` (argument `$directory` = `%kernel.project_dir%/docs/news`)
- Test: `tests/Service/News/FolderTest.php`, fixtures `tests/fixtures/news/`

**Interfaces:**
- Produces: `Entry` (readonly) : `string $name`, `\DateTimeImmutable $date`, `bool $public`, `bool $article`, `string $title` (titre d'un article, texte d'une ligne), `?string $summary`, `?string $guide`, `?string $cover`, `?string $body` (Markdown).
- Produces: `Folder::all(): list<Entry>` (publiques, date puis nom décroissants), `Folder::article(string $name): ?Entry` (article public ou null), `Folder::latestArticleDate(): ?\DateTimeImmutable`.
- Produces: `Markdown::render(string $markdown): string` (CommonMark GFM).

- [ ] **Step 1: tests** : `testListsPublicEntriesNewestFirst` (fixtures : un article, une ligne, une interne ; `all()` rend 2 entrées, l'article du 2026-09-03 d'abord), `testFindsOnlyPublicArticles` (`article('2026-01-01-ligne')` et le nom de l'interne rendent null), `testLatestArticleDateIgnoresLines`, `testRejectsBadName` (un `pas-de-date.yaml` lève `\InvalidArgumentException`).
- [ ] **Step 2:** `vendor/bin/phpunit tests/Service/News/FolderTest.php` : FAIL.
- [ ] **Step 3:** coder `Entry`, `Folder` (cache `cache.system`, clé par empreinte des `mtime` en debug), `Markdown`.
- [ ] **Step 4:** le test passe.
- [ ] **Step 5:** commit `feat(news): lire les entrées de docs/news`.

### Task 2: date de lecture

**Files:**
- Modify: `src/Entity/User.php` (champ `newsReadAt`, `DATETIME_IMMUTABLE`, nullable ; le constructeur pose maintenant)
- Create: `migrations/Version20261213120000.php` (ajoute `news_read_at`, puis `UPDATE "user" SET news_read_at = NOW()`), `src/Service/User/UserManager.php`
- Test: `tests/Service/User/UserManagerTest.php`

**Interfaces:**
- Produces: `User::getNewsReadAt(): ?\DateTimeImmutable`, `UserManager::markNewsRead(User $user): void` (pose maintenant, flush).

- [ ] **Step 1: test** `testMarkNewsReadStoresNow` : après l'appel, la date relue en base est à moins de 5 s de maintenant.
- [ ] **Step 2:** FAIL. **Step 3:** coder, `doctrine:migrations:migrate` en dev et en test. **Step 4:** PASS.
- [ ] **Step 5:** commit `feat(news): date de lecture des nouveautés`.

### Task 3: la page et la pastille

**Files:**
- Create: `src/Controller/Public/NewsController.php`, `templates/public/news/index.html.twig`, `templates/public/news/article.html.twig`, `src/Twig/NewsExtension.php`
- Modify: `templates/layout/base.html.twig` et `templates/club/base.html.twig` (lien **Nouveautés** dans le menu du compte ; la cloche Headway devient un lien vers `public_news` avec la pastille ; widget et script Headway retirés), `translations/messages+intl-icu.fr.xlf`
- Delete: `.cursor/skills/headway/`
- Test: `tests/Functional/NewsTest.php`

**Interfaces:**
- Consumes: `Folder`, `Markdown`, `UserManager::markNewsRead`.
- Produces: fonction Twig `has_unread_news(): bool` (vrai si connecté et `latestArticleDate()` > `newsReadAt` ou `newsReadAt` nul).

- [ ] **Step 1: tests** : `testListIsPublic` (GET `www/news` sans session : 200, contient le titre d'un article fixture), `testArticlePage` (200), `testUnknownOrNonArticleIs404`, `testVisitClearsDot` (club : membre avec `newsReadAt` avant l'article → `.tarmac-news-dot` présent ; après GET `/news`, absent), `testNoHeadwayLeft` (le HTML du club ne contient pas `headwayapp`). Les tests pointent `Folder` vers `tests/fixtures/news` par `config/services_test.yaml` ou `when@test`.
- [ ] **Step 2:** FAIL. **Step 3:** coder ; `symfony console lint:xliff translations/`. **Step 4:** PASS.
- [ ] **Step 5:** commit `feat(news): page des nouveautés et pastille, sans Headway`.

### Task 4: import Headway et fiches

**Files:**
- Create: 9 dossiers `docs/news/AAAA-MM-JJ-slug/` (`entry.yaml`, `article.md`), `docs/news/README.md`, `docs/architecture/news.md`
- Test: `tests/Service/News/ContentTest.php`

Les 9 noms : `2026-09-03-import-de-fichiers`, `2026-09-03-creer-son-club`, `2026-07-28-ordre-des-sous-taches`, `2026-07-28-anomalies`, `2026-04-04-plans-a-remplir-apres`, `2026-03-21-ameliorations-diverses`, `2026-03-16-actions-en-masse`, `2026-03-15-carnet-mecano`, `2026-03-15-specialisations`. Texte converti du HTML Headway par un script du scratchpad (non commité), résumé = première phrase. Le `✈` du titre du carnet tombe.

- [ ] **Step 1: test** `ContentTest` sur `docs/news` : chaque entrée se lit, 9 articles au moins, aucun fichier ne contient `headway`.
- [ ] **Step 2:** FAIL. **Step 3:** importer, écrire README (règles d'écriture : forme selon le changement, nom, champs) et fiche (ce que voit la personne, contenu, mécanique, tests). Invoquer `stop-slop`. **Step 4:** PASS, puis `vendor/bin/phpunit` complet vert.
- [ ] **Step 5:** commit `feat(news): reprendre les nouveautés publiées sur Headway`.
