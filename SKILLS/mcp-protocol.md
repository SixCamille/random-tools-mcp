# Skill : protocole MCP

## Quand l'utiliser

Pour toute modification de `mcp.php`, du routage JSON-RPC, des en-têtes HTTP ou des réponses MCP.

## Objectif

Conserver un endpoint Streamable HTTP stateless, simple et interopérable.

## Règles importantes

- La version moderne cible `2026-07-28` : `server/discover`, aucun état de session, en-têtes `MCP-Protocol-Version` et `Mcp-Method`, plus `Mcp-Name` lorsque la méthode porte un nom.
- Le repli `2025-11-25` accepte `initialize` sans introduire de session serveur.
- Implémenter uniquement les capacités réellement disponibles et garder l'ordre de `tools/list` déterministe.
- Distinguer les erreurs JSON-RPC des erreurs métier d'un outil (`isError: true`).
- Borner la taille des requêtes, la durée des scripts et la taille de leurs sorties.

## Hors scope

Pas de SSE, de tâche longue, de sampling, de roots ou de session implicite dans la V1.

## Sortie attendue

Des réponses JSON-RPC valides pour `server/discover`, `initialize`, `ping`, `tools/list` et `tools/call`, couvertes par `tests/run.php`.
