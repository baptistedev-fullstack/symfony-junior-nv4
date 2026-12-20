# 7. Le Scheduler

## Ce que c'est

Le **Scheduler** de Symfony lance un travail à heure fixe, sans que personne ne le demande. C'est l'équivalent de `cron`, mais décrit dans le code du projet, et avec les mêmes outils que le reste de Symfony.

Il repose sur Messenger, que vous connaissez depuis [Junior Nv3](https://github.com/baptistedev-fullstack/symfony-junior-nv3/blob/main/docs/formations/01-travail-en-arriere-plan.md) : à l'heure dite, le Scheduler **met un message dans un transport**. Un **worker** lit ce transport et exécute le travail. Sans worker, rien ne part.

| Mot | Sens | Ici |
|---|---|---|
| **Tâche planifiée** | Un travail et son horaire | `app:storage:cleanup`, chaque nuit à 3 h 15 |
| **Planification** (`schedule`) | La liste des tâches | `default` |
| **Transport du Scheduler** | Là où le Scheduler dépose ses messages | `scheduler_default` |
| **Worker** | Le programme qui lit ce transport | Le service `scheduler` de Docker |

## Pourquoi ça existe

Le nettoyage des fichiers orphelins ([fiche 8](08-fichiers-orphelins.md)) doit se lancer **tout seul**, chaque nuit. On pourrait écrire une ligne dans le `crontab` du serveur, mais elle vivrait **hors du dépôt** : personne ne la relirait, ne la testerait, ni ne la retrouverait en changeant de machine. Avec le Scheduler, l'horaire est écrit **sur la commande elle-même**, versionné avec elle.

## Où le voir dans ce projet

- [src/Command/CleanupStorageCommand.php](../../src/Command/CleanupStorageCommand.php) : l'attribut `#[AsCronTask]`.
- [config/packages/scheduler.yaml](../../config/packages/scheduler.yaml) : la configuration de la planification `default`.
- [config/packages/messenger.yaml](../../config/packages/messenger.yaml) : un commentaire explique d'où vient le transport `scheduler_default`.
- [compose.yaml](../../compose.yaml) : le service `scheduler`, qui lance le worker.
- [tests/Scheduler/ScheduleTest.php](../../tests/Scheduler/ScheduleTest.php) : la tâche n'existe qu'en prod.
- [.github/workflows/ci.yml](../../.github/workflows/ci.yml) : l'étape « Comparer la planification en dev et en prod ».

## Comment lire ce code

### Une tâche, écrite sur la commande

```php
#[AsCommand(name: 'app:storage:cleanup', description: '…')]
#[AsCronTask('15 3 * * *', timezone: 'Europe/Paris', env: 'prod')]
class CleanupStorageCommand
```

`#[AsCronTask]` fait de la commande une tâche planifiée. Ses trois paramètres :

- **`'15 3 * * *'`** : une expression `cron`. Cinq champs : minute, heure, jour du mois, mois, jour de la semaine. `15 3 * * *` se lit « à la minute 15 de l'heure 3, chaque jour ». L'outil `dragonmantank/cron-expression`, que Composer installe avec le Scheduler, sait la lire.
- **`timezone: 'Europe/Paris'`** : l'heure est celle de Paris, et non celle du serveur, qui est en UTC. Les changements d'heure sont gérés : la tâche reste à 3 h 15 à Paris été comme hiver.
- **`env: 'prod'`** : la tâche n'existe **qu'en production**. Voir ci-dessous.

### Pourquoi `env: 'prod'`

En développement, personne ne veut qu'une suppression de fichiers se lance en pleine nuit sur sa machine. La tâche n'est donc enregistrée qu'avec `APP_ENV=prod`. La commande `debug:scheduler` le montre :

```text
$ symfony console debug:scheduler
 [WARNING] No recurring messages found for schedule "default".

$ symfony console debug:scheduler --env=prod
  15 3 * * *   Symfony\Component\Console\Messenger\RunCommandMessage (app:storage:cleanup)   Sat, 19 Dec 2026 03:15:00 +0100
```

Deux enseignements. Le message du Scheduler est un `RunCommandMessage` : il dit « lance cette commande ». Et l'heure affichée est `+0100`, celle de Paris, alors que le serveur est en UTC.

Cet écart entre `dev` et `prod` est un piège : une tâche oubliée en prod ne se voit nulle part. Le test [ScheduleTest](../../tests/Scheduler/ScheduleTest.php) vérifie donc **ce que le noyau enregistre vraiment** dans les trois environnements, et la CI compare la sortie de `debug:scheduler` en `dev` et en `prod`.

**En dev, le nettoyage ne se lance pas tout seul.** Pour l'essayer, lancez-le à la main :

```bash
symfony console app:storage:cleanup --dry-run
```

### La configuration

```yaml
scheduler:
    use_messenger_routing: true
    schedules:
        default:
            stateful: true
            process_only_last_missed_run: true
```

En Symfony 8.2, cette configuration est sous `scheduler:` et non sous `framework:` : beaucoup d'exemples sur Internet sont périmés. Trois réglages :

- **`use_messenger_routing: true`** : les messages du Scheduler suivent le routage de Messenger. Sans lui, Symfony affiche un avertissement de dépréciation.
- **`stateful: true`** : le Scheduler **note la dernière exécution** dans le cache (`cache.scheduler`). Un worker redémarré reprend où le précédent s'est arrêté.
- **`process_only_last_missed_run: true`** : si le worker était arrêté pendant trois nuits, la tâche manquée s'exécute **une seule fois** au retour, et non trois. Ici, nettoyer trois fois d'affilée n'apporterait rien.

La planification s'appelle `default`, et le transport `scheduler_default` : le nom du transport est `scheduler_` suivi du nom de la planification. Il n'est pas déclaré dans `messenger.yaml` : le Scheduler le crée lui-même.

### Le worker

```yaml
  scheduler:
    command: php bin/console messenger:consume scheduler_default --time-limit=3600 --memory-limit=128M -v
    restart: unless-stopped
```

Le service lance `messenger:consume scheduler_default`. À 3 h 15, le Scheduler dépose le message, ce worker le lit, et la commande s'exécute.

- **`--time-limit=3600` et `--memory-limit=128M`** : le worker s'arrête de lui-même après une heure ou 128 Mo. Un programme PHP qui tourne des jours accumule de la mémoire ; mieux vaut le relancer régulièrement.
- **`restart: unless-stopped`** : Docker le relance après chacun de ces arrêts.
- **Un cache par conteneur** : l'état de `stateful` est gardé dans `var/cache`, propre au conteneur. Un redémarrage normal le garde ; un conteneur recréé (`docker compose down`) le perd.

Le worker garde l'ancien code en mémoire : après un changement, `docker compose restart scheduler`.

**Une seule instance.** Deux workers `scheduler_default` pourraient exécuter la tâche deux fois : le projet ne configure aucun verrou (`symfony/lock` n'est pas installé), et sans lui, `stateful` ne protège pas des deux workers. Pour un seul nettoyage par nuit, c'est sans conséquence ; pour un envoi d'emails, cela le serait. Ce niveau n'a donc qu'un service `scheduler`.

### Le contrôle de santé du worker

```yaml
healthcheck:
  test: ["CMD", "php", "bin/console", "messenger:stats", "scheduler_default"]
```

Ce contrôle est **faible**, et le fichier le dit. `messenger:stats` prouve seulement que la console démarre avec cette configuration : il reste vert même si la base est injoignable ou le transport inconnu. Il ne dit pas que le worker lit le transport. C'est un garde-fou contre une configuration cassée, pas une preuve de bon fonctionnement. Pour vérifier le worker, lisez son journal : `docker compose logs -f scheduler`.

Pourquoi un contrôle tout de même ? L'image FrankenPHP vérifie sa santé en appelant son serveur web, absent ici : ce contrôle-là échouerait toujours. Et sans aucun contrôle, `docker compose up --wait` échoue sur GitHub. Voir [docker.md](../docker.md#le-service-scheduler).

## À essayer

1. Comparez les deux environnements :

   ```bash
   symfony console debug:scheduler
   symfony console debug:scheduler --env=prod
   ```

2. Lisez la configuration du Scheduler : `symfony console debug:config scheduler`.
3. Lancez le nettoyage à la main, d'abord à blanc :

   ```bash
   symfony console app:storage:cleanup --dry-run
   ```

4. Dans Docker, regardez le journal du worker. Il n'écrit presque rien : il attend 3 h 15.

   ```bash
   docker compose logs scheduler
   ```

5. Lancez les tests du Scheduler :

   ```bash
   symfony php bin/phpunit tests/Scheduler
   ```

## Commandes officielles utilisées

```bash
composer require symfony/scheduler
symfony console debug:scheduler --env=prod
symfony console messenger:consume scheduler_default
```

La recette de `symfony/scheduler` crée `config/packages/scheduler.yaml`. Il faut aussi `symfony/messenger` et `dragonmantank/cron-expression`. Documentation officielle : [le Scheduler](https://symfony.com/doc/8.2/scheduler.html).

## À retenir

- Le Scheduler dépose un message à l'heure dite ; un **worker** le lit. Sans worker, rien ne part.
- `#[AsCronTask(…, env: 'prod')]` écrit l'horaire sur la commande, et la limite à la production.
- `stateful` garde la dernière exécution ; `process_only_last_missed_run` évite le rattrapage en rafale.
- Un seul worker : sans verrou, deux workers pourraient lancer la tâche deux fois.
- Le contrôle de santé prouve seulement que la console démarre. En dev, on lance le nettoyage à la main.
