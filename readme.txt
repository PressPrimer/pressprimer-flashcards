=== PressPrimer Flashcards – Flashcards with Spaced Repetition for Your LMS ===
Contributors: pressprimer
Tags: flashcards, spaced repetition, study, lms, elearning
Requires at least: 6.4
Tested up to: 7.2
Stable tag: 1.0.0
Requires PHP: 7.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Flashcards with real spaced repetition. Build or AI-draft decks, and let each learner review every card on the day it is due.

== Description ==

**PressPrimer Flashcards** adds study decks to your WordPress site that learners want to come back to. They flip a card, say how well they knew it, and the plugin works out when they should see it again: in the same session, tomorrow, or in three months.

**This is a genuinely free plugin.** Unlimited decks, unlimited cards, unlimited learners, all seven themes and every integration are included.

= Why PressPrimer Flashcards? =

Some people want cards to flip through. Others want a score, or a schedule that helps them remember for months. This plugin does all three, for the whole site or deck by deck.

* **Three ways to study** – Cards only, right or wrong with a score, or spaced practice.
* **Real spaced repetition** – In spaced practice, each learner has their own schedule for each card. Again, Hard, Good and Easy show when the card will return before the learner chooses.
* **Made to be looked at** – Seven illustrated and typographic themes, a 3D flip, swiping on phones and a full-screen view.
* **Works for visitors too** – People without an account get the same schedule, kept in their own browser. When they log in, they can add it to their account.
* **At home in your courses** – Finishing a deck can complete a lesson in LearnDash, LifterLMS, Tutor LMS or LearnPress.

= Features =

**Studying**

* Cards only: flip through the deck, with nothing to answer
* Right or wrong: choose Got it or Missed it, see the score, and go over the missed cards
* Shuffle the cards, or swap sides to go from the answer to the question
* Your own text on the answer buttons, for the whole site or one deck
* Spaced practice: review the cards that are due, or browse the whole deck without changing the schedule
* An explanation under the answer, when the author adds one
* Cards due, day streak and a mastery ring in spaced practice
* Keyboard, touch and swipe, on any screen size
* A My Decks page where learners find the decks they have started and what is due today
* Screen reader support, right-to-left languages and reduced motion

**Writing decks**

* A fast editor: type a front, press Enter, type a back, press Enter, and you are on the next card
* Formatted text, lists, links and images on both sides
* Math in LaTeX, with a live preview
* Paste a whole list at once, or import a file
* Export a deck as JSON, XML or CSV, and import it on another site
* A card library: use one card in several decks, and an edit shows up in all of them
* Nested categories, and tags
* A preview of the deck in its theme while you write

**AI drafts (optional)**

* Draft cards from a text you paste or from a topic, with your own OpenAI or Anthropic API key
* You check, change or drop every draft. Nothing is saved until you add it

**Design**

* Seven themes: Clean, Midnight, Chalkboard, Bloom, Bold, Papercut and Riso print
* A site-wide theme, accent color, font and text size, and a different theme and color for any deck
* The player keeps its own look in every WordPress theme, light or dark

**Results**

* A dashboard with study activity by day, deck results and the hardest cards
* Reports by deck, category and tag: learners, average mastery and times forgotten

**For your team**

* Teachers can have decks of their own, without access to anyone else's
* Draft, published and private decks
* A setup tour that ends with your first deck on a page

= Works with your LMS =

Choose a deck in the lesson's settings, and choose what completes the lesson: one study session, studying every card, or nothing. This works in LearnDash (lessons and topics), LifterLMS, Tutor LMS and LearnPress. No LMS is needed for anything else.

= Works with PressPrimer Quiz =

Turn a question bank from [PressPrimer Quiz](https://wordpress.org/plugins/pressprimer-quiz/) into a deck. The correct answer goes on the back and its feedback becomes the explanation. The cards are copies, so you can change them freely.

= Blocks and shortcodes =

* **Flashcard Deck** block, or `[pressprimer_flashcards_deck id="12" theme="papercut"]`
* **My Flashcard Decks** block, or `[pressprimer_flashcards_my_decks decks="12,15" theme="papercut"]`

The theme is optional in both. My Flashcard Decks lists the decks you choose, in that order. Without `decks`, each learner sees the ones they have started.

== Installation ==

1. Go to **Plugins > Add New** in your WordPress admin
2. Search for "PressPrimer Flashcards"
3. Click **Install Now** and then **Activate**
4. Open **Flashcards** in your admin menu. The setup tour helps you make your first deck and put it on a page

To put a deck in a lesson, edit the lesson and look for the **PressPrimer Flashcards** box. In Tutor LMS it is in the course builder, in the lesson's window.

== Frequently Asked Questions ==

= Is it really free? =

Yes. There is no limit on decks, cards or learners, and nothing in the plugin is locked. If you use AI drafts, your AI provider bills you for them directly.

= Do learners need an account? =

No. Without one, their progress is kept in their browser, on that device. With an account it is saved on your site and follows them everywhere. After logging in, they are asked whether to add the progress from that browser.

= How do I turn off the rating buttons? =

Choose "Cards only" under Flashcards > Settings > General. It is the default. Each deck can use a different study mode, set next to its cards in the deck editor.

= How does the schedule work? =

Decks in spaced practice have one. It is based on SM-2, the method behind many well-known flashcard programs. A card you know comes back after longer and longer breaks, up to a year. A card you forget comes back in the same session. Cards are due by calendar day, in the learner's own time zone.

= What does "mastered" mean? =

In spaced practice, a learner remembers the card well enough to wait at least three weeks for its next review. With right or wrong, their last answer was right.

= Do I need an LMS? =

No. Put a deck on any page or post with the block or the shortcode.

= Do I need an AI key? =

No. AI drafts are an extra for authors. Without a key, the plugin never connects to an AI provider.

= Can I bring in cards I already have? =

Yes, from a CSV file or by pasting a list with one card on each line. Decks exported from this plugin as JSON or XML also keep their description, design, study mode and other options.

= Can one card be in several decks? =

Yes. Add it from the card library. Learners have one schedule for the card, whichever deck they study it in.

= Can I see how one learner is doing? =

Reports show results for all learners together. Each learner sees their own progress on their decks.

= Does it work with my theme? =

The player is separated from your theme's styles, so neither can break the other. It takes its font from your site unless you choose another one. We test it in the default WordPress themes, Astra, Kadence, GeneratePress and Hello Elementor.

== Screenshots ==

1. Studying a card. Each button shows when the card will come back
2. Seven themes, for the whole site or for one deck
3. The deck editor, with a preview next to the cards
4. The dashboard: totals, quick actions and study activity
5. AI drafts wait for your approval
6. A deck that completes a lesson

== Privacy ==

Decks, cards and learners' progress are stored in your own WordPress database. For learners who are logged in, that is each card's schedule, how often it was missed, which lessons were finished with a deck, and how many cards were reviewed on each day. For visitors who are not logged in, progress stays in their browser's local storage and is never sent to your site, unless they later choose to add it to their account.

* **Tools > Export Personal Data** and **Tools > Erase Personal Data** include a learner's progress.
* **Settings > Privacy > Policy Guide** has suggested wording for your privacy policy.
* Deleting the plugin keeps your data, unless you turn on "Remove all plugin data when uninstalling" under Flashcards > Settings > Advanced.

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

== Source Code ==

The JavaScript and CSS in `build` are compiled from the source in `src` at https://github.com/PressPrimer/pressprimer-flashcards. To build them, run `npm install` and `npm run build`.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
