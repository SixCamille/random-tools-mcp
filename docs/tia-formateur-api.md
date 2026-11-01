# API formateur Intelligence Academy

Cette documentation décrit l'API TIA de lecture utilisée par les outils déclarés dans `tools/tia/`. Les consignes conversationnelles et la logique d'accès sont volontairement séparées : les scripts imposent l'hôte, les routes et les paramètres autorisés; les règles d'usage sont dans `tools/tia/rules.md`.

## Connexion

- Base fixe : `https://www.the-intelligence-academy.com/api/formateur-agent`
- Authentification : `Authorization: Bearer $TIA_FORMATEUR_TOKEN`
- Le token reste dans l'environnement et ne doit jamais être écrit dans le dépôt.
- Collections : `{ "data": [], "count": 0, "next_cursor": null, "complete": true }`.
- `complete: false` avec `next_cursor` impose de rappeler la même route avec `cursor`.
- Codes utiles : `401` authentification, `403` dossier non assigné, `404` absent, `503` indisponibilité temporaire à retenter.

## Routes exposées

| Outil MCP | Route TIA | Usage |
|---|---|---|
| `getTiaIndex` | `GET /index` | Dossiers et apprenants assignés |
| `getTiaDossier` | `GET /dossiers/{dossier_id}` | Briefing, contexte, programme, progression et sessions |
| `getTiaCrm` | `GET /dossiers/{dossier_id}/crm` | Appels de vente et messages antérieurs |
| `getTiaSessions` | `GET /dossiers/{dossier_id}/seances` | Enregistrements et comptes-rendus des séances passées |
| `getTiaPlanning` | `GET /planning` | Séances du formateur |
| `getTiaModules` | `GET /elearning/modules` | Bibliothèque e-learning |
| `getTiaModule` | `GET /elearning/modules/{module_id}` | Leçons, transcripts et guides d'un module |
| `getTiaKitPiece` | `GET /kit?piece={id}` | Une pièce autorisée du kit de slides, renvoyée dans `piece` |

Les schémas d'entrée exacts sont définis dans `tools.json`. Les réponses sont filtrées sur les champs racine documentés, les chaînes volumineuses sont bornées et la sortie totale est limitée à 768 Kio.

## Préparer une séance

1. Trouver le dossier avec l'index.
2. Lire le dossier, les séances enregistrées et, si nécessaire, le module courant indiqué par `programme.parcours`.
3. Résumer ce qui est vu, les blocages connus, la prochaine étape annoncée et les devoirs sans rien inventer.
4. Ancrer le plan sur les projets et objectifs concrets du contexte client.
5. Construire le deck dans cet ordre : quiz d'ouverture, théorie strictement nécessaire, exercice pratique, devoirs.

Une séance dure normalement au moins deux heures et privilégie la pratique sur le cas métier réel. Le programme reste une trame adaptable au besoin constaté.

## Kit de slides

Les identifiants autorisés sont : `deroule-seance`, `skill-slides`, `lib-slides-python`, `exemple-deck`, `verif-slides`, `illustrer-facultatif`.

Lire entièrement `skill-slides`, puis `exemple-deck`, avant d'écrire le script du deck. Le script doit importer la librairie fournie et le fichier `.pptx` final doit passer `verif-slides.py` avec un chemin absolu. L'illustration est facultative et ne doit pas bloquer la génération en l'absence de `SERPER_API_KEY`.
