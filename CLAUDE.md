# PressPrimer Flashcards - Development Guide

Free flashcards plugin with spaced practice, for WordPress.org. Read `docs/HANDOFF.md` and the current version's `SCOPE.md` and `PHASES.md` under `docs/versions/` first. `docs/` is local only and never pushed.

## Working rules

These differ from the other PressPrimer plugins (Ryan, 2026-12-27):

- Work through entire phases without stopping for review. Make reasonable assumptions from this plugin's scope and the other PressPrimer plugins, write them down in the phase notes, and keep going. Ryan gives feedback afterwards.
- Ask only when a decision is Ryan's to make and nothing in the scope or the sibling plugins settles it.
- Commit and push to `develop` without asking, once the checks below pass. Never commit with a failing check.
- Still ask first before: merging or pushing to `main`, tags, GitHub Releases, WordPress.org submissions, building the release zip, and changing any other PressPrimer plugin.

Same as the other plugins:

- Work on `develop`; `main` is released code only.
- US spelling in plugin text, docs and messages. No em dashes in UI copy.
- No time or effort estimates in specs or plans.
- Review files and mockups go in `docs/.../reviews/`.
- Commit prefixes: `feat:`, `fix:`, `perf:` and user-facing `refactor:` appear in the changelog, so write them for users. `docs:`, `chore:`, `test:`, `style:` do not.
- Changelog entries are one or two short factual sentences.
- AI tests use a fake provider with real AI HTTP blocked. Block mail and outside HTTP in test processes.
- Test on throwaway sites, not the shared dev site. Never enter credentials on any site.

## Standards

- PHP 7.4 to 8.5. WordPress 6.4 minimum, tested to 7.2.
- Full WordPress.org compliance. Follow the "WordPress.org Coding Standards", "SQL Security", "Input Sanitization", "Output Escaping", "Prohibited Code Patterns" and "Required in Distribution" sections of `../pressprimer-quiz/CLAUDE.md`.
- One prefix everywhere: `pressprimer_flashcards_` (constants `PRESSPRIMER_FLASHCARDS_`, classes `PressPrimer_Flashcards_`, CSS and handles `pressprimer-flashcards-`, files `class-pressprimer-flashcards-*.php`). Never a shorter one.
- All `DATETIME` columns store UTC, as in PressPrimer Certificate. Write with `current_time( 'mysql', true )`, display with `wp_date()`. "Due today" is worked out in the learner's timezone.
- Admin screens use React with Ant Design, as in the suite. `apiFetch` always takes a relative path.
- No run-time dependency on any other PressPrimer plugin.

## Out of scope

No xAPI/SCORM reporting, standalone learning record store, or course time tracking. Reports about this plugin's own decks, including activity over time, are fine (Ryan, 2026-12-27).

## Checks before every commit

Run them side by side; none depends on another.

1. PHP lint on 7.4 and the newest 8.x
2. `vendor/bin/phpcs`
3. `vendor/bin/phpcs --standard=PHPCompatibilityWP --runtime-set testVersion 7.4-8.5 --extensions=php --ignore=vendor/,node_modules/,build/,src/,dist/ .`
4. `vendor/bin/phpunit`
5. `npm run lint:js` when JavaScript changed, and `npm run build` when built assets changed

PHP binaries and the throwaway-site recipe are in `docs/HANDOFF.md`.
