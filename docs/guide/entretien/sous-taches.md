---
title: Les sous-tâches
order: 40
description: Les opérations concrètes d'une tâche, leurs statuts et leur ordre.
routes: [club_subtask_new, club_subtask_edit, club_subtask_show]
verified: 2026-12-13
---

Une sous-tâche est une opération concrète : « Contrôler le jeu des commandes », « Changer le pneu de la roulette de queue ». C'est sur elle que vous saisissez votre temps, que vous marquez le travail terminé et que le qualifié signe.

![La fiche d'une sous-tâche ouverte](images/sous-taches-1.webp)

## Ce que montre une sous-tâche

- sa **Description** et sa **Documentation** ;
- sa **Difficulté** : **Débutant**, **Expérimenté** ou **Expert** ;
- ses **Spécialisations** : moteur, composite, avionique ;
- le badge **Requiert une validation** si l'opération est critique ;
- les anomalies qu'elle répare, s'il y en a ;
- son **Historique** et ses commentaires.

## Les statuts

- **Ouvert** : pas encore terminée. Des membres ont peut-être déjà saisi du temps.
- **En attente de validation** : quelqu'un l'a marquée comme terminée, et un qualifié doit valider le travail.
- **Clôturé** : terminée, et validée si elle le demandait.
- **Annulé** : l'opération ne s'applique plus.

Une sous-tâche peut aussi être **prioritaire**, pour remonter dans les listes.

## Ajouter une sous-tâche

1. Sur la page de la tâche, cliquez sur **Nouvelle sous-tâche**.
2. Saisissez le **Titre**, la **Description** et la **Difficulté**.
3. Cochez **Requiert une validation** si un qualifié doit valider le travail.
4. Choisissez l'**Emplacement** : **À la fin**, **Au tout début**, ou après une sous-tâche existante.
5. Cliquez sur **Enregistrer**.

Sur un matériel de type « Autre », tout membre ajoute une sous-tâche. Sur un planeur ou un avion, un pilote, un qualifié ou un gestionnaire le fait.

L'auteur d'une sous-tâche et les gestionnaires la modifient tant qu'elle reste ouverte.

## L'ordre des sous-tâches

Tarmac affiche les sous-tâches dans l'ordre où vous devez les réaliser. Vous l'avez fixé à la création avec le champ **Emplacement**. Pour le changer après coup :

1. Sur la page de la tâche, cliquez sur **Réorganiser**, à côté de **Sélectionner des sous-tâches**.
2. Attrapez la poignée à gauche d'une sous-tâche et glissez-la à sa nouvelle place.
3. Cliquez sur **Enregistrer l'ordre**.

Tant que vous n'avez pas enregistré, rien ne change : **Annuler** remet tout en place.

Le bouton **Réorganiser** est réservé aux gestionnaires et à l'auteur de la tâche. Il disparaît quand la tâche est clôturée ou annulée.

> [!NOTE]
> Par défaut, la liste n'affiche que les sous-tâches ouvertes. Avec un filtre actif, vous ne réorganisez que les sous-tâches affichées. Les autres gardent leur place et réapparaissent au même endroit quand vous retirez le filtre.

## Annuler ou rouvrir une sous-tâche

- **Annuler la sous-tâche**, dans **Plus d'actions**, quand l'opération ne s'applique plus. Vous pouvez donner une raison.
- **Réouvrir la sous-tâche**, sur une sous-tâche clôturée, quand il manque quelque chose. La tâche doit encore être ouverte. Sur un planeur ou un avion, un pilote, un qualifié ou un gestionnaire le fait.
