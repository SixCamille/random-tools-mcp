# Random Tools MCP

Serveur MCP minimaliste en PHP natif pour exposer des micro-outils autonomes écrits en PHP, Python ou Node.js. Le dépôt fournit un registre déclaratif, un dispatcher sans shell arbitraire, des règles chargées à la demande, deux outils de lecture 4chan et des outils de lecture de l'API formateur TIA.

## Prérequis

- PHP 8.1+ avec JSON, cURL et mbstring;
- `proc_open` autorisé;
- Python ou Node.js seulement si un outil déclaré en a besoin.

Copier `.env.example` vers `.env` et adapter les valeurs locales. `.env` est ignoré par Git.

## Lancer le serveur

```bash
php -S 127.0.0.1:8080 mcp.php
```

L'endpoint MCP est alors `http://127.0.0.1:8080/mcp` (le routeur PHP accepte aussi `/`). Le serveur prend en charge MCP moderne `2026-07-28` et le handshake de repli `2025-11-25`.

## Vérifier

```bash
php tests/run.php
```

Découverte moderne :

```bash
curl -sS http://127.0.0.1:8080/mcp \
  -H "Content-Type: application/json" \
  -H "MCP-Protocol-Version: 2026-07-28" \
  -H "Mcp-Method: server/discover" \
  -d '{"jsonrpc":"2.0","id":1,"method":"server/discover","params":{"_meta":{"io.modelcontextprotocol/protocolVersion":"2026-07-28","io.modelcontextprotocol/clientCapabilities":{}}}}'
```

Lister les outils suit le même format avec `Mcp-Method: tools/list`. Pour `tools/call`, ajouter `Mcp-Name` avec le nom exact de l'outil.

## Ajouter un outil

1. Lire `SKILLS/tool-development.md`.
2. Créer un script autonome sous `tools/<theme>/`.
3. Ajouter ses règles dans un fichier Markdown.
4. Déclarer nom, description, langage, fichier, schéma et règles dans `tools.json`.
5. Ajouter les tests et exécuter `php tests/run.php`.

Le serveur n'accepte que les langages connus et vérifie que les chemins restent dans le dépôt. Les arguments ne servent jamais à composer une commande ou une destination réseau.

## API formateur TIA

Les outils TIA sont isolés sous `tools/tia/`. Ils utilisent une base HTTPS fixée dans le code et lisent `TIA_FORMATEUR_TOKEN` depuis l'environnement. Leur référence fonctionnelle se trouve dans `docs/tia-formateur-api.md`; aucune donnée apprenant ni aucun secret ne doit être ajouté au dépôt.

## Authentification

Si `RANDOM_TOOLS_TOKEN` est défini, chaque requête doit porter `Authorization: Bearer <token>`. En production, placer le serveur derrière HTTPS, définir un secret long et limiter les origines de navigateur autorisées.
