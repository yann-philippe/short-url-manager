[English version](README.en.md)

# Short URL Manager

Plugin WordPress pour créer et gérer des URLs courtes, avec protection par mot de passe, codes personnalisés et expiration des liens.

## Fonctionnalités

- Page publique `/surl` de création de liens courts, protégée par une page de connexion.
- Gestion de codes personnalisés pour les liens courts.
- Expiration des liens, avec nettoyage automatique quotidien des liens expirés (tâche planifiée WordPress).
- Redirection des liens courts vers leur URL de destination.
- Page d'administration dans le tableau de bord WordPress.
- Table dédiée en base de données, créée à l'activation du plugin.
- Règles de réécriture d'URL propres au plugin.
- Feuille de style chargée uniquement sur la page `/surl`.

## Installation

1. Copier le dossier `short-url-manager` dans `wp-content/plugins/` de votre site WordPress.
2. Remplacer le mot de passe par défaut (voir la section Configuration).
3. Activer le plugin depuis l'écran « Extensions » de WordPress.

À l'activation, le plugin crée sa table en base de données et demande une régénération des règles de réécriture. Si la page `/surl` renvoie une erreur 404, enregistrez à nouveau les permaliens depuis Réglages > Permaliens.

## Utilisation

1. Ouvrir la page `/surl` de votre site.
2. Saisir le mot de passe sur la page de connexion.
3. Créer un lien court depuis la page de création.
4. Gérer les liens existants depuis le menu du plugin dans l'administration WordPress.

Les liens courts redirigent vers leur destination tant qu'ils n'ont pas expiré. Les liens expirés sont supprimés par une tâche quotidienne.

## Configuration

Le mot de passe d'accès à la page `/surl` est défini dans `short-url-manager.php`, par la constante `SURL_PASSWORD_BASE64`. Elle contient un mot de passe encodé en base64 (un encodage, pas un chiffrement). La valeur fournie dans le dépôt est une valeur par défaut, indiquée dans le code par le repère `VOTRE_DEFAULT_PASSWORD` : remplacez-la par la vôtre.

```bash
echo -n 'votre-mot-de-passe' | base64
```

Puis dans `short-url-manager.php` :

```php
define('SURL_PASSWORD_BASE64', 'valeur-encodee-ici');
```

## Structure du projet

```
short-url-manager.php   Point d'entrée du plugin, hooks et routage
admin/                  Page d'administration
assets/                 Feuille de style
includes/               Base de données, fonctions, règles de réécriture, sécurité
public/                 Pages de connexion, de création et d'erreur
```

## Licence

MIT

## Auteur

Yann PHILIPPE - FLOWIM
