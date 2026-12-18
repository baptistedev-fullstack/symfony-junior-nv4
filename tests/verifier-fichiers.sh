#!/usr/bin/env bash
# Usage : bash tests/verifier-fichiers.sh <adresse du site>
#
# Prouve, sur le vrai serveur et avec le vrai PHP de l'image, qu'un fichier qui ment ne laisse rien de dangereux :
#   1. un script PHP nommé .jpg : 422, aucune ligne en base, aucun fichier ajouté dans le volume ;
#   2. un JPEG suivi de code PHP : accepté, et « <?php » ne se trouve nulle part dans le volume ;
#   3. un envoi de 70 Mo : le message de taille, ni erreur 500 ni erreur CSRF ; 60 Mo en 6 fichiers passent
#      la limite de PHP, et chaque fichier est contrôlé seul ;
#   4. un fichier orphelin vieux de deux heures : app:storage:cleanup le supprime, et garde un fichier récent.
#
# Le premier écart arrête le script (code 1) avec la valeur attendue et la valeur reçue.
# Il supprime à la fin, même après un échec, l'album « controle-fichiers-... », ses photos et ses fichiers,
# ainsi que les deux fichiers orphelins qu'il a créés.
# Compatible bash 3.2 (macOS) et Ubuntu 24.04. Demande curl 7.71 ou plus (--retry-all-errors).
set -u

usage='Usage : bash tests/verifier-fichiers.sh http://localhost:8080'
site="${1:?$usage}"
site="${site%/}"

cd "$(dirname "$0")/.." || exit 1

prefixe='controle-fichiers-'
marque="$prefixe$(date +%s)-$$"

# Des noms de photo valides ({uuid}.jpg), sans ligne en base : app:storage:cleanup ne touche qu'à ceux-là.
# Le dossier zz n'est jamais celui d'une vraie photo : il est rangé sous les deux derniers caractères, hexadécimaux.
aleatoire() {
  od -An -N6 -tx1 /dev/urandom | tr -d ' \n'
}
orphelin_vieux="var/storage/originals/zz/00000000-0000-7000-8000-$(aleatoire).jpg"
orphelin_recent="var/storage/originals/zz/00000000-0000-7000-8000-$(aleatoire).jpg"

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

sql() {
  docker compose exec -T database psql -U "${POSTGRES_USER:-app}" -d "${POSTGRES_DB:-app}" -v ON_ERROR_STOP=1 -qtA -c "$1" < /dev/null
}

# Lance une commande shell dans le conteneur app, dans /app.
app() {
  docker compose exec -T app sh -c "$1" < /dev/null
}

nettoyer() {
  code=$?
  trap '' INT TERM HUP
  trap - EXIT
  ids="$(sql "SELECT p.id FROM photo p JOIN album a ON a.id = p.album_id WHERE a.title LIKE '$prefixe%'")" \
    && { [ -z "$ids" ] || docker compose exec -T app sh -c 'for id in "$@"; do rm -f var/storage/originals/*/"$id".* var/storage/thumbnails/*/"$id".webp || exit 1; done' sh $ids < /dev/null; } \
    && app "rm -f $orphelin_vieux $orphelin_recent && { [ ! -d var/storage/originals/zz ] || rmdir var/storage/originals/zz; }" \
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

docker compose exec -T app php bin/console cache:pool:clear cache.rate_limiter > "$dossier/compteur" 2>&1 < /dev/null \
  || echec "le compteur des envois n'a pas pu être vidé." "$(cat "$dossier/compteur")"

requete() {
  corps="$1"
  shift
  statut="$(curl --silent --show-error --max-time 120 -D "$dossier/entetes" -o "$corps" -w '%{http_code}' "$@")" \
    || echec "curl a échoué (code $?) pour : ${!#}"
}

entete() {
  grep -i "^$1:" "$dossier/entetes" | head -n 1 | sed "s/^[^:]*: *//" | tr -d '\r'
}

verifier() {
  [ "$3" = "$2" ] || echec "$1" "attendu : $2" "reçu    : $3"
  echo "OK : $1 -> $2"
}

envoyer() {
  requete "$dossier/corps" --cookie "$cookies" --cookie-jar "$cookies" --header "Origin: $site" "$@"
}

# envoyer_photos <fichier>... : un seul envoi du formulaire, avec ces fichiers.
envoyer_photos() {
  champs=()
  for fichier in "$@"; do
    champs+=(--form "photo_upload[photos][]=@$fichier;type=image/jpeg")
  done
  envoyer "${champs[@]}" --form-string 'photo_upload[_token]=csrf-token' "$site/gestion/albums/$marque/photos"
}

photos_en_base() {
  sql "SELECT count(*) FROM photo p JOIN album a ON a.id = p.album_id WHERE a.title = '$marque'" \
    || echec "la base n'a pas répondu."
}

fichiers_du_volume() {
  app 'find var/storage -type f | wc -l | tr -d " "' || echec "le volume n'a pas pu être lu."
}

# La page contient-elle ce texte ? Les apostrophes sont écrites &#039; par Twig.
page_contient() {
  sed "s/&#039;/'/g" "$dossier/corps" | grep -qF -e "$1"
}

envoyer --data-urlencode _username=photographe --data-urlencode _password=photographe-dev \
  --data-urlencode _csrf_token=csrf-token "$site/connexion"
verifier "connexion" 302 "$statut"
envoyer --data-urlencode "album[title]=$marque" --data-urlencode 'album[visibility]=public' \
  --data-urlencode 'album[_token]=csrf-token' "$site/gestion/albums/nouveau"
verifier "création de l'album" 303 "$statut"

echo "== 1. Un script PHP nommé .jpg =="
printf '%s\n' "<?php echo 'pwned';" > "$dossier/photo.jpg"
avant="$(fichiers_du_volume)"
envoyer_photos "$dossier/photo.jpg"
verifier "envoi" 422 "$statut"
page_contient "Fichier 1 : Ce fichier n'est pas une image JPEG, PNG ou WebP." \
  || echec "message de refus" "attendu : Fichier 1 : Ce fichier n'est pas une image JPEG, PNG ou WebP." "reçu    : autre chose"
echo "OK : message de refus affiché"
verifier "photos en base" 0 "$(photos_en_base)"
verifier "fichiers dans le volume" "$avant" "$(fichiers_du_volume)"

echo "== 2. Un JPEG suivi de code PHP =="
docker compose exec -T app php -r '$i = imagecreatetruecolor(64, 48); imagefilledrectangle($i, 0, 0, 31, 47, 0xCC6633); imagejpeg($i); echo "<?php echo \"pwned\"; __halt_compiler();";' \
  > "$dossier/polyglotte.jpg" < /dev/null || echec "GD n'a pas pu dessiner l'image."
grep -qF '<?php' "$dossier/polyglotte.jpg" || echec "le fichier envoyé ne contient pas de code PHP : le contrôle ne prouverait rien."
envoyer_photos "$dossier/polyglotte.jpg"
verifier "envoi" 303 "$statut"
verifier "photos en base" 1 "$(photos_en_base)"
verifier "fichiers ajoutés (original et deux miniatures)" "$((avant + 3))" "$(fichiers_du_volume)"
# grep sort en 1 s'il ne trouve rien, en 2 s'il n'a pas pu lire : seul 1 est un succès.
app "grep -rlF '<?php' var/storage" > "$dossier/trouves"
code_grep=$?
[ "$code_grep" -ne 2 ] || echec "grep n'a pas pu lire le volume."
verifier "fichiers du volume qui contiennent <?php" 0 "$(grep -c . "$dossier/trouves")"

echo "== 3. Un envoi de 70 Mo =="
head -c 73400320 /dev/zero > "$dossier/enorme.jpg"
envoyer_photos "$dossier/enorme.jpg"
verifier "envoi" 422 "$statut"
page_contient "L'envoi dépasse la taille permise par le serveur" \
  || echec "message de taille" "attendu : L'envoi dépasse la taille permise par le serveur (...)" "reçu    : autre chose"
echo "OK : message de taille affiché"
page_contient "Le formulaire a expiré" && echec "erreur CSRF" "attendu : aucune" "reçu    : Le formulaire a expiré"
echo "OK : aucune erreur CSRF"
verifier "photos en base" 1 "$(photos_en_base)"
# 6 fichiers de 10 Mo (10 000 000 octets, la limite de File) : sous post_max_size, chacun est contrôlé seul.
for numero in 1 2 3 4 5 6; do
  head -c 10000000 /dev/zero > "$dossier/lourd-$numero.jpg"
done
envoyer_photos "$dossier"/lourd-?.jpg
verifier "envoi de 60 Mo en 6 fichiers" 422 "$statut"
page_contient "L'envoi dépasse la taille permise par le serveur" \
  && echec "60 Mo en 6 fichiers" "attendu : sous la limite de PHP (post_max_size)" "reçu    : le message de taille"
page_contient "Fichier 6 : Ce fichier n'est pas une image JPEG, PNG ou WebP." \
  || echec "60 Mo en 6 fichiers" "attendu : un refus pour chaque fichier, jusqu'au 6e" "reçu    : autre chose"
echo "OK : 60 Mo en 6 fichiers passent la limite de PHP, et chaque fichier est refusé seul"

echo "== 4. Un fichier orphelin =="
app "mkdir -p var/storage/originals/zz && : > $orphelin_vieux && touch -d '2 hours ago' $orphelin_vieux && : > $orphelin_recent" \
  || echec "les fichiers orphelins n'ont pas pu être créés."
docker compose exec -T app php bin/console app:storage:cleanup > "$dossier/nettoyage" 2>&1 < /dev/null \
  || echec "app:storage:cleanup a échoué." "$(cat "$dossier/nettoyage")"
echo "OK : $(head -n 1 "$dossier/nettoyage" | tr -d '\r')"
if app "test -e $orphelin_vieux"; then recu=présent; else recu=absent; fi
verifier "orphelin de deux heures" absent "$recu"
if app "test -e $orphelin_recent"; then recu=présent; else recu=absent; fi
verifier "orphelin récent (délai de grâce d'une heure)" présent "$recu"
verifier "photos en base" 1 "$(photos_en_base)"

echo "OK : aucun fichier dangereux n'est gardé."
