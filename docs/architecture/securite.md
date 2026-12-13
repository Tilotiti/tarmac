# Sécurité : Voters et club du sous-domaine

## Ce que voit la personne

- Un membre ouvre une tâche, une sous-tâche, une anomalie, un achat, un plan, une application de plan, un équipement, une fiche de membre, un carnet, une invitation, une demande d'adhésion ou une spécialisation seulement depuis le sous-domaine de son club. Exemple : une tâche du club `chartres` s'ouvre sur `chartres.<domaine>`.
- Depuis le sous-domaine d'un autre club, la même adresse répond 404 (page introuvable). La règle vaut pour un membre des deux clubs et pour un administrateur de Tarmac.
- Une adresse de sous-tâche nomme sa tâche (`/tasks/{taskId}/subtasks/{id}`). Si `taskId` ne désigne pas la tâche de la sous-tâche, l'adresse répond 404.
- Un membre qui ouvre le bon sous-domaine sans le droit d'agir reçoit 403 (accès refusé), comme avant.

## Les règles

- Le sous-domaine fixe le club. `ClubResolver::resolve()` le lit dans la requête.
- Un objet d'un club n'existe que sur le sous-domaine de ce club. Ailleurs, la route répond 404 et non 403 : elle ne révèle pas qu'un objet porte cet identifiant dans un autre club.
- Ce contrôle passe avant les rôles. Un Gestionnaire des deux clubs ne gagne rien à changer de sous-domaine : l'écran d'un club ne liste que ses propres membres et spécialisations, et un objet d'un autre club ne doit jamais recevoir ces valeurs.
- Un contrôleur ne vérifie jamais le club lui-même. Il passe l'objet à un Voter par `#[IsGranted(attribut, 'objet')]`.

## La mécanique

- `ClubResolver::assertCurrent(Club $club)` lève une `NotFoundHttpException` quand le sous-domaine porte un autre club. Sans club résolu (`www`, console, message), il ne vérifie rien.
- Chaque Voter d'objet l'appelle juste après le contrôle de connexion, avant le cas de l'administrateur :
  - `TaskVoter` : le club de la tâche ;
  - `SubTaskVoter` : le club de la tâche de la sous-tâche ;
  - `AnomalyVoter` et `PurchaseVoter` : le club de l'objet.
- `ClubVoter` (`VIEW`, `MANAGE`, `INSPECT`, `PILOT`) accepte trois sortes de sujet :
  - un `Club` : il vaut tel quel, sans contrôle du sous-domaine (écrans `www`, administration, menu des clubs) ;
  - un objet d'un club (`Task`, `SubTask`, `Plan`, `PlanApplication`, `Equipment`, `Membership`, `Invitation`, `JoinRequest`, `Specialisation`) : le Voter prend son club et appelle `assertCurrent()` ;
  - aucun sujet : le club du sous-domaine.
- `PlanController` et `PlanApplicationController` passent le plan ou l'application à `ClubVoter`, par exemple `#[IsGranted('MANAGE', 'plan')]`. `EquipmentController`, `MemberController`, `LogbookController`, `InvitationController` et `SpecialisationController` font de même avec leur objet : `#[IsGranted('VIEW', 'equipment')]`, `#[IsGranted('MANAGE', 'specialisation')]`. Le basculement de priorité d'une tâche ou d'une sous-tâche, seule ou en masse, fait de même (`#[IsGranted('MANAGE', 'task')]`).
- Deux règles de rôle restent dans un contrôleur, après le Voter : un équipement privé ne s'ouvre qu'à un Gestionnaire ou à l'un de ses propriétaires (`EquipmentController::show`), et le carnet d'un membre ne s'ouvre qu'à lui, à un Gestionnaire, à un Qualifié ou à un administrateur (`LogbookController::show` et `pdf`). Elles ne comparent pas le club.
- Une route qui porte une tâche dans son URL passe cette tâche à `TaskVoter` : les actions en masse sur les sous-tâches (`SubTaskBulkController`) et le rattachement d'une anomalie à une tâche (`AnomalyController::linkSubTasks`, `TaskVoter::VIEW`).
- `AnomalyBulkController` ne lit aucun objet dans l'URL. Il cherche les anomalies cochées parmi celles du club du sous-domaine (`AnomalyRepository::queryAll()`) et ignore les autres.
- Le lien entre `taskId` et la sous-tâche passe par `#[MapEntity]` : `SubTaskController::SUBTASK_OF_TASK` cherche la sous-tâche par `id` et `task`. `ContributionController::save` fait de même avec `subTaskId`. Sans résultat, Symfony répond 404.
- Un Voter qui lève une exception casse tout appel à `is_granted()` sur un objet d'un autre club, même dans un gabarit. Un écran de club n'affiche que les objets de son club : ce cas ne se produit pas. Un écran `www` ne résout aucun club : le contrôle ne s'y applique pas.

## Tests

- `tests/Functional/SubdomainClubTest` : un membre Gestionnaire, Qualifié et pilote de deux clubs. Pour chaque contrôleur (tâche, sous-tâche, contribution, anomalie, achat, plan, application de plan, équipement, membre, carnet, invitation, spécialisation), chaque route répond 404 depuis l'autre club. La première route s'ouvre depuis le bon club. Pour les cinq derniers, un membre sans rôle reçoit 403 sur les routes des Gestionnaires, sur un équipement privé et sur le carnet d'un autre. Un `taskId` qui ne désigne pas la tâche de la sous-tâche répond 404. Les actions en masse sur les sous-tâches répondent 404 depuis l'autre club et basculent la priorité depuis le bon club, et celles sur les anomalies ignorent une anomalie d'un autre club. Un super-admin reçoit 404 depuis l'autre club.
- `tests/Service/ClubResolverTest` : `assertCurrent()` refuse un autre club, accepte le même, ne vérifie rien sur `www` ni sans requête.
- `tests/Functional/ContributionSaveTest::testMemberOfTwoClubsCannotWriteOnTheOtherClubFromThisSubdomain` : le temps d'une sous-tâche d'un autre club.
- `tests/Security/ClubVoterTest` : `ClubVoter` avec un club en sujet ou sans sujet.
