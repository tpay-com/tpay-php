# Tpay

Library for all payment methods available in [Tpay](https://docs.tpay.com/).

[![Latest stable version](https://img.shields.io/packagist/v/tpay-com/tpay-php.svg?label=current%20version)](https://packagist.org/packages/tpay-com/tpay-php)
[![PHP version](https://img.shields.io/packagist/php-v/tpay-com/tpay-php.svg)](https://php.net)
[![License](https://img.shields.io/github/license/tpay-com/tpay-php.svg)](LICENSE)
[![CI status](https://github.com/tpay-com/tpay-php/actions/workflows/ci.yaml/badge.svg?branch=master)](https://github.com/tpay-com/tpay-php/actions)
[![Type coverage](https://shepherd.dev/github/tpay-com/tpay-php/coverage.svg)](https://shepherd.dev/github/tpay-com/tpay-php)

[Polish version :poland: wersja polska](./README_PL.md)

## Installation

Install via [Composer](https://getcomposer.org):
```console
composer require tpay-com/tpay-php
```

Install via [Git](https://git-scm.com) over SSH:
```console
git clone git@github.com:tpay-com/tpay-php.git
```

Install via [Git](https://git-scm.com) over HTTPS:
```console
git clone https://github.com/tpay-com/tpay-php.git
```

Manual download:
https://github.com/tpay-com/tpay-php/archive/master.zip

## Configuration

The only thing you need to do is to set your API access data via `$this->` ([see examples](examples)).
You can generate access keys in [Tpay's merchant panel](https://secure.tpay.com/panel).

The [`loader.php`](examples/BasicPaymentForm.php) file handles all required class loading, so you can include this file to any file you are editing.
(remember to configure your current working path correctly).

All methods described in [Tpay documentation](https://docs.tpay.com) can be easily executed by extending required class in main [`src`](src) directory ([see examples](examples)).

##### Basic Payments and bank selection forms

Example of usages: [basic](examples/BasicPaymentForm.php), [bank selection HTML form](examples/BankSelection.php), [bank selection API form](examples/BankSelectionAPI.php), [BLIK form](examples/BlikTransactionExample.php).

##### Transaction API / create, get, refund, report

Example of usages: [create transaction](examples/TransactionApiExample.php), [refund transaction](examples/TransactionRefund.php), [refund transaction status](examples/TransactionRefundStatus.php).

##### Card Basic / Card On-Site

Example of usages: [card basic form](examples/CardBasic.php), [card on-site gateway](examples/CardGate.php), [card payment links builder](examples/CardPaymentLinkBuilder.php), [card on-site gateway with saved cards](examples/CardGateExtended.php).

## Logs

Library has own logging system to save confirmations and notifications sent by Tpay.com server, outgoing requests and exceptions.
API passwords, card tokens (`cli_auth`), card data, BLIK codes and aliases and payer personal data are masked (`[REDACTED]`) before they are logged.

**Since 3.0.0 no log file is written by default.** Logs are passed to the configured logger only:

Pass your own logger compatible with `Psr\Log\LoggerInterface` (recommended):
```php
Logger::setLogger(new CustomLogger());
```

Or enable file logging into a directory **outside the web root** (files are created with `0600` permissions, one per day):
 ```php
Logger::setLogPath('/my/own/path/Logs/');
 ```

`Logger::enableLogging()` enables file logging into the library `src/Logs` directory. Use it only when the library is installed outside the web root
(the directory contains `.htaccess` and `web.config` denying HTTP access, but NGINX ignores them - add a deny rule yourself).

You can disable all logging with:
 ```php
Logger::disableLogging(); // or Util::$loggingEnabled = false;
 ```

## Security

* **TLS:** outgoing API requests verify the Tpay certificate and host name (`CURLOPT_SSL_VERIFYPEER = true`, `CURLOPT_SSL_VERIFYHOST = 2`).
  If your server has no CA bundle, point to one with `$this->setCurlCaInfo('/path/to/cacert.pem')` (or the `$curlCaInfo` property).
  Verification can be disabled only explicitly with `$this->disableTlsVerification()` (or `$disableTlsVerification = true`) - it is insecure,
  every such request logs a warning and raises `E_USER_WARNING`. Never use it in production.
  `CURLOPT_VERBOSE` is disabled by default (libcurl would write the request line with the API key to the server error log);
  `enableVerbose()` is for local debugging only.
* **Card API responses:** responses carrying a payment or refund status must carry a valid `sign` calculated over the returned fields. Successful `register_sale` and `presale` responses carrying only `sale_auth` use the short signature. Amount, currency and identifiers known from the request are checked independently. The 3DS challenge URL must point to the HTTPS Card API host.
* **Notifications:** `CardNotificationHandler::handleNotification()` verifies the notification `sign` before confirming it.
* **Card `sign` (notifications, Card API responses, `validateCardSign()`):** Tpay concatenates the fields without separators, so the library
  requires strict formats and the fields required for the notification type (`CardSign`): `type` `sale`/`refund`/`deregister`,
  `test_mode` `0`/`1` or absent, `sale_auth`/`sale_ref`/`cli_auth` 40 hex characters in production or `t` + 39 hex characters in test mode, `order_id` 1-40 characters (optional for JWS-signed notifications) `A-Z a-z 0-9 + / = _ . : # -`,
  `card` `****1234` or `1234****`, `currency` 3 digits, `amount` with up to 2 decimal places and no leading zeros, `date` `YYYY-MM-DD HH:MM:SS`,
  `status` `correct`/`declined`/`done`. Anything else is rejected (`TException`) before the `sign` is compared.
  `X-Forwarded-For` is trusted only when the request comes from one of your proxies set with `setTrustedProxies(['10.0.0.0/8', ...])`
  and `enableForwardedIPValidation()`.
* **BLIK alias notifications:** `BlikAliasNotificationHandler::checkAliasNotification()` requires the Tpay JWS signature (`X-JWS-Signature`) -
  Tpay signs every alias notification. It verifies the signature (the same verification as `JWSVerifiedPaymentNotification`) and the merchant `id`;
  the server IP is not checked, as Tpay does not publish notification IP addresses. Call `setJwsProductionMode(false)` for sandbox notifications.
  A notification without the `X-JWS-Signature` header (or with an empty one) or with an invalid signature is always rejected (`TException`,
  nothing is printed) - also from a Tpay server IP and regardless of `disableValidationServerIP()`; the deprecated `md5sum` is not verified.
  **Behavior change:** the former fallback (no JWS header + Tpay server IP + `md5sum`) was removed - make sure your web server / proxy
  passes the `X-JWS-Signature` header to PHP. The `id` must be exactly the configured merchant id (digits only).
* **JWS-signed notifications (`JWSVerifiedPaymentNotification`, BLIK aliases):** the signature is verified first (also the validity dates
  of the signing certificate), then the fields are parsed **only from the signed request body** (a JSON object, otherwise
  `application/x-www-form-urlencoded`) - never from `$_POST`. An empty body and `multipart/form-data` are rejected. `md5sum` / card `sign`
  are compared in constant time after the JWS verification. Transfer notifications (`getNotification()`) and `verifyJwsSignature()`
  require the merchant id (constructor or `setMerchantId()`) and reject notifications addressed to another account.
  `BasicNotificationHandler::checkPayment()` requires the JWS signature (a notification without it is rejected) and
  for `TRUE` / `PAID` requires `tr_paid` = `tr_amount` and `tr_error` = `none`; `test_mode` is rejected in production mode.
  Certificate downloads are size-limited and validated certificates are cached for up to two hours.
  If you override `getRequestBody()` (e.g. in tests), it must return the raw signed body.
* **Replay protection (optional):** Tpay notifications contain no timestamp covered by the signature. Implement
  `NotificationReplayGuardInterface` (shared, persistent storage of SHA-256 fingerprints of the signed bodies) and pass it with
  `setReplayGuard()` to `JWSVerifiedPaymentNotification` (call `markNotificationProcessed()` after processing) or `BlikAliasNotificationHandler`
  (marked automatically after `TRUE`). A replayed notification is rejected with `TException` code `409`. Your order logic should be
  idempotent anyway (e.g. ignore a payment notification for an already paid order).
* **Templates:** all values are HTML/JS encoded. Set `Util::$libraryPath` (public URL of the library `src/` directory) - otherwise the path is derived from the request URI.
  If you use your own templates (`Util::$customTemplateDirectory`), encode values with `Util::escapeHtml()` / `Util::escapeJs()` and restrict URL schemes with `Util::sanitizeUrl()`.

## Custom templates path

You can set your own templates path, so you can copy and modify the `phtml` template files from this library.
 ```php
Util::$customTemplateDirectory = '/my/own/templates/path/';
 ```

## Language

Currently, the library supports two languages (English and Polish). Default language is English.
Changing language example:
```php
// All Tpay class constructors load Lang class
$tpay = new BankSelectionExample();

// After this line all static messages (input labels, buttons titles etc.) will be displayed in Polish
(new Util())->setLanguage('pl');

// If you want to access translations manually, use:
$language = new Lang();
$language->setLang('pl'); // for setting language
$language->l('pay'); // to echo translated key
```

## License

This library is released under the [MIT License](http://www.opensource.org/licenses/MIT),
but uses third party libraries that are distributed under their own terms ([see `LICENSE-3RD-PARTY.md`](LICENSE-3RD-PARTY.md)).
