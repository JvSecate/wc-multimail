# MultiMail

Controls the sender of every email WordPress sends, with per-email overrides for WooCommerce transactional emails, and an optional SMTP transport configured from environment variables or Docker secrets.

---

## Features

- **Global sender**: one From name and From address for all `wp_mail()` messages.
- **Per-email overrides**: a different sender for each WooCommerce email (new order, password reset, and so on). Empty fields inherit the global sender.
- **SMTP transport**: send through any SMTP server (Resend by default) or a local mail catcher such as Mailpit. When no transport is configured the plugin leaves WordPress on its default mailer.
- **Secrets support**: any setting can be read from `NAME_FILE` or `/run/secrets/name` instead of a plain environment variable.

Settings live in **Settings > MultiMail**.

---

## Configuration

Values saved in the settings page win over the environment. Each variable can also be given as `NAME_FILE` (path to a file) or as a Docker secret at `/run/secrets/<lowercase name>`.

| Variable | Default | Purpose |
|---|---|---|
| `MAIL_TRANSPORT` | *(unset)* | `smtp` or `resend` for SMTP, `mailpit` or `mailcatcher` for a local catcher. Unset keeps the WordPress default. |
| `MAIL_FROM_NAME` | site title | Default sender name. |
| `MAIL_FROM_ADDRESS` | WordPress default | Default sender address. |
| `SMTP_HOST` | `smtp.resend.com` | SMTP server. |
| `SMTP_PORT` | `587` | SMTP port. |
| `SMTP_SECURE` | `tls` | `tls`, `ssl` or `none`. |
| `SMTP_USERNAME` | `resend` | SMTP user. |
| `SMTP_PASSWORD` | *(empty)* | SMTP password or API key. Authentication is skipped when empty. |
| `MAILPIT_HOST` / `MAILCATCHER_HOST` | `mailpit` | Catcher host. |
| `MAILPIT_PORT` / `MAILCATCHER_PORT` | `1025` | Catcher port. |

---

## Requirements

| Requirement | Minimum |
|---|---|
| WordPress | 6.0 |
| PHP | 8.0 |
| WooCommerce | 7.0 (optional, for per-email overrides) |
