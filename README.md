# Level Up

An AI mentor on WhatsApp that takes young South Africans from "no experience" to their first income. See `CLAUDE.md` for the product brief, scope and conventions.

## Local setup

Requires PHP 8.3+, Composer, MySQL and Redis (SQLite works for quick local runs).

```bash
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
```

Run the app and a queue worker:

```bash
php artisan serve
php artisan queue:work --tries=1
```

With `WHATSAPP_DRIVER=fake`, outgoing WhatsApp messages are written to `storage/logs/laravel.log` instead of being sent. Set `ANTHROPIC_API_KEY` for real mentor replies.

## Tests

```bash
php artisan test
```

## WhatsApp (Meta Cloud API)

1. Set `WHATSAPP_DRIVER=meta` and fill in the `WHATSAPP_META_*` values in `.env`.
2. In the Meta app's WhatsApp settings, set the webhook URL to `https://<your-domain>/webhooks/whatsapp`, use `WHATSAPP_META_VERIFY_TOKEN` as the verify token, and subscribe to the `messages` field.
3. Message templates for reminders must be approved by Meta before they can be sent outside the 24-hour window.
