# Guide de formation : Junior Nv4

Ce guide accompagne la lecture du code. Vous n'avez rien à écrire : ouvrez chaque fiche à côté des fichiers qu'elle cite et suivez les liens. Chaque fiche propose quelques essais à faire soi-même.

## Ce que vous saurez expliquer à la fin

- Pourquoi un formulaire d'envoi peut arriver vide, et comment l'expliquer au visiteur.
- Pourquoi le nom, l'extension et le type déclaré d'un fichier ne prouvent rien.
- Pourquoi ré-encoder une image est la seule défense complète contre un fichier qui ment.
- Ce que `File` et `Image` contrôlent, et ce qui a changé en Symfony 8.2.
- Pourquoi les fichiers sont hors de `public/`, et pourquoi un album privé répond 404 plutôt que 403.
- Comment une photo de téléphone est redressée, et pourquoi sa position GPS disparaît.
- Comment écrire une commande invocable qui reçoit plusieurs fichiers.
- Comment le Scheduler lance une tâche chaque nuit, et pourquoi seulement en production.
- D'où viennent les fichiers orphelins, et pourquoi le nettoyage attend une heure.

## Ordre de lecture

Chaque fiche suit le même plan : ce que c'est, pourquoi ça existe, où le voir dans ce projet, comment lire ce code, à essayer, les commandes officielles utilisées, à retenir.

| Ordre | Fiche | Question à laquelle elle répond |
|---|---|---|
| 1 | [Recevoir un fichier](01-recevoir-un-fichier.md) | Que reçoit PHP, et que devient un envoi trop gros ? |
| 2 | [Ne pas croire le fichier](02-ne-pas-croire-le-fichier.md) | Comment être sûr qu'une image est une image ? |
| 3 | [Les contraintes `File` et `Image`](03-contraintes-file-et-image.md) | Que contrôle le Validator, et qu'a changé la 8.2 ? |
| 4 | [Stocker hors de `public/`](04-stocker-hors-de-public.md) | Où garder les fichiers, et qui peut les voir ? |
| 5 | [Miniatures et EXIF](05-miniatures-et-exif.md) | Comment réduire une photo, la redresser et effacer son GPS ? |
| 6 | [Les commandes de la console](06-commandes-console.md) | Comment importer 400 photos sans formulaire ? |
| 7 | [Le Scheduler](07-scheduler.md) | Comment lancer un travail chaque nuit ? |
| 8 | [Les fichiers orphelins](08-fichiers-orphelins.md) | Que faire d'un fichier sans photo ? |

Lisez les fiches **dans l'ordre** pour la première lecture : la 2 suppose la 1, et les fiches 3, 4 et 5 s'appuient sur la 2. Les fiches 6 et 7 peuvent se lire séparément, mais la 8 suppose la 4 et la 7.

Puis trois documents de référence, à lire une fois et à rouvrir au besoin :

- [La base de données](../base-de-donnees.md) : les albums, les photos, et le schéma.
- [Docker](../docker.md) : les trois conteneurs, les limites de PHP et le volume des photos.
- [CI/CD](../ci-cd.md) : ce que GitHub vérifie à chaque changement, et les deux scripts qui essaient le vrai serveur.

Deux autres servent de carte : [l'arborescence](../arborescence.md) et [les versions](../versions.md).

## Parcours du code conseillé

Suivez une photo, du formulaire jusqu'à l'écran. Le parcours a trois parties.

### Du formulaire au disque : `POST /gestion/albums/{slug}/photos`

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 1 | [docker/php/conf.d/uploads.ini](../../docker/php/conf.d/uploads.ini) | Les limites que PHP applique **avant** Symfony |
| 2 | [templates/admin/album/upload.html.twig](../../templates/admin/album/upload.html.twig) | Le formulaire, et la liste des fichiers refusés par leur numéro |
| 3 | [src/Controller/AdminAlbumController.php](../../src/Controller/AdminAlbumController.php) | `#[IsGranted]`, `#[RateLimit]`, puis la boucle sur les fichiers |
| 4 | [src/Form/PhotoUploadType.php](../../src/Form/PhotoUploadType.php) | `Count`, et le message d'un envoi trop gros |
| 5 | [src/Photo/PhotoImporter.php](../../src/Photo/PhotoImporter.php) | `check()` : `File`, puis `Image` avec `maxPixels` |
| 6 | [src/Photo/ImageProcessor.php](../../src/Photo/ImageProcessor.php) | `process()` : le type réel, la rotation EXIF, le ré-encodage |
| 7 | [src/Photo/PhotoImporter.php](../../src/Photo/PhotoImporter.php) | Le `sha256` des octets ré-encodés et `findOneBy()` : la même photo n'entre qu'une fois dans un album. L'index unique est dans `Photo` (étape 10) |
| 8 | [src/Photo/PhotoStorage.php](../../src/Photo/PhotoStorage.php) | Le chemin, puis l'écriture dans un fichier temporaire et le renommage |
| 9 | [src/Photo/ThumbnailSize.php](../../src/Photo/ThumbnailSize.php) | Les deux miniatures, créées dans la même requête |
| 10 | [src/Entity/Photo.php](../../src/Entity/Photo.php) | La ligne : l'UUID v7, les dimensions, le `sha256`. [La migration](../../src/Migrations/Version20261218084313.php) crée la table |

Si l'enregistrement échoue, l'importateur retire les fichiers déjà écrits : [la fiche 8](08-fichiers-orphelins.md).

### Du disque à l'écran : `GET /albums/{slug}` puis `GET /fichiers/{id}/{size}`

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 11 | [src/Controller/GalleryController.php](../../src/Controller/GalleryController.php) | `album()` : `#[IsGranted(…, statusCode: 404)]` |
| 12 | [src/Security/AlbumVoter.php](../../src/Security/AlbumVoter.php) | La seule règle : public pour tous, privé pour le photographe |
| 13 | [templates/gallery/_thumbnail.html.twig](../../templates/gallery/_thumbnail.html.twig) | `srcset` et `sizes` : le navigateur choisit la taille |
| 14 | [src/Controller/PhotoFileController.php](../../src/Controller/PhotoFileController.php) | Le contrôle, le chemin, les en-têtes et le cache |
| 15 | [templates/gallery/photo.html.twig](../../templates/gallery/photo.html.twig) | La grande image, sans `loading="lazy"` : c'est le contenu de la page |

### La nuit : le nettoyage

| Étape | Fichier | Ce qu'il faut y regarder |
|---|---|---|
| 16 | [compose.yaml](../../compose.yaml) | Le service `scheduler`, qui lance `messenger:consume scheduler_default` |
| 17 | [config/packages/scheduler.yaml](../../config/packages/scheduler.yaml) | `stateful` et `process_only_last_missed_run` |
| 18 | [src/Command/CleanupStorageCommand.php](../../src/Command/CleanupStorageCommand.php) | `#[AsCronTask('15 3 * * *', …, env: 'prod')]`, le délai de grâce |
| 19 | [src/Photo/OrphanFinder.php](../../src/Photo/OrphanFinder.php) | Les fichiers sans ligne, comparés à la base par paquets |

La commande d'import ([ImportPhotosCommand](../../src/Command/ImportPhotosCommand.php)) reprend l'étape 5 : elle appelle le même `PhotoImporter`, sans le formulaire. C'est [la fiche 6](06-commandes-console.md).

Ces parcours sont rejoués par [UploadTest](../../tests/Controller/UploadTest.php), [PhotoFileTest](../../tests/Controller/PhotoFileTest.php), [PhotoImporterTest](../../tests/Photo/PhotoImporterTest.php) et [CleanupStorageCommandTest](../../tests/Command/CleanupStorageCommandTest.php), puis sur le vrai serveur par [verifier-fichiers.sh](../../tests/verifier-fichiers.sh).

## Déjà vu aux niveaux précédents

Ces sujets ne sont pas réexpliqués ici. Rouvrez la fiche correspondante si un point vous échappe.

| Sujet | Fiche | Ce qui sert dans ce niveau |
|---|---|---|
| HTTP et la requête | [Nv1 : 01-http-et-requete.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/01-http-et-requete.md) | `POST`, les statuts 303, 304, 404 et 422 |
| Composer et Flex | [Nv1 : 02-composer-et-flex.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/02-composer-et-flex.md) | Les recettes du Scheduler et de Messenger |
| Le routage | [Nv1 : 03-routage.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/03-routage.md) | `#[Route]` et les exigences sur `{id}` et `{size}` |
| Les contrôleurs | [Nv1 : 04-controleurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/04-controleurs.md) | `render()`, les redirections et les réponses |
| Twig | [Nv1 : 05-twig.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/05-twig.md) | L'héritage, `path()` et les gabarits partiels |
| Configuration et environnements | [Nv1 : 06-configuration-et-environnements.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/06-configuration-et-environnements.md) | Le bloc `when@test`, et `env: 'prod'` du Scheduler |
| Les tests fonctionnels | [Nv1 : 07-tests.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/07-tests.md) | `WebTestCase` et `KernelTestCase` |
| Git | [Nv1 : 08-git.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv1/blob/main/docs/formations/08-git.md) | Les branches `type/sujet`, et `git status` après un essai |
| Les services et l'injection | [Nv2 : 02-injection-de-dependances.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/02-injection-de-dependances.md) | Les services reçus par `PhotoImporter` et les commandes |
| Exceptions et erreurs | [Nv2 : 06-exceptions-et-erreurs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/06-exceptions-et-erreurs.md) | `PhotoRejected` |
| Les doublures de test | [Nv2 : 07-tests-unitaires-et-doublures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv2/blob/main/docs/formations/07-tests-unitaires-et-doublures.md) | Les fausses dépendances des tests de l'importateur |
| L'ORM et les entités | [Nv3 : 01-orm-et-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/01-orm-et-entites.md) | Les attributs `#[ORM\...]` de `Album` et `Photo` |
| La connexion à la base | [Nv3 : 02-connexion-et-postgresql.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/02-connexion-et-postgresql.md) | `DATABASE_URL`, et pourquoi utiliser `symfony console` |
| Les migrations | [Nv3 : 03-migrations.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/03-migrations.md) | La création des deux tables |
| L'EntityManager et le dépôt | [Nv3 : 04-entity-manager-et-repository.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/04-entity-manager-et-repository.md) | `persist()`, `flush()` et `PhotoRepository` |
| Validation, CSRF et échappement | [Nv3 : 06-validation-et-csrf.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv3/blob/main/docs/formations/06-validation-et-csrf.md) | Les contraintes, et le jeton des formulaires |
| Le cycle de vie d'un formulaire | [Nv4 : 01-cycle-de-vie-dun-formulaire.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/01-cycle-de-vie-dun-formulaire.md) | `handleRequest()`, `isSubmitted()` et `isValid()` |
| Les types de champs | [Nv4 : 02-types-de-champs.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/02-types-de-champs.md) | `FileType`, `TextType` et `EnumType` |
| La validation | [Nv4 : 04-validation.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/04-validation.md) | `Sequentially`, pour un seul message à la fois |
| Les verrous et l'index unique | [Nv4 : 07-concurrence-et-donnees-personnelles.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv4/blob/main/docs/formations/07-concurrence-et-donnees-personnelles.md) | L'index unique sur `(album_id, sha256)` |
| Les relations entre entités | [Nv5 : 01-relations-entre-entites.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/01-relations-entre-entites.md) | `Photo` appartient à un `Album` |
| Les fixtures | [Nv5 : 02-fixtures.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/02-fixtures.md) | Les trois albums de démonstration |
| Les dates et l'horloge | [Nv5 : 06-recherche-slug-et-dates.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/06-recherche-slug-et-dates.md) | UTC en base, `ClockInterface`, et le slug des albums |
| Les pages d'erreur | [Nv5 : 07-pages-derreur.md](https://github.com/baptistedev-fullstack/symfony-debutant-nv5/blob/main/docs/formations/07-pages-derreur.md) | Les pages 404 et 429 |
| Authentification | [Junior Nv1 : 01-authentification-et-autorisation.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/01-authentification-et-autorisation.md) | Le compte du photographe et `ROLE_PHOTOGRAPHER` |
| Les attaques d'un formulaire | [Junior Nv1 : 03-connexion-et-attaques.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/03-connexion-et-attaques.md) | La limite de tentatives de connexion |
| Les rôles et les voters | [Junior Nv1 : 05-roles-et-voters.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/05-roles-et-voters.md) | `AlbumVoter` |
| Les tests sur PostgreSQL | [Junior Nv1 : 08-tests-sur-postgresql.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/08-tests-sur-postgresql.md) | La base `app_test`, et la transaction annulée après chaque test |
| Analyse statique et couverture | [Junior Nv1 : 09-analyse-statique-et-couverture.md](https://github.com/baptistedev-fullstack/symfony-junior-nv1/blob/main/docs/formations/09-analyse-statique-et-couverture.md) | PHPStan, PHP-CS-Fixer et le seuil de 90 % |
| L'amélioration progressive | [Junior Nv2 : 01-amelioration-progressive.md](https://github.com/baptistedev-fullstack/symfony-junior-nv2/blob/main/docs/formations/01-amelioration-progressive.md) | Le site marche sans JavaScript |
| Le travail en arrière-plan | [Junior Nv3 : 01-travail-en-arriere-plan.md](https://github.com/baptistedev-fullstack/symfony-junior-nv3/blob/main/docs/formations/01-travail-en-arriere-plan.md) | Les mots « message », « transport » et « worker », que le Scheduler reprend |

## Pour essayer

Voir le site tourner aide à lire le code. Démarrez-le comme l'explique [le README](../../README.md#démarrage-avec-docker), puis suivez la partie « À essayer » de chaque fiche. Les essais supposent que les trois conteneurs tournent. Certaines fiches utilisent plutôt `symfony console` : le README explique les deux façons de démarrer.

Trois conseils :

- Le compte du photographe est `photographe`, avec le mot de passe `photographe-dev`. Il ne sert qu'en développement, voir [le README](../../README.md#le-compte-du-photographe).
- Après 30 envois de photos en une heure, le site répond 429. Videz le compteur : `docker compose exec app php bin/console cache:pool:clear cache.rate_limiter`.
- Pour retrouver les données de départ, rechargez les fixtures. **Elles vident les tables `album` et `photo`**, mais **pas les fichiers** : les anciens deviennent des orphelins, que le nettoyage de [la fiche 8](08-fichiers-orphelins.md) supprime après une heure.

  ```bash
  docker compose exec app php bin/console doctrine:fixtures:load
  ```

Après un essai qui modifie un fichier du projet, `git status` et `git diff` montrent ce qu'il reste à remettre en place.

Quand vous avez fini, arrêtez tout. `down -v` supprime aussi la base **et le volume des photos** :

```bash
docker compose down -v
```
