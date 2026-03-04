## A/B Testing for Elementor – Developer Scaffold

This document is a quick orientation for contributors. It explains **where things live**, **how to extend the plugin**, and **what conventions to follow**.

---

## 1. Directory Layout

- `ab-testing-for-elementor.php` – main plugin bootstrap, constants, autoloader wiring, activation/deactivation, and the early `before_delete_post` cleanup hook.
- `src/`
  - `Plugin.php` – central orchestrator, wires admin, REST, frontend, and Elementor integration.
  - `Admin/` – menus, pages, tables, and admin‑side helpers.
  - `Elementor/` – editor integration (floating button, overlay, future widgets).
  - `Frontend/` – variant routing, tracking script bootstrapping, cache‑aware logic.
  - `REST/` – REST controllers for admin experiment management and public tracking.
  - `Data/` – repositories for custom DB tables (experiments, tracking).
  - `Support/` – activation/deactivation.
  - `Settings.php` – central settings access.
- `templates/admin/` – PHP templates for admin pages (experiments list, results, settings, new experiment).
- `assets/js/`
  - `elementor-editor.js` – Elementor editor UI.
  - `tracking.js` – lightweight frontend tracking.
  - `admin.js` – admin UI helpers (if any).
- `assets/css/`
  - `elementor-editor.css` – editor‑side styling only.
  - `admin.css` – wp‑admin pages styling.
- `vendor/` – Composer autoloader + production dependencies.
- `docs/` – product/architecture/testing docs.
- `build.sh` – production build script.

---

## 2. Coding Conventions

- **Strict types** in all class files:
  - `declare( strict_types=1 );` immediately after `<?php` + file docblock.
- **Namespaces**:
  - Top‑level namespace: `ABTestingForElementor`.
  - Sub‑namespaces mirror directories: `Admin`, `Frontend`, `REST`, `Elementor`, `Data`, etc.
- **No `ABSPATH` guards** in namespaced class files:
  - The main plugin file handles direct access protection.
- **Security and sanitization**:
  - Use `absint`, `sanitize_text_field`, `esc_url_raw`, `wp_unslash` as appropriate.
  - Escape all output (`esc_html`, `esc_attr`, `esc_url`, `esc_js`, `wp_kses`) at the last moment.
  - REST endpoints must validate payloads, even when public (`permission_callback = __return_true`).
- **Capabilities**:
  - Admin/REST management uses `Menu::CAPABILITY` (e.g. `manage_options`).
  - Tracking endpoints explicitly ignore users with `edit_posts` so logged‑in contributors and above don’t skew stats.

---

## 3. Adding or Changing Features

### 3.1 New experiment fields

1. **Data schema**:
   - Add the column to `ExperimentRepository` (schema + accessors).
2. **REST create/update**:
   - Update `ExperimentsController` request args and payload handling.
3. **Admin UI**:
   - Add form fields in:
     - Elementor popup (`elementor-editor.js` + translations).
     - New Experiment admin page template + handler.
4. **Frontend**:
   - Extend the `goal` / config payload passed to `tracking.js`.
   - Implement new logic in `tracking.js` if needed.

### 3.2 New conversion goal

1. Define a new `goal_type` (string).
2. Update:
   - REST arg validation (enum lists).
   - Experiments config JSON structure.
   - Editor UI (goal type selector + instructions).
   - Admin forms (new experiment).
3. Implement behaviour in:
   - `FrontendVariant::enqueue_tracking_script()` (config for JS).
   - `tracking.js` (conversion trigger).
4. Update docs (`docs/PLUGIN_LOGIC.md`, readme).

---

## 4. Elementor Integration Notes

- The editor JS talks to the backend via:
  - REST routes under `/abte/v1/experiments/...`.
  - Localized config (`abteEditor`) from `Integration::enqueue_editor_scripts()`.
- State detection:
  - Uses Elementor’s internal documents registry and saver hooks to detect when a draft becomes published and when to show the “Start experiment” button without reloading the editor.

---

## 5. Build & Distribution

- Use `./build.sh` from the plugin root to generate a production zip.
- The script:
  - Copies runtime files to `build/ab-testing-for-elementor/`.
  - **Excludes** dev‑only assets (tests, docs, scaffolding `.md`, etc.).
  - Runs `composer install --no-dev --optimize-autoloader` inside the build directory.
  - Creates `build/ab-testing-for-elementor.zip`.
- The resulting zip is meant to be **uploaded directly** to a WordPress site and must work without Composer.

