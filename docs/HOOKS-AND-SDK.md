# Hooks and add-on SDK

The SDK contract below is settled but not built: it arrives in Phase 5. Hooks are listed under "Available" as they are added.

## Available

### `dasform_loaded` (action, since 0.1.0)

Fires on `plugins_loaded` once DasForm is available. Passes the DasForm version as a string.

```php
add_action( 'dasform_loaded', array( Plugin::class, 'boot' ) );
```

### Other actions

| Action | Arguments | When |
|---|---|---|
| `dasform_before_submit` | `Form $form` | While a form is printed, before the submit button |
| `dasform_submission_created` | `Submission $submission, Form $form` | After a submission is accepted. The ID is 0 when the form does not store submissions. Not fired for spam |
| `dasform_submission_detail` | `Submission $submission` | Below a submission in the admin |

### Filters

| Filter | Value |
|---|---|
| `dasform_field_types` | Registered field types |
| `dasform_field_input` | HTML of a field's input |
| `dasform_validate_submission` | Validation errors |
| `dasform_spam_check` | Whether a submission is spam |
| `dasform_minimum_seconds` | Seconds a visitor needs at least |
| `dasform_rate_limit` | Submissions allowed per form and address |
| `dasform_client_ip` | Visitor's address. Set this behind a proxy |
| `dasform_email_css` | CSS of emails, before it is inlined |

`src/` documents the arguments of each filter where it is applied.

## SDK contract (Phase 5)

Namespace `DasForm\SDK`. A companion uses nothing outside it, apart from hooks.

```php
interface IntegrationProviderInterface {
	public function id(): string;
	public function label(): string;
	/** @return list<SettingField> Account settings, such as an API key. */
	public function settings_schema(): array;
	/** @param array<string, string> $settings */
	public function test_connection( array $settings ): true|\WP_Error;
	/** @param array<string, string> $settings
	 *  @return list<RemoteObject> Lists or objects a feed can target. */
	public function remote_objects( array $settings ): array;
	/** @param array<string, string> $settings
	 *  @return list<RemoteField> Fields that can be mapped. */
	public function remote_fields( array $settings, string $object_id ): array;
	public function process( FeedJob $job ): FeedResult;
}
```

- `SettingField`: `key`, `label`, `type` (`text`, `secret`, `select`, `oauth`), `required`, `help`. A `secret` is never returned by REST. A constant such as `DASFORM_MAILCHIMP_API_KEY` overrides the stored value.
- `RemoteObject`: `id`, `label`. `RemoteField`: `id`, `label`, `type`, `required`.
- `FeedJob`: `settings`, `object_id`, `values` (remote field ID to value), `idempotency_key`.
- `FeedResult`: `success()`, `retry( $message )` or `fail( $message )`. DasForm retries only `retry`.

DasForm owns the settings screens, field mapping, conditions, queueing, retries and logs. A provider only talks to its remote API.

### Registration and versioning

```php
add_action( 'dasform_register_providers', function ( ProviderRegistry $registry ): void {
	$registry->register( new MailchimpProvider() );
} );
```

`ProviderRegistry::SDK_VERSION` is an integer, raised only for breaking changes. `register()` rejects a duplicate ID. A companion that needs a newer SDK shows an admin notice and does not register.

### Submissions that are not stored

Feeds run once, during the request, and are not retried. Providers do not need to handle this case themselves.

### OAuth

No client secret ships in a plugin. A provider asks the site owner for a private app token or their own OAuth app's credentials. Mailchimp and HubSpot start with an API key and a private app token.
