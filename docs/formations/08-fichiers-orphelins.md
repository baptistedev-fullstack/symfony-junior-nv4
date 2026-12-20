# 8. Les fichiers orphelins

## Ce que c'est

Une photo existe à deux endroits : **une ligne** dans la table `photo`, et **des fichiers** sur le disque (l'original et deux miniatures). Un **fichier orphelin** est un fichier du stockage qui n'a plus de ligne. Personne ne peut le voir, mais il occupe de la place pour toujours.

La base et le disque ne sont pas dans la même transaction : une panne peut s'arrêter entre les deux, et les laisser en désaccord.

## Pourquoi ça existe

Un envoi fait deux choses, l'une après l'autre : écrire les fichiers, puis enregistrer la ligne. Trois accidents laissent des fichiers sans ligne :

| Accident | Ce qui reste |
|---|---|
| Le `flush()` échoue après l'écriture des fichiers (la base est tombée, ou la même photo arrive deux fois en même temps) | Les trois fichiers |
| Le processus est tué entre l'écriture et le `flush()` : coupure, `kill`, mémoire épuisée | Les fichiers, ou un fichier temporaire `.tmp-…` |
| On supprime une photo, et un fichier ne peut pas être supprimé : droits, disque en lecture seule | Le fichier bloqué |

Le projet ne cherche pas à rendre ces accidents impossibles : il ne le pourrait pas. Il les **rend sans danger**, puis les **nettoie**.

## Où le voir dans ce projet

- [src/Photo/PhotoImporter.php](../../src/Photo/PhotoImporter.php) : le `try` autour de l'écriture et du `flush()`.
- [src/Controller/AdminAlbumController.php](../../src/Controller/AdminAlbumController.php) : `deletePhoto()` supprime la ligne **avant** les fichiers.
- [src/Photo/OrphanFinder.php](../../src/Photo/OrphanFinder.php) : cherche les fichiers sans ligne.
- [src/Command/CleanupStorageCommand.php](../../src/Command/CleanupStorageCommand.php) : le délai de grâce, `--dry-run` et le compte rendu.
- [src/Photo/PhotoStorage.php](../../src/Photo/PhotoStorage.php) : `files()` parcourt le stockage, `delete()` supprime une photo.
- [tests/Photo/OrphanFinderTest.php](../../tests/Photo/OrphanFinderTest.php) et [tests/Command/CleanupStorageCommandTest.php](../../tests/Command/CleanupStorageCommandTest.php).
- [tests/verifier-fichiers.sh](../../tests/verifier-fichiers.sh) : la partie 4, un orphelin sur le vrai serveur.

## Comment lire ce code

### D'abord, ne pas en fabriquer

Dans `PhotoImporter::import()`, tout ce qui est écrit est retiré si la suite échoue :

```php
} catch (\Throwable $exception) {
    try {
        $this->storage->delete($photo);
    } catch (\RuntimeException) {
    }

    throw $exception;
}
```

Si l'écriture ou le `flush()` échoue, les fichiers déjà écrits sont supprimés, puis l'erreur d'origine est relancée. Le `catch` interne est volontaire : si la suppression échoue **aussi**, c'est l'erreur du `flush()` qu'on veut voir, pas celle du nettoyage. Le nettoyage de la nuit retirera ce qui reste. `testFailedFlushRemovesTheWrittenFiles()` et `testFailedCleanupDoesNotHideTheFlushError()` couvrent les deux cas.

### Supprimer : la ligne d'abord, les fichiers ensuite

```php
$entityManager->remove($photo);
$entityManager->flush();

try {
    $storage->delete($photo);
} catch (\RuntimeException $exception) {
    $logger->warning('Fichier de la photo supprimée {photo} resté sur le disque : {error}', …);
}
```

L'ordre compte. Deux erreurs possibles :

| Ordre | Si la seconde étape échoue | Gravité |
|---|---|---|
| Ligne d'abord, fichiers ensuite | Un fichier sans ligne : **un orphelin**, que personne ne voit | Bénigne : le nettoyage le retire |
| Fichiers d'abord, ligne ensuite | Une ligne sans fichier : **une image cassée** dans l'album | Visible par tout le monde |

Un orphelin se nettoie ; une image cassée se voit. Le projet choisit le premier. Et `PhotoStorage::delete()` ne s'arrête pas pour un fichier déjà absent, mais il s'arrête au **premier fichier bloqué** : le nettoyage ramasse le reste.

### Le nettoyage de la nuit

`OrphanFinder::find()` parcourt le stockage et applique trois règles :

1. **Un fichier de photo se nomme `{uuid}.{jpg|png|webp}`**, pour l'original comme pour la miniature. S'il n'existe aucune ligne `photo` avec cet UUID, c'est un orphelin. La recherche interroge la base par paquets de 500 UUID, pas un par un.
2. **Un fichier `.tmp-…`** est un reste d'écriture interrompue : orphelin.
3. **Tout le reste est laissé en paix.** Un fichier dont le nom ne ressemble pas à `{uuid}.{extension}` n'est jamais supprimé : le nettoyage ne touche qu'à ce qu'il reconnaît. `testUnknownFilesAreLeftAlone()` le vérifie.

### Le délai de grâce d'une heure

```php
private const string GRACE_PERIOD = '-1 hour';
```

Un envoi écrit ses fichiers **avant** de créer la ligne. Si le nettoyage passait pendant un envoi, il verrait des fichiers sans ligne, et les supprimerait : l'envoi réussirait, et la photo serait cassée. Le nettoyage ne supprime donc que les fichiers modifiés **il y a plus d'une heure**. Un fichier plus récent est laissé, même s'il n'a pas de ligne. `testRecentFileIsKept()` et `testFileExactlyAtTheLimitIsKept()` le vérifient, et `verifier-fichiers.sh` le prouve sur le vrai serveur : un orphelin de deux heures est supprimé, un orphelin tout neuf reste.

### `--dry-run` : voir avant de supprimer

```bash
symfony console app:storage:cleanup --dry-run
```

La commande compte les fichiers qu'elle supprimerait, sans rien toucher : `2 fichiers supprimables (4096 octets).` Sans l'option : `2 fichiers supprimés (4096 octets).` Le code de sortie est 0, sauf si un fichier n'a pas pu être supprimé : la commande l'écrit, continue avec les autres, et sort avec le code 1. La CI ou un contrôle voit alors l'échec.

### Un doublon est arrêté avant l'enregistrement

Deux fichiers qui ont les **mêmes pixels** donnent le même `sha256` après ré-encodage. La table `photo` porte un index unique `photo_album_sha256` sur `(album_id, sha256)` : la même photo n'entre qu'une fois dans un album. `PhotoImporter` le vérifie **avant** d'écrire un seul fichier :

```php
if (null !== $this->photos->findOneBy(['album' => $album, 'sha256' => $sha256])) {
    throw new PhotoRejected('Cette photo est déjà dans l\'album.');
}
```

Deux fichiers identiques dans le **même** envoi sont donc gérés : le premier est enregistré, le second est refusé. L'index unique reste un filet de sécurité : pour deux envois simultanés, c'est lui qui refuse le second, au `flush()`. Doctrine **ferme alors l'EntityManager**, et il ne sert plus à rien pendant cette requête.

La commande d'import le sait : si l'`EntityManager` est fermé après un échec, elle s'arrête et dit combien de fichiers n'ont pas été traités. Dans le cas contraire, elle continue avec le suivant.

### Ce que le nettoyage ne répare pas

- **Une ligne sans original.** La commande signale la photo (`Photo … : original manquant sur le disque.`) et ne supprime **jamais** la ligne : c'est au photographe de décider. Elle n'a pas de quoi décider à sa place.
- **Une miniature manquante.** Ce n'est pas un orphelin : voir `app:thumbnails:regenerate` dans [la fiche 5](05-miniatures-et-exif.md#recréer-les-miniatures).
- **Un fichier dont le nom n'est pas reconnu**, ou plus récent qu'une heure.
- **Un fichier modifié par erreur** : le nettoyage ne lit pas le contenu.
- **Le désaccord pendant la journée.** Le nettoyage tourne chaque nuit, pas à la seconde.

Autre limite : `OrphanFinder` garde en mémoire la liste des fichiers anciens avant de les comparer à la base. Pour une galerie personnelle, c'est négligeable. Pour des millions de fichiers, il faudrait lire le stockage par morceaux.

## À essayer

1. Fabriquez un orphelin, vieux de deux heures, dans un dossier qui n'est pas celui d'une vraie photo :

   ```bash
   mkdir -p var/storage/originals/zz
   : > var/storage/originals/zz/00000000-0000-7000-8000-000000000001.jpg
   touch -t "$(date -v-2H +%Y%m%d%H%M)" var/storage/originals/zz/00000000-0000-7000-8000-000000000001.jpg
   ```

   Sous Linux, remplacez la dernière commande par `touch -d '2 hours ago' var/storage/originals/zz/00000000-0000-7000-8000-000000000001.jpg`. Dans Docker, lancez ces commandes avec `docker compose exec app sh -c '…'`.
2. Créez-en un second, tout neuf : `: > var/storage/originals/zz/00000000-0000-7000-8000-000000000002.jpg`.
3. Comptez sans supprimer :

   ```bash
   symfony console app:storage:cleanup --dry-run
   ```

   Attendu : `1 fichier supprimable (0 octet).` Le fichier récent n'est pas compté.
4. Supprimez pour de bon, puis relancez :

   ```bash
   symfony console app:storage:cleanup
   symfony console app:storage:cleanup
   ```

   La première commande répond `1 fichier supprimé (0 octet).`, la seconde `0 fichier supprimé (0 octet).`
5. Supprimez le fichier récent et le dossier : `rm -r var/storage/originals/zz`.
6. Lancez les tests du nettoyage : `symfony php bin/phpunit tests/Photo/OrphanFinderTest.php tests/Command/CleanupStorageCommandTest.php`.

## Commandes officielles utilisées

```bash
symfony console app:storage:cleanup --dry-run
symfony console debug:scheduler --env=prod
```

Documentation officielle : [les transactions de Doctrine](https://www.doctrine-project.org/projects/doctrine-orm/en/current/reference/transactions-and-concurrency.html) et [le composant Filesystem](https://symfony.com/doc/8.2/components/filesystem.html).

## À retenir

- Le disque et la base ne sont pas dans la même transaction : un désaccord est possible, il faut le prévoir.
- On supprime la **ligne d'abord** : un orphelin se nettoie, une image cassée se voit.
- Un envoi écrit ses fichiers avant sa ligne : le nettoyage attend **une heure** avant de toucher à un fichier.
- `--dry-run` montre ce qui serait supprimé. Le nettoyage ne touche qu'aux fichiers qu'il reconnaît.
- Il ne répare pas une ligne sans original : il la signale.
- En dev, le nettoyage ne se lance pas tout seul ([fiche 7](07-scheduler.md)).
