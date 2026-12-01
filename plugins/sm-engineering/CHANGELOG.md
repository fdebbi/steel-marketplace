# Changelog — sm-engineering

## 0.8.4 — 2026-12-01

- **Types de projet, titres professionnels et spécialités en anglais** : colonne « Anglais » dans les trois tableaux de *SM → Réglages ingénierie* (et case anglaise pour une nouvelle entrée). Traduction anglaise intégrée des entrées de base (première traduction, à relire) ; vide : traduction intégrée pour une entrée de base, sinon le texte français.
- Le site anglais (formulaire de demande d'étude, candidature d'ingénieur, profils, missions) montre ces noms. Le titre enregistré du profil d'ingénieur reste en français, comme avant.

## 0.8.3 — 2026-12-01

- **Services d'ingénierie en anglais** : colonne « Anglais » (titre et prestations, une par ligne dans le même ordre) dans *SM → Réglages ingénierie*, et case anglaise pour un nouveau service. Les 6 services de base ont leur traduction anglaise intégrée (première traduction, à relire). Vide : traduction intégrée pour les textes de base, sinon le texte français.
- Le site anglais (page ingénierie, demande d'étude, missions, profils et e-mails en anglais) montre ces textes ; les demandes déjà faites gardent leur copie et prennent la traduction intégrée de leurs textes de base.

## 0.8.2 — 2026-11-30 (avec SM Core 0.11.0 et le thème 0.65.0)

- Candidature d'ingénieur partenaire avec Google ou Facebook : nom, prénom et e-mail repris du service, pas de mot de passe ni de code e-mail (adresse déjà confirmée) ; photo, documents et vérification par l'administration inchangés.

## 0.8.1 — 2026-11-18

- Administration : les actions sur une mission qui demandent confirmation utilisent la fenêtre centrée de SM Core 0.8.6.

## 0.8.0 — 2026-11-18 (avec le thème 0.42.0 et SM Core 0.8.5)

- Échéances : `Missions::clock()` — 24 h pour répondre à partir de l'attribution, puis le délai de l'ingénieur (`engineer_days`) dès son acceptation ; pour le client, la date de livraison du devis (`quote_days`) fixée au premier démarrage de l'étude (colonne `client_due_at`), qui ne bouge pas si l'ingénieur change. Base v7 : `client_due_at`, `eng_reminded_at`, `eng_late_at`, `study_reminded_at`, `study_late_at`.
- Tâche horaire `sm_engineering_hourly` (`Missions::hourly()`) : rappel à l'ingénieur 4 h avant la fin des 24 h et 3 jours avant la fin de l'étude ; à la fin des 24 h la plateforme est prévenue (« Délai dépassé — changer ? »), sans retrait automatique : l'ingénieur peut encore accepter ; étude en retard : ingénieur et plateforme prévenus. Chaque alerte part une seule fois.
- E-mails courts : alerte « Demande d'étude » à la plateforme (référence, projet, missions, lieu, bouton « Voir la demande complète ») et mission proposée à l'ingénieur (missions, lieu, honoraires, délai, « Répondez avant le … », même bouton). Ni position exacte ni fichiers dans les e-mails. Nouvelles variables `{lieu}` et `{echeance}`. Nouveaux événements e-mail : réponse en retard, étude en retard.
- Administration : colonne « Échéance » (« Réponse : délai dépassé — changer ? », « Ingénieur 11 j », « Client 15 j », retards en rouge) ; page de la mission : échéances, schéma indicatif et carte de l'emplacement (OpenStreetMap) en plus des réponses et des fichiers.
- Le schéma indicatif (`assets/js/study-sketch.js`) et ses textes (`Brief::sketch_i18n()`) viennent du thème ; script `sm-study-sketch` enregistré pour le site et l'administration.
- Données du thème : `clock` dans les missions du client et de l'ingénieur.

## 0.7.0 — 2026-11-15 (avec le thème 0.40.0)

- `Brief` : couverture (`roofing`) et bardage (`walls`, `wall_h`, `walls_top`) séparés ; portes par côté (`d_front` / `d_back` avec les travées, `d_left` / `d_right` : 1 centrée ou 2 réparties, largeur et hauteur) ; niveaux un par un (`floors` : hauteur et usage) ; commune obligatoire vérifiée dans la liste de la wilaya (texte libre pour les wilayas sans liste) ; position facultative sur la carte (en Algérie).
- Lignes affichées, chiffres (hauteur totale, surface de planchers), reprise dans le suivi mis à jour ; les demandes plus anciennes restent lisibles.
- La position est donnée au thème (`need.location`) pour la carte de la page de l'étude.

## 0.6.0 — 2026-11-15 (avec le thème 0.39.0)

- Nouvelle classe `Brief` : les 3 parties (étude, suivi, expertise), la forme du bâtiment selon le type de projet (portiques, niveaux, libre), les listes de choix, la vérification des réponses (bornes, faîtage ≥ poteaux, rail et mezzanine sous les poteaux, mezzanine dans le bâtiment), les lignes affichées, les chiffres calculés (surface, volume, pente, portiques) et le titre automatique.
- Table `sm_missions` : colonnes `part` et `brief` (JSON) — base v6.
- Une demande = une partie ; seuls ses services sont gardés. Suivi et expertise prennent leur service et toutes ses prestations par défaut.
- Suivi après une étude livrée (`?from=`) : reprend la géométrie de l'étude du même client et indique sa référence.
- Expertise : 2 photos minimum, sauf depuis une annonce de la plateforme.
- Le besoin est montré au client, à l'ingénieur et dans l'administration.

## 0.5.0 — 2026-11-13 (avec le thème 0.30.0)

- Profil verrouillé pendant la vérification de la candidature par la plateforme.
- Après validation, toute modification du profil (nom, prénom, wilaya, type, nom du BET, titre, spécialité, expérience, services, présentation, photo) est une demande : le profil validé reste utilisé jusqu'à la décision. L'administrateur voit la comparaison avant / après, approuve ou refuse avec un motif ; l'ingénieur est prévenu. Une demande à la fois, annulable.
- Libres, sans approbation : disponibilité, téléphone mobile, mot de passe, langue.
- Disponibilité : action immédiate `sm_engineer_available` (ingénieurs validés).
- Photo ou logo obligatoire à la candidature.
- E-mail à l'administrateur pour chaque demande de modification ; journal d'audit.
- Base v5 (demande en attente, motif du dernier refus). 141 tests PHP, 98 vérifications de bout en bout.

## 0.4.0 — 2026-11-13 (avec le thème 0.29.0)

- Candidature d'ingénieur partenaire en 5 étapes : nom et prénom séparés ; « Ingénieur indépendant » ou « Bureau d'études (BET) » (même compte, nom du bureau) ; titre professionnel et spécialité en listes (avec « Autre (à préciser) ») ; années d'expérience ; services ; présentation. Établissement et année du diplôme supprimés.
- Listes des titres et spécialités modifiables (FR/AR, masquer, ordre, ajout) dans Réglages ingénierie ; « Autre » toujours en dernier.
- Documents tous obligatoires : diplôme, pièce d'identité ; « Agrément de BET (MHUV, en cours de validité) » pour un BET.
- Vérification de l'adresse e-mail par code à 6 chiffres avant la création du compte (`sm_eng_code`, `sm_eng_check`) : code haché, valable 10 minutes, nouveau code après 45 s, 5 essais, 8 codes par heure et par connexion. Le compte créé a son contact vérifié.
- Base v4 (type de partenaire, nom du BET, titre, spécialité). Les candidatures existantes gardent leur établissement et leur année.
- 129 tests PHP, 87 vérifications de bout en bout.

## 0.3.0 — 2026-11-13 (avec sm-subscriptions 0.2.0 et le thème 0.28.0)

- Demande d'étude : plusieurs services d'ingénierie dans une seule demande ; toutes les prestations d'un service coché sont cochées par défaut. Type de projet obligatoire (industriel, hangar de stockage, agricole, élevage, commercial, bureaux, équipement public, habitation, autre), liste modifiable FR/AR dans les réglages. Champ « Budget indicatif » supprimé.
- Offre : un prix HT par service ; TVA selon le taux des réglages de paiement (TTC si TVA, sinon HT) ; total et avance calculés automatiquement (30 % par défaut, réglable, modifiable sur chaque offre).
- Offre détaillée envoyée au client (services, prestations, montants, total, avance, solde, délai) ; valable 15 jours ; rappel la veille de l'expiration.
- Acceptation : le client est dirigé vers le paiement de l'avance (commande SM Subscriptions : virement, CCP, BaridiMob, preuve, vérification, facture). « Complétez votre paiement pour lancer les services demandés » tant qu'elle n'est pas reçue ; pas d'ingénieur avant l'avance.
- Tâche quotidienne : rappel au client et e-mail à l'administrateur si l'avance n'est pas payée 3 jours après l'acceptation ; annulation automatique (client et administrateur prévenus) si elle n'est pas payée à la fin de l'offre.
- Solde demandé à la livraison : les documents ne sont téléchargeables qu'une fois le solde reçu.
- Administration : tableau des montants, commandes liées, boutons « Enregistrer l'avance reçue » / « Enregistrer le solde reçu » (espèces…). Réglages : avance (%), rappel après (jours), types de projet.
- Base v3 (services, type de projet, HT, TVA, avance, dates de paiement et de rappel) ; les offres envoyées avant 0.3.0 gardent l'ancien fonctionnement.
- 116 tests PHP, 75 vérifications de bout en bout.

## 0.2.0 — 2026-11-13

- Services d'ingénierie : 6 services par défaut (Études et Conception, Note de Calcul, Dessin et Modélisation 2D/3D, Expertise et Inspection Technique, CCTP/DQE/BPU, Suivi et Assistance Technique) avec leurs prestations en français et en arabe.
- Réglages ingénierie : tableau des services — titre FR/AR, image (médiathèque), prestations une par ligne FR/AR, ordre, actif ; ajout d'un service. Remplace le tableau « Types d'étude ».
- Demande d'étude : choix d'un service et d'au moins une prestation ; prestations copiées avec la demande (nouvelle colonne, base v2), visibles par l'administrateur, le client, l'ingénieur et dans l'e-mail à la plateforme.
- Ingénieurs partenaires : « Services proposés » au lieu de « Spécialités » ; e-mails de candidature mis à jour.
- Liste publique des ingénieurs désactivée par défaut (et à la mise à jour) ; l'ingénieur préféré n'est proposé dans le formulaire que si la liste est publique.
- Anciens types d'étude gardés cachés pour les anciennes missions et profils.
- 99 tests PHP, 64 vérifications de bout en bout, 343 chaînes traduites.

## 0.1.1 — 2026-11-11

- Profil partenaire : la photo enregistrée s'affiche avec Remplacer / Supprimer.

## 0.1.0 — 2026-11-11 (Phase 9.1)

- Candidature d'ingénieur partenaire (compte séparé) : profil, diplôme, spécialités, expérience, photo, documents privés ; validation, refus motivé, suspension par l'administrateur.
- Liste publique des ingénieurs validés, sans coordonnées ; bouton « Demander une étude » avec l'ingénieur en préférence.
- Demandes d'étude envoyées à la plateforme ; devis fixé par l'administrateur ; acceptation par le client ; attribution à un ingénieur avec honoraires internes ; acceptation ou refus par l'ingénieur ; livrables, vérification, livraison, clôture ; paiement des honoraires.
- Tableau de bord ingénieur : vue d'ensemble, missions, facturation, dossiers et plans, profil partenaire.
- Fichiers privés à liens signés ; deux fils de messages séparés (client ↔ plateforme, ingénieur ↔ plateforme).
- Notifications, alertes e-mail et journal d'activité ; types d'étude modifiables (FR/AR).
- 86 tests PHP, 59 vérifications de bout en bout, 332 chaînes traduites.
