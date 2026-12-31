[![Minimum PHP Version](https://img.shields.io/badge/php-%3E%3D%207.1-8892BF.svg)](https://php.net/)
[![Minimum PrestaShop Compatibility](https://img.shields.io/badge/prestashop-%3E%3D%201.7-8892BF.svg)](https://doc.prestashop.com/pages/viewpage.action?pageId=54264853)
[![GitHub release](https://img.shields.io/github/v/release/prestaalba/ps_webhooks)](https://github.com/prestaalba/ps_webhooks/releases)

# PrestaShop Webhooks

Trigger real-time notifications on PrestaShop events attaching object data in JSON format to the request.

## Install

[Download a zip release](https://github.com/prestaalba/ps_webhooks/releases) and install it like any other module (**Module Manager > Upload a module**).

**Upgrading:** upload the new zip over the installed module (do not uninstall it, you would lose your webhooks), then open **Advanced Parameters > Webhooks** once. The database is updated automatically (new columns, log table, tabs) and your webhooks and settings are kept.

**Languages:** English, French and Spanish.

## Use

Go to the module configuration page in your PrestaShop back office. Create as many webhooks as needed by selecting the PrestaShop action and entity you want to monitor, and defining the target URL. Whenever the event is triggered, the related data will be sent in real time via a POST request, using the following JSON format example:

```json
{
  "action": "update",
  "entity": "Customer",
  "data": {
    "id": 42,
    "id_gender": 1,
    "id_default_group": 3,
    "id_lang": null,
    "company": "Rolige",
    "firstname": "Wilson",
    "lastname": "Alba",
    "email": "wilson@example.com",
    "passwd": "$2y$10$abc123...",
    "birthday": "1990-05-20",
    "newsletter": true,
    "optin": false,
    "active": true,
    "is_guest": false,
    "deleted": false,
    "date_add": "2023-01-15 10:00:00",
    "date_upd": "2025-08-20 05:50:00"
  }
}
```

Every request also carries a `source` block telling where the event comes from:

```json
"source": {
  "shop_url": "https://shop.example.com",
  "host": "shop.example.com",
  "request_url": "https://shop.example.com/admin/index.php?controller=AdminCustomers&id_customer=14",
  "method": "POST",
  "context": "admin"
}
```

`context` is `admin`, `front`, `webservice` or `cli` (cron / script; `request_url` is then `null`). For your safety, tokens, keys and passwords are removed from the query string of `request_url`, and the name of the back office folder is replaced by `admin`. `{{host}}`, `{{request_url}}` and `{{context}}` are also available as header placeholders.

**Requirements:** PHP 7.1+ and PrestaShop 1.7+. The optional MCP server tools (`src/`) use PHP 8 attributes and need PHP 8.0+.

A webhook can listen to **several actions and several entities** at once: pick them in the dropdowns of the webhook form (tick the boxes; the entity list has a search box), e.g. Created + Updated + Deleted on Product and Order. Each request carries the action and entity that actually triggered it.

### Custom headers

Each webhook can send extra HTTP headers (API token, target host, etc.). In the webhook form, fill the **Headers** field with one `Name: value` per line:

```
Authorization: Bearer YOUR_API_TOKEN
X-Api-Key: abc123
Host: api.example.com
```

Headers can also be set once for all webhooks under **Advanced Parameters > Webhooks > Default headers** (settings section below the list). A webhook's own headers are added to them and override those with the same name; an empty value (e.g. `X-Api-Key:`) removes a default header for that webhook.

Custom headers override the defaults (`Content-Type`, `Accept`) when they use the same name. `Content-Length`, `Transfer-Encoding` and `Connection` are not allowed. 

### Configuration by Iksir (PrestaShop 9)

Iksir can configure its webhooks remotely through the PrestaShop 9 Admin API (OAuth2). The API client needs one scope per request. The core scopes `module_read` and `module_write` are enough, so a client that installed the module can configure it right away. The narrower `ps_webhooks_read` and `ps_webhooks_write` appear in **Advanced Parameters > Admin API** once the module is installed.

| Request | Scope | Effect |
| --- | --- | --- |
| `GET /admin-api/ps-webhooks/iksir/{connectionId}` | `ps_webhooks_read` or `module_read` | Webhooks managed by this Iksir connection |
| `PUT /admin-api/ps-webhooks/iksir/{connectionId}` | `ps_webhooks_write` or `module_write` | Replaces them all by the given list, then returns the same thing as `GET` |

`connectionId`: letters, digits, `_` and `-`, 64 characters at most.

```json
{
  "apiKey": "iks_xxx_yyy",
  "webhooks": [
    {
      "url": "https://iksir.example.com/DMERP/v1/integrations/12/inbound/order/",
      "entities": ["Order"],
      "actions": ["add", "update"],
      "active": true,
      "headers": {"X-Env": "prod"}
    }
  ]
}
```

- `apiKey` and `webhooks` are required; `active` (true) and `headers` (none) are optional. An empty list removes the webhooks of the connection.
- The key is sent to Iksir in the `X-Api-Key` header. It is never returned: the answer contains `"apiKeyDefined": true` and header values are replaced by `***`.
- Sending the same list again changes nothing. Webhooks created by hand, and those of other connections, are never changed.
- Invalid configuration: `422`, and nothing is changed. Missing scope: `403`.

### Delivery mode

By default webhooks are sent **after the response** has been delivered to the visitor (PHP-FPM), so a slow endpoint does not slow the shop. Under **Webhooks > Delivery > Delivery mode** you can also choose **Queue** (requests are stored and sent by the cron URL, logs must be enabled) or **Immediately**. Test and Resend are always immediate.

### Header placeholders

Header values (default and per webhook) can contain placeholders filled in when the request is sent: `{{shop_url}}`, `{{shop_domain}}`, `{{shop_name}}`, `{{entity}}`, `{{entity_id}}`, `{{action}}`, `{{webhook_id}}`, `{{attempt}}`, `{{timestamp}}`, `{{date}}`. Example: `X-Source: {{shop_domain}}/{{entity}}/{{entity_id}}`.

### Alerts

An email is sent when a webhook fails a configurable number of requests in a row (5 by default, retries count), once, until it succeeds again. Recipients default to the shop email. Configure it under **Webhooks > Alerts**.

### Building the package

The **Build package** GitHub Action creates the zip (with the right folder name, without tests and CI files) on every push and pull request, available as a workflow artifact. Pushing a tag such as `v1.3.0` (it must match the module version) also attaches it to a GitHub release.

### Tests

Unit tests (no PrestaShop needed): `phpunit` from the module folder (PHPUnit 9). They also run on GitHub Actions. Exclude `tests/`, `dist/`, `.github/` and `phpunit.xml` from the package you upload to PrestaShop.

### Logs

Every request sent by a webhook (including tests) is logged under **Advanced Parameters > Webhook logs**: date, URL, HTTP status, duration, connection errors, the headers and JSON body that were sent, and the response received. Values of sensitive headers (Authorization, tokens, keys...) are masked in the log. In the log settings you can disable logging or choose how many days to keep them (30 by default, 0 = forever).

### Redelivery

- **Manual:** use **Resend** on any log (whatever its status) or the button on the log detail page. The stored body is sent again to the webhook's current URL and headers, and the result is logged as a new attempt.
- **Automatic:** failed deliveries (connection error, timeout, 408, 429, 5xx) are retried up to the configured number of times with increasing delays (1 min, 5 min, 30 min, 2 h, 6 h). Call the cron URL shown in **Webhooks > Retries** every minute to send them (`* * * * * curl -s "<cron URL>"`). Without a cron job, a few due retries are sent whenever the Webhooks or Webhook logs page is opened.

### Settings

Everything is configurable. Under **Advanced Parameters > Webhooks** (below the list): response and connection timeouts, redirects, SSL verification, fields removed from the payload, retry count / delays / HTTP codes, cron batch size, default headers, delivery mode and failure alerts. Under **Webhook logs**: logging on/off, retention, stored body sizes and masked header keywords. The response timeout and the number of automatic retries can also be overridden for each webhook in its form (leave empty to use the global value).

If you need to programmatically add or update custom data to the PrestaShop entity before the webhook is sent, you can use the `actionObjectWebhookSendBefore` hook. The hook is called in the origin file as follows:

```php
Hook::exec('actionObjectWebhookSendBefore', ['object' => $object]);
```

## Contribute

Any contributions are very welcome :)

## License

This module is released under an AFL license.
