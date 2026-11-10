# Règles de l'outil uploadImage

- Utiliser cet outil uniquement lorsque l'utilisateur demande explicitement d'héberger ou de publier une image.
- Prévenir l'utilisateur que toute personne disposant de l'URL pourra lire l'image.
- Envoyer les octets originaux encodés en base64, ou une data URL `image/*;base64,...`; ne jamais réduire, redimensionner, convertir ni recomprimer l'image avant l'appel.
- Ne jamais envoyer de secret, document confidentiel ou donnée personnelle sensible sans confirmation explicite de l'utilisateur.
- Les formats acceptés sont GIF, JPEG, PNG, WebP et AVIF, dans la limite configurée par le serveur.
- Retourner l'URL fournie par l'outil et conserver l'empreinte SHA-256 si une vérification d'intégrité est utile.
