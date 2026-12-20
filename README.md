# Symfony Junior Nv4 : galerie photo

Neuvième niveau du parcours de formation Symfony, et quatrième du palier Junior. Le site est une galerie photo : un photographe crée des albums, publics ou privés, et y envoie ses photos. Les visiteurs regardent les albums publics. Les albums privés ne répondent qu'au photographe.

Le but n'est pas la galerie, mais **recevoir des fichiers sans danger**. Un fichier envoyé vient d'un inconnu : son nom, son extension et son type déclaré peuvent mentir. Un seul service, `PhotoImporter`, reçoit les photos, que ce soit le formulaire ou une commande qui les envoie. Il contrôle le type réel, refuse les images géantes avant de les décoder, puis **ré-encode** l'image avec GD : le fichier gardé ne contient plus que des pixels. Les fichiers vivent hors de `public/`, et un contrôleur les sert après avoir vérifié qui les demande. Chaque nuit, en production, une tâche du Scheduler supprime les fichiers sans photo.

Ce dépôt se lit : le code d'un côté, la documentation de l'autre. Commencez par [le guide de formation](docs/formations/index.md).

## Prérequis

- Avoir suivi le [niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv3), ou connaître les routes, Twig, Doctrine, les formulaires, la sécurité et les tests de Symfony : ils ne sont pas réexpliqués ici.
- Docker avec Docker Compose. C'est tout ce qu'il faut pour la première façon de démarrer.
- Pour la seconde façon : PHP 8.5.12 ou plus avec les extensions `gd`, `exif`, `fileinfo`, `intl` et `pdo_pgsql`, Composer et la [Symfony CLI](https://symfony.com/download). Docker reste nécessaire pour la base.

## Démarrage avec Docker

```bash
docker compose up -d --build --wait database app scheduler
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

1. Construire l'image, puis démarrer la base, le site et le Scheduler. `--wait` attend qu'ils soient prêts.
2. Créer les tables : les albums et les photos.
3. Charger trois albums de démonstration, avec neuf photos. **Cette commande vide d'abord les tables `album` et `photo`.**

Les commandes 2 et 3 demandent une confirmation : répondez `yes`. Le Scheduler n'a besoin d'aucune table : il démarre avec le reste.

Ouvrez ensuite <http://localhost:8080>. Cette adresse n'est accessible que depuis votre machine.

Les tests utilisent une base à part, `app_test`, à créer une fois :

```bash
docker compose exec app php bin/console doctrine:database:create --env=test
docker compose exec app php bin/console doctrine:migrations:migrate --env=test
docker compose exec app php bin/phpunit
```

Les photos sont dans un volume Docker, `storage`, et non dans votre dossier. Pour tout arrêter :

```bash
docker compose down
```

Les albums, les photos et leurs fichiers sont gardés. La fois suivante, `docker compose up -d --wait` suffit. **`docker compose down -v` supprime aussi la base et les photos** : il faut alors reprendre les trois commandes du début. Si `composer.lock` a changé, voir [docker.md](docs/docker.md#après-un-changement-de-composerlock).

### Le nettoyage, en développement

**Le site Docker tourne en mode développement.** La tâche planifiée du nettoyage n'existe qu'en production (`env: 'prod'`) : elle n'est pas active ici, et le service `scheduler` n'a rien à lancer. Il tourne tout de même, pour montrer la mise en place. En développement, lancez le nettoyage **à la main** :

```bash
docker compose exec app php bin/console app:storage:cleanup --dry-run
docker compose exec app php bin/console app:storage:cleanup
```

La première commande compte les fichiers sans photo, sans rien supprimer. Voir [la fiche 7](docs/formations/07-scheduler.md#pourquoi-env-prod) et [la fiche 8](docs/formations/08-fichiers-orphelins.md).

Après un changement de code, redémarrez le Scheduler : il garde l'ancien code en mémoire.

```bash
docker compose restart scheduler
```

## Démarrage avec la Symfony CLI

Ici, PHP tourne sur votre machine. Docker ne sert qu'à la base. Si vous avez démarré le site avec Docker, arrêtez-le d'abord avec `docker compose down` : les deux façons de démarrer utilisent la même base, mais **chacune a ses propres fichiers** (le volume `storage` pour Docker, `var/storage` pour la CLI). Une photo envoyée d'un côté n'existe pas de l'autre. Après avoir changé de façon de démarrer, rechargez les fixtures.

```bash
composer install
docker compose up -d --wait database
symfony console doctrine:migrations:migrate
symfony console doctrine:fixtures:load
symfony serve -d
```

Le [php.ini](php.ini) à la racine fixe les limites d'envoi de PHP (10 Mo par photo, 64 Mo par envoi) : la Symfony CLI le lit en plus du `php.ini` de votre machine, où `upload_max_filesize` vaut souvent `2M`. Voir [docs/docker.md](docs/docker.md#les-limites-denvoi-de-php).

Le site répond sur <https://127.0.0.1:8000>. Cette adresse est en HTTPS : si votre navigateur se méfie du certificat, suivez [la documentation de la Symfony CLI](https://symfony.com/doc/8.2/setup/symfony_cli.html).

Les tests :

```bash
symfony console doctrine:database:create --env=test --if-not-exists
symfony console doctrine:migrations:migrate --env=test
symfony php bin/phpunit
```

Et pour tout arrêter :

```bash
symfony server:stop
docker compose down
```

Écrivez toujours `symfony console` et `symfony php`, jamais `php bin/console` ni `php bin/phpunit` seuls, dès qu'une commande utilise la base. La Symfony CLI trouve le port que Docker a choisi. Sans elle, l'adresse vient de [.env](.env), dont le port est [volontairement inutilisé](docs/docker.md#le-port-inutilisé-de-env) : la commande échoue. Ne la « réparez » pas en écrivant `5432` : ce port appartient souvent à un autre projet.

## Le compte du photographe

Il n'y a **qu'un seul compte**, sans inscription. L'identifiant est `photographe`. En développement, le mot de passe est `photographe-dev` : son empreinte est dans [.env](.env), et les tests ont la leur dans [.env.test](.env.test). Ce mot de passe est public, comme celui de **toutes les copies de ce dépôt** : ne le gardez jamais pour un site en ligne. Pour en choisir un autre, calculez son empreinte :

```bash
symfony console security:hash-password
```

Puis écrivez-la dans `PHOTOGRAPHER_PASSWORD_HASH`, dans un fichier `.env.local` que Git ignore. L'empreinte commence par `$` : entourez-la de guillemets simples, sinon `.env` lit chaque `$` comme une variable.

Connectez-vous sur `/connexion`. Cinq échecs en quinze minutes bloquent les essais suivants, même avec le bon mot de passe.

## Les données de démonstration

`doctrine:fixtures:load` crée trois albums de trois photos, toujours les mêmes : des aplats de couleur de 1 200 × 800 pixels, dessinés par GD. Les photos passent par `PhotoImporter`, comme un vrai envoi : l'original et deux miniatures sont écrits dans le stockage.

| Album | Visibilité |
|---|---|
| Bord de mer | Public |
| Montagne | Public |
| Famille | **Privé** : il ne s'affiche qu'une fois connecté |

Les fixtures **ne vident pas les fichiers** déjà présents : les photos d'un chargement précédent deviennent des orphelins, que le nettoyage supprime au bout d'une heure ([fiche 8](docs/formations/08-fichiers-orphelins.md)).

## Ce que fait le site

| Adresse | Méthode | Résultat |
|---|---|---|
| `/` | `GET` | Les albums visibles, avec leur première photo |
| `/albums/{slug}` | `GET` | Les photos d'un album. 404 pour un album privé, sans connexion |
| `/photos/{id}` | `GET` | Une photo en grand, avec sa légende |
| `/fichiers/{id}/{size}` | `GET` | Le fichier : `original`, `small` ou `large`. Même règle de visibilité |
| `/connexion` | `GET`, `POST` | La connexion du photographe |
| `/deconnexion` | `POST` | La déconnexion, avec un jeton |
| `/gestion/albums/nouveau` | `GET`, `POST` | Créer un album. Photographe seulement |
| `/gestion/albums/{slug}/photos` | `GET`, `POST` | Envoyer jusqu'à 10 photos. Photographe seulement. 30 envois par heure |
| `/gestion/photos/{id}/supprimer` | `POST` | Supprimer une photo. Photographe seulement, avec un jeton |

| Commande | Rôle |
|---|---|
| `app:photos:import` | Importe des fichiers dans un album, avec le même contrôle que le site |
| `app:thumbnails:regenerate` | Recrée les miniatures à partir des originaux |
| `app:storage:cleanup` | Supprime les fichiers sans photo. Planifiée à 3 h 15 (heure de Paris) en production |

Importer des photos depuis votre machine :

```bash
symfony console app:photos:import ete --create --visibility=private photo1.jpg photo2.jpg
```

`--create` crée l'album `ete` s'il n'existe pas. Chaque fichier est contrôlé seul : un refus n'empêche pas les autres, et la commande sort avec le code 1 s'il y en a un. Avec Docker, copiez d'abord vos photos dans le conteneur :

```bash
docker compose cp ./mes-photos app:/tmp/mes-photos
docker compose exec app sh -c 'php bin/console app:photos:import ete --create /tmp/mes-photos/*'
```

Voir [la fiche 6](docs/formations/06-commandes-console.md).

## Les contrôles de qualité

```bash
symfony php bin/phpunit
php bin/console cache:warmup
vendor/bin/phpstan analyse --memory-limit=512M
vendor/bin/php-cs-fixer check
```

Dans l'ordre : lancer les tests, mettre à jour le cache que PHPStan lit, chercher des erreurs dans le code sans l'exécuter, vérifier la mise en forme. PHPStan demande 512 Mo : la limite par défaut, 128 Mo, est dépassée. Les commandes écrites sans `symfony` n'utilisent pas la base.

Les tests écrivent leurs fichiers dans `var/storage_test`, vidé avant chaque test. Trois tests, qui bloquent un dossier avec `chmod`, sont **sautés** quand le conteneur tourne en `root` : ils sont lancés par la CI, dans le job `quality`.

La couverture demande l'extension `pcov`, présente dans l'image Docker :

```bash
docker compose exec app php bin/phpunit --coverage-clover var/coverage/clover.xml
docker compose exec app php tests/verifier-couverture.php var/coverage/clover.xml 90
```

Deux scripts contrôlent le site démarré avec Docker :

```bash
bash tests/verifier-postgresql.sh http://localhost:8080
bash tests/verifier-fichiers.sh http://localhost:8080
```

Le premier se connecte, envoie une photo et lit les fichiers servis, albums privés compris. Le second envoie de vrais fichiers qui mentent, un envoi de 70 Mo et un orphelin. Ils effacent ce qu'ils ont créé. Voir [la CI](docs/ci-cd.md#les-deux-contrôles-du-site).

## Limites connues

Elles sont assumées à ce niveau.

**Les comptes :**

- **Un seul compte.** Pas d'inscription, pas de rôles à partager. Un second photographe n'est pas prévu.
- **Une limite commune de 30 envois par heure**, pour tout le site : un garde-fou si le compte est volé.

**Les fichiers :**

- **Le ré-encodage fait perdre un peu de qualité** aux JPEG et aux WebP. C'est le prix de la sécurité : voir [la fiche 5](docs/formations/05-miniatures-et-exif.md#le-prix-du-ré-encodage).
- **GIF, HEIC et AVIF sont refusés.** Seuls JPEG, PNG et WebP sont acceptés.
- **Les miniatures sont créées pendant l'envoi.** Un envoi de 10 grosses photos prend quelques secondes.
- **Le stockage est sur un seul disque.** Pas de S3 ni de Flysystem à ce niveau.
- **Un fichier de plus de 10 Mo, ou de plus de 40 millions de pixels, est refusé.**
- **Un envoi de plus de 64 Mo** n'arrive pas : le formulaire revient vide avec un message.

**Le nettoyage :**

- **Un seul worker du Scheduler.** Sans verrou, deux workers pourraient lancer la tâche deux fois.
- **En développement, le nettoyage ne se lance pas tout seul.** Il faut le lancer à la main.
- **`OrphanFinder` garde en mémoire la liste des fichiers anciens.** Négligeable pour une galerie personnelle ; pour des millions de fichiers, il faudrait lire par morceaux.
- **`PhotoStorage::delete()` s'arrête au premier fichier bloqué.** Le nettoyage de la nuit ramasse le reste.

**Les albums :**

- **Deux créations simultanées du même titre d'album** peuvent buter sur l'index unique du slug, et donner une erreur 500 pour la seconde. Avec un seul photographe, le cas est improbable. Le slug est coupé à 130 caractères : la longueur du titre ne cause plus d'erreur.
- **Le même fichier envoyé deux fois en même temps** peut donner une erreur 500 : les deux envois passent le contrôle des doublons, et l'index unique `photo_album_sha256` refuse le second au `flush()`. Un envoi après l'autre est refusé proprement, avec un message.

**Les essais :**

- **Seul Chromium a été essayé.** Firefox, Safari, un vrai téléphone et un lecteur d'écran restent à essayer.
- **Le test d'orientation utilise une image de 40 × 20 pixels**, fabriquée pour l'occasion : aucune photo de téléphone réel n'est dans le dépôt.

**L'image Docker de ce dépôt sert uniquement au développement.** Elle ne doit être ni mise en ligne ni publiée : le mode debug est actif, le site tourne avec l'utilisateur `root`, et `APP_SECRET` est une valeur publique. Les raisons sont dans [docs/docker.md](docs/docker.md#une-image-de-développement-uniquement).

## Documentation

| Document | Contenu |
|---|---|
| [docs/formations/index.md](docs/formations/index.md) | L'ordre de lecture et le parcours du code |
| [1. Recevoir un fichier](docs/formations/01-recevoir-un-fichier.md) | `UploadedFile`, les limites de PHP, le formulaire vide |
| [2. Ne pas croire le fichier](docs/formations/02-ne-pas-croire-le-fichier.md) | Type réel, polyglotte, ré-encodage |
| [3. Les contraintes `File` et `Image`](docs/formations/03-contraintes-file-et-image.md) | `extensions`, `mimeTypes` et `maxPixels` |
| [4. Stocker hors de `public/`](docs/formations/04-stocker-hors-de-public.md) | UUID, écriture atomique, `nosniff`, 404, cache |
| [5. Miniatures et EXIF](docs/formations/05-miniatures-et-exif.md) | GD, orientation, GPS, tailles |
| [6. Les commandes de la console](docs/formations/06-commandes-console.md) | `InputFile`, plusieurs fichiers, liste d'enums |
| [7. Le Scheduler](docs/formations/07-scheduler.md) | `#[AsCronTask]`, `scheduler_default`, un seul worker |
| [8. Les fichiers orphelins](docs/formations/08-fichiers-orphelins.md) | Délai de grâce, `--dry-run` |
| [docs/base-de-donnees.md](docs/base-de-donnees.md) | Les albums et les photos, avec le schéma |
| [docs/arborescence.md](docs/arborescence.md) | Chaque dossier et fichier du projet |
| [docs/versions.md](docs/versions.md) | PHP, Symfony et chaque paquet |
| [docs/docker.md](docs/docker.md) | Les trois conteneurs, les limites de PHP et le volume |
| [docs/ci-cd.md](docs/ci-cd.md) | Chaque étape de la CI |

## Navigation dans le parcours

- Niveau précédent : [symfony-junior-nv3](https://github.com/baptistedev-fullstack/symfony-junior-nv3).
- Niveau suivant : [symfony-junior-nv5](https://github.com/baptistedev-fullstack/symfony-junior-nv5) (à venir).

## Licence

MIT, voir [LICENSE](LICENSE).
