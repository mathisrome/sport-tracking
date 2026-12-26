# Ce que fait Sport Tracking aujourd'hui

> Référence du skill `/besoin`. Décrit l'application en langage métier pour l'entretien de recueil
> des besoins. À tenir à jour quand une story est livrée (dernière mise à jour : 7 décembre 2026).
> Ce qui est prévu mais pas encore fait : les issues ouvertes (`gh issue list`) et
> `docs/cahier-des-charges.md`.

Sport Tracking remplace le classeur Excel de programmation de musculation entre un coach et ses
athlètes : le coach construit les programmes, l'athlète les suit à la salle depuis son téléphone et
y note ce qu'il a fait. L'application est en français et en anglais.

## Les rôles

- **Administrateur** : gère les comptes (création, activation, désactivation) et la bibliothèque
  d'exercices commune.
- **Coach** : invite ses athlètes, construit leurs programmes. Un coach est aussi un athlète : il
  crée ses propres programmes et lance ses propres séances avec les mêmes écrans.
- **Athlète suivi** : suit les programmes que son coach lui publie.
- **Athlète autonome** (sans coach) : crée lui-même **un seul** programme au total, même archivé ou
  supprimé ; les programmes créés par un coach ne comptent pas.

Un coach ne voit que ses athlètes, les programmes qu'il leur a créés et les séances faites dessus depuis le début
de la collaboration ; un athlète ne voit que ses propres
programmes.

## Compte et profil

- Connexion par e-mail et mot de passe ; langue choisie sur la page de connexion, puis celle du
  profil.
- Profil : prénom, nom, photo, langue, unité de charge (kg ou lb : chacun voit les charges dans son
  unité), démarrage automatique du repos, préférences de notification (prévues : semaine publiée,
  commentaire du coach ; par notification sur le téléphone ou par e-mail).

## Coaching

- Le coach invite un athlète par e-mail ; l'athlète accepte l'invitation avec son compte, ou crée
  son compte depuis le lien.
- Liste des athlètes du coach, avec filtres et tri ; le coach peut mettre fin au suivi d'un athlète.

## Bibliothèque d'exercices

- Une bibliothèque commune, gérée par l'administrateur : nom, muscle principal, vidéo YouTube par
  défaut.
- Le coach a aussi ses exercices privés, qu'il crée et modifie ; il peut filtrer la liste (commune ou
  privée, muscle) et la trier. Un exercice déjà utilisé dans un programme ne se supprime pas.
- Muscles : quadriceps, pectoraux, ischios, fessiers, dos, triceps, épaules, lombaires, biceps,
  mollets, abdominaux, trapèzes.

## Programmes

- Un programme appartient à un athlète, a un nom, une date de début et un statut : brouillon, actif
  ou archivé. Liste des programmes avec filtres et tri.
- Un programme contient des **semaines** (S1, S2…), chacune de 1 à 7 **jours** nommés librement.
- Chaque jour a une liste ordonnée d'**exercices prescrits** (A, B, C…) : muscle visé, technique
  (straight set, top set, back off set, drop set, rest-pause, myo-reps…), échauffement, séries,
  répétitions (fourchette, valeur fixe ou AMRAP), tempo, repos, % de RM, RPE visé, consignes du
  coach.
- Des exercices consécutifs se **groupent en bloc** (superset, bi-set, giant set, APS) : ils
  s'enchaînent en alternance.
- Le coach prépare la semaine suivante en **dupliquant** une semaine puis en l'adaptant, et la
  **publie** ; il publie aussi le programme. Un athlète n'a qu'un programme actif à la fois. Si la
  semaine suivante n'est pas prête, l'athlète rejoue la dernière semaine publiée.
- Un programme se duplique et s'archive (il ne se modifie plus, il reste consultable).

## Séances

- L'accueil de l'athlète montre la séance à reprendre, ou les jours de la semaine à lancer.
- L'athlète **lance la séance** du jour ; la prescription est copiée à ce moment-là (une correction
  ultérieure du programme ne change pas une séance faite).
- Pendant la séance, il **saisit ses séries une par une** (échauffement et séries de travail) :
  répétitions, charge (nombre en kg ou lb, ou libellé libre comme « élastique rouge » ou « PDC »),
  RPE ; il peut corriger une série saisie.
- Le coach **commente une séance terminée** depuis sa revue. L'athlète est prévenu (notification ou e-mail, selon son
  profil) et retrouve le commentaire sur son accueil, si c'est sa dernière séance, et dans son historique. Il ne peut
  pas y répondre dans l'application.

## Pas encore fait (voir les issues ouvertes)

Minuteur de repos, semaine précédente en regard, vidéo pendant la séance, fin de séance et récap,
historique, check-in de forme avant la séance, volume par muscle, progression sur un exercice,
tableau de bord et fiche athlète du coach, notifications, poids de corps,
mensurations, photos, nutrition, paiement, mode hors ligne, export et suppression du compte.
