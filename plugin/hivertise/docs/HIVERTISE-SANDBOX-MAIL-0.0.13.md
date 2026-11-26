# Hivertise 0.0.13 sandbox mail

Install the Hivertise plugin on the private test WordPress site. In cPanel File
Manager, add these settings to that site's wp-config.php before WordPress loads.
If the test site already defines its environment or sandbox setting, use the
existing definition. Replace the example email address with the inbox you want
to receive the messages.

```php
define('WP_ENVIRONMENT_TYPE', 'staging');
define('HIVERTISE_METRICS_SANDBOX', true);
define('HIVERTISE_SANDBOX_EMAIL', 'your-test-inbox@example.com');
```

Open **Hivertise → Metrics Sandbox** to see whether mail is blocked or routed to
the configured address. Standard WordPress mail is redirected there, the
original To, CC, BCC and Reply-To are removed, and subjects start with
`[Hivertise Sandbox]`. An empty or invalid address blocks standard WordPress
mail. This behavior applies only to an explicitly enabled sandbox in the
staging, local or development environment. Production mail settings are
unchanged.

The sandbox still needs a working mail transport to deliver to your test
inbox. Integrations that send directly to an external email service outside
WordPress mail need their own test mode or must be disabled on the sandbox.
In a fresh sandbox, configure the override before testing workflows that
generate notifications.

The 0.6.8 USB writer uses the same export format. Continue generating numbered
TV folders with **Export for USB**, and use the existing writer on the Pi.
