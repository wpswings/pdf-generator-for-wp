# PHPUnit tests

Uses the WordPress core test suite (`wp-phpunit/wp-phpunit`). The test DB is **emptied on every run**.

```bash
cd tests
composer install
mysql -u root -proot -e "CREATE DATABASE IF NOT EXISTS pgfw_tests"
# WP_CORE_DIR defaults to the WordPress install this plugin lives in.
WP_TESTS_DB_NAME=pgfw_tests vendor/bin/phpunit -c ../phpunit.xml.dist
```

Form adapter and custom field smart tag tests load real plugins when given (others are skipped). Supported: Contact Form 7, WPForms Lite, Fluent Forms, Forminator, ACF and Meta Box:

```bash
PGFW_TESTS_FORM_PLUGINS=/path/contact-form-7/wp-contact-form-7.php:/path/wpforms-lite/wpforms.php vendor/bin/phpunit -c ../phpunit.xml.dist
```

Env overrides: `PGFW_TESTS_FORM_PLUGINS`, `PGFW_TESTS_WC_FILE`, `WP_CORE_DIR`, `WP_TESTS_DB_NAME`, `WP_TESTS_DB_USER`, `WP_TESTS_DB_PASSWORD`, `WP_TESTS_DB_HOST`, `WP_TESTS_DIR`.

Suites
- `tests/unit/test-smart-tags.php`: Smart Tag parser (tokenizer, resolvers, modifiers, escaping, filters).
- `tests/unit/test-engine-switch.php`: render engine registry, setting/option/filter switch, fallbacks, Dompdf output.
- `tests/unit/test-field-smart-tags.php`: ACF, Meta Box and JetEngine smart tags (`{{acf.*}}`, `{{metabox.*}}`, `{{jetengine.*}}`).

## Testing AI features

`tests/class-pgfw-ai-mock.php` (loaded by the bootstrap) answers the real HTTP calls of `PGFW_AI_Client` in each provider's format (OpenAI, Anthropic, Gemini, OpenAI-compatible). No network or key is needed, and the request building and response parsing are tested too.

```php
$ai = PGFW_AI_Mock::start( 'anthropic', array( 'monthly_cap' => 0 ) ); // settings + key + mock
$ai->reply( 'Next answer' );                       // queue (string, array = JSON, callable, WP_Error)
$ai->when( 'Title:', array( 'summary' => 'x' ) );  // answer when the prompt contains a text
$ai->otherwise( 'Default' );
$ai->fail( 429, 'Slow down' );                     // HTTP error
$ai->last()['prompt'];                             // system, prompt, max_tokens, body, url per call
$ai->stop();                                       // in tear_down
```

`tests/unit/test-ai-suite.php` covers the shared layer: every provider through the mock, errors, cache hit/miss, the monthly token cap, and prompt overrides (filter and theme file).
