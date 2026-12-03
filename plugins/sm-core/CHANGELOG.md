# Changelog — sm-core

## 0.16.0 — 2026-12-03 (avec sm-subscriptions 0.8.0 et le thème 0.69.0)

- **Photo de couverture** des entreprises et des professionnels (colonnes `cover_id` et `cover_pos` de `sm_companies`, base v9). `Companies::cover()` → `url`, `pos` (haut / centre / bas), `custom`, `allowed` ; filtre `sm_cover_allowed( true, $company )` (SM Subscriptions : formules qui l'incluent). Sans formule qui l'inclut, la photo du membre est gardée mais la couverture par défaut s'affiche ; elle revient avec une formule qui l'inclut.
- **Couverture par défaut par type** dans *SM → Réglages* (sous les images de profil), dessins ReuSteel livrés dans `assets/covers/` (hangars / charpente soudée) ; `Companies::default_cover_url()`, filtre `sm_default_cover`. Jamais enregistrée dans les comptes.
- Formulaire « Mon entreprise » : `cover[]` (JPG, PNG ou WebP, 5 Mo, enregistrée en WebP), `cover_pos`, `cover_remove` ; l'ancienne photo est supprimée quand elle est remplacée ou retirée. Refus clair si la formule ne l'inclut pas.
- *SM → Comptes*, fiche d'un compte : bloc « Photo de couverture » et **« Retirer la couverture »** (fichier supprimé, journal `admin.cover_removed`), puis le message au membre prérempli « Votre photo de couverture a été retirée ».
- Données du thème : `cover`, `cover_pos`, `cover_custom`, `cover_allowed`, `cover_default`, `cover_id` dans les comptes.

## 0.15.0 — 2026-12-03 (avec sm-subscriptions 0.7.0)

- *SM → Entreprises* devient **SM → Comptes**, avec un onglet par type de compte : Entreprises, Professionnels, Ingénieurs partenaires, Clients (avec leur nombre). La colonne « Activités » n'apparaît que pour les entreprises et les professionnels.
- Fiche d'un compte : lien de retour vers son onglet ; nouveau bloc **« Envoyer un message au membre »** (tous les membres ou le responsable seulement, objet, message). Envoyé au nom de l'équipe de la plateforme (notification `platform.message` sur le site + e-mail), jamais au nom de l'administrateur ; gardé dans l'activité récente (`admin.message_sent`, « Message de l'équipe de la plateforme : « objet » »).
- Points d'accroche pour les autres extensions : `sm_admin_accounts_columns`, `sm_admin_accounts_cell`, `sm_admin_accounts_filters`, `sm_admin_accounts_query`, `sm_admin_company_sections`. `Companies::query()` accepte `ids` et `exclude_ids`.
- Correction : les liens `admin.php?page=sm-companies&id=…` (e-mails aux administrateurs, SM Engineering) ouvraient la liste au lieu de la fiche du compte.

## 0.14.0 — 2026-12-03 (avec sm-products 0.25.0 et le thème 0.68.0)

- **Annonces enregistrées** (`Listings\Saved`, table `sm_saved_listings`, base v8) : le ♥ d'un membre est gardé dans son compte, sur tous ses appareils. Seule une annonce publiée peut être enregistrée ; 200 au plus par membre (les plus anciennes partent).
- `admin-ajax.php?action=sm_saved` : `list` (liste + code de sécurité), `add`, `remove`, `merge` (la liste d'un visiteur, ajoutée à son compte à la connexion). Rien du membre n'est écrit dans les pages (cache LiteSpeed).
- « Retirer » sans JavaScript : `admin-post sm_saved_remove`.
- Une annonce supprimée pour de bon quitte toutes les listes ; un compte supprimé n'en laisse aucune. `Saved::counts()` : combien de membres ont enregistré chaque annonce (jamais qui).

## 0.13.0 — 2026-12-02 (avec le thème 0.67.0)

- **Image de profil par défaut** : un compte professionnel sans photo ou une entreprise sans logo affiche une image ReuSteel (ouvrier au casque / hangar métallique, fichiers `assets/avatars/`) au lieu des initiales. *SM → Réglages* : une image par classe, choisie dans la médiathèque, bouton « Image ReuSteel d'origine ». L'image n'est jamais enregistrée dans les comptes (`logo_id` reste 0) : un changement s'applique à tous tout de suite ; les données structurées (sm-seo) ne l'utilisent pas. Clients et ingénieurs : inchangés.
- `Companies::default_logo_url( $class )`, filtre `sm_default_avatar` ; donnée de compte `logo_default` (true quand l'image affichée est celle par défaut).
- Rappel « Ajoutez votre photo / votre logo » : donnée `photo_reminder` du compte ; « Plus tard » (`admin-post sm_photo_later`, méta `sm_photo_later`) le cache 30 jours.
- **Annuaires** : classement « À la une d'abord » = comptes sponsorisés, puis les derniers inscrits (le niveau de vérification ne compte plus).

## 0.12.1 — 2026-12-01 (avec sm-services 0.4.1)

- **SM → Types et catégories** : champs « Nom (anglais) » et « Description (anglais) » pour les types d'entreprises et les métiers (et les services avec sm-services 0.4.1). Vide : un type de base garde sa traduction anglaise intégrée, un type ajouté affiche son nom français (comme avant). Les comptes existants ne changent pas.

## 0.12.0 — 2026-11-30 (avec sm-subscriptions 0.6.0 et le thème 0.66.0)

- **Alertes et codes WhatsApp** (`WhatsApp\WhatsApp`) par l'API officielle de Meta (WhatsApp Business Platform, Cloud API). Rien n'apparaît sur le site tant que WhatsApp est désactivé ou que les clés manquent.
  - **Code de vérification** (modèle d'authentification `rs_code`, bouton « Copier le code ») pour tout nouveau compte dont le téléphone est un mobile algérien (05, 06, 07) ; « Recevoir par e-mail » reste possible ; si WhatsApp refuse, le même code part par e-mail. Numéro vérifié gardé (`sm_wa_verified`).
  - **Alertes** (modèles « utilité ») sur 6 groupes de notifications : nouvel achat ou offre (`trade.order`, `trade.offer`, `trade.countered`), offre acceptée (`trade.accepted`, `rfq.offer_accepted`), visite (`visit.*`), offre sur une demande de devis (`rfq.offer_received`), nouvelle mission d'ingénieur (`mission.offered`), abonnement (`sub.paid`, `sub.ending`). Un résumé (le sujet de la notification) et un bouton vers la page du compte ; jamais de prix ni de coordonnées. Envoyées après la réponse au navigateur, une par numéro.
  - Seulement pour qui a coché la case (inscription ou *Paramètres*), pas après « STOP », par groupe choisi ; réservées aux formules payantes (filtre `sm_whatsapp_allowed`) sauf la nouvelle mission d'un ingénieur partenaire. L'e-mail est toujours envoyé aussi.
  - Numéro : le téléphone de l'entreprise (profil), sinon celui de l'inscription.
- **SM → Réglages → onglet « WhatsApp »** : Activé / Désactivé, identifiant du numéro, identifiant du compte WhatsApp Business, jeton d'accès et clé secrète de l'application (chiffrés, jamais réaffichés), webhook et jeton de vérification à copier, **plafond mensuel** (alerte e-mail aux administrateurs à 80 % ; au-delà plus d'alertes et codes par e-mail) et compteur du mois (codes, alertes, échecs), tableau des 7 modèles × 3 langues avec leur état chez Meta, cases par message, textes modifiables (FR/AR/EN), « Envoyer les modèles à Meta pour validation », « Actualiser l'état » (aussi chaque jour), message d'essai par l'administrateur seulement.
- **Webhook** `/sm-whatsapp/webhook/` : vérification de Meta (jeton), signature `X-Hub-Signature-256` contrôlée avec la clé secrète de l'application ; échecs de livraison comptés ; « STOP » (ou ARRÊT, توقف) arrête les alertes, « START » les reprend.
- Notifications : action `sm_notification_created( $user_id, $type, $payload, $def )` ; `PhoneVerification::channel( $user_id )` (sms, whatsapp, email), `send_code( $user_id, $force )`.
- Politique de confidentialité : ligne « WhatsApp (Meta) » parmi les destinataires (3 langues), ajoutée une fois au texte déjà enregistré (`Legal::patch_whatsapp()`).
- Tests : `tests/run.php` (223), `tests/e2e-whatsapp.py` (35, API simulée par `tests/fixtures/sm-whatsapp-fake.php`).

## 0.11.0 — 2026-11-30 (avec le thème 0.65.0 et sm-engineering 0.8.2)

- **Inscription et connexion avec Google ou Facebook** (`Accounts\Social`). Adresse de retour fixe, sans préfixe de langue : `/sm-auth/google/` et `/sm-auth/facebook/` (aucune règle de réécriture à recharger ; réponse jamais mise en cache, LiteSpeed compris).
  - Le service ne donne que le nom, l'e-mail et la photo. Un compte déjà lié, ou avec le même e-mail **confirmé** par le service, est connecté tout de suite (et lié). Sinon l'identité attend 30 minutes (cookie + transient) et la page d'inscription devient « Complétez votre compte » : type, activités, wilaya, téléphone, case CGU ; pas d'e-mail ni de mot de passe à saisir. « Pas vous ? » efface l'identité en attente.
  - Compte créé ainsi : contact vérifié (niveau 1) **sans code**, pas de mot de passe tant que la personne n'en crée pas (`sm_social_nopass` ; « Créer un mot de passe » sans l'ancien dans les paramètres ; effacé aussi par « mot de passe oublié »), photo du service en photo de profil si la case est cochée (Google ou Facebook seulement, en https, 4 Mo au plus).
  - Sécurité : état aléatoire lié à un cookie du navigateur, PKCE et nonce pour Google, signature RS256 du jeton d'identité vérifiée avec les clés publiques de Google (cache 6 h), `appsecret_proof` pour Facebook, clés secrètes chiffrées, un compte suspendu reste refusé. Appels HTTP par le filtre `sm_social_http` (tests).
- **SM → Réglages → onglet « Connexion Google / Facebook »** : activer ou désactiver chaque bouton, identifiant et clé secrète (jamais réaffichée), adresse de retour à copier, état (« Désactivé », « Clés manquantes », « Prêt — pas encore testé », « Prêt — testé le … ») et bouton « Tester les clés avec mon compte » (aucun compte créé). Un bouton n'est affiché sur le site que s'il est activé **et** que ses deux clés sont remplies.
- E-mail « Nouvelle inscription avec Google ou Facebook » (`account.registered_social`) : bienvenue sans code pour la personne, alerte à l'administration ; l'e-mail habituel avec le code n'est plus envoyé dans ce cas.
- Politique de confidentialité : deux lignes « Connexion avec Google ou Facebook » (article 2) et « Google ou Facebook » (article 4) en 3 langues ; ajoutées une fois au texte déjà enregistré dans la page (`Legal::patch_social()`), un texte qui parle déjà de Google n'est pas touché.
- Donnée `social` (`ctx` : login, register, engineer) : boutons, identité en attente, `nopass`.
- Tests : `tests/run.php` (214), `tests/e2e-social.py` (35, services simulés par `tests/fixtures/sm-social-fake.php`).

## 0.10.0 — 2026-11-27 (avec le thème 0.63.0 et sm-seo 0.5.1)

- **Conditions générales d'utilisation** (15 articles) et **Politique de confidentialité** (12 articles, loi 18-07 modifiée par la loi 25-11), textes validés le 2026-11-27 en français, arabe et anglais (`data/legal/`). Ils sont écrits une seule fois dans les pages « Conditions générales » et « Confidentialité » créées par le thème ; un texte modifié n'est jamais réécrit.
- **SM → Informations légales** : société, forme juridique, RC, NIF, siège, ville du tribunal, responsable de la publication, e-mail de contact, délégué à la protection des données et son e-mail, n° de récépissé ANPDP, référence de l'autorisation de transfert, hébergeur, version et date des textes. Une case vide n'est pas affichée ; sans nom de société : « ReuSteel » ; sans e-mail : contact@reusteel.com. Élision « tribunaux d'Alger ».
- **Texte des deux pages** modifiable dans l'éditeur de chaque page (Markdown, 3 langues, mots remplacés `{card}`, `{company}`, `{contact_email}`, `{court}`, `{dpo_line}`, `{dpo_email}`, `{anpdp}`, `{transfer}`, `{host}`, liens `[texte](page:clé)`) ; une langue vide affiche le texte français. En arabe, les mots latins et les numéros de loi sont isolés (`<bdi>`).
- **Inscription** : la case obligatoire enregistre dans le compte la version acceptée et sa date (`sm_terms`), visibles dans la fiche de l'utilisateur ; les comptes plus anciens : « pas encore acceptées ». Nouveau message d'erreur : « Cochez la case pour accepter les conditions et la politique de confidentialité. »
- `SM\Core\Content\Markdown` (même règles que SM Guides) ; donnée `legal` (`key` : terms, privacy).
- Tests : `tests/run.php` (204), `tests/e2e-legal.py` (36).

## 0.9.0 — 2026-11-21 (avec sm-products 0.23.0, sm-services 0.4.0 et le thème 0.58.0)

- **Adresses lisibles des annonces** : `/annonce/ipe-200-s275jr-msila-552/`. Le nom est fait **une fois**, à la première publication (colonne `slug` de l'index des annonces, base v7), et ne change plus ; le numéro à la fin trouve l'annonce. `/annonce/552/`, `?id=552` et un ancien nom redirigent en **301** vers l'adresse lisible, dans la langue de la page. Les annonces publiées avant reçoivent leur nom la première fois que leur adresse est demandée (filtre `sm_listing_slug_source`). Brouillon, en attente, au magasin : pas de nom, l'adresse reste `/annonce/{numéro}/`.
- **Photos plus légères** : une photo JPEG envoyée par un champ « photos » du site est enregistrée en **WebP** avec toutes ses tailles (environ 25 à 35 % plus légère) quand le serveur sait l'écrire ; logos, fichiers joints, fiches techniques et anciennes photos inchangés (filtre `sm_core_webp`).
- **Sécurité** : en-têtes `X-Content-Type-Options`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy` (caméra et position pour le site seulement) — filtre `sm_core_security_headers` ; liste des utilisateurs de l'API REST fermée aux visiteurs et pages `?author=` en « introuvable » (les identifiants ne sont plus donnés) ; XML-RPC coupé (filtre `sm_core_xmlrpc`) ; version de WordPress retirée des pages.

## 0.8.6 — 2026-11-18

- Fenêtre de message centrée commune (`assets/js/sm-dialog.js`, `assets/css/sm-dialog.css`, `Support\Dialog`) : `smDialog.open()` (question, action définitive en rouge, réussite qui se ferme seule, avertissement, lignes cliquables) et tout bouton `data-sm-confirm`. Enregistrée pour le site (le thème l'utilise) et chargée sur les pages ReuSteel de l'administration, où les questions et les messages « Enregistré » s'ouvrent aussi au centre.
- Filtre `sm_dialog_auto` (sites de test seulement) : les tests automatiques répondent « oui » et gardent les bandeaux.
- Modèles d'e-mails : « Rétablir le texte par défaut » demande confirmation dans la fenêtre centrée.

## 0.8.5 — 2026-11-18

- E-mails : un paragraphe `[[Libellé|lien]]` devient un bouton (modèles modifiables dans SM → E-mails). Une notification peut nommer son bouton (`button`, par ex. « Voir la demande complète ») au lieu de « Ouvrir ».

## 0.8.4 — 2026-11-15

- Liste des communes remplacée par geoalgeria 2.4.0 : 1 541 communes des 69 wilayas (nouveau découpage, wilayas 59-69 comprises) avec le centre de chaque commune. Noms et codes sous licence MIT ; 323 coordonnées issues d'OpenStreetMap sous licence ODbL 1.0, © OpenStreetMap contributors (`data/communes-NOTICE.txt`).
- `Communes::find()` ignore accents, tirets, apostrophes et casse, et reconnaît le nom arabe ; nouveaux `point()` et `clean()`. Le profil d'entreprise enregistre la commune telle qu'écrite dans la liste.

## 0.8.3 — 2026-11-15

- Liste des 1 541 communes des 58 wilayas (`data/communes.php`, source ouverte « algeria-cities ») et classe `Accounts\Communes` (`of()`, `find()`) ; donnée de thème `communes`. Les wilayas 59-69 (au 1er janvier 2027) n'ont pas encore de liste : la commune y est saisie en texte.

## 0.8.2 — 2026-11-13

- Corrige « Le formulaire a expiré » sur une page servie par le cache (LiteSpeed/CDN) ou restée ouverte longtemps : les pages avec un formulaire ne sont plus mises en cache, et le thème renouvelle le code de sécurité avant l'envoi d'une page ancienne (`admin-ajax.php?action=sm_nonce`).
- Fichiers trop lourds pour le serveur (post_max_size) : message clair avec la taille maximale, au lieu de « formulaire expiré » ou d'une page blanche (nom du formulaire aussi dans l'adresse d'envoi).
- Message « formulaire expiré » reformulé : « La page est restée ouverte trop longtemps : veuillez renvoyer le formulaire. »

## 0.8.1 — 2026-11-12 (Phase 10)

- `Bridge::shape_company` : filtre `sm_company_contacts_visible` ; quand il renvoie faux, téléphone, e-mail et site sont vides et `contacts_hidden` vaut vrai. Les membres du compte et l'équipe les voient toujours.

## 0.8.0 — 2026-11-12

- Troisième langue : anglais (`/en/…`, locale en_US). Les chaînes sources étant en anglais, aucun fichier de traduction n'est nécessaire.
- E-mails : modèles, signature et adresse modifiables aussi en anglais.
- `sm_pick()` et `sm_en()` : les données par défaut (catégories, champs, options, catalogue) s'affichent en anglais grâce à `data/en-content.php` (filtre `sm_en_dictionary`) ; un texte écrit par l'administrateur sans version anglaise reste en français.

## 0.7.3 — 2026-11-12

- Ressource `account` : `badges` (page du tableau de bord => éléments en attente), complétée par le filtre `sm_dashboard_badges` (demandes reçues non lues pour sm-core).

## 0.7.2 — 2026-11-11

- Notifications : page « Notifications » du tableau de bord, lien d'ouverture qui marque la notification comme lue, nombre réglable dans la ressource thème.

## 0.7.1 — 2026-11-11

- Types et catégories : une liste peut afficher un bloc sous son tableau (utilisé pour les services proposés).

## 0.7.0 — 2026-11-11 (Phase 9.2, base v6)

- SM → **Types et catégories** (remplace « Types de comptes ») : types d'entreprise, métiers et listes des autres modules (filtre `sm_term_lists`) avec nom FR/AR, description FR/AR, image, ordre ; masquer ; supprimer avec un élément de remplacement quand des comptes l'utilisent.
- À la une : colonnes `featured_until`, `featured_label` (À la une / Sponsorisé / VIP), `featured_priority` ; réglage dans la fiche entreprise ; filtre `sm_company_featured` pour le futur module d'abonnements ; ressources thème `featured_companies` et `directory`.
- E-mail de bienvenue unique avec le code de vérification (canal e-mail) ; le code est masqué dans le journal des e-mails.
- Fiche admin : les types masqués restent cochables pour un compte qui les a.

## 0.6.1 — 2026-11-11

- Ressource thème `company` : adresse et commune exposées pour le bloc Localisation du profil public.

## 0.6.0 — 2026-11-11 (Phase 9.1 : modèle de comptes)

- Classes de comptes : société (types), professionnel (métiers), client (non public), ingénieur partenaire (créé par SM Engineering).
- Page SM → Types de comptes : libellés FR/AR, masquer, ajouter des types et des métiers.
- Droits : `mission.request`, `mission.work` ; `service.engineering` retiré ; tous les comptes sauf ingénieurs achètent et vendent.
- Logo / photo pour tous les comptes ; ressource thème `account_types` ; annuaire et pages publiques limités aux sociétés et professionnels.
- Migration base v5 des anciens comptes ; `Registration::create_account()` réutilisable.
- Correctif : la langue de la requête est rétablie après un e-mail envoyé dans une autre langue.

## 0.5.0 — 2026-11-08 (Phase 9)

- `Forms::prefill( $values, $target, $message )` : ouvre un formulaire déjà rempli (suggestions de l'assistant IA), lu par le thème comme des valeurs renvoyées ; rien n'est enregistré avant l'envoi.

## 0.4.1 — 2026-11-08 (e-mails : en-tête et signature)

- *SM → E-mails → En-tête et signature* : image d'en-tête (médiathèque) ou bandeau de couleur avec logo, signature (logo, nom, adresse FR/AR, téléphone, e-mail, site web, formule de politesse FR/AR), liens des réseaux sociaux (Facebook, Instagram, LinkedIn, YouTube, TikTok, X, WhatsApp) ; appliqués à tous les e-mails ; aperçu FR/AR. 6 tests ajoutés.

## 0.4.0 — 2026-11-08 (Phase 8.1 : e-mails et journal d'activité)

- *SM → E-mails* : catalogue d'événements (filtre `sm_mail_events`), alerte aux administrateurs immédiate / résumé quotidien / non, confirmation à l'utilisateur, modèles FR/AR modifiables avec variables, aperçu, test, retour au texte par défaut ; e-mails des notifications activables et réécrivables (`notice:{type}`) ; expéditeur, destinataires, langue des alertes, heure du résumé, conservation.
- Envoi commun (`Mail\Mailer`) : mise en page unique (RTL en arabe), en-têtes From et Reply-To, journal des e-mails `sm_mail_log` (statut, erreur, lecture, renvoi ; codes de vérification jamais conservés).
- Résumé quotidien des événements choisis (tâche `sm_mail_hourly`).
- *SM → Journal d'activité* (remplace « Journal d'audit ») : phrases lisibles, groupes, filtres par dates et recherche (nom, e-mail, entreprise, IP), export CSV, connexions réussies rangées sous « Sécurité » ; chaque nouvelle entrée déclenche `sm_audit_logged`.
- Formulaire de contact (`sm_contact`) : validation, limite de 5 messages par heure, alerte avec Reply-To, accusé de réception.
- Base de données version 4 (table `sm_mail_log`). 35 tests ajoutés.

## 0.3.3 — 2026-11-08

- Profil professionnel : années d'expérience (`profile[experience_years]`), exposées au thème (`experience`).

## 0.3.2 — 2026-11-08

- Formulaires : après une erreur, les valeurs imbriquées (lignes d'inventaire, `lines[0][qty]`) sont conservées.
- Capacités `rfq.create` / `rfq.offer` utilisées par SM RFQ (inchangées).

## 0.3.1 — 2026-11-07

- Nom de la plateforme dans les e-mails, le code de vérification et le menu d'administration : `sm_brand_name()` (« ReuSteel » par défaut, suit le Personnalisateur).

## 0.3.0 — 2026-11-07 (Phase 4)

- Index des annonces (`SM\Core\Listings\Index`) : un numéro public par annonce, commun à tous les marchés ; prix, unité, total, date de mise à jour (base v3) ; propriétaire pour les demandes de contact.
- Textes traduisibles des annonces (`SM\Core\Content\Translations`) et fichiers liés avec envoi contrôlé (`SM\Core\Content\Media` : type réel du fichier, taille, nombre).
- Passerelle thème : toutes les valeurs d'un formulaire refusé (`sm_form_old_all`).

## 0.2.0 — 2026-11-07 (complément Phase 2 : carte)

- Emplacement de l'entreprise sur la carte : colonnes `lat`, `lng`, `map_public` (base v2, migration automatique à la mise à jour).
- Centre approximatif des 69 wilayas (`data/wilaya-centres.php`, colonnes `lat`/`lng` de `sm_wilayas`) pour ouvrir la carte sur la bonne wilaya ; jamais écrasé s'il est modifié.
- Validation côté serveur : position numérique, complète et dans les limites de l'Algérie ; refus avec message traduit.
- Position publique seulement si l'entreprise l'autorise (`location` dans la passerelle thème et l'API ; `null` sinon).
- API : `PATCH /me/company` accepte `lat`, `lng` (vides = suppression) et `map_public` ; `/reference/wilayas` renvoie `centre`.
- Passerelle thème : ressources `map` (serveur de tuiles, filtre `sm_map_tiles`) et `wilaya_centres`.
- 103 tests PHP (+16).

## 0.1.0 — 2026-11-07 (Phase 2)

- Comptes : entreprises (classe commerciale ou ingénierie fixée à l'inscription), membres, activités multiples, slugs uniques.
- Permissions : `sm_can()` / `sm_can_explain()`, matrice activité × droit modifiable, niveaux de vérification minimum, filtre d'abonnement, règle stricte « l'ingénierie ne commerce jamais ».
- Inscription, connexion par e-mail ou téléphone, mot de passe oublié, code de vérification à 6 chiffres (e-mail, SMS prêt via filtre).
- Vérification documentaire (RC/NIF/NIS, diplôme/agrément) avec file de modération, documents privés hors du dossier public.
- Langues : arabe sous `/ar/`, français sans préfixe, préférence mémorisée, e-mails dans la langue du destinataire.
- Adresses propres : `/annonce/{id}/`, `/entreprise/{slug}/`, `/compte/{vue}/`.
- Notifications (tableau de bord + e-mail), demandes (contact vendeur, demande de prestation), journal d'audit.
- API REST `sm/v1`, écrans d'administration, 69 wilayas (loi n° 26-06 du 4 avril 2026).
- Traductions fr_FR et ar (174 chaînes). 87 tests PHP, 43 vérifications de bout en bout.
