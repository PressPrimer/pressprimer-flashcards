# PressPrimer Flashcards

Flashcards with spaced practice for WordPress. Part of the PressPrimer suite (Quiz, Assignment, Certificate).

This is the development repository. The plugin is not yet released. The WordPress.org readme is `readme.txt`.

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
| `tests/bin/site.sh integration` | Data and REST tests on a throwaway WordPress |
| `tests/bin/site.sh e2e` | Browser tests, right to left included |
| `tests/bin/site.sh with PLUGIN` | The same, with a real LMS plugin or PressPrimer Quiz |
| `tests/bin/site.sh theme NAME` | The player in a real WordPress theme |
| `npm run pot` | Regenerate the translation template |
| `npm run plugin-zip` | Production ZIP in `dist/` (needs a local `composer.phar`) |

## Branches

- `develop`: active development
- `main`: released code only; a published GitHub Release deploys to WordPress.org
