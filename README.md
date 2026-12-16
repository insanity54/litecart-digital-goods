# litecart-digital-goods

![nightly](https://github.com/insanity54/litecart-digital-goods/actions/workflows/nightly.yml/badge.svg)

A LiteCart add-on for selling digital goods. Each product can be configured
as one of three digital goods types:

| Type | Name | What happens after checkout |
| --- | --- | --- |
| 1 | Downloadable file | The buyer immediately gets a Download link to the uploaded archive on the order confirmation page, in the delivery email, and in order history. |
| 2 | Webhook personalization | The buyer enters required personalization text on the product page. The add-on POSTs it to your webhook URL and marks the item ready when the webhook answers **HTTP 201**. An optional numeric code returned by the webhook can be delivered to the buyer. |
| 3 | Manual redemption | The item waits as **Pending** until an admin clicks **Redeem**. No archive is required; redemption marks the item fulfilled and sends the customer the delivery email. |

## Requirements

- LiteCart 2.7.x.
- PHP 8.1 or newer with the cURL, JSON, and ZIP extensions (ZIP is used to
  verify `.zip` archives; TAR/GZIP archives are also accepted).
- The default catalog and admin templates, or equivalent template edits.

## Installation

1. Back up the store files and database.
2. Copy the **contents** of `public_html/` into the LiteCart web root (the
   directory containing `index.php` and `admin/`). Do not copy the
   `public_html/` directory itself.
3. In the LiteCart admin, open **Modules > Order Modules**, install **Digital
   Goods** (`om_digital_goods`), and enable it. Fill in the webhook URL and
   auth token if you use Type 2, then save.
4. Open **Modules > Job Modules**, install/enable **Digital Goods**
   (`job_digital_goods`) so LiteCart's job runner also processes due webhook
   retries.

Six vMods are included under `vmods/` and are installed automatically when
the store's `FS_DIR_STORAGE == FS_DIR_APP` (the default for LiteCart):

- `digital_goods_checkout.xml` enables the digital-only checkout: carts that
  contain only configured digital goods skip address fields, the shipping
  method selector, and LiteCart's address/shipping validation.
- `digital_goods_product_editor.xml` adds the opt-in **Digital Goods** tab to
  the Catalog product editor (type selector, archive upload, and integrity
  status).
- `digital_goods_product_personalization.xml` adds the required
  Personalization field to Type 2 product pages.
- `digital_goods_order_history.xml` adds Download buttons and numeric codes
  to the customer order history.
- `digital_goods_printable_order.xml` adds Download links and codes to the
  printable order copy.
- `digital_goods_admin_order_panel.xml` adds a **Digital Goods** panel with
  Redeem / Retry Now / Resend Email actions to the admin order editor.

If pending vMod changes are not visible on the first page load after copying
the files, reload once: LiteCart installs new vMods on the first request and
applies their generated templates on the following request. If you use a
custom theme, port the same template changes into your theme.

## Using the module

1. Install and enable the order module (and optionally the background job) as
   described above.
2. Open **Catalog > Products**, edit the product, and open the **Digital
   Goods** tab. Products are physical by default (type "Not a digital product
   (physical)"); choose Type 1, 2, or 3 to opt that product into digital goods,
   upload an archive if required, and click **Save**. Unconfigured products
   are treated as physical products.
3. Test a purchase from the storefront:
   - **Type 1** — add to cart and check out; the confirmation page, email,
     and order history show a Download button immediately.
   - **Type 2** — the product page shows the required Personalization field.
     Checkout sends the text to your webhook; the item stays Processing until
     the webhook returns HTTP 201, then the Download/code is delivered.
   - **Type 3** — checkout leaves the item Pending; an admin clicks **Redeem**
     in the order editor's Digital Goods panel to release it to the customer.

## Digital-only checkout (no shipping address or shipping method)

When every item in the cart is a configured digital goods product, the
checkout switches to digital-only mode:

- Only the email address is required. First name and last name are optional
  (and their fields are still shown if the customer wants to enter them);
  address, country, phone, and the "Different Shipping Address" section are
  hidden.
- The shipping method selector is hidden and no shipping fee is charged.
- LiteCart's order validation skips the first-name, last-name, address, and
  shipping-method checks for that order, while still validating email,
  payment, and personalization.

If the cart contains any unconfigured/physical product (including a mixed
physical + digital cart), the normal LiteCart checkout is used and the
customer is asked for their address and shipping method. The mode is
recalculated as the cart changes; it is driven by the product editor's
**Digital Goods** tab (Catalog > Products > edit product).

## Configuring products

Open **Catalog > Products**, edit a product, and open the **Digital Goods**
tab. Products are opt-in: the default is **Not a digital product (physical)**.
Choose a type and click the normal product **Save** button:

- **Type 1 - Downloadable file** requires an archive (`.zip` by default, also
  `.tar`, `.tar.gz`, `.tgz`, `.gz`). The uploaded archive is checked for
  integrity before publishing (ZIP CRC / central-directory check, TAR header
  checksum, GZIP decompression), hashed with SHA-256, and verified again
  after it is moved into protected storage at `data/digital_goods/`. Uploads
  with an unsupported extension, an empty file, or a corrupt archive are
  rejected with an error notice. **Archives are only used for Type 1.**
- **Type 2 - Webhook personalization** requires no archive. The Personalization
  field is shown on the product page and checkout validation rejects a Type 2
  item with an empty personalization.
- **Type 3 - Manual redemption** requires no archive. The customer sees the
  item as Pending until an admin clicks **Redeem**; the download input is
  hidden for Type 2 and Type 3.
- The Digital Goods tab shows the current type, archive filename, size,
  SHA-256 checksum, and an **Integrity OK / Integrity FAILED** badge. Leave
  the file input blank when saving to keep the existing archive. Every
  download re-verifies the archive checksum before serving it; a failing
  archive returns HTTP 500 and logs the reason instead of sending a corrupt
  file.

Stored archives are refused to direct HTTP access by `.htaccess` files and
are served only through `digital_goods/download?token=...`. Download tokens
are random 64-character hex strings tied to one order item. A token for a
pending item returns HTTP 403; missing/invalid tokens return HTTP 404.

### Deleting product configuration

Choose **Not a digital product (physical)** and save to remove the product's
digital goods configuration and stored archive. Deleting the product in the
Catalog also removes its configuration and stored archive. Existing order
entitlements remain in the database so customer order history does not break.

## Webhook contract (Type 2)

Configure the target URL and shared auth token under **Modules > Order
Modules > Digital Goods**. Each attempt sends `POST <webhook_url>` with JSON:

```json
{
  "event": "digital_goods.personalization",
  "order_id": 42,
  "order_item_id": 99,
  "order_reference": "",
  "product_id": 5,
  "product_name": "Greeting Card",
  "personalization": "Happy birthday, Sam!",
  "customer": {
    "email": "buyer@example.test",
    "name": "Sam Buyer"
  },
  "attempt": 1,
  "timestamp": "2026-01-01T12:00:00+00:00"
}
```

Headers include:

- `Content-Type: application/json`
- `Authorization: Bearer <token>` (when a token is configured)
- `X-Webhook-Token: <token>`
- `X-Digital-Goods-Token: <token>`

The webhook must answer **HTTP 201** for success. Any other status, a network
error, or a missing/invalid URL is a failure. Every failure is written to
LiteCart's error log (`public_html/logs/errors.log` by default) and stored in
the item's `last_error` field.

### Numeric code from the webhook

If **Deliver Numeric Code** is enabled in the module settings, the add-on
extracts a numeric code from the HTTP 201 response body. It accepts:

- a plain numeric body (`482913`)
- JSON with a numeric value under `code`, `numeric_code`, `number`, `pin`,
  `redeem_code`, `voucher`, or `serial` (top-level or nested in JSON)

The code is shown on the order confirmation page, in the delivery email, in
order history, and on the printable order copy. Non-numeric strings (for
example `{"code":"ABC"}`) are ignored.

### Retries and incremental backoff

Failed webhook attempts are retried with incremental exponential backoff:
**5s, 10s, 20s, 40s, then 60s** for subsequent attempts (capped at one
minute). Retries are processed by:

- the `job_digital_goods` background job when LiteCart's job runner runs, or
- the protected cron endpoint `digital_goods/cron?key=<cron_key>` (GET or
  POST). Find the cron key in **Modules > Order Modules > Digital Goods**.

The cron endpoint returns JSON with `processed`, `delivered`, and `failed`
counts, and returns HTTP 403 for a missing/wrong key. Call it every minute
from system cron for the intended one-minute retry precision:

```cron
* * * * * curl -fsS "https://store.example.com/digital_goods/cron?key=YOUR_KEY" >/dev/null
```

On a successful retry the item is marked fulfilled, the numeric code is
stored (if returned), and a delivery email is sent for any newly fulfilled
items on that order. The admin order panel also offers **Retry Now** for
immediate attempts.

## Manual redemption (Type 3)

1. After checkout, the item is **Pending** and the buyer sees "Awaiting manual
   redemption" on the order confirmation page; the download link returns
   HTTP 403.
2. Admin processes the item out of band, then opens **Orders > edit order**
   and clicks **Redeem** in the order editor's Digital Goods panel.
3. The item becomes **Fulfilled**, the buyer's download link and access email
   become available, and the customer can use the confirmation page, email
   link, or order-history Download button.

## Delivery emails

When a digital item becomes fulfilled, the add-on sends one email listing all
newly fulfilled items on that order (via LiteCart's `ent_email`; LiteCart's
`email_status` setting must be enabled). It includes download links for items
with an archive, personalization text, and the numeric code when enabled.
Items are marked notified once the email sends successfully; failures are
logged and can be resent with **Resend Email** in the order editor panel.

## Admin screens

There is no separate Digital Goods admin app or menu section. Everything is
integrated where the product/order lives:

- **Products** — configure opt-in digital goods on the **Digital Goods** tab
  in **Catalog > edit product**.
- **Orders** — open an order in **Orders** to see the **Digital Goods** panel
  with status, personalization, code, webhook attempts, next retry, last
  error, and Redeem / Retry Now / Resend Email actions.
- **Module settings** — webhook URL/token, code delivery toggle, and cron key
  are in **Modules > Order Modules > Digital Goods**. The background job is
  in **Modules > Job Modules > Digital Goods**.

## Development

PHP runtime code lives under `public_html/includes/digital_goods/` and is
autoloaded by `public_html/includes/digital_goods/bootstrap.php` (no Composer
autoloader is required inside a LiteCart store). Composer PSR-4 is for tests
and static analysis only.

```sh
composer install
composer check   # lint -> phpstan -> phpunit
```

Run individual steps:

```sh
composer lint
composer analyse
composer test
```

Unit tests cover backoff timing, personalization extraction, archive
verification, and webhook request/response handling using a fake HTTP
transport.

## Releasing

`tools/release.sh` builds a zip containing the contents of `public_html/` at
the commit being released (named
`build/litecart-digital-goods-v<version>.zip`) and creates a GitHub release
tagged `v<version>`, where `<version>` comes from `$version` in
`public_html/includes/modules/order/om_digital_goods.inc.php`.

Bump that version, commit, and push `main`. The Husky pre-push hook
(`.husky/pre-push`) runs `tools/release.sh --pre-push`, waits for the push to
land on `origin`, and creates the release in the background. Hook mode is
best-effort and never blocks a push. Manual use after pushing:

```sh
tools/release.sh            # create the release for HEAD
tools/release.sh --dry-run  # build the zip only; publish nothing
```

Requires `git`, `tar`, `zip`, and an authenticated GitHub CLI (`gh auth
status`). The nightly workflow runs lint, static analysis, and tests on PHP
8.1–8.4, and uploads a packaged `litecart-digital-goods.zip` artifact.
