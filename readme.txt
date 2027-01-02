=== PressPrimer Flashcards – Flashcard Maker, Spaced Repetition & LMS Study Decks ===
Contributors: pressprimer
Tags: flashcards, study, education, lms, learndash
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Create flashcards with spaced repetition for any page or lesson. Works with LearnDash, Tutor LMS and more. Import decks or draft them with AI.

== Description ==

**PressPrimer Flashcards** is a free flashcard maker for WordPress. Build a deck, put it on any page, post or lesson, and let people study in the way that suits the subject: flip through the cards, keep score, or use spaced repetition to remember them for months.

Teachers, course creators and training teams use flashcards for vocabulary, definitions, formulas, dates, product knowledge and exam prep. Unlimited decks, cards and learners, all eight themes and every integration are included.

= Three ways to study =

* **Cards only** – Flip through the deck. Nothing to answer. This is the default.
* **Right or wrong** – Choose Got it or Missed it, see the score, and go over the missed cards.
* **Spaced repetition** – Rate each card Again, Hard, Good or Easy. Cards that are hard come back soon, and cards you know wait longer. Each learner has their own schedule.

Choose one for the whole site, or a different one for any deck. Set a deck to shuffle or to show the back first. Learners study by keyboard, touch or swipe, and can go full screen. No account is needed.

= Flashcards for LearnDash, Tutor LMS, LifterLMS and LearnPress =

Choose a deck in the lesson's settings and it appears in the lesson. Finishing a review, or studying every card, can complete the lesson. You don't need an LMS for anything else.

= Make a deck in minutes =

* Type a front and a back, and the next empty card is already waiting. Images and long text shrink to fit the card
* Images, lists, links, formatted text and LaTeX math on both sides, with an optional explanation under the answer
* Import flashcards from CSV, an Anki text export, or text copied from a Quizlet export
* Export decks as CSV, JSON or XML, and import them on another site
* Use one card in several decks, and organize cards with categories and tags
* Draft cards from your own text or a topic with AI, using your own OpenAI or Anthropic API key, or the AI provider connected to WordPress 7.0 or later. You approve every card first
* Turn a question bank from [PressPrimer Quiz](https://wordpress.org/plugins/pressprimer-quiz/) into a deck

= Eight themes that fit your site =

Clean, Midnight, Atelier, Studio, Chalkboard, Selvedge Menagerie, Bold and Riso print. Set your own accent color, font, text size and end-of-deck animation, and give any deck a look of its own. Your WordPress theme can't break the cards, and the cards can't break your theme.

= See what learners remember =

Reports show study activity by day, average mastery, and the decks, topics and cards that learners miss most. Learners see their own progress, day streak and what is due today.

= Accessible by design =

The study screens are built to meet WCAG 2.2 level AA: full keyboard use, visible focus, screen reader labels, strong contrast, large buttons and reduced motion. Right-to-left languages work too.

= Blocks and shortcodes =

* **Flashcard Deck** block, or `[pressprimer_flashcards_deck id="12"]`
* **My Flashcard Decks** block, or `[pressprimer_flashcards_my_decks decks="12,15"]`

Both take an optional theme, such as `theme="atelier"`. Without `decks`, My Flashcard Decks shows learners the decks they have started.

== Installation ==

1. Go to **Plugins > Add New** in your WordPress admin
2. Search for "PressPrimer Flashcards"
3. Click **Install Now** and then **Activate**
4. Open **Flashcards** in your admin menu. The setup tour helps you make your first deck and put it on a page

== Frequently Asked Questions ==

= How do I add flashcards to a WordPress page? =

Make a deck under Flashcards > Decks. Then edit your page and add the Flashcard Deck block, or paste the deck's shortcode.

= What is spaced repetition? =

It is a way to study that shows each card just before you are likely to forget it. A card you know comes back after longer and longer breaks, up to a year. A card you forget comes back in the same session. The schedule is based on SM-2, the method behind many well-known flash card programs.

= How do I add flashcards to a LearnDash lesson? =

Edit the lesson, find the **PressPrimer Flashcards** box, and choose a deck and what completes the lesson. It is the same in LifterLMS and LearnPress. In Tutor LMS the box is in the course builder, in the lesson's window.

= Can I import from Anki or Quizlet? =

Yes, as text. In Anki, export your notes as plain text and import that file. In Quizlet, use Export on a set of your own, copy the text and paste it. Images, sound and study history don't come along.

= Is it good for learning vocabulary and languages? =

Yes. Put the word on one side and the translation on the other. To practice in both directions, copy the deck and turn on Swap sides in the copy. Spaced repetition brings back the words learners forget. There is no audio.

= Do learners need an account? =

No. Without one, their progress is kept in their browser, on that device. With an account it is saved on your site and follows them everywhere.

= Is it really free? =

Yes. There is no limit on decks, cards or learners, and nothing in the plugin is locked. If you use AI drafts, your AI provider bills you for them directly.

= Do I need an AI key? =

No. AI drafts are an extra for authors. Until an administrator sets up AI, the plugin never connects to an AI provider. You can add an OpenAI or Anthropic API key in the plugin's settings, on any supported version of WordPress. On WordPress 7.0 or later you can also choose WordPress Connectors, which uses the AI provider set up under Settings > Connectors.

= Can I turn off the rating buttons or change their text? =

Yes, both, for the whole site or for one deck. Choose "Cards only" for no buttons.

= What do the reports show? =

Study activity by day, average mastery across your learners, and the decks, categories, tags and cards that are missed most. They show you which topics to teach again and which cards to rewrite. Each learner sees their own progress on their decks.

== Screenshots ==

1. Spaced repetition: learners rate a flashcard, and each button shows when it will come back
2. Eight flashcard themes, for the whole site or for one deck, with your own accent color and font
3. The deck editor, with import and AI drafts that wait for your approval
4. Flashcards in a LearnDash lesson, and full screen on a phone
5. Reports show study activity, mastery and what learners miss

== Privacy ==

Decks, cards and learners' progress are stored in your own WordPress database. For learners who are logged in, that is each card's schedule, how often it was missed, which lessons were finished with a deck, and how many cards were reviewed on each day. For visitors who are not logged in, progress stays in their browser's local storage and is never sent to your site, unless they later choose to add it to their account.

* **Tools > Export Personal Data** and **Tools > Erase Personal Data** include a learner's progress.
* **Settings > Privacy > Policy Guide** has suggested wording for your privacy policy.
* Deleting the plugin keeps your data, unless you turn on "Remove all plugin data when uninstalling" under Flashcards > Settings > Advanced.

== External Services ==

= OpenAI and Anthropic (optional AI drafts) =

If an administrator adds an API key in the plugin's settings, authors can draft flashcards with AI from a text or topic. The site uses one provider at a time: OpenAI (https://openai.com) or Anthropic (https://www.anthropic.com). Without a key, the plugin never connects to either.

* **When:** when an author clicks "Draft Cards"; when an administrator saves an API key; and when an administrator opens the AI settings with a key saved, to list the available models.
* **What data, for drafts:** your API key, the text or topic and the notes the author entered, the number of cards, and the fronts of up to 200 cards already in the deck, so that they aren't repeated.
* **What data, for keys and models:** only your API key.
* **What is never sent:** learners' names, answers, ratings or progress, and authors' names or email addresses.
* **Costs:** the provider bills the owner of the API key.
* **OpenAI:** Terms of Use https://openai.com/policies/terms-of-use/ and Privacy Policy https://openai.com/policies/privacy-policy/
* **Anthropic:** Commercial Terms https://www.anthropic.com/legal/commercial-terms and Privacy Policy https://www.anthropic.com/legal/privacy

= WordPress Connectors (optional AI drafts, WordPress 7.0 or later) =

An administrator can choose WordPress Connectors instead. Drafts then go through the AI client built into WordPress to the provider that the site's owner connected under Settings > Connectors. The plugin never sees that provider's key.

* **When:** only when an author clicks "Draft Cards". WordPress may also ask the provider which models it has.
* **What data:** the same text, notes, number of cards and card fronts as above, and nothing about learners or authors.
* **Terms and privacy:** those of the provider that the site's owner connected.

= PressPrimer (optional email course) =

The plugin can offer administrators an optional free email course. It connects to pressprimer.com only when someone types an email address into the signup form and submits it.

* **When:** only when the form is submitted. Nothing is sent to us automatically: no telemetry, no activation pings, no information about your site.
* **What data:** the email address that was typed, and the name of the screen the form was on.
* **Unsubscribing:** every email has an unsubscribe link.
* **Terms of Service:** https://pressprimer.com/terms-conditions/
* **Privacy Policy:** https://pressprimer.com/privacy-policy/

The form can appear at the end of the setup tour, on the Dashboard, and once more after learners have reviewed 100 cards. Closing a form is remembered on your own site, and that one isn't shown again. Signing up hides all of them.

== Credits ==

These fonts are included, load from your own site, and use the SIL Open Font License 1.1: Bricolage Grotesque, DM Sans, Inter and Newsreader, each by its Project Authors.

* KaTeX 0.18.1, by Khan Academy and other contributors, MIT License (https://katex.org)

KaTeX draws math on cards. It is the unchanged official release, in `assets/vendor/katex`, and loads from your own site, only when a card has math. Its source is at https://github.com/KaTeX/KaTeX

== Source Code ==

The JavaScript and CSS in `build` are compiled from the source in `src` at https://github.com/PressPrimer/pressprimer-flashcards. To build them, run `npm install` and `npm run build`.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
