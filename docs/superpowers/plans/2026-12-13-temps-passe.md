# Temps passé sur une sous-tâche ouverte — plan

> Exécution : dans la session, tâche par tâche (Thibault a dit « Oui, code »).

**But** : saisir le temps de plusieurs membres sur une sous-tâche ouverte, sans changer son statut.

**Spec** : `docs/superpowers/specs/2026-12-13-temps-passe-design.md`

## Contraintes

- Droit : `SubTaskVoter::CONTRIBUTE`, vérifié par `#[IsGranted]` sur la route.
- Écritures en base dans `Service/Maintenance/ContributionManager`, jamais dans le contrôleur.
- Clés de traduction en `lowerCamelCase`, ajoutées à la main dans `translations/messages+intl-icu.fr.xlf`.
- `ContributionAddFormType` reste : l'ajout en masse (`club_subtasks_bulk_add_contribution`) l'utilise.

## Points d'attention

1. Une ligne envoyée sans membre : écartée, comme à la clôture.
2. Deux lignes pour un même membre : refus, aucune écriture.
3. Une ligne enregistrée dont le membre est verrouillé : le formulaire garde le membre d'origine.
4. Liste vide envoyée : toutes les contributions disparaissent.
5. Sous-tâche close entre l'affichage et l'envoi : 403.

### Tâche 1 : service et route

- Créer `src/Service/Maintenance/ContributionManager.php` : `save(SubTask $subTask, User $author): void`. Écarte les lignes sans membre, refuse un doublon par `\InvalidArgumentException`, enregistre un `Activity` `CONTRIBUTED`, `flush()`. La collection arrive déjà à jour par le formulaire (`by_reference: false`, `orphanRemoval` sur `SubTask::contributions`).
- Créer `src/Form/ContributionListFormType.php` : `data_class` `SubTask`, champ `contributions` (collection de `ContributionItemType`).
- `ContributionController` : route `club_subtask_contribution_save` (POST) ; retirer `add` et `remove`.
- Tests `tests/Functional/ContributionSaveTest.php` : deux membres saisis, statut `open` ; correction ; retrait ; doublon refusé ; ligne sans membre écartée ; sous-tâche close → 403 ; pré-remplissage de la clôture.

### Tâche 2 : écran

- `SubTaskController::show` : crée le formulaire, ajoute une ligne pour la personne connectée si absente.
- Gabarit `templates/club/task/subtask/show.html.twig` : le bloc « Ma contribution » devient « Temps passé » (un seul bloc). Le panneau de droite se masque sur une sous-tâche ouverte qui montre la liste.
- `templates/form/time_spent_type.html.twig` + `assets/controllers/time_stepper_controller.js` : « − » et « + », pas de 15 min.

### Tâche 3 : docs

- `docs/architecture/contributions.md`, entrée `docs/news/2026-12-13-temps-passe.yaml`, `RouteCoverageTest`.
