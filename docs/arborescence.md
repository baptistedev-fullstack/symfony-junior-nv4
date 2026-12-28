# Arborescence du projet

Chaque dossier et fichier du projet, avec son rôle et son origine. La colonne « Origine » indique qui l'a créé : **écrit** veut dire écrit pour ce projet, **recette** veut dire créé par une [recette Flex](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md), **généré** veut dire créé par un outil. Un nom de commande, comme `make:entity`, dit laquelle. **Repris** veut dire copié d'un niveau précédent.

```text
Junior-Nv4/
├── .github/workflows/    Intégration continue
├── bin/                  Exécutables du projet
├── config/               Configuration de Symfony
├── docker/               La configuration de PHP dans l'image Docker
├── docs/                 Documentation de formation
├── public/               Seul dossier exposé au web : aucune photo ici
├── src/                  Code PHP de l'application
├── templates/            Templates Twig
├── tests/                Tests automatisés
├── translations/         Traductions du projet, aucune ici
├── var/                  Cache, couverture et photos (non versionné)
└── vendor/               Dépendances PHP (non versionné)
```

## Racine

| Fichier | Rôle | Origine |
|---|---|---|
| [README.md](../README.md) | Présentation du niveau et démarrage | Écrit |
| [AGENTS.md](../AGENTS.md) | Consignes pour les assistants de code | Recette |
| [LICENSE](../LICENSE) | Licence MIT | Écrit |
| [composer.json](../composer.json) | Les dépendances PHP demandées, et les extensions `gd`, `exif` et `fileinfo` | Généré, puis complété |
| [composer.lock](../composer.lock) | Les versions exactes installées | Généré par Composer |
| [symfony.lock](../symfony.lock) | Les recettes appliquées | Généré par Flex |
| [Dockerfile](../Dockerfile) | L'image de développement, voir [docker.md](docker.md) | Repris, puis complété |
| [compose.yaml](../compose.yaml) | Les services `app`, `scheduler` et `database`, et le volume des photos | Recette pour `database`, écrit pour le reste |
| [compose.override.yaml](../compose.override.yaml) | Le port de la base publié sur votre machine seulement | Recette |
| [.dockerignore](../.dockerignore) | Ce qui n'entre pas dans l'image | Repris |
| [.env](../.env) | Les variables par défaut : la base, et l'empreinte du mot de passe du photographe | Recette, puis modifié |
| [.env.dev](../.env.dev) | Les variables de `dev`, dont un `APP_SECRET` public | Recette |
| [.env.test](../.env.test) | Les variables de `test`, dont un mot de passe à coût minimal | Recette, puis complété |
| [.gitignore](../.gitignore) | Ce que Git ne suit pas, dont `var/storage*` | Recette, puis complété |
| [.editorconfig](../.editorconfig) | Le format des fichiers pour les éditeurs | Recette |
| [.symfony.local.yaml](../.symfony.local.yaml) | Les réglages du serveur local de la Symfony CLI | Recette |
| [php.ini](../php.ini) | **Les limites d'envoi de PHP pour la Symfony CLI**, mêmes valeurs que `uploads.ini`, voir [docker.md](docker.md#les-limites-denvoi-de-php) | Écrit |
| [phpunit.dist.xml](../phpunit.dist.xml) | La configuration de PHPUnit, dont l'extension qui annule les écritures | Recette, puis complété |
| [phpstan.dist.neon](../phpstan.dist.neon) | La configuration de PHPStan, au niveau 8 | Repris |
| [.php-cs-fixer.dist.php](../.php-cs-fixer.dist.php) | Les règles de mise en forme | Recette |

Les fichiers `.env.local`, `.env.local.php` et `.env.*.local` sont personnels : Git les ignore, et le projet n'en a pas besoin.

## `.github/workflows/`

| Fichier | Rôle |
|---|---|
| [ci.yml](../.github/workflows/ci.yml) | La CI GitHub Actions, voir [ci-cd.md](ci-cd.md) |

## `bin/`

| Fichier | Rôle | Origine |
|---|---|---|
| [console](../bin/console) | Point d'entrée des commandes Symfony | Recette |
| [phpunit](../bin/phpunit) | Lanceur des tests | Recette |

## `config/`

| Fichier | Rôle | Origine |
|---|---|---|
| [bundles.php](../config/bundles.php) | Les bundles actifs par environnement | Flex |
| [routes.yaml](../config/routes.yaml) | Le chargement des routes par attributs | Recette |
| [routes/framework.yaml](../config/routes/framework.yaml), [routes/security.yaml](../config/routes/security.yaml) et [routes/web_profiler.yaml](../config/routes/web_profiler.yaml) | L'aperçu des erreurs, la déconnexion et le Profiler | Recette |
| [services.yaml](../config/services.yaml) | Les classes de `src/` comme services, `app.storage_dir` et un écouteur réservé aux tests | Recette, puis complété |
| [preload.php](../config/preload.php) | Une optimisation de `prod`, inutilisée ici | Recette |
| [reference.php](../config/reference.php) et [schema.json](../config/schema.json) | La description de toutes les options, à ne pas modifier | Généré |
| [packages/scheduler.yaml](../config/packages/scheduler.yaml) | **La planification `default`**, voir [la fiche 7](formations/07-scheduler.md) | Recette |
| [packages/messenger.yaml](../config/packages/messenger.yaml) | Le transport du Scheduler. Aucun message du projet | Recette, puis commenté |
| [packages/rate_limiter.yaml](../config/packages/rate_limiter.yaml) | La limite de 30 envois par heure | Écrit |
| [packages/security.yaml](../config/packages/security.yaml) | Le compte unique, la connexion et la limite des essais | Recette, puis adapté |
| [packages/framework.yaml](../config/packages/framework.yaml) | Le secret, la langue française, la session et le mode test | Recette, puis complété |
| [packages/doctrine.yaml](../config/packages/doctrine.yaml) | La connexion, les entités et le suffixe `_test` | Recette |
| [packages/doctrine_migrations.yaml](../config/packages/doctrine_migrations.yaml) | Le dossier des migrations | Recette |
| [packages/form.yaml](../config/packages/form.yaml) et [packages/csrf_protection.yaml](../config/packages/csrf_protection.yaml) | Les jetons CSRF sans état | Recette |
| [packages/routing.yaml](../config/packages/routing.yaml) | L'adresse des liens dans les commandes, `DEFAULT_URI` | Recette |
| [packages/twig.yaml](../config/packages/twig.yaml) | Les réglages de Twig, dont le thème de formulaire | Recette, puis complété |
| [packages/cache.yaml](../config/packages/cache.yaml), [packages/translation.yaml](../config/packages/translation.yaml), [packages/validator.yaml](../config/packages/validator.yaml), [packages/web_profiler.yaml](../config/packages/web_profiler.yaml) | Les réglages du cache, des traductions, de la validation et du Profiler | Recette |

## `docker/`

| Fichier | Rôle | Origine |
|---|---|---|
| [php/conf.d/uploads.ini](../docker/php/conf.d/uploads.ini) | **Les limites d'envoi de PHP**, voir [la fiche 1](formations/01-recevoir-un-fichier.md) et [docker.md](docker.md#les-limites-denvoi-de-php) | Écrit |

## `docs/`

| Fichier | Rôle |
|---|---|
| [arborescence.md](arborescence.md) | Ce document |
| [versions.md](versions.md) | Les versions et les paquets |
| [base-de-donnees.md](base-de-donnees.md) | Les albums, les photos, et le schéma |
| [docker.md](docker.md) | Les trois conteneurs, les limites de PHP et le volume des photos |
| [ci-cd.md](ci-cd.md) | La CI expliquée étape par étape |
| [formations/index.md](formations/index.md) | L'ordre de lecture et le parcours du code |
| [formations/01-recevoir-un-fichier.md](formations/01-recevoir-un-fichier.md) | `UploadedFile`, les limites de PHP, le formulaire vide |
| [formations/02-ne-pas-croire-le-fichier.md](formations/02-ne-pas-croire-le-fichier.md) | Type réel, polyglotte, ré-encodage |
| [formations/03-contraintes-file-et-image.md](formations/03-contraintes-file-et-image.md) | `extensions`, `mimeTypes` et `maxPixels` |
| [formations/04-stocker-hors-de-public.md](formations/04-stocker-hors-de-public.md) | UUID, écriture atomique, `nosniff`, 404 et cache |
| [formations/05-miniatures-et-exif.md](formations/05-miniatures-et-exif.md) | GD, orientation, GPS et tailles |
| [formations/06-commandes-console.md](formations/06-commandes-console.md) | `InputFile`, plusieurs fichiers et liste d'énumérations |
| [formations/07-scheduler.md](formations/07-scheduler.md) | `#[AsCronTask]`, un seul worker |
| [formations/08-fichiers-orphelins.md](formations/08-fichiers-orphelins.md) | Le délai de grâce et `--dry-run` |

## `public/`

| Fichier | Rôle | Origine |
|---|---|---|
| [index.php](../public/index.php) | Le contrôleur frontal | Recette |
| [css/app.css](../public/css/app.css) | La feuille de style du site | Repris, puis adapté |
| [js/single-submit.js](../public/js/single-submit.js) | Bloque un second envoi du même formulaire | Repris |

## `src/`

| Fichier | Rôle | Origine |
|---|---|---|
| [Kernel.php](../src/Kernel.php) | Le cœur de l'application. Fixe le fuseau de PHP à UTC | Recette, puis complété |
| [Photo/PhotoImporter.php](../src/Photo/PhotoImporter.php) | **La seule porte d'entrée des photos** : contrôle, ré-encode, écrit, enregistre | Écrit |
| [Photo/ImageProcessor.php](../src/Photo/ImageProcessor.php) | **Décode et ré-encode avec GD**, tourne selon l'EXIF, fait les miniatures | Écrit |
| [Photo/PhotoStorage.php](../src/Photo/PhotoStorage.php) | Les chemins, l'écriture atomique et la suppression | Écrit |
| [Photo/OrphanFinder.php](../src/Photo/OrphanFinder.php) | Cherche les fichiers sans photo | Écrit |
| [Photo/ProcessedImage.php](../src/Photo/ProcessedImage.php) | Le résultat du ré-encodage | Écrit |
| [Photo/PhotoRejected.php](../src/Photo/PhotoRejected.php) | L'erreur « fichier refusé », avec un message affichable | Écrit |
| [Photo/ImageFormat.php](../src/Photo/ImageFormat.php), [Photo/ThumbnailSize.php](../src/Photo/ThumbnailSize.php) et [Photo/Visibility.php](../src/Photo/Visibility.php) | Les trois énumérations : format, taille de miniature, visibilité d'un album | Écrit |
| [Entity/Album.php](../src/Entity/Album.php) | Un album | `make:entity`, puis réécrit |
| [Entity/Photo.php](../src/Entity/Photo.php) | Une photo, son UUID v7 et l'index unique `(album_id, sha256)` | `make:entity`, puis réécrit |
| [Repository/AlbumRepository.php](../src/Repository/AlbumRepository.php) | Les albums, du plus récent, et la recherche d'un slug | `make:entity`, puis complété |
| [Repository/PhotoRepository.php](../src/Repository/PhotoRepository.php) | Les photos d'un album, et la place d'une photo | `make:entity`, puis complété |
| [Controller/GalleryController.php](../src/Controller/GalleryController.php) | L'accueil, un album, une photo | `make:controller`, puis réécrit |
| [Controller/AdminAlbumController.php](../src/Controller/AdminAlbumController.php) | Créer un album, envoyer des photos, en supprimer | `make:controller`, puis réécrit |
| [Controller/PhotoFileController.php](../src/Controller/PhotoFileController.php) | **Sert les fichiers** après avoir vérifié qui les demande | `make:controller`, puis réécrit |
| [Controller/SecurityController.php](../src/Controller/SecurityController.php) | La connexion et la déconnexion | `make:security:form-login` |
| [Security/AlbumVoter.php](../src/Security/AlbumVoter.php) | Qui voit quel album | `make:voter`, puis déplacé |
| [Form/AlbumType.php](../src/Form/AlbumType.php) | Le formulaire de création d'un album | `make:form`, puis adapté |
| [Form/PhotoUploadType.php](../src/Form/PhotoUploadType.php) | Le formulaire d'envoi : au plus 10 fichiers, une légende | `make:form`, puis adapté |
| [Command/ImportPhotosCommand.php](../src/Command/ImportPhotosCommand.php) | Importer des fichiers par la console | Écrit |
| [Command/RegenerateThumbnailsCommand.php](../src/Command/RegenerateThumbnailsCommand.php) | Recréer les miniatures | Écrit |
| [Command/CleanupStorageCommand.php](../src/Command/CleanupStorageCommand.php) | Le nettoyage, planifié à 3 h 15 en prod | Écrit |
| [DataFixtures/AppFixtures.php](../src/DataFixtures/AppFixtures.php) | Les trois albums de démonstration | Recette, puis réécrit |
| [Migrations/Version20261218084313.php](../src/Migrations/Version20261218084313.php) | La création des deux tables | `make:migration` |

Les fichiers `.gitignore` de `src/Controller/`, `src/Entity/`, `src/Migrations/`, `src/Repository/` et `translations/` sont vides. Les recettes les créent pour que Git garde ces dossiers. Les trois commandes ne viennent pas de `make:command` : voir [la fiche 6](formations/06-commandes-console.md#une-commande-est-une-classe-avec-__invoke).

## `templates/`

| Fichier | Rôle | Origine |
|---|---|---|
| [base.html.twig](../templates/base.html.twig) | Le squelette des pages | Recette, puis adapté |
| [gallery/index.html.twig](../templates/gallery/index.html.twig) | La liste des albums | `make:controller`, puis réécrit |
| [gallery/album.html.twig](../templates/gallery/album.html.twig) | Les miniatures d'un album | Écrit |
| [gallery/photo.html.twig](../templates/gallery/photo.html.twig) | Une photo en grand | Écrit |
| [gallery/_thumbnail.html.twig](../templates/gallery/_thumbnail.html.twig) | Une miniature, avec `srcset` | Écrit |
| [admin/album/new.html.twig](../templates/admin/album/new.html.twig) | Le formulaire de création d'un album | Écrit |
| [admin/album/upload.html.twig](../templates/admin/album/upload.html.twig) | Le formulaire d'envoi, et les fichiers refusés | Écrit |
| [security/login.html.twig](../templates/security/login.html.twig) | La page de connexion | `make:security:form-login`, puis adapté |
| [form/theme.html.twig](../templates/form/theme.html.twig) | Le thème des formulaires | Repris, puis adapté |
| [bundles/TwigBundle/Exception/error404.html.twig](../templates/bundles/TwigBundle/Exception/error404.html.twig) | La page 404 | Repris, puis adapté |
| [bundles/TwigBundle/Exception/error429.html.twig](../templates/bundles/TwigBundle/Exception/error429.html.twig) | Trop d'envois en une heure | Écrit |
| [bundles/TwigBundle/Exception/error.html.twig](../templates/bundles/TwigBundle/Exception/error.html.twig) | Les autres erreurs | Repris, puis adapté |

## `tests/`

| Fichier | Rôle |
|---|---|
| [bootstrap.php](../tests/bootstrap.php) | Le démarrage des tests (recette) |
| [TrustedHostsTest.php](../tests/TrustedHostsTest.php) | Un hôte inconnu est refusé, les deux noms locaux sont acceptés |
| [object-manager.php](../tests/object-manager.php) | Ce que PHPStan lance pour connaître les types de Doctrine |
| [ImageFactory.php](../tests/ImageFactory.php) | Les images de test, dessinées par GD : JPEG, PNG, WebP, script renommé, polyglotte, image géante |
| [StorageTrait.php](../tests/StorageTrait.php) et [GalleryTrait.php](../tests/GalleryTrait.php) | Vider `var/storage_test` ; créer albums et photos |
| [VisitorErrorPageListener.php](../tests/VisitorErrorPageListener.php) | Montre aux tests les pages d'erreur des visiteurs |
| [fixtures/orientation-6.jpg](../tests/fixtures/orientation-6.jpg) | Le seul fichier binaire : une photo avec orientation et GPS |
| [verifier-postgresql.sh](../tests/verifier-postgresql.sh) | Les contrôles du site en marche. PHPUnit ne le lance pas |
| [verifier-fichiers.sh](../tests/verifier-fichiers.sh) | Les fichiers qui mentent, sur le vrai serveur. PHPUnit ne le lance pas |
| [verifier-couverture.php](../tests/verifier-couverture.php) | Le seuil de couverture. PHPUnit ne le lance pas |
| [KernelTest.php](../tests/KernelTest.php) | Les dates relues en UTC |
| [Config/DatabaseConfigTest.php](../tests/Config/DatabaseConfigTest.php) | Le garde-fou : PostgreSQL, et la base `app_test` |
| [Entity/PhotoTest.php](../tests/Entity/PhotoTest.php) | L'UUID, l'UTC, le texte alternatif |
| [Repository/PhotoRepositoryTest.php](../tests/Repository/PhotoRepositoryTest.php) | La suppression en cascade des photos d'un album |
| [Photo/ImageProcessorTest.php](../tests/Photo/ImageProcessorTest.php) | Ré-encodage, polyglotte, EXIF, miniatures, fichiers abîmés |
| [Photo/PhotoImporterTest.php](../tests/Photo/PhotoImporterTest.php) | Les fichiers qui mentent, l'image géante, le doublon, l'échec du `flush()` |
| [Photo/PhotoStorageTest.php](../tests/Photo/PhotoStorageTest.php) | Les chemins, l'écriture atomique, les droits |
| [Photo/OrphanFinderTest.php](../tests/Photo/OrphanFinderTest.php) | Les orphelins et le délai de grâce |
| [Security/AlbumVoterTest.php](../tests/Security/AlbumVoterTest.php) | Qui voit quel album |
| [Controller/GalleryTest.php](../tests/Controller/GalleryTest.php) | L'accueil, un album, une photo |
| [Controller/AlbumCreationTest.php](../tests/Controller/AlbumCreationTest.php) | Créer un album, et le slug |
| [Controller/UploadTest.php](../tests/Controller/UploadTest.php) | L'envoi : refus, limite, envoi trop gros, suppression |
| [Controller/PhotoFileTest.php](../tests/Controller/PhotoFileTest.php) | Les en-têtes, le cache, le 404 d'un album privé |
| [Controller/SecurityTest.php](../tests/Controller/SecurityTest.php) | La connexion, la déconnexion, la limite des essais |
| [Controller/ErrorPageTest.php](../tests/Controller/ErrorPageTest.php) | Les pages d'erreur |
| [Command/ImportPhotosCommandTest.php](../tests/Command/ImportPhotosCommandTest.php), [RegenerateThumbnailsCommandTest.php](../tests/Command/RegenerateThumbnailsCommandTest.php) et [CleanupStorageCommandTest.php](../tests/Command/CleanupStorageCommandTest.php) | Les trois commandes, avec `CommandTester` |
| [Scheduler/ScheduleTest.php](../tests/Scheduler/ScheduleTest.php) | La tâche n'existe qu'en prod |
| [DataFixtures/AppFixturesTest.php](../tests/DataFixtures/AppFixturesTest.php) | Les albums de démonstration |
| [Docs/DocsConsistencyTest.php](../tests/Docs/DocsConsistencyTest.php) | La cohérence de cette documentation avec le code |

## Dossiers générés

Ces dossiers n'existent pas sur GitHub : ils sont recréés sur chaque machine et ignorés par Git.

| Dossier ou fichier | Contenu | Recréé par |
|---|---|---|
| `vendor/` | Le code des dépendances PHP | `composer install` |
| `var/cache/` | La configuration compilée, par environnement, et les profils du Profiler | Symfony |
| `var/storage/` | **Les photos** : `originals/` et `thumbnails/`. Avec Docker, c'est un volume | Chaque envoi |
| `var/storage_test/` | Les photos des tests, vidées avant chaque test | Les tests |
| `var/share/` | Les compteurs de la limite d'envois | Symfony |
| `var/coverage/` | Le rapport de couverture | `bin/phpunit --coverage-clover` |
| `.phpunit.cache/` et `.php-cs-fixer.cache` | Les caches de ces deux outils | Les outils |

Avec Docker, `vendor/` et `var/` sont propres à chaque conteneur, voir [docker.md](docker.md#le-montage-du-projet-et-les-volumes-anonymes). Les données de PostgreSQL vivent dans le volume Docker `database_data`, et les photos dans `storage`.
