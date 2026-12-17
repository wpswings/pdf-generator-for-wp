# Playwright E2E

- WooCommerce order documents (WPS-8626): place a real order through the checkout, then check that
  the customer's order email carries the invoice PDF and that invoice numbers go up by one.
  Skipped when WooCommerce is not active.
- Form PDFs (WPS-8635): for each active form plugin, submit a form in the browser, then check that the
  notification email carries the generated PDF (named after the submitted name) and that the file is
  recorded with its retention date.

The suite drives a running WordPress site (WooCommerce + this plugin active) and reads email from
[Mailpit](https://mailpit.axllent.org/) (bundled with Local).

`global-setup.js` runs `wp-helper.php setup` with the site's PHP. That backs up every option it
touches, turns on the invoice feature and "Attach Invoice to Emails" (processing / on-hold order
emails), allows guest Cash on delivery checkout and creates a virtual test product.
`global-teardown.js` deletes the test orders and product and restores the options
(set `PGFW_E2E_KEEP=1` to keep them).

```bash
cd tests/e2e
npm install
PGFW_E2E_BASE_URL=http://pdf-plugin-nov.local \
PGFW_E2E_MAILPIT=http://127.0.0.1:10065 \
PGFW_E2E_PHP="php -c /path/to/site/php.ini" \
PGFW_E2E_CHANNEL=chrome \
npx playwright test
```

| Variable | Default | Purpose |
|---|---|---|
| `PGFW_E2E_BASE_URL` | `http://pdf-plugin-nov.local` | Site URL |
| `PGFW_E2E_MAILPIT` | `http://127.0.0.1:10065` | Mailpit web/API URL (Local: site > Tools > Mailpit) |
| `PGFW_E2E_PHP` | `php` | PHP CLI command that can reach the site's database |
| `PGFW_E2E_WP_LOAD` | `../../../../../wp-load.php` | Path to the site's `wp-load.php` |
| `PGFW_E2E_CHANNEL` | (Playwright browsers) | `chrome` to use the installed Chrome |
| `PGFW_E2E_PROXY` | - | HTTP proxy for the browser, if the site domain needs one |
| `PGFW_E2E_KEEP` | - | Keep test orders/options after the run |

Spec: `specs/order-email-pdf.spec.js`. It works with the block and the classic checkout.
The Mailpit inbox is cleared at the start of the run.

## Form plugins (`specs/form-email-pdf.spec.js`)

`forms-helper.php setup` (run in `beforeAll`) creates, for every **active** plugin below, a form with
Name, Email and Message fields, one notification to `pgfw-e2e-forms@example.com` with the subject
`PGFW E2E {source}`, and a page with the form's shortcode. It turns on Form PDFs for the form
(attach to notification, file name `pgfw-e2e-{{form.source}}-{{form.field.<name>}}`, keep 1 day).
`forms-helper.php teardown` (in `afterAll`, skipped with `PGFW_E2E_KEEP=1`) deletes the forms, pages
and PDFs and restores the Form PDF settings.

| Plugin | Source | Status |
|---|---|---|
| Contact Form 7 | `cf7` | runs when active |
| WPForms (Lite or Pro) | `wpforms` | runs when active |
| Fluent Forms | `fluentforms` | runs when active |
| Forminator | `forminator` | runs when active |
| Gravity Forms (licensed) | `gravityforms` | runs when active (fixture via `GFAPI`) |
| Elementor Pro Forms (licensed) | `elementor` | not in E2E: forms live in Elementor page data; covered by unit tests |

Inactive plugins are reported as skipped. Contact Form 7 attaches files only from inside
`wp-content` (or `ABSPATH . UPLOADS`), so the uploads folder must be there, which is the WordPress default.

