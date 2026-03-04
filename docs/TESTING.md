## A/B Testing for Elementor – Testing Guide

This document describes **how to verify** the plugin works correctly. It focuses on manual end‑to‑end tests a reviewer or developer can run on a clean site.

---

## 1. Environment Setup

- WordPress ≥ 6.4, PHP ≥ 7.4.
- Elementor ≥ 3.18.
- A standard caching setup is fine (including managed hosts like Kinsta); full‑page tests are designed to be cache‑compatible.
- Install and activate **A/B Testing for Elementor**.

Create:

- One simple Elementor page (e.g. “Landing A”).
- One separate “Thank‑you” page.

---

## 2. Full‑Page Experiment – URL Goal

1. Edit “Landing A” in Elementor.
2. Click **“A/B Test this page”**.
3. Configure:
   - Goal type: **URL**.
   - Goal page: select the “Thank‑you” page.
   - Traffic split: 50%.
4. Click **Create A/B test**.
   - A new tab opens with “Landing A (Variant B)” as a draft in Elementor.
5. Publish the variant page.
6. Back in Elementor:
   - On the variant tab, use **“Start experiment”**.

Verification:

- Visit the **control URL** in an incognito window multiple times:
  - Some visits should end up on the base URL; others should end up on `?abte_var=1`.
  - There should be **no visible flicker**: redirects happen before the page is painted.
- Visit the **thank‑you page**:
  - Ensure the tracking script is loaded.
  - Reload a few times; each session should only record one conversion per experiment.
- In wp‑admin → **A/B Tests → Experiments**:
  - Confirm impressions and conversions increase over time.

---

## 3. Full‑Page Experiment – Form Submission Goal

Preconditions:

- A working form on the tested page (Elementor form, WPForms, or other form widget).

Steps:

1. Create/edit a full‑page experiment for the page.
2. Set **Goal type: Form submission**.
3. In Elementor, select the form widget/container.
4. Go to **Advanced → Layout → CSS classes** and add: `abte-cta`.
5. Start the experiment.

Verification:

- Visit the page as an anonymous user.
- Submit the form multiple times.
  - The first successful submit in a session should record a conversion.
  - Additional submits in the same session should not increment the conversion count.
- Check:
  - Network panel for `record-conversion` requests (`goal_type = form`).
  - Experiments results screen for updated conversions.

---

## 4. Full‑Page Experiment – CTA Click Goal

1. Create/edit a full‑page experiment.
2. Set **Goal type: CTA click**.
3. In Elementor, select a button or link to track.
4. Add CSS class `abte-cta` under **Advanced → Layout → CSS classes**.
5. Start the experiment.

Verification:

- Visit the page as an anonymous user.
- Click the CTA element several times.
  - Network panel should show `record-conversion` with `goal_type = cta`.
  - Only the first click per session should count as a conversion.

---

## 5. Full‑Page Experiment – Engagement Goal

1. Create/edit a full‑page experiment.
2. Set **Goal type: Engagement**.
3. Configure thresholds:
   - Scroll depth (e.g. 50%).
   - Time on page (e.g. 15 seconds).
4. Start the experiment.

Verification:

- Scenario A (scroll only):
  - Scroll past the configured percentage quickly, then leave the page before the time threshold.
  - Expect an `engagement` conversion (OR logic).
- Scenario B (time only):
  - Don’t scroll, but stay on the page until the time threshold passes.
  - Expect an `engagement` conversion.
- Confirm conversions appear in the results screen.

---

## 6. Section Experiment

1. Edit an Elementor page with at least one section/container that can be duplicated.
2. Use the editor integration (once available) or the REST endpoint to create a **section experiment**:
   - Internally, this duplicates a section and stores control/variant element IDs.
3. Start the experiment.

Verification:

- On the front‑end, reload as anonymous visitor:
  - You should always see **exactly one** of the two sections (A or B), never both.
  - Use dev tools to confirm the hidden section has `display:none !important`.

---

## 7. Admin UI & Permissions

### 7.1 Experiments list

- Go to **A/B Tests → Experiments**.
- Verify:
  - Columns: page, variant, type, status, impressions, conversions, rate.
  - Row and bulk actions: Start, Stop, Apply winner, Delete.
  - Applying actions refreshes the page without “headers already sent” warnings.

### 7.2 Single experiment results

- From the list, click “View results” (or similar).
- Verify:
  - Both control and variant stats appear.
  - If both variants have at least a small baseline of data, the “not enough data” message behaves as expected.

### 7.3 Capabilities

- As an **anonymous visitor**:
  - Variant routing and tracking must work.
- As a logged‑in user with `edit_posts` (Contributor+):
  - No A/B routing should occur on the front‑end.
  - REST tracking endpoints should return `{ ok: false, reason: "excluded" }`.

---

## 8. Caching Scenarios

### 8.1 Kinsta / aggressive full‑page caching

- Enable Kinsta page cache (or similar).
- Start a full‑page experiment on a page.
- Visit multiple times in fresh incognito windows:
  - Confirm that sometimes you see control, sometimes variant (via `?abte_var=1`).
  - Confirm the host caches **both URLs separately**.
- Stop the experiment:
  - Check that `NoCachePages::refresh()` is called and cache purges are triggered (where supported).

### 8.2 Section tests

- For section tests, `DONOTCACHEPAGE` is defined.
- Confirm your caching plugin respects that and does not cache those pages.

---

## 9. Deletion & Cleanup

1. Create a running full‑page experiment.
2. From wp‑admin → Pages, delete **only the variant** page.
3. Verify:
   - The experiment and its tracking rows are deleted.
   - No orphaned experiment appears in the Experiments list.
4. Repeat by deleting the **control** page instead; expect the same cleanup.

---

## 10. Build & Release Sanity

When preparing a release:

1. Run the `build.sh` script from the plugin root.
2. Check that:
   - `build/ab-testing-for-elementor/` contains all runtime PHP + assets + `vendor/`.
   - Dev‑only assets (tests, docs, scaffolding `.md`) are excluded from the zip.
3. Install the generated zip on a clean WordPress site:
   - Plugin should work **without** running Composer.

# Testing A/B Testing for Elementor

This document describes how to run the automated test suite and how E2E (browser) testing can be set up.

## PHPUnit test suite (backend / API / integration)

The plugin uses **PHPUnit** with the **WordPress test suite** (wordpress-tests-lib). Tests cover:

- **Data layer**: Creating, reading, updating experiments and tracking (impressions, conversions, session metrics); stats aggregation.
- **Variant assignment**: Cookie/session and traffic split (0 / 100 % deterministic).
- **REST API**: Creating experiments (full-page), start/stop, stats, apply-winner; tracking endpoints (impression, conversion, session metrics) with nonce.
- **Apply winner**: Full-page (control/variant) and section (remove loser element).
- **Integration**: Full lifecycle (create → start → record all goal types → stats → apply winner); variant assignment respects split.

### Prerequisites

- PHP 7.4+
- Composer
- MySQL/MariaDB (for WordPress test DB)
- Subversion (`svn`) and `curl` (for installing the test suite)
- Optional: `jq` (for “latest” WP version)

### 1. Install PHP and Composer dependencies

```bash
cd /path/to/wp-content/plugins/abtest
composer install
```

This installs PHPUnit and Yoast PHPUnit Polyfills.

### 2. Install the WordPress test suite

You need the WordPress test library so that PHPUnit can bootstrap WordPress.

**Option A — Use the provided script (Linux/macOS):**

```bash
chmod +x bin/install-wp-tests.sh
./bin/install-wp-tests.sh [wp_version] [db_name] [db_user] [db_pass] [db_host]
```

Defaults: `wp_version=latest`, `db_name=wordpress_test`, `db_user=root`, `db_pass=`, `db_host=localhost`.  
The script installs the test suite under `$TMPDIR/wordpress-tests-lib` (e.g. `/tmp/wordpress-tests-lib`).

**Option B — Use WP-CLI (if you use wp-env or have WP-CLI):**

```bash
wp scaffold plugin-tests abtest --plugin=ab-testing-for-elementor
# Then install the test suite as suggested by the command (often via install-wp-tests.sh).
```

**Option C — Manual:**  
Download [wordpress-tests-lib](https://developer.wordpress.org/block-editor/reference-guides/testing/overview/) and set `WP_TESTS_DIR` to its path.

### 3. Set environment (if needed)

If the test suite is not in `/tmp/wordpress-tests-lib`, set:

```bash
export WP_TESTS_DIR=/path/to/wordpress-tests-lib
```

`phpunit.xml.dist` uses `WP_TESTS_DIR` with a default of `/tmp/wordpress-tests-lib`, so you only need to export it if you use a different path.

### 4. Run PHPUnit

From the plugin root:

```bash
./vendor/bin/phpunit
```

Run a specific test file or group:

```bash
./vendor/bin/phpunit tests/Data/ExperimentRepositoryTest.php
./vendor/bin/phpunit tests/REST/ExperimentsControllerTest.php
./vendor/bin/phpunit --testsuite "AB Testing for Elementor"
```

With coverage (optional):

```bash
./vendor/bin/phpunit --coverage-html build/coverage
```

### Test layout

| Directory / file | What it tests |
|------------------|----------------|
| `tests/TestCase.php` | Base case (admin user, REST nonce, post factory). |
| `tests/Data/ExperimentRepositoryTest.php` | CRUD, find_running_for_page, find_running_full_page_for_page, find_all, count_all. |
| `tests/Data/TrackingRepositoryTest.php` | record_impression, record_conversion, record_session_metrics, get_stats, goal types. |
| `tests/Frontend/VariantServiceTest.php` | Cookie/session variant, split 0 → control, split 100 → variant, get_current_variant. |
| `tests/Elementor/DocumentHelperTest.php` | duplicate_element_in_content (top-level and nested). |
| `tests/REST/ExperimentsControllerTest.php` | create-full-page, start, stop, get_stats, apply-winner. |
| `tests/REST/TrackingControllerTest.php` | record-impression, record-conversion, record-session-metrics (nonce, running check). |
| `tests/Admin/ApplyWinnerTest.php` | apply full-page (control/variant), apply section (remove loser). |
| `tests/Integration/ExperimentLifecycleTest.php` | Full lifecycle and variant assignment. |

---

## E2E (browser / headless) testing

E2E tests are not run by the PHPUnit suite. They require a running WordPress site with Elementor and the plugin active. Use them to verify:

1. **Editor**: Creating A/B tests from the Elementor editor (full-page, section), stopping/deleting/cancelling, defining winner.
2. **Frontend**: Control vs variant served correctly per traffic split (cookies/session).
3. **Tracking**: Stats (impressions, conversions — URL, form, engagement) sent correctly.
4. **Isolation**: Non-tested pages are unaffected.
5. **Performance**: No obvious regressions (e.g. layout, load time).

### Option 1: Playwright (recommended)

From the plugin root:

```bash
npm install
npx playwright install
```

Then set `BASE_URL` if your site is not at `http://elementor-ab.local`:

```bash
BASE_URL=http://yoursite.local npx playwright test
```

Optional env vars: `WP_ADMIN_USER`, `WP_ADMIN_PASSWORD` for the example login spec.

Create `e2e/playwright.config.ts` (or `.js`) with `baseURL` pointing to your local WP (e.g. `http://elementor-ab.local`). Write specs that:

- Log in as admin, open a page in Elementor, trigger “A/B Test this page” (or equivalent), assert experiment creation.
- Visit the frontend with a clean profile, check cookie `abte_v{id}` and that control or variant content is shown.
- Trigger a conversion (e.g. visit thank-you URL, submit form, or fire engagement) and then check stats via REST or admin.

Example run:

```bash
npx playwright test
```

### Option 2: Cypress

Same idea: `baseUrl` to your WP site, specs for login, editor flows, frontend visit, and tracking checks.

### Option 3: Manual checklist

Use the sections in “E2E (browser / headless) testing” above as a manual test checklist when releasing or after big changes.

---

## CI

To run the PHPUnit suite in CI:

1. Install PHP, Composer, MySQL, and (if using the script) `svn`/`curl`.
2. Run `composer install`.
3. Run `bin/install-wp-tests.sh` with your CI DB credentials (or use a pre-installed `WP_TESTS_DIR`).
4. Run `./vendor/bin/phpunit`.

You can add a step to run E2E (Playwright/Cypress) against a staged site if you have one in CI.
