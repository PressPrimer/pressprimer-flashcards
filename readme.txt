=== PressPrimer Flashcards ===
Contributors: pressprimer
Tags: flashcards, spaced repetition, study, lms, elearning
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Flashcards with spaced practice. Build decks and let learners review each card when it is due.

== Description ==

**Note: PressPrimer Flashcards is in development. This readme is a working draft and will be completed before WordPress.org submission.**

= Works with your LMS =

Add a deck to a lesson in LearnDash, LifterLMS, Tutor LMS or LearnPress, and choose what completes the lesson: one study session, rating every card, or nothing.

= Works with PressPrimer Quiz =

If you also use PressPrimer Quiz, turn a question bank into a deck. The cards are copies, so you can change them freely.

== Installation ==

1. Upload the plugin files to `/wp-content/plugins/pressprimer-flashcards/`, or install through the WordPress plugins screen
2. Activate the plugin through the 'Plugins' screen in WordPress

== External Services ==

= OpenAI and Anthropic (optional AI drafts) =

If an administrator adds an API key, authors can draft flashcards with AI from a text or topic. The site uses one provider at a time: OpenAI (https://openai.com) or Anthropic (https://www.anthropic.com). Without a key, the plugin never connects to either.

* **When:** when an author clicks "Draft Cards"; when an administrator saves an API key; and when an administrator opens the AI settings with a key saved, to list the available models.
* **What data, for drafts:** your API key, the text or topic and the notes the author entered, the number of cards, and the fronts of up to 200 cards already in the deck, so that they aren't repeated.
* **What data, for keys and models:** only your API key.
* **What is never sent:** learners' names, answers, ratings or progress, and authors' names or email addresses.
* **Costs:** the provider bills the owner of the API key.
* **OpenAI:** Terms of Use https://openai.com/policies/terms-of-use/ and Privacy Policy https://openai.com/policies/privacy-policy/
* **Anthropic:** Commercial Terms https://www.anthropic.com/legal/commercial-terms and Privacy Policy https://www.anthropic.com/legal/privacy

= PressPrimer (optional email course) =

The plugin can offer administrators an optional free email course. It connects to pressprimer.com only when someone types an email address into the signup form and submits it.

* **When:** only when the form is submitted. Nothing is sent to us automatically: no telemetry, no activation pings, no information about your site.
* **What data:** the email address that was typed, and the name of the screen the form was on.
* **Unsubscribing:** every email has an unsubscribe link.
* **Terms of Service:** https://pressprimer.com/terms-conditions/
* **Privacy Policy:** https://pressprimer.com/privacy-policy/

The form can appear at the end of the setup tour, on the Dashboard, and once more after learners have reviewed 100 cards. Closing a form is remembered on your own site, and that one isn't shown again. Signing up hides all of them.

== Credits ==

* Fredoka, by The Fredoka Project Authors, SIL Open Font License 1.1
* Bricolage Grotesque, by The Bricolage Grotesque Project Authors, SIL Open Font License 1.1

Both fonts are included in the plugin and load from your own site.

* KaTeX 0.18.1, by Khan Academy and other contributors, MIT License (https://katex.org)

KaTeX draws math on cards. It is the unchanged official release, in `assets/vendor/katex`, and loads from your own site, only when a card has math. Its source is at https://github.com/KaTeX/KaTeX

== Changelog ==

= 1.0.0 =
* Initial release.
