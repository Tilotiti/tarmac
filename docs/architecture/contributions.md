# Sous-tâches et contributions

## Ce que voit la personne

- Une tâche d'entretien se découpe en sous-tâches. Une contribution note le temps qu'un membre a passé sur une sous-tâche.
- Sur une sous-tâche ouverte, le bloc **Suivi du temps** liste une ligne par membre : son nom, ses heures et ses minutes, une corbeille. La ligne de la personne connectée vient en tête. Si elle n'en a pas, une ligne à son nom s'ajoute, avec 1 h.
- **Ajouter un membre** ajoute une ligne avec un sélecteur. Un membre déjà listé ne s'y choisit pas une deuxième fois.
- **Enregistrer le temps** garde toute la liste. Le statut de la sous-tâche ne change pas.
- Les boutons « − » et « + » de chaque champ de temps font varier le temps de 15 minutes, sans passer sous 0. Ils servent aussi à la clôture et à la clôture en masse.
- Sur une sous-tâche ouverte, le panneau en lecture seule de la colonne de droite disparaît : le bloc **Suivi du temps** le remplace. Sur une sous-tâche close, le panneau revient.
- Le formulaire **Clôturer la sous-tâche** reprend les contributions enregistrées. Le membre d'une ligne enregistrée reste verrouillé.

## Les règles

- Tout membre qui peut contribuer note le temps de n'importe quel membre du club (`SubTaskVoter::CONTRIBUTE` : sous-tâche ouverte, visible par le membre). Décision de Thibault du 13/12/2026 (#54).
- Une contribution par membre et par sous-tâche (contrainte `UNIQ_CONTRIBUTION`). Une saisie corrige le temps : elle ne s'ajoute pas.
- L'ajout en masse (`club_subtasks_bulk_add_contribution`) note le temps de la personne connectée sur plusieurs sous-tâches. Il remplace aussi le temps existant.
- La clôture garde ses propres règles (`SubTaskVoter::DO`, pilote pour un aéronef). Elle fusionne deux lignes d'un même membre en additionnant leur temps.

## La mécanique

- `Form/ContributionListFormType` porte la collection `contributions` de la sous-tâche, avec `Form/ContributionItemType` pour chaque ligne. `templates/club/task/subtask/timeSpentPanel.html.twig` l'affiche.
- `ContributionController::save` (`club_subtask_contribution_save`, POST) passe la sous-tâche au formulaire, puis à `Service/Maintenance/ContributionManager::save()`.
- `ContributionManager::save()` écarte une ligne sans membre, refuse deux lignes d'un même membre (`DuplicateContributionException`, rien n'est écrit), écrit un événement « contribution » au journal. Une ligne retirée puis rajoutée pour le même membre réutilise la contribution en base : Doctrine insère avant de supprimer, et la contrainte d'unicité casserait l'enregistrement.
- `Form/TimeSpentType` convertit les heures et minutes en heures décimales. Son gabarit `templates/form/time_spent_type.html.twig` porte les boutons, que `assets/controllers/time_stepper_controller.js` anime.
- `contribution-members-filter` masque les membres déjà pris dans les sélecteurs. Il traite les lignes de la dernière à la première : une ligne ajoutée cède son membre à une ligne plus ancienne.
- `contribution-total` recalcule le total à chaque changement.

## Tests

- `tests/Functional/ContributionSaveTest` : saisie de deux membres sans changer le statut, correction et retrait, ligne retirée puis rajoutée, doublon refusé, ligne sans membre écartée, refus sur sous-tâche close, sur matériel privé et hors du club, ligne de la personne connectée, clôture pré-remplie.
- `tests/Functional/SubTaskCompletionTest` : une ligne sans membre à la clôture.
