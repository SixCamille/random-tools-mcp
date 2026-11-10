# Règles de l'outil listImages

- Utiliser cet outil pour retrouver les images actuellement hébergées par le serveur.
- La liste est paginée : utiliser `nextCursor` comme `cursor` tant que `hasMore` vaut `true`.
- Ne jamais présenter une URL comme privée : toute personne qui la possède peut lire l'image.
- Ne pas demander une nouvelle page si les résultats déjà obtenus suffisent à la demande de l'utilisateur.
