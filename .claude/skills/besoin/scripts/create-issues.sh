#!/usr/bin/env bash
# Crée sur GitHub les issues d'un besoin recueilli par /besoin :
#   - une issue « besoin » (label `besoin`) qui porte la fiche complète ;
#   - une issue par user story (label `user-story`), sous-issue de la première, avec ses
#     dépendances « blocked by », ajoutée au projet avec le statut voulu (Backlog par défaut).
#
# Usage : create-issues.sh [--dry-run] [--force] <besoin.json>
#
# besoin.json :
#   {
#     "besoin":  { "title": "Besoin : …", "body": "<fiche en markdown>" },
#     "stories": [
#       { "id": "US1", "title": "…", "body": "<markdown>", "blocked_by": [] },
#       { "id": "US2", "title": "…", "body": "<markdown>", "blocked_by": ["US1"] }
#     ]
#   }
#
# Une fois tout créé, les URL sont écrites dans <besoin.json>.created ; tant que ce fichier
# existe, le script refuse de recréer les mêmes issues (sauf --force).
#
# Variables : SPORT_TRACKING_REPO (mathisrome/sport-tracking), PROJECT_OWNER (mathisrome),
# PROJECT_NUMBER (7), PROJECT_STATUS (Backlog).
set -euo pipefail

REPO="${SPORT_TRACKING_REPO:-mathisrome/sport-tracking}"
PROJECT_OWNER="${PROJECT_OWNER:-mathisrome}"
PROJECT_NUMBER="${PROJECT_NUMBER:-7}"
PROJECT_STATUS="${PROJECT_STATUS:-Backlog}"

DRY_RUN=0
FORCE=0
while [[ "${1:-}" == --* ]]; do
  case "$1" in
    --dry-run) DRY_RUN=1 ;;
    --force) FORCE=1 ;;
    *) echo "Option inconnue : $1" >&2; exit 1 ;;
  esac
  shift
done
FILE="${1:?Usage : create-issues.sh [--dry-run] [--force] <besoin.json>}"
[[ -f "$FILE" ]] || { echo "Fichier introuvable : $FILE" >&2; exit 1; }
MARKER="$FILE.created"

# --- Validation du fichier ---------------------------------------------------------------
errors=$(jq -r '
  def nonempty: type == "string" and (gsub("\\s"; "") | length) > 0;
  def oneline: (test("[\\r\\n]") | not);
  [
    (if (.besoin.title | nonempty) then empty else "besoin.title est vide" end),
    (if (.besoin.title | type) == "string" and (.besoin.title | oneline | not) then "besoin.title tient sur plusieurs lignes" else empty end),
    (if (.besoin.body | nonempty) then empty else "besoin.body est vide" end),
    (if ((.stories | type) == "array" and (.stories | length) > 0) then empty else "aucune story" end),
    ((.stories // [])[] | select((.id | type) != "string" or (.id | test("^[A-Za-z0-9_-]+$") | not))
      | "id de story invalide (lettres, chiffres, - et _ seulement) : \(.id)"),
    ((.stories // [])[] | select((.title | nonempty) | not) | "\(.id) : title vide"),
    ((.stories // [])[] | select((.title | type) == "string" and (.title | oneline | not)) | "\(.id) : title sur plusieurs lignes"),
    ((.stories // [])[] | select((.body | nonempty) | not) | "\(.id) : body vide"),
    ((.stories // [])[] | select((.blocked_by // []) | type != "array") | "\(.id) : blocked_by doit être une liste"),
    ((.stories // []) | map(.id) | group_by(.) | map(select(length > 1)[0]) | .[] | "id en double : \(.)"),
    ((.stories // []) as $s | range(0; $s | length) as $i
      | (($s[$i].blocked_by // []) | if type == "array" then .[] else empty end)
      | . as $b | select(([$s[0:$i][].id] | index($b)) == null)
      | "\($s[$i].id) dépend de \($b), qui ne figure pas parmi les stories précédentes")
  ] | .[]' "$FILE" 2>&1) || { echo "JSON invalide : $errors" >&2; exit 1; }
if [[ -n "$errors" ]]; then
  echo "Fichier refusé :" >&2
  echo "$errors" | sed 's/^/  - /' >&2
  exit 1
fi

if [[ -f "$MARKER" && "$FORCE" -eq 0 ]]; then
  echo "Ces issues ont déjà été créées (voir $MARKER) : rien n'est recréé." >&2
  cat "$MARKER" >&2
  exit 1
fi

count=$(jq '.stories | length' "$FILE")

if (( DRY_RUN )); then
  echo "[à blanc] $REPO, projet $PROJECT_OWNER/$PROJECT_NUMBER, statut « $PROJECT_STATUS »"
  echo "[à blanc] issue besoin : $(jq -r .besoin.title "$FILE")"
  jq -r '.stories[] | "[à blanc] story \(.id) : \(.title)" + (if (.blocked_by // []) | length > 0 then " (bloquée par \(.blocked_by | join(", ")))" else "" end)' "$FILE"
  exit 0
fi

# Relance un appel gh jusqu'à 3 fois (coupures réseau fréquentes sur l'API GitHub) et ne rend que
# la sortie de l'essai réussi (gh écrit le corps d'une erreur HTTP sur stdout). Seulement pour des
# appels sans effet de bord à répéter : jamais `gh issue create`, qui créerait un doublon si la
# première requête avait abouti sans réponse.
retry() {
  local attempt out
  for attempt in 1 2 3; do
    if out=$("$@"); then
      [[ -z "$out" ]] || printf '%s\n' "$out"
      return 0
    fi
    (( attempt < 3 )) && { echo "Nouvelle tentative ($attempt/3)…" >&2; sleep $((attempt * 2)); }
  done
  return 1
}

# Pour un POST qui n'est pas idempotent : avant chaque relance, `check` dit si le premier essai a
# en fait abouti (réponse perdue), auquel cas on s'arrête là.
post_or_check() {
  local check="$1" attempt
  shift
  for attempt in 1 2 3; do
    "$@" >/dev/null 2>&1 && return 0
    sleep $((attempt * 2))
    "$check" && return 0
    (( attempt < 3 )) && echo "Nouvelle tentative ($attempt/3)…" >&2
  done
  return 1
}

# --- Projet : identifiants du champ Status ------------------------------------------------
project_id=$(retry gh project view "$PROJECT_NUMBER" --owner "$PROJECT_OWNER" --format json --jq .id)
status_json=$(retry gh project field-list "$PROJECT_NUMBER" --owner "$PROJECT_OWNER" --format json \
  --jq '.fields[] | select(.name == "Status")')
status_field=$(jq -r .id <<<"$status_json")
status_option=$(jq -r --arg s "$PROJECT_STATUS" '.options[] | select(.name == $s) | .id' <<<"$status_json")
[[ -n "$status_option" ]] || { echo "Pas de statut « $PROJECT_STATUS » dans le projet" >&2; exit 1; }

# --- Labels ---------------------------------------------------------------------------------
existing_labels=$(retry gh label list --repo "$REPO" --limit 200 --json name --jq '.[].name')
grep -qx besoin <<<"$existing_labels" \
  || gh label create besoin --repo "$REPO" --color 5319e7 --description "Besoin recueilli par /besoin" >/dev/null
grep -qx user-story <<<"$existing_labels" \
  || gh label create user-story --repo "$REPO" --color 0e8a16 --description "User story prête à être développée" >/dev/null

created=()
step="création de l'issue besoin"
report() {
  echo "Échec à l'étape : $step." >&2
  if (( ${#created[@]} )); then
    echo "Issues déjà créées (ne pas les recréer, compléter à la main) :" >&2
    printf '  %s\n' "${created[@]}" >&2
  else
    echo "Aucune issue n'a été créée." >&2
  fi
}
trap report ERR

issue_number() { sed -E 's#.*/issues/([0-9]+)$#\1#' <<<"$1"; }
issue_db_id() { retry gh api "repos/$REPO/issues/$1" --jq .id; }

# --- Issue besoin ---------------------------------------------------------------------------
parent_url=$(jq -r .besoin.body "$FILE" \
  | gh issue create --repo "$REPO" --title "$(jq -r .besoin.title "$FILE")" --label besoin --body-file -)
created+=("besoin : $parent_url")
parent_number=$(issue_number "$parent_url")

# --- Stories ----------------------------------------------------------------------------------
# "<story id> <id GitHub de l'issue>" par ligne (bash 3.2 de macOS : pas de tableau associatif ;
# les id de story sont validés sans espace).
db_ids=""
db_id_of() { awk -v k="$1" '$1 == k { print $2 }' <<<"$db_ids"; }
# Pas de `retry … | grep -q` : sous pipefail, grep qui ferme le tube ferait échouer la vérification.
is_sub_issue() {
  local ids
  ids=$(retry gh api "repos/$REPO/issues/$parent_number/sub_issues" --paginate --jq '.[].id') || return 1
  grep -qx "$db_id" <<<"$ids"
}
is_blocked_by() {
  local ids
  ids=$(retry gh api "repos/$REPO/issues/$number/dependencies/blocked_by" --paginate --jq '.[].id') || return 1
  grep -qx "$blocker_id" <<<"$ids"
}

for ((i = 0; i < count; i++)); do
  story=$(jq -c ".stories[$i]" "$FILE")
  id=$(jq -r .id <<<"$story")
  body="$(jq -r .body <<<"$story")

---
Besoin d'origine : #$parent_number"

  step="création de la story $id"
  url=$(gh issue create --repo "$REPO" --title "$(jq -r .title <<<"$story")" --label user-story \
    --body-file - <<<"$body")
  created+=("$id : $url")
  number=$(issue_number "$url")

  step="lecture de l'identifiant de $id"
  db_id=$(issue_db_id "$number")
  [[ "$db_id" =~ ^[0-9]+$ ]] || false
  db_ids="$db_ids$id $db_id"$'\n'

  step="rattachement de $id au besoin (sous-issue)"
  post_or_check is_sub_issue gh api -X POST "repos/$REPO/issues/$parent_number/sub_issues" -F sub_issue_id="$db_id"

  while IFS= read -r blocker; do
    [[ -n "$blocker" ]] || continue
    step="dépendance de $id sur $blocker"
    blocker_id=$(db_id_of "$blocker")
    [[ "$blocker_id" =~ ^[0-9]+$ ]] || false
    post_or_check is_blocked_by gh api -X POST "repos/$REPO/issues/$number/dependencies/blocked_by" \
      -F issue_id="$blocker_id"
  done < <(jq -r '(.blocked_by // [])[]' <<<"$story")

  step="ajout de $id au projet"
  item_id=$(retry gh project item-add "$PROJECT_NUMBER" --owner "$PROJECT_OWNER" --url "$url" --format json --jq .id)
  step="statut « $PROJECT_STATUS » de $id"
  retry gh project item-edit --id "$item_id" --project-id "$project_id" --field-id "$status_field" \
    --single-select-option-id "$status_option" >/dev/null
done

trap - ERR
printf '%s\n' "${created[@]}" >"$MARKER"
echo "Créé dans $REPO (statut « $PROJECT_STATUS ») :"
printf '  %s\n' "${created[@]}"
