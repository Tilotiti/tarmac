---
title: Les tâches
order: 30
description: Créer une tâche, la suivre, agir sur plusieurs sous-tâches à la fois, puis la clôturer.
routes: [club_tasks, club_task_new, club_task_edit, club_task_show]
verified: 2026-12-13
---

Une tâche regroupe un travail sur un matériel, par exemple « Voilure » sur un planeur. Elle contient une ou plusieurs sous-tâches : les opérations concrètes. Voir [Les sous-tâches](sous-taches).

![La liste des tâches à faire](images/taches-1.webp)

La plupart des tâches viennent d'un plan d'entretien appliqué. Vous pouvez aussi créer une tâche ponctuelle, sans plan.

## Retrouver une tâche

Ouvrez le menu **Tâches**. Filtrez la liste par nom, matériel, type de matériel, statut, échéance ou difficulté.

## Créer une tâche

1. Dans **Tâches**, cliquez sur **Nouvelle tâche**.
2. Choisissez le **Matériel**, saisissez un **Titre**, une **Description**, et si besoin une **Documentation** et une **Date d'échéance**.
3. Ajoutez au moins une sous-tâche avec **Ajouter une sous-tâche**.
4. Cliquez sur **Enregistrer**.

Pour un travail simple, une seule sous-tâche suffit, par exemple « Purger le circuit d'eau ». Sans sous-tâche, Tarmac refuse l'enregistrement et vous le signale en haut du formulaire.

> [!NOTE]
> Sur un planeur ou un avion, seul un membre **Pilote** crée une tâche. Sinon, Tarmac affiche « Vous devez être pilote propriétaire pour créer des tâches sur des avions. »

L'auteur d'une tâche et les gestionnaires peuvent la **Modifier** tant qu'elle n'est pas clôturée.

## Agir sur plusieurs sous-tâches à la fois

Après une séance à l'atelier, inutile de reprendre chaque sous-tâche une par une.

![La fiche d'une tâche et ses sous-tâches](images/taches-2.webp)

1. Sur la page de la tâche, cliquez sur **Sélectionner des sous-tâches**.
2. Cochez les sous-tâches concernées.
3. Dans la barre qui apparaît en bas, choisissez l'action :
   - **Enregistrer une contribution** : le même temps passé sur chaque sous-tâche cochée ;
   - **Clore les sous-tâches** : marquer les sous-tâches comme terminées en une fois ;
   - **Basculer la priorité**, pour les gestionnaires ;
   - **Annuler les sous-tâches**, avec une raison.
4. Confirmez.

## Priorité

Un gestionnaire clique sur **Marquer comme prioritaire** pour faire remonter une tâche ou une sous-tâche dans les listes et sur le tableau de bord. **Retirer la priorité** la fait redescendre.

## Clôturer ou annuler une tâche

Quand toutes les sous-tâches sont clôturées ou annulées, le bouton **Clôturer la tâche** apparaît.

- Sur un matériel de type « Autre », tout membre clôture la tâche.
- Sur un planeur ou un avion, un pilote, un qualifié ou un gestionnaire la clôture.

Une tâche qui n'a plus lieu d'être s'annule avec **Plus d'actions**, puis **Annuler la tâche**. Son auteur ou un gestionnaire le fait, tant qu'aucune sous-tâche n'est terminée.

## Historique et commentaires

Chaque tâche garde son **Historique** : création, contributions, changements de statut, commentaires. Utilisez **Ajouter un commentaire...** pour expliquer ce que vous avez fait ou ce qu'il reste à faire. Les participants reçoivent un e-mail à chaque nouveau commentaire.
