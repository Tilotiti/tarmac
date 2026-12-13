# L'administration

## Ce que voit l'administrateur

- L'administration vit sur `www`, sous `/admin`. Elle demande `ROLE_ADMIN`.
- Le tableau de bord (`/admin`, `admin_dashboard`) montre l'usage de Tarmac en trois parties.
  - **Vue d'ensemble :** clubs actifs sur 7 et sur 30 jours, membres qui agissent et membres venus sur 30 jours, et le graphique des actions de tous les clubs actifs.
  - **Clubs :** une carte par club, triée par date de la dernière action. Elle donne les membres, les équipements, les actions et les sous-tâches réalisées sur 30 jours, les dates de la dernière action et de la dernière visite, les fonctions utilisées avec leurs actions, et l'état du club.
  - **Fonctions :** pour chaque fonction, les clubs actifs qui s'en sont servis sur 30 jours, et leurs actions.
- La fiche d'un club (`/admin/clubs/{id}`, `admin_club_show`) montre le même graphique, pour ce club seul.
- Le graphique (`templates/admin/usageHistory.html.twig`) empile les actions par fonction, une barre par période : 12 semaines par défaut, 12 mois avec `?period=month`. Une fonction sans action sur la fenêtre ne figure pas. Chaque fonction garde sa couleur (`Feature::color()`, palette catégorielle validée pour les daltoniens). Le survol d'un segment donne la fonction, la période et le nombre. « Voir les chiffres » ouvre le tableau : quatre couleurs ont un contraste faible sur le fond blanc, et le tableau leur sert de relais.
- Ces écrans ne nomment aucun membre.

## Le vocabulaire

- **Action :** une ligne datée qu'un membre crée dans une fonction (`Service/Usage/Feature`).

| Fonction | Ligne | Date | Auteur |
|---|---|---|---|
| Maintenance | `SubTask` | `doneAt` | `completedBy`, sinon `doneBy` |
| Validation | `SubTask` | `inspectedAt` | `inspectedBy` |
| Saisie de temps | `Contribution` | `createdAt` | le membre de l'adhésion |
| Plans appliqués | `PlanApplication` | `appliedAt` | `appliedBy` |
| Anomalies | `Anomaly` | `createdAt` | `createdBy` |
| Achats | `Purchase` | `createdAt` | `createdBy` |
| Invitations | `Invitation` | `createdAt` | aucun : la table ne le garde pas |
| Demandes d'adhésion | `JoinRequest` | `handledAt` | `handledBy`, le gestionnaire qui traite |

- **Club actif :** un club qui a au moins une action dans les 30 derniers jours.
- **État d'un club** (`Service/Usage/ClubState`), dans cet ordre :
  - jamais démarré : aucune sous-tâche réalisée depuis la création du club ;
  - actif : au moins une action sur 30 jours, et au moins la moitié des actions des 30 jours d'avant ;
  - en baisse : au moins une action sur 30 jours, mais moins de la moitié des actions des 30 jours d'avant ;
  - lecture seule : aucune action sur 30 jours, mais au moins une visite ;
  - endormi : ni action ni visite sur 30 jours.

## Les clubs écartés

- Un club au sous-domaine réservé (`SubdomainService::RESERVED`, dont `demo`) n'entre dans aucun chiffre.
- Un club désactivé figure dans la liste avec un badge. Il n'entre ni dans la vue d'ensemble ni dans les fonctions.
- Une action datée dans le futur ne compte pas.

## La dernière visite

- `Membership::lastVisitAt` porte le jour de la dernière visite du membre dans l'espace du club. La migration du 13/12/2026 l'ajoute vide : l'écran affiche « jamais » pour une visite inconnue.
- `EventListener/Membership/VisitListener` écoute la réponse de chaque requête principale de moins de 400. Il prend le club que la page a déjà résolu (`ClubResolver::getClub()`) et l'adhésion du membre dans les adhésions du club. Pour un membre, le voteur les a déjà chargées : aucune requête de plus. Pour un administrateur, le voteur répond sans les charger : une requête de plus par page.
- `Service/Membership/MembershipManager::markVisit()` compare la date en mémoire avec le jour courant. Il écrit au plus une fois par jour, par un `UPDATE` ciblé qui n'enregistre aucune autre entité. Il garde le jour à minuit, sans l'heure.
- La page Confidentialité mentionne cette date.

## Les comptages

- `Service/Usage/Report` lit les chiffres en SQL (DBAL), par requêtes groupées : aucune collection ne se charge. Une requête par club et par fonction sert les clubs, la vue d'ensemble et les fonctions.
- `Report::history()` compte les actions par fonction et par période (`Service/Usage/Period`), pour un club ou pour tous les clubs actifs. Trois autres requêtes donnent la vue d'ensemble et les clubs.
- `Report` prend la date courante en argument : les tests fixent leur fenêtre.

## Tests

- `tests/Service/Usage/ReportTest` : états, comptages par club et par fonction, historique d'un club et sa fiche, vue d'ensemble, historique de tous les clubs, club de démonstration et club désactivé, rendu de `/admin`.
- `tests/Service/Usage/PeriodTest` : début de la fenêtre et pas, en semaines et en mois.
- `tests/Service/Membership/MembershipManagerTest` : une écriture par jour au plus, une page de club note la visite, une page de `www` non.
- `tests/Functional/AdminClubTest` : la liste et la fiche d'un club.
