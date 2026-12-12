# EsportRL

Module **Rocket League esport** du portail (PHP pur, sans base de données) :
calendrier, résultats, classements, équipes et actus des compétitions RLCS.

Source des données : [Liquipedia Rocket League](https://liquipedia.net/rocketleague/)
(API MediaWiki, licence CC BY-SA 3.0), mise en cache dans `public/cache/`.

## Organisation

| Dossier    | Rôle | En prod ? |
|------------|------|-----------|
| `public/`  | le module (= `~/portail/app/rl/` sur le NUC) | oui |
| `dev/`     | bouchon du `config.php` du portail + serveur local | **jamais** |
| `deploy/`  | copie de référence du script de déploiement du NUC | non |

Dans `public/` :
- `index.php` : calendrier (à venir + résultats) ;
- `inc/access.php` : contrôle d'accès portail (admin ou droit sur l'app `rocketleague`) ;
- `inc/data.php` : appels Liquipedia (1 requête / 2 s, User-Agent, gzip), cache fichier, lecture du wikitext ;
- `inc/layout.php` : en-tête, navigation, sélecteur d'événement, pied de page (`RL_VERSION`) ;
- `assets/rl.css` : styles ;
- `cache/` : non versionné, doit être inscriptible par PHP (`www-data` en prod).

## Lancer en local (Mac)

```bash
./dev/serve.sh
```

Puis ouvrir <http://localhost:8000/rl/>. Le premier affichage prend quelques secondes
(appels à Liquipedia espacés de 2 s), les suivants viennent du cache.

Tester le refus d'accès : `RL_DEV_DENY=1 ./dev/serve.sh` → la page doit répondre 403.

Vider le cache : `rm -f public/cache/*.json`

## Versions

`RL_VERSION` est dans `public/inc/layout.php`, affichée en pied de page.
À chaque mise en prod : tag `vX.Y` + même numéro dans `apps.version`.

## À confirmer avant la prod

Le contrôle d'accès suppose `users(id, role)`, `acces(user_id, app_id)` et `apps(id, cle)`.
Si une requête échoue, l'accès est refusé (et l'erreur est loguée).
