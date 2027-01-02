# Versions

Les versions de ce niveau. [tests/Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) compare ce document à [composer.lock](../composer.lock), [composer.json](../composer.json), au [Dockerfile](../Dockerfile) et à [compose.yaml](../compose.yaml) : le test échoue si une version ne correspond plus.

Pour lire une contrainte comme `8.2.*` ou `^3.8`, voir [la fiche sur Composer](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md).

## Socle

| Élément | Version | Rôle |
|---|---|---|
| PHP | 8.5.14 | Le langage. Version de l'image Docker. `composer.json` exige 8.5.12 au minimum |
| Symfony | `8.2.*` | Le framework. Les composants Symfony sont limités à cette branche |
| FrankenPHP | 1.14.3 | Le serveur web et PHP, voir [docker.md](docker.md) |
| PostgreSQL | 16 | La base de données, image `postgres:16-alpine` lancée par [compose.yaml](../compose.yaml) |

La CI demande PHP `8.5` : elle reçoit la dernière version disponible de cette branche.

Ce niveau exige trois extensions de PHP, déclarées dans [composer.json](../composer.json) : `ext-gd` (décoder et ré-encoder les images), `ext-exif` (lire l'orientation) et `ext-fileinfo` (le type réel d'un fichier). Le [Dockerfile](../Dockerfile) installe `gd` et `exif`, et vérifie que GD sait lire le JPEG, le PNG et le WebP. La CI fait la même vérification.

Le numéro majeur de PostgreSQL apparaît aussi dans [.env](../.env) et dans [ci.yml](../.github/workflows/ci.yml). [DatabaseConfigTest](../tests/Config/DatabaseConfigTest.php) compare `.env` à `compose.yaml`. Rien ne vérifie la CI : en changeant de version, pensez-y.

**Un paquet du système n'a pas de version figée : `linux-libc-dev`.** Il vient de l'image de base et contient des fichiers du noyau Linux, utiles à la compilation. Des failles y ont été corrigées après la construction de cette image. Le `Dockerfile` installe donc la version la plus récente, celle du jour de la construction. La ligne est à retirer quand une image de base plus récente contient la correction.

**Des failles connues restent dans l'image de PostgreSQL.** Relevé du 2 janvier 2027, avec Trivy : des failles graves y sont signalées, alors que c'est la version la plus récente de cette image. Pour PostgreSQL, presque toutes viennent de `gosu`, un petit outil qui ne sert qu'au démarrage. Il faut attendre que leurs auteurs publient une image corrigée, puis la mettre à jour ici.

## Ce que ce niveau utilise de nouveau

| Nouveauté | Depuis | Où |
|---|---|---|
| `InputFile`, un fichier reçu par une commande | 8.1 | [ImportPhotosCommand.php](../src/Command/ImportPhotosCommand.php), [la fiche 6](formations/06-commandes-console.md#inputfile--un-fichier-contrôlé-avant-la-commande-81) |
| Plusieurs fichiers : `InputFile ...$files`, en dernier paramètre | 8.2 | [ImportPhotosCommand.php](../src/Command/ImportPhotosCommand.php) |
| Une liste d'énumérations en option | 8.2 | [RegenerateThumbnailsCommand.php](../src/Command/RegenerateThumbnailsCommand.php) |
| `File(extensions, mimeTypes)` : chaque liste est contrôlée seule | 8.2 | [PhotoImporter.php](../src/Photo/PhotoImporter.php), [la fiche 3](formations/03-contraintes-file-et-image.md#extensions-seul-ou-avec-mimetypes--le-changement-de-la-82) |
| `#[RateLimit]` sur une action | 8.1 | [AdminAlbumController.php](../src/Controller/AdminAlbumController.php) |
| Les réglages sous `scheduler:`, et non plus sous `framework:` | 8.2 | [scheduler.yaml](../config/packages/scheduler.yaml) |
| `#[AsCronTask]` avec `env` | 8.2 | [CleanupStorageCommand.php](../src/Command/CleanupStorageCommand.php) |

Beaucoup d'exemples sur Internet écrivent encore `framework: scheduler:`. Avec la 8.2, placez le contenu sous `scheduler:`, au premier niveau.

## Paquets de production (`require`)

| Paquet | Version | Rôle |
|---|---|---|
| `doctrine/doctrine-bundle` | 3.4.2 | L'intégration de Doctrine dans Symfony |
| `doctrine/doctrine-migrations-bundle` | 4.0.1 | Les migrations |
| `doctrine/orm` | 3.8.0 | L'ORM : les entités `Album` et `Photo`, leurs dépôts et l'`EntityManager` |
| `dragonmantank/cron-expression` | v3.6.1 | La lecture de `15 3 * * *`, voir [la fiche 7](formations/07-scheduler.md) |
| `symfony/asset` | v8.2.3 | Les adresses des fichiers publics (`css/`, `js/`) |
| `symfony/clock` | v8.2.3 | L'heure courante, que les tests peuvent fixer, et le type `DatePoint` |
| `symfony/console` | v8.2.3 | **Les commandes invocables, `InputFile`**, voir [la fiche 6](formations/06-commandes-console.md) |
| `symfony/dotenv` | v8.2.3 | La lecture des fichiers `.env` |
| `symfony/flex` | v2.12.0 | Le plugin Composer qui applique les recettes |
| `symfony/form` | v8.2.3 | Les formulaires d'album et d'envoi |
| `symfony/framework-bundle` | v8.2.3 | Le cœur de Symfony |
| `symfony/messenger` | v8.2.3 | Le transport du Scheduler, voir [la fiche 7](formations/07-scheduler.md) |
| `symfony/mime` | v8.2.3 | **La détection du type réel d'un fichier**, voir [la fiche 2](formations/02-ne-pas-croire-le-fichier.md) |
| `symfony/rate-limiter` | v8.2.3 | La limite de 30 envois par heure |
| `symfony/runtime` | v8.2.1 | Le démarrage de l'application depuis `public/index.php` |
| `symfony/scheduler` | v8.2.3 | **La tâche de nettoyage nocturne**, voir [la fiche 7](formations/07-scheduler.md) |
| `symfony/security-bundle` | v8.2.3 | La connexion, les rôles et `AlbumVoter` |
| `symfony/translation` | v8.2.3 | Les messages de Symfony en français |
| `symfony/twig-bundle` | v8.2.3 | L'intégration de Twig |
| `symfony/uid` | v8.2.3 | L'UUID v7 des photos |
| `symfony/validator` | v8.2.3 | **`File` et `Image`**, voir [la fiche 3](formations/03-contraintes-file-et-image.md) |
| `symfony/yaml` | v8.2.3 | La lecture des fichiers YAML |
| `twig/extra-bundle` | v3.32.0 | Le chargement des extensions de Twig |
| `twig/intl-extra` | v3.32.0 | Les filtres de dates en français |

## Paquets de développement (`require-dev`)

| Paquet | Version | Rôle |
|---|---|---|
| `dama/doctrine-test-bundle` | v8.8.0 | L'annulation des écritures en base après chaque test |
| `doctrine/doctrine-fixtures-bundle` | 4.3.1 | La commande `doctrine:fixtures:load`, qui **vide les tables des entités** avant de les remplir |
| `friendsofphp/php-cs-fixer` | v3.96.2 | La mise en forme du code |
| `phpstan/extension-installer` | 1.4.4 | Le chargement automatique des extensions de PHPStan |
| `phpstan/phpstan` | 2.4.1 | L'analyse du code sans l'exécuter |
| `phpstan/phpstan-doctrine` | 2.1.10 | Ce que PHPStan doit savoir de Doctrine |
| `phpstan/phpstan-symfony` | 2.1.3 | Ce que PHPStan doit savoir de Symfony |
| `phpunit/phpunit` | 13.5.7 | Le lancement des tests |
| `symfony/browser-kit` | v8.2.3 | Le navigateur simulé des tests |
| `symfony/css-selector` | v8.2.3 | Les sélecteurs CSS dans les assertions |
| `symfony/maker-bundle` | 1.68.0 | Les commandes `make:*` |
| `symfony/stopwatch` | v8.2.0 | Les durées affichées par le Profiler |
| `symfony/web-profiler-bundle` | v8.2.3 | La barre de debug et le Profiler |

`pcov`, qui mesure la couverture, et `pcntl`, qui permet au Scheduler de s'arrêter proprement, sont des extensions de PHP. Le [Dockerfile](../Dockerfile) les installe dans l'image. Dans la CI, `setup-php` installe `pcov` pour le job `quality`.

## Comment le projet a été créé

```bash
symfony new Junior-Nv4 --version=8.2
cd Junior-Nv4
composer config extra.symfony.docker true
composer config allow-plugins.phpstan/extension-installer true
composer require symfony/orm-pack symfony/twig-bundle twig/extra-bundle twig/intl-extra symfony/asset symfony/form symfony/validator symfony/security-bundle symfony/translation symfony/clock symfony/uid symfony/mime symfony/messenger symfony/scheduler dragonmantank/cron-expression symfony/rate-limiter ext-gd ext-exif ext-fileinfo
composer require --dev symfony/test-pack symfony/maker-bundle symfony/profiler-pack orm-fixtures dama/doctrine-test-bundle phpstan/phpstan phpstan/extension-installer phpstan/phpstan-symfony phpstan/phpstan-doctrine friendsofphp/php-cs-fixer
```

`ext-gd`, `ext-exif` et `ext-fileinfo` écrivent dans `composer.json` les extensions de PHP dont le projet dépend : Composer refuse alors de s'installer sur un PHP qui ne les a pas.

## Durée de vie

`php bin/console about` indique la fin de maintenance de Symfony 8.2, en juillet 2027 : ce n'est pas une version à support long. PostgreSQL 16 est maintenu [jusqu'en novembre 2028](https://www.postgresql.org/support/versioning/).
