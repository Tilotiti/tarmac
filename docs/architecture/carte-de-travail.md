# La carte de travail

La carte de travail est le PDF d'un plan appliqué à un matériel. Le mécanicien l'imprime, la coche et la signe dans l'atelier.

## Ce que voit la personne

- Le bouton **Imprimer la carte de travail** est sur la fiche du matériel, d'une tâche et d'une sous-tâche. Il demande l'orientation : paysage ou portrait.
- Chaque page porte le même en-tête : le nom du matériel en grand, le plan, le club, la date d'application et l'avancement au moment de l'impression.
- À droite de l'en-tête, un QR code mène à la fiche du plan appliqué, sur le sous-domaine du club. Il pousse à saisir en ligne.
- Une tâche ouvre un bandeau crème avec son numéro, son titre et sa description. Le bandeau revient en haut de page quand la tâche continue. Aucun espace ne précède un bandeau : un seul filet bleu nuit sépare deux tâches. Le numéro de la tâche occupe la colonne de la pastille TC, et tous les titres partent du même bord.
- Une sous-tâche montre son titre, sa consigne, une case **VA** à cocher et une case de signature. Une sous-tâche critique porte la pastille **TC** et une seconde case de signature, pour le membre qualifié qui valide.
- Une sous-tâche déjà réalisée dans Tarmac arrive cochée. Sa case de signature porte le nom du membre et la date. Il en va de même pour la validation.
- En portrait, la consigne suit le titre et les deux cases de signature se suivent dans une colonne de 48 mm. En paysage, le titre et la consigne sont côte à côte, et chaque signature a sa colonne : **Réalisé par**, **Validé par**.
- Le pied de page donne la légende (TC, VA, Signature), la consigne du « T » et le numéro de page.

## Les choix de mise en page

- Le fond reste blanc et l'encre est bleu nuit : la carte passe sur une imprimante noir et blanc. L'orange ne sert qu'à la pastille TC, qui se lit aussi sans couleur grâce à ses lettres. Le crème marque les bandeaux et les signatures déjà remplies.
- Le texte est en 8 points, le titre d'une sous-tâche en 9,5 points. L'ancienne carte était en 6 points : une visite annuelle de 293 sous-tâches passe de 18 à 34 pages en portrait, de 24 à 43 en paysage.
- Une sous-tâche ne se coupe jamais entre deux pages. Un bandeau ne reste jamais seul en bas de page.

## La mécanique

- `PlanApplicationController::print()` (`club_plan_application_print`) rend `templates/club/plan/application/print.html.twig`, puis `Service/PdfRenderer` le passe à dompdf. `?preview=1` rend le HTML sans le PDF.
- dompdf ne connaît ni flexbox ni grille : la mise en page passe par des tableaux. Chaque tâche est un tableau, et son bandeau est le `thead`, que dompdf répète sur chaque page.
- dompdf déplace une ligne de tableau entière sur la page suivante. `page-break-after: avoid` sur le bandeau lui interdit de couper entre le bandeau et la première sous-tâche.
- Le contrôleur calcule le QR code une fois par carte, avec `endroid/qr-code`, en PNG (data URI), sans appel réseau. dompdf embarque cette image une seule fois et la redessine sur chaque page. Il mesure 14 mm, et le filet de l'en-tête reste à 2 mm dessous : un lecteur attend 4 modules de blanc autour du code.
- La police est Helvetica, une des polices de base du PDF : aucun fichier à charger, aucun réseau. Elle couvre le jeu de caractères Windows-1252.
- La coche d'une sous-tâche réalisée est un SVG inscrit dans le gabarit. Aucune image ne vient du disque ni du réseau : le QR code est aussi inscrit dans la page.
- `PdfRenderer::inlineResponse()` pose « Page x / y » après le rendu. Son paramètre `$pageNumberRight` aligne le numéro sur la marge droite. Les distances passées par le contrôleur suivent les marges du gabarit : les changer ensemble.
- Les libellés de la carte sont les clés `workCard*` du catalogue, plus `doneBy` et `inspectedBy`.

## Tests

`tests/Functional/WorkCardTest` : la place du bouton, l'orientation choisie, le format A4 du PDF, les cases remplies et les cases à signer dans les deux orientations, la règle qui garde le bandeau avec sa première sous-tâche, le QR code.

Pour juger la pagination, imprimer un plan long (une visite annuelle) dans les deux orientations et feuilleter le PDF : les tests ne voient pas les sauts de page.
