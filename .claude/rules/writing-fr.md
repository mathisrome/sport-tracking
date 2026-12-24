---
paths:
  - "translations/*.fr.yaml"
  - "docs/cahier-des-charges.md"
  - "docs/mcd.md"
  - "**/*.fr.md"
  - ".claude/skills/besoin/**/*.md"
---

# Écrire en français

Règles pour tout texte en français du projet : l'interface (`translations/messages.fr.yaml`, messages
flash, erreurs de validation, e-mails), les docs écrites en français (`docs/cahier-des-charges.md`,
`docs/mcd.md`), les issues (user stories), le skill `/besoin`. Le but : un français correct et sobre,
qui ne sent pas le texte généré. Le code, les commits, les PR, `CLAUDE.md`, `REVIEW.md` et les autres
docs sont en anglais.

Le contenu saisi par l'utilisateur (notes, noms de programmes et de jours) n'est pas concerné. Une
citation (un message d'outil) se reproduit telle quelle.

## Ponctuation

- **Espace avant `:` `;` `!` `?`** et à l'intérieur des guillemets : `Nom : `, `Archiver ce
  programme ?`, `« Séance A »`. Pas d'espace avant le point, la virgule et les points de suspension.
- **Guillemets français `« »`**, avec une espace à l'intérieur. Des guillemets dans des guillemets :
  `“ ”`. Jamais de guillemets droits `"…"` autour d'un mot dans une phrase (dans le YAML, ils
  restent ceux qui délimitent la chaîne).
- **Points de suspension** : un seul caractère `…`, pas trois points `...`. Après « etc. », rien.
- **Apostrophe** : l'apostrophe droite `'` est la convention du dépôt ; ne pas mélanger avec `’` dans
  un même fichier. Dans une chaîne shell entre apostrophes (un programme `jq` ou `awk`), une apostrophe
  droite ferme la chaîne et casse le script : reformuler la phrase, puis vérifier avec `bash -n`.
- **Pas de tiret cadratin `—` ni demi-cadratin `–`** pour relier deux idées. Écrire une virgule, deux
  points, des parenthèses ou une nouvelle phrase.
  - Non : `Le programme est archivé — il n'est plus suivi.`
  - Oui : `Le programme est archivé : il n'est plus suivi.`
- **Pas de flèches `→` `⇒`** dans une phrase : écrire « donne », « puis », « vers », « devient ».
- **Un intervalle** s'écrit « de 8 à 12 répétitions », pas `8–12` dans une phrase (une prescription
  saisie par le coach, comme `8-12`, s'affiche telle quelle).
- **Pas d'emoji**, ni dans l'interface ni dans les docs et les issues.
- **Pas de point médian `·`** pour séparer deux informations, ni de symbole décoratif dans un texte
  (`✓`, `⋮`, `•`) : ces signes font texte généré. Écrire une virgule ou des parenthèses, ou afficher les
  informations dans des éléments séparés par un espacement (`flex gap-x-4`). Vaut aussi pour l'anglais
  et pour le texte affiché par les templates ; les commentaires du code (`C6 · …`) ne sont pas concernés.
  `tests/Architecture/UiTextArchitectureTest.php` le vérifie sur les templates et les traductions.
  - Non : `Programme A · Semaine 2`, `7/7 jours · maximum atteint`
  - Oui : `<span>Programme A</span> <span>Semaine 2</span>`, `7/7 jours (maximum atteint)`

Seule exception : une cellule de tableau sans valeur affiche `—`. C'est un signe de « valeur
absente », pas de la ponctuation.

## Nombres, dates, unités

- Dans l'interface, nombres et dates passent par `format_number` / `format_date` : la locale fait le
  reste (virgule décimale, espace des milliers). Dans un texte écrit à la main : `2,5 kg`, `12 500`.
- Dates `05/12/2026` dans les tableaux, `5 décembre 2026` dans une phrase ; heures `14 h 30` dans
  une phrase, `14:30` dans un tableau.
- Ordinaux : `1er`, `2e`, `3e` (pas `2ème`, `2nd`).
- Une espace entre le nombre et l'unité : `80 kg`, `90 s`, `15 %`.

## Majuscules et accents

- Une majuscule au premier mot seulement, titres compris : `Ajouter un exercice`, pas
  `Ajouter Un Exercice`.
- Les majuscules gardent leurs accents : `À`, `É`, `Ç` (`État`, `Échec`, `À faire`).
- Les noms communs du métier n'ont pas de majuscule dans une phrase : « le programme », « la
  séance », « le coach ».

## Style

- Phrases courtes, à l'actif, au présent. Dans l'interface, l'infinitif pour les actions
  (`Enregistrer`, `Lancer la séance`) et le vouvoiement pour parler à l'utilisateur.
- Aller au fait : pas d'introduction, de résumé final, ni de formule de politesse.
- Pas de tics de texte généré : « Il est important de noter que », « N'hésitez pas à », « En
  résumé », « Plongeons dans », « crucial », « robuste », « fluide », « optimal », « afin de
  garantir », « permet de » en cascade.
- Pas de gras pour souligner un mot sur deux ; le gras sert à repérer un terme qu'on cherchera.
  Pas de listes à puces pour une idée qui tient en une phrase.
- Éviter les anglicismes quand le mot français existe :

  | Éviter | Écrire |
  |---|---|
  | impacter | toucher, modifier, avoir un effet sur |
  | adresser (un problème) | traiter, régler |
  | supporter (une fonctionnalité) | prendre en charge, gérer |
  | être en charge de | être chargé de, s'occuper de |
  | initier | lancer, commencer |
  | finaliser | terminer |
  | définitivement (« definitely ») | certainement, sans aucun doute |
  | consistant (« consistent ») | cohérent |
  | éventuellement (« eventually ») | finalement, à terme |
  | digital | numérique |

  Le vocabulaire de la salle reste tel qu'on le dit : coach, superset, drop set, RPE, tempo,
  échauffement. Les termes techniques sans équivalent courant aussi : Live Component, commit, PR.

## Vérifier

Avant de rendre un texte, repérer les signes à éviter dans les lignes ajoutées, puis trier à la main :
la commande remonte aussi du code et les guillemets droits autour d'un mot français se cherchent à
l'œil.

```bash
git diff -U0 origin/main -- 'translations/*.yaml' 'templates/*.twig' '*.md' | grep -nE '^\+.*(—|–|→|⇒|·|✓|⋮|\.\.\.[^a-z_$])'
```
