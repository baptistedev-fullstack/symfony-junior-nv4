# 5. Miniatures et EXIF

## Ce que c'est

Deux sujets liés, parce qu'ils se règlent au même endroit : le moment où l'on **décode** la photo avec GD.

- Une **miniature** est une copie réduite de la photo. Une page d'album qui afficherait vingt originaux de 8 Mo enverrait 160 Mo au navigateur.
- L'**EXIF** est un bloc de métadonnées que les appareils photo et les téléphones écrivent dans un JPEG : la marque de l'appareil, la date, **l'orientation**, parfois **la position GPS**.

**GD** est l'extension de PHP qui lit et écrit des images. Elle remplace ici un bundle tout fait comme LiipImagineBundle, qui est hors du sujet de ce niveau.

## Pourquoi ça existe

**La rotation.** Un téléphone enregistre toujours les pixels dans le sens du capteur, puis note dans l'EXIF : « tourner d'un quart de tour pour afficher droit ». Les navigateurs appliquent cette note, mais GD ne la lit pas. Si le projet ré-encodait la photo sans rien faire, l'EXIF disparaîtrait avec sa note, et la photo apparaîtrait couchée.

**La confidentialité.** Une photo de téléphone contient souvent la position GPS de l'endroit où elle a été prise. La publier telle quelle, c'est publier l'adresse du photographe.

Le même geste règle les deux : on **applique la rotation aux pixels**, puis on **écrit un nouveau fichier** qui ne contient aucune métadonnée. C'est aussi le ré-encodage de [la fiche 2](02-ne-pas-croire-le-fichier.md).

## Où le voir dans ce projet

- [src/Photo/ImageProcessor.php](../../src/Photo/ImageProcessor.php) : `process()`, `orient()` et `thumbnail()`.
- [src/Photo/ThumbnailSize.php](../../src/Photo/ThumbnailSize.php) : les deux tailles, en énumération.
- [src/Photo/ProcessedImage.php](../../src/Photo/ProcessedImage.php) : le résultat du ré-encodage, avec ses dimensions.
- [src/Command/RegenerateThumbnailsCommand.php](../../src/Command/RegenerateThumbnailsCommand.php) : recréer les miniatures.
- [templates/gallery/_thumbnail.html.twig](../../templates/gallery/_thumbnail.html.twig) : `srcset` et `sizes`.
- [tests/fixtures/orientation-6.jpg](../../tests/fixtures/orientation-6.jpg) : le seul fichier binaire du dépôt, une photo de 40 × 20 pixels avec une orientation 6 et une position GPS.
- [tests/Photo/ImageProcessorTest.php](../../tests/Photo/ImageProcessorTest.php) : `testExifOrientationIsApplied()`, `testMetadataIsRemoved()` et `testThumbnailKeepsRatioAndNeverEnlarges()`.

## Comment lire ce code

### Lire l'orientation, puis la rendre aux pixels

```php
$exif = $this->quietly(static fn (): array|false => exif_read_data($path));
$orientation = \is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
```

`exif_read_data()` lit les métadonnées. L'orientation est un nombre de 1 à 8 : 1 veut dire « rien à faire », 6 « un quart de tour vers la droite », 3 « un demi-tour ». Les valeurs 2, 4, 5 et 7 ajoutent un **miroir**, car un appareil peut aussi retourner l'image. `orient()` les traite toutes avec `imagerotate()` et `imageflip()`.

Un EXIF illisible n'est pas un refus : la photo est gardée telle quelle, sans rotation. Seuls les JPEG ont une orientation, `process()` ne la lit que pour eux.

Le test `testExifOrientationIsApplied()` utilise une photo de 40 × 20 pixels, rouge à gauche et bleue à droite, avec l'orientation 6. Après traitement, l'image mesure 20 × 40 : la moitié rouge est en haut, la bleue en bas. Les dimensions enregistrées dans la table `photo` sont celles de l'image **déjà tournée**.

### Les métadonnées disparaissent d'elles-mêmes

Il n'y a **aucune ligne de code qui supprime l'EXIF**. Le fichier est réécrit par `imagejpeg()` à partir des pixels : GD n'a rien d'autre à écrire. `testMetadataIsRemoved()` le prouve : la photo d'entrée a bien une latitude GPS, le fichier produit n'a ni orientation, ni GPS, ni même le mot `Exif`.

C'est une défense plus solide qu'une liste de métadonnées à retirer : on n'oublie rien, puisqu'on ne copie rien.

### Deux tailles, en énumération

```php
enum ThumbnailSize: string
{
    case Small = 'small';
    case Large = 'large';
    // maxSide() : 400 ou 1 600 pixels
}
```

Une énumération évite les fautes de frappe (`'smal'`) et regroupe tout ce qui dépend de la taille. La valeur de chaque cas sert dans le chemin du fichier (`thumbnails/small/…`) et dans l'adresse (`/fichiers/{id}/small`). La route n'accepte que `original|small|large`, et le contrôleur appelle `ThumbnailSize::from($size)`.

`fit()` calcule les dimensions : le plus grand côté est réduit à `maxSide()`, le rapport est gardé, et **l'image n'est jamais agrandie** :

```php
$scale = min(1, $this->maxSide() / max($width, $height));
```

Une photo de 300 × 200 garde 300 × 200 dans les deux tailles. Un agrandissement ne ferait que flouter.

### Toujours du WebP

```php
return $this->encode($image, ImageFormat::Webp);
```

Les miniatures sont des WebP, quel que soit le format de l'original : à qualité égale, le fichier est plus léger. `imagealphablending($thumbnail, false)` garde la transparence d'un PNG ou d'un WebP. Et l'encodeur WebP refuse les images en palette : `encode()` appelle d'abord `imagepalettetotruecolor()`.

### Le navigateur choisit la bonne taille

```twig
<img src="…/small" srcset="…/small 400w, …/large 1600w" sizes="(max-width: 30rem) 100vw, 16rem" …>
```

`srcset` liste les fichiers disponibles avec leur largeur réelle, et `sizes` dit quelle place l'image occupera. Le navigateur choisit seul : la petite miniature sur un écran ordinaire, la grande sur un écran dense. `Photo::thumbnailWidth()` donne la largeur **réelle** de chaque miniature, qui peut être plus petite que 400 ou 1 600 pour une petite photo.

### Quand les miniatures sont-elles créées ?

**Pendant l'envoi**, dans la même requête, par `PhotoImporter::import()`. Pour une photo, c'est rapide. Pour dix grosses photos, l'envoi prend **quelques secondes** : le photographe attend la fin avant de voir l'album. Le projet l'assume, car il n'y a qu'un photographe et l'attente est visible. Créer les miniatures en arrière-plan est hors du sujet de ce niveau.

### Recréer les miniatures

Si l'on change une taille dans `ThumbnailSize`, ou si un fichier de miniature a disparu, les originaux suffisent :

```bash
symfony console app:thumbnails:regenerate
symfony console app:thumbnails:regenerate --size=small --album=bord-de-mer
```

`--size` est répétable et prend les valeurs de l'énumération. `--album` limite aux photos d'un album. La commande traite les photos par lots de 50 et vide l'EntityManager entre deux lots : la mémoire reste stable sur une grande galerie. Une photo dont l'original manque est signalée, et les autres continuent.

### Le prix du ré-encodage

Le ré-encodage d'un JPEG ou d'un WebP **fait perdre un peu de qualité** : ces formats compressent en jetant des détails, et le fichier gardé est compressé une seconde fois. Le projet l'accepte, avec des réglages doux (`JPEG_QUALITY = 85`, `WEBP_QUALITY = 82`). Le PNG, lui, est sans perte : seul son poids dépend du niveau de compression. Si vous voulez garder l'original octet pour octet, ce projet n'est pas fait pour vous : c'est le prix de la sécurité de [la fiche 2](02-ne-pas-croire-le-fichier.md).

## À essayer

1. Regardez ce que contient la photo de test : une orientation 6 et une latitude GPS.

   ```bash
   php -r 'var_dump(array_intersect_key(exif_read_data($argv[1]), array_flip(["Orientation", "GPSLatitude"])));' tests/fixtures/orientation-6.jpg
   ```

2. Lancez les trois tests de cette fiche :

   ```bash
   symfony php bin/phpunit tests/Photo/ImageProcessorTest.php --filter 'Orientation|Metadata|Thumbnail'
   ```

3. Supprimez une miniature et recréez-la. Les fixtures ([README](../../README.md#les-données-de-démonstration)) doivent être chargées.

   ```bash
   find var/storage/thumbnails/small -name '*.webp' | head -1 | xargs rm
   symfony console app:thumbnails:regenerate --size=small
   find var/storage/thumbnails/small -name '*.webp' | wc -l
   ```

   Le dernier nombre redevient celui des photos. Dans Docker, préfixez chaque commande par `docker compose exec app`.
4. Demandez une taille inconnue : `symfony console app:thumbnails:regenerate --size=huge` répond `The value "huge" is not valid for the "size" option. Supported values are "small", "large".` et ne traite rien.

## Commandes officielles utilisées

```bash
php -m | grep -E 'gd|exif'
php -r 'print_r(gd_info());'
```

Documentation officielle : [GD](https://www.php.net/manual/fr/book.image.php), [`exif_read_data()`](https://www.php.net/manual/fr/function.exif-read-data.php) et [les images adaptatives (`srcset`)](https://developer.mozilla.org/fr/docs/Web/HTML/Guides/Responsive_images).

## À retenir

- Un téléphone note la rotation dans l'EXIF : GD l'ignore, il faut l'appliquer aux pixels.
- Ré-encoder supprime l'EXIF et la position GPS sans une ligne de code pour cela : on ne copie rien.
- Une miniature garde le rapport de l'image et n'est jamais agrandie.
- Une énumération porte les tailles : le chemin, l'adresse et le calcul viennent de la même source.
- Le ré-encodage coûte un peu de qualité, et la création des miniatures pendant l'envoi coûte quelques secondes.
