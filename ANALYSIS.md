## A/B Testing for Elementor – Design Notes & Trade‑offs

This document captures **why** certain architectural decisions were made, especially around caching, security, and UX. It is not shipped in the production zip.

---

## 1. Caching & Variant Delivery

### 1.1 Problem

Managed hosts like **Kinsta** use aggressive full‑page caching and may:

- Ignore PHP‑level cache headers (`DONOTCACHEPAGE`, `Cache-Control`).
- Strip `Set-Cookie` headers on cached responses.

This breaks classic server‑side A/B routing because:

- The first visitor to a page “locks in” the cached HTML for everyone else.

### 1.2 Chosen solution: query‑param variant URLs

Instead of trying to bypass or fight the cache, the plugin:

- Always serves the **control** on the canonical URL.
- Uses an inline `<script>` in `<head>` to:
  - Assign a visitor to `control` or `variant` via a short cookie.
  - Redirect variant visitors to `?abte_var=1` using `location.replace()` **before paint**.

Implications:

- Hosts can cache `/page/` and `/page/?abte_var=1` independently.
- No flicker: redirect happens before the DOM is rendered.
- SEO:
  - Variant URLs are marked with canonical back to the control.
  - `noindex, follow` meta is added on variant URLs.

Alternatives considered:

- **Server‑side “force no‑cache”**:
  - Rejected because some hosts override or ignore PHP headers.
- **Always bypass cache for experiment pages**:
  - Would require host‑specific rules and would not be portable.

---

## 2. Tracking Security vs. Cache Compatibility

### 2.1 Problem

- The WordPress REST API normally uses nonces (`X-WP-Nonce`) to protect write operations.
- However, cached pages can keep serving **expired** nonces for long periods.
  - Result: tracking endpoints fail in production, even though the code is correct.

### 2.2 Chosen solution: public endpoints with strict validation

- All tracking routes (`record-impression`, `record-conversion`, `record-session-metrics`) use:
  - `permission_callback = '__return_true'`.
  - Tight input validation and sanitization on every request.
  - A required `experiment_id`, `variant`, `session_id`, and `page_id`.
  - A check that the experiment exists and is in `running` state.
- Additional protection:
  - Users with `edit_posts` are ignored server‑side, so logged‑in editors/admins don’t affect stats.

Rationale:

- Tracking is **append‑only analytics**, not a privileged data‑modifying operation.
- The risk of abuse is low and mostly limited to someone artificially inflating/deflating stats, which is not critical in this context.
- Using nonces would make the plugin unreliable behind full‑page caches.

---

## 3. Namespaces, `strict_types`, and `ABSPATH`

### 3.1 PHP parsing constraints

PHP enforces:

- `declare(strict_types=1);` must appear at the very top of the file (after `<?php` and docblock only).
- `namespace` must follow `declare` (or be the first statement).

Because of this:

- We removed `ABSPATH` guards from **namespaced class files** and rely on:
  - The main plugin file to prevent direct access.
  - Composer’s autoloader to include class files only when needed.

This satisfies both:

- PHP parse rules for `strict_types`.
- WordPress’s plugin review requirements when combined with a guarded main file.

---

## 4. Composer & `vendor/` in Production

Trade‑offs:

- Shipping `vendor/`:
  - Increases plugin size slightly.
  - Avoids requiring end‑users to run Composer.
- Rebuilding `vendor/` during `build.sh`:
  - Ensures only **production** dependencies are included (`--no-dev`).
  - Keeps the distributed package smaller and cleaner.

Decision:

- We keep Composer as a dev‑time tool but **also** run it in the build step so that:
  - The source tree remains developer‑friendly.
  - The final zip has a fully self‑contained `vendor/` directory.

---

## 5. Excluding Logged‑in Contributors+ from Experiments

Why:

- Designers, marketers, and developers often preview sites while logged in.
- Their behaviour can heavily skew A/B test results.

Implementation:

- On the front‑end routing side:
  - If the current user can `edit_posts`, variant routing is skipped.
- On the tracking side:
  - REST controllers return `{ ok: false, reason: "excluded" }` for users with `edit_posts`.

Result:

- Only anonymous visitors and subscribers are counted in experiments.

# Scaffolding Analysis — A/B Testing for Elementor

## Overall verdict

The scaffold is **logical and well aligned** with current WordPress and Elementor practices. A few minor updates and one structural improvement (templates) are recommended.

---

## What’s done well

### Architecture

- **Single entry point** (`ab-testing-for-elementor.php`): ABSPATH check, constants, autoload, activation/deactivation, `plugins_loaded` bootstrap. No logic in the root file beyond wiring.
- **PSR-4 + Composer**: `ABTestingForElementor\` → `src/`, `composer dump-autoload -o`. Standard and maintainable.
- **Custom table vs CPT**: Documented choice (schema, indexes, no post bloat). `dbDelta` in Activator, versioned schema, uninstall drops table. Matches common 2026 practice for non-content data.
- **Separation of concerns**: Activator (tables, options), Deactivator (cron, rewrites), uninstall (data removal only on delete). Repository for data access; admin UI in Menu/Pages/Tables; Elementor in Integration.

### WordPress

- **Headers**: `Requires at least: 6.4`, `Requires PHP: 7.4`, `Requires Plugins: elementor` (WP 5.5+) — dependency declaration is correct.
- **Security**: Capability checks (`manage_options`, `activate_plugins`), `check_admin_referer` for actions, `esc_*` in output, prepared SQL with whitelisted `orderby`.
- **i18n**: Text domain `ab-testing-for-elementor`, `load_plugin_textdomain` on `init`, `esc_html__` / `esc_html_e` in user-facing strings.
- **Admin**: Menu and submenu; assets enqueued only on plugin pages (`strpos( $hook_suffix, MENU_SLUG )`).

### Elementor

- **Conditional load**: `did_action('elementor/loaded')`, version check, `elementor/init` before Integration. No fatal if Elementor is missing.
- **Hooks**: `elementor/widgets/register`, `elementor/controls/register`, `elementor/editor/after_enqueue_scripts|styles`, `elementor/frontend/after_enqueue_scripts`, `elementor/elements/categories_registered`. Matches current Elementor addon docs.
- **Editor assets**: Script + style, dependency on `elementor-editor`, `wp_localize_script` for AJAX URL, nonce, i18n.

### Data layer

- **ExperimentRepository**: Prepared statements, `$wpdb->esc_like` for search, orderby whitelist. Methods for list, count, single, and `find_running_for_page` for future frontend.
- **WP_List_Table**: Correct subclass, `prepare_items`, column callbacks, bulk actions, search box. Fits core patterns.

---

## Minor improvements (2026)

| Area | Suggestion |
|------|------------|
| **PHP** | Composer `require.php` could be `>=8.0` or `>=8.1` for new work; 7.4 is still valid but 8.x is the common baseline. |
| **Activation** | `current_user_can('activate_plugins')` in Activator can fail when the plugin is activated without a user (e.g. some automated installs). Consider running `create_tables()` unconditionally and only skip optional defaults if no user, or document the edge case. |
| **REST** | SCAFFOLD already notes a future REST controller for the editor; when you add it, use `register_rest_route` and permission callbacks (e.g. `current_user_can('manage_options')`). |

Nothing here blocks the current scaffold; these are refinements.

---

## Template separation (HTML vs PHP)

You asked about moving HTML out of PHP. Right now:

- **ExperimentsPage::render()** contains the main inline HTML (wrap, heading, form, list table).
- **Plugin.php** uses `printf()` for two short admin notices (single-line markup).
- **ExperimentsTable** builds HTML in `column_*` methods with `sprintf()` — that’s the usual WP_List_Table pattern; core does the same. Extracting each cell to a file would be heavy and non-standard.

So the **practical improvement** is to separate the **page layout** (ExperimentsPage) into a dedicated template file. That gives:

1. Clear split: PHP = logic and data; template = structure and output.
2. Easier editing of markup and styling without touching controller code.
3. A pattern you can reuse for future admin pages (e.g. experiment edit screen).

**Approach used in this repo**

- **`templates/admin/`** — PHP template files that receive variables and output HTML.
- **Controller** (e.g. `ExperimentsPage`) prepares data, sets variables, then **includes** the template. No custom “View” class required; WordPress and many plugins use this “include with vars” pattern.

Concretely:

- New file: `templates/admin/experiments-page.php` with the current experiments page HTML.
- `ExperimentsPage::render()` builds `$table`, passes any other needed vars (or the template uses constants like `Menu::MENU_SLUG`), then `include ABTE_PLUGIN_DIR . 'templates/admin/experiments-page.php';`.

Admin notices in `Plugin.php` are one-liners; they can stay as `printf` or be moved to tiny `templates/admin/notices/…` partials later if you want full consistency.

---

## Summary

- **Scaffolding**: Solid, logical, and in line with 2026 WordPress and Elementor practices.
- **Templates**: The only meaningful HTML block (experiments list page) has been moved to `templates/admin/experiments-page.php` so HTML is separated from PHP logic; the rest (notices, table cells) can stay as-is without hurting best practices.
