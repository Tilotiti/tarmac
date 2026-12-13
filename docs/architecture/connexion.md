# La connexion

## Ce que voit la personne

- La page de connexion garde l'e-mail et le mot de passe. Sous le formulaire, après « ou », deux boutons : **Continuer avec Google** et **Continuer avec Microsoft**.
- Le formulaire d'inscription d'une invitation montre les deux boutons au-dessus du mot de passe. Le compte créé prend l'adresse invitée, même si Google ou Microsoft donne une autre adresse. Il naît sans mot de passe.
- Le profil porte un bloc **Comptes reliés** : une ligne par fournisseur, avec **Relier** ou **Retirer**. Un compte sans mot de passe voit **Choisir mon mot de passe**, sans le champ de l'ancien.
- Après la connexion, un membre d'un seul club arrive dans son club. Les autres membres et l'administrateur arrivent sur **Mes clubs** (`/clubs`). Une invitation ou une page demandée passe avant.
- Le menu du compte commence par **Mes clubs**, dans chaque espace. La page s'ouvre alors même avec un seul club (décision du 13/12/2026).
- Une adresse inconnue n'ouvre jamais de compte. Le membre lit : « Aucun compte Tarmac ne porte cette adresse », et se connecte d'abord avec son e-mail.
- **Mot de passe oublié** marche toujours, avec ou sans lien, avec ou sans mot de passe.
- Les boutons n'apparaissent que sur un environnement qui porte `OAUTH_BROKER_PUBLIC_KEYS`.

## Le broker

Google refuse une adresse de retour hors de la liste publique des suffixes : `.wip` et `.localhost` n'y sont pas. La production parle donc seule à Google et à Microsoft, pour tous les environnements.

1. Le bouton mène à `/connect/{provider}` sur l'environnement du membre. `Security/Broker/Starter` pose un nonce en session, puis envoie le navigateur vers `{OAUTH_BROKER_URL}/connect/{provider}/broker?target={origine}&nonce={nonce}`.
2. La production (`Controller/Public/BrokerController`) vérifie l'origine, garde l'origine et le nonce dans sa propre session, et mène un parcours OAuth ordinaire, avec `state` et PKCE S256.
3. Au retour, elle lit l'identité, signe un pass Ed25519 valable 60 secondes, et renvoie le navigateur vers `{origine}/connect/consume#pass=…`. Le pass voyage dans le fragment : aucun serveur, aucun journal, aucun `Referer` ne le voit.
4. La page `/connect/consume` charge le contrôleur Stimulus `broker-pass`. Il efface le fragment de l'historique et poste le pass.
5. `Security/BrokerAuthenticator` retire le nonce de la session, vérifie la signature, l'origine, l'expiration et le nonce, puis connecte le compte que donne `Security/IdentityResolver`. `UserChecker` refuse un compte désactivé, comme pour le mot de passe.
6. Le membre arrive au même endroit qu'avec son mot de passe : `Security/LoginRedirect` sert aux deux authenticators. `LoginRedirect::toClubs()` porte la règle du club unique. La page `/clubs` ne redirige pas.

Le broker ne connecte personne. Sur la production, demandeur et broker partagent la session : le broker range son nonce sous `broker_issue_nonce`, jamais sous `broker_nonce`, la clé que l'authenticator croit.

## Les origines

`Security/Broker/Origins` liste les origines que le broker sert :

- `https://www.{DOMAIN}`, la production elle-même ;
- `https://www.tarmac.wip`, le serveur local derrière le proxy Symfony ;
- `http(s)://localhost` et `http(s)://*.localhost`, sur n'importe quel port.

Un pass pour une origine locale ne sert qu'à un poste qui porte la clé publique : la clé privée reste sur Heroku.

## Les comptes

`IdentityResolver` cherche, dans l'ordre :

1. le compte relié à cette identité (`User::googleSubject` ou `User::microsoftSubject`, le `sub` OpenID Connect) ;
2. le compte de l'adresse, quand le fournisseur garantit l'adresse. Le lien s'écrit alors. Google la garantit par `email_verified`. Microsoft la garantit pour un compte personnel (tenant `9188040d-6c67-4c5b-b112-36a304b66dad`) et pour un compte professionnel dont le jeton porte `xms_edov` ;
3. un compte neuf, seulement depuis le formulaire d'une invitation (`POST /invitation/{token}/connect/{provider}`, jeton CSRF `invitation_connect`).

Sinon, il refuse. Le `?invitation=` de la page de connexion ramène à l'acceptation après la connexion, et ne crée jamais de compte.

Un compte déjà relié à une identité garde ce lien quand une autre identité du même fournisseur se présente avec son adresse garantie.

Un compte porte une identité par fournisseur. « Relier » refuse une seconde identité du même fournisseur : le membre retire d'abord la première.

« Retirer » vide la colonne, sans autre marque. Une identité dont le fournisseur garantit l'adresse du compte refait le lien à sa connexion suivante : son titulaire lit aussi la boîte de cette adresse, et « Mot de passe oublié » lui ouvrirait le compte de toute façon. L'aide du bloc **Comptes reliés** le dit (décision du 13/12/2026).

Le profil relie par le même aller-retour, en mode `link` : `ConnectController` vérifie le pass sans changer de session, et refuse une identité déjà reliée à un autre compte. Toutes les écritures passent par `Service/User/UserManager` : `link`, `unlink`, `choosePassword`, `createFromInvitation`.

Pendant **Se connecter comme**, un pass ne connecte personne, et le profil ne relie ni ne retire rien.

## La configuration

| Variable | Où | Rôle |
|---|---|---|
| `OAUTH_BROKER_URL` | partout | L'adresse du broker : `https://www.tarmac.center`. |
| `OAUTH_BROKER_PUBLIC_KEYS` | partout | Les clés publiques Ed25519, en base64, séparées par des virgules. Sans elles, aucun bouton. |
| `OAUTH_BROKER_PRIVATE_KEY` | production | La clé privée Ed25519 qui signe les pass. Sans elle, les routes du broker répondent 404. |
| `GOOGLE_OAUTH_CLIENT_ID`, `GOOGLE_OAUTH_CLIENT_SECRET` | production | Le client « Tarmac broker » du projet Google Cloud `tarmac-517610`. |
| `MICROSOFT_OAUTH_CLIENT_ID`, `MICROSOFT_OAUTH_CLIENT_SECRET` | production | L'application « Tarmac » de Microsoft Entra, tenant Henry Corp (`0867a114-f5d4-4387-a9a8-55c01a6f6605`), comptes professionnels et personnels. Domaine de l'éditeur : `henry.pro`. |
| `MICROSOFT_OAUTH_TENANT` | production | `common`. |

Les adresses de retour déclarées chez Google et Microsoft : `https://www.tarmac.center/connect/google/check` et `https://www.tarmac.center/connect/microsoft/check`. `tests/bootstrap.php` tire une paire de clés à chaque lancement : les tests signent leurs propres pass.

Le broker et le pass passent par l'extension PHP `sodium`. `composer.json` la demande (`ext-sodium`) : sans cette ligne, le buildpack PHP de Heroku ne l'installe pas, et `/connect/{provider}/broker` répond 500.

### Changer la paire de clés

1. Générez une paire Ed25519 (`sodium_crypto_sign_keypair()`).
2. Ajoutez la nouvelle clé publique à `OAUTH_BROKER_PUBLIC_KEYS`, sur Heroku, dans `.env` et dans chaque `.env.local`.
3. Remplacez `OAUTH_BROKER_PRIVATE_KEY` sur Heroku.
4. Retirez l'ancienne clé publique.

### Le secret Microsoft

Le secret « Heroku production » expire le **12/12/2028**. Avant cette date, créez un secret dans Entra (« Certificats et secrets »), puis remplacez `MICROSOFT_OAUTH_CLIENT_SECRET` sur Heroku.

## La page Confidentialité

Google et Microsoft demandent une page de confidentialité pour publier l'application. `Controller/Public/PrivacyController` sert `/confidentialite`, liée depuis le pied de page. Il sert aussi `/.well-known/microsoft-identity-association.json`, qui prouverait à Microsoft que l'application appartient à `www.tarmac.center`. En production, l'Apache du buildpack PHP de Heroku refuse tout chemin qui commence par un point, `.well-known` compris (erreur 403) : la route ne répond pas. Le domaine de l'éditeur reste donc `henry.pro`, que le tenant Henry Corp a vérifié par DNS.

## Tests

- `tests/Security/Broker/` : le pass (signature, origine, expiration, clé inconnue), les origines, les règles d'adresse garantie.
- `tests/Security/IdentityResolverTest` : lien, adresse garantie, adresse Microsoft professionnelle sans `xms_edov`, adresse inconnue.
- `tests/Functional/BrokerTest` : le départ vers Google et Microsoft avec PKCE, les 404.
- `tests/Functional/BrokerLoginTest` : connexion, pass rejoué ou expiré, compte désactivé, `?invitation=`, **Se connecter comme**, les boutons.
- `tests/Functional/BrokerInvitationTest` : compte créé sous l'adresse invitée, identité déjà reliée, CSRF.
- `tests/Functional/ProfileIdentityTest` : relier, retirer, identité reliée ailleurs, choisir un mot de passe.
- `tests/Functional/LoginArrivalTest` : l'arrivée après connexion. `tests/Functional/UserMenuTest` : l'entrée **Mes clubs** du menu.
- `tests/Functional/PrivacyTest` : la page et le fichier de Microsoft.

Une vraie connexion Google ou Microsoft ne passe que par la production : aucun test automatique ne la joue.
