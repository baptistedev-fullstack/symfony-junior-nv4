# 6. Les commandes de la console

## Ce que c'est

Une **commande** est un programme qu'on lance dans un terminal : `symfony console app:photos:import …`. Elle sert à ce qu'un formulaire fait mal : traiter beaucoup de fichiers, tourner la nuit, ou réparer quelque chose.

Ce projet a trois commandes, qui partagent le code du site au lieu de le refaire :

| Commande | Rôle |
|---|---|
| `app:photos:import` | Importe des photos dans un album, **par le même chemin que le site** |
| `app:thumbnails:regenerate` | Recrée les miniatures à partir des originaux, voir [la fiche 5](05-miniatures-et-exif.md#recréer-les-miniatures) |
| `app:storage:cleanup` | Supprime les fichiers sans photo, voir [la fiche 8](08-fichiers-orphelins.md) |

## Pourquoi ça existe

Envoyer 400 photos par un formulaire, dix à la fois, est pénible. Une commande reçoit les chemins de **tous** les fichiers d'un coup. Mais elle ne doit pas être une porte dérobée : un fichier qui ment doit être refusé par la commande **comme** par le site. C'est pourquoi `ImportPhotosCommand` appelle `PhotoImporter`, comme le contrôleur : il n'y a qu'une seule porte d'entrée pour les photos, et une seule série de contrôles.

## Où le voir dans ce projet

- [src/Command/ImportPhotosCommand.php](../../src/Command/ImportPhotosCommand.php) : l'argument, les options, `InputFile`.
- [src/Command/RegenerateThumbnailsCommand.php](../../src/Command/RegenerateThumbnailsCommand.php) : la liste d'enums.
- [src/Command/CleanupStorageCommand.php](../../src/Command/CleanupStorageCommand.php) : `--dry-run`, et les codes de sortie.
- [src/Photo/Visibility.php](../../src/Photo/Visibility.php) : l'énumération reçue en option.
- [tests/Command/ImportPhotosCommandTest.php](../../tests/Command/ImportPhotosCommandTest.php), [RegenerateThumbnailsCommandTest.php](../../tests/Command/RegenerateThumbnailsCommandTest.php) et [CleanupStorageCommandTest.php](../../tests/Command/CleanupStorageCommandTest.php).

## Comment lire ce code

### Une commande est une classe avec `__invoke()`

```php
#[AsCommand(name: 'app:photos:import', description: 'Importe des photos dans un album, par le même chemin que le site')]
class ImportPhotosCommand
{
    public function __invoke(SymfonyStyle $io, #[Argument(…)] string $album, …): int
```

Il n'y a plus de classe mère `Command` ni de méthodes `configure()` et `execute()`. La classe porte `#[AsCommand]`, et son constructeur reçoit ses services comme n'importe quel service. `__invoke()` reçoit :

- **`SymfonyStyle $io`** : le moyen d'afficher (`writeln()`, `error()`, `success()`, une barre de progression…).
- **Des paramètres marqués `#[Argument]` ou `#[Option]`** : Symfony les lit sur la ligne de commande, les convertit en type PHP et les passe. Plus de `$input->getArgument('album')`.

Un **argument** se donne dans l'ordre, sans nom : `essai photo.jpg`. Une **option** se donne avec des tirets : `--create`. Un `bool` devient un interrupteur, sans valeur.

Le maker écrit aujourd'hui cette forme directement. Lancez `symfony console make:command app:essai` : la classe générée a déjà un `__invoke()` avec un `#[Argument]` et un `#[Option]` d'exemple. D'anciens tutoriels montrent une classe qui étend `Command` et définit `execute()` : elle marche toujours, mais c'est l'ancienne forme. Les commandes du projet n'ont pas été générées : elles sont écrites directement dans la forme invocable, en partant de ce modèle.

### `InputFile` : un fichier contrôlé avant la commande (8.1)

```php
#[Argument(description: 'Fichiers à importer')]
InputFile ...$files,
```

`InputFile` est apparu en Symfony 8.1. Symfony reçoit un chemin, vérifie qu'il existe et le transforme en objet. C'est un `\SplFileInfo` : `PhotoImporter` l'accepte tel quel, comme un `UploadedFile`. Le validateur de [la fiche 3](03-contraintes-file-et-image.md) le contrôle de la même façon. `getMimeType()` donne le type réel : un script PHP renommé en `.jpg` répond `text/x-php`.

Si un chemin n'existe pas, Symfony s'arrête **avant** `__invoke()`, avec un message en anglais (`InvalidFileException`) :

```text
File "/…/absent.jpg" does not exist.
```

Rien n'est importé : c'est « tout ou rien ». Le projet l'assume, car `InputFile` est la nouveauté du niveau et c'est elle qui décide. Ce message n'est pas traduit : il vient du composant Console, pas du projet.

### Plusieurs fichiers : la nouveauté de la 8.2

`InputFile ...$files` est un paramètre **variadique** : il reçoit autant de fichiers que la ligne en contient. La 8.2 l'autorise, à condition qu'il soit **le dernier paramètre**. C'est pourquoi `$album`, `$create` et `$visibility` sont avant lui, même si on les tape dans un autre ordre :

```bash
symfony console app:photos:import ete --create --visibility=private photo1.jpg photo2.jpg
```

Un détail : un paramètre variadique peut recevoir des clés nommées. La commande fait `array_values($files)` pour numéroter les fichiers dans l'ordre de la ligne (`1/3`, `2/3`…).

### Une option qui est une énumération, et une liste d'énumérations (8.2)

```php
#[Option(description: 'Visibilité de l\'album créé')]
Visibility $visibility = Visibility::Public,
```

L'option `--visibility` reçoit un cas de [Visibility](../../src/Photo/Visibility.php). Une valeur inconnue est refusée par Symfony, et l'aide la liste :

```text
--visibility=VISIBILITY  Visibilité de l'album créé [possible values: public, private] [default: "public"]
```

La 8.2 sait aussi recevoir **une liste** d'énumérations. Il faut écrire le type dans la documentation du paramètre, car PHP ne sait pas le dire :

```php
/**
 * @param list<ThumbnailSize> $sizes
 */
public function __invoke(SymfonyStyle $io, #[Option(name: 'size', …)] array $sizes = [], …)
```

`--size=small --size=large` donne deux cas de `ThumbnailSize`. `--size=huge` est refusé : `The value "huge" is not valid for the "size" option. Supported values are "small", "large".` L'aide ajoute `(multiple values allowed)`. Le nom de l'option est `size` (au singulier, comme on le tape), et la variable `$sizes` (au pluriel, comme on la lit).

### Les codes de sortie

Une commande renvoie un entier. Zéro veut dire « tout s'est bien passé » : le shell, un script ou la CI le lisent.

| Constante | Valeur | Dans ce projet |
|---|---|---|
| `Command::SUCCESS` | 0 | Tous les fichiers sont importés |
| `Command::FAILURE` | 1 | Au moins un fichier refusé, ou un fichier qu'on n'a pas pu supprimer |
| `Command::INVALID` | 2 | L'album n'existe pas, ou le slug n'est pas valide |

Un fichier refusé n'arrête pas les autres : chaque ligne affiche `[OK]`, `[REFUSÉ]` ou `[ÉCHEC]` avec son rang, `2/3`. Seule une erreur de la base ferme l'`EntityManager`. Dans ce cas la commande s'arrête et dit combien de fichiers n'ont pas été traités : voir [la fiche 8](08-fichiers-orphelins.md#un-doublon-est-arrêté-avant-lenregistrement).

### Tester une commande avec `CommandTester`

```php
$tester = new CommandTester($application->find('app:photos:import'));
$tester->execute(['album' => 'ete', 'files' => [$path]]);
$this->assertSame(Command::SUCCESS, $tester->getStatusCode());
```

`CommandTester` lance la commande sans terminal : on lit son affichage (`getDisplay()`) et son code (`getStatusCode()`). Les tests du dossier [tests/Command/](../../tests/Command/) montrent les cas : un fichier qui ment, un album absent, un slug invalide, un `EntityManager` fermé, un chemin qui n'existe pas.

## À essayer

1. Lisez l'aide de la commande d'import :

   ```bash
   symfony console app:photos:import --help
   ```

   Repérez `<album> [<files>...]` et `[possible values: public, private]`.
2. Importez deux fichiers dont un script PHP renommé, voir [la fiche 2](02-ne-pas-croire-le-fichier.md#à-essayer). Lisez le code de sortie avec `echo $?` juste après la commande.
3. Donnez un chemin qui n'existe pas : `symfony console app:photos:import essai /tmp/absent.jpg`. Rien n'est importé, le message est en anglais.
4. Demandez une visibilité inconnue : `symfony console app:photos:import essai --create --visibility=secret photo.jpg`.
5. Lancez les tests des commandes :

   ```bash
   symfony php bin/phpunit tests/Command
   ```

## Commandes officielles utilisées

```bash
symfony console make:command app:essai
symfony console list app
symfony console app:photos:import --help
```

La première crée une commande d'exemple : supprimez-la après l'essai. Documentation officielle : [les commandes](https://symfony.com/doc/8.2/console.html) et [les tests de commandes](https://symfony.com/doc/8.2/console.html#testing-commands).

## À retenir

- Une commande invocable est une classe avec `#[AsCommand]` et `__invoke()`. Ses services viennent du constructeur.
- `#[Argument]` et `#[Option]` remplacent la lecture à la main : Symfony convertit, et refuse ce qu'il ne comprend pas.
- `InputFile` (8.1) reçoit des fichiers ; la 8.2 en accepte plusieurs, à condition que ce soit le dernier paramètre.
- Une liste d'énumérations s'écrit `array` avec `@param list<…>` (8.2).
- La commande appelle `PhotoImporter` : une seule porte d'entrée, donc un seul jeu de contrôles.
- Le code de sortie dit si tout s'est bien passé. Lisez-le avec `echo $?`.
