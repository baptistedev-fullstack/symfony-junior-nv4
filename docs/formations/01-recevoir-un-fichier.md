# 1. Recevoir un fichier

## Ce que c'est

Quand le photographe choisit des photos et clique sur « Envoyer », le navigateur envoie un **corps multipart** : une requête `POST` qui contient les champs du formulaire et les fichiers, les uns après les autres. PHP lit ce corps **avant** que Symfony ne démarre. Il range chaque fichier dans le dossier temporaire du système et décrit ce qu'il a reçu. Symfony transforme cette description en objets `UploadedFile`.

À ce stade, un `UploadedFile` n'est qu'**un fichier envoyé par un inconnu** : on ne sait encore rien de sa vraie nature (voir [la fiche 2](02-ne-pas-croire-le-fichier.md)).

## Pourquoi ça existe

PHP protège le serveur avec des limites. Elles sont plus anciennes que votre application, et elles s'appliquent **avant** elle :

| Réglage PHP | Ce qu'il limite | Quand il est dépassé |
|---|---|---|
| `upload_max_filesize` | Un seul fichier | PHP ne garde pas ce fichier et le signale par un code d'erreur : `UPLOAD_ERR_INI_SIZE` |
| `post_max_size` | Le corps entier de la requête | PHP jette **tout** : fichiers et champs. Le formulaire arrive vide |
| `max_file_uploads` | Le nombre de fichiers par requête | PHP ignore les fichiers en trop, **sans rien dire** |

Un formulaire qui arrive vide a un effet surprenant : le jeton CSRF a disparu avec le reste. Sans précaution, le visiteur lirait « jeton invalide » alors que son seul tort est d'avoir choisi trop de photos.

## Où le voir dans ce projet

- [src/Form/PhotoUploadType.php](../../src/Form/PhotoUploadType.php) : le champ `photos`, la limite de 10 fichiers et `post_max_size_message`.
- [src/Controller/AdminAlbumController.php](../../src/Controller/AdminAlbumController.php) : `upload()` lit les `UploadedFile` et les confie à `PhotoImporter`.
- [docker/php/conf.d/uploads.ini](../../docker/php/conf.d/uploads.ini) : les limites de PHP dans l'image Docker, une par une, avec leur raison.
- [php.ini](../../php.ini) : les mêmes limites pour la Symfony CLI, qui ne lit pas `uploads.ini`.
- [tests/Controller/UploadTest.php](../../tests/Controller/UploadTest.php) : les envois valides, vides, trop nombreux et trop gros.
- [tests/verifier-fichiers.sh](../../tests/verifier-fichiers.sh) : un envoi de 70 Mo sur le vrai serveur.

## Comment lire ce code

### Les limites de PHP et celles de l'application doivent s'accorder

```ini
upload_max_filesize = 10M
post_max_size = 64M
max_file_uploads = 20
```

Chaque valeur suit une contrainte du projet :

- **`upload_max_filesize = 10M`** : `File(maxSize: '10M')` de `PhotoImporter` dit la même chose. Les deux ne comptent pas pareil : PHP lit `10M` comme 10 485 760 octets, Symfony comme 10 000 000. Un fichier de 10 200 000 octets passe PHP, puis Symfony le refuse. C'est Symfony qui parle à l'utilisateur, avec le bon message : « Ce fichier dépasse 10 Mo. »
- **`post_max_size = 64M`** : six photos de 10 Mo passent. Au-delà, le formulaire arrive vide.
- **`max_file_uploads = 20`** : le formulaire accepte 10 fichiers au plus. Si PHP était réglé sur 10, il jetterait le 11e fichier **sans rien dire**, et `Count(max: 10)` ne verrait jamais d'excès. Avec 20, PHP lit tout, et le formulaire peut répondre : « Envoyez 10 photos au plus à la fois. »

Le dossier [docker.md](../docker.md#les-limites-denvoi-de-php) donne la liste complète, avec `memory_limit` et deux réglages d'erreurs.

### Un formulaire vide n'est pas une erreur CSRF

```php
'post_max_size_message' => 'L\'envoi dépasse la taille permise par le serveur ({{ max }}). Envoyez moins de photos à la fois.',
```

Le composant Formulaire sait reconnaître ce cas : le corps est vide **et** la requête annonçait un `Content-Length` supérieur à `post_max_size`. Il ajoute alors cette erreur, que la page affiche avec un statut 422.

Dans l'image Docker, un réglage supplémentaire est nécessaire. Quand `post_max_size` est dépassé, PHP écrit un avertissement au démarrage de la requête. S'il l'affichait, il l'écrirait **avant les en-têtes** : Symfony ne pourrait plus répondre, et la page serait une erreur 500. `display_startup_errors = Off` et `log_errors = On` envoient l'avertissement dans le journal du conteneur, `docker compose logs app`. Le test PHPUnit ne pouvait pas le voir : il n'envoie pas de vrais octets à un vrai PHP. C'est le contrôle de [tests/verifier-fichiers.sh](../../tests/verifier-fichiers.sh) qui l'a trouvé.

### Un fichier refusé n'empêche pas les autres

```php
foreach ($files as $index => $file) {
    try {
        $importer->import($album, $file, \is_string($caption) ? $caption : null);
        ++$added;
    } catch (PhotoRejected $rejection) {
        $refusals[] = \sprintf('Fichier %d : %s', $index + 1, $rejection->getMessage());
    }
}
```

Le formulaire ne contrôle que **l'envoi entier** : au moins une photo, dix au plus, une légende courte. Chaque fichier est contrôlé ensuite par `PhotoImporter`. Le projet n'utilise volontairement pas la contrainte `All` sur le champ `photos` : elle refuserait l'envoi complet pour un seul mauvais fichier, et le photographe devrait tout recommencer.

La page dit « Fichier 3 : Ce fichier n'est pas une image JPEG, PNG ou WebP. » : le fichier est désigné par son **numéro**. Le nom d'origine n'est ni affiché, ni gardé en base, ni écrit dans les journaux. Il vient de l'ordinateur d'un inconnu, et il peut contenir n'importe quoi : un chemin, une balise, un nom de fichier trop long.

Si au moins un fichier est refusé, la réponse est un **422** : les fichiers acceptés sont gardés, et la page le dit.

Une autre erreur d'envoi mérite d'être signalée. Pour une erreur de PHP sur un fichier, comme un fichier reçu à moitié, `FileType` ajoute une erreur sur **tout le champ**. Un écouteur dans `PhotoUploadType` l'efface :

```php
$builder->get('photos')->addEventListener(FormEvents::POST_SUBMIT, static function (FormEvent $event): void {
```

C'est ensuite `PhotoImporter` qui refuse ce fichier seul, avec son numéro.

### Un garde-fou : 30 envois par heure

```php
#[RateLimit('photo_upload', key: 'photographe', methods: 'POST')]
```

Il n'y a qu'un compte. La limite de [config/packages/rate_limiter.yaml](../../config/packages/rate_limiter.yaml), 30 envois par heure pour tout le site, protège le disque si le mot de passe est volé. `#[RateLimit]` s'écrit directement sur l'action : c'est un attribut apparu en Symfony 8.1.

## À essayer

Démarrez le site comme l'explique [le README](../../README.md#démarrage-avec-docker), connectez-vous, puis ouvrez le formulaire d'envoi d'un album.

1. Choisissez 11 photos d'un coup. L'envoi est refusé : « Envoyez 10 photos au plus à la fois. »
2. Lisez les limites que PHP applique dans le conteneur :

   ```bash
   docker compose exec app php -r 'foreach (["upload_max_filesize", "post_max_size", "max_file_uploads", "memory_limit"] as $k) echo $k, " = ", ini_get($k), "\n";'
   ```

3. Fabriquez un faux fichier de 70 Mo, plus gros que `post_max_size`, et envoyez-le avec le formulaire :

   ```bash
   head -c 73400320 /dev/zero > /tmp/enorme.jpg
   ```

   La page répond : « L'envoi dépasse la taille permise par le serveur (64M). Envoyez moins de photos à la fois. » Et dans `docker compose logs app`, l'avertissement de PHP. Supprimez ensuite `/tmp/enorme.jpg`.
4. Lancez le test qui fait la même chose, sans navigateur :

   ```bash
   symfony php bin/phpunit tests/Controller/UploadTest.php --filter testTooLargeForPhpIsExplained
   ```

## Commandes officielles utilisées

```bash
symfony console make:form
symfony console debug:form FileType
```

Documentation officielle : [le type `FileType`](https://symfony.com/doc/8.2/reference/forms/types/file.html) et [les envois de fichiers dans PHP](https://www.php.net/manual/fr/features.file-upload.php).

## À retenir

- PHP applique ses limites avant Symfony : accordez-les aux règles de l'application.
- Un envoi trop gros arrive **vide**. Le formulaire sait le reconnaître, et le dire.
- Un fichier refusé ne doit pas faire perdre les autres : on les contrôle un par un.
- Le nom d'origine d'un fichier vient d'un inconnu : on parle de « fichier 3 », jamais de son nom.
