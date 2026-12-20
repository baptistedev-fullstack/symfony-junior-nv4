# 4. Stocker hors de `public/`

## Ce que c'est

Le dossier `public/` est le seul que le serveur web montre au monde : tout fichier qui s'y trouve a une adresse. Ce projet **n'y met aucune photo**. Les fichiers vivent dans `var/storage`, que le serveur ne montre pas, et un contrôleur les sert un par un, après avoir vérifié qui les demande.

```text
var/storage/
├── originals/
│   └── 3f/
│       └── 01937e6a-…-…3f.jpg        l'original ré-encodé
└── thumbnails/
    ├── small/01937e6a-….webp         400 pixels au plus
    └── large/01937e6a-….webp         1 600 pixels au plus
```

## Pourquoi ça existe

Trois raisons, de la plus grave à la plus quotidienne :

1. **L'exécution.** Un fichier envoyé qui se trouve dans `public/` peut être exécuté si le serveur l'accepte comme script. Hors de `public/`, il ne peut pas l'être : l'adresse n'existe pas.
2. **L'accès.** Un album privé doit rester privé. Si `public/uploads/photo.jpg` existe, toute personne qui connaît l'adresse la lit, sans vérification. Un contrôleur, lui, pose la question à chaque fois.
3. **Le nom.** Un fichier gardé sous son nom d'origine peut écraser un autre fichier, ou contenir un chemin (`../`), ou faire fuir une information. Un nom généré ne pose aucun de ces problèmes.

## Où le voir dans ce projet

- [src/Photo/PhotoStorage.php](../../src/Photo/PhotoStorage.php) : les chemins, l'écriture atomique, la suppression.
- [src/Controller/PhotoFileController.php](../../src/Controller/PhotoFileController.php) : la route `/fichiers/{id}/{size}`, les en-têtes et le cache.
- [src/Security/AlbumVoter.php](../../src/Security/AlbumVoter.php) : qui voit quel album.
- [src/Entity/Photo.php](../../src/Entity/Photo.php) : l'identifiant UUID v7, créé par l'application.
- [config/services.yaml](../../config/services.yaml) : `app.storage_dir`, et sa valeur de test, `var/storage_test`.
- [templates/gallery/_thumbnail.html.twig](../../templates/gallery/_thumbnail.html.twig) et [templates/gallery/photo.html.twig](../../templates/gallery/photo.html.twig) : toute adresse d'image passe par `app_photo_file`.
- [tests/Controller/PhotoFileTest.php](../../tests/Controller/PhotoFileTest.php) et [tests/Photo/PhotoStorageTest.php](../../tests/Photo/PhotoStorageTest.php).

## Comment lire ce code

### Un nom qui vient du serveur : l'UUID v7

```php
$this->id = Uuid::v7();
```

La photo reçoit son identifiant **à sa création**, dans le constructeur, et non de la base. C'est nécessaire : les fichiers sont écrits **avant** l'enregistrement en base, et ils portent cet identifiant. Un UUID v7 commence par l'heure en millisecondes : deux UUID créés l'un après l'autre se suivent, et la base les range sans les disperser.

L'extension du fichier gardé vient du type détecté ([fiche 2](02-ne-pas-croire-le-fichier.md)) : `.jpg`, `.png` ou `.webp`.

### Les deux derniers caractères, pas les deux premiers

```php
return \sprintf('%s/originals/%s/%s.%s', $this->storageDir, substr($id, -2), $id, $photo->getFormat()->extension());
```

Un dossier qui contient des milliers de fichiers devient lent à lire, on les répartit donc dans des sous-dossiers. Reste à choisir selon quoi. Les premiers caractères d'un UUID v7 sont un **horodatage** : toutes les photos d'une même journée commencent pareil, et un seul dossier recevrait presque tout. Les derniers caractères sont **aléatoires** : les photos se répartissent entre les 256 dossiers possibles.

### Écrire sans jamais montrer un fichier à moitié écrit

```php
$temporary = @tempnam($dir, '.tmp-');
// …
if (false === file_put_contents($temporary, $bytes) || !chmod($temporary, 0o644) || !rename($temporary, $path)) {
```

`PhotoStorage::write()` écrit d'abord dans un **fichier temporaire du même dossier**, puis le **renomme**. Sur un même disque, un renommage est atomique : il réussit entièrement ou pas du tout. Un lecteur voit donc l'ancien fichier ou le nouveau, jamais un fichier à moitié écrit. C'est aussi ce qui permet de recréer une miniature pendant qu'on la sert.

Trois détails comptent :

- **Le même dossier.** Si `tempnam()` ne peut pas écrire dans `$dir`, il se rabat sur le dossier temporaire du système, qui peut être un autre disque : `rename()` copierait alors le fichier au lieu de le déplacer. Le code le détecte et s'arrête.
- **`chmod 0644`.** `tempnam()` crée un fichier lisible par son propriétaire seul. Or la commande d'import tourne parfois sous un autre utilisateur que le serveur web : sans ce `chmod`, le serveur ne pourrait pas lire ce qu'elle a écrit. `testWrittenFileIsReadableByOtherUsers()` le vérifie.
- **Le préfixe `.tmp-`.** Si le programme s'arrête entre l'écriture et le renommage, le fichier temporaire reste. Le nettoyage de [la fiche 8](08-fichiers-orphelins.md) le reconnaît à son préfixe.

### Le contrôleur sert, et décide

```php
#[Route('/fichiers/{id:photo}/{size}', name: 'app_photo_file', requirements: ['id' => Requirement::UUID_V7, 'size' => 'original|small|large'], methods: ['GET'])]
```

Deux protections avant même d'ouvrir le fichier :

- **`Requirement::UUID_V7`** : une adresse dont l'identifiant n'est pas un UUID v7 n'atteint jamais le contrôleur. Un `../../.env` donne un 404 (`testUnknownSizeOrIdIsNotFound()` l'essaie, encodé ou non).
- **`size`** ne peut valoir que `original`, `small` ou `large`.

Le chemin ne vient **jamais d'un morceau de l'adresse** : le contrôleur charge la photo par son UUID, puis demande son chemin à `PhotoStorage`. Rien de ce que le visiteur écrit n'entre dans un chemin.

### 404 plutôt que 403

```php
#[IsGranted(AlbumVoter::VIEW, subject: static function (array $args): Album { … }, statusCode: 404)]
```

Un visiteur qui demande la photo d'un album privé reçoit **404**, la même réponse qu'une photo qui n'existe pas. Un 403 dirait « cette photo existe, mais vous n'y avez pas droit » : c'est déjà une information. Le [voter](../../src/Security/AlbumVoter.php) est le seul endroit où la règle est écrite, et le contrôleur de galerie l'utilise aussi pour trier les albums. Pour comprendre un voter, voir [Junior Nv1, fiche 5](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/05-roles-et-voters.md).

### Les en-têtes d'un fichier envoyé par un inconnu

```php
'Content-Type' => $type,
'X-Content-Type-Options' => 'nosniff',
'Content-Security-Policy' => "default-src 'none'",
```

- **`Content-Type`** : le type vient de la base (`ImageFormat`), pas d'une devinette. Les miniatures sont toujours en `image/webp`.
- **`nosniff`** : certains navigateurs « devinent » le type d'un fichier d'après son contenu. Cet en-tête leur interdit : le navigateur garde le type annoncé.
- **`Content-Security-Policy: default-src 'none'`** : si le fichier s'ouvrait comme une page, il ne pourrait charger ni script ni style.
- **`Content-Disposition: inline`** avec `basename($path)` : le nom proposé est celui du disque, `{uuid}.jpg`, jamais le nom d'origine.

Même si un fichier dangereux avait été gardé, ces trois en-têtes l'empêcheraient d'agir. Mais ce n'est que la deuxième ligne de défense : la première est le ré-encodage.

### Cache public ou privé

```php
if ($public) {
    $response->setMaxAge(86400);
} else {
    $response->setPrivate();
    $response->headers->addCacheControlDirective('no-store');
}
```

| Album | `Cache-Control` | Pourquoi |
|---|---|---|
| Public | `max-age=86400, public` | Un navigateur ou un proxy garde la photo 24 heures. Le nom d'un fichier est unique, et seule la commande de [la fiche 5](05-miniatures-et-exif.md#recréer-les-miniatures) recrée une miniature : au pire, une ancienne version reste 24 heures dans un cache |
| Privé | `no-store, private` | Ni le navigateur ni un proxy ne gardent la photo. Elle ne reste pas sur un ordinateur partagé |

Un en-tête interne, `AbstractSessionListener::NO_AUTO_CACHE_CONTROL_HEADER`, dit à Symfony de ne pas écraser cette politique : sans lui, un photographe connecté, qui a une session, recevrait un `Cache-Control` imposé par Symfony. Enfin `isNotModified($request)` répond **304** si le navigateur redemande une photo qu'il possède déjà (`autoEtag` et `autoLastModified`) : le fichier n'est pas renvoyé.

### La grande image n'est pas paresseuse

Dans [photo.html.twig](../../templates/gallery/photo.html.twig), l'image principale n'a pas `loading="lazy"` : c'est **le contenu de la page**, le navigateur doit la charger tout de suite. Les miniatures de [_thumbnail.html.twig](../../templates/gallery/_thumbnail.html.twig) l'ont, car la plupart sont hors de l'écran à l'ouverture. Elles ont aussi `width` et `height` : le navigateur réserve la place avant d'avoir reçu l'image, et la page ne saute pas.

## À essayer

Démarrez le site ([README](../../README.md#démarrage-avec-docker)). Ouvrez l'album « Famille », qui est privé.

1. Sans être connecté, ouvrez `http://localhost:8080/albums/famille` : 404. Notez l'adresse d'une photo de l'album « Bord de mer » (clic droit sur l'image, copier l'adresse) : elle commence par `/fichiers/`, suivie d'un UUID.
2. Lisez les en-têtes d'une photo publique :

   ```bash
   curl -sI http://localhost:8080/fichiers/<uuid>/small
   ```

   Remplacez `<uuid>` par celui que vous avez copié. Cherchez `content-type: image/webp`, `x-content-type-options: nosniff`, `cache-control: max-age=86400, public` et `etag`.
3. Redemandez la photo avec l'`ETag` reçu : le serveur répond 304.

   ```bash
   curl -sI -H 'If-None-Match: <etag>' http://localhost:8080/fichiers/<uuid>/small | head -1
   ```

4. Cherchez l'original sur le disque, dans le conteneur : son dossier est formé des deux derniers caractères de l'UUID.

   ```bash
   docker compose exec app find var/storage -name '*.jpg' | head -3
   ```

5. Essayez de sortir du dossier : `curl -s -o /dev/null -w '%{http_code}\n' --path-as-is http://localhost:8080/fichiers/<uuid>/../../.env` répond 404.

## Commandes officielles utilisées

```bash
symfony console make:voter
symfony console debug:router app_photo_file
```

Documentation officielle : [`BinaryFileResponse`](https://symfony.com/doc/8.2/components/http_foundation.html#serving-files), [le cache HTTP](https://symfony.com/doc/8.2/http_cache.html) et [les voters](https://symfony.com/doc/8.2/security/voters.html).

## À retenir

- Rien d'envoyé n'est dans `public/` : un contrôleur sert chaque fichier, après avoir vérifié qui le demande.
- Le nom du fichier vient du serveur (UUID v7), et le chemin ne contient jamais un morceau de l'adresse.
- Écrire un fichier temporaire, puis le renommer : personne ne lit un fichier à moitié écrit.
- Un album privé répond 404, pas 403 : on ne dit pas qu'il existe.
- `nosniff` et une politique de sécurité stricte : le navigateur garde le type annoncé et n'exécute rien.
- Cache public pour un album public, `no-store` pour un album privé.
