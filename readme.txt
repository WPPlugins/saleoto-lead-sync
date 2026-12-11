=== SaleOto Lead Sync ===
Contributors: vinhxomdoi
Tags: leads, crm, contact-form-7, wpforms, fluent-forms
Requires at least: 6.2
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Sync automotive customer leads from popular WordPress forms straight to your SaleOto app CRM with HMAC-SHA256 signing and push alerts.

== Description ==

**SaleOto Lead Sync** connects any WordPress automotive dealership website to your [SaleOto](https://saleoto.com/) app account so customer quote, test-drive, and installment inquiries arrive immediately in your personal CRM with mobile push notifications.

You do not need any specific theme or website builder — the plugin works standalone on any WordPress site and automatically detects active form plugins.

= Supported Form Plugins =

* **Contact Form 7** (syncs even if your site SMTP email fails)
* **WPForms** (Lite & Pro)
* **Fluent Forms**
* **Elementor Pro Forms** (with keyword exclusion for internal/recruitment forms)
* **Gravity Forms**
* **Forminator**
* **Ninja Forms**
* **JetFormBuilder**
* **Formidable Forms**
* **MetForm**
* **Custom HTML forms** via the `saleoto_lead_send()` PHP helper function

= Key Features =

* **Fast & Non-blocking:** Leads are queued and delivered on PHP `shutdown` so form submissions never slow down for visitors.
* **Automatic Retries:** If a temporary network outage occurs, queued leads are retried via WP-Cron with exponential backoff for up to 3 days.
* **Smart Field Detection:** Automatically identifies Vietnamese mobile numbers, customer names, vehicle models, and inquiry intent (quote, test drive, installment, deposit), with optional manual field mapping per form.
* **Secure Server-Side Signing:** All requests are signed with HMAC-SHA256 using your domain-scoped `xdhl_...` key; secret keys are never exposed to the browser.
* **Masked Delivery Log:** View the last 20 delivery attempts (with masked phone numbers) directly in Settings → SaleOto.

== External services ==

This plugin connects to the **SaleOto** web application (`https://saleoto.com`) to verify your website connection and deliver customer form leads into your SaleOto CRM account.

* **Connection check endpoint:** `https://saleoto.com/wp-json/xdhub/v1/web-lead/kiem-tra` — called only when an administrator clicks "Test Connection" or saves a new lead key. Sends your website hostname and plugin version signed with your domain key.
* **Lead delivery endpoint:** `https://saleoto.com/wp-json/xdhub/v1/web-lead` — called when a visitor submits an enabled lead form containing a valid mobile phone number. Sends the visitor's submitted phone number, name (if provided), vehicle of interest, detected intent, form title, source page URL, and remaining form field notes.
* **Service provider:** SaleOto (`https://saleoto.com/`)
* **Terms of Service:** [https://saleoto.com/terms-of-service/](https://saleoto.com/terms-of-service/)
* **Privacy Policy:** [https://saleoto.com/privacy-policy/](https://saleoto.com/privacy-policy/)

No data is sent to `saleoto.com` until you explicitly paste your lead key (`xdhl_...`) and enable at least one form in **Settings → SaleOto**.

== Installation ==

1. Upload the `saleoto-lead-sync` folder to `/wp-content/plugins/` or install the plugin directly through the WordPress Plugins screen.
2. Activate the plugin through the **Plugins** screen in WordPress.
3. Open the [SaleOto app](https://saleoto.com/app), go to **Settings → Website Leads**, add your website domain, and copy your `xdhl_...` lead key once approved.
4. In WordPress admin, go to **Settings → SaleOto**, paste your lead key, select the customer lead forms you want to sync, and click **Save Settings**.

== Frequently Asked Questions ==

= Does this replace my existing form email notifications? =

No. Your existing form emails and storage continue working normally. SaleOto Lead Sync runs alongside them.

= What happens if saleoto.com is temporarily unreachable? =

Leads are saved to a local retry queue and automatically retried via WP-Cron for up to 3 days. You can also click "Retry Now" in Settings → SaleOto.

= Does this slow down my website frontend? =

No. The plugin loads zero CSS or JavaScript on the public frontend and sends leads asynchronously after the form response completes.

== Screenshots ==

1. Settings → SaleOto: connect your SaleOto lead key, choose which WordPress forms to sync, and monitor recent lead deliveries.

== Changelog ==

= 1.0.0 =
* Initial public release supporting 10 popular WordPress form plugins and the `saleoto_lead_send()` developer helper.
