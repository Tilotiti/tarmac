---
title: Importer une liste
order: 20
description: Créer d'un coup vos matériels ou inviter vos membres depuis un fichier CSV ou Excel.
routes: [club_import_file, club_import_mapping, club_import_values, club_import_preview]
---

Vous tenez déjà la liste de vos matériels ou de vos membres dans un tableur ? Importez-la au lieu de tout saisir. Le même assistant sert aux deux listes. Il est réservé aux gestionnaires.

- Pour le matériel : menu **Club**, **Matériels**, bouton **Importer**.
- Pour les membres : menu **Club**, **Membres**, **Invitations**, bouton **Importer**.

L'assistant compte trois écrans, parfois quatre : **Le fichier**, **Les colonnes**, un écran de correspondance des valeurs si besoin, puis **L'aperçu**.

## 1. Le fichier

Déposez un fichier CSV ou Excel (XLS, XLSX) de 2 000 lignes au plus. Il peut venir de n'importe quel logiciel : les colonnes n'ont pas besoin d'un nom précis, et un fichier sans ligne de titres fonctionne aussi.

Le lien **Télécharger un fichier modèle** montre le format attendu.

## 2. Les colonnes

Tarmac affiche les premières lignes de votre fichier. Pour chaque donnée, choisissez la colonne qui la contient. Sous chaque menu, des exemples tirés du fichier vous aident à vérifier.

- Matériel : nom, type, description, propriétaire.
- Membres : e-mail, prénom, nom, et en option les rôles gestionnaire, qualifié et pilote.

Cochez ou décochez **La première ligne contient les titres des colonnes** selon votre fichier.

Choisissez **— ne pas importer —** pour une colonne inutile. Pour un champ à quelques choix (le type, le propriétaire, un rôle), une **Valeur par défaut** se choisit à droite du menu. Elle s'applique aux lignes dont la cellule est vide, ou à tout le fichier si aucune colonne n'est choisie.

## 3. La correspondance des valeurs

Cet écran apparaît quand une colonne porte vos propres mots, par exemple « Planeur », « ULM » ou « Treuil » pour le type, ou « oui » et « x » pour un rôle. Pour chaque valeur trouvée, choisissez la valeur Tarmac qui correspond. Tarmac propose déjà une correspondance quand il la reconnaît.

Choisissez **— ignorer ces lignes —** pour écarter les lignes d'une valeur. Au-delà de 20 valeurs différentes, Tarmac ne rapproche que les 20 premières et ignore les autres lignes.

## 4. L'aperçu

L'aperçu montre chaque ligne avec son sort : **Sera importé**, ou la raison de son rejet.

- **Valeur obligatoire manquante**
- **Valeur non rapprochée**
- **Valeur trop longue**
- **Existe déjà dans le club**, pour un matériel
- **Adresse e-mail invalide**, **Déjà membre du club** ou **Invitation déjà en attente**, pour un membre
- **En double dans le fichier**

Pour les membres, cochez sur l'aperçu les rôles **Gestionnaire**, **Qualifié** et **Pilote** de chaque personne.

Cliquez enfin sur le bouton **Importer** suivi du nombre de lignes. Tarmac crée alors les matériels, ou crée les invitations et envoie les e-mails.

> [!IMPORTANT]
> Tarmac ne crée rien avant ce dernier clic. À tout moment, **Abandonner l'import** efface le fichier déposé et revient à la liste.

> [!TIP]
> Vous avez gardé un export de Givav ? Déposez-le tel quel : Tarmac reconnaît ses colonnes.

Si un e-mail d'invitation ne part pas, utilisez **Renvoyer** sur la page **Invitations**.
