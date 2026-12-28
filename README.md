# PressPrimer Flashcards

![PressPrimer Flashcards](.wordpress-org/banner-1544x500.png)

A free flashcards plugin for WordPress. Build a deck, put it on any page or lesson, and let people flip through it, test themselves, or remember it for months with spaced repetition.

There are no limits on decks, cards or learners. It works on its own and with LearnDash, Tutor LMS, LifterLMS and LearnPress.

![Studying a card. Each rating button shows when the card will come back.](.wordpress-org/screenshot-1.png)

## What it does

**Study**

- Three modes, for the whole site or per deck: cards only, right or wrong with a score, and spaced repetition based on SM-2
- Keyboard, touch and swipe, and full screen; the author can have a deck shuffled or show its back first
- Images and long text shrink to fit the card
- No account needed: visitors' progress stays in their browser, and they can add it to an account later

**Create**

- A fast, keyboard-friendly editor with formatted text, images and LaTeX math
- Import CSV, JSON, XML, Anki text exports or a pasted list; export CSV, JSON or XML
- Use one card in several decks, and organize cards with categories and tags
- Optional AI drafts with your own OpenAI or Anthropic key, approved card by card
- Decks from [PressPrimer Quiz](https://wordpress.org/plugins/pressprimer-quiz/) question banks

**Teach**

- Lessons that complete when a learner finishes a review or has studied every card
- Reports on study activity, average mastery and the most missed cards
- Eight themes, with your own accent color and font

![The eight themes](.wordpress-org/screenshot-2.png)

The study screens are built to meet WCAG 2.2 AA, and automated accessibility tests check them in every theme.

## Get started

Requires WordPress 6.4 and PHP 7.4 or later.

1. Install and activate the plugin. To run it from this repository, see [Development](#development).
2. Open **Flashcards** in the admin menu. A short tour helps you make a deck and put it on a page.
3. To add a deck anywhere else, use the **Flashcard Deck** block or the shortcode.

| Shortcode | Shows |
|---|---|
| `[pressprimer_flashcards_deck id="12"]` | One deck |
| `[pressprimer_flashcards_my_decks]` | The decks a learner has started |
| `[pressprimer_flashcards_my_decks decks="12,15"]` | The decks you choose, in that order |

Both accept a theme: `clean`, `midnight`, `atelier`, `studio`, `chalk`, `selvedge`, `bold` or `riso`.

The full feature list, FAQ, privacy details and external services are in [readme.txt](readme.txt), the plugin's WordPress.org readme.

## Development

You need Node.js 18 or later and Composer. Clone this repository into `wp-content/plugins/`, then:

```bash
npm install
npm run build      # compiles src/ into build/, which is not in the repository
composer install   # PHPCS and PHPUnit; the plugin itself needs no PHP packages
```

| Folder | Contents |
|---|---|
| `includes/` | PHP: data, REST API, admin screens, LMS integrations |
| `src/player/` | The study player (React, in a shadow root so themes can't break it) |
| `src/admin/` | The admin screens (React and Ant Design) |
| `blocks/` | The two blocks |
| `assets/` | Theme styles, fonts and KaTeX |
| `tests/` | PHPUnit, integration and Playwright tests |

| Command | Purpose |
|---|---|
| `npm start` | Rebuild while you work |
| `npm run lint:js` | JavaScript lint |
| `npm run test:js` | JavaScript unit tests |
| `vendor/bin/phpcs` | WordPress Coding Standards |
| `vendor/bin/phpunit` | PHP unit tests, no WordPress needed |
| `tests/bin/site.sh integration` | Data and REST tests on a throwaway WordPress |
| `tests/bin/site.sh e2e` | Browser and accessibility tests |
| `tests/bin/site.sh with PLUGIN` | Tests with a real LMS plugin or PressPrimer Quiz |
| `tests/bin/site.sh theme NAME` | The player in a real WordPress theme |
| `npm run pot` | Regenerate the translation template |
| `npm run plugin-zip` | Release zip in `dist/` |

The throwaway sites need MySQL and WP-CLI. The settings are at the top of [`tests/bin/site.sh`](tests/bin/site.sh); set `ZIP` there to test a release zip.

Work happens on `develop`; `main` holds released code.

## Questions and bugs

Open an [issue](https://github.com/PressPrimer/pressprimer-flashcards/issues), or visit the [plugin page](https://pressprimer.com/pressprimer-flashcards/).

## License

GPL-2.0-or-later. The included fonts and KaTeX have their own licenses, listed in [readme.txt](readme.txt).
