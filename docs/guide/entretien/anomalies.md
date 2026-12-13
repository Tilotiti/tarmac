---
title: Signaler une anomalie
order: 50
description: Dire ce que vous avez constaté sur un matériel, et suivre sa réparation.
routes: [club_anomalies, club_anomaly_new, club_anomaly_show, club_anomaly_edit, club_anomaly_link, club_anomaly_link_subtasks]
verified: 2026-12-13
---

Une anomalie, c'est ce que vous avez constaté sur un matériel et qui ne va pas : un bruit inhabituel, une fissure, un voyant qui reste allumé, une pièce qui a du jeu. Vous n'avez pas besoin de savoir comment réparer, ni d'être sûr que c'est grave. Vous dites ce que vous avez vu, et le club s'en occupe.

![La liste des anomalies relevées](images/anomalies-1.webp)

Tout membre signale une anomalie, sur n'importe quel matériel du club, planeur compris, même sans être pilote. Une tâche décrit un travail à faire. Une anomalie décrit un constat.

## Signaler

1. Ouvrez le menu **Anomalies** et cliquez sur **Nouvelle anomalie**, ou cliquez sur **Signaler une anomalie** depuis la fiche du matériel.
2. Saisissez un **Titre** court et une **Description**.
3. Indiquez la **Date de déclaration** : le jour où vous avez constaté le problème.
4. Choisissez l'**Impact sur le matériel**.
5. Ajoutez des **Photos** : vous pouvez en joindre plusieurs.
6. Cliquez sur **Enregistrer**.

> [!TIP]
> Une photo vaut mieux qu'une longue description pour un mécanicien. Tarmac allège les photos avant l'envoi, mais garde assez de détail pour zoomer sur le défaut.

Un gestionnaire peut aussi saisir une anomalie au nom d'un autre membre, par exemple quand on la lui signale de vive voix.

Vous pouvez corriger votre anomalie avec **Modifier** tant qu'elle n'est ni traitée ni ignorée. Les photos existantes se suppriment depuis la fiche de l'anomalie.

## L'impact sur le matériel

- **À déterminer** : vous ne savez pas. C'est le choix par défaut, et vous pouvez le laisser.
- **Fonctionnement normal** : le matériel peut continuer à voler ou à servir.
- **Arrêt du matériel** : le matériel ne doit plus servir en l'état. Les gestionnaires du club reçoivent un e-mail aussitôt.

Ensuite, seul un gestionnaire change l'impact, avec **Modifier l'impact** : immobiliser un matériel est une décision de gestion. Le journal de l'anomalie garde chaque changement.

## Les statuts

Tarmac déduit le statut des sous-tâches rattachées à l'anomalie :

- **Relevé** : l'anomalie est signalée, mais aucune sous-tâche ne la répare encore.
- **Pris en compte** : au moins une sous-tâche lui est rattachée. Le club s'en occupe.
- **Traité** : toutes les sous-tâches rattachées sont closes, et un gestionnaire a confirmé que le problème a disparu.
- **Ignoré** : un doublon, une fausse alerte, ou un constat qui ne demande aucune action.

> [!IMPORTANT]
> Clore les sous-tâches ne suffit pas à traiter l'anomalie. Le bouton **Marquer comme traité** s'active quand toutes les sous-tâches rattachées sont closes, inspection comprise. Un gestionnaire clique dessus pour confirmer que le problème a disparu.

Les sous-tâches annulées ne comptent plus, ni celles d'une tâche annulée.

Personne ne supprime une anomalie : un gestionnaire l'ignore, et l'historique reste. Il peut la **Rouvrir** si elle a été classée à tort.

## Rattacher les sous-tâches qui réparent

Une visite annuelle compte des dizaines d'étapes. Si le pneu de la roulette de queue est usé, rattachez l'anomalie à la seule étape qui change le pneu. Dès que cette étape est close, un gestionnaire traite l'anomalie, sans attendre la fin de la visite.

1. Sur la fiche de l'anomalie, un gestionnaire clique sur **Lier des sous-tâches**.
2. Il choisit la tâche parmi celles en cours sur le matériel. **Afficher les tâches closes** montre aussi les tâches terminées, utile quand l'anomalie arrive après la réparation.
3. Il coche les sous-tâches qui réparent l'anomalie. Le champ **Filtrer les sous-tâches…** aide à trouver une étape dans une longue visite.
4. Il clique sur **Lier la sélection**.

L'étape n'existe pas encore ? Le lien **Créer une sous-tâche dans cette tâche** ouvre le formulaire, prérempli avec le titre et la description de l'anomalie.

Pour une réparation à part, choisissez **Nouvelle tâche dédiée** à l'étape 2. Tarmac préremplit le matériel et le titre, puis rattache à l'anomalie toutes les sous-tâches de la nouvelle tâche.

Pour rattacher des étapes de plusieurs tâches, recommencez depuis la fiche de l'anomalie. Plusieurs sous-tâches peuvent réparer une anomalie, et une sous-tâche peut en réparer plusieurs. **Détacher la sous-tâche** retire un rattachement fait par erreur.

Le lien se voit des deux côtés : la fiche d'une sous-tâche affiche les anomalies qu'elle répare, et la fiche de sa tâche les reprend. Chaque rattachement s'inscrit dans le journal de l'anomalie et dans celui de la sous-tâche.

## Retrouver les anomalies

Le menu **Anomalies** liste ce qui est en cours. Par défaut, il masque les anomalies traitées et ignorées. Filtrez par matériel, par impact ou par statut. La fiche de chaque matériel affiche aussi ses anomalies en cours.

Un gestionnaire traite plusieurs anomalies d'un coup :

1. Dans la liste, cliquez sur **Sélectionner**.
2. Cochez les anomalies.
3. Choisissez **Marquer comme traité** ou **Ignorer**, puis **Confirmer**.

Tarmac laisse de côté les anomalies qui ne remplissent pas les conditions, par exemple une anomalie dont une sous-tâche reste ouverte.

Comme une tâche, chaque anomalie garde son **Historique** et reçoit des commentaires. Les participants reçoivent un e-mail à chaque nouveau commentaire.
