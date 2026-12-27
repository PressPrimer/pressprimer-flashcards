# PressPrimer Flashcards

Flashcards with spaced practice for WordPress. Part of the PressPrimer suite (Quiz, Assignment, Certificate).

This is the development repository. The plugin is in development and not yet released. The WordPress.org readme is `readme.txt`.

## Development setup

```bash
composer install   # PHPCS, PHPUnit
npm install        # @wordpress/scripts and admin app dependencies
```

## Common commands

| Command | Purpose |
|---|---|
| `vendor/bin/phpunit` | Unit suite (`tests/phpunit`, no WordPress or database needed) |
| `vendor/bin/phpcs` | WordPress Coding Standards (`phpcs.xml.dist`) |
| `npm run build` | Compile `src/` into `build/` |
| `npm run lint:js` | JavaScript lint |
| `npm run test:js` | JavaScript unit tests |
| `tests/integration/run.php` | Data and REST tests, for throwaway sites only (see the file) |
| `npm run pot` | Regenerate the translation template |
| `npm run plugin-zip` | Production ZIP in `dist/` (needs a local `composer.phar`) |

## Branches

- `develop`: active development
- `main`: released code only; a published GitHub Release deploys to WordPress.org
