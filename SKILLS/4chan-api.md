# Skill : API 4chan

## Quand l'utiliser

Pour `getCommunityCatalog`, `getCommunityDiscussion` et les fichiers de `tools/community/`.

## Objectif

Consulter l'API publique 4chan en renvoyant une vue compacte et exploitable, jamais le JSON brut complet.

## Règles importantes

- Appeler uniquement `https://a.4cdn.org/{board}/catalog.json` ou `https://a.4cdn.org/{board}/thread/{threadId}.json`.
- Valider `board` avec une liste de caractères stricte et `threadId` comme entier positif.
- Utiliser un User-Agent explicite, un timeout court et une taille de réponse bornée.
- Retirer le HTML des commentaires et limiter le nombre de fils ou messages renvoyés.
- Conserver les identifiants, horodatages et compteurs utiles afin que l'agent puisse raisonner sans recevoir tout le document source.

## Limites

Respecter les règles, limites de fréquence et conditions de 4chan. Aucun contournement, publication, authentification ou accès à une autre destination réseau.

## Sortie attendue

Un objet JSON compact avec le contexte de la requête et une liste bornée de fils ou messages normalisés.
