## A/B Testing for Elementor – Product & Logic Overview

This document describes **what** the plugin does from a product perspective and **how** the main flows work end‑to‑end. It is the canonical reference for behaviour and UX.

---

## 1. Experiment Types

- **Full‑page test**
  - Tests two separate Elementor pages (A = control, B = variant).
  - Control keeps the original URL (and is what search engines see).
  - Variant lives at its own post ID and is served via a **cache‑friendly query param redirect** (`?abte_var=1`).

- **Section test** (single page)
  - Both variants live inside a single Elementor document.
  - Implemented by duplicating a selected section/container and hiding one of them at render time based on the assigned variant.

---

## 2. Experiment Lifecycle

### 2.1 Creation

**From Elementor editor**

1. User opens an Elementor page.
2. Floating button “A/B Test this page” opens the configuration modal.
3. User configures:
   - Experiment name (optional; defaults to `A/B Test: {Page title}`).
   - Goal type (URL, Form submission, Engagement, CTA click).
   - Goal options (goal page, scroll/time thresholds, etc.).
   - Traffic split (% of traffic to variant).
4. Plugin calls the REST endpoint `POST /abte/v1/experiments/create-full-page`.
5. Backend:
   - Validates capability (`edit_posts`/`manage_options` via `Menu::CAPABILITY`).
   - Duplicates the control page as a new draft (variant B).
   - Copies Elementor meta (`_elementor_data`, `_elementor_edit_mode`, `_elementor_template_type`, etc.).
   - Clears `post_content` for the variant so Elementor renders from `_elementor_data`.
   - Marks variant as `noindex` in SEO meta.
   - Creates an `abte_experiments` row with type `full_page`, status `draft`, traffic split, and JSON config (goal).
6. Editor opens the variant page in a **new tab** so the user can edit it.

**From wp‑admin → A/B Tests → Add New**

1. Admin chooses an Elementor page that is **not already in a running full‑page experiment**.
2. Admin fills the same configuration fields as in the editor popup.
3. Form submit calls a server‑side handler which:
   - Validates nonce.
   - Duplicates the page and Elementor meta.
   - Creates an experiment row as above.
   - Redirects the admin straight into Elementor editing the new variant.

### 2.2 Running an experiment

1. Variant page is edited and published.
2. In Elementor (on the control or variant), the floating UI shows experiment status and actions:
   - “Start experiment” (only when variant is published and experiment is `draft`).
   - “See A/B test results” when running/paused.
3. Starting the experiment:
   - Calls `POST /abte/v1/experiments/{id}/start`.
   - Sets status to `running`.
   - Updates the `NoCachePages` option and purges caches for control + variant pages (where supported).

### 2.3 Stopping / Completing

- **Stop / pause**
  - `POST /abte/v1/experiments/{id}/stop` → status `paused`.
  - Cache + internal experiment caches invalidated.

- **Apply winner**
  - Triggered via Elementor overlay or Experiments list in wp‑admin.
  - For full‑page tests:
    - Winner content is imported into the control page ID.
    - Losing variant page is trashed.
  - For section tests:
    - Loser section is removed from `_elementor_data`.
  - Experiment status is set to completed.

### 2.4 Deleting pages

- If **either the control or variant page** is deleted/trashed:
  - `before_delete_post` hook:
    - Finds any experiments where the page is `page_id` or `variant_page_id`.
    - Deletes the experiments and all associated tracking data (impressions, conversions, session metrics).

---

## 3. Variant Assignment & Caching

### 3.1 Full‑page experiments (cache‑friendly)

- On the bare URL (e.g. `/landing/`), the server always renders the **control**.
- On `template_redirect`, the plugin:
  - Looks up a running experiment for the current page.
  - If found and type is `full_page`, it:
    - Sets the current variant based on whether the URL has `?abte_var=1`.
    - Outputs a tiny inline JS snippet in `<head>` which:
      1. Reads/writes a cookie `abte_v{experiment_id}` = `control` or `variant`.
      2. If cookie is `variant` and URL **does not** have `?abte_var=1` → `location.replace()` to the same URL with `?abte_var=1`.
      3. If cookie is `control` and URL **does** have `?abte_var=1` → redirect back to the URL without the param.
- Result:
  - Hosts like Kinsta can cache `/landing/` and `/landing/?abte_var=1` separately.
  - Redirect happens **before paint**, so there is no visible flicker.
  - Deep links to the variant continue to work and respect the cookie.

### 3.2 Section experiments

- Both variants exist in a single Elementor document.
- Server‑side assignment uses `VariantService::get_or_assign_variant()`:
  - Uses `wp_rand()` and a cookie+session combo.
  - For section tests, `DONOTCACHEPAGE` is defined to avoid full‑page caching issues.
- Render‑time:
  - Elementor hooks (`section/container before_render`) hide the loser variant by adding `display:none !important` to the wrapper.

### 3.3 Cache‑aware page tracking list

- `NoCachePages` maintains an option with all page IDs that have **running** experiments.
- When experiments start/stop/apply winner:
  - It refreshes the list and optionally calls host‑specific purge APIs:
    - Kinsta clear‑cache endpoint.
    - WP Engine, LiteSpeed Cache, WP Rocket, SG Optimizer, WP Super Cache (when present).

---

## 4. Conversion Goals

All conversion goals are configured on the experiment and stored as JSON (`config_json`) with keys:

- `goal_type`: `url`, `form`, `engagement`, or `cta`.
- `goal_url`: full URL string (for URL goals).
- `goal_scroll_pct`: integer percent (engagement).
- `goal_time_sec`: integer seconds (engagement).
- `goal_form_selector` (legacy; now replaced in the UI by the `abte-cta` class pattern).

### 4.1 URL goal (“Thank‑you page”)

- User selects a **goal page** in the UI.
- Back end resolves it to a permalink and stores in `goal_url`.
- When a visitor reaches the goal page:
  - The plugin checks for experiments whose `goal_url` matches the page URL.
  - For each matching experiment, it reads the variant from its cookie.
  - Tracking script is enqueued in a “goal‑only” mode:
    - Sends a single `record-conversion` event with `goal_type = url`.
    - One conversion per session per experiment (stored in `sessionStorage` guard).

### 4.2 Form submission goal

- UX: “Add the CSS class `abte-cta` to your form”.
- Implementation:
  - Tracking JS listens for `submit` events on `form.abte-cta` (capturing).
  - On submit, if the current experiment goal type is `form`:
    - Sends one `record-conversion` with `goal_type = form`.
  - Works for standard and AJAX forms because it hooks into the DOM event, not page reload.

### 4.3 CTA click goal

- UX: “Add the CSS class `abte-cta` to the button or link”.
- Implementation:
  - Tracking JS listens for `click` events and checks `e.target.closest('.abte-cta')`.
  - On click, sends `record-conversion` with `goal_type = cta` once per session.

### 4.4 Engagement goal

- Configurable thresholds:
  - Scroll depth `%` (default 75).
  - Time on page in seconds (default 30).
- Logic (OR):
  - While the visitor is on the page, JS:
    - Tracks the maximum scroll depth.
    - Tracks time on page.
  - As soon as **either** threshold is reached, `record-conversion` with `goal_type = engagement` is sent.

---

## 5. Tracking & REST API

### 5.1 Frontend tracking script

- File: `assets/js/tracking.js`.
- Loaded only on:
  - Experiment pages (control or variant) with a running experiment.
  - Goal pages that serve as “thank‑you” URLs.
- Uses:
  - A lightweight session ID (PHPSESSID or short random token in `sessionStorage`).
  - `fetch` / `sendBeacon` / synchronous XHR fallback.
  - Events:
    - `record-impression`
    - `record-conversion`
    - `record-session-metrics`

### 5.2 REST endpoints

- Namespace: `abte/v1`.
- Endpoints:
  - `POST /record-impression`
  - `POST /record-conversion`
  - `POST /record-session-metrics`
- All three:
  - Are **publicly accessible** (`permission_callback` = `__return_true`) for cache‑compatibility.
  - Perform strict sanitization on input (e.g. `absint`, `sanitize_text_field`).
  - Verify that the experiment exists and is `running`.
  - Exclude users with `edit_posts` capability (contributors and above) from tracking results.

---

## 6. Data Model

Custom tables (prefixed with `abte_`):

- `abte_experiments`
  - Core experiment metadata (type, status, traffic split, goal config, page IDs).
- `abte_impressions`
  - Per‑session impressions per variant.
- `abte_conversions`
  - Per‑session conversions per variant and goal type.
- `abte_session_metrics`
  - Scroll depth and time on page aggregates.

Experiments and tracking rows are **deleted** when:

- An experiment is manually deleted in wp‑admin.
- A control/variant page is deleted (hooked into `before_delete_post`).

---

## 7. Admin UI Overview

- **Experiments list**
  - `WP_List_Table` showing status, type, control/variant, impressions, conversions, and conversion rate.
  - Row actions: Start, Stop, Apply winner, Delete.
  - Bulk actions: Start, Stop, Apply winner, Delete (with proper nonces and redirects).

- **Single experiment results**
  - Shows per‑variant stats and a basic “enough data” hint.
  - Uses the REST stats endpoint to fetch the latest numbers.

- **Settings page**
  - Global defaults such as traffic split and possibly future feature toggles.

---

## 8. Elementor Editor Integration

- Floating button in the editor canvas:
  - State‑aware: shows “A/B Test this page”, “Start experiment”, or “See A/B test results” depending on context.
  - Uses `elementor` JS APIs and events (e.g. after save) to detect publish events and update its visibility without page reload.
- Results overlay:
  - Fetches stats via REST.
  - Provides “Apply winner” directly from the editor.

# A/B Testing for Elementor — Plugin Logic (v1)

Product specification and implementation guide. Follow [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/) and [WordPress Security best practices](https://developer.wordpress.org/apis/security/) for all code.

---

## 1. Scope (v1 only)

- **First version:** basic A/B testing only.
- **Two experiment types:**
  1. **Full-page A/B split test** — entire Elementor page (Control vs Variant B).
  2. **Section A/B test** — one block/section on a page (limit **one** section test per page in v1).
- **Elementor-native:** built for Elementor; native widget/section experience, section-level testing inside the editor. Differentiation: “built for Elementor, section-level testing inside the editor.”
- **Future:** same functionality planned for Gutenberg, implemented in a Gutenberg-native way (separate effort after this plugin is shipped).

---

## 2. Test types (detailed)

### 2.1 Section test

- **Start:** Right-click any Elementor **section** → “A/B Test this section.”
- **Behaviour:** Plugin duplicates that section **inline** in the same document as Variant B; Variant B is editable natively in the editor.
- **UI:** Variant B has a **visible badge** in the editor (e.g. “Variant B” / “A/B Test”).
- **Limit (v1):** One section test per page only.

### 2.2 Full-page test

- **Start:** Flask/test icon in the **Elementor top bar** (e.g. next to Preview/Update).
- **Behaviour:**
  - Plugin **duplicates the entire page** as a new **draft** (Variant B).
  - User edits Variant B in a **separate tab** (separate page ID).
  - Variant B is **auto-set to noindex** (no SEO indexing of the variant URL).

---

## 3. Variant assignment & rendering

- **Session identification:** Mandatory **PHPSESSID** (PHP session cookie). No new cookies introduced by the plugin.
- **Assignment:** **Server-side**, in PHP, using the session. Same session → same variant. No client-side assignment.
- **Rendering:** As **server-side / cookieless as possible** — variant chosen in PHP before HTML output so the correct variant is sent in one response (flicker-free by definition).
- **No consent complexity:** Relies only on standard PHP session; no extra consent/cookie banners for the test itself.
- **Caching:** Plugin must **force-disable cache** for requests that participate in A/B tests (for the tested page and any variant). Integrate with popular caching plugins/tools (e.g. cache bypass or no-cache headers for pages under test) so users do not see a cached version instead of the A/B variant.

---

## 4. Conversion goals (three types)

1. **URL goal — “Visitor reaches URL after seeing variant”**  
   User pastes a thank-you (or target) page URL. Conversion = visitor who saw the variant later lands on that URL (same session). No form or scroll logic.

2. **Form submission**  
   - Dropdown of **detected form plugins:** WPForms, Gravity Forms, Contact Form 7, Elementor Forms.  
   - Optional: specific form ID.  
   - **Fallback:** manual CSS selector for the form/submit button if needed.  
   Conversion = form submit detected (e.g. via JS event or form action) for a visitor who saw the variant in that session.

3. **Engagement only**  
   No explicit conversion event. Criteria: **scroll depth** + **time on page** (e.g. “scrolled 75% and stayed 30 seconds”). Tracked in the lightweight JS; conversion sent when thresholds are met.

---

## 5. Tracking

- **Frontend:** Super-lightweight **deferred JS** (~4KB). Load after main content; minimal impact on LCP.
- **Sending data:** Prefer **`navigator.sendBeacon()`** for reliability (e.g. on fast bounce or tab close).
- **When to send:** Fire on **`visibilitychange`** (e.g. tab hidden / page unload) so impressions and conversions are sent even when the user leaves quickly.
- **Storage:** Impressions and conversions stored in the **WordPress database** (custom tables or existing experiment tables).
- **Performance:** Use **transient cache** for “active test for this page/section” so we do **not** hit the database on every front-end request; only invalidate when experiments are started/stopped/edited.

---

## 6. Results & entry points

### 6.1 In Elementor editor

- **Badge:** Small **live badge** on the tested section (section test) or on the page (full-page test). Indicates that an A/B test is running.
- **Overlay:** Clicking the badge opens a **minimal overlay** with:
  - Impressions per variant  
  - Conversions per variant  
  - Conversion rate per variant  
  - **Confidence indicator:** e.g. green = statistically significant, grey = still collecting data.

### 6.2 In WordPress admin

- **Menu:** “A/B Tests” (or similar) in WP-Admin.
- **List:** Table of **all** experiments — active and past. Columns: name, type (section / full page), status, page, variants, dates, quick stats.
- **Actions:** Start, stop, view full results. **Create new URL-level (full-page) test** from this screen as well (route for “new experiment” from plugin menu).
- **Full results:** Click a row (or “View results”) → full results view: impressions, conversions, rates, confidence, timeline if needed.

### 6.3 Apply winner (ending a test)

- **Manual:** “Apply Winner” button in both:
  - The **editor overlay** (section or full-page), and  
  - The **admin table** (per experiment).
- **Section test:**  
  - Losing variant **section is deleted**.  
  - Winning variant **badge removed**; section becomes a normal Elementor section.
- **Full-page test:**  
  - **Winning variant content** is **imported into the original page ID** (URL stays the same).  
  - **Losing page** is **moved to trash**.  
  - **noindex** removed from the original (winning) page as applicable.
- **Optional automatic winner (v1 or near-term):**  
  - Setting: **confidence threshold** + optional **email notification**.  
  - Automatic winner can be:  
    - **Time-based:** “End experiment in X days and apply winner,” or  
    - **Session-based:** “After N sessions (e.g. 1000) and clear winner” (e.g. Bayesian pick-the-winner).  
  - Automatic application should still respect “user confirmation” where possible (e.g. email: “Winner is A; click to apply” rather than applying without any notice).

---

## 7. Settings page

- **Email notifications:** Toggle for notifications (e.g. when test reaches significance or when auto-winner is applied).
- **Default traffic split:** e.g. 50/50 Control vs Variant B.
- **Losing page on test end:** Trash vs delete (for full-page tests).
- **Planned (next version):** GA4 Measurement ID field — **out of scope for v1**.

---

## 8. Explicitly out of scope (v1)

- Multivariate testing (more than two variants or multiple elements).
- Multiple simultaneous tests on the same page.
- WooCommerce integration.
- Heatmaps, session recording, segmentation.
- AI suggestions.
- **Automatic winner application without user confirmation** (optional auto-winner with notification is acceptable).
- Cross-session persistent assignment (v1 is session-based only).
- Redirect-based full-page testing outside Elementor (we stay Elementor-native: duplicate page as draft, same domain, Elementor-edited).

---

## 9. Security & guidelines

- **Security:** Follow [WordPress APIs – Security](https://developer.wordpress.org/apis/security/): nonces, capability checks, escaping, prepared statements, validation/sanitization, no direct DB without `$wpdb`, safe file access.
- **Plugin guidelines:** Follow [WordPress Plugin Handbook](https://developer.wordpress.org/plugins/): naming, hooks, options, uninstall cleanup, i18n, accessibility, performance.
- **Data:** Store only what’s needed; avoid storing PII in experiment/impression tables where possible; document retention if needed for future compliance.

---

## 10. Summary table

| Area              | v1 behaviour |
|-------------------|--------------|
| Test types        | Full-page A/B; Section A/B (one per page). |
| Assignment        | Server-side, PHP session (PHPSESSID), no new cookies. |
| Rendering         | Server-side, flicker-free; cache disabled for tested pages. |
| Goals             | URL reach, form submit (with form plugin dropdown + selector fallback), engagement (scroll + time). |
| Tracking          | ~4KB deferred JS; sendBeacon; visibilitychange; DB storage; transient cache for active test. |
| Results           | Editor badge + overlay; WP-Admin list + full results; “Apply Winner” in both. |
| Apply winner      | Section: delete loser section, keep winner, remove badge. Full page: import winner into original ID, trash loser, fix noindex. |
| Settings          | Email toggle, default split, losing-page behaviour (trash/delete). GA4 out for v1. |

This document is the single source of truth for v1 plugin logic and should be updated when scope or behaviour changes.
