# Temps passé sur une sous-tâche ouverte (#54)

## Besoin

Samedi, trois membres poncent une aile. Le travail continue dimanche. Samedi soir, un membre note le temps des trois, et la sous-tâche reste ouverte. À la clôture, le formulaire reprend ce temps.

## Règles tranchées par Thibault (13/12/2026)

- Tout membre qui peut contribuer à la sous-tâche saisit le temps des autres membres. Droit : `SubTaskVoter::CONTRIBUTE`, qui existe déjà (sous-tâche ouverte et visible par le membre).
- Une contribution par membre et par sous-tâche. Une saisie corrige le temps du membre : elle ne s'ajoute pas. Pas de migration.
- La clôture garde ses règles. Elle montre déjà les contributions enregistrées.
- La page doit rendre la correction du temps facile, sur mobile surtout : des boutons « − » et « + » font varier le temps.

## Approches

- **A, liste modifiable en place (choisie)** : chaque ligne porte ses champs, un seul bouton enregistre la liste. Mêmes gestes que la clôture.
- B, liste et crayon par ligne : page plus courte, mais un envoi par membre et deux gestes différents dans l'app.

## Écran

- Le bloc « Ma contribution » devient « Temps passé ». Il liste chaque membre noté avec ses heures et minutes, la ligne de la personne connectée en tête. Si elle n'a pas de ligne, une ligne à son nom s'ajoute, avec 1 h.
- « Ajouter un membre » ajoute une ligne avec le sélecteur de membre. Un membre déjà listé ne se choisit pas une deuxième fois.
- La corbeille retire une ligne. « Enregistrer » garde toute la liste.
- Le total se recalcule à chaque changement.
- Le membre d'une ligne enregistrée reste verrouillé, comme à la clôture.
- Sur une sous-tâche ouverte, le panneau « Temps passé » en lecture seule de la colonne de droite disparaît.

## Boutons « − » et « + » (choix de la session)

- Ils encadrent les champs heures et minutes et font varier le temps de 15 minutes, sans passer sous 0. Les champs restent modifiables au clavier.
- Ils vivent dans le gabarit du champ de temps (`time_spent_type`) : la clôture et la clôture en masse les reçoivent aussi.
- Cibles tactiles de 44 px au moins.

## Mécanique

- `ContributionListFormType` remplace `ContributionAddFormType`. Il porte la collection `contributions` de la sous-tâche, avec `ContributionItemType`.
- Route `club_subtask_contribution_save` (POST) à la place de `club_subtask_contribution_add`. La route `club_subtask_contribution_remove` disparaît : la corbeille et l'enregistrement la remplacent.
- `Service/Maintenance/ContributionManager::save()` écrit la liste et un événement « contribution » au journal de la sous-tâche. Le contrôleur ne touche pas la base.
- Deux lignes pour un même membre : l'enregistrement échoue avec un message, rien ne change.

## Hors du périmètre

- Le guide (rattrapé plus tard par `/guide`).
- Plusieurs saisies datées par membre.

## Tests

- Fonctionnels : saisie de deux membres sans changement de statut ; correction et retrait d'une ligne ; refus sur une sous-tâche close ; doublon refusé ; formulaire de clôture pré-rempli.
- Voter : `CONTRIBUTE` refusé sur une sous-tâche close ou un équipement privé hors droits.

## Révision du 13/12/2026 : un seul bloc

Thibault a relu l'écran pour trois profils. Le Gestionnaire et le pilote voyaient deux listes de temps qui ne se parlaient pas. Choix : un seul bloc « Suivi du temps », avec **Enregistrer le temps** et **Clôturer la sous-tâche**. Le bloc de clôture séparé disparaît. `ContributionListFormType` disparaît : `SubTaskCompleteFormType` sert aux deux boutons, avec l'option `with_done_by`.
