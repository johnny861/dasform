# DasForm

A free, open source form and email template builder for WordPress. You build both in the block editor.

> [!WARNING]
> DasForm is in active development. There is no release yet, and features and stored data may change without an upgrade path. Do not use it on a live site.

## Goals

- **Native:** forms and emails are made of blocks, in the editor you already know.
- **Private by default:** mark fields as personal data, delete old submissions automatically, or send emails without storing anything.
- **Light:** no jQuery or React on your pages. Forms also work without JavaScript.
- **Extensible:** integrations are separate plugins built on a public API.
- **Free:** no paid tier and no upgrade notices.

## What works today

- 13 field types, multi-step forms, conditional logic and calculations
- Validation rules with email and phone presets, or your own regular expression
- Spam protection and rate limits, without a third-party service
- Submissions with search, CSV export, automatic deletion and the WordPress privacy tools
- Email templates with merge tags, several emails per form, retries and a delivery log

## What is next

The add-on API, then Mailchimp and HubSpot integrations. Both plugins are in this repository but do nothing yet. See [Tasks.md](Tasks.md) for the full list.

## Try it

You need Docker, Node.js, Composer, and PHP 8.2 or later.

```bash
npm run setup
npm run env:start
```

Open http://localhost:8888/wp-admin and log in with `admin` and `password`. This site has no mail server, so emails show as failed in the log.

DasForm supports WordPress 6.7 and later.

## Development

| Command | Purpose |
|---|---|
| `npm start` | Rebuild scripts when they change |
| `composer test && npm test` | Unit tests |
| `composer phpcs && composer phpstan && npm run lint:js` | Code checks |
| `npm run test:env:start` | Start the test sites for the next two commands |
| `npm run test:integration` | Tests inside WordPress |
| `npm run test:e2e` | Browser tests |

| Path | Contents |
|---|---|
| `packages/dasform` | Main plugin |
| `packages/dasform-mailchimp`, `packages/dasform-hubspot` | Integrations |
| `docs` | [Architecture](docs/ARCHITECTURE.md), [blocks](docs/BLOCK-SPECS.md), [data](docs/DATA-DESIGN.md) and [hooks](docs/HOOKS-AND-SDK.md) |

## License

GPL-2.0-or-later
