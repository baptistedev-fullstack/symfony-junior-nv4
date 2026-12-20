# 2. Ne pas croire le fichier

## Ce que c'est

Un fichier envoyé arrive avec trois informations qui viennent **du visiteur**, pas du serveur :

| Information | Exemple | Qui l'a écrite |
|---|---|---|
| Le nom | `vacances.jpg` | Le navigateur, ou l'attaquant |
| Le type déclaré | `image/jpeg` | Le navigateur, ou l'attaquant |
| Le contenu | des octets | Celui qui a fabriqué le fichier |

Les deux premières se changent en une seconde. Seul le **contenu** dit ce qu'est vraiment le fichier. Même lui peut mentir, comme on le voit plus bas.

## Pourquoi ça existe

Un fichier envoyé qui reste sur le serveur est une porte d'entrée. Trois cas à connaître :

- **Un script renommé.** Un fichier PHP nommé `photo.jpg`. S'il atterrit dans un dossier que le serveur exécute, c'est lui qui prend la main sur le site.
- **Un fichier qui change de nature.** Un PNG nommé `.jpg` n'est pas dangereux, mais il montre que le nom ne prouve rien.
- **Le fichier polyglotte.** Un vrai JPEG, suivi de code PHP. Il passe tous les contrôles qui regardent le début du fichier : c'est bien une image, avec la bonne signature, et GD sait la lire. Le code PHP, lui, reste dans les octets de la fin.

Ce projet répond en trois temps :

1. **Contrôler** le type réel du fichier, jamais son nom ni son type déclaré.
2. **Refuser** ce qui n'est pas une image JPEG, PNG ou WebP, avec un message clair. Jamais de page d'erreur 500.
3. **Ré-encoder** ce qui est accepté : le fichier gardé est une **nouvelle image**, dessinée par GD à partir des pixels. Le fichier reçu n'est jamais copié.

## Où le voir dans ce projet

- [src/Photo/PhotoImporter.php](../../src/Photo/PhotoImporter.php) : `check()` contrôle le fichier, puis `import()` garde le résultat du ré-encodage.
- [src/Photo/ImageProcessor.php](../../src/Photo/ImageProcessor.php) : `detect()` lit le type dans les octets, `process()` ré-encode.
- [src/Photo/ImageFormat.php](../../src/Photo/ImageFormat.php) : l'extension du fichier gardé vient du type détecté.
- [src/Photo/PhotoRejected.php](../../src/Photo/PhotoRejected.php) : l'exception d'un fichier refusé, avec un message prêt à afficher.
- [tests/Photo/PhotoImporterTest.php](../../tests/Photo/PhotoImporterTest.php) : `testLyingFilesAreRejected()` et `testOriginalNameIsKeptNowhere()`.
- [tests/Photo/ImageProcessorTest.php](../../tests/Photo/ImageProcessorTest.php) : le polyglotte perd son code.
- [tests/verifier-fichiers.sh](../../tests/verifier-fichiers.sh) : les mêmes cas sur le vrai serveur, avec le vrai PHP de l'image Docker.

## Comment lire ce code

### Le type vient des octets

Symfony lit le type réel d'un fichier avec l'extension `fileinfo` de PHP, qui reconnaît un format à ses premiers octets. Le projet la déclare dans [composer.json](../../composer.json) : `"ext-fileinfo": "*"`. Un script PHP renommé en `.jpg` est reconnu comme `text/x-php`, et refusé.

`ImageProcessor::detect()` refait le contrôle avec une autre fonction, `getimagesize()`, qui lit l'en-tête de l'image :

```php
return match (\is_array($info) ? $info[2] : null) {
    \IMAGETYPE_JPEG => ImageFormat::Jpeg,
    \IMAGETYPE_PNG => ImageFormat::Png,
    \IMAGETYPE_WEBP => ImageFormat::Webp,
    default => throw new PhotoRejected(self::UNREADABLE),
};
```

Deux contrôles valent mieux qu'un : le second protège aussi la commande de [la fiche 6](06-commandes-console.md), qui appelle `PhotoImporter` sans passer par le formulaire.

### Un fichier vide ou tronqué est refusé

Les messages sont dans `PhotoImporter` :

| Message | Quand |
|---|---|
| Ce fichier n'est pas une image JPEG, PNG ou WebP. | Le type réel n'est pas dans la liste, ou l'extension ne convient pas |
| Ce fichier dépasse 10 Mo. | Plus de 10 000 000 octets |
| Ce fichier est vide ou abîmé. | Fichier vide, illisible ou tronqué |
| Cette image est trop grande : 40 millions de pixels au plus. | Voir [la fiche 3](03-contraintes-file-et-image.md#maxpixels--refuser-avant-de-décoder) |
| Cette photo est déjà dans l'album. | Même contenu, voir [la fiche 8](08-fichiers-orphelins.md#un-doublon-est-arrêté-avant-lenregistrement) |

Une règle de style : **un seul message** par fichier. `Sequentially` s'arrête à la première règle qui échoue, et le visiteur n'a pas trois phrases à lire pour un même problème.

### Pourquoi ré-encoder

Reprenons le polyglotte : un JPEG valide, suivi de `<?php … __halt_compiler();`. Il passe `File` et `Image`. Si le projet copiait le fichier reçu, le code PHP serait gardé sur le disque.

`ImageProcessor::process()` fait autre chose : il **décode** l'image, c'est-à-dire qu'il en tire une grille de pixels en mémoire, puis il **écrit un nouveau fichier** à partir de cette grille.

```php
$image = $this->decode($path, $format);
// …
return new ProcessedImage($this->encode($image, $format), $format, imagesx($image), imagesy($image));
```

Le fichier produit ne contient que des pixels. Le code de la fin du fichier n'a nulle part où se loger, et les métadonnées (EXIF, position GPS, profil de couleur) disparaissent aussi : [la fiche 5](05-miniatures-et-exif.md) y revient.

`testPolyglotLosesItsCode()` le prouve. Le script `verifier-fichiers.sh` le prouve sur le vrai serveur : après l'envoi d'un polyglotte, `grep -rlF '<?php' var/storage` ne trouve rien.

### Ce que GD accepte, et refuse

GD ne dit pas toujours non quand un fichier est abîmé. Le projet a fixé ses règles, et chacune a un test :

| Fichier | Résultat | Pourquoi |
|---|---|---|
| JPEG tronqué | Refusé | GD le compléterait en gris, sans rien dire. `decodeJpeg()` règle `gd.jpeg_ignore_warning` à `0` pour que GD signale « Premature end of JPEG file » |
| PNG ou WebP tronqué | Refusé | Le décodage échoue |
| JPEG avec des octets en trop entre deux segments | **Accepté** | La photo est entière. Certains appareils en écrivent |
| PNG avec un profil de couleur ICC abîmé | **Accepté** | Les pixels sont entiers. Le profil disparaît au ré-encodage |

Un dernier détail, que seul le contrôle sur le vrai serveur a montré : la bibliothèque GD de votre machine et celle de l'image Docker ne réagissent pas toujours pareil. Un JPEG à la fois tronqué **et** avec des octets en trop est accepté dans Docker, et refusé sur la machine. Le GD de l'image Docker abandonne au premier défaut signalé : `decodeJpeg()` relit alors l'image en ignorant les défauts. C'est pourquoi ce JPEG tronqué avec des octets en trop passe dans Docker. Le cas ne change pas la sécurité : l'image est dans les deux cas ré-encodée.

### Le nom d'origine n'existe plus après l'envoi

`PhotoImporter::import()` reçoit un `\SplFileInfo`, qui connaît le chemin du fichier temporaire. L'entité [Photo](../../src/Entity/Photo.php) n'a **aucune colonne pour le nom**. Le fichier gardé s'appelle `{uuid}.{extension}`, où l'extension vient de `ImageFormat::extension()`, donc du type détecté. `testOriginalNameIsKeptNowhere()` cherche le nom envoyé dans la base, dans les noms des fichiers gardés et dans leur contenu, et ne le trouve nulle part. Le code n'écrit pas non plus ce nom dans les journaux.

Une exception, assumée : la commande `app:photos:import` affiche le nom du fichier. C'est le photographe qui vient de le taper dans sa propre console. La commande le protège tout de même avec `OutputFormatter::escape()`, pour qu'un nom comme `<error>` ne soit pas lu comme une balise de mise en forme.

## À essayer

Préparez trois fichiers dans un dossier jetable :

```bash
dossier=$(mktemp -d)
php -r '$i = imagecreatetruecolor(300, 200); imagejpeg($i, $argv[1] . "/bon.jpg"); imagepng($i, $argv[1] . "/png-nomme-jpg.jpg");' "$dossier"
printf '<?php echo "pwned";\n' > "$dossier/script.jpg"
```

1. Importez les trois dans un album, avec la commande du projet :

   ```bash
   symfony console app:photos:import essai --create "$dossier/bon.jpg" "$dossier/png-nomme-jpg.jpg" "$dossier/script.jpg"
   ```

   Résultat : `[OK] 1/3 : bon.jpg`, puis deux lignes `[REFUSÉ]` du type `[REFUSÉ] 2/3 : Ce fichier n'est pas une image JPEG, PNG ou WebP. (png-nomme-jpg.jpg)` Le code de sortie est 1, et le bon fichier est gardé.
2. Relancez la commande avec le seul fichier `bon.jpg` : « Cette photo est déjà dans l'album. »
3. Cherchez du code dans le stockage :

   ```bash
   grep -rlF '<?php' var/storage; echo "code $?"
   ```

   `grep` s'arrête sur le code 1 : rien n'a été trouvé.
4. Lancez les tests de fichiers qui mentent :

   ```bash
   symfony php bin/phpunit tests/Photo/PhotoImporterTest.php --filter testLyingFilesAreRejected
   ```

Pour effacer l'essai, rechargez les fixtures ([README](../../README.md#les-données-de-démonstration)) : elles vident les tables. Supprimez enfin `"$dossier"`.

## Commandes officielles utilisées

```bash
php -m | grep -E 'fileinfo|gd|exif'
php -r 'print_r(gd_info());'
```

Documentation officielle : [la contrainte `File`](https://symfony.com/doc/8.2/reference/constraints/File.html), [`getimagesize()`](https://www.php.net/manual/fr/function.getimagesize.php) et [les fonctions GD](https://www.php.net/manual/fr/book.image.php).

## À retenir

- Le nom et le type déclaré viennent du visiteur : ne les croyez jamais.
- Le type se lit dans les octets du fichier. Même lui ne suffit pas : un polyglotte est une vraie image **et** autre chose.
- **Ré-encoder est la seule défense complète** : on garde les pixels, on jette tout le reste.
- Un fichier refusé reçoit un message clair, jamais une page d'erreur 500.
