# Connexion avec Google et Facebook — mise en place (SM Core 0.11.0)

Les boutons « Continuer avec Google » et « Continuer avec Facebook » n'apparaissent sur le site que lorsqu'ils sont **activés** et que leurs **deux clés** sont remplies dans *SM → Réglages → Connexion Google / Facebook*. Cette page donne aussi les adresses de retour à copier (bouton « Copier ») :

- Google : `https://reusteel.com/sm-auth/google/`
- Facebook : `https://reusteel.com/sm-auth/facebook/`

## Google (≈ 15 minutes)

1. Ouvrez https://console.cloud.google.com avec le compte Google de ReuSteel et créez un projet « ReuSteel ».
2. *API et services → Écran de consentement OAuth* (« Google Auth Platform ») :
   - type d'utilisateurs **Externe** ;
   - nom de l'application **ReuSteel**, e-mail d'assistance, logo (carré, 120 × 120 px) ;
   - domaine autorisé `reusteel.com` ; page d'accueil `https://reusteel.com/` ; règles de confidentialité `https://reusteel.com/confidentialite/` ; conditions d'utilisation `https://reusteel.com/conditions-generales/` ;
   - accès demandés : seulement `openid`, `email`, `profile` (aucune vérification lourde de Google n'est alors nécessaire) ;
   - **Publier l'application** (passer de « Test » à « En production »), sinon seuls les comptes de test peuvent se connecter.
3. *Identifiants → Créer des identifiants → ID client OAuth* : type **Application Web**, nom « ReuSteel site », **URI de redirection autorisé** : `https://reusteel.com/sm-auth/google/` (exactement, avec la barre finale).
4. Copiez l'**ID client** et le **Code secret du client** dans *SM → Réglages → Connexion Google / Facebook*, cochez **Activé**, enregistrez.
5. Cliquez **« Tester les clés avec mon compte »** : l'état devient « Prêt — testé le … ».

## Facebook (plus long : Meta vérifie l'entreprise)

1. https://developers.facebook.com → *Mes applications → Créer une application* → cas d'usage **« Authentifier et demander des données aux utilisateurs avec Facebook Login »**.
2. *Paramètres → Général* : nom ReuSteel, e-mail de contact, icône, URL de la politique de confidentialité `https://reusteel.com/confidentialite/`, conditions `https://reusteel.com/conditions-generales/`, catégorie « Business », **URL de suppression des données** : `https://reusteel.com/contact/` (instructions : demande par le formulaire de contact).
3. *Facebook Login → Paramètres* : **URI de redirection OAuth valides** : `https://reusteel.com/sm-auth/facebook/` ; laissez « Mode strict » activé.
4. Autorisations : `email` et `public_profile` (accès standard, sans examen de l'application).
5. Passez l'application **en mode « Live »** ; Meta peut demander la **vérification de l'entreprise** (documents de la société) — tant que l'application est en mode développement, seuls ses administrateurs peuvent se connecter.
6. Copiez l'**ID de l'application** et la **Clé secrète** dans l'administration, cochez **Activé**, enregistrez, puis **testez**.

## Après la mise en place

- Videz le cache LiteSpeed pour que les boutons apparaissent sur les pages en cache.
- Pour couper un bouton (incident chez Google ou Meta) : décochez **Activé** ; les comptes déjà créés pourront toujours se connecter par « mot de passe oublié ».
- Ne partagez jamais la clé secrète ; si elle a fuité, régénérez-la chez Google / Meta et collez la nouvelle.
