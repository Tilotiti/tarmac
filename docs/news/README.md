# Nouveautés : règles d'écriture

Ce dossier porte les nouveautés de Tarmac. Chaque PR y écrit l'entrée de son changement. La page publique « Nouveautés » (`/news`) montre les entrées publiques. Rien ne vit en base. La mécanique est dans `docs/architecture/news.md`.

## Quelle entrée écrire

| Le changement | L'entrée |
|---|---|
| Un membre le voit : écran, action, libellé, parcours, droit, bug qu'il rencontrait | Une ligne |
| Un membre gagne une capacité, ou doit changer une habitude | Un article |
| Seul l'administrateur de Tarmac le voit, et il vaut d'être dit | Une entrée interne |
| Refactorisation, dépendances, documentation, tests | Rien |

L'auteur de la PR propose la forme. Thibault tranche à la relecture.

Un article allume une pastille sur l'icône des nouveautés, dans la barre de navigation de chaque membre. Une ligne ne l'allume jamais. Écrivez un article quand le changement vaut une minute de lecture.

## Le nom

Une entrée se nomme `AAAA-MM-JJ-slug` : la date, puis un slug en minuscules, chiffres et tirets. Ce nom sert d'identifiant, et l'adresse d'un article le porte (`/news/2026-09-03-import-de-fichiers`).

- La date est celle du jour où vous écrivez l'entrée. Aucun champ ne la répète.
- Une PR qui attend plusieurs jours renomme son entrée à la date du jour avant la fusion.
- Une entrée fusionnée ne change plus, sauf pour une faute, et pour le `guide` et le `cover` que `/guide` ajoute.
- Deux entrées du même jour : la page les range par slug, du dernier au premier dans l'ordre alphabétique.

## Une ligne

Un fichier `AAAA-MM-JJ-slug.yaml` :

```yaml
scope: public
guide: entretien/taches
text: La liste des tâches se filtre par matériel.
```

- `scope` : `public`.
- `text` : une phrase, 200 caractères au plus, en texte brut.
- `guide` : facultatif. Le chemin d'une page du guide. La ligne mène au guide.

## Une entrée interne

Un fichier `AAAA-MM-JJ-slug.yaml` :

```yaml
scope: internal
text: Les sessions passent en base de données.
```

Personne ne la voit dans l'app. Une entrée interne n'est jamais un dossier.

## Un article

Un dossier `AAAA-MM-JJ-slug/` avec `entry.yaml` et `article.md` :

```yaml
scope: public
guide: materiel/importer
title: Importez votre matériel et vos membres depuis un fichier
summary: Plus besoin de saisir chaque planeur ou chaque membre à la main.
```

- `title` : 80 caractères au plus.
- `summary` : une ou deux phrases, 200 caractères au plus, en texte brut. La liste et l'article l'affichent en tête.
- `guide` : facultatif. L'article se termine par un lien vers le guide.
- `cover` : facultatif, réservé à `/guide` : une capture du guide.
- `article.md` porte la suite du texte, en Markdown GitHub. Il ne répète pas le résumé. Titres à partir de `###`.

## Écriture

- Partez de la situation du membre, puis dites ce qui change pour lui.
- Vouvoiement, phrases courtes, ni point d'exclamation ni emoji.
- Citez en gras les libellés de l'interface, tels que `translations/messages+intl-icu.fr.xlf` les donne.
- Respectez le glossaire : Club, Matériel, Membre, Gestionnaire, Qualifié.
- Invoquez le skill `stop-slop` avant de proposer le texte.

`tests/Service/News/ContentTest.php` lit chaque entrée en CI : un nom, un champ ou un fichier manquant fait échouer la suite.
