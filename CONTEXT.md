# CONTEXT.md — FavMyGift (GiftList)

Documentation de référence

---

## 1. Vision, Sobriété & Éthique

FavMyGift est une application collaborative de listes de souhaits **éco-conçue, sobre et éthique** (approche *e-responsable*) :
- **Zéro tracking** : aucun cookie publicitaire, aucun traceur comportemental, aucune ressource tierce superflue.
- **Sobriété technique** : rendu serveur **Twig + CSS natif + JS Vanilla minimal** (pas de SPA lourde React/Vue/Angular).
- **E-mails sobres & respectueux** :
  - HTML minimaliste sans images distantes, sans pixels de suivi, sans liens trackés.
  - Version `text/plain` systématique.
  - Confidentialité des destinataires : envoi individuel (jamais de `Cc` exposant les adresses entre amis).
  - Pas de relances automatiques ni de rétention illimitée (invitations expirables à 14 jours).

---

## 2. Stack Technique & Infrastructure

- **Langage / Framework** : PHP `>= 8.4` (CI & prod sur PHP 8.5), **Symfony 8.0** (`symfony/mailer`, `symfony/messenger`, `symfony/rate-limiter`, `symfony/dom-crawler`, `symfony/http-client`).
- **Base de données** : **PostgreSQL 16** (Docker dev & prod).
- **Serveur Web / Runtime** : **FrankenPHP** (`dockerfile`, `frankenphp/Caddyfile`, `compose.prod.yaml`).
- **E-mails** :
  - Dev : `axllent/mailpit` dans `compose.override.yaml` (SMTP `1025`, UI `8025`).
  - Prod : `MAILER_DSN` et `MAILER_FROM` via variables d'environnement (`compose.prod.yaml`).
  - **Important** : `config/packages/messenger.yaml` laisse `SendEmailMessage` en **envoi synchrone** par défaut (car aucun worker `messenger:consume async` n'est déployé en prod). Si le volume d'e-mails augmente, décommenter le routage `async` et ajouter un worker dédié.
- **Monitoring** : Sentry (`config/packages/sentry.yaml`, actif en `prod`).
- **Langue** : Français par défaut (`default_locale: fr`, `translations/messages.fr.yaml`).

---

## 3. Architecture des Fichiers Clés

### Entités (`src/Entity/`)
- `User` : `email`, `roles`, `password`, relations `gifts`, `favoriteGifts`, `sentFriendRequests`, `receivedFriendRequests`, `sentFriendInvitations`.
- `Gift` : `name`, `description`, `url` (1024), `imageUrl` (1024), `priority` (0-10), `owner`, `favoritedBy`.
- `FriendRequest` : `requester`, `receiver`, `status` (`PENDING`, `ACCEPTED`, `REJECTED`), `createdAt`.
- `FriendInvitation` : invitations par e-mail pour des personnes **non encore inscrites** (`sender`, `recipientEmail`, `token` unique 64 hex, `status` `PENDING`/`ACCEPTED`/`CANCELLED`, `createdAt`, `expiresAt` +14j, `acceptedAt`).

### Services (`src/Service/`)
- `MetadataScraper` : récupère `og:title`, `og:description`, `og:image` depuis une URL produit.
- `MailerService` : service d'envoi d'e-mails sobre et réutilisable (`sendTemplatedEmail`, `sendToMany`, `sendFriendInvitation`, `sendFriendRequestNotification`).

### Contrôleurs (`src/Controller/`)
- `HomeController` (`/`) & `EcoController` (`/eco-responsable`) : accueil public ou dashboard connecté (liens amis, invitations en cours, incitation cadeaux, bloc à venir Secret Santa).
- `SecurityController` (`/login`, `/logout`) + `LoginHoneypotListener` (honeypot `_hp_login` + throttling 3/min)
- `RegistrationController` (`/register`, `/register/check-email`) : captcha mathématique, honeypot `_hp_email`, rate limiter `register` (5/60min), gestion des `FriendInvitation` à l'inscription.
- `InvitationController` (`/invitation/{token}`) : point d'entrée public d'un lien d'invitation par e-mail.
- `GiftController` (`/gifts/*`) : CRUD cadeaux + scraping + favoris (`toggleFavorite`).
- `FriendController` (`/friends/*`) : liste d'amis, demandes reçues (accepter/rejeter), ajout/invitation par e-mail (rate limiter `friend_invite` 10/60min), annulation d'invitation, vue liste d'un ami.
- `AdminController` (`/admin/*`) + `CreateAdminCommand` (`app:create-admin`).

### Templates (`templates/`)
- `base.html.twig` : layout sombre, variables CSS.
- `emails/base.html.twig` : layout e-mail sobre sans ressources externes.
- `emails/friend_invitation.{html,txt}.twig` & `emails/friend_request.{html,txt}.twig`.

---

## 4. Réutiliser `MailerService` pour l'envoi d'une liste de cadeaux finie à plusieurs amis

Le service `App\Service\MailerService` a été conçu pour être réutilisé directement lors de la prochaine étape :
1. Créer les templates `templates/emails/wishlist_finished.html.twig` (héritant de `emails/base.html.twig`) et `templates/emails/wishlist_finished.txt.twig`.
2. Ajouter une méthode métier dans `MailerService` (ex. `sendFinishedWishlist(User $owner, iterable $friends, array $gifts, string $wishlistUrl)`) qui appelle :
   ```php
   $this->sendToMany(
       recipients: $friendEmails,
       subject: sprintf('%s a finalisé sa liste de cadeaux sur %s', $owner->getEmail(), $this->appName),
       templateBase: 'emails/wishlist_finished',
       sharedContext: [
           'owner_email' => $owner->getEmail(),
           'gifts' => $gifts,
           'wishlist_url' => $wishlistUrl,
       ],
       replyTo: $owner->getEmail(),
   );
   ```
3. `sendToMany()` garantit automatiquement : déduplication, validation des adresses, envoi individuel (aucune fuite d'adresses entre amis) et gestion d'erreurs par destinataire.

---

## 5. Commandes Utiles

- Validation mapping Doctrine (sans BDD) : `php bin/console doctrine:schema:validate --skip-sync`
- Lint Twig : `php bin/console lint:twig templates/`
- Migrations : `php bin/console doctrine:migrations:migrate`
- Tests : `vendor/bin/phpunit` (les tests unitaires `tests/Service/` et `tests/Entity/` tournent sans BDD ; `tests/VerificationTest.php` requiert PostgreSQL comme en CI `.github/workflows/ci.yml`).

---

## 6. Points d'Attention / Dette Technique Connue

- `templates/base.html.twig` charge encore Google Fonts (`fonts.googleapis.com`) : à remplacer par des polices système pour une sobriété totale.
- `config/packages/security.yaml` : `access_control` contient `- { path: ^/, roles: PUBLIC_ACCESS }` en première règle (les contrôleurs restent protégés par `#[IsGranted]`).
- `FriendController::show()` affiche `$friend->getGifts()` sans tri par `priority DESC` (contrairement à `GiftController::index()`).
- `UserRepository::findAllWithCounts()` contient un `orLeftJoin()` invalide (non utilisé ; `findAllWithStats()` est utilisé à la place).
- `GiftController` (`new`, `toggleFavorite`) n'a pas encore de vérification CSRF explicite.
