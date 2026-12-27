=== Nivid AI Chatbot ===
Contributors: nividai
Tags: ai chatbot, chatbot, whatsapp, customer support, faq
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Free AI chatbot that answers visitors from your own pages, with a monthly AI budget and WhatsApp handoff for questions it can't answer.

== Description ==

Nivid AI Chatbot adds a small chat window to your site. It answers visitors' questions using the content of your own pages and posts, and passes anything it can't answer to your WhatsApp.

* **Answers from your site.** It searches your published pages and posts, asks the AI to answer only from them, and links the pages each answer came from. When your pages don't cover a question, it says so and offers WhatsApp.
* **Monthly AI budget.** Set an amount in US dollars. The plugin estimates the cost of each answer from your provider's published prices and stops calling the AI when the estimate reaches your budget, offering WhatsApp instead until next month. It is an estimate: your provider's bill is final, so you can also set a spending limit in your provider account.
* **WhatsApp handoff.** When the bot can't help, the visitor taps one button and lands in your WhatsApp with their question already typed.
* **Your choice of AI.** Use your own Anthropic (Claude) or OpenAI API key, or, on WordPress 7.0 and later, the AI provider you have set up in WordPress.
* **Your data stays in WordPress.** No account with us is needed. The content index and the question log live in your own WordPress database.
* **Learn what visitors ask.** See the questions the bot could not answer, so you know which pages to add.
* **Control where it appears.** Hide the chat on any page or on phones, and leave any page out of the answers.

Works without AI too: add only your WhatsApp number to get a simple WhatsApp chat button.

== External services ==

This plugin uses an outside AI service to write the chatbot's replies. Nothing is sent until a site administrator sets up a provider in Settings > Nivid AI Chatbot.

**Anthropic API** (when you choose Anthropic and add your API key)

* What it is: the AI service that writes the replies.
* When: each time a visitor sends a message in the chat window, and once when you click "Test my API key".
* What is sent: the visitor's message, the last few messages of that chat, the excerpts from your site needed to answer, and your API key.
* Requests go from your site to api.anthropic.com and do not pass through our servers.
* [Terms](https://www.anthropic.com/legal/commercial-terms), [Privacy policy](https://www.anthropic.com/legal/privacy)

**OpenAI API** (when you choose OpenAI and add your API key)

* Same as above, sent to api.openai.com.
* [Terms](https://openai.com/policies/terms-of-use), [Privacy policy](https://openai.com/policies/privacy-policy)

**WordPress AI** (WordPress 7.0 and later, when you choose it)

* The same data goes through WordPress's own AI client to the provider you set up in WordPress, under that provider's terms.

**WhatsApp** (wa.me)

* The WhatsApp button is a plain link. Nothing is sent unless the visitor taps it, which opens WhatsApp with their question typed in.

No data is sent to the plugin author. Nivid AI is not affiliated with Anthropic, OpenAI or WhatsApp.

== Installation ==

1. Install and activate the plugin.
2. Go to Settings > Nivid AI Chatbot.
3. Choose your AI provider, paste your API key (not needed for WordPress AI), set a monthly budget and your WhatsApp number.
4. Click "Build index now".

== Frequently Asked Questions ==

= Is it free? Do I need an API key? =
Yes, it is free, and nothing in it is locked. To answer with AI you need either your own Anthropic or OpenAI API key, or, on WordPress 7.0 and later, an AI provider set up in WordPress. You pay the AI provider for what the bot uses, at their prices. Without any AI it still works as a WhatsApp chat button.

= What data leaves my site? =
Only what is listed under External services: the visitor's message, the last few messages of that chat and the matching excerpts from your pages, sent to the AI provider you chose. Password-protected and unpublished content is never used. Tell your visitors about the chat in your privacy policy.

= Will it slow down my site? =
The chat script and styles are about 7 KB in total, load in the footer, use no libraries and load nothing from other sites. They are not loaded on pages where you hide the chat.

= How do I remove all plugin data? =
Delete the plugin from the Plugins screen. This removes its database tables, settings and logged questions, on every site of a multisite network. Anything already sent to your AI provider is covered by that provider's own data policy.

= Is there a paid version? =
Everything in this plugin is free and has no limits of our own. A separate add-on, Nivid AI Chatbot Pro, sold on nivid.ai, adds a lead form, WooCommerce product answers and a full question history.

= Can I hide the chat on some pages? =
Yes. Tick "Hide the chat on this page" in the Nivid AI Chatbot box of the page editor. To keep a page out of the bot's answers, tick "Leave this page out of answers". You can also hide the chat on phones in Settings.

= How much will the AI cost? =
With the default low-cost models a typical answer costs a fraction of a cent. The plugin keeps a running estimate for the month and stops calling the AI when the estimate reaches your budget. The estimate uses each provider's published prices (unknown models are priced high on purpose), so treat it as a guide: your provider's bill is final.

= Does it make things up? =
It is told to answer only from your own pages and to hand over to WhatsApp when the answer is not there. No AI is perfect, so keep important facts (prices, hours, policies) clearly written on your pages.

= Privacy =

The plugin stores the questions visitors type, without names, emails or IP addresses, in your WordPress database so you can see what people ask. You can have them deleted automatically after a number of days, and all are deleted when you delete the plugin. To stop abuse, a hashed form of the visitor's IP address is kept for 10 minutes to count messages. The chat sets no cookies. Add a line about the chat to your privacy policy.

== Screenshots ==

1. Visitors get short answers taken from your own pages, with a link to the page each answer came from.
2. When the answer is not on your site, the bot says so and offers a WhatsApp chat with the question already typed.
3. Works on phones.

== Changelog ==

= 0.2.1 =
* Fix: with no WhatsApp number set, the "can't answer" and "slow down" replies no longer point to a WhatsApp button that isn't there. Texts you wrote yourself are kept.
* New filters for add-ons: nividai_eligible_ids, nividai_should_index, nividai_item_url.

= 0.2.0 =
* Answers from every published item of the chosen types; large sites are indexed in the background.
* Option to use the AI provider set up in WordPress 7.0+ instead of your own key.
* Hide the chat on any page, or on phones. Leave any page out of the answers.
* "Test my API key" button.
* Automatic deletion of logged questions after a number of days you choose.
* Multisite support, right-to-left sites, and WPML/Polylang translation of the bot's texts.
* The "Powered by" credit line is off unless you turn it on.

= 0.1.0 =
* First version: AI answers from your pages and posts, monthly budget cap, WhatsApp handoff, unanswered-questions report.
