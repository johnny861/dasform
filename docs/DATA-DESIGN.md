# Data design

Settles the storage questions in [ARCHITECTURE.md](ARCHITECTURE.md).

## Forms and email templates

- Custom post types `dasform_form` and `dasform_email`, not public. The content is the block tree, so revisions, drafts and export come from WordPress.
- Form settings (confirmation, notifications, retention, storage) are attributes of the root `dasform/form` block, so they are versioned with the form.
- Core lets anyone read published posts of a `show_in_rest` type, public or not. A custom REST controller requires `dasform_manage_forms`, because form content includes notification addresses.
- Pages embed a form with `dasform/form-embed`, which stores only the form ID.

## Tables

All use `$wpdb->prefix`, so each multisite site has its own set. Dates are UTC.

### `dasform_submissions`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, PK | |
| `form_id` | bigint unsigned | |
| `status` | varchar(20) | `unread`, `read`, `spam`, `trash` |
| `source_url` | text | Page the form was on, without its query string |
| `created_at` | datetime | |

Indexes: `(form_id, status, created_at)`, `(status, created_at)`.
IP address and user agent are not stored.

### `dasform_submission_meta`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, PK | |
| `submission_id` | bigint unsigned | |
| `field_name` | varchar(64) | |
| `field_label` | varchar(255) | Label when submitted |
| `field_type` | varchar(32) | Type when submitted |
| `is_personal` | tinyint(1) | Marked as personal data when submitted |
| `field_value` | longtext | JSON for types with several values |

Indexes: `(submission_id)`, `(field_type, field_value(100))` for finding a person by email.
The label and type are copies, so old submissions stay readable after the form changes.

### `dasform_email_logs`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, PK | |
| `form_id`, `submission_id` | bigint unsigned | `submission_id` is 0 when nothing was stored |
| `notification` | varchar(191) | Notification name |
| `recipient` | varchar(191) | Masked, such as `j***@example.com` |
| `status` | varchar(20) | `sent`, `failed` |
| `attempt` | smallint unsigned | |
| `error` | text | Email addresses masked |
| `created_at` | datetime | |

Indexes: `(submission_id)`, `(form_id, created_at)`, `(created_at)`.

### `dasform_feeds`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned, PK | |
| `form_id` | bigint unsigned | |
| `provider` | varchar(64) | |
| `name` | varchar(191) | |
| `is_active` | tinyint(1) | |
| `settings` | longtext | JSON: list, field map, conditions |
| `created_at`, `updated_at` | datetime | |

Index: `(form_id, is_active)`.

## Migrations

The `dasform_db_version` option is compared on `plugins_loaded`. A lower value runs `dbDelta` and grants capabilities. This also covers updates and new multisite sites, where activation hooks do not run.

## Lifecycle

- **Retention:** a daily job deletes submissions older than the form's `retentionDays`. 0, the default, keeps them. Spam goes after 30 days and email logs after 90. `wp dasform purge` runs the same code.
- **Send without storing:** notifications and feeds run during the request and values never reach the database. The cost is a slower response and no retries.
- **Deleting a form permanently** deletes its submissions, logs and feeds. Trashing it does not.
- **Uninstalling** keeps data unless the `dasform_delete_data_on_uninstall` option is on.

## Background work

Bundle Action Scheduler **3.9.3**: it requires WordPress 6.5, while 4.0.0 requires 6.8 and 4.2.0 requires 6.9. When several plugins bundle it, the newest copy runs, so only the stable `as_*` functions are used. Jobs carry IDs only, never field values. Without the bundled library, such as in a source checkout, jobs use WP-Cron.

Action Scheduler is GPLv3. DasForm stays GPL-2.0-or-later, but a download that bundles both is distributed under GPLv3.
