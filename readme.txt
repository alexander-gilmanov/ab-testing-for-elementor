=== A/B Testing for Elementor ===
Contributors: melograno
Tags: elementor, ab-testing, split-testing, experiments, conversion
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 7.4
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Run split-test experiments on any Elementor page — measure what actually converts.

== Description ==

**A/B Testing for Elementor** is a free, simple A/B testing tool lets you create full-page A/B tests directly from the Elementor editor.

You can:

- Start a full-page experiment from the Elementor editor with a single click.
- Duplicate the current page as a draft variant (B) while keeping the original as control (A).
- Route traffic between control and variant in a cache-friendly way using a tiny inline script that redirects variant visitors to a `?abte_var=1` URL **before** the page is painted (no visible flickering).
- Track impressions, conversions and simple engagement metrics.
- Define a winner and automatically merge the winning version back into the control page.

**Plugin story**:

While working on Elementor websites, I was always surprised to see how complicated it is to run a simple A/B test to see if one page version (H1, image, tagline, etc.) works better than the other.

There are lots of good tools for conversion rate optimization, but most are either targeted towards eCommerce funnels, or are too expensive and generally an "overkill".

With the most regular website, often you just want to know: how deep do people scroll and/or how long do they stay on one version of a page vs. the other? Small, simple optimizations can make the whole difference in the world.

Google Optimize was an excellent tool, but it was sunset a few years ago, leaving many of Elementor website creators with not much choice.

Also, many tools are frontend-heavy, causing flickering, or loading complex scripts (e.g. heatmap tracking) on most page loads, influencing website performance.

So I decided to create a **free, super-straightforward, super-lightweight addon to Elementor, that would allow running A/B tests very easily** and make sure it doesn't hit the same pain points: frontend tracking logic stays extremely lightweight, and the variant selection happens on backend.

The plugin is built to follow WordPress and Elementor best practices:

- Uses a custom database table for experiments and tracking data.
- Integrates with Elementor only when Elementor is active.
- Uses nonces and capability checks for all admin and REST operations.
- Stores only anonymous session and page level metrics; no personal data by default.

=== Key features ===

- **Full-page A/B tests for Elementor pages**
  - Create experiments from the Elementor editor (floating button) or from **A/B Tests → Add New**.
  - Variant B is created as a draft duplicate with `noindex` meta so it does not compete in search.

- **Conversion goals**
  - **Thank-you page (URL)** – conversion when the same-session visitor lands on a specific page (goal page).
  - **Form submission** – add the CSS class `abte-cta` to the form; a submit event (including AJAX forms) triggers a conversion.
  - **CTA click** – add the CSS class `abte-cta` to any button or link; a click triggers a conversion.
  - **Engagement goal** – conversion counted when either scroll depth OR time-on-page threshold is reached.

- **Lightweight tracking**
  - Small tracking script loaded only on experiment pages and goal pages.
  - Uses the WordPress REST API for impressions, conversions and engagement metrics. Endpoints validate and sanitize all inputs and only accept events for running experiments.
  - One conversion per session per experiment per goal type (client- and server-side guarded).

- **Results and “Apply winner”**
  - Experiments list table in wp-admin with impressions, conversions and rates for control and variant.
  - Single experiment results screen with basic significance hints.
  - “Apply winner” action that merges the chosen version back into the control page ID and marks the experiment as completed.

- **Elementor editor integration**
  - Floating button on Elementor editor pages:
    - “A/B Test this page” when no experiment exists.
    - “Start experiment” on the variant page when an experiment is configured but not yet running.
    - “See A/B test results” once the experiment is running (control and variant).
  - Stats and actions overlay inside the editor so you can review performance without leaving Elementor.

=== Data & privacy ===

By default, the plugin tracks:

- Anonymous **session identifier** (derived from `PHPSESSID` or a short random token stored in `sessionStorage`).
- **Page ID**, experiment ID and variant name (control/variant).
- **Impressions**, **conversions** and optional **engagement metrics** (scroll depth %, time on page in seconds).

The plugin does **not**:

- Store names, emails or any form submission fields or any other data that can help identify specific users or behaviors.
- Store IP addresses explicitly.
- Send data to any external URL; everything is stored in your WordPress database.

If you use it on a production site, you may still want to:

- Mention A/B testing / analytics in your privacy policy.
- Obtain user consent where your jurisdiction requires it.

== Installation ==

1. Upload the plugin zip via **Plugins → Add New → Upload Plugin**, or copy the plugin folder into `wp-content/plugins/`.
2. Activate the plugin from **Plugins → Installed Plugins**.
3. Make sure **Elementor** is installed and active (the plugin requires Elementor).

=== Creating your first experiment ===

**Option 1 — From the Elementor editor**

1. Edit an Elementor page that you want to test.
2. Click the floating “A/B Test this page” button in the editor.
3. Choose a **goal type** (URL, Form, Engagement, CTA click) and traffic split.
4. Create the experiment; a draft variant B page will be created and opened in a new tab.
5. Edit and publish the variant page.
6. On the variant page in the editor, use the “Start experiment” button to start routing traffic.

**Option 2 — From wp-admin**

1. Go to **A/B Tests → Add New Experiment**.
2. Select the page to test and configure the conversion goal.
3. Create the experiment; a draft variant B is created automatically.
4. Edit and publish the variant page in Elementor.
5. Start the experiment from the Elementor editor or from the Experiments list.

== Frequently Asked Questions ==

= Does this plugin work without Elementor? =

No. The plugin is built specifically for Elementor pages and requires Elementor to be active. If Elementor is not installed or is deactivated, the integration code is skipped and the plugin will not attempt to run experiments.

= Does this plugin store personal data (GDPR/CCPA)? =

By default, the plugin stores:

- Session IDs (random tokens or derived from the PHP session).
- Page IDs, experiment IDs, variant labels.
- Impressions, conversions, and aggregated engagement metrics.

It does **not** store form field values, emails, names, or IP addresses explicitly. However, because it involves analytics, you should still mention it in your privacy policy and follow your local regulations.

= How do I track a form submission? =

1. In your experiment’s goal settings, choose **Form submission**.
2. In Elementor, select the form widget (or form container / shortcode wrapper).
3. Go to **Advanced → Layout → CSS classes**.
4. Add the class `abte-cta`.

When that form is submitted (including via AJAX), the tracking script will record a form conversion once per session.

= How do I track a CTA button or link click? =

1. Choose **CTA click** as the goal type.
2. In Elementor, select the button or link widget.
3. Go to **Advanced → Layout → CSS classes**.
4. Add the class `abte-cta`.

Any click on that element will be recorded as a CTA conversion once per session.

= Will this conflict with caching plugins or managed hosts? =

Full-page tests are designed to be cache-friendly:

- The canonical URL always serves the **control**.
- A tiny inline script runs before paint, assigns the visitor to control/variant via a short-lived cookie, and redirects variant visitors to the same URL with `?abte_var=1`.
- Hosts like Kinsta can safely cache `/page/` and `/page/?abte_var=1` separately.

For section tests (both variants in one page), the plugin still relies on `DONOTCACHEPAGE` and may require your caching plugin to respect that constant.

== Screenshots ==

1. Elementor editor floating button to start an A/B test on the current page.
2. Experiment configuration modal with goal type and traffic split.
3. Experiments list table in wp-admin with impressions, conversions, and conversion rate.
4. Single experiment results screen with control vs variant stats and “Apply winner” actions.

== Changelog ==

= 0.1.0 =
2.3.2026 - Initial public release.
* Full-page A/B tests for Elementor pages (create from editor and from wp-admin).
* Conversion goals: URL, Form submission (class-based), Engagement (scroll OR time), CTA click (class-based).
* Server-side variant routing with anonymous session-based assignment.
* Lightweight tracking script using the WordPress REST API and nonces.
* Experiments admin UI with results screen and “Apply winner” (merge variant back into control).

