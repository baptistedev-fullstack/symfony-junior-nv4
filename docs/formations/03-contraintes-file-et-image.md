# 3. Les contraintes `File` et `Image`

## Ce que c'est

Le composant Validator, que vous connaissez depuis [le niveau Nv3](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/06-validation-et-csrf.md), a deux contraintes faites pour les fichiers :

| Contrainte | Elle contrôle |
|---|---|
| `File` | Le fichier existe, il est lisible, il n'est pas vide, il est assez léger, son extension et son type sont permis |
| `Image` | Tout ce que fait `File`, plus : c'est bien une image, et ses dimensions sont permises |

Les deux acceptent un `UploadedFile` (le formulaire), un `InputFile` (la commande, voir [la fiche 6](06-commandes-console.md)) ou n'importe quel `\SplFileInfo`. C'est ce qui permet à `PhotoImporter` de contrôler tous les fichiers de la même façon.

## Pourquoi ça existe

Écrire ces contrôles à la main, c'est oublier un cas. Les contraintes les connaissent déjà, et donnent un message pour chacun. Mais elles ont des détails qui surprennent : cette fiche montre les deux qui comptent ici.

## Où le voir dans ce projet

- [src/Photo/PhotoImporter.php](../../src/Photo/PhotoImporter.php) : `check()` assemble `NotBlank`, `File` et `Image` dans un `Sequentially`.
- [src/Form/PhotoUploadType.php](../../src/Form/PhotoUploadType.php) : `Count`, qui contrôle l'envoi entier.
- [tests/Photo/PhotoImporterTest.php](../../tests/Photo/PhotoImporterTest.php) : `testLyingFilesAreRejected()` et `testHugeImageIsRejectedBeforeDecoding()`.
- [tests/ImageFactory.php](../../tests/ImageFactory.php) : les images de test, dessinées par GD dans le test.

## Comment lire ce code

### Une règle après l'autre

```php
$violations = $this->validator->validate($file, new Sequentially([
    new NotBlank(message: self::UNREADABLE),
    new File(maxSize: '10M', extensions: ['jpg', 'jpeg', 'png', 'webp'], /* … messages … */),
    new Image(maxPixels: 40_000_000, /* … messages … */),
]));
```

`Sequentially` s'arrête à la première contrainte qui échoue. Sans lui, un fichier vide aurait reçu trois messages, un par contrainte. Ici le visiteur en lit un seul, et `check()` ne garde que le premier :

```php
throw new PhotoRejected((string) $violations->get(0)->getMessage());
```

Chaque contrainte reçoit ses messages en français, y compris les erreurs d'envoi de PHP (`uploadIniSizeErrorMessage`, `uploadPartialErrorMessage`…). Sans cela, le visiteur lirait l'anglais de Symfony. Les erreurs rares sont regroupées derrière « Ce fichier est vide ou abîmé. ».

### `extensions` seul, ou avec `mimeTypes` : le changement de la 8.2

Il y a deux façons de dire à `File` ce qu'il accepte :

```php
new File(extensions: ['jpg', 'jpeg', 'png', 'webp']);
new File(extensions: ['jpg', 'jpeg', 'png', 'webp'], mimeTypes: ['image/jpeg', 'image/png', 'image/webp']);
```

Faites l'essai avec un vrai PNG nommé `photo.jpg` :

| Réglage | Résultat avec un PNG nommé `.jpg` |
|---|---|
| `extensions` seul | **Refusé.** Le type réel est `image/png`, alors que l'extension `jpg` annonce `image/jpeg` : la contrainte vérifie les deux ensemble |
| `extensions` **et** `mimeTypes` | **Accepté.** Depuis la 8.2, chaque liste est contrôlée seule : le type `image/png` est dans `mimeTypes`, l'extension `jpg` est dans `extensions` |

Les deux réponses sont défendables, mais **elles ne protègent pas de la même chose**. Un script PHP nommé `.jpg` est refusé dans les deux cas (type réel `text/x-php`). La différence ne se voit que sur un vrai fichier d'un autre format accepté.

Le projet utilise `extensions` seul, pour le site comme pour la commande. Un PNG nommé `.jpg` est donc refusé : « Ce fichier n'est pas une image JPEG, PNG ou WebP. » C'est le choix le plus strict : un fichier dont le nom ment est suspect, même s'il est inoffensif. Et comme `PhotoImporter` ne garde jamais le nom, l'extension du fichier gardé vient du type détecté, jamais du nom.

Comment vérifier par vous-même : l'essai plus bas fait tourner les deux réglages sur le même fichier.

### `maxPixels` : refuser avant de décoder

Une image qui pèse moins de 0,5 Mo peut mesurer 12 000 × 12 000 pixels : un grand aplat de couleur se compresse très bien (un PNG tout noir de cette taille pèse 411 Ko). Pour la décoder, GD a besoin de **4 octets par pixel**. Cette image demanderait 576 Mo.

```php
new Image(maxPixels: 40_000_000, maxPixelsMessage: 'Cette image est trop grande : 40 millions de pixels au plus.')
```

`Image` lit **seulement l'en-tête** du fichier : la largeur et la hauteur y sont écrites. Elle refuse l'image avant que GD ne la décode. 40 millions de pixels, c'est 8 000 × 5 000 : une photo de 40 mégapixels, plus que n'importe quel téléphone courant.

Pourquoi ne pas compter sur `memory_limit` ? Parce que **la mémoire de GD n'est pas toujours comptée dans cette limite**. Sur une machine d'essai, une image de 144 millions de pixels s'est décodée avec `memory_limit=128M`. Le test `testHugeImageIsRejectedBeforeDecoding()` vérifie que le processeur n'est même pas appelé pour une image géante.

La limite de 40 millions de pixels a un coût, que [uploads.ini](../../docker/php/conf.d/uploads.ini) assume : une photo de 40 Mpx tournée par l'EXIF demande une seconde copie en mémoire, et le pic mesuré est de 318 Mo. C'est pourquoi `memory_limit` vaut `512M` dans l'image Docker (à 256M, une telle photo donnait une erreur 500).

### `Count` pour l'envoi, pas `All` pour les fichiers

```php
new Count(min: 1, max: self::MAX_FILES, minMessage: 'Choisissez au moins une photo.', maxMessage: 'Envoyez 10 photos au plus à la fois.')
```

`Count` porte sur la **liste** des fichiers. Il n'y a volontairement pas de `All(new File(…))` sur le champ : `All` ferait échouer l'envoi entier pour un seul mauvais fichier. Voir [la fiche 1](01-recevoir-un-fichier.md#un-fichier-refusé-nempêche-pas-les-autres).

## À essayer

1. Comparez les deux réglages sur un vrai PNG nommé `.jpg` :

   ```bash
   dossier=$(mktemp -d)
   php -r '$i = imagecreatetruecolor(300, 200); imagepng($i, $argv[1] . "/faux.jpg");' "$dossier"
   cat > "$dossier/essai.php" <<'PHP'
   <?php
   require $argv[2].'/vendor/autoload.php';

   use Symfony\Component\Validator\Constraints\File;
   use Symfony\Component\Validator\Validation;

   $validator = Validation::createValidator();
   $fichier = new SplFileInfo($argv[1]);
   $reglages = [
       'extensions seul' => new File(extensions: ['jpg', 'jpeg', 'png', 'webp']),
       'extensions + mimeTypes' => new File(extensions: ['jpg', 'jpeg', 'png', 'webp'], mimeTypes: ['image/jpeg', 'image/png', 'image/webp']),
   ];
   foreach ($reglages as $nom => $contrainte) {
       $violations = $validator->validate($fichier, $contrainte);
       echo $nom, ' : ', count($violations) ? $violations->get(0)->getMessage() : 'accepté', "\n";
   }
   PHP
   php "$dossier/essai.php" "$dossier/faux.jpg" "$PWD"
   ```

   Attendu : `extensions seul : The mime type of the file is invalid ("image/png"). Allowed mime types are "image/jpeg", "image/pjpeg".`, puis `extensions + mimeTypes : accepté`.
2. Dessinez une image géante et regardez son poids :

   ```bash
   php -r '$i = imagecreatetruecolor(12000, 12000); imagepng($i, $argv[1] . "/geante.png", 9);' "$dossier"
   ls -lh "$dossier/geante.png"
   symfony console app:photos:import essai --create "$dossier/geante.png"
   ```

   Le fichier pèse moins de 0,5 Mo, et la commande répond : `[REFUSÉ] 1/1 : Cette image est trop grande : 40 millions de pixels au plus. (geante.png)` Cet essai demande de la mémoire à PHP : si votre machine en manque, lancez plutôt le test `testHugeImageIsRejectedBeforeDecoding`.
3. Lancez les tests de cette fiche :

   ```bash
   symfony php bin/phpunit tests/Photo/PhotoImporterTest.php
   ```

Supprimez enfin `"$dossier"`.

## Commandes officielles utilisées

```bash
symfony console debug:config validation
php -r 'var_dump(getimagesize($argv[1]));' photo.jpg
```

Documentation officielle : [`File`](https://symfony.com/doc/8.2/reference/constraints/File.html), [`Image`](https://symfony.com/doc/8.2/reference/constraints/Image.html), [`Sequentially`](https://symfony.com/doc/8.2/reference/constraints/Sequentially.html) et [`Count`](https://symfony.com/doc/8.2/reference/constraints/Count.html).

## À retenir

- `File(extensions: …)` seul contrôle aussi le type réel. Avec `mimeTypes` en plus, la 8.2 contrôle chaque liste séparément : un PNG nommé `.jpg` passe.
- `Image(maxPixels: …)` lit l'en-tête : il refuse une image géante **avant** tout décodage.
- Ne comptez pas sur `memory_limit` pour arrêter GD.
- `Sequentially` donne un seul message par fichier. `Count` contrôle la liste, et pas `All`.
