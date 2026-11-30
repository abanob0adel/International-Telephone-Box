# Testing

## Unit tests (no WordPress)

```sh
composer install
composer test
```

`tests/bootstrap.php` stubs `get_option`, `__`, and `ABSPATH`; no WordPress install is needed.

## WooCommerce end-to-end (WordPress Playground)

A Playground blueprint at `tests/e2e/blueprint-woocommerce.json` boots WordPress + WooCommerce
(latest), activates this plugin from the mount, creates one simple product priced `10`, creates a
page with `[woocommerce_checkout]` (classic checkout), and turns on cash on delivery.

Run it:

```sh
npx @wp-playground/cli@latest server --wp=7.1 --php=8.3 --mount=.:/wordpress/wp-content/plugins/international-telephone-box --blueprint=tests/e2e/blueprint-woocommerce.json --login
```

- Open the printed URL; `--login` logs you in.
- Classic checkout page: `/checkout/` (content `[woocommerce_checkout]`). Add the test product (`/shop/` → "Intelebox test product", priced `10`) first.
- Settings → International Tel Box → **WooCommerce** section (shown only while WooCommerce is active).

Server-side validation (classic checkout + My Account) requires **PHP 8.1+**; on older PHP every
server check reports `unavailable` and behaves exactly like 1.3.1.
