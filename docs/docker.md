# Docker

## L'essentiel

**Docker** fait tourner une application dans un **conteneur**, un environnement isolé qui contient tout ce qu'il lui faut. Ce projet en lance trois :

| Service | Rôle | Adresse sur votre machine |
|---|---|---|
| `app` | Le site : PHP et le serveur web FrankenPHP | <http://localhost:8080> |
| `scheduler` | Le worker du Scheduler : le nettoyage nocturne | Aucune |
| `database` | PostgreSQL : les albums et les photos | Un port choisi par Docker |

| Terme | Sens |
|---|---|
| Image | Un modèle figé, construit à partir d'un `Dockerfile` ou téléchargé |
| Conteneur | Une image en cours d'exécution |
| Service | Un conteneur décrit dans `compose.yaml`, avec son nom |
| Montage | Un dossier de votre machine rendu visible dans le conteneur |
| Volume nommé | Un espace de stockage qui a un nom et survit au conteneur, comme `database_data` ou `storage` |
| Volume anonyme | Le même, sans nom, comme `/app/vendor` |

## Ce qui a changé depuis Junior-Nv3

| Fichier | Changement | Pourquoi |
|---|---|---|
| [Dockerfile](../Dockerfile) | Les extensions `gd` et `exif`, une vérification de GD, et `uploads.ini` | Décoder les images, voir [plus bas](#les-limites-denvoi-de-php) |
| [docker/php/conf.d/uploads.ini](../docker/php/conf.d/uploads.ini) | Nouveau : les limites d'envoi de PHP | Accorder PHP à l'application |
| [php.ini](../php.ini) | Nouveau : les mêmes limites, pour la Symfony CLI | Accorder PHP à l'application hors Docker |
| [compose.yaml](../compose.yaml) | Le service `scheduler` remplace `worker`, et le volume `storage` | Voir [plus bas](#le-service-scheduler) et [le volume des photos](#le-volume-des-photos) |
| [compose.override.yaml](../compose.override.yaml) | Plus de service `mailer` : ce niveau n'envoie aucun email | Il ne garde que le port publié de la base |
| [.env](../.env) | Plus de `MAILER_DSN` : un seul port inutilisé reste, celui de la base | Voir [plus bas](#le-port-inutilisé-de-env) |

Le reste est expliqué dans [le document du niveau précédent](https://github.com/baptistedev-fullstack/symfony-junior-nv3/blob/main/docs/docker.md).

## L'ordre de démarrage

```bash
docker compose up -d --build --wait database app scheduler
docker compose exec app php bin/console doctrine:migrations:migrate
docker compose exec app php bin/console doctrine:fixtures:load
```

Contrairement au niveau précédent, **l'ordre n'a pas d'importance pour le Scheduler** : il n'écrit rien dans la base et n'a besoin d'aucune table pour démarrer. Il démarre donc avec le reste. `fixtures:load` **vide les tables `album` et `photo`** avant de les remplir.

Les fois suivantes, les tables existent. Une seule commande suffit :

```bash
docker compose up -d --wait
```

Après un `docker compose down -v`, la base et les photos sont perdues : reprenez les trois commandes.

## Usage

```bash
docker compose ps
docker compose logs app
docker compose logs -f scheduler
docker compose restart scheduler
docker compose exec database psql -U app -d app
docker compose down
docker compose down -v
```

Dans l'ordre : voir les conteneurs, lire le journal du site, suivre celui du Scheduler (`Ctrl+C` pour quitter), le redémarrer, ouvrir `psql` dans la base, tout arrêter, tout arrêter en supprimant aussi les volumes, **base de données et photos comprises**.

## Les limites d'envoi de PHP

PHP applique ses limites **avant** Symfony ([la fiche 1](formations/01-recevoir-un-fichier.md)). L'image les fixe dans [uploads.ini](../docker/php/conf.d/uploads.ini), copié par le [Dockerfile](../Dockerfile) dans le dossier de configuration de PHP. Une valeur par contrainte de l'application :

| Réglage | Valeur | Ce qu'il fait |
|---|---|---|
| `upload_max_filesize` | `10M` | Un fichier. Au-delà, la page dit « Fichier N : Ce fichier dépasse 10 Mo. ». PHP lit `10M` comme 10 485 760 octets, `File(maxSize: '10M')` de Symfony comme 10 000 000 : c'est Symfony qui parle entre les deux |
| `post_max_size` | `64M` | L'envoi entier. Six photos de 10 Mo passent. Au-delà, le formulaire arrive vide et affiche le message de taille |
| `max_file_uploads` | `20` | Volontairement au-dessus des 10 fichiers permis. À 10, PHP jetterait le 11e fichier sans rien dire, et `Count(max: 10)` ne servirait jamais |
| `max_execution_time` | `120` | Les miniatures sont créées pendant l'envoi : environ 1,4 s par photo de 40 millions de pixels sur Apple Silicon, soit 14 s pour 10 photos. Une machine plus lente approche les 30 s de PHP par défaut, et la requête finirait en erreur 500 en plein envoi |
| `memory_limit` | `512M` | Une photo de 40 millions de pixels tournée par l'EXIF demande 318 Mo au pic mesuré. À 256M, elle donnait une erreur 500 |

Deux autres réglages évitent une erreur 500 : `display_startup_errors = Off` et `log_errors = On`. Quand `post_max_size` est dépassé, PHP écrit un avertissement avant les en-têtes. S'il l'affichait, Symfony ne pourrait plus répondre. Il va dans le journal : `docker compose logs app`. C'est le contrôle de [verifier-fichiers.sh](../tests/verifier-fichiers.sh) qui a trouvé ce défaut : il n'existait ni sur la machine ni dans les tests PHPUnit.

Pour lire ce que PHP applique dans le conteneur :

```bash
docker compose exec app php -r 'foreach (["upload_max_filesize", "post_max_size", "max_file_uploads", "memory_limit"] as $k) echo $k, " = ", ini_get($k), "\n";'
```

Ces valeurs sont celles de l'image Docker. Sur votre machine, PHP lirait votre propre `php.ini`, où `upload_max_filesize` vaut souvent `2M` et `post_max_size` `8M` : une photo de 3 Mo serait refusée. Le projet a donc aussi un [php.ini](../php.ini) à la racine, que la Symfony CLI lit en plus de celui de votre machine (`symfony serve` comme `symfony php`). Il a les mêmes valeurs que `uploads.ini`, et un test le vérifie. Dans l'image, le `php.ini` est copié avec le reste du dépôt dans `/app`, le dossier de travail : FrankenPHP le lit aussi (mesuré avec `php_ini_loaded_file()`), puis `uploads.ini`. Les deux ont les mêmes valeurs, donc rien ne change. Le `php.ini` n'est lu ni par `php` en ligne de commande dans le conteneur, ni par la Symfony CLI pour autre chose que PHP de votre machine. Pour vérifier sur votre machine : `symfony php -i | grep upload_max_filesize`.

## L'image et GD

```dockerfile
RUN install-php-extensions @composer intl zip pdo_pgsql pcntl pcov gd exif
RUN php -r '$gd = gd_info(); foreach (["JPEG Support", "PNG Support", "WebP Support"] as $f) { … }'
```

`gd` décode et ré-encode chaque photo, `exif` lit l'orientation. La seconde ligne **arrête la construction** si GD ne sait pas lire le JPEG, le PNG ou le WebP : sans cela, l'image se construirait, et le premier envoi échouerait. La CI fait la même vérification pour le PHP du runner.

La bibliothèque GD de l'image n'est pas celle de votre machine, et elles ne réagissent pas toujours pareil devant un fichier abîmé : [la fiche 2](formations/02-ne-pas-croire-le-fichier.md#ce-que-gd-accepte-et-refuse).

## Le service `scheduler`

```yaml
  scheduler:
    image: ${COMPOSE_PROJECT_NAME}-app
    command: php bin/console messenger:consume scheduler_default --time-limit=3600 --memory-limit=128M -v
    restart: unless-stopped
```

### La même image que le site

`COMPOSE_PROJECT_NAME` n'est écrit dans aucun fichier : Compose le remplit avec le nom du dossier. Les deux services portent le même nom d'image : elle n'est construite qu'une fois. Seule la commande change. Ils reçoivent les mêmes variables, grâce à `*environment`.

### Il tourne en développement, la tâche non

Le site Docker est en mode développement (`APP_ENV=dev`). La tâche de nettoyage n'existe qu'en production (`env: 'prod'`) : le Scheduler n'a donc **rien à lancer** ici. Il tourne tout de même, pour montrer la mise en place. **En développement, lancez le nettoyage à la main** :

```bash
docker compose exec app php bin/console app:storage:cleanup --dry-run
```

Le [README](../README.md#le-nettoyage-en-développement) le rappelle. Voir [la fiche 7](formations/07-scheduler.md).

### L'arrêt, et le redémarrage après un changement

`--time-limit=3600` et `--memory-limit=128M` arrêtent le worker de lui-même, et `restart: unless-stopped` le relance : la mémoire ne s'accumule pas. Il garde l'ancien code en mémoire : après un changement, `docker compose restart scheduler`.

Il s'arrête **proprement** grâce à l'extension `pcntl`, installée par le Dockerfile. Sans elle, Docker attend 10 secondes, puis le tue. La CI le vérifie : `docker compose stop scheduler` doit durer moins de 5 secondes et finir avec le code 0.

### Un contrôle de santé faible

```yaml
    healthcheck:
      test: ["CMD", "php", "bin/console", "messenger:stats", "scheduler_default"]
```

L'image FrankenPHP vérifie sa santé en appelant son serveur web. Le Scheduler n'en a pas : ce contrôle-là échouerait toujours. Il est remplacé par `messenger:stats`, qui prouve **seulement que la console démarre** avec cette configuration. Il reste vert même si la base est injoignable ou si le transport n'existe pas. Il ne dit pas que le worker lit le transport.

Pourtant il n'est pas facultatif : sans aucun contrôle, `docker compose up -d --wait` échoue sur GitHub. Pour savoir si le worker travaille, lisez son journal.

## Le volume des photos

```yaml
      - storage:/app/var/storage
```

Les photos sont dans un **volume nommé**, `storage`, monté par `app` et par `scheduler` : le site les écrit, le Scheduler supprime les orphelins. Ce volume survit à `docker compose down`, **pas à `docker compose down -v`**. La base et ce volume vont ensemble : en perdre un seul donne des lignes sans fichier, ou des fichiers sans ligne.

Le dossier `var/storage` de votre machine n'est **pas** celui du site Docker : voir [le montage de var](#un-dossier-var-par-conteneur). Pour regarder les fichiers :

```bash
docker compose exec app find var/storage -type f | head
```

Les tests écrivent ailleurs, dans `var/storage_test`.

## Le montage du projet et les volumes anonymes

```yaml
    volumes:
      - .:/app
      - /app/vendor
      - /app/var
      - storage:/app/var/storage
```

La première ligne rend votre dossier visible dans le conteneur : pas besoin de reconstruire l'image après un changement de code. Elle rend aussi lisibles, dans ce conteneur de développement, vos fichiers locaux, `.env.local` et clés de déchiffrement compris ; ils ne sont pas dans l'image, car [.dockerignore](../.dockerignore) les exclut.

Ce montage **masque** ce que l'image avait dans `/app`. La deuxième ligne garde le `vendor/` de l'image, installé pour Linux.

### Un dossier `var/` par conteneur

La troisième ligne donne à chaque conteneur son propre cache. S'ils le partageaient, une commande `cache:clear` lancée dans `app` effacerait des fichiers dont le Scheduler se sert encore. Conséquence : le `var/` de votre machine n'est pas celui du site. Pour regarder dedans :

```bash
docker compose exec app ls var/cache/dev
```

### Après un changement de `composer.lock`

Un volume anonyme se remplit **une seule fois**, à sa création. Si `composer.lock` change, le conteneur garde les anciens paquets, même après une reconstruction de l'image, et sans aucun message. `-V` recrée ces volumes :

```bash
docker compose up -d --build --wait -V
```

La base et les photos ne sont pas touchées : `database_data` et `storage` sont des volumes **nommés**.

## Le port inutilisé de `.env`

[.env](../.env) contient une adresse qui ne mène nulle part :

```dotenv
DATABASE_URL="postgresql://app:!ChangeMe!@127.0.0.1:65432/app?serverVersion=16&charset=utf8"
```

Le port habituel, `5432`, appartient souvent à **un autre projet** de la même machine. Une commande lancée par habitude pourrait vider sa base. Avec ce port, elle échoue :

```text
connection to server at "127.0.0.1", port 65432 failed: Connection refused
```

Les usages normaux ne lisent pas cette adresse :

| Usage | D'où vient l'adresse |
|---|---|
| Le site, le Scheduler et les commandes dans un conteneur | [compose.yaml](../compose.yaml), avec `database:5432` |
| `symfony console` et `symfony php` sur votre machine | La Symfony CLI, qui demande à Docker le port publié |
| La CI | [ci.yml](../.github/workflows/ci.yml) pour le job `quality`, `compose.yaml` pour le job `docker` |

Dans `database:5432`, le port est celui du réseau privé des conteneurs. Le port publié sur votre machine est choisi par Docker :

```bash
docker compose port database 5432
```

**Il change quand le conteneur redémarre.**

## Une image de développement uniquement

**Cette image ne doit jamais être mise en ligne ni publiée.** Le [Dockerfile](../Dockerfile) le rappelle dans ses premières lignes. Les raisons, une par une :

- **`APP_SECRET` est public.** Il est écrit dans [.env.dev](../.env.dev), donc sur GitHub.
- **Le mot de passe du photographe est public** : `photographe-dev`, dont l'empreinte est dans [.env](../.env).
- **Le mode debug est actif** : `APP_ENV=dev` vient de [.env](../.env). Une erreur affiche du code, et le Profiler montre les requêtes de tout le monde.
- **Le mot de passe de la base est public** : `!ChangeMe!` est la valeur de la recette Symfony, connue de tous.
- **Le site tourne avec l'utilisateur `root`**, qui a tous les droits. Vérifiez-le avec `docker compose exec app whoami`.
- **Le site répond en HTTP simple**, sans chiffrement.

Ce qui protège tout cela, c'est que personne d'autre ne peut le joindre. Chaque port est publié sur `127.0.0.1` seulement, votre propre machine :

```yaml
    ports:
      - "127.0.0.1:8080:80"
```

## L'hôte est contrôlé

Le site n'écoute que sur votre machine (`127.0.0.1`). Cela ne suffit pas : votre navigateur est aussi sur votre machine, et il ouvre des pages venues d'ailleurs.

Une page piégée, sur `pirate.example`, peut changer l'adresse de son propre nom pour `127.0.0.1`. Le navigateur croit rester sur `pirate.example`, mais il parle maintenant à votre site, et la page peut lire ses réponses. Cette attaque s'appelle le **DNS rebinding**.

La défense est simple. Le navigateur écrit dans l'en-tête `Host` le nom qu'il croit visiter. Le fichier [.env](../.env) donne la liste des noms acceptés, et Symfony répond par une erreur 400 à tous les autres :

```dotenv
SYMFONY_TRUSTED_HOSTS='^localhost$,^127\.0\.0\.1$'
```

Chaque nom est une expression régulière : `^` marque le début, `$` la fin, et `\.` un vrai point. Sans `^` ni `$`, `localhost.pirate.example` serait accepté. [TrustedHostsTest](../tests/TrustedHostsTest.php) l'essaie.

Pour voir la différence, quand le site tourne :

```bash
curl -s -o /dev/null -w '%{http_code}\n' http://127.0.0.1:8080/
curl -s -o /dev/null -w '%{http_code}\n' -H 'Host: pirate.example' http://127.0.0.1:8080/
```

La seconde commande affiche 400. Pour servir le site sous un autre nom, ajoutez ce nom à la variable.

## Pannes fréquentes

| Symptôme | Cause probable | Solution |
|---|---|---|
| `port is already allocated` | Le port 8080 est déjà pris | Arrêter l'autre programme |
| Les images de l'album sont cassées après un changement de façon de démarrer | La base est partagée, pas les fichiers : Docker et la CLI ont chacun leur stockage | Recharger les fixtures |
| `docker compose up --wait` échoue sur le Scheduler | Sa configuration est invalide | `docker compose logs scheduler` |
| L'ancien code s'exécute dans une commande planifiée | Le Scheduler n'a pas été redémarré | `docker compose restart scheduler` |
| Une page 429 sur l'envoi | Plus de 30 envois en une heure | `docker compose exec app php bin/console cache:pool:clear cache.rate_limiter` |
| Un envoi gros revient avec le message de taille | `post_max_size` de 64M dépassé | Envoyer moins de photos à la fois |
| `database "app_test" does not exist` pendant les tests | La base de test n'est pas créée | Les deux commandes de [base-de-donnees.md](base-de-donnees.md#deux-bases-dans-le-même-postgresql) |
| `Connection refused` sur le port 65432 | `php bin/console` lancé sur votre machine | `symfony console`, ou la commande dans le conteneur |
| Une classe introuvable après une mise à jour | Un volume anonyme périmé | `docker compose up -d --build --wait -V` |
