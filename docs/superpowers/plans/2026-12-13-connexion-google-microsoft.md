# Connexion avec Google ou Microsoft : plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** un membre se connecte, relie son compte et accepte une invitation avec Google ou Microsoft, à travers un broker en production.

**Architecture:** la production mène l'échange OAuth (`knpuniversity/oauth2-client-bundle`) et signe un pass Ed25519 de 60 secondes. L'hôte demandeur lit le pass dans le fragment de l'URL, le poste, et un authenticator Symfony le vérifie puis trouve le compte.

**Tech Stack:** Symfony 7.4, PHP 8.5, ext-sodium, Doctrine, Stimulus, PHPUnit 12.

**Spec:** `docs/superpowers/specs/2026-12-13-connexion-google-microsoft-design.md`

## Global Constraints

- Production : `www.tarmac.center`. Retours fournisseurs : `https://www.tarmac.center/connect/google/check`, `https://www.tarmac.center/connect/microsoft/check`.
- Origines acceptées par le broker : `https://www.tarmac.center`, `https://www.tarmac.wip`, `http(s)://localhost` ou `http(s)://*.localhost`, sur tout port.
- Pass : 60 secondes, nonce de 128 bits en hexadécimal (32 caractères), à usage unique.
- Variables : `OAUTH_BROKER_URL`, `OAUTH_BROKER_PUBLIC_KEYS` (csv, base64 standard), `OAUTH_BROKER_PRIVATE_KEY`, `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET`, `MICROSOFT_OAUTH_CLIENT_ID`, `MICROSOFT_OAUTH_CLIENT_SECRET`, `MICROSOFT_OAUTH_TENANT`.
- Aucun contrôleur n'écrit en base : `Service/User/UserManager` porte les écritures de `User`.
- Contrôleurs : hériter de `App\Controller\ExtendedController`.
- Traductions : clés `lowerCamelCase`, ajoutées à la main dans `translations/messages+intl-icu.fr.xlf`, puis `symfony console lint:xliff translations/`. Jamais `translation:extract`.
- Templates en camelCase. Mobile-first, cibles de 44 px.
- La PR ne touche pas au guide. Elle écrit une entrée dans `docs/news/` et la fiche `docs/architecture/connexion.md`.
- Un projet ne cite jamais un autre projet, ni dans le code ni dans la fiche.

## Noms proposés (à valider par Thibault)

| Nom | Ce qu'il désigne |
|---|---|
| `Entity/Enum/IdentityProvider` | Google ou Microsoft. « Provider » seul se confond avec le user provider de Symfony. |
| `Security/Broker/Identity` | L'identité qu'un fournisseur garantit : fournisseur, `sub`, adresse, adresse vérifiée, prénom, nom. |
| `Security/Broker/PassCodec` | Signe et vérifie un pass. |
| `Security/Broker/Pass` | Un pass vérifié : identité, origine, nonce. |
| `Security/Broker/Origins` | La liste des origines que le broker sert. |
| `Security/Broker/Starter` | Le départ : nonce en session, puis redirection vers le broker. |
| `Security/BrokerAuthenticator` | L'authenticator de `POST /connect/consume`. |
| `Security/IdentityResolver` | Trouve, relie ou crée le compte d'une identité. |
| `Security/LoginRedirect` | La page d'arrivée après une connexion, commune au mot de passe et au broker. |
| `Controller/Public/BrokerController` | Les routes du broker. |
| `Controller/Public/ConnectController` | Départ, retour, liaison, retrait. |
| `Controller/Public/PrivacyController` | La page « Confidentialité ». |

## Review Focus

1. Un pass rejoué une seconde fois, ou après 60 secondes : refus, sans connexion.
2. Un compte professionnel Microsoft sans `xms_edov` dont l'adresse correspond à un membre : pas de liaison par l'adresse, message `socialAccountUnknown`.
3. Une identité déjà liée à un autre compte, puis « Relier » depuis le profil : refus `socialAccountLinkedElsewhere`, aucun des deux comptes ne change.
4. Un GET `/connect/google?invitation=…` puis un retour sans compte : aucun compte créé.
5. Un pass pendant « Se connecter comme » : ni connexion ni lien.

Chaque point a son test dans la tâche qui porte le code.

---

### Task 1: Modèle et écritures du compte

**Files:**
- Create: `src/Entity/Enum/IdentityProvider.php`, `migrations/Version20261213150000.php`
- Modify: `src/Entity/User.php`, `src/Service/User/UserManager.php`
- Test: `tests/Service/User/UserManagerTest.php`

**Interfaces:**
- Produces: `enum IdentityProvider: string { case Google = 'google'; case Microsoft = 'microsoft'; }`
- Produces: `User::getSubject(IdentityProvider): ?string`, `User::setSubject(IdentityProvider, ?string): static`, `User::hasPassword(): bool`. Colonnes `google_subject`, `microsoft_subject`, `VARCHAR(255)`, nullables, uniques.
- Produces: `UserManager::link(User, IdentityProvider, string $subject): void`, `UserManager::unlink(User, IdentityProvider): void`, `UserManager::choosePassword(User, string $hashedPassword): void`, `UserManager::createFromInvitation(Invitation, Identity): User` (adresse invitée, prénom et nom de l'invitation sinon de l'identité, `verified = true`, sans mot de passe, lien écrit).

- [ ] **Step 1:** tests `testLinkWritesTheSubject`, `testUnlinkClearsTheSubject`, `testCreateFromInvitationUsesTheInvitedAddress` (invitation `pilote@orange.example`, identité `pilote@gmail.example` → compte `pilote@orange.example`, `googleSubject` = sub, `getPassword()` null, `isVerified()` vrai).
- [ ] **Step 2:** `bin/phpunit tests/Service/User/UserManagerTest.php` → échec.
- [ ] **Step 3:** enum, colonnes, méthodes, migration (`doctrine:migrations:diff` puis relecture : deux colonnes, deux index uniques).
- [ ] **Step 4:** `bin/phpunit tests/Service/User/UserManagerTest.php` → succès. `symfony console doctrine:migrations:migrate -n` sur la base locale.
- [ ] **Step 5:** commit `feat(user): lien Google et Microsoft sur le compte`.

### Task 2: Le pass signé

**Files:**
- Create: `src/Security/Broker/Identity.php`, `src/Security/Broker/Pass.php`, `src/Security/Broker/PassCodec.php`, `src/Security/Broker/InvalidPassException.php`, `src/Security/Broker/Origins.php`
- Modify: `.env` (`OAUTH_BROKER_URL=https://www.tarmac.center`, `OAUTH_BROKER_PUBLIC_KEYS=` la clé publique de production), `.env.test` (une paire de test, privée et publique)
- Test: `tests/Security/Broker/PassCodecTest.php`, `tests/Security/Broker/OriginsTest.php`

**Interfaces:**
- Produces: `Identity(IdentityProvider $provider, string $subject, ?string $email, bool $emailVerified, ?string $firstname, ?string $lastname)`, `Identity::toArray(): array`, `Identity::fromArray(array): self`, `Identity::fromGoogle(array $claims): self` (`email_verified`), `Identity::fromMicrosoft(array $claims): self` (`xms_edov` vrai, ou `tid` = `9188040d-6c67-4c5b-b112-36a304b66dad`, le tenant des comptes personnels).
- Produces: `PassCodec::isBroker(): bool`, `PassCodec::issue(Identity, string $origin, string $nonce): string`, `PassCodec::verify(string $pass, string $origin): Pass` (lève `InvalidPassException`). Format : `base64url(json).base64url(signature)`, JSON `{aud, nonce, exp, identity}`. Clés lues par `#[Autowire(env: 'default::…')]` et `csv:default::…`.
- Produces: `Origins::isAllowed(string $origin): bool`, `Origins::of(Request): string` (schéma, hôte, port si non standard).

- [ ] **Step 1:** tests : `testIssuedPassVerifies`, `testPassForAnotherOriginIsRefused`, `testExpiredPassIsRefused` (horloge `MockClock` +61 s), `testTamperedPassIsRefused`, `testUnknownKeyIsRefused`, `testOnlyTheBrokerIssues` ; origines acceptées `https://www.tarmac.center`, `https://www.tarmac.wip`, `http://tarmac.localhost:8041`, `https://localhost:8000` ; refusées `https://evil.example`, `https://www.tarmac.center.evil.example`, `http://www.tarmac.center`, `https://localhost.evil.example`.
- [ ] **Step 2:** `bin/phpunit tests/Security/Broker` → échec.
- [ ] **Step 3:** implémenter. `Origins` lit le paramètre `domain` pour la production.
- [ ] **Step 4:** `bin/phpunit tests/Security/Broker` → succès.
- [ ] **Step 5:** commit `feat(security): pass signé du broker`.

### Task 3: Le broker

**Files:**
- Create: `config/packages/knpu_oauth2_client.yaml`, `src/Controller/Public/BrokerController.php`
- Modify: `composer.json` (`knpuniversity/oauth2-client-bundle`, `league/oauth2-google`, `thenetworg/oauth2-azure`), `config/packages/security.yaml` (`- { path: ^/connect, roles: [] }`)
- Test: `tests/Functional/BrokerTest.php`

**Interfaces:**
- Consumes: `PassCodec`, `Origins`, `Identity::fromGoogle/fromMicrosoft`.
- Produces: routes sur `www.%domain%` : `public_broker_start` `GET /connect/{provider}/broker?target=&nonce=`, `public_broker_check` `GET /connect/{provider}/check`. Le check redirige vers `<origine>/connect/consume#pass=…`, ou `<origine>/connect/consume?error=provider`.
- Clients knpu `google` (type google) et `microsoft` (type azure, `tenant: '%env(default::MICROSOFT_OAUTH_TENANT)%'`, `default_end_point_version: '2.0'`, scopes `openid profile email`). PKCE S256. La clé de session du nonce reçu (`broker_issue_nonce`) diffère de celle du demandeur (`broker_nonce`) : sur la production, les deux côtés partagent une session.

- [ ] **Step 1:** tests : `testUnknownOriginAnswers404`, `testMalformedNonceAnswers404`, `testWithoutPrivateKeyAnswers404` (env de test sans clé privée par un `.env.test` dédié ou un override du service), `testStartRedirectsToGoogle` (Location commence par `https://accounts.google.com/`, porte `code_challenge`).
- [ ] **Step 2:** `bin/phpunit tests/Functional/BrokerTest.php` → échec.
- [ ] **Step 3:** `composer require …`, config, contrôleur.
- [ ] **Step 4:** `bin/phpunit tests/Functional/BrokerTest.php` → succès.
- [ ] **Step 5:** commit `feat(security): broker OAuth en production`.

### Task 4: Connexion par le pass

**Files:**
- Create: `src/Security/Broker/Starter.php`, `src/Security/BrokerAuthenticator.php`, `src/Security/IdentityResolver.php`, `src/Security/LoginRedirect.php`, `src/Controller/Public/ConnectController.php`, `templates/public/security/consume.html.twig`, `assets/controllers/broker_pass_controller.js`
- Modify: `src/Security/FormLoginAuthenticator.php` (délègue à `LoginRedirect`), `config/packages/security.yaml` (authenticator ajouté), `translations/messages+intl-icu.fr.xlf`
- Test: `tests/Functional/BrokerLoginTest.php`, `tests/Security/IdentityResolverTest.php`

**Interfaces:**
- Consumes: `PassCodec::verify`, `UserManager::link`, `UserManager::createFromInvitation`.
- Produces: `Starter::start(Request, IdentityProvider, string $mode = 'login'): RedirectResponse`. Clés de session : `broker_nonce`, `broker_mode` (`login` | `link` | `invitation`), `broker_invitation` (écrite seulement par le POST d'invitation, tâche 5), `broker_return_invitation` (le `?invitation=` de la page de connexion : ramène à l'acceptation, ne crée rien).
- Produces: `IdentityResolver::resolve(Identity, ?Invitation $creating): User` (lève `CustomUserMessageAuthenticationException('socialAccountUnknown')`). Ordre : lien, adresse si `emailVerified`, invitation de création, refus.
- Produces: `LoginRedirect::after(Request, string $firewall): RedirectResponse`, la logique actuelle de `FormLoginAuthenticator::onAuthenticationSuccess()`.
- Routes : `public_connect` `GET /connect/{provider}`, `public_connect_consume` `GET|POST /connect/consume`.
- `BrokerAuthenticator` : `supports` = POST sur `public_connect_consume` en mode `login` ou `invitation`. Il retire `broker_nonce` de la session avant tout contrôle, vérifie le pass contre `Origins::of($request)`, passe le compte par `UserChecker`, pose `RememberMeBadge`. Pendant « Se connecter comme » (`IS_IMPERSONATOR`), il refuse.
- Le contrôleur Stimulus lit `location.hash`, efface le fragment (`history.replaceState`), poste `pass` dans un formulaire caché.
- Clés : `socialAccountUnknown` (« Aucun compte Tarmac ne porte cette adresse. Connecte-toi avec ton e-mail, puis relie Google ou Microsoft depuis ton profil. »), `socialLoginFailed`, `socialPassExpired`.

- [ ] **Step 1:** tests du resolver : lien trouvé ; adresse Google vérifiée → lien écrit ; adresse Microsoft professionnelle sans `xms_edov` → refus ; adresse inconnue → refus. Tests fonctionnels (pass forgé avec la clé privée de test et le nonce posé par `GET /connect/google`) : connexion puis redirection vers `public_clubs` ; pass rejoué → refus ; pass expiré → refus ; compte désactivé → refus ; `?invitation=` sur la connexion d'un compte existant → redirection vers `/invitation/{token}` ; pass pendant `_switch_user` → aucune connexion.
- [ ] **Step 2:** `bin/phpunit tests/Functional/BrokerLoginTest.php tests/Security/IdentityResolverTest.php` → échec.
- [ ] **Step 3:** implémenter. `InvitationLoginTest` doit rester vert après l'extraction de `LoginRedirect`.
- [ ] **Step 4:** `bin/phpunit tests/Functional tests/Security` → succès.
- [ ] **Step 5:** commit `feat(security): connexion avec Google ou Microsoft`.

### Task 5: Invitation par Google ou Microsoft

**Files:**
- Modify: `src/Controller/Public/ConnectController.php`, `templates/public/security/register.html.twig`, `translations/messages+intl-icu.fr.xlf`
- Test: `tests/Functional/BrokerInvitationTest.php`

**Interfaces:**
- Consumes: `Starter::start($request, $provider, 'invitation')`, `IdentityResolver::resolve($identity, $invitation)`, `InvitationService::acceptInvitation`.
- Produces: route `public_connect_invitation` `POST /invitation/{token}/connect/{provider}`, jeton CSRF `invitation_connect`.

- [ ] **Step 1:** tests : identité inconnue avec une adresse différente → compte créé sous l'adresse invitée, adhésion créée, arrivée sur le club ; identité qui ouvre déjà un compte → ce compte rejoint le club, son adresse ne change pas ; POST sans jeton CSRF → 403 ou retour sans effet ; `GET /connect/google?invitation=…` puis pass d'une identité inconnue → aucun compte créé.
- [ ] **Step 2:** `bin/phpunit tests/Functional/BrokerInvitationTest.php` → échec.
- [ ] **Step 3:** implémenter les boutons au-dessus du formulaire d'inscription.
- [ ] **Step 4:** `bin/phpunit tests/Functional/BrokerInvitationTest.php tests/Functional/InvitationLoginTest.php` → succès.
- [ ] **Step 5:** commit `feat(invitation): accepter avec Google ou Microsoft`.

### Task 6: Le profil

**Files:**
- Create: `src/Form/ChoosePasswordType.php`
- Modify: `src/Controller/Public/ConnectController.php`, `src/Controller/Public/ProfileController.php`, `templates/public/profile/edit.html.twig`, `translations/messages+intl-icu.fr.xlf`
- Test: `tests/Functional/ProfileIdentityTest.php`

**Interfaces:**
- Consumes: `Starter::start($request, $provider, 'link')`, `UserManager::link/unlink/choosePassword`.
- Produces: `public_connect_link` `POST /profile/connect/{provider}` (CSRF `profile_link`), `public_connect_unlink` `POST /profile/disconnect/{provider}` (CSRF `profile_unlink`). Le retour en mode `link` passe par `ConnectController::consume()`, sans authenticator.
- Le profil montre « Comptes reliés » : une ligne par fournisseur, « Relier » ou « Retirer ». Sans mot de passe, il montre `ChoosePasswordType` (nouveau et confirmation) à la place de `UserPasswordType`.
- Clés : `linkedAccounts`, `linkAccount`, `unlinkAccount`, `accountLinked`, `accountUnlinked`, `socialAccountLinkedElsewhere`, `choosePassword`, `passwordChosen`.

- [ ] **Step 1:** tests : relier écrit le sub ; identité liée ailleurs → refus, aucun compte ne change ; retirer vide le sub ; un compte sans mot de passe choisit un mot de passe sans l'ancien, puis se connecte par le formulaire ; pendant `_switch_user`, relier et retirer répondent 403.
- [ ] **Step 2:** `bin/phpunit tests/Functional/ProfileIdentityTest.php` → échec.
- [ ] **Step 3:** implémenter.
- [ ] **Step 4:** `bin/phpunit tests/Functional/ProfileIdentityTest.php` → succès.
- [ ] **Step 5:** commit `feat(profile): relier, retirer, choisir un mot de passe`.

### Task 7: La page de connexion

**Files:**
- Create: `src/Twig/BrokerExtension.php`, `templates/component/brokerButtons.html.twig`, `assets/images/google.svg`, `assets/images/microsoft.svg`
- Modify: `templates/public/security/login.html.twig`, `assets/styles/app.css`, `translations/messages+intl-icu.fr.xlf`
- Test: `tests/Functional/BrokerLoginTest.php`

**Interfaces:**
- Produces: `broker_enabled(): bool` (vrai si `OAUTH_BROKER_PUBLIC_KEYS` n'est pas vide). Le composant prend `mode` (`login` | `invitation` | `link`) et l'URL de départ.
- Deux boutons sous le formulaire, séparés par « ou » : `continueWithGoogle`, `continueWithMicrosoft`. Logos officiels des fournisseurs, couleurs de leurs règles de marque. Les boutons gardent `?invitation=`.

- [ ] **Step 1:** tests : la page montre les deux boutons ; sans clé publique, aucun bouton ; avec `?invitation=abc`, le lien porte `invitation=abc`.
- [ ] **Step 2:** `bin/phpunit --filter Buttons tests/Functional/BrokerLoginTest.php` → échec.
- [ ] **Step 3:** implémenter, sans soulignement au survol.
- [ ] **Step 4:** test → succès. `symfony console lint:xliff translations/` → OK. Écran vérifié sur `https://www.tarmac.wip/login` à 320 px et 1280 px, puis une vraie connexion Google et Microsoft à travers la production, après le déploiement.
- [ ] **Step 5:** commit `feat(login): boutons Google et Microsoft`.

### Task 8: Confidentialité et domaine de l'éditeur

**Files:**
- Create: `src/Controller/Public/PrivacyController.php`, `templates/public/privacy/index.html.twig`
- Modify: `config/packages/security.yaml` (`^/confidentialite`, `^/\.well-known`), `templates/` (lien dans le pied de page public), `translations/messages+intl-icu.fr.xlf`
- Test: `tests/Functional/PrivacyTest.php`

**Interfaces:**
- Produces: `public_privacy` `GET /confidentialite` sans session ; `public_microsoft_identity` `GET /.well-known/microsoft-identity-association.json` → `{"associatedApplications":[{"applicationId":"<MICROSOFT_OAUTH_CLIENT_ID>"}]}`, 404 sans la variable.
- Le texte dit : les données du compte (nom, adresse, adhésions, saisies), ce que Google et Microsoft transmettent (identifiant, adresse, nom), qu'aucune donnée ne part chez eux, et le contact `contact@tarmac.center`. Thibault relit le texte.

- [ ] **Step 1:** tests : la page répond 200 sans session ; le JSON porte l'identifiant ; sans variable, 404.
- [ ] **Step 2:** `bin/phpunit tests/Functional/PrivacyTest.php` → échec.
- [ ] **Step 3:** implémenter (texte passé par `stop-slop`).
- [ ] **Step 4:** test → succès.
- [ ] **Step 5:** commit `feat(public): page Confidentialité`.

### Task 9: Fiche, nouveautés, vérification

**Files:**
- Create: `docs/architecture/connexion.md`, `docs/news/2026-12-13-connexion-google-microsoft` (article, format de `docs/news/README.md`)
- Test: `tests/Service/News/ContentTest.php` (existant)

- [ ] **Step 1:** fiche : les entrées, le broker, les origines, les clés, les contrôles, les tests, la rotation des clés, l'expiration du secret Microsoft (12/12/2028). Texte passé par `stop-slop`.
- [ ] **Step 2:** article de nouveautés selon `docs/news/README.md`.
- [ ] **Step 3:** `bin/phpunit` → tout vert ; sortie résumée gardée pour l'annonce.
- [ ] **Step 4:** commit `docs: fiche de la connexion et nouveauté`.

## Après la fusion (hors code)

1. Google : lien de confidentialité dans le branding, logo, publication de l'application.
2. Microsoft : URL de confidentialité, domaine de l'éditeur `tarmac.center`, ID MPN si Thibault le décide.
