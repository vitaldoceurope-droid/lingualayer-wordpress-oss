=== LinguaLayer — AI Translation ===
Contributors: viataling
Tags: translation, multilingual, localization, language, translate
Requires at least: 5.6
Tested up to: 6.8
Requires PHP: 7.4
Stable tag: 1.1.0
License: MIT
License URI: https://opensource.org/licenses/MIT

Make your WordPress site multilingual automatically — pages, forms and dynamic content — through the managed LinguaLayer service. No AI key needed.

== Description ==

LinguaLayer turns your WordPress site multilingual automatically. It adds a
language selector and translates every page on the fly — including form fields and
dynamically loaded (AJAX/JS) content — without duplicating your content into
separate posts.

It is a fully **managed service**: you do NOT set up, configure or pay for any AI
or translation API yourself. You install the plugin, enter your license key, and
the LinguaLayer service does all the translation for you. A free plan covers one
language; paid plans add more.

To do this, the plugin sends page text and submitted form-field values to the
external LinguaLayer Gateway service — see the "External services" section below
for exactly what is sent and when.

* Zero-touch for visitors — install, enter your license key, done.
* No AI/LLM API key required on your side — the service provides everything.
* Your license key stays on the server; it is never exposed to the browser.
* Identity/sensitive form fields (name, email, phone, address…) are never sent.
* Fail-safe: if the service is unreachable, the page is shown in its original
  language. Translation never breaks your site.

Get a license at https://viataling.com.

== External services ==

To translate your site, this plugin relies on the **LinguaLayer Gateway**, a
managed translation service operated by **Vitaldoc Europe S.L.** (viataling.com).
All translation is performed by the service; you never provide any AI/LLM API key
of your own.

The plugin communicates with the service (default endpoint https://viataling.com,
or a custom endpoint you configure in the settings) in these cases:

* **When a visitor switches language** — the visible text of the requested page is
  sent to be translated and returned. Endpoint: POST {gateway}/api/v1/translate-batch
* **When a visitor submits a form** — the values of non-excluded form fields are
  sent to be translated into your site's language. Identity and sensitive fields
  (password, email, phone, url, file, and name / firstname / lastname / username /
  company / address / city / country / zip / postal / code / nif / dni / cif) are
  NEVER sent. Endpoint: POST {gateway}/api/v1/translate-batch
* **When you save the plugin settings** — your license key and site domain are sent
  to verify the license. Endpoint: POST {gateway}/api/v1/license/verify
* The bundled browser script (assets/lingua.js) runs in the visitor's browser and,
  when a translation is triggered, causes the server-side calls above; as with any
  HTTP request, the visitor's IP address and User-Agent are visible to the service.

Data sent to the service may be processed by its infrastructure and third-party AI
sub-processors, which may involve transfers outside the EEA under appropriate
safeguards (EU Standard Contractual Clauses).

By using this plugin you agree to the LinguaLayer service terms and privacy policy:

* Terms &amp; Conditions: https://viataling.com/terminos
* Privacy Policy: https://viataling.com/privacidad

== Installation ==

1. Upload the `lingualayer` folder to `/wp-content/plugins/`, or install the
   .zip via Plugins → Add New → Upload Plugin.
2. Activate the plugin.
3. Go to Settings → LinguaLayer.
4. Enter your license key, set your source language, and save. (The Gateway URL is
   pre-filled with the default service endpoint.)
5. Open any page on your site — a language selector appears.

== Frequently Asked Questions ==

= Do I need my own AI or translation API key? =
No. LinguaLayer is a fully managed service — the LinguaLayer Gateway performs all
translation. You only need a license key.

= Does it duplicate my content? =
No. Translation happens at view time through the service; nothing is stored as
duplicate posts.

= Is my license key safe? =
Yes. It is stored server-side and only used in server-to-service requests. The
browser never sees it.

= What data leaves my site? =
Only the visible text to translate and non-excluded form values, plus your license
key and domain for verification. See the "External services" section for details.

= What happens if the service is down? =
The page is served in its original language. The plugin is fail-safe by design.

== Changelog ==

= 1.1.0 =
* WordPress.org readiness: the browser client (lingua.js) is now BUNDLED with the
  plugin and enqueued locally instead of loaded from a remote server.
* Added a full "External services" disclosure (what data is sent to the service,
  when, and links to the Terms and Privacy Policy).
* Front-end configuration is now emitted as an escaped data attribute.
* Default service endpoint set to https://viataling.com; removed dev-tunnel wording.

= 1.0.1 =
* Security: fixed a REST nonce/CSRF scoping issue so the public-route nonce skip
  can never apply to any other (core/plugin) REST route — matched strictly to the
  route WordPress actually dispatches.
* Hardening: per-request caps (field count + payload size) and a best-effort
  per-IP throttle on the translate endpoints to prevent cost/worker abuse.

= 1.0.0 =
* First release. Gateway-mode client for WordPress: language selector, on-the-fly
  page translation, form-input translation, and dynamic-DOM translation, all
  proxied securely to the LinguaLayer service.

== Upgrade Notice ==

= 1.1.0 =
The translation client now ships inside the plugin (no remote script) and the
readme fully discloses the external service. Recommended for all users.
