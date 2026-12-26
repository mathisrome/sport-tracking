# Cahier des charges — Sport Tracking

> Version 0.1 — brouillon de travail (26/11/2026). Source d'inspiration : le classeur Excel
> « PROG » utilisé aujourd'hui entre un coach et son athlète. Les points marqués **❓** sont
> des questions ouvertes à trancher.

## 1. Objectif

Remplacer le fichier Excel de programmation musculation par une application web où :

- un **coach** construit des programmes pour les athlètes dont il est responsable et suit
  leurs séances ;
- un **athlète** consulte son programme, **lance une séance** depuis son téléphone à la salle,
  voit tout ce dont il a besoin pour chaque exercice (muscle, vidéo, technique, warm-up,
  séries, reps, tempo, repos, RPE, consignes) et **saisit ses performances**, avec en regard
  ce qu'il a fait la semaine précédente ;
- un athlète **sans coach** peut créer lui-même **un seul** programme (le déblocage de
  programmes supplémentaires passera plus tard par un paiement) ;
- un **coach est aussi un athlète** : il crée ses propres programmes et lance ses propres
  séances avec exactement les mêmes écrans qu'un athlète.

## 2. Ce que nous apprend l'Excel

| Élément Excel | Traduction dans l'app |
|---|---|
| Un onglet = une semaine (`PROG 2 - Week 1..4`), copié de la précédente puis ajusté | Un **programme** contient des **semaines** (S1, S2…), chacune de 1 à 7 jours. Le coach crée la semaine suivante en **dupliquant** une semaine précédente puis en l'adaptant. Si la semaine suivante n'est pas encore prête, l'athlète rejoue la dernière semaine publiée. |
| Blocs `Day 1 : FULL BODY / UPPER`, `Day 2 …` (jusqu'à 6 jours, 16 lignes A→P chacun) | **Jours** du programme (1 à 7), chacun avec un nom libre et une liste ordonnée d'exercices (lettres A, B, C…). |
| Colonnes prescription : `Slot` (muscle), `Exercice`, `Vidéo`, `Technique`, `Warm-up`, `Sets`, `Reps`, `Tempo`, `Repos`, `%RM`, `RPE`, `Notes` | Champs d'un **exercice prescrit** (voir §5.4). |
| Colonnes saisie : `SET 1..5` × (`Reps`, `Load`, `RPE`) + `NOTES` | **Séries réalisées** saisies pendant la séance + note athlète par exercice. |
| `Load` contient parfois du texte (« 1 noir + 1 rouge », « PDC ») ou des valeurs cassées (46154 = « 16,5 » converti en date) | La charge accepte un **nombre décimal (kg ou lb)** *ou* un **libellé libre** (élastiques, poids du corps). Saisie numérique avec virgule ou point. |
| Notes athlète du type « J'ai trop chargé », « 9 sensation merguez réduire » | Commentaire libre par exercice, visible du coach. |
| Notes coach qui évoluent d'une semaine à l'autre (« Prochaine semaine faire 30 puis 25 ») ; certaines semaines changent un exercice (PROG 1) | Chaque semaine a sa propre prescription, éditable. Les séances déjà faites conservent la prescription d'origine (copie au lancement), même si le coach corrige la semaine après coup. |
| Lignes consécutives `APS`, `Bi Set`, `Giant set` (ex. H Hammer Curl + I Overhead Extension) | **Bloc groupé** : les exercices s'enchaînent **en alternance** (H S1 → I S1 → H S2 → I S2…), pas l'un après l'autre. |
| Colonne `Repos` (vide sur le 1er exercice d'un Bi Set, « 2 min » sur le 2e) | Repos **après** l'exercice concerné ; vide/0 = enchaîner sans repos. Minuteur géré par le serveur, avec notification (§5.7). |
| Tableau `Volume / muscle` : sets par muscle, % du total | **Récap volume** calculé automatiquement dans l'éditeur et la vue programme. |
| `Pre-Workout` : Humeur, Sommeil, Énergie, Courbatures haut/bas, Nutrition, Stress, Motivation (1 à 5) + notes | **Check-in pré-séance** optionnel (1 = très mauvais, 5 = très bon). |
| `Post-Workout` : Session RPE, durée (min) | **Clôture de séance** : RPE global + durée (chronométrée automatiquement, modifiable). |
| `# Sets / # Reps / Av RPE` par exercice et par jour | Statistiques calculées (jamais saisies). |
| Onglets Suivi PDC, Photos, Mensurations, Plan diet | **Hors V1** (voir §9). |

### Référentiels issus de l'Excel

- **Muscles** : Quadriceps, Pectoraux (Chest), Ischios (Hamstrings), Fessiers (Glutes),
  Dos (Back), Triceps, Épaules (Shoulders), Lombaires (Spinal), Biceps, Mollets (Calves),
  Abdominaux, Trapèzes (Traps).
- **Techniques** : Straight Set, Top Set, Back Off Set, APS, Bi Set, Giant Set,
  Superset, Drop Set, Rest-Pause, Myo-reps.
- **Tempo** : Control, Paused, ou notation chiffrée libre (ex. `3-1-1-0`).
- **Reps** : fourchette (`8 - 12`), valeur fixe (`100`), ou `AMRAP`.

## 3. Acteurs et droits

| | Admin | Coach | Athlète |
|---|---|---|---|
| Gérer les utilisateurs | ✅ | — | — |
| Bibliothèque d'exercices globale | ✅ CRUD + ses exercices privés | lecture + ses exercices privés | lecture seule (exercices privés : V2, avec le paiement) |
| Remplacer la vidéo d'un exercice global | ✅ la sienne (et la vidéo par défaut) | ✅ la sienne | — |
| Lier un athlète | comme un coach | inviter / retirer ses athlètes | accepter une invitation |
| Créer un programme | comme un coach | pour **ses** athlètes **et pour lui-même**, sans limite | pour lui-même, **1 seul au total** (même archivé ou supprimé ; hors programmes créés par son coach) |
| Modifier un programme | comme un coach | ceux qu'il a créés | uniquement celui qu'il a créé |
| Lancer une séance / saisir | comme un coach | ✅ sur **ses propres** programmes (❓ saisie pour un athlète en salle plus tard) | ✅ sur ses programmes actifs |
| Voir les programmes | comme un coach | les siens + ceux qu'il a créés pour ses athlètes | ceux qu'il suit |
| Voir les séances (résultats et check-in) | comme un coach | les siennes + celles de ses athlètes sur les programmes qu'il a créés, depuis le début de la collaboration | les siennes, sans limite |
| Commenter une séance | comme un coach | ✅ | répondre ❓ |

**Coach = athlète + capacités de coaching.** Concrètement, `ROLE_COACH` hérite de
`ROLE_ATHLETE` (`role_hierarchy`) : un coach a accès à tous les écrans athlète (§6.2) pour
son propre entraînement, plus les écrans coach (§6.3). Dans la sidebar, deux sections :
« Mon entraînement » et « Coaching ». Le « propriétaire » d'un programme est toujours
l'athlète qui le suit (`Program.athlete`), l'auteur peut être lui-même ou son coach.

**Admin = coach + gestion de la plateforme.** `ROLE_ADMIN` hérite de `ROLE_COACH` : un admin
s'entraîne, invite des athlètes et leur écrit des programmes comme un coach, et la sidebar lui
ajoute une troisième section, « Administration ». Être admin ne donne aucun accès de plus aux
données des athlètes : il ne voit que ce qu'un coach verrait à sa place (règles ci-dessous).

Contrôle d'accès via des **Voters** Symfony (`ProgramVoter`, `WorkoutSessionVoter`,
`AthleteVoter`).

Règles tranchées :
- un athlète a **0 ou 1 coach** à la fois ;
- un coach peut lui-même être suivi par un autre coach (il accepte l'invitation comme
  n'importe quel athlète) ; il ne peut pas être son propre coach ;
- un coach ne voit d'un athlète que **ce qu'il a créé pour lui** : ses programmes, puis les
  séances lancées dessus depuis que l'athlète a accepté l'invitation, avec leurs résultats
  (séries, RPE, ressenti, notes) et leurs check-ins. Il ne voit ni ce que l'athlète fait seul,
  ni les programmes et séances d'un autre coach, ni ce qui date d'avant la collaboration. La
  progression, le tableau de bord et la comparaison avec la fois précédente ne comptent
  que ces séances. Si la collaboration s'arrête puis reprend, elle repart de la nouvelle
  acceptation. L'athlète garde tout son historique ;
- quota athlète : **1 programme créé par lui-même au total**. Le compteur se base sur les
  programmes dont il est l'auteur, suppression comprise (suppression = archivage logique).
  Le paiement débloquera la suite (V2).

## 4. Parcours principaux

1. **Coach → nouveau programme** : choisit l'athlète → nom, objectif, date de début, durée
   prévue (nb de semaines, indicative) → crée la **semaine 1** : ajoute 1 à 7 jours → pour
   chaque jour ajoute des exercices depuis la bibliothèque et remplit la prescription →
   consulte le récap volume → **publie** (statut Brouillon → Actif). L'athlète est notifié
   par push + mail (§8 Notifications).
1b. **Coach → semaine suivante** : après avoir revu les séances, « **Dupliquer la
   semaine** » (S2 → S3, ou n'importe quelle semaine précédente) → adapte charges, RPE,
   notes, exercices → publie la semaine. Tant que S3 n'est pas publiée, l'athlète rejoue S2.
2. **Athlète → séance** : tableau de bord → « Lancer la séance » (le jour suggéré est le
   prochain jour non fait de la semaine en cours) → check-in pré-séance (passable) →
   bloc par bloc (un exercice seul, ou un groupe APS/Bi Set/Giant Set en alternance) :
   consulte la prescription, la vidéo, la séance précédente, saisit chaque série → après
   chaque série, lance le **repos prescrit** (minuteur serveur + notification push) → sur le
   dernier bloc, **« Fin de séance »** clôt la séance (il n'y a pas d'autre bouton
   « Terminer ») → écran de récap où il peut ajouter RPE séance et note (facultatif).
   La croix ✕ met la séance en pause ; on la reprend depuis l'accueil.
3. **Coach → suivi** : tableau de bord coach → séances récentes / alertes → revue d'une
   séance : prescrit vs réalisé, évolution par rapport à la semaine précédente → commentaire
   → ajuste éventuellement le programme pour la semaine suivante.
4. **Athlète autonome** : même éditeur que le coach, limité à 1 programme.
5. **Coach pour lui-même** : « Mon entraînement » → nouveau programme (athlète = lui-même)
   → même éditeur → lancement de séance identique à l'athlète.

## 5. Modèle de données (Doctrine ORM)

```
User ──< CoachAthlete >── User          (coach ↔ athlète, statut invitation)
Exercise                                 (bibliothèque)
Program ──< ProgramWeek ──< ProgramDay ──< ProgramExercise >── Exercise
Program ──< WorkoutSession ──< SessionExercise ──< SetLog
                    └── WellnessCheckIn (1–1, optionnel)
```

### 5.1 `CoachAthlete`
coach (User), athlete (User), statut (`pending` | `active` | `ended`), invitedAt, acceptedAt.

### 5.2 `Exercise` (bibliothèque)
nom FR / nom EN (au moins un obligatoire, l'autre sert de repli ; voir §8 i18n), muscle principal* (enum `Muscle`), muscles secondaires (liste, optionnel), URL YouTube
(validée, l'ID est extrait à l'affichage, non stocké, pour l'iframe `youtube-nocookie.com/embed/{id}`), consignes par
défaut FR / EN (texte), matériel ❓, propriétaire (null = global, sinon le coach), createdAt.

**Athlète = lecture seule** : en V1, un athlète (avec ou sans coach) ne crée ni ne modifie
aucun exercice ; il consulte la bibliothèque globale. Les exercices privés d'athlète
arriveront avec le paiement (V2).

**Vidéo personnalisée par coach** (`ExerciseVideo` : coach, exercice, URL YouTube) : les
exercices pré-remplis depuis l'Excel ont des vidéos tournées par un coach précis ; chaque
coach peut remplacer la vidéo d'un exercice global par la sienne, sans modifier la
bibliothèque partagée (une seule par coach et par exercice). Vidéo affichée = celle de
l'auteur du programme, sinon celle du coach actif de l'athlète, sinon la vidéo par défaut.
Supprimer la vidéo personnalisée fait revenir à la vidéo par défaut. **Réservé aux coachs** :
un athlète ne peut pas changer la vidéo d'un exercice global, il voit celle de son coach ou,
à défaut, la vidéo par défaut.

### 5.3 `Program` / `ProgramWeek` / `ProgramDay`
**Program** : nom*, athlète*, auteur*, objectif (texte), statut (`draft` | `active` |
`archived`), date de début, nb de semaines prévues (**indicatif** : sert à afficher
« S2/4 », le programme continue tant qu'il n'est pas archivé), createdAt/updatedAt.
Supprimer un programme = l'archiver (statut `archived`) ; il reste compté dans le quota.
Un athlète a **au plus un programme actif** à la fois.

**ProgramWeek** : programme, numéro (1, 2, 3…), dupliquée depuis (semaine source,
optionnel), publishedAt (vide = brouillon, rempli = publiée). **Dupliquer** copie profondément tous les
jours et exercices prescrits de la semaine source dans une nouvelle semaine brouillon.
Semaine jouée par l'athlète = la plus récente publiée dont le numéro ≤ semaine courante
(calculée depuis la date de début) ; à défaut de nouvelle semaine, la dernière publiée est
rejouée.

**ProgramDay** : semaine, position (1–7), nom (« Full Body / Upper »), jour de semaine
suggéré (optionnel, ex. lundi).

### 5.4 `ProgramExercise` (prescription)
| Champ | Type | Exemple Excel |
|---|---|---|
| ordre / lettre | int (lettre calculée A, B…) | A |
| exercice* | → Exercise | Machine Chest Press |
| muscle ciblé (slot) | enum, défaut = muscle de l'exo | Chest |
| technique* | enum `SetTechnique` | Top Set |
| groupe | identifiant de groupe liant des exercices consécutifs (APS, Bi Set, Giant Set, Superset) | H+I = APS |
| warm-up | nombre de séries ou fourchette (0 à 10), sans repos | 2-3 |
| séries* | int 1–10 | 1 |
| reps min / reps max / AMRAP | int, int, bool | 6 – 8 |
| au chrono | bool : le plus vite possible, l'athlète note le temps de chaque série | non |
| tempo | texte (Control, Paused, 3-1-1) | Control |
| repos | secondes, **après** cet exercice (0 = enchaîner) | 120 |
| %RM | int, optionnel | — |
| RPE cible | décimal 1–10 pas de 0,5, optionnel | 8 |
| notes coach | texte | « Siège = 3, profondeur = 4 » |

### 5.5 Exécution
**WorkoutSession** : jour (ProgramDay, donc sa semaine, son programme et son athlète), n° de semaine
calendaire du programme (peut différer de la semaine prescrite si elle est rejouée),
startedAt, finishedAt, statut (`in_progress` | `completed` | `abandoned`), RPE séance
(1–10), durée (min), note athlète, commentaire coach.

**SessionExercise** : séance, exercice, **copie de la prescription** au lancement (pour que
les modifications du coach n'altèrent pas l'historique), ordre, note athlète, ignoré (bool).

**SetLog** : sessionExercise, n° de série, reps (int), charge (décimal, nullable,
valeur telle que tapée), unité de saisie (`kg` | `lb`, pour réafficher exactement ce que
l'athlète a tapé sans arrondi parasite), libellé de charge (texte, nullable : « PDC »,
« 1 noir + 2 rouges »), RPE (décimal, nullable), temps en secondes (nullable, exercice au chrono seulement),
type (`warmup` | `work`). Le RPE est facultatif, sauf si l'athlète (dans son profil) ou son coach actuel
(sur la fiche athlète) l'a rendu obligatoire : une série de travail ne se valide alors pas sans lui,
une série d'échauffement ou au chrono si. Les séries
d'échauffement se saisissent comme les autres : autant de lignes que le minimum prescrit
(2 pour « 2-3 »), les suivantes avec le bouton « + Échauffement ». Elles n'ont pas de repos
et sont exclues du volume, des stats, des records et de la « semaine précédente ».

**SetDrop** : setLog, ordre, reps, charge et unité ou libellé, RPE, comme la série. L'athlète finit tout son drop set avant
de noter : sous chaque série d'un exercice prescrit en drop set, une première ligne de drop est déjà ouverte, le
bouton « + Drop » en ajoute d'autres, et le tout s'enregistre d'un coup. Chaque drop a son RPE, obligatoire dès que
celui de la série l'est. Le tout compte pour une série et le repos suit l'ensemble. Une ligne de drop laissée vide
ne compte pas : une série sans drop reste valide.

**WellnessCheckIn** : séance, humeur, sommeil, énergie, courbatures haut, courbatures bas,
nutrition, stress, motivation (1–5 chacun), note.

**RestTimer** : séance, setLog déclencheur, startedAt, endsAt (durée = endsAt − startedAt),
statut (`running` | `skipped` | `finished`). Le libellé de l'étape suivante est calculé à
l'envoi de la notification, dans la langue de l'athlète. Un seul minuteur actif
par séance.

### 5.6 Blocs groupés (APS, Bi Set, Giant Set, Superset)
- Un **bloc** = un exercice seul, ou plusieurs exercices consécutifs partageant le même
  groupe. Le coach les lie dans l'éditeur.
- En séance, un bloc groupé s'affiche **par tours** : tour 1 = série 1 de chaque exercice
  dans l'ordre, tour 2 = série 2, etc. Si les exercices n'ont pas le même nombre de séries,
  le tour saute ceux qui n'en ont plus.
- Le repos suit chaque exercice : dans un Bi Set, 1er exercice à 0 (enchaîner) et 2e à
  2 min ; dans un APS, 1 min après chacun. La règle est la même pour tous, seul le
  paramétrage change.
- Le récap volume compte les séries de chaque exercice normalement.

### 5.7 Minuteur de repos (côté serveur) et notification
Contexte : à la salle, l'athlète change d'appli (musique, messages) ; un minuteur
JavaScript est gelé ou tué par le navigateur mobile. La source de vérité est donc le
serveur.

1. Après validation d'une série, l'écran propose **« Lancer le repos »** avec la durée
   prescrite. **Démarrage manuel par défaut** ; une préférence du profil (« Lancer le repos
   automatiquement après chaque série », désactivée par défaut) le démarre dès la
   validation.
2. L'action `start` du Live Component `RestTimerBar` (comme toute la saisie de la séance, pas de route
   dédiée) crée un `RestTimer` (`endsAt = now + durée`) et envoie un message Messenger `RestTimerElapsed` avec un `DelayStamp` de la durée.
3. L'écran affiche le compte à rebours calculé depuis `endsAt` (heure serveur), donc il
   reste juste après un retour dans l'appli ou un rechargement de la page.
4. +15 s / Passer modifient `endsAt` ou le statut. Le handler vérifie à l'exécution que le
   minuteur est toujours `running` et que `endsAt` est atteint ; sinon il ignore le message
   (un nouveau message est envoyé lors d'un +15 s).
5. **Deux notifications Web Push** : un rappel **10 s avant** la fin (« Plus que 10 s »),
   puis la fin (« Repos terminé, à vous », suivi de « I, Overhead Cable Extension, série 2 »).
   Une vibration et un son les remplacent si la séance est à l'écran. Deux messages différés sont donc envoyés
   (`RestTimerReminder` à `endsAt - 10 s`, `RestTimerElapsed` à `endsAt`), chacun revérifié
   à l'exécution. Pas de rappel si le repos dure 20 s ou moins.

Contraintes techniques :
- Un **worker Messenger** tourne en continu (service dédié dans `compose.yaml`) ; transport
  Doctrine (déjà installé) ou Redis si la précision à la seconde pose problème.
- Web Push = **service worker + clés VAPID + abonnement stocké par appareil**
  (`PushSubscription` : user, endpoint, clés, userAgent). L'app doit devenir une **PWA**
  (manifest) : sur iPhone, les notifications web ne fonctionnent que si l'app est ajoutée à
  l'écran d'accueil (iOS 16.4+).
- Envoi : bibliothèque `minishlink/web-push` (licence MIT) branchée dans un service dédié
  (`PushNotifier`), car aucun bridge Symfony Notifier ne couvre le Web Push.
- Demande de permission de notification au premier lancement de séance, pas à
  l'inscription. Le profil permet ensuite de les couper ou de les remettre, appareil par appareil.

### 5.8 « Semaine précédente »
Pour chaque exercice d'une séance, on affiche les séries de la **dernière séance terminée**
de l'athlète contenant **le même exercice de la bibliothèque**, en privilégiant le même jour
et la même lettre du programme (cas Top Set + Back Off Set du même exercice dans un jour).
À défaut : la dernière occurrence de l'exercice, quel que soit le programme.

## 6. Écrans

Légende : 📱 = mobile-first (utilisé à la salle), 🖥️ = desktop d'abord, responsive.

### 6.1 Communs
- **Connexion** (fait).
- **Mot de passe oublié** : depuis la connexion, l'e-mail du compte, puis un lien reçu par mail (une
  seule utilisation, 1 heure) pour choisir un nouveau mot de passe. La réponse est la même que l'adresse
  ait un compte ou non ; un compte désactivé ne reçoit rien.
- **Layout sidebar** (fait) — entrées selon le rôle.
- **Profil** : nom, prénom, email, mot de passe, langue (FR/EN), **unité de charge
  (kg/lb)**, photo ; préférences de séance : repos automatique après chaque série (off
  par défaut), RPE obligatoire (off par défaut ; coché et non modifiable quand le coach l'exige), notifications activées sur cet appareil ; préférences de notification :
  push et/ou mail pour « semaine ou programme publié » et « commentaire du coach ».
- **Acceptation d'invitation coach** (lien mail → création de compte ou liaison), valable 7 jours.
- **Connexion limitée** : après 5 essais ratés pour une même adresse e-mail depuis la
  même adresse réseau, il faut attendre 15 minutes. Au-delà de 25 essais ratés depuis une même adresse
  réseau, toutes adresses e-mail confondues, l'attente est la même.

### 6.2 Athlète
| Écran | Contenu | Actions |
|---|---|---|
| **A1 · Tableau de bord** 📱 | Carte « Séance du jour » (nom du jour, nb d'exos, muscles, durée estimée), progression de la semaine (jours faits / prévus), dernière séance et commentaire coach, mini-graphe RPE/volume. | Lancer / reprendre la séance, voir le programme |
| **A2 · Mon programme** 📱🖥️ | En-tête (nom, coach, semaine n/N), onglets Jour 1…7, liste des exercices avec prescription compacte, récap volume par muscle. | Lancer un jour précis, modifier (si auteur) |
| **A3 · Lancement — check-in** 📱 | 8 curseurs 1–5 (humeur, sommeil…), note. | Valider / Passer |
| **A4 · Lancement — bloc** 📱 | Progression (bloc 3/11), badge muscle, nom, lettre, technique, warm-up, séries × reps, tempo, repos, RPE cible, notes coach ; bouton **Vidéo** (panneau `Sheet`/`Drawer` avec iframe YouTube + consignes) ; tableau de saisie par série (reps, charge, RPE) avec **valeurs de la semaine précédente** en grisé en placeholder ; note athlète. Exercice **au chrono** : un chronomètre par série, qui reprend au bon temps après un rechargement et remplit le temps (corrigeable), à côté du temps de la dernière fois ; un temps battu à répétitions égales est signalé. Après chaque série : barre **« Lancer le repos »** (durée du coach), puis compte à rebours serveur avec +15 s / Passer. **Bloc groupé** : une fiche compacte par exercice puis la saisie **par tours en alternance**, avec le repos indiqué entre chaque exercice. | Valider série, lancer le repos, ajouter une série, bloc précédent/suivant, **Fin de séance** (dernier bloc), pause (✕) |
| **A5 · Récap de séance** 📱 | Séance déjà clôturée par « Fin de séance » : récap (séries, durée calculée, records), rappel des séries sans RPE à compléter, RPE séance, durée modifiable, note, tous facultatifs. | Enregistrer le ressenti |
| **A6 · Historique** 📱🖥️ | Liste des séances par semaine, filtres. Détail séance = prescrit vs réalisé. | Ouvrir, corriger une saisie **pendant 24 h** après la fin de séance (ensuite figée, le coach voit « corrigée » si modifiée) |
| **A7 · Progression d'un exercice** 📱🖥️ | Courbe charge max / volume par semaine, tableau des séances. | — |

### 6.3 Coach
| Écran | Contenu | Actions |
|---|---|---|
| **C1 · Tableau de bord** 🖥️ | Liste des athlètes : programme actif créé par le coach, dernière séance, adhérence de la semaine, alertes (pas de séance depuis X jours, check-in bas, RPE ≥ 9,5 répétés). Fil des dernières séances terminées. | Ouvrir athlète, revoir séance, inviter |
| **C2 · Fiche athlète** 🖥️ | Onglets : Programmes, Séances, Bien-être (courbes check-in), Progression, limités à ce que le coach peut voir (§3). | Nouveau programme, dupliquer un programme, rendre le RPE obligatoire ou facultatif pour cet athlète |
| **C3 · Éditeur de programme** 🖥️ | Infos générales ; **sélecteur de semaine** (S1, S2… avec statut brouillon/publiée) et bouton **« Dupliquer la semaine »** (choix de la semaine source) ; onglets jours (ajout jusqu'à 7, renommer, réordonner, dupliquer) ; tableau des exercices éditable en ligne (ajout via `Combobox` de la bibliothèque, glisser-déposer, grouper en Bi/Giant set) ; panneau latéral **récap volume** (sets / muscle, % du total, comme l'Excel). | Enregistrer brouillon, publier la semaine, dupliquer une semaine, archiver / dupliquer le programme |
| **C4 · Revue de séance** 🖥️ | Check-in, puis par exercice : prescription, séries réalisées, delta vs semaine précédente (↑ ↓, parmi les séances que le coach peut voir), notes athlète ; stats de séance (RPE moyen avec le nombre de séries couvertes, RPE manquant « non renseigné »). | Commenter, ajuster le programme |
| **C5 · Bibliothèque d'exercices** 🖥️ | Tableau filtrable (muscle, recherche, global/privé), indicateur « vidéo perso ». | Créer, modifier, supprimer (si non utilisé), **remplacer la vidéo** d'un exercice global par la sienne / revenir à la vidéo par défaut |
| **C6 · Mes athlètes** 🖥️ | Liste + invitations en attente. | Inviter par email, retirer |

### 6.4 Admin
- **Utilisateurs** : liste, création, rôle, désactivation.
- **Bibliothèque globale** : même écran que C5 avec droits complets ; à la création, l'admin
  choisit la bibliothèque de l'exercice (globale ou privée).

## 7. Formulaires et règles de validation

| Formulaire | Champs | Règles |
|---|---|---|
| Programme | nom, athlète, objectif, date de début, nb semaines | nom 3–100 car. ; athlète ∈ athlètes du coach ; quota athlète autonome |
| Jour | nom, jour de semaine | 1 à 7 jours par programme, positions uniques |
| Exercice prescrit | cf. §5.4 | échauffement 0–10, nombre ou fourchette ; séries 1–10 ; repsMin ≤ repsMax ; AMRAP exclut les reps ; RPE 1–10 pas 0,5 ; repos 0–600 s |
| Exercice (bibliothèque) | nom, muscle, muscles secondaires, URL YouTube, consignes | URL YouTube valide (watch, youtu.be, shorts) ; nom unique par propriétaire |
| Série réalisée | type (travail / échauffement), reps, charge (kg ou lb selon le profil) **ou** libellé, RPE, temps (minutes et secondes, exercice au chrono) | reps 0–200 ; charge ≥ 0, virgule acceptée ; RPE 1–10 pas 0,5, facultatif sauf si l'athlète ou son coach l'a rendu obligatoire (séries de travail, hors chrono) ; temps facultatif, de 1 s à 99 min 59 ; en drop set, jusqu'à 10 drops par série, chacun avec ses reps, sa charge et son RPE |
| Check-in | 8 notes 1–5, note | tous optionnels |
| Fin de séance | RPE, durée, note | RPE 1–10 ; durée 1–300 min |
| Invitation | email | email valide, pas déjà lié |
| Mot de passe oublié | email, puis nouveau mot de passe deux fois | email valide ; 8 caractères minimum ; un mail au plus toutes les 15 minutes par compte |

Implémentation : Symfony Form + Validator (`#[Assert\...]`) pour les formulaires classiques ;
la saisie des séries en séance s'enregistre **série par série** (Stimulus + requête
`fetch`/Turbo) pour ne rien perdre si le téléphone se met en veille.

## 8. Exigences non fonctionnelles

- **Mobile-first** pour A1–A5 : gros boutons, clavier numérique (`inputmode="decimal"`),
  écran qui reste allumé pendant la séance (Wake Lock API).
- **Séance résiliente** : sauvegarde à chaque série, reprise d'une séance en cours.
  Sans réseau, l'athlète continue de saisir les séries de la séance ouverte : elles sont gardées sur son
  téléphone, puis envoyées au retour de la connexion, sans doublon. Les notes, le repos et la fin de séance
  attendent le réseau, comme le lancement d'une séance.
- **Bilingue FR / EN sur toute l'application** :
  - interface traduite via Symfony Translation (fichiers `translations/*.fr.yaml` /
    `*.en.yaml`, clés plutôt que textes en dur dans Twig et les contraintes de validation) ;
  - langue choisie dans le profil, défaut = langue du navigateur, sélecteur sur la page de
    connexion ;
  - énumérations (muscles, techniques, tempo, statuts) traduites via des clés
    (`TranslatableInterface` sur les enums) ;
  - bibliothèque d'exercices : nom et consignes en FR et EN (repli sur l'autre langue si
    vide) ;
  - contenu saisi librement (notes coach, notes athlète, noms de programmes et de jours) :
    affiché tel quel, non traduit ;
  - formats : nombres décimaux (16,5 / 16.5), dates selon la langue.
- **Unités** : charge stockée telle que saisie avec son unité, convertie en kg à la volée
  pour les calculs (stats, records) ; saisie et affichage dans l'unité du profil (kg ou
  lb, 1 lb = 0,45359237 kg). La « semaine précédente » et la revue coach s'affichent dans
  l'unité de celui qui regarde.
- **Notifications** (Symfony Notifier, canaux push + email, préférences par utilisateur) :
  | Événement | Destinataire | Canaux |
  |---|---|---|
  | Rappel 10 s avant fin de repos | athlète | push |
  | Fin de repos | athlète | push |
  | Semaine publiée | athlète | push + mail |
  | Commentaire du coach sur une séance | athlète | push + mail |
  | Séance terminée | coach | dans le tableau de bord (push/mail ❓ V1.1) |
  | Invitation coach | athlète invité | mail |
  | Mot de passe oublié | qui l'a demandé | mail |
  « Semaine publiée » couvre aussi la publication du programme. Une semaine publiée dans un programme encore
  en brouillon n'est pas annoncée : la publication du programme l'est. Rien n'est envoyé à qui publie son
  propre programme. « Commentaire du coach » annonce un nouveau commentaire, pas ses modifications, et ne le cite
  pas : il peut parler de santé. Le push passe par `PushNotifier` (§5.7), l'e-mail par Symfony Mailer.
- **Minuteur de repos côté serveur** + notification Web Push (§5.7) ; l'app est
  installable en PWA.
- Vidéo via `youtube-nocookie.com` (RGPD), chargée à la demande.
- UI : kit shadcn Symfony UX déjà en place (Card, Tabs, Sheet, Drawer, Table, Combobox,
  Slider, Badge, Progress).
- Tests fonctionnels `WebTestCase` pour chaque écran et Voter.
- RGPD : données de santé légères (check-in, poids plus tard), donc export et suppression du compte ;
  un compte inutilisé depuis 2 ans est supprimé, 30 jours au moins après un e-mail.
  L'application demande une fois à chaque athlète (coach compris), depuis l'accueil, s'il accepte qu'elle garde
  ses check-ins et ses notes de séance. Accepter et refuser sont aussi simples l'un que l'autre. Sans
  accord, le reste fonctionne ; l'accord se donne ou se retire depuis le profil, et le retirer efface ces données, ainsi que
  les commentaires déjà écrits par le coach, qui peuvent en parler.
  Une nouvelle donnée de santé (poids, mensurations, photos) passe par le même accord, dont le texte est alors
  à compléter, et chacun est interrogé de nouveau. La page « Confidentialité » (`/privacy`), publique, dit ce qui est
  gardé, pourquoi, combien de temps et qui le voit : elle change avec l'application.

## 9. Découpage en lots

| Lot | Contenu |
|---|---|
| **V1 — MVP** | Liaison coach/athlète, bibliothèque d'exercices, éditeur de programme (avec blocs groupés), lancement de séance avec semaine précédente et alternance, minuteur de repos serveur + notification push (PWA), fin de séance, historique, revue coach. |
| **V1.1** | Check-in bien-être, récap volume, progression par exercice, commentaires coach, alertes. |
| **V2** | Paiement (déblocage programmes athlète et exercices privés d'athlète), hors-ligne/PWA, notifications. |
| **V3** | Suivi poids de corps, mensurations, photos d'évolution, nutrition (onglets Excel restants). |

## 10. Questions ouvertes

Plus aucune question bloquante pour la V1. Décisions prises (26/11/2026) :

| Sujet | Décision |
|---|---|
| Quota athlète autonome | 1 programme créé par lui-même **au total** ; la suite passera par le paiement |
| Quota coach pour lui-même | Illimité |
| Bibliothèque d'exercices côté athlète | Lecture seule en V1 ; exercices privés d'athlète débloqués par le paiement (V2) (27/11/2026) |
| Nombre de coachs par athlète | 0 ou 1 |
| Coach suivi par un coach | Oui |
| Évolution du programme | Une prescription par semaine ; le coach **duplique** une semaine précédente puis l'adapte |
| Durée d'un programme | Nombre de semaines indicatif ; rejoué jusqu'à archivage |
| Correction d'une séance terminée | Possible pendant 24 h |
| Langue | Toute l'application en **français et anglais** |
| Démarrage du repos | Manuel par défaut, option « auto » dans le profil |
| Séries d'échauffement | Le minimum prescrit est proposé à la saisie, le reste s'ajoute ; sans repos, exclues des stats |
| Notifications de repos | Rappel 10 s avant + fin |
| Unité de charge | kg ou lb au choix (stockage valeur + unité saisies) |
| Semaine publiée / commentaire coach | Push + mail |
