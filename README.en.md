[Version française](README.md)

# Short URL Manager

WordPress plugin to create and manage short URLs, with password protection, custom codes and link expiration.

## Features

- Public `/surl` page to create short links, protected by a login page.
- Custom codes for short links.
- Link expiration, with automatic daily cleanup of expired links (WordPress scheduled task).
- Redirection of short links to their target URL.
- Administration page in the WordPress dashboard.
- Dedicated database table, created when the plugin is activated.
- Plugin-specific URL rewrite rules.
- Stylesheet loaded only on the `/surl` page.

## Installation

1. Copy the `short-url-manager` folder into your WordPress site's `wp-content/plugins/` directory.
2. Replace the default password (see the Configuration section).
3. Activate the plugin from the WordPress "Plugins" screen.

On activation, the plugin creates its database table and schedules a rewrite rules flush. If the `/surl` page returns a 404 error, save the permalinks again from Settings > Permalinks.

## Usage

1. Open the `/surl` page of your site.
2. Enter the password on the login page.
3. Create a short link from the creation page.
4. Manage existing links from the plugin menu in the WordPress administration.

Short links redirect to their destination until they expire. Expired links are removed by a daily task.

## Configuration

The password for the `/surl` page is set in `short-url-manager.php`, through the `SURL_PASSWORD_BASE64` constant. It holds a base64-encoded password (an encoding, not encryption). The value shipped in the repository is a default, marked in the code with the `VOTRE_DEFAULT_PASSWORD` placeholder: replace it with your own.

```bash
echo -n 'your-password' | base64
```

Then in `short-url-manager.php`:

```php
define('SURL_PASSWORD_BASE64', 'encoded-value-here');
```

## Project structure

```
short-url-manager.php   Plugin entry point, hooks and routing
admin/                  Administration page
assets/                 Stylesheet
includes/               Database, functions, rewrite rules, security
public/                 Login, creation and error pages
```

## License

MIT

## Author

Yann PHILIPPE - FLOWIM
