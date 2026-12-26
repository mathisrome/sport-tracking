# MCD — Sport Tracking

> Version 0.1 (26/11/2026). Dérivé du [cahier des charges](cahier-des-charges.md) §5.
> Cible : Doctrine ORM 3 sur **MariaDB 11.8** (PostgreSQL 16 jusqu'au 20/12/2026). Les points marqués **❓** sont à valider.

## 1. Diagramme

```mermaid
erDiagram
    USER ||--o{ COACH_ATHLETE : "coache (coach)"
    USER |o--o{ COACH_ATHLETE : "est coaché (athlete)"
    USER |o--o{ EXERCISE : "possède (privé)"
    USER ||--o{ EXERCISE_VIDEO : "personnalise (coach)"
    EXERCISE ||--o{ EXERCISE_VIDEO : "remplacée par"
    USER ||--o{ PROGRAM : "suit (athlete)"
    USER ||--o{ PROGRAM : "écrit (author)"
    USER ||--o{ PUSH_SUBSCRIPTION : "abonne"
    USER ||--o{ RESET_PASSWORD_REQUEST : "demande"

    PROGRAM ||--|{ PROGRAM_WEEK : "contient"
    PROGRAM_WEEK |o--o{ PROGRAM_WEEK : "dupliquée depuis"
    PROGRAM_WEEK ||--|{ PROGRAM_DAY : "contient"
    PROGRAM_DAY ||--o{ PROGRAM_EXERCISE : "prescrit"
    EXERCISE ||--o{ PROGRAM_EXERCISE : "référencé par"
    PROGRAM_EXERCISE ||--|| PRESCRIPTION : "embarque"

    PROGRAM_DAY ||--o{ WORKOUT_SESSION : "joué en"
    WORKOUT_SESSION ||--o| WELLNESS_CHECK_IN : "précédée de"
    WORKOUT_SESSION ||--o{ SESSION_EXERCISE : "comprend"
    EXERCISE ||--o{ SESSION_EXERCISE : "référencé par"
    PROGRAM_EXERCISE |o--o{ SESSION_EXERCISE : "copié depuis"
    SESSION_EXERCISE ||--|| PRESCRIPTION : "embarque (copie)"
    SESSION_EXERCISE ||--o{ SET_LOG : "séries"
    WORKOUT_SESSION ||--o{ REST_TIMER : "minuteurs"
    SET_LOG ||--o{ SET_DROP : "drops"
    SET_LOG |o--o{ REST_TIMER : "déclenche"

    USER {
        int id PK
        string email UK
        json roles
        string password
        string first_name
        string last_name
        string locale "fr | en"
        string weight_unit "kg | lb"
        bool auto_start_rest "défaut false"
        bool rpe_required "choix de l'athlète, défaut false"
        json notification_prefs "push/mail par événement"
        string avatar_path "nullable"
        bool is_active
        bool health_data_consent "nullable, null = pas encore répondu"
        datetime health_data_consent_answered_at "nullable"
        datetime last_active_at "dernier jour d'utilisation"
        datetime inactivity_warned_at "nullable"
        datetime created_at
    }

    COACH_ATHLETE {
        int id PK
        int coach_id FK
        int athlete_id FK "nullable tant que non acceptée"
        string invited_email
        string token UK "lien d'invitation"
        string status "pending | active | ended"
        datetime invited_at
        datetime accepted_at "nullable"
        datetime ended_at "nullable"
        bool rpe_required "choix du coach, défaut false"
    }

    EXERCISE {
        int id PK
        int owner_id FK "null = global"
        string name_fr "nullable, un des deux requis"
        string name_en "nullable"
        string primary_muscle "enum Muscle"
        json secondary_muscles "liste de Muscle"
        string youtube_url "nullable, vidéo par défaut"
        text instructions_fr "nullable"
        text instructions_en "nullable"
        string equipment "nullable ❓"
        datetime created_at
    }

    EXERCISE_VIDEO {
        int id PK
        int exercise_id FK
        int coach_id FK
        string youtube_url
        datetime created_at
        datetime updated_at
    }

    PROGRAM {
        int id PK
        int athlete_id FK "propriétaire"
        int author_id FK "athlète lui-même ou son coach, null si son compte est supprimé"
        string name
        text goal "nullable"
        string status "draft | active | archived"
        date start_date
        int planned_weeks "indicatif"
        datetime created_at
        datetime updated_at
    }

    PROGRAM_WEEK {
        int id PK
        int program_id FK
        int number "1, 2, 3…"
        int duplicated_from_id FK "nullable"
        datetime published_at "nullable, null = brouillon"
    }

    PROGRAM_DAY {
        int id PK
        int week_id FK
        int position "1–7"
        string name
        int suggested_weekday "nullable, ISO 1–7"
    }

    PROGRAM_EXERCISE {
        int id PK
        int day_id FK
        int exercise_id FK
        int position "1 = A, 2 = B… (lettre calculée)"
    }

    PRESCRIPTION {
        string target_muscle "enum Muscle, défaut = muscle de l'exo"
        string technique "enum SetTechnique"
        int group_key "nullable, lie les exos consécutifs"
        string warmup "nullable"
        int sets "1–10"
        int reps_min "nullable"
        int reps_max "nullable"
        bool amrap
        bool timed "au chrono : le plus vite possible"
        string tempo "nullable"
        int rest_seconds "0–600, après l'exo"
        int percent_rm "nullable"
        decimal target_rpe "nullable, 1–10 pas 0,5"
        text coach_notes "nullable"
    }

    WORKOUT_SESSION {
        int id PK
        int program_day_id FK
        int program_week_number "semaine calendaire, figée au lancement"
        string status "in_progress | completed | abandoned"
        datetime started_at
        datetime finished_at "nullable"
        int session_rpe "nullable, 1–10"
        int duration_minutes "nullable"
        text athlete_note_encrypted "chiffré, nullable"
        text coach_comment "chiffré, nullable"
        datetime coach_commented_at "nullable"
        datetime corrected_at "nullable, modif. < 24 h"
    }

    WELLNESS_CHECK_IN {
        int id PK
        int session_id FK,UK
        text mood_encrypted "chiffré, 1–5, nullable"
        text sleep_encrypted "chiffré, 1–5, nullable"
        text energy_encrypted "chiffré, 1–5, nullable"
        text soreness_upper_encrypted "chiffré, 1–5, nullable"
        text soreness_lower_encrypted "chiffré, 1–5, nullable"
        text nutrition_encrypted "chiffré, 1–5, nullable"
        text stress_encrypted "chiffré, 1–5, nullable"
        text motivation_encrypted "chiffré, 1–5, nullable"
        text note_encrypted "chiffré, nullable"
    }

    SESSION_EXERCISE {
        int id PK
        int session_id FK
        int exercise_id FK
        int source_program_exercise_id FK "nullable"
        int position "1 = A, 2 = B…"
        text athlete_note_encrypted "chiffré, nullable"
        bool skipped
    }

    SET_LOG {
        int id PK
        int session_exercise_id FK
        string type "warmup | work"
        int set_number
        int reps "nullable, 0–200"
        decimal load "nullable, valeur tapée"
        string load_unit "nullable, kg | lb, requis si load"
        string load_label "nullable : PDC, élastiques"
        decimal rpe "nullable, 1–10 pas 0,5"
        int duration_seconds "nullable, série au chrono"
        datetime logged_at
    }

    SET_DROP {
        int id PK
        int set_log_id FK
        int position "1, 2… dans l'ordre d'exécution"
        int reps "0–200"
        decimal rpe "nullable, 1–10 pas 0,5"
        decimal load "nullable, valeur tapée"
        string load_unit "nullable, kg | lb, requis si load"
        string load_label "nullable : PDC, élastiques"
    }

    REST_TIMER {
        int id PK
        int session_id FK
        int running_session_id FK,UK "la séance tant qu'il court, sinon NULL"
        int trigger_set_log_id FK "nullable, SET NULL"
        datetime started_at
        datetime ends_at "+15 s repousse cette date"
        string status "running | skipped | finished"
    }

    PUSH_SUBSCRIPTION {
        int id PK
        int user_id FK
        string endpoint
        string endpoint_hash UK "SHA-256 de l'endpoint"
        string p256dh_key
        string auth_key
        string user_agent "nullable"
        datetime registered_at "activation, puis chaque connexion"
    }

    RESET_PASSWORD_REQUEST {
        int id PK
        int user_id FK
        string selector "moitié publique du lien"
        string hashed_token "empreinte de l'autre moitié"
        datetime requested_at
        datetime expires_at "1 heure après"
    }
```

`PRESCRIPTION` n'est **pas une table** : c'est un `#[ORM\Embeddable]` dont les colonnes
(préfixées `prescription_`) sont dupliquées dans `program_exercise` et `session_exercise`.
Un seul objet valeur, une seule série de contraintes `#[Assert\...]`, et la copie au
lancement de séance devient un simple `clone`.

## 2. Énumérations (PHP `enum` backed string, `TranslatableInterface`)

| Enum | Valeurs |
|---|---|
| `Muscle` | quadriceps, chest, hamstrings, glutes, back, triceps, shoulders, spinal, biceps, calves, abs, traps |
| `SetTechnique` | straight_set, top_set, back_off_set, aps, bi_set, giant_set, superset, drop_set, rest_pause, myo_reps |
| `CoachAthleteStatus` | pending, active, ended |
| `ProgramStatus` | draft, active, archived |
| `WorkoutSessionStatus` | in_progress, completed, abandoned |
| `SetType` | warmup, work |
| `WeightUnit` | kg, lb |
| `RestTimerStatus` | running, skipped, finished |
| `Locale` | fr, en |
| `TempoPreset` | control, paused (sinon notation libre `3-1-1-0`, objet valeur `App\ValueObject\Tempo`) |

## 3. Contraintes d'intégrité

| Table | Contrainte | Règle métier (CDC) |
|---|---|---|
| `coach_athlete` | unique `(active_athlete_id)`, l'athlète tant que le lien est actif, sinon `NULL` | 0 ou 1 coach à la fois (§3) |
| `coach_athlete` | `CHECK (coach_id <> athlete_id)` | pas son propre coach (§3) |
| `exercise` | unique `(owner_id, name_fr)` et `(owner_id, name_en)`, plus `(global_name_fr)` et `(global_name_en)` pour les exercices globaux (le nom si `owner_id` est `NULL`, sinon `NULL`) | nom unique par propriétaire, global compris (§7) |
| `exercise` | `CHECK (name_fr IS NOT NULL OR name_en IS NOT NULL)` | au moins un nom (§5.2) |
| `exercise_video` | unique `(coach_id, exercise_id)` | une seule vidéo personnalisée par coach et par exercice (§5.2) |
| `program` | unique `(active_athlete_id)`, comme `coach_athlete` | au plus 1 programme actif (§5.3) |
| `program_week` | unique `(program_id, number)` | |
| `program_day` | index `(week_id, position)`, unicité tenue par `ProgramWeek`, `CHECK position BETWEEN 1 AND 7` | 1 à 7 jours (§7) |
| `program_exercise` | index `(day_id, position)`, unicité tenue par `ProgramDay` | ordre / lettre |
| `wellness_check_in` | unique `(session_id)` | 1–1 optionnel |
| `set_log` | unique `(session_exercise_id, type, set_number)` | numérotation séparée échauffement / travail |
| `set_log` | `CHECK ((load IS NULL) = (load_unit IS NULL))` | une unité seulement s'il y a une charge chiffrée (« PDC » n'en a pas) |
| `set_drop` | unique `(set_log_id, position)`, même `CHECK` sur `load` et `load_unit` | ordre des drops d'une série |
| `rest_timer` | unique `(running_session_id)`, comme `coach_athlete` | un seul minuteur actif (§5.5) |
| `push_subscription` | unique `(endpoint_hash)` (l'endpoint est trop long pour un index) | un abonnement par appareil |

MariaDB n'a ni index unique partiel ni `NULLS NOT DISTINCT` : une colonne qui vaut la valeur à
rendre unique quand la règle s'applique, et `NULL` sinon (deux `NULL` ne se gênent pas), porte
l'index unique ; l'entité la tient à jour dans les méthodes qui changent le statut, l'athlète ou le
nom. MariaDB vérifie aussi un index unique ligne par ligne, sans contrainte différée : deux
positions qui s'échangent dans un même flush se gêneraient, d'où un simple index sur les positions. Les règles non exprimables en SQL (quota athlète = 1
programme dont il est l'auteur, `reps_min ≤ reps_max`, AMRAP exclut les reps, athlète ∈
athlètes du coach) restent dans le Validator / les Voters.

**Index utiles** : `program (athlete_id)` + `workout_session (program_day_id, status, finished_at)`
pour le tableau de bord et la « semaine précédente » (§5.8) ; `session_exercise (exercise_id)` pour la
progression par exercice (A7).

## 4. Choix de modélisation (validés le 26/11/2026)

1. **Invitation avant création de compte** : `coach_athlete.athlete_id` est nullable et
   `invited_email` + `token` portent l'invitation, pour couvrir « lien mail → création de
   compte » (§6.1). Le lien expire 7 jours après `invited_at` (`CoachAthlete::INVITATION_DAYS`),
   sans statut dédié. Pas de table `Invitation` séparée.
2. **Pas d'`athlete_id` sur `workout_session`** (diffère du CDC) : l'athlète se retrouve via
   `program_day → program_week → program.athlete_id`, qui ne change jamais. Une seule source
   de vérité, pas d'invariant à maintenir. La requête « séances d'un athlète » est écrite
   une seule fois dans `WorkoutSessionRepository`. Idem pour le programme : pas de
   `program_id` sur la séance.
   La correction d'une séance (§6.2 A6) n'ajoute que `corrected_at` : la date de la dernière modification
   faite après la fin. La limite de 24 h se calcule depuis `finished_at` (`WorkoutSession::isCorrectable()`).
3. **Charge = `set_log.load` + `load_unit`** (diffère du CDC, qui stockait tout en kg) : on
   garde la valeur tapée et son unité, sans colonne en kg. La conversion est une donnée
   calculable, peu coûteuse vu le volume (quelques milliers de séries par athlète et par
   an), et elle est centralisée à un seul endroit : l'enum `WeightUnit` (`toKg()` /
   `fromKg()`) côté PHP, et une seule méthode de repository pour l'expression SQL des
   stats (records, progression, volume). Si les stats deviennent lentes, on pourra
   ajouter une colonne générée (`AS (…) PERSISTENT`) sans changer
   la saisie.
   **Drops d'un drop set** (`set_drop`, révision du 26/12/2026) : rattachés à leur série plutôt
   qu'enregistrés comme des séries de plus, qui fausseraient le nombre de séries, le volume et le repos.
   Une série et ses drops comptent pour une série, avec un seul repos, lancé à la fin ; chaque drop a son RPE.
   Volume, records et statistiques ne lisent que la série elle-même.
4. **`session_exercise.source_program_exercise_id`** (ajouté) : lien nullable vers la ligne
   prescrite d'origine (écart prescrit / réalisé). `ON DELETE SET NULL` : l'historique reste
   intact via la copie embarquée. La recherche « même jour, même lettre » de la semaine
   précédente (§5.8) ne passe pas par ce lien : chaque semaine a ses propres copies des jours
   et des lignes prescrites. Elle compare le programme, la position du jour dans la semaine et
   la position de l'exercice (`SessionExerciseRepository::findPreviousOccurrence()`).
5. **Groupes (APS / Bi Set…)** : simple `group_key` entier partagé par des exercices
   consécutifs d'un même jour, plutôt qu'une entité `ExerciseGroup`. Suffisant tant qu'un
   groupe n'a pas d'attributs propres.
6. **Préférences de notification** en JSON sur `user` plutôt qu'une table dédiée : peu
   d'événements, jamais requêtées en SQL.
7. **Suppression** : `ProgramWeek`, `ProgramDay`, `ProgramExercise`, `SessionExercise`,
   `SetLog`, `SetDrop` en cascade (`orphanRemoval`) depuis leur parent ; `WellnessCheckIn` et `RestTimer` par
   la base seule (`ON DELETE CASCADE`), car la séance ne les connaît pas (Doctrine relirait le check-in à
   chaque séance d'une liste) ; `rest_timer.trigger_set_log_id` en `SET NULL` : supprimer une série n'arrête
   pas le repos en cours ; `PushSubscription` part avec le compte (`ON DELETE CASCADE`), à la déconnexion
   de l'appareil, ou quand son service push répond qu'il n'existe plus ;
   `ResetPasswordRequest` part avec le compte (`ON DELETE CASCADE`), dès que le mot de passe ou l'adresse
   e-mail change, ou au plus tôt une semaine après son expiration ;
   `Exercise` en `NO ACTION` (suppression interdite si utilisé, §6.3 C5 ; supprimer un coach
   dont les exercices privés servent dans ses propres programmes passe quand même la cascade,
   vérifié par `ProgramTest::testDeletingTheAthleteDeletesTheirPrograms`) ;
   `workout_session.program_day_id` en `CASCADE` (révision du 05/12/2026 : un `RESTRICT`
   bloquait aussi la suppression d'un compte, qui supprime ses programmes en cascade) ; un jour
   déjà joué ne peut plus être supprimé depuis l'éditeur (`ProgramEditor::removeDay()`) ;
   `Program` jamais supprimé physiquement : « supprimer » = `status = archived`,
   compté dans le quota.
   **Suppression d'un compte** (RGPD, révision du 21/12/2026, `AccountEraser`) : suppression réelle
   de la ligne `user`, pas d'anonymisation. Partent avec lui, en cascade : ses liens de coaching
   (coach ou athlète, invitations comprises), les programmes qu'il suit avec leurs séances et leurs
   séries, sa photo. Les programmes qu'il a écrits pour d'autres athlètes restent à ces athlètes :
   `program.author_id` passe en `SET NULL` (l'auteur s'affiche « compte supprimé »). Ses exercices
   privés partent aussi, sauf ceux prescrits ou joués chez un autre athlète : cet athlète en reçoit
   une copie privée (`Exercise::copyFor()`), vers laquelle pointent ses lignes, pour que ses programmes
   et son historique restent entiers. Le dernier administrateur actif ne peut pas supprimer son compte.
   **Accord pour les données de santé** (RGPD, `HealthDataConsent`) : `user.health_data_consent` et la date
   de la dernière réponse, qui sert de preuve. Sans accord, ni check-in ni note d'athlète
   (`workout_session.athlete_note`, `session_exercise.athlete_note`) ; un refus ou un retrait efface ceux
   déjà enregistrés. Les séries, le RPE et la durée restent.
   **Comptes inactifs** (RGPD, révision du 25/12/2026, `InactiveAccounts`) : un compte inutilisé depuis
   2 ans est supprimé de la même façon, au moins 30 jours après un e-mail d'avertissement
   (`inactivity_warned_at`, rempli une fois l'e-mail remis au serveur d'envoi). Toute utilisation de
   l'app remet `last_active_at` au jour même et vide `inactivity_warned_at`. Ne sont jamais supprimés
   ainsi : les administrateurs, les coachs qui suivent encore un athlète et les comptes désactivés, dont
   le propriétaire ne peut pas se connecter pour garder son compte.
8. **Hors MCD** : table `messenger_messages` (transport Doctrine), gérée par Messenger.
9. **Pas de données recalculables stockées** (révision du 27/11/2026) :
   - `youtube_id` est extrait de `youtube_url` en PHP (méthode de l'entité / un service),
     jamais stocké : impossible d'avoir une URL et un ID qui divergent ;
   - une semaine est publiée si `published_at` est rempli (pas de colonne `status`) ;
   - un programme supprimé est un programme `archived` (pas de `deleted_at`) ;
   - la durée d'un repos = `ends_at - started_at` (pas de `duration_seconds`) ;
   - le libellé « I, Overhead Cable Extension, série 2 » est calculé à l'envoi de
     la notification, dans la langue du destinataire (pas de `next_step_label`).
10. **Exception volontaire : `workout_session.program_week_number`** est stocké alors qu'il
    se calcule depuis `started_at` et `program.start_date`. Si le coach modifie la date de
    début, un numéro recalculé changerait pour toutes les anciennes séances ; le stocker
    fige la semaine au moment de la séance (comme la copie de la prescription).
11. **Données de santé chiffrées** (25/12/2026) : les notes et le texte du check-in, la note de séance et celle
    de chaque exercice, et le commentaire du coach (26/12/2026), sont chiffrés par l'app avant d'arriver en base (`HealthDataCipher`, types Doctrine
    `encrypted_text` et `encrypted_integer`, colonnes en `_encrypted`, sauf `coach_comment`, qui n'avait jamais servi en clair). La clé est hors de la base
    (`docs/production.md`). En SQL, on sait seulement si une valeur existe : une moyenne ou un filtre se calcule en
    PHP. Les séries (répétitions, charge, RPE, temps), le RPE global et la durée restent en clair, pour les records et la progression.

## 5. Vidéos personnalisées par coach (ajout du 26/11/2026)

Les exercices globaux importés de l'Excel portent des vidéos tournées par un coach précis.
Chaque coach peut **remplacer la vidéo d'un exercice par la sienne** sans toucher à la
bibliothèque partagée : c'est `EXERCISE_VIDEO` (une ligne par coach et par exercice).

- **Réservé aux coachs** : seul un utilisateur `ROLE_COACH` peut créer une ligne
  `EXERCISE_VIDEO` (règle vérifiée par un Voter, non exprimable en SQL). Un athlète ne
  peut jamais changer la vidéo d'un exercice global : il voit la vidéo de son coach si
  celui-ci en a mis une, sinon la vidéo par défaut.

- **Résolution de la vidéo affichée** pour un exercice prescrit, dans cet ordre :
  1. la vidéo personnalisée de l'**auteur du programme** (`program.author_id`), s'il est
     coach (y compris un coach qui s'entraîne avec son propre programme) ;
  2. à défaut, celle du **coach actif de l'athlète** (cas d'un programme créé par
     l'athlète lui-même, qui n'a pas de vidéos à lui) ;
  3. à défaut, la vidéo par défaut de l'exercice (`exercise.youtube_url`).
- Pour ses **exercices privés**, le coach modifie directement `exercise.youtube_url` ;
  `EXERCISE_VIDEO` ne sert qu'aux exercices dont il n'est pas propriétaire (globaux).
- La vidéo n'est **pas copiée** dans `session_exercise` : changer de vidéo n'altère pas
  l'historique des performances, l'historique affiche donc la vidéo actuelle.
- Supprimer la vidéo personnalisée fait revenir à la vidéo par défaut. Suppression en
  cascade si l'exercice ou le coach est supprimé.
- Seule la vidéo est personnalisable ; les consignes restent celles de l'exercice (les
  notes coach de la prescription couvrent les ajustements).
