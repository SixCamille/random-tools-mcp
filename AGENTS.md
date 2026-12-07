# Random Tools

## Mission

Construire un serveur MCP PHP natif et minimaliste qui expose des micro-outils autonomes écrits en PHP, Python ou Node.js.

## Décisions qui structurent le dépôt

- Éviter framework, base de données et dépendances externes tant qu'ils ne sont pas indispensables.
- Garder le serveur sans état et compatible avec MCP `2026-07-28`, avec repli sur le handshake `2025-11-25`.
- Déclarer chaque outil dans `tools.json`; ne jamais permettre à un appelant de choisir une commande, un interpréteur, un chemin ou une URL arbitraire.
- Les scripts lisent un objet JSON sur stdin, écrivent un objet JSON sur stdout et réservent stderr aux diagnostics.
- Réduire les réponses externes dans les scripts avant de les renvoyer au modèle.
- Toute description d'outil métier doit imposer l'appel de `get_rules` avant sa première utilisation dans une conversation.

## Avant de modifier

1. Lire [git.md](git.md).
2. Charger uniquement les fiches pertinentes dans `SKILLS/` :
   - `SKILLS/mcp-protocol.md` pour le transport et JSON-RPC;
   - `SKILLS/tool-development.md` pour ajouter ou modifier un outil;
   - `SKILLS/4chan-api.md` pour les outils Communauté et leur source technique.
3. Vérifier `git status` et préserver les changements hors sujet.

## Commandes réelles

```bash
php tests/run.php
php -S 127.0.0.1:8080 mcp.php
```

Un script se teste aussi directement :

```bash
echo '{"section":"g","limit":2}' | php tools/community/getCommunityCatalog.php
```

## Définition de fini

Le registre est valide, `php tests/run.php` réussit, aucune donnée sensible n'est suivie par Git, la documentation reflète le comportement réel et la réponse d'un outil reste bornée.
