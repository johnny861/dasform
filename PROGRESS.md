# DasForm progress

Newest entry first.

## 2027-01-01: 3.11 Validation rules

**Outcome:** done. Requested after the first round of manual testing.

**Decisions**

- Text, email and phone fields can have one rule: a preset, or a custom regular expression with a sample box in the editor. Textareas and other fields have none yet.
- Patterns are defined in PHP and sent to the browser, so both sides run the same one. They use JavaScript syntax, and the whole answer has to match.
- A broken pattern is ignored instead of refusing every answer. The editor warns about it. A pattern that takes too many steps on the server refuses the answer.
- Automatic updates are off on the test sites. The 6.7 site had updated itself, which broke its logins.
- Run the integration and browser tests one after the other: on one site at the same time, they can overwrite each other's `cron` option.

**Files:** `packages/dasform/src/Fields/ValidationRule.php`, `src/Forms/Form.php`, `src/Submissions/SubmissionHandler.php`, `blocks/logic/rule.mjs`, `blocks/editor/{validation,field}.js`, `blocks/view.js`, `blocks/field-{text,email,phone}/block.json`, `assets/editor.css`, tests, `README.md`, `docs/`, `.wp-env.{test,min}.json`

**Verification:** pass on WordPress 7.2 and 6.7: build, all linters, PHPStan, JavaScript logic tests, 76 unit, 62 integration and 10 browser tests. One browser test timed out on the first page load after the 6.7 site was reset, and passed when repeated.

**Next:** 5.1 Provider registry and `IntegrationProviderInterface`

## 2026-12-31: 4.1 to 4.5 Email template block builder

**Outcome:** done. Phase 4 is complete. The five slices were built and verified together, because a notification needs all of them.

**Decisions**

- Emails are queued with Action Scheduler 3.9.3, with WP-Cron as the fallback. Jobs hold IDs only. A failed email is tried three times: at once, after 5 minutes and after an hour.
- Forms that do not store submissions send during the request, once.
- Recipients are split before merge tags are replaced, so an answer cannot add recipients. Each text is scanned once, so a tag typed by a visitor is not replaced.
- `{all_fields}` leaves out personal data unless the notification includes it. The log masks addresses.
- The CSS inliner is our own and handles `tag`, `.class` and `tag.class`. Only paragraph, heading, list and image core blocks are allowed in emails.
- A form falls back to its own message when its template is not published.
- Test emails go only to the signed-in user.

**Files:** `packages/dasform/src/Email/`, `src/Queue.php`, `src/Rest/EmailController.php`, `src/Admin/EmailLog{Page,Table}.php`, `src/{Plugin,PostTypes,Blocks}.php`, `dasform.php`, `packages/dasform/composer.{json,lock}`, `blocks/email*/`, `blocks/editor/{email,notifications,conditions,form}.js`, `blocks/editor.js`, `assets/editor.css`, tests, `package.json`, `composer.json`, `phpstan.neon.dist`, `docs/`

**Verification:** pass three times in a row on WordPress 7.2 and 6.7: build, all linters, PHPStan, JavaScript logic tests, 73 unit, 57 integration and 9 browser tests. A browser test sets up an email, submits the form, and finds the attempt in the log after the plugin's own background trigger ran it.

**Not verified:** delivery through a real mail server, how emails look in Outlook, Gmail and other clients, the WP-Cron fallback without Action Scheduler, `uninstall.php`, and multisite.

**Next:** 5.1 Provider registry and `IntegrationProviderInterface`

## 2026-12-31: 3.1 to 3.10 Block form builder and Interactivity API

**Outcome:** done. The slices share one renderer and one frontend script, so they were verified together.

**Decisions**

- PHP and JavaScript logic engines run the same fixtures. Formulas are parsed, never evaluated as code.
- Without JavaScript every conditional field and step is shown, and the server applies the conditions. Fields that conditions can hide do not use the HTML `required` attribute.
- The time trap asks visitors to try again. Only the honeypot, or a CAPTCHA provider, files a submission as spam.
- A field's name follows its label until the form is published, then stays fixed.
- Playwright tests were added now, because these features need a real browser.

**Bugs found by the tests and fixed**

- Spam tokens such as `1767000000.5e12…` were read as numbers with an exponent, which refused some valid submissions at random.
- On WordPress 6.7, assigning to inherited context from two levels down changes a copy. Form state is now one object that is changed in place.
- `withSyncEvent` does not exist on 6.7, so it must not become a named import.

**Files:** `packages/dasform/blocks/`, `packages/dasform/assets/`, `packages/dasform/src/{Logic,Frontend}/`, `src/Blocks.php`, `src/Forms/Confirmation.php`, `src/Submissions/SpamGuard.php`, `webpack.config.js`, `eslint.config.js`, tests

**Verification:** pass on WordPress 7.2 and 6.7: all linters, PHPStan, 73 unit, 45 integration and 7 browser tests, and the JavaScript logic tests.

**Next:** 4.1 Email layout blocks

## 2026-12-31: 2.1 to 2.9 Core plugin foundation

**Outcome:** done. Verified together through the public and admin interfaces.

**Decisions**

- Integration tests run in two disposable `wp-env` sites, on the latest WordPress and on 6.7. Each test runs in a database transaction that is rolled back.
- Rate limiting stores a keyed hash of the IP address for ten minutes. The address itself is never stored. Sites behind a proxy may need the `dasform_client_ip` filter.
- Form content needs `dasform_manage_forms` to read over REST, because it holds notification addresses.
- CSV export leaves out personal data unless asked, and stops spreadsheet formulas.

**Files:** `packages/dasform/src/{Admin,Cli,Database,Fields,Forms,Privacy,Rest,Submissions}/`, `src/{Capabilities,Plugin,PostTypes}.php`, `uninstall.php`, `.wp-env.test.json`, `.wp-env.min.json`, `phpunit.integration.xml.dist`, tests

**Verification:** pass on WordPress 7.2 and 6.7: linters, PHPStan, integration tests, and a browser test of the submissions screen. `uninstall.php` has not been run.

**Next:** 3.1 Form container block

## 2026-12-31: 1.1 to 1.4 Research and specs

**Outcome:** done. Documents only, so no code checks apply; the cited vendor pages were read on this date.

**Decisions**

- 1.1: free multi-step forms, calculations and retention, block-native editing and no-JavaScript support are the gaps to target. Fluent Forms is the closest free competitor.
- 1.2: forms and templates are custom post types; settings live on the root block. Submissions copy each field's label and type. Action Scheduler 3.9.3 supports WordPress 6.5+, so the 6.7 minimum stays.
- 1.2: "send without storing" works during the request, with no retries, so values never reach the database.
- 1.3: provider interface, versioning and no-OAuth-secret rule are fixed for Phase 5.
- 1.4: PHP and JavaScript logic share test fixtures.

**Files:** `docs/COMPETITOR-MATRIX.md`, `docs/DATA-DESIGN.md`, `docs/BLOCK-SPECS.md`, `docs/HOOKS-AND-SDK.md`, `docs/ARCHITECTURE.md`

**Next:** 2.1 Service bootstrap

## 2026-12-31: Bootstrap

**Outcome:** done. Monorepo, tooling, three plugin skeletons, blueprint docs and the task list.

**Decisions**

- Composer is for development tools only. Each plugin has a small PSR-4 autoloader in its main file, so it needs no `vendor/` directory.
- `dasform_loaded` fires on `plugins_loaded`, because WordPress loads `dasform-hubspot` and `dasform-mailchimp` before `dasform`.
- WPCS file naming is switched off because it conflicts with PSR-4.
- PHPUnit stays on 11.5, the newest major version that supports PHP 8.2.
- Privacy defaults from the kickoff notes are in the architecture and Phase 2. The Gravity Forms importer is listed as unscheduled.
- The competitor matrix holds no claims yet. Task 1.1 researches them.

**For task 1.2:** Action Scheduler 4.2.0 requires WordPress 6.9, but DasForm's minimum is 6.7. Bundle an older version or raise the minimum.

**Files**

- Root: `package.json`, `package-lock.json`, `composer.json`, `composer.lock`, `.wp-env.json`, `.gitignore`, `phpcs.xml.dist`, `phpstan.neon.dist`, `phpunit.xml.dist`, `Tasks.md`, `PROGRESS.md`
- Docs: `docs/ARCHITECTURE.md`, `docs/COMPETITOR-MATRIX.md`, `docs/HOOKS-AND-SDK.md`
- Plugins: `packages/dasform/`, `packages/dasform-mailchimp/`, `packages/dasform-hubspot/`

**Verification**

- Pass: `composer validate --strict`, `composer lint`, `composer phpcs`, `composer phpstan` (level 8), `composer test` (3 tests)
- Pass, but with no source files to check yet: `npm run build`, `npm run lint:js`, `npm run lint:css`
- Pass: all three plugins active in `wp-env` on WordPress 7.2 and PHP 8.2, `dasform_loaded` fired once, companion dependencies recognised, debug log empty
- Not tested: WordPress 6.7, the declared minimum

**Next:** 1.1 Competitor audit
