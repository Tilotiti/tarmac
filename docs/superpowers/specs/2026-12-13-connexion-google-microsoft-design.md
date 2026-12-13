# Connexion avec Google ou Microsoft : design

Ticket : [#58](https://github.com/Tilotiti/tarmac/issues/58). Décisions de Thibault, prises le 13/12/2026.

## Le but

Un membre de Tarmac se connecte avec son compte Google ou Microsoft, pour son confort au quotidien. La connexion par e-mail et mot de passe reste.

En local, Thibault veut entrer vite dans son compte : un clic sur « Google » ouvre son compte dans la copie locale de la production (`bin/database --refresh`).

## Vocabulaire

- **Fournisseur** : Google ou Microsoft.
- **Identité** : le compte d'une personne chez un fournisseur. Le fournisseur lui donne un identifiant fixe, le `sub` d'OpenID Connect. Cet identifiant ne change pas quand la personne change d'adresse.
- **Lien** : l'identifiant d'une identité, gardé sur le compte Tarmac (`User`).
- **Broker** : le seul serveur qui parle aux fournisseurs. La production joue ce rôle pour elle-même et pour le poste local.
- **Pass** : la preuve d'identité que le broker signe et remet à l'hôte qui a demandé la connexion.

## Objectifs

1. La page de connexion porte deux boutons : « Continuer avec Google » et « Continuer avec Microsoft ». Ils connectent un membre qui existe.
2. Le profil relie ou retire chaque fournisseur.
3. Le profil laisse un compte sans mot de passe en choisir un, sans ancien mot de passe.
4. La page d'invitation porte les deux boutons. Ils créent le compte et acceptent l'invitation.
5. Le poste local se connecte par Google ou Microsoft, à travers le broker de production.
6. Une page « Confidentialité » sur `www` (`/confidentialite`, sans session) dit quelles données Tarmac garde, ce que Google et Microsoft lui transmettent (identifiant, adresse, nom), et qui contacter. Google exige ce lien pour publier l'application OAuth. Après la fusion, la session pose ce lien dans le branding Google et publie l'application.

## Non-objectifs

- Aucune entrée ne crée de compte, sauf l'invitation. Le parcours « Créer mon club » garde son formulaire.
- Pas de Google One Tap, pas de lien de connexion par e-mail.
- Pas de staging : Tarmac n'a qu'une application Heroku (`tarmac`).
- Pas de troisième fournisseur (Apple, Facebook).

## Anti-objectifs

- Une identité ouvre un compte qui n'est pas le sien. Le contrôle d'adresse, le nonce et la signature empêchent ce cas.
- Un membre perd l'accès à son compte. « Mot de passe oublié » marche toujours, même sans lien et sans mot de passe.
- Un service payant ou un compte tiers en plus. Google Cloud et Microsoft Entra restent dans leurs offres gratuites.

## Contraintes

- Google refuse une adresse de retour dont le domaine ne figure pas sur la liste des suffixes publics. `https://www.tarmac.wip` est refusé. Le poste local passe donc par le broker.
- La page de connexion vit sur `www` seulement (`SecurityController`, `host: 'www.%domain%'`). Le cookie de session couvre tout le domaine (`cookie_domain: .%domain%`). Une connexion sur `www` vaut donc pour chaque club. Une seule adresse de retour suffit par fournisseur : `https://www.tarmac.center/connect/{fournisseur}/check`.
- Le domaine de production est `tarmac.center` (`DOMAIN` sur Heroku).
- L'authentification vit dans `src/Security/`. Les écritures sur `User` passent par `Service/User/UserManager`. Aucun contrôleur n'écrit en base.
- Les sessions PHP vivent déjà en base (`PdoSessionHandler`).
- Traductions dans `translations/messages+intl-icu.fr.xlf`, clés en `lowerCamelCase`. Templates en camelCase.

## Les décisions de Thibault

| Cas | Décision |
|---|---|
| Pourquoi | Le confort au quotidien. En local, la rapidité de connexion. |
| Adresse inconnue | Refus avec un message : « Aucun compte Tarmac ne porte cette adresse. Connecte-toi avec ton e-mail, puis relie Google depuis ton profil. » |
| Retrait du lien | Oui, un bouton « Retirer » dans le profil. |
| Mot de passe plus tard | Dans le profil : « Choisir un mot de passe », sans le champ « ancien mot de passe », quand le compte n'en a pas. |
| Invitation, adresse différente | Accepter et relier : le compte prend l'adresse invitée, l'identité reste liée. |
| Stockage du lien | Deux colonnes sur `User` : `googleSubject` et `microsoftSubject`. |

Calls de la session, que Thibault n'a pas contredits :

- La production sert de broker. Le poste local garde seulement la clé publique.
- Microsoft accepte les comptes personnels et professionnels (tenant `common`).
- Un compte admin se relie par l'adresse comme les autres. Google (`email_verified`) et Microsoft (`xms_edov`, ou adresse d'un compte personnel, que Microsoft vérifie) garantissent l'adresse. Thibault entre ainsi dans son compte en un clic, en local comme en production.

## Les approches

1. **Broker en production, `knpuniversity/oauth2-client-bundle` (retenue).** Une application OAuth par fournisseur, une adresse de retour. Le local marche sans config chez Google. Coût : un pass signé Ed25519, un nonce de session, une page de retour qui lit le fragment de l'URL.
2. **OAuth direct dans chaque environnement.** Plus simple, mais Google refuse `.wip`. Il faudrait changer le domaine local de Tarmac. Écartée.
3. **Service d'identité hébergé (Auth0, Firebase).** Un compte tiers et les limites d'une offre gratuite, pour un besoin que le bundle couvre. Écartée.

## Le parcours

### Connexion

1. Le bouton ouvre `GET /connect/{fournisseur}` sur l'hôte courant (`www`). Le démarreur garde en session un nonce aléatoire de 128 bits, puis envoie le navigateur au broker : `OAUTH_BROKER_URL/connect/{fournisseur}/broker?target=<origine>&nonce=<nonce>`. L'origine porte le schéma, l'hôte et le port de la requête.
2. Le broker accepte seulement une origine (schéma, hôte, port) de cette liste. Sinon : 404.
   - `https://www.tarmac.center`, la production elle-même ;
   - `https://www.tarmac.wip`, le poste local derrière le proxy Symfony ;
   - `http` ou `https`, un hôte `localhost` ou en `.localhost`, sur n'importe quel port : un serveur local lancé par une session de Claude, par exemple.

   Un pass pour une origine locale ne vaut que sur un poste qui porte la clé publique. Il ne donne à son porteur que sa propre identité. Il mène un parcours OAuth ordinaire, avec `state` et PKCE dans sa propre session.
3. Au retour du fournisseur (`/connect/{fournisseur}/check`), le broker signe un pass : identité, origine, nonce, expiration à 60 secondes. Il renvoie le navigateur vers `<origine>/connect/consume#pass=…`. Le fragment ne part jamais au serveur : aucun journal ne lit le pass.
4. La page `/connect/consume` lit le fragment avec un contrôleur Stimulus et poste le pass.
5. L'authenticator vérifie la signature contre `OAUTH_BROKER_PUBLIC_KEYS`, l'origine, l'expiration et le nonce. Il retire le nonce de la session avant tout contrôle : un pass sert une fois.
6. `SocialAccountResolver` (nom provisoire, dans `src/Security/`) trouve le compte :
   1. par le lien (`googleSubject` ou `microsoftSubject`) ;
   2. sinon par l'adresse, si le fournisseur la garantit (`email_verified` chez Google ; chez Microsoft, la claim `xms_edov` ou un compte personnel). Le resolver écrit alors le lien, par `UserManager` ;
   3. sinon par l'invitation gardée en session par le POST de la page d'invitation (voir plus bas) ;
   4. sinon : refus, message `socialAccountUnknown`.
7. `UserChecker` refuse un compte désactivé, comme pour le mot de passe.
8. Après la connexion, le membre arrive au même endroit qu'avec son mot de passe : la logique de `FormLoginAuthenticator::onAuthenticationSuccess()` (invitation, page demandée, club, liste des clubs). Le code commun passe dans un service ou un trait partagé.

### Relier et retirer, depuis le profil

- « Relier » part d'un POST avec jeton CSRF (`profile_link`). Le pass qui revient ne connecte personne : il écrit le lien sur le compte connecté.
- Une identité déjà liée à un autre compte : refus, message `socialAccountLinkedElsewhere`.
- « Retirer » part d'un POST avec jeton CSRF. `UserManager` vide la colonne.
- Pendant « Se connecter comme » (`switch_user`), le profil ne relie ni ne retire rien.

### Choisir un mot de passe

- Si `User::getPassword()` est vide, le profil montre « Choisir un mot de passe » : nouveau mot de passe et confirmation, sans l'ancien.
- Sinon, le formulaire actuel reste.

### Invitation

- La page d'inscription d'une invitation (`public_invitation_accept`, formulaire `register.html.twig`) porte les deux boutons. Ils partent d'un POST avec jeton CSRF (`invitation_connect`), qui garde le jeton d'invitation en session. Un GET ne garde jamais d'invitation : un lien piégé ne crée pas de compte.
- Au retour, si aucun compte ne porte le lien ni l'adresse, le resolver crée le compte sous l'adresse invitée, avec le prénom et le nom de l'invitation ou de l'identité, `verified = true`, sans mot de passe, puis écrit le lien. `InvitationService::acceptInvitation()` crée l'adhésion.
- Si l'adresse invitée a déjà un compte, la page envoie déjà vers la connexion avec `?invitation=` : les boutons de la page de connexion gardent ce jeton, et le retour mène à l'acceptation, comme avec le mot de passe.
- La session garde deux états distincts. Le jeton venu de `?invitation=` sur la page de connexion sert seulement à revenir sur la page d'acceptation après la connexion : il ne crée jamais de compte. Le jeton du POST `invitation_connect` permet seul la création.
- « Accepter et relier » vaut seulement pour un compte créé. Si l'identité ouvre déjà un compte (par le lien ou par l'adresse), Tarmac connecte ce compte et accepte l'invitation pour lui, comme le fait aujourd'hui un membre connecté. Tarmac ne change jamais l'adresse d'un compte qui existe.

### Le poste local

- `.env` porte `OAUTH_BROKER_URL=https://www.tarmac.center` et la clé publique. Le poste local n'a ni clé privée ni secret de fournisseur.
- Sans `OAUTH_BROKER_PUBLIC_KEYS`, la page de connexion cache les boutons.

## Le modèle

- `User::googleSubject` et `User::microsoftSubject` : `string`, 255, nullables, uniques. Une migration les ajoute.
- `User::$password` est déjà nullable.

## Configuration

État au 13/12/2026 : tout est posé.

- Google Cloud, projet `tarmac-517610` : client « Tarmac broker », type Application Web, retour `https://www.tarmac.center/connect/google/check`. Écran de consentement Externe, en mode Test jusqu'à la page « Confidentialité ».
- Microsoft Entra, annuaire du compte personnel de Thibault : application « Tarmac », ID `4c72a124-da78-4736-a068-3529f2511888`, tout annuaire et comptes personnels, retour `https://www.tarmac.center/connect/microsoft/check`. Revendications facultatives du jeton d'ID : `email` et `xms_edov`. Secret « Heroku production », expire le 12/12/2028.
- Limite Microsoft : sans éditeur vérifié (ID MPN), un compte professionnel d'un autre annuaire ne peut pas consentir seul. Son administrateur doit approuver Tarmac. Les comptes personnels (Outlook, Hotmail) ne sont pas concernés.

| Variable | Production | Local |
|---|---|---|
| `OAUTH_BROKER_URL` | `https://www.tarmac.center` | `https://www.tarmac.center` |
| `OAUTH_BROKER_PUBLIC_KEYS` | clé publique | clé publique |
| `OAUTH_BROKER_PRIVATE_KEY` | clé privée | absente |
| `GOOGLE_OAUTH_CLIENT_ID`, `_SECRET` | oui | absents |
| `MICROSOFT_OAUTH_CLIENT_ID`, `_SECRET` | oui | absents |
| `MICROSOFT_OAUTH_TENANT` | `common` | absent |

Thibault crée les applications chez Google Cloud et Microsoft Entra, puis pose les config vars Heroku. La session lui donne les étapes et l'adresse de retour au moment où elle en a besoin.

## Écrans

- Connexion : les deux boutons sous le formulaire, séparés par « ou ». Logos officiels des fournisseurs, en SVG, cibles de 44 px au moins.
- Profil : un bloc « Comptes reliés », une ligne par fournisseur, avec « Relier » ou « Retirer ».
- Invitation : les deux boutons au-dessus du formulaire d'inscription.

## Tests

- L'authenticator : signature, hôte, expiration, nonce réutilisé, compte désactivé.
- Le resolver : lien, adresse garantie, adresse non garantie, invitation avec adresse différente, adresse inconnue.
- Le profil : relier, retirer, identité liée ailleurs, choisir un mot de passe.
- Le broker : hôte refusé, route absente sans clé privée.

## Documentation

- Fiche `docs/architecture/connexion.md`, nouvelle, dans le même commit que le code.
- Guide utilisateur : la PR n'y touche pas. Le skill `/guide` le rattrape (`docs/architecture/guide.md`).
- Une entrée de nouveautés dans `docs/news/`.

## Laissé au builder

- Le nom exact du resolver et du démarreur.
- La forme du code partagé avec `FormLoginAuthenticator`.
- Le placement des routes (`/connect/…`) dans un contrôleur `Public/` sur `www`.
