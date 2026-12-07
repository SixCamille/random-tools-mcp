# Random Tools MCP

Serveur MCP minimaliste en PHP natif pour exposer des micro-outils autonomes écrits en PHP, Python ou Node.js. Le dépôt fournit un registre déclaratif, un dispatcher sans shell arbitraire, des règles chargées à la demande, des outils de consultation d'une communauté publique, des outils de lecture de l'API formateur TIA et un hébergeur d'images originales.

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

## Héberger une image sans perte

`uploadImage` accepte les octets originaux encodés en base64 (ou une data URL), les valide comme GIF, JPEG, PNG, WebP ou AVIF, puis les écrit sans transformation. Il retourne une URL publique imprévisible et l'empreinte SHA-256 des octets. `listImages` parcourt ce même stockage par pages de 1 à 100 éléments et retourne les URL, types, tailles et dates de stockage. Configurez `RANDOM_TOOLS_PUBLIC_BASE_URL` avec l'origine HTTPS publique du serveur et montez `RANDOM_TOOLS_IMAGE_DIRECTORY` sur un stockage persistant en production. Le chemin `/images/<identifiant>.<extension>` est public sans jeton : toute personne possédant l'URL peut lire l'image.

La limite binaire vaut 10 Mio par défaut (`RANDOM_TOOLS_MAX_IMAGE_BYTES`) et la limite JSON doit rester assez grande pour le surcoût base64 (`RANDOM_TOOLS_MAX_REQUEST_BYTES`, 16 Mio par défaut). Le serveur ne fournit actuellement ni suppression ni expiration automatique.

## API formateur TIA

Les outils TIA sont isolés sous `tools/tia/`. Ils utilisent une base HTTPS fixée dans le code et lisent `TIA_FORMATEUR_TOKEN` depuis l'environnement. Leur référence fonctionnelle se trouve dans `docs/tia-formateur-api.md`; aucune donnée apprenant ni aucun secret ne doit être ajouté au dépôt.

## Authentification

Si `RANDOM_TOOLS_TOKEN` est défini, chaque requête doit fournir le secret avec `Authorization: Bearer <token>`. Lorsque `RANDOM_TOOLS_ALLOW_URL_TOKEN=1`, le serveur accepte aussi `https://randomtools.example.com/<token-hexadécimal-de-64-caractères>/mcp` et, pour compatibilité, `https://randomtools.example.com/mcp?token=<token>`. La forme avec le secret dans le chemin est destinée aux clients qui ne savent pas configurer un en-tête Bearer statique et conserve `/mcp` à la fin de l'URL.

Lorsque l'authentification est désactivée ou intégrée à l'URL, les définitions publiques des outils déclarent explicitement `noauth`, y compris le miroir de compatibilité `_meta.securitySchemes` attendu par les clients Plugin.

En production, toujours utiliser HTTPS et un secret long. Un token dans l'URL peut apparaître dans les journaux du reverse proxy : désactiver la journalisation de l'endpoint MCP ou configurer le proxy pour ne jamais enregistrer la chaîne de requête. Limiter aussi les origines de navigateur autorisées, ou garder l'endpoint sur loopback derrière un Secure MCP Tunnel.
