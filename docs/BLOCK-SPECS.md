# Block specs

All blocks are dynamic: PHP renders them, and the saved markup holds only attributes and inner blocks.

## Form blocks

| Block | Parent | Main attributes |
|---|---|---|
| `dasform/form` | root of a `dasform_form` post | `submitLabel`, `confirmation`, `notifications`, `storeSubmissions`, `retentionDays` |
| `dasform/step` | `dasform/form` | `title`, `conditions` |
| `dasform/form-embed` | any | `formId` |
| `dasform/field-*` | inside `dasform/form` | shared attributes below |

Field types: `text`, `email`, `phone`, `number`, `textarea`, `hidden`, `select`, `checkbox`, `radio`, `date`, `time`, `address`, `calculation`.

### Shared field attributes

| Attribute | Type | Notes |
|---|---|---|
| `name` | string | Key, `[a-z][a-z0-9_]*`, 64 characters at most. The server renames duplicates by adding `_2`, `_3` |
| `label`, `help`, `placeholder`, `defaultValue` | string | |
| `required`, `isPersonal` | boolean | |
| `prefillParam` | string | Query parameter that sets the starting value |
| `conditions` | object | See below |

Extra attributes: `options` (choices), `min`, `max`, `step` (number), `minLength`, `maxLength` (text), `min`, `max` (date), `formula`, `decimals` (calculation).

`validation` (text, email, phone): `{ "type": "custom", "pattern": "[A-Z]{2}\\d{4}", "message": "" }`. See [Validation](#validation).

A hidden field without `prefillParam` always takes its value from the form, whatever the browser sends.

## Conditions

```json
{ "action": "show", "match": "all", "rules": [ { "field": "topic", "operator": "is", "value": "sales" } ] }
```

- `action`: `show`, `hide`. `match`: `all`, `any`.
- Operators: `is`, `is_not`, `contains`, `not_contains`, `starts_with`, `ends_with`, `gt`, `gte`, `lt`, `lte`, `empty`, `not_empty`.
- Text comparison ignores case. Number operators are false unless both sides are numbers.
- With several values, `is` and `contains` need one match; `is_not` and `not_contains` need none.
- A hidden field counts as empty. A rule for a field that does not exist is ignored.
- Visibility and calculations are repeated until nothing changes, up to a limit, so circular rules cannot hang.

## Formulas

Numbers, `{field}` references, `+ - * /`, parentheses, and `min`, `max`, `round`, `abs`. Parsed, never evaluated as code.
Empty or non-numeric values count as 0, and multiple choices are added up. Division by zero or a syntax error gives an empty result.

PHP and JavaScript implementations run against the same fixtures in `packages/dasform/tests/fixtures/`.

## Validation

A field's own check runs first, then its `validation` rule. Empty answers skip both; `required` covers those.

- `type`: `email`, `phone`, `phone_us`, `phone_international`, or `custom`, which uses `pattern`. The preset patterns are in `ValidationRule::PRESETS`.
- Patterns use JavaScript syntax without flags, and the whole answer has to match. `\d` and `\w` match ASCII only.
- The browser and the server run the same pattern. A broken pattern is ignored, so a typing error does not close the form; the editor warns about it.
- An empty `message` gives the standard message.

`POST /dasform/v1/forms/<id>/submissions` returns 422 with `data.errors`, an object of field name to message. Values are posted as `dasform[<name>]`, the same shape as the plain HTML form.

## Email blocks

| Block | Notes |
|---|---|
| `dasform/email` | Root of a `dasform_email` post: width and colours |
| `dasform/email-section` | Background and padding |
| `dasform/email-columns`, `dasform/email-column` | Table cells that stack on small screens |
| `dasform/email-button` | Table-based button; the URL accepts merge tags |
| `dasform/email-divider`, `dasform/email-spacer` | |
| `dasform/email-all-fields` | Table of submitted values |

Core paragraph, heading, list and image blocks are also allowed.
