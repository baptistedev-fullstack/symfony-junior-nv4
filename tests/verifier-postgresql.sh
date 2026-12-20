#!/usr/bin/env bash
# Usage : bash tests/verifier-postgresql.sh <adresse du site>
#
# Vérifie le site réellement servi, avec sa vraie base et un vrai client HTTP : galerie, connexion, envoi d'un
# JPEG, fichier servi avec nosniff, fichier d'un album privé introuvable sans connexion, schéma de la base.
# Les tests PHPUnit couvrent le détail.
#
# Chaque contrôle est affiché. Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue.
# Un échec de curl ou de Docker est aussi un échec : le script ne peut pas réussir sans réponse.
#
# Il supprime à la fin, même après un échec, l'album, les photos et les fichiers qu'il a créés : ce sont
# les albums « controle-postgresql-... ». Les images envoyées sont dessinées par GD dans le conteneur app.
# Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors).
set -u

usage='Usage : bash tests/verifier-postgresql.sh http://localhost:8080'
site="${1:?$usage}"
site="${site%/}"

# docker compose lit le compose.yaml du projet, d'où que le script soit lancé.
cd "$(dirname "$0")/.." || exit 1

prefixe='controle-postgresql-'
marque="$prefixe$(date +%s)-$$"

dossier="$(mktemp -d)" || { echo "ÉCHEC : mktemp a échoué." >&2; exit 1; }
cookies="$dossier/cookies"

echec() {
  echo "ÉCHEC : $1" >&2
  shift
  for ligne in "$@"; do
    echo "  $ligne" >&2
  done
  exit 1
}

# « < /dev/null » : sans lui, docker compose exec lirait l'entrée du script.
sql() {
  docker compose exec -T database psql -U "${POSTGRES_USER:-app}" -d "${POSTGRES_DB:-app}" -v ON_ERROR_STOP=1 -qtA -c "$1" < /dev/null
}

# Supprime les fichiers des photos des albums du contrôle, puis les lignes.
# Le code de sortie reste celui du script, sauf si le nettoyage échoue après un succès.
nettoyer() {
  code=$?
  trap '' INT TERM HUP
  trap - EXIT
  ids="$(sql "SELECT p.id FROM photo p JOIN album a ON a.id = p.album_id WHERE a.title LIKE '$prefixe%'")" \
    && { [ -z "$ids" ] || docker compose exec -T app sh -c 'for id in "$@"; do rm -f var/storage/originals/*/"$id".* var/storage/thumbnails/*/"$id".webp || exit 1; done' sh $ids < /dev/null; } \
    && sql "DELETE FROM photo p USING album a WHERE a.id = p.album_id AND a.title LIKE '$prefixe%';
            DELETE FROM album WHERE title LIKE '$prefixe%'" \
    || { echo "ÉCHEC : nettoyage incomplet, il reste des données « $prefixe... »." >&2; [ "$code" -ne 0 ] || code=1; }
  rm -rf "$dossier"
  exit "$code"
}
trap nettoyer EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
trap 'exit 129' HUP

curl --silent --show-error --retry 10 --retry-delay 2 --retry-all-errors --max-time 10 -o /dev/null "$site/" \
  || echec "$site ne répond pas."

# Vide le compteur des envois (30 par heure), pour pouvoir relancer le script dans la même heure.
docker compose exec -T app php bin/console cache:pool:clear cache.rate_limiter > "$dossier/compteur" 2>&1 < /dev/null \
  || echec "le compteur des envois n'a pas pu être vidé." "$(cat "$dossier/compteur")"

# requete <fichier du corps> <options de curl...> -> écrit le statut dans $statut et les en-têtes dans $dossier/entetes.
# curl ne suit pas les redirections : on contrôle chaque réponse telle quelle.
requete() {
  corps="$1"
  shift
  statut="$(curl --silent --show-error --max-time 30 -D "$dossier/entetes" -o "$corps" -w '%{http_code}' "$@")" \
    || echec "curl a échoué (code $?) pour : ${!#}"
}

# Valeur d'un en-tête de la dernière réponse, sans retour chariot.
entete() {
  grep -i "^$1:" "$dossier/entetes" | head -n 1 | sed "s/^[^:]*: *//" | tr -d '\r'
}

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

verifier_sql() {
  recu="$(sql "$3")" || echec "$1" "la base n'a pas répondu"
  verifier "$1" "$2" "$recu"
}

# Formulaires sans navigateur : jeton fixe et en-tête Origin, c'est la protection CSRF sans état de Symfony.
# Avec la session du photographe (cookies).
envoyer() {
  requete "$dossier/corps" --cookie "$cookies" --cookie-jar "$cookies" --header "Origin: $site" "$@"
}

echo "== Galerie =="
requete "$dossier/corps" "$site/"
verifier "galerie" 200 "$statut"

echo "== Connexion =="
envoyer --data-urlencode _username=photographe --data-urlencode _password=photographe-dev \
  --data-urlencode _csrf_token=csrf-token "$site/connexion"
verifier "connexion" 302 "$statut"
verifier "page suivante" "$site/" "$(entete location)"

echo "== Album privé =="
envoyer --data-urlencode "album[title]=$marque" --data-urlencode 'album[visibility]=private' \
  --data-urlencode 'album[_token]=csrf-token' "$site/gestion/albums/nouveau"
verifier "création de l'album" 303 "$statut"
verifier "page suivante" "/gestion/albums/$marque/photos" "$(entete location)"

echo "== Envoi d'un JPEG =="
docker compose exec -T app php -r '$i = imagecreatetruecolor(64, 48); imagefilledrectangle($i, 0, 0, 31, 47, 0x3366CC); imagejpeg($i);' \
  > "$dossier/photo.jpg" < /dev/null || echec "GD n'a pas pu dessiner l'image."
envoyer --form "photo_upload[photos][]=@$dossier/photo.jpg;type=image/jpeg" --form-string 'photo_upload[_token]=csrf-token' \
  "$site/gestion/albums/$marque/photos"
verifier "envoi" 303 "$statut"
verifier "page suivante" "/albums/$marque" "$(entete location)"
verifier_sql "photos dans l'album" 1 "SELECT count(*) FROM photo p JOIN album a ON a.id = p.album_id WHERE a.title = '$marque'"
photo="$(sql "SELECT p.id FROM photo p JOIN album a ON a.id = p.album_id WHERE a.title = '$marque'")" \
  || echec "la base n'a pas répondu."

echo "== Fichier servi =="
envoyer "$site/fichiers/$photo/original"
verifier "original, connecté" 200 "$statut"
verifier "type de l'original" image/jpeg "$(entete content-type)"
verifier "X-Content-Type-Options" nosniff "$(entete x-content-type-options)"
verifier "taille de l'image servie" "64 48" "$(docker compose exec -T app php -r 'echo implode(" ", array_slice(getimagesizefromstring(stream_get_contents(STDIN)), 0, 2));' < "$dossier/corps")"
envoyer "$site/fichiers/$photo/small"
verifier "miniature, connecté" 200 "$statut"
verifier "type de la miniature" image/webp "$(entete content-type)"

echo "== Album privé, sans connexion =="
requete "$dossier/corps" "$site/fichiers/$photo/original"
verifier "original, sans connexion" 404 "$statut"
requete "$dossier/corps" "$site/photos/$photo"
verifier "page de la photo, sans connexion" 404 "$statut"
requete "$dossier/corps" "$site/albums/$marque"
verifier "album, sans connexion" 404 "$statut"

echo "== Schéma de la base =="
docker compose exec -T app php bin/console doctrine:schema:validate > "$dossier/schema" 2>&1 < /dev/null \
  || echec "doctrine:schema:validate a échoué." "$(cat "$dossier/schema")"
echo "OK : le mapping et le schéma de PostgreSQL s'accordent"

echo "OK : tous les contrôles du site passent."
