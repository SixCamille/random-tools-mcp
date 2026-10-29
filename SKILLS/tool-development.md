# Skill : développement d'un outil

## Quand l'utiliser

Lorsqu'un outil est ajouté, supprimé ou modifié dans `tools.json` ou `tools/`.

## Objectif

Créer un micro-outil autonome, testable en CLI et sûr à appeler depuis le MCP.

## Règles importantes

- Entrée : un objet JSON unique sur stdin.
- Sortie : un objet JSON unique sur stdout; diagnostics sur stderr; code non nul en cas d'échec.
- Déclarer un fichier et un langage fixes dans `tools.json`; aucun paramètre ne doit devenir une commande, un chemin local ou une URL libre.
- Définir un `inputSchema` strict avec `additionalProperties: false`.
- Ajouter un `rules.md` ciblé et la phrase `OBLIGATOIRE : appeler get_rules('nomOutil') avant la première utilisation` dans la description.
- Normaliser, filtrer, trier et limiter les données avant la sortie.
- Ajouter au moins un test hors réseau pour la validation ou la transformation réalisée.

## Hors scope

Ne pas placer de raisonnement sémantique fragile dans un script déterministe.

## Sortie attendue

Un script autonome, son entrée de registre, ses règles à la demande, sa documentation et ses tests.
