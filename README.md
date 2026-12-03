# MultiMail

Lists every email the site can send and lets you rewrite each one as HTML. Also controls the sender of every email and can send through SMTP configured from environment variables or Docker secrets.

---

## Features

- **Email list**: WooCommerce emails, WordPress core emails (password reset, new user, password and email change notices, comment and review notices), Two Factor emails and Neat 2FA Handler emails, each with a status (Original, Custom HTML, Not sent).
- **HTML editor per email**: custom subject, optional heading, HTML body with placeholders, preview with sample data and a test send to your own address. With no subject and body saved, the email stays exactly as its plugin builds it.
- **Layouts**: wrap your HTML in the WooCommerce email header and footer (styles inlined for mail clients), or send only your HTML.
- **Turn emails off**: stop sending an email. Emails users need to sign in or recover access cannot be turned off.
- **Global and per-email sender**: one From name and address for everything, with per-email overrides.
- **Other emails detected**: subjects of emails the plugin does not manage yet, so you can find what else the site sends.
- **Send log**: every email the site asks WordPress to send, with time, recipient, subject, status (sent, failed, not sent, or attempted with no result), error and mail server reply. Filter by status or text, set how long to keep entries, clear it. Bodies are never stored and digit runs in subjects are masked. Use it to tell whether an email was never attempted or was attempted and lost on the way.
- **SMTP transport**: send through any SMTP server (Resend by default) or a local mail catcher such as Mailpit. When no transport is configured the plugin leaves WordPress on its default mailer.
- **Secrets support**: any setting can be read from `NAME_FILE` or `/run/secrets/name` instead of a plain environment variable.

Settings live in **Settings > MultiMail**.

---

## Placeholders

Write `{name}` in the subject, heading or body. Values are escaped, except blocks that are already HTML. Each email lists its own placeholders on its screen. Common ones:

| Placeholder | Meaning |
|---|---|
| `{site_name}`, `{site_url}` | Site title and address. |
| `{user_login}`, `{user_email}`, `{display_name}` | The user the email is about. |
| `{order_number}`, `{order_total}`, `{billing_first_name}`, ... | WooCommerce order emails. |
| `{order_details}` | The order table. It fires the same WooCommerce hooks as the stock templates, so payment plugins keep adding their instructions (PIX, boleto). |
| `{order_meta}`, `{customer_details}`, `{additional_content}` | Other stock WooCommerce blocks. |
| `{reset_url}`, `{set_password_url}`, `{code}` | Links and codes for account emails. |

---

## Supported emails

| Group | Emails | How it is reached |
|---|---|---|
| WooCommerce | Every email WooCommerce (and plugins that register WooCommerce emails) provides. | `woocommerce_mail_callback_params` |
| WordPress | Password reset, new user (user and admin), password changed, email changed, password changed (admin), comment notice, comment moderation. | Core email filters |
| Two Factor | Login confirmation code, compromised password (user and admin). | `two_factor_token_email_*` filters, subject match |
| Neat 2FA Handler | Registration and checkout verification codes. | `neat_2fa_handler_email` filter |

Other plugins can add emails with the `wc_multimail_email_definitions` filter and process them with `wc_multimail_process()`.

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
| WooCommerce | 7.0 (optional, for WooCommerce emails and the WooCommerce layout) |
