---
title: Plans d'entretien
order: 10
description: Décrire une fois la liste des opérations d'un type de matériel, pour la réutiliser sur chaque appareil.
routes: [club_plans, club_plan_new, club_plan_edit, club_plan_show, club_plans_explain]
verified: 2026-12-13
---

Un plan d'entretien est un modèle réutilisable. Il liste les opérations à mener pour entretenir un type de matériel : une « visite annuelle planeur », un « contrôle pré-saison hangar ». Vous écrivez le plan une fois, puis vous l'appliquez à chaque appareil.

![La fiche d'un plan d'entretien](images/plans-1.webp)

Les plans sont réservés aux gestionnaires : menu **Club**, puis **Plans d'entretien**. La page **Comprendre les plans d'entretien** résume le principe en trois cartes.

## Ce que contient un plan

- Un **Nom**, une **Description** et un **Type de matériel** : planeur, avion ou autre.
- Des **tâches** : les grands chapitres, par exemple voilure, cellule, train, instruments.
- Dans chaque tâche, des **sous-tâches** : les opérations concrètes. Chacune porte un **Titre**, une **Description**, une **Documentation**, une **Difficulté** (**Débutant**, **Expérimenté** ou **Expert**), et la case **Requiert une validation** pour une opération critique, que devra valider un qualifié.
- Sur une sous-tâche, une ou plusieurs **Spécialisations** : moteur, composite, avionique. Voir [Spécialisations](../club/specialisations).

## Créer un plan à la main

1. Dans **Plans d'entretien**, cliquez sur **Nouveau plan**.
2. Saisissez le nom, le type de matériel et la description.
3. Ajoutez les tâches avec **Ajouter une tâche**, puis leurs sous-tâches avec **Ajouter une sous-tâche**.
4. Cliquez sur **Enregistrer**.

Les tâches et sous-tâches sont facultatives à la création. Enregistrez un plan vide si vous voulez, puis complétez-le plus tard avec **Modifier**.

## Importer un plan depuis un tableur

Votre programme d'entretien tient déjà dans un tableur ? Importez-le.

1. Ouvrez la fiche du plan.
2. Dans **Plus d'actions**, choisissez **Importer le plan**.
3. Téléchargez le modèle vierge avec **Télécharger le modèle vierge (XLSX)**.
4. Remplissez une ligne par sous-tâche. Répétez le titre de la tâche sur chaque ligne de ses sous-tâches.
5. Déposez le fichier et confirmez.

Les règles du fichier s'affichent dans la fenêtre d'import. La colonne des spécialisations prend des noms séparés par des virgules : Tarmac crée celles qui manquent au club.

> [!WARNING]
> L'import remplace toutes les tâches et sous-tâches du plan. Les applications déjà faites sur vos matériels ne changent pas.

> [!TIP]
> **Exporter le plan**, dans **Plus d'actions**, produit un fichier au bon format. Partez d'un plan existant pour gagner du temps.

Un plan ne fait rien tant que personne ne l'applique à un matériel. Voir [Appliquer un plan](appliquer-un-plan).
