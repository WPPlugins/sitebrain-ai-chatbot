=== SiteBrain AI Chatbot ===
Tags: chatbot, ai chatbot, live chat, customer support, vietnamese
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.1.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

AI chatbot that answers visitors from your own website content. Sign up, set up and pay by bank QR right inside wp-admin.

== Description ==

SiteBrain turns your website into an AI assistant that answers visitors 24/7. It reads your public pages, posts and products, then replies in natural Vietnamese (or the visitor's language) and links to the page it used as the source.

Everything happens inside wp-admin: create a SiteBrain account, build the chatbot from your site, place the chat widget and buy a plan by scanning a bank QR code. No code to paste, no extra snippet plugin.

**This plugin connects to the external SiteBrain service at sitebrain.io.vn.** The chatbot runs on SiteBrain's servers, so an account on sitebrain.io.vn is required (it is created for you from the plugin). See "External services" below for exactly what is sent and when.

= Key features =

* **Learns from your website.** SiteBrain reads your sitemap and public pages (posts, pages, WooCommerce product pages). It follows robots.txt and skips login, cart and admin pages.
* **Answers only from your content.** Every answer is based on your pages and comes with a source link. When the information is not there, the chatbot says so instead of guessing.
* **Natural Vietnamese.** Understands questions with or without diacritics, abbreviations and casual phrasing.
* **Sign up and connect without leaving wp-admin.** Create a new account or sign in to an existing one and pick its chatbot (no duplicate is created). Google accounts connect through a secure redirect to sitebrain.io.vn and back.
* **Widget settings.** Turn the chat button on or off, pick its color, bottom left or right position, open on load, and hide it on selected pages.
* **Stays up to date.** When you publish, update or unpublish a post or page, the plugin asks SiteBrain to re-learn your website. Changes made close together are grouped into one request, and never more often than your plan allows (Free: once a day, paid plans: once an hour). You can turn it off.
* **Plans and bank QR payment in wp-admin.** See your current plan and usage, choose a plan and period, and pay by scanning a VietQR code shown on the page. The plan activates automatically once the transfer arrives. PayPal (USD) is also available and opens in a new tab.
* **Overview.** Questions today and this month, plus the 10 most recent questions, so you can see what visitors ask.
* **Vietnamese and English** admin interface.

= How it works =

1. **Connect.** Install and activate the plugin, open the SiteBrain menu, then create an account or sign in.
2. **Learn.** SiteBrain creates a chatbot for your site and starts reading your public content. Progress is shown live.
3. **Go live.** The chat button appears on your site right away. Change its color and position in Widget settings.

= Who it is for =

* Shop owners and small businesses running WordPress or WooCommerce who want to answer common questions (shipping, returns, opening hours, prices) outside office hours.
* Schools, training centers and service businesses with many repeated questions from visitors.
* Agencies and freelancers who build WordPress sites for clients.

= Plans =

The Free plan includes 100 questions per month, 1 chatbot and up to 30 pages learned, with no card required. Paid plans (Starter, Pro) raise these limits, re-learn your site weekly and remove the SiteBrain label from the widget. Paid plans are prepaid for 1, 3, 6 or 12 months and do not renew automatically. Current prices: https://sitebrain.io.vn/en/pricing/

The plugin itself has no locked features. Limits are applied by the SiteBrain service according to your plan.

== External services ==

This plugin relies on the SiteBrain service (https://sitebrain.io.vn), operated by Solution Simplify. It is needed to create the chatbot, answer visitors and manage your plan. Nothing is sent before you click "Create account and chatbot", "Sign in and connect" or "Connect with sitebrain.io.vn" and accept the Terms of Service and Privacy Policy.

**SiteBrain API (https://sitebrain.io.vn/api/)** — called from your WordPress server, never from the visitor's browser.

* On sign-up: the email, password and name you type, the address of your site and the admin language. On sign-in: email, password and the address of your site.
* "Connect with sitebrain.io.vn" (Google accounts): your browser goes to sitebrain.io.vn with the address of your site and of this wp-admin page, then comes back with a one-time code that your server exchanges for the access token.
* After connecting: creating or choosing the chatbot (the website address to learn), the email verification code, reading the account, plan, usage, the learning progress, the question statistics and the 10 latest questions shown in Overview, and creating or cancelling a payment order (plan, number of months, payment method, and the address of the plugin page for PayPal).
* When you click "Re-learn now", or a post or page is published, updated or unpublished while automatic re-learning is on: a request to re-read your public website. The post itself is not sent; SiteBrain reads the public pages.
* Every request carries your site address in the User-Agent. The access token is stored in your WordPress database and never printed in the browser. Your widget settings stay in WordPress.

**SiteBrain chat widget (https://sitebrain.io.vn/widget.js)** — loaded on the public pages of your site while the widget is on and a chatbot is connected. On each page view the visitor's browser downloads widget.js and the chatbot's name and colors from sitebrain.io.vn. When the visitor opens the chat, the chat window is loaded from sitebrain.io.vn; each question is sent with the page address and a random conversation ID, and the question and answer are stored by SiteBrain (7, 30 or 90 days depending on the plan). The conversation is kept in the visitor's browser storage for sitebrain.io.vn. Visitors are not asked who they are.

**SiteBrain crawler (SiteBrainBot)** — when you create the chatbot or ask it to re-learn, SiteBrain's servers read the public pages of your site. It follows robots.txt. More: https://sitebrain.io.vn/en/bot/

**Bank transfer by VietQR, confirmed by SePay** — when you buy a plan in VND, the "Plan & billing" page shows a QR image loaded from SePay (https://qr.sepay.vn), built from SiteBrain's bank account, the amount and the transfer content of your order. You pay from your own banking app; SePay tells SiteBrain when the money arrives. The plugin does not see or store your bank details. SePay: https://sepay.vn/ — Terms: https://sepay.vn/terms-of-service.html — Privacy: https://sepay.vn/privacy.html

**PayPal** — when you buy a plan in USD, a PayPal page (https://www.paypal.com) opens in a new tab and returns to the plugin page afterwards. Payment details are handled by PayPal only. PayPal Terms: https://www.paypal.com/webapps/mpp/ua/useragreement-full — Privacy: https://www.paypal.com/webapps/mpp/ua/privacy-full

SiteBrain Terms of Service: https://sitebrain.io.vn/en/terms/
SiteBrain Privacy Policy: https://sitebrain.io.vn/en/privacy/

== Installation ==

1. In wp-admin, go to Plugins → Add New, search for "SiteBrain", then click Install Now and Activate. (Or upload the zip file in Plugins → Add New → Upload Plugin.)
2. Open the new **SiteBrain** menu.
3. Create a SiteBrain account (or sign in to yours), accept the Terms of Service and Privacy Policy, and the chatbot of your site is created and starts learning.
4. Optional: change the widget in SiteBrain → Widget settings, and buy a plan in SiteBrain → Plan & billing.

The site must be reachable from the Internet so that SiteBrain can read it (a local or password-protected site cannot be learned).

== Frequently Asked Questions ==

= Where is my data sent? =

To the SiteBrain service at sitebrain.io.vn, which runs on Cloudflare infrastructure. SiteBrain stores the public content of your site, the knowledge you add, and chat conversations (questions, answers, page address). Conversations are kept for 7 days on Free, 30 days on Starter and 90 days on Pro. SiteBrain does not sell your data and does not use your content or conversations to train AI models. Details: "External services" above and https://sitebrain.io.vn/en/privacy/

= Is it free? =

Yes, there is a Free plan: 100 questions per month, 1 chatbot, up to 30 pages, no card required. The plugin itself is free and has no locked features. When you need more questions or pages, upgrade to Starter or Pro from the "Plan & billing" screen.

= How do I pay? =

In the "Plan & billing" screen, choose a plan and 1, 3, 6 or 12 months. For VND, a VietQR code appears on the page: scan it with your banking app and keep the transfer content as shown. The page updates by itself and the plan activates as soon as the money arrives. For USD, pay with PayPal in a new tab. Plans are prepaid and never renew automatically. Accounts created from the plugin verify their email (6-digit code) before the first purchase. If a transfer does not activate your plan, email support@sitebrain.io.vn with your order code.

= Does it work with WooCommerce? =

Yes. SiteBrain reads your public product pages (name, description, prices shown as text) through your sitemap, so the chatbot can answer questions about products, shipping and returns. It does not read cart, login or admin pages, and the plugin does not access orders or customer data. Shops with many products may reach the page limit of their plan; you can exclude paths such as tags or pagination in the SiteBrain dashboard.

= The chat button does not show up. Is my cache or optimization plugin blocking it? =

The plugin already marks the widget script so that WP Rocket, LiteSpeed Cache, Autoptimize and Cloudflare Rocket Loader do not combine, minify or delay it. If you still do not see the button: clear the cache of your cache plugin and of Cloudflare (if you use it), then open your site in a private window. With another optimization plugin, add `sitebrain.io.vn/widget.js` to its JavaScript exclusion list. Also check that the widget is on in SiteBrain → Widget settings and that the page is not in "Do not show on".

= My site has a staging copy or a different domain. Will the chatbot work there? =

Yes, connect the plugin from that site as well and pick the same chatbot. When you connect, SiteBrain adds the site's domain to the list of domains allowed to show your chatbot.

= What happens if I deactivate or delete the plugin? =

Deactivating removes the chat button from your site immediately. Deleting the plugin also removes all of its settings (options starting with `sitebrain_`, its temporary data and its scheduled task) from your WordPress database. Your SiteBrain account, chatbot and any paid plan stay on sitebrain.io.vn, so you can reconnect later; you can revoke the connection of this site in Account → Connections / Tokens on sitebrain.io.vn. To delete the account and all its data, use the Account page at sitebrain.io.vn.

= Does the chatbot slow down my site? =

The widget script is small and loaded asynchronously in the footer, and the chat window only loads when a visitor clicks the chat button (or on load, if you turned on "Open automatically"). It does not change your page content.

= Which languages does the plugin support? =

The wp-admin screens are in English and follow the language of your WordPress profile when a translation is available: translations, including Vietnamese, are managed on translate.wordpress.org and installed by WordPress as language packs. The chatbot answers in the language of the question.

== Screenshots ==

1. Get started: create a SiteBrain account or sign in, right inside wp-admin.
2. Widget settings: turn the chat button on, pick its color and position, and hide it on selected pages.
3. Plan & billing: pick a plan and pay by scanning the bank QR code shown on the page.
4. Overview: questions today and this month, and the latest questions from visitors.
5. The chat widget on your site, answering in Vietnamese with a link to the source page.

== Changelog ==

= 0.1.2 =
* Security: opening the Plan & billing page with an order ID in the address no longer removes the saved pending bank-transfer order; it is only forgotten when SiteBrain reports that this same order is gone.
* Cancelling an order only forgets the saved pending order when it is the one cancelled.
* An expired or forged "Connect with sitebrain.io.vn" return link no longer saves anything; the page only shows a notice.

= 0.1.1 =
* Translation files are no longer bundled with the plugin: translations are managed on translate.wordpress.org.

= 0.1.0 =
* First version: sign-up / sign-in / Google connect, create or pick the chatbot, widget settings, Overview, Content and automatic re-learning, Plan & billing with VietQR and PayPal, Vietnamese translation, clean uninstall.
