# WhatsApp — mise en place (SM Core 0.12.0)

Tant que *SM → Réglages → WhatsApp* n'est pas **activé** avec l'identifiant du numéro et le jeton, rien n'apparaît sur le site et les codes de vérification partent par e-mail.

## 1. Ce qu'il faut avant de commencer

- Un **compte Meta Business** (business.facebook.com) au nom de ReuSteel, **vérifié** par Meta (documents de la société : registre du commerce, NIF…). C'est la même vérification que pour Facebook Login.
- Un **numéro dédié** à ReuSteel (mobile ou fixe) qui n'est **pas** utilisé dans l'application WhatsApp : une fois relié à l'API, il ne marche plus dans l'application.
- Un **moyen de paiement** dans le Gestionnaire WhatsApp : Meta facture chaque message livré (tarif de la zone « Reste de l'Afrique » pour les numéros +213).

## 2. Créer l'application et le numéro

1. https://developers.facebook.com → *Mes applications → Créer une application* → type **Business**, reliée au compte Meta Business de ReuSteel.
2. Ajoutez le produit **WhatsApp** → *Démarrage* : choisissez le compte WhatsApp Business, puis **Ajouter un numéro de téléphone** (nom affiché : **ReuSteel**, catégorie, description). Confirmez le numéro par SMS ou appel. Meta valide le nom affiché (souvent sous 1 à 2 jours).
3. Notez l'**Identifiant du numéro de téléphone** (Phone number ID) et l'**Identifiant du compte WhatsApp Business** (WABA ID), affichés dans *WhatsApp → Configuration de l'API*.

## 3. Jeton permanent

Le jeton « temporaire » de la page de démarrage expire en 24 h : créez un **utilisateur système**.
1. *Paramètres de l'entreprise → Utilisateurs → Utilisateurs système → Ajouter* (rôle Admin).
2. *Ajouter des éléments* : l'application et le compte WhatsApp, avec le contrôle total.
3. *Générer un jeton* : application ReuSteel, expiration **Jamais**, autorisations `whatsapp_business_messaging` et `whatsapp_business_management`. Copiez-le (il ne sera plus affiché).
4. Dans l'application : *Paramètres → Général* → copiez la **Clé secrète** (App secret).

## 4. Dans ReuSteel

1. *SM → Réglages → WhatsApp* : collez l'identifiant du numéro, l'identifiant du compte WhatsApp Business, le jeton permanent et la clé secrète ; réglez le **plafond par mois** ; cochez **Activé** ; enregistrez.
2. Cliquez **« Envoyer les modèles à Meta pour validation »** (7 messages × français, arabe, anglais). Meta les valide en général en quelques minutes à quelques heures. Cliquez ensuite **« Actualiser l'état »** : chaque case doit passer à « Approuvé ». Un modèle refusé affiche son motif ; corrigez son texte et renvoyez-le.
3. **Message d'essai** : saisissez votre mobile et cliquez « Envoyer » ; vous recevez un code fictif 123456 sur WhatsApp. L'état devient « Prêt — message d'essai reçu le … ».

## 5. Webhook (STOP et échecs)

1. Dans l'application Meta : *WhatsApp → Configuration → Webhook → Modifier*.
2. **URL de rappel** : l'adresse affichée dans *SM → Réglages → WhatsApp* (bouton « Copier ») — `https://reusteel.com/sm-whatsapp/webhook/`.
3. **Jeton de vérification** : celui affiché juste en dessous (bouton « Copier »). Cliquez « Vérifier et enregistrer ».
4. Abonnez-vous au champ **messages**.

## 6. Formules et suivi

- *SM → Formules* : la case **« Alertes WhatsApp »** est cochée pour les formules payantes et décochée pour la formule gratuite.
- Le compteur du mois (codes, alertes, échecs) est dans *SM → Réglages → WhatsApp* ; un e-mail prévient les administrateurs à 80 % du plafond.
- Pour tout arrêter (incident chez Meta, dépense trop forte) : décochez **Activé**. Les codes repartent par e-mail.
- Videz le cache LiteSpeed après l'activation.
