# Changelog — sm-products

## 0.25.0 — 2026-12-03 (avec sm-core 0.14.0, thème 0.68.0)

- Donnée `saved_listings` : les cartes des annonces enregistrées du membre (tous marchés), la dernière enregistrée d'abord, avec `saved_at` et `unavailable` (`sold`, `expired`, `other`) ; filtre `show` (`available` | `gone`) et nombres.
- `my_products` : `saved_count` par annonce (nombre de membres qui l'ont enregistrée). `Products::by_listings()`.

## 0.24.1 — 2026-11-26 (avec sm-seo 0.3.1, thème 0.60.1)

- Fiche d'une annonce : quand son type a moins de 3 annonces dans la wilaya, le lien mène à la page de tout le marché dans la wilaya (si elle en a au moins 3). `landing` reçoit `scope` (`type` | `market`).

## 0.24.0 — 2026-11-25 (avec sm-seo 0.3.0, thème 0.60.0)

- **Pages « type × wilaya »** (`Landing`) : `/produits/profiles/msila/` (un type d'un marché dans une wilaya) et `/reemploi/msila/` (tout un marché dans une wilaya). Vrais chiffres seulement : nombre d'annonces, poids, fourchette des prix demandés au kilo (à partir de 3 annonces avec un prix), dernière mise à jour, tailles proposées (pages du catalogue), même type dans les autres wilayas, autres types de la wilaya.
- Une page n'est donnée aux moteurs de recherche qu'à partir de **3 annonces publiées** (`Landing::MIN`) ; nom de la wilaya en lettres latines, le même dans les 3 langues. Donnée `landing`, variables `sm_lcat` / `sm_lw`.
- Fiche d'une annonce : `landing` (lien « N annonces de ce type à M'Sila » quand la page existe).

## 0.23.1 — 2026-11-21

- Donnée `listings` : argument `silent` — la lecture des annonces d'une page du catalogue n'est pas comptée comme une recherche dans le Rapport Business.

## 0.23.0 — 2026-11-21 (avec sm-core 0.9.0)

- Nom de l'adresse lisible d'une annonce, donné à sm-core à la première publication : désignation et nuance pour l'acier neuf du catalogue (« IPE 200 S275JR »), titre français du vendeur pour le réemploi et les bâtiments, puis la wilaya. Les annonces publiées avant le reçoivent la première fois que leur adresse est demandée.

## 0.22.1 — 2026-11-21

- **Vrais chiffres de l'accueil** (donnée `stats`) : annonces en ligne de tous les marchés, comptes vendeurs actifs (entreprises et professionnels), acier proposé au réemploi (kg), wilayas ; gardés une heure. Avant, aucune extension ne les fournissait et l'accueil montrait les chiffres de démonstration du thème.

## 0.22.0 — 2026-11-20 (pour sm-insights 0.1.0)

- Action `sm_products_searched( { market, family, designation, q, wilaya } )` à la première page d'une recherche du catalogue (type, dimension ou texte) : sm-insights la compte pour le Rapport Business, sans savoir qui cherche.

## 0.21.0 — 2026-11-20

- Article gardé **en stock seulement** : le prix est facultatif (demandé au moment de publier).
- Publier depuis le magasin (`republish` depuis `stock`) : refus tant qu'il manque le prix ou les photos demandées par le marché (`Form::missing_to_publish()`), avec « ouvrez-le avec Modifier ».

## 0.20.0 — 2026-11-19 (pour sm-stock 0.1.0)

- Nouveau statut `stock` : article dans le magasin du vendeur, invisible des acheteurs.
- Formulaire : intention `stock` (« Garder en stock seulement ») — sans minimum de photos, limite par le filtre `sm_products_stock_limit( $reason, $company, $weight, $product )`, retour vers le Magasin (neuf ou réemploi).
- Action `to_stock` (depuis publié, en attente, en pause, brouillon, expiré) ; « Publier » et « Supprimer » acceptés depuis `stock` ; la publication depuis le stock notifie `product.published`.

## 0.19.0 — 2026-11-19

- `CuttingMarket` : offres du marché pour l'optimiseur de découpe (sm-weight-engine 0.5.0), filtre `sm_cutting_market_offers`. Annonces publiées des marchés neuf et réemploi (lignes d'inventaire comprises) pour une section : nuance, état, wilaya, ce qui peut être acheté (au détail ou en lot entier, selon les mêmes règles que « Acheter »), vendeur et lien. Les annonces du compte de l'utilisateur sont exclues.

## 0.18.3 — 2026-11-18

- Administration : la suppression d'une annonce demande confirmation dans la fenêtre centrée de SM Core 0.8.6.

## 0.18.2 — 2026-11-15

- Commune enregistrée telle qu'écrite dans la liste de la wilaya (sm-core 0.8.4). Sans position précise, `map_area` est le centre de la commune (zoom 12) quand elle est connue, sinon la wilaya.

## 0.18.1 — 2026-11-15

- « Mes annonces » par marché : `count_by_status()` accepte un marché, nouveau `count_by_market()` ; la donnée `my_products` renvoie `markets` et `market`.

## 0.18.0 — 2026-11-15

- Catégorie « Boulonnerie » (boulons, tiges filetées, écrous, rondelles, tiges d'ancrage) : diamètre, longueur, classe, finition, précontraint ; titre généré (« Boulons M16 × 60 · 8.8 · Galvanisé à chaud ») ; vente à la pièce ou au kg. Champs partagés avec sm-reuse (`data/bolt-fields.php`), affichés en boutons (`chips`).
- Marché avec `piece_rows` (réemploi) : une dimension en plusieurs longueurs (`rows[i][length|qty]`) ou formats de tôle (`rows[i][length|width|qty]`), enregistrés comme lignes d'inventaire ; ou au poids total. Titre avec le nombre de barres ou de morceaux.
- `min_photos` par marché ; statut `grouped` (produit dans un lot) ; actions `sm_products_status_changed` et `sm_products_deleted` ; filtre `sm_products_unpublished_kinds`.

## 0.17.0 — 2026-11-15

- Tôles : type de tôle obligatoire, épaisseur et format choisis dans les valeurs courantes (ou saisis), trous d'une tôle perforée, poids d'une feuille donné par le vendeur (« poids réel »), titre généré avec le type (« Tôle larmée 3/5 · 1 × 2 m »). Les tôles publiées avant restent des tôles noires.
- Fiche : désignation, épaisseur (3/5), trous et poids d'une feuille pour les tôles.
- « Autre dimension » (`section = custom`) avec les cotes saisies, pour les familles qui ont maintenant une liste.

## 0.16.0 — 2026-11-14

- Donnée de thème `account_stock` : annonces en ligne du compte, leur poids, leur valeur, leurs vues, par marché (Vue d'ensemble).

## 0.15.0 — 2026-11-14

- Barres entières : `Stock::options()` donne aussi le poids d'une barre (`bar_kg`), sa longueur et le prix au kg, pour compter en barres sur la page.
- Fiche : `sheet_slide` (le dessin et la fiche de la section restent dans la galerie quand il y a des photos : en premier pour l'acier neuf, en dernier pour le réemploi) et `qty_mode`.

## 0.14.0 — 2026-11-14

- Achat de pièces de l'inventaire : `Stock::pick_lines()` (une entrée par élément, profilé et longueur), `Stock::check()` et `Stock::take()` acceptent les pièces choisies ; le poids vient des tables de profilés, les pièces vendues quittent l'inventaire, l'annonce est vendue quand il est vide. Filtres `sm_products_stock_options` et `sm_products_stock_row` pour les extensions de marché.
- Action `sm_products_price_input` : une extension de marché prépare les champs de prix avant leur contrôle (utilisée par SM Buildings 0.4.0).
- La vente en lot est permise pour tous les bâtiments (montés aussi).
- Fiche : `map_area` (centre approximatif de la wilaya) quand la position exacte n'est pas visible par le visiteur.
- Tests : 82 (inchangés) ; les nouveaux cas sont dans les tests de SM Buildings.

## 0.13.0 — 2026-11-14

- Filtre `sm_products_form_state` (et donnée de thème `product_form_state`) : un plugin de marché complète les valeurs du formulaire de publication avant l'affichage (sm-buildings : éléments proposés à partir des dimensions).

## 0.12.1 — 2026-11-14

- Carte de l'annonce : l'acheteur dont une visite a été acceptée garde la position exacte sans limite de temps (avant : jusqu'à 2 jours après la visite). Il la perd s'il annule sa visite ou si le vendeur la refuse ensuite. Une visite passée depuis plus de 2 jours laisse toujours demander une nouvelle visite.

## 0.12.0 — 2026-11-13

- Lieu de l'annonce : colonnes `commune`, `address`, `lat`, `lng`, `map_public` (base v8). Position validée par sm-core (en Algérie). Filtre `sm_products_location_required` (obligatoire pour un marché).
- Demandes de visite (`Visits`, table `sm_product_visits`) : demande avec date et heure (dans le futur, 3 mois au plus, une seule demande ouverte par annonce), réponse du vendeur (accepter, refuser, proposer une autre date), réponse de l'acheteur (confirmer, annuler). Proposées pour les ventes en lot et les marchés qui le demandent (filtre `sm_products_visits`).
- Position exacte donnée seulement : au vendeur et à l'équipe ; à tous si le vendeur a rendu la carte publique ; sinon à l'acheteur dont la visite est acceptée, jusqu'à 2 jours après la visite.
- Notifications et e-mails : `visit.requested`, `visit.accepted`, `visit.refused`, `visit.proposed`, `visit.confirmed`, `visit.cancelled`. Pastille « Demandes de visite » du tableau de bord.
- Filtre `sm_products_generated_title` : un marché compose le titre de ses annonces. L'aperçu renvoie le titre et les valeurs calculées (`summary.specs`).

## 0.11.0 — 2026-11-13

- `Facets::get( market, category, family )` (ressource `listing_facets`) : onglets des types avec leur nombre d'annonces en ligne, filtres propres au type choisi construits sur les valeurs réellement utilisées.
- Nouveaux filtres de recherche : désignation exacte, poids minimal, mode de vente (lot / détail), champs à liste des catégories (`spec[clé]`).
- 9 tests PHP de plus.

## 0.10.0 — 2026-11-13 (base v7)

- Publication directe : la vérification avant publication est désactivée par défaut (aussi pour les clients particuliers et les modifications d'annonces en ligne). À la mise à jour, le réglage est désactivé et les annonces en attente sont publiées. La vérification reste disponible dans les réglages.
- E-mail immédiat aux administrateurs pour chaque annonce publiée et chaque modification par son vendeur, avec le lien vers l'administration.
- Suppression d'une annonce par l'administrateur avec un motif obligatoire, envoyé au vendeur (notification et e-mail), journalisée.
- Filtres de recherche : vendeurs vérifiés (niveau 2), surface minimale et hauteur minimale des bâtiments.
- `Stock::options()`, `check()`, `take()` : ce qu'un acheteur peut commander (lot, barres entières, kg, pièces, m², mètres) et retrait du stock à l'acceptation d'une commande (SM Trade).

## 0.9.0 — 2026-11-12

- Indice des prix (SM → Produits → Indice des prix) : calcul automatique de la moyenne activable ou non, seuils réglables (annonces par semaine, semaines nécessaires), tableau des dernières semaines pour choisir les seuils.
- Prix de référence saisis par l'administrateur (date, prix au kg, source facultative) : chaque date ajoute un point, une nouvelle saisie à la même date la corrige, suppression possible ; journalisé. Affichés quand le calcul automatique est désactivé ou n'a pas encore assez d'annonces.
- `PriceTrend::summary()` renvoie `mode` (auto / manual / none), `points` { date, value }, `last`, `last_date`, `change`, `source`, `reuse`.
- 11 tests PHP de plus.

## 0.8.0 — 2026-11-12 (Phase 10, base v6)

- Colonnes `bumped_at`, `featured_until`, `urgent_until` ; statut `paused` (mis en pause par la formule, republiable).
- Tri : annonces à la une d'abord, puis date de remontée ou de publication.
- `Products::online_totals()`, `online_oldest_first()`, `boost()` ; filtre `sm_products_publish_limit` appelé à la publication et à la republication.
- Presenter : `is_featured`, `is_urgent`, `featured_until`, `urgent_until`.

## 0.7.1 — 2026-11-12

- `section_sheet` (dimensions, aire, poids au mètre, norme) dans les données d'une annonce sans photo ; fichiers du dessin refaits automatiquement quand la version des fichiers change.

## 0.7.0 — 2026-11-12 (base v5)

- Produits neufs calculés (catégories de type « engine » du marché des produits) : titre généré « type et dimension · nuance · longueur » en français et en arabe (« IPE 200 · S275JR · 12 m » / « … · 12 م ») ; sans longueur quand le produit est vendu au poids ; un titre saisi est ignoré. Les annonces existantes gardent leur titre jusqu'à leur prochaine modification.
- Photos facultatives pour ces produits : la colonne `drawing` (base v5) garde la clé du dessin de la section ; l'annonce affiche `image` = dessin SVG, `image_drawing`, `share_image` = PNG.

## 0.6.0 — 2026-11-12

- `PriceTrend` : prix moyen demandé au kg des profilés laminés (IPE, HEA, HEB, HEM, IPN, UPN, UPE, cornières), semaine par semaine, à partir des annonces mises en ligne (vendues, en pause ou expirées comprises ; brouillons, en attente et refusées exclues). Une semaine compte avec au moins 5 annonces ; la courbe exige au moins 4 semaines. Mis en cache une heure, vidé à chaque enregistrement ou changement de statut.
- Ressource du thème `price_trend` : `points`, `last`, `change`, `reuse`.

## 0.5.1 — 2026-11-12

- Données en anglais (via `sm_pick`, sm-core 0.8.0).

## 0.5.0 — 2026-11-11 (base v4)

- Mode de vente : détail (kg / pièce), lot complet ou les deux ; prix du lot vérifié (pas au-dessus du total au détail) ; hangars démontés vendables aussi à la pièce. Les anciennes annonces « prix du lot » passent en « lot complet ».
- Modification d'une annonce publiée : prix, mode de vente et quantités tout de suite ; textes, photos, fiches et données techniques en attente de validation, l'ancienne version restant en ligne (onglet « Modifications à vérifier », publier / refuser avec motif).
- L'administrateur modifie le titre, la description, les photos et les fiches d'une annonce avec un motif ; le vendeur reçoit une notification et un e-mail avec le motif et la liste des changements.
- Une annonce déjà en ligne garde sa date de publication quand elle est modifiée.

## 0.4.0 — 2026-11-11 (Phase 9.1)

- Comptes client : annonces toujours vérifiées (réglable), nombre d'annonces en ligne limité (5 par défaut, réglable), vendeur affiché « Particulier » sans lien public.

## 0.3.1 — 2026-11-08 (Phase 8.1)

- E-mails (avec sm-core 0.4.0) : événements « nouvelle annonce publiée » et « nouvelle annonce en attente de vérification » (alerte aux administrateurs, confirmation au vendeur, modèles FR/AR), phrases et liens du journal d'activité.

## 0.3.0 — 2026-11-07 (Phase 6 : types de catégorie ouverts aux marchés)

- Un marché peut ajouter son propre type de catégorie (filtre `sm_products_kinds`, action `sm_products_spec_kind_{type}`) ; `Spec::lines()` est public pour qu'il réutilise l'inventaire pesé par le moteur.
- Lignes d'inventaire avec type d'élément quand le marché en définit (`line_elements`) ; nombre de lignes réglable (`sm_products_max_lines`).
- Colonne `variant` (base v3) : monté / démonté pour les bâtiments, filtre `mode`.
- Prix au m² calculé quand la quantité est une surface ; filtre `sm_products_listing` sur la forme « annonce » ; champs de marché masquables dans les caractéristiques (`row => false`) ; valeurs de formulaire filtrables (`sm_products_form_values`).
- Une recherche sur les trois marchés est désormais servie entièrement par le moteur.

## 0.2.0 — 2026-11-07 (Phase 5 : moteur multi-marchés)

- `sm-products` devient le moteur d'annonces acier de plusieurs marchés : chaque annonce et chaque catégorie portent un marché (`products` par défaut). D'autres extensions ajoutent le leur par le filtre `sm_products_markets` (sm-reuse ajoute `reuse`) ; un marché définit sa permission, son échelle d'état et ses champs communs.
- Deux nouveaux types de catégorie : **inventaire** (`lines` : une ligne par profil et longueur, jusqu'à 30, chaque ligne calculée par SM Weight Engine) et **lot au poids** (`weight` : poids pesé ou estimé, champs propres).
- Unité de prix « lot » (prix du lot entier, avec équivalent au kg).
- État (`item_condition`) et champs du marché (`attrs`) contrôlés côté serveur ; filtre `sm_products_spec_check` pour les règles d'un marché.
- Recherche : plusieurs marchés à la fois, filtres état, longueur minimale (plus longue pièce) et nombre minimal de pièces ; recherche dans toutes les tailles d'un inventaire.
- Fiche : tableau d'inventaire (`elements`), lignes état et champs du marché, filtre `sm_products_listing_detail`.
- Admin : filtre et colonne marché, catégories groupées par marché. REST : paramètre `market`.
- Base v2 : colonnes `market`, `item_condition`, `attrs`, `inventory` (le mot `lines` est réservé en MySQL).
- Traductions : 130 chaînes. Tests : 40 PHP (fixtures d'entreprises corrigées : deux tests passaient sans entreprise valide).

## 0.1.0 — 2026-11-07 (Phase 4)

- Catégories : profilés, tubes, tôles, fers plats et barres (données et poids de SM Weight Engine), toiture et bardage, pièces de finition, autres ; noms, unités et champs modifiables dans wp-admin.
- Formulaire de publication par catégorie avec résumé en direct (poids, nombre de barres, total, prix au kg équivalent) calculé par le serveur ; quantité en barres ou en poids total ; poids théorique ou pesé (contrôle d'écart) ; photos et fiches techniques PDF conservées en cas d'erreur.
- Modération avec motif, notifications (soumis, publié, à modifier, expiré), expiration quotidienne.
- Index des annonces de sm-core : numéro public commun à tous les marchés ; propriétaire pour les demandes de contact.
- Liste publique filtrée, fiche produit (schéma, caractéristiques, documents), « Mes annonces ».
- API REST publique `sm/v1/products`. Traductions fr_FR et ar (118 chaînes). 38 tests PHP, 25 vérifications navigateur.
