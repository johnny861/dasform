# DasForm tasks

One task per build-loop run, in order. Check a task off only after its verification passes.

## Phase 1: Research and specs

- [x] 1.1 Competitor audit: fill in `docs/COMPETITOR-MATRIX.md` for Gravity Forms, Fluent Forms and WPForms, with sources
- [x] 1.2 Data design: table columns, indexes, migrations, multisite, form storage, retention, and the Action Scheduler version
- [x] 1.3 Add-on SDK contract: provider interface, registry, settings schema, field mapping, hooks, versioning
- [x] 1.4 Block specs: `block.json` attributes for the form container and MVP fields, plus the validation and conditional logic rule format

## Phase 2: Core plugin foundation

- [x] 2.1 Service bootstrap, activation and uninstall, with an integration test setup on `wp-env`
- [x] 2.2 `dbDelta` migrations for the four tables
- [x] 2.3 `dasform_*` capabilities and nonce helpers
- [x] 2.4 Form and email template storage
- [x] 2.5 Submission repository, retention and send-without-storing
- [x] 2.6 `dasform/v1` admin endpoints for submissions
- [x] 2.7 `dasform/v1` public submission endpoint: validation, rate limits and size limits
- [x] 2.8 Submissions admin: list, detail, search, CSV export and bulk delete
- [x] 2.9 WordPress personal data exporter and eraser

## Phase 3: Block form builder and Interactivity API

- [x] 3.1 `dasform/form` container block and block category
- [x] 3.2 Basic fields: text, email, phone, textarea, hidden
- [x] 3.3 Choice fields: select, checkbox, radio
- [x] 3.4 Composite fields: date, time, address
- [x] 3.5 Submission through the Interactivity API, with live validation and a plain POST fallback
- [x] 3.6 Confirmations: message, redirect or page
- [x] 3.7 Conditional logic engine, in the browser and on the server
- [x] 3.8 Multi-step navigation
- [x] 3.9 Calculations
- [x] 3.10 Spam protection: honeypot, time trap and a hook for CAPTCHA providers
- [x] 3.11 Validation rules: email and phone presets, and a custom regular expression

## Phase 4: Email template block builder

- [x] 4.1 Email layout blocks and template editor
- [x] 4.2 Merge tags and block bindings
- [x] 4.3 Email HTML renderer and CSS inliner
- [x] 4.4 Notification settings per form
- [x] 4.5 `wp_mail` dispatcher, queueing and delivery logs

## Phase 5: Companion add-on SDK and reference plugins

- [ ] 5.1 Provider registry and `IntegrationProviderInterface`
- [ ] 5.2 Feed storage, processing and retries
- [ ] 5.3 Provider settings and feed mapping UI
- [ ] 5.4 `dasform-mailchimp`
- [ ] 5.5 `dasform-hubspot`

## Unscheduled

Ideas that are not part of the phases above.

- Gravity Forms importer: form JSON to blocks, and entries through WP-CLI in batches
- Encryption at rest for fields marked as personal data
- File uploads stored outside the web root
- Continuous integration
- Distribution through wp.org, Composer or both
