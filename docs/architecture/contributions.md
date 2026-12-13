# Sous-tâches et contributions

## Ce que voit la personne

- Une tâche d'entretien se découpe en sous-tâches. Une contribution note le temps qu'un membre a passé sur une sous-tâche.
- Sur une sous-tâche ouverte, le bloc **Suivi du temps** liste une ligne par membre : son nom, ses heures et ses minutes, une corbeille. La ligne de la personne connectée vient en tête. Si elle n'en a pas, une ligne à son nom s'ajoute, à 0 h.
- **Ajouter un membre** ajoute une ligne avec un sélecteur. Un membre déjà listé ne s'y choisit pas une deuxième fois.
- **Enregistrer le temps** garde toute la liste. Le statut de la sous-tâche ne change pas.
- Une ligne à 0 h n'enregistre rien. Un temps déjà enregistré qu'on remet à 0 h s'efface.
- Pour qui peut réaliser la sous-tâche (`SubTaskVoter::DO`), le même bloc porte **Clôturer la sous-tâche** : ce bouton enregistre la liste affichée et clôture en un geste. Le Gestionnaire y choisit aussi qui valide la réalisation. Le Qualifié le choisit seulement sur un aéronef, s'il n'est pas pilote. Les autres valident en leur nom. Qui ne peut pas réaliser la sous-tâche voit le message qui explique pourquoi.
- Les boutons « − » et « + » de chaque champ de temps font varier le temps de 15 minutes, sans passer sous 0. Ils servent aussi à la clôture et à la clôture en masse.
- Sur une sous-tâche ouverte, le panneau en lecture seule de la colonne de droite disparaît : le bloc **Suivi du temps** le remplace. Sur une sous-tâche close, le panneau revient.
- Une seule liste de temps sur la page : il n'y a plus de bloc de clôture séparé. Le membre d'une ligne enregistrée reste verrouillé.
- La clôture en masse, depuis la page de la tâche, garde son propre formulaire.

## Les règles

- Aucune heure ne naît toute seule. « Enregistrer le temps » et « Clôturer » gardent seulement les lignes au-dessus de 0 h. Une clôture sans temps noté n'enregistre aucune heure. Décision de Thibault du 13/12/2026.
- Une sous-tâche à inspecter dont le temps total vaut 0 h se clôture seulement au nom d'un Qualifié (message `timeSpentZeroRequiresClosed`).
- Tout membre qui peut contribuer note le temps de n'importe quel membre du club (`SubTaskVoter::CONTRIBUTE` : sous-tâche ouverte, visible par le membre). Décision de Thibault du 13/12/2026 (#54).
- Une contribution par membre et par sous-tâche (contrainte `UNIQ_CONTRIBUTION`). Une saisie corrige le temps : elle ne s'ajoute pas.
- L'ajout en masse (`club_subtasks_bulk_add_contribution`) note le temps de la personne connectée sur plusieurs sous-tâches. Il remplace aussi le temps existant.
- La clôture garde ses propres règles (`SubTaskVoter::DO`, pilote pour un aéronef). Sur un aéronef, le valideur est un pilote. Un Gestionnaire ou un Qualifié qui n'est pas pilote clôture au nom d'un pilote du club. Un Qualifié pilote, ou sur un matériel qui n'est pas un aéronef, valide en son nom. Décision de Thibault du 13/12/2026. Comme « Enregistrer le temps », elle refuse deux lignes d'un même membre (décision de Thibault du 13/12/2026).

## La mécanique

- `Form/SubTaskCompleteFormType` porte la collection `contributions`, avec `Form/ContributionItemType` pour chaque ligne, et le valideur `doneBy` quand l'option `with_done_by` vaut `true`. Le Gestionnaire (`MANAGE`) choisit le valideur parmi les membres, les pilotes seulement pour un aéronef. Le Qualifié (`INSPECT` sans `PILOT`) le choisit parmi les pilotes, sur un aéronef seulement. Les autres ne voient que leur nom, dans un champ caché. La variable de vue `chooses_done_by` porte ce choix pour les gabarits de la sous-tâche et de la clôture en masse. `templates/club/task/subtask/timeSpentPanel.html.twig` l'affiche.
- Le formulaire part vers `club_subtask_contribution_save`. Le bouton **Clôturer la sous-tâche** le détourne vers `club_subtask_complete` par `formaction`.
- `ContributionController::save` répond 404 pour une sous-tâche d'un autre club que celui du sous-domaine, même à un membre des deux clubs, ou d'une autre tâche que `taskId`. Voir `docs/architecture/securite.md`.
- `ContributionController::save` (`club_subtask_contribution_save`, POST) relit le formulaire sans valideur (`with_done_by: false`, `allow_extra_fields`), puis appelle `Service/Maintenance/ContributionManager::save()`.
- `SubTaskController::complete` (`club_subtask_complete`) enregistre la liste et clôture. Il appelle `ContributionManager::discardEmpty()` et `reattachStored()`.
- Limite connue : le formulaire relie une ligne enregistrée à sa contribution par sa position dans la liste (`createdAt DESC`). Si un autre membre enregistre entre l'affichage et l'envoi, les positions glissent, et un temps peut passer sur la ligne d'un autre membre. Le risque reste faible.
- `ContributionManager::save()` écarte une ligne sans membre ou à 0 h (`discardEmpty()`), refuse deux lignes d'un même membre (`DuplicateContributionException`, rien n'est écrit), écrit un événement « contribution » au journal. Une ligne retirée puis rajoutée pour le même membre réutilise la contribution en base (`reattachStored()`) : Doctrine insère avant de supprimer, et la contrainte d'unicité casserait l'enregistrement.
- `Form/TimeSpentType` convertit les heures et minutes en heures décimales. Son gabarit `templates/form/time_spent_type.html.twig` porte les boutons, que `assets/controllers/time_stepper_controller.js` anime.
- `contribution-members-filter` masque les membres déjà pris dans les sélecteurs. Il traite les lignes de la dernière à la première : une ligne ajoutée cède son membre à une ligne plus ancienne.
- `contribution-total` recalcule le total à chaque changement.

## Tests

- `tests/Functional/ContributionSaveTest` : saisie de deux membres sans changer le statut, correction et retrait, ligne retirée puis rajoutée, doublon refusé, ligne sans membre écartée, ligne à 0 h ignorée, temps remis à 0 effacé, clôture du Gestionnaire sans temps noté, clôture sans temps refusée quand l'inspection est demandée, refus sur sous-tâche close, sur matériel privé et hors du club, ligne de la personne connectée en tête, clôture qui garde le temps affiché, enregistrement qui ne clôture pas, boutons selon le profil (membre non pilote, Gestionnaire), Qualifié non pilote qui clôture un planeur au nom d'un pilote, depuis la sous-tâche et dans la clôture en masse, Qualifié pilote ou hors aéronef qui valide en son nom, ligne retirée puis rajoutée à la clôture, doublon refusé à la clôture, membre d'un autre club forgé, envoi sans jeton CSRF, sous-tâche d'un autre club depuis ce sous-domaine.
- `tests/Functional/SubTaskCompletionTest` : une ligne sans membre à la clôture.
