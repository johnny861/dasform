# DasForm architecture

Status: blueprint, seeded 2026-12-31. Items marked **Open** are undecided.

## Platform

- WordPress 6.7 or later, including 7.x. PHP 8.2 or later. GPL-2.0-or-later.
- APIs newer than 6.7, such as the Abilities API, are optional: check that they exist and carry on without them.
- WPCS and PHPStan level 8 must pass. Every PHP file declares strict types.

## Packages

| Package | Role | Namespace |
|---|---|---|
| `packages/dasform` | Main plugin | `DasForm\` |
| `packages/dasform-mailchimp` | Companion plugin | `DasFormMailchimp\` |
| `packages/dasform-hubspot` | Companion plugin | `DasFormHubSpot\` |

- Composer at the repository root is for development tools only. Each plugin has a small PSR-4 autoloader in its main file, so it runs without a `vendor/` directory. The one library, Action Scheduler, is installed by `packages/dasform/composer.json` and included in releases; without it, DasForm uses WP-Cron. `npm run setup` installs everything.
- WordPress can load `dasform-*` before `dasform`. DasForm therefore fires `dasform_loaded` on `plugins_loaded`, and companions start from that action.
- Companions declare `Requires Plugins: dasform` and use only the public SDK.

## Form and email builders

- Both builders are the native block editor. There is no separate builder app.
- Forms: a `dasform/form` container using InnerBlocks, one block per field type, and a DasForm block category. New forms start with name, email and message fields.
- Email templates: a restricted set of layout blocks rendered to email-safe HTML with inlined CSS. Merge tags are the source of dynamic values; block bindings expose them in the editor.
- The server reads the saved block tree as the only form schema. It never trusts field names, types or rules sent by the browser.
- Forms and templates are custom post types. Pages embed a form by ID. See [BLOCK-SPECS.md](BLOCK-SPECS.md).

## Frontend

- Fields are server-rendered HTML. `@wordpress/interactivity` adds multi-step navigation, conditional logic, calculations and live validation.
- No jQuery or React on the frontend.
- A plain POST must work with JavaScript disabled, through the same validation and submission code as REST.
- Conditional logic and calculations are evaluated again on the server. The browser result is only a preview.

## Storage

Custom tables, created with `dbDelta` and tracked by a schema version option. Names take the site's `$wpdb->prefix`.

| Table | Holds |
|---|---|
| `dasform_submissions` | One row per submission: form, status, timestamps |
| `dasform_submission_meta` | One row per submitted field value |
| `dasform_email_logs` | Delivery attempts and results |
| `dasform_feeds` | Integration feed settings per form |

Columns, indexes and lifecycle are in [DATA-DESIGN.md](DATA-DESIGN.md). The design target is a site with 50,000 entries.

## REST API

Namespace `dasform/v1`. Every route has a `permission_callback` and an argument schema.

- Admin routes check a `dasform_*` capability and the REST nonce.
- The submission route is public. A nonce does not authenticate anonymous visitors, and page caching can serve a stale one, so this route relies on server-side validation, spam checks, rate limits and request size limits.

## Background work

- Notifications and feeds run through Action Scheduler, so a slow provider does not delay the visitor. A failed email is tried again after 5 minutes and after an hour. Forms that do not store submissions send during the request, once, because a job would have nothing to load.
- Only the CSS selectors `tag`, `.class` and `tag.class` are inlined in emails. Other rules go in a `<style>` element.
- Some sites, including Bedrock ones, disable WP-Cron. Scheduled jobs also need a WP-CLI command.
- Action Scheduler 3.9.3 is bundled. See [DATA-DESIGN.md](DATA-DESIGN.md#background-work).

## Security and privacy

- Admin actions need a nonce and a capability check. Input is sanitized and validated on arrival, output is escaped where it is printed, and SQL uses `$wpdb->prepare()`.
- Retention is set per form, with an option to send notifications and feeds and then discard the submission.
- Fields can be marked as personal data, which leaves them out of logs and out of `{all_fields}` and exports by default.
- DasForm supports WordPress's personal data exporter and eraser.
- API credentials are never returned by REST or written to logs. Constants or environment variables can supply them instead of the database.
- **Open:** encryption at rest for marked fields and stored credentials, with a key held outside the database.

## Add-on SDK

See [HOOKS-AND-SDK.md](HOOKS-AND-SDK.md).
