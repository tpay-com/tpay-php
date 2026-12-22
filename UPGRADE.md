# Upgrade guide: tpay-com/tpay-php 2.4.9 → 3.0.0
[English](#english) · [Polski](#polski)

## English

### Summary

- **Breaking:** outgoing API requests now verify the Tpay TLS certificate and host name. A server without a working CA bundle can no longer call the API until you point the library to one.
- **Breaking:** the library no longer writes log files by default. Logging to files must be switched on explicitly, and sensitive values are masked as `[REDACTED]`.
- **Breaking:** notification handling is stricter. `CardNotificationHandler::handleNotification()` verifies the notification `sign`, `BlikAliasNotificationHandler::checkAliasNotification()` requires a valid `X-JWS-Signature` header, `JWSVerifiedPaymentNotification::getNotification()` no longer handles card notifications and requires the merchant ID, `BasicNotificationHandler::checkPayment()` requires a valid `X-JWS-Signature` header and checks `tr_paid`, `tr_error` and `test_mode`, `PaymentSMS::doSmsRequest()` requires your SMS widget hash, and `X-Forwarded-For` is honoured only for proxies you list with `setTrustedProxies()`.
- **Breaking:** signed Card API responses (register sale, presale, sale and card refund) must have a valid `sign` calculated over the returned fields and must match the values of the request, and all fields covered by a card `sign` must match strict formats.
- **Behaviour change:** `TException` messages no longer contain the server file path and line, `CURLOPT_VERBOSE` is off by default, the bundled templates encode every value, and the bundled jQuery is `3.7.1` instead of `3.2.1`.
- **New major version:** because of the breaking changes above, this release is `3.0.0`. A Composer constraint such as `^2.4` or `~2.4` in your `composer.json` does not install it; you must change the constraint to `^3.0` explicitly.
- No existing public method was removed and no existing parameter changed. New parameters are optional. PHP and Composer requirements are unchanged.

### Requirements

The requirements in `composer.json` did not change between `2.4.9` and `3.0.0`, except the minimum PHP version aligned with `phpseclib` (`5.6.1`).

| Requirement | 2.4.9 | 3.0.0 |
|---|---|---|
| PHP | `>=5.6.0` | `>=5.6.1` |
| PHP extensions | `ext-curl`, `ext-json` | `ext-curl`, `ext-json` |
| `phpseclib/phpseclib` | `^2 \|\| ^3` | `^2 \|\| ^3` |
| `psr/log` | `^1 \|\| ^2 \|\| ^3` | `^1 \|\| ^2 \|\| ^3` |
| Bundled jQuery (`src/View/JS/jquery.min.js`) | `3.2.1` | `3.7.1` |

Two runtime conditions matter more than before:

- The server must have a CA bundle that cURL can use, because TLS verification is now enabled.
- The web server must pass the `X-JWS-Signature` request header to PHP if you receive transfer or BLIK alias notifications or use `JWSVerifiedPaymentNotification`. The server must also be able to download the signing certificates over HTTPS from `https://secure.tpay.com/x509/` (or `https://secure.sandbox.tpay.com/x509/` for the sandbox).

### Before you start

1. Back up the application code and the directory that holds the library (`vendor/tpay-com/tpay-php` or your manual copy).
2. Back up the existing log files from `src/Logs` of the library if you need them. Version `3.0.0` will not write there unless you ask it to.
3. Write down which of these features your integration uses: transfer notifications (`BasicNotificationHandler::checkPayment()`), card notifications (`CardNotificationHandler::handleNotification()`), BLIK alias notifications (`BlikAliasNotificationHandler::checkAliasNotification()`), JWS-verified notifications (`JWSVerifiedPaymentNotification`), the library templates, and custom templates set with `Util::$customTemplateDirectory`.
4. Have these values at hand. All of them come from the Tpay merchant panel and are already used by a working `2.4.9` integration:
   - the merchant ID and the merchant security code (`$merchantId`, `$merchantSecret`),
   - the card API key, the card API password, the card verification code and the card hash algorithm (`$cardApiKey`, `$cardApiPass`, `$cardVerificationCode`, `$cardHashAlg`).
5. If the shop is behind a reverse proxy or CDN, collect the IP addresses or CIDR ranges of **your** proxies.
6. Find the path of a CA bundle file on the server (for example a `cacert.pem` file) in case cURL has no default one.
7. Choose a log directory outside the web root, or decide which `Psr\Log\LoggerInterface` implementation will receive the library logs.
8. Check the `tpay-com/tpay-php` constraint in your `composer.json`. `3.0.0` is a new major version, so a constraint such as `^2.4` or `~2.4` will not pick it up with `composer update`; it has to be changed to `^3.0` (see step 2 of the shop owner section).
9. Plan the upgrade on a test environment first and use the Tpay sandbox for the checks in [Verify the upgrade](#verify-the-upgrade).

### Upgrade steps for shop owners and administrators

This package is a library, so most of the work is done by a developer. The steps below cover the server side.

1. Put the shop in maintenance mode, or pick a time with little traffic.
2. Update the library. `3.0.0` is a new major version, so `composer update` alone does not install it while `composer.json` allows only `2.x` versions. With Composer run the command below; it changes the constraint to `^3.0`:
   ```console
   composer require tpay-com/tpay-php:^3.0
   ```
   If you installed the library manually, replace the whole library directory with the `3.0.0` files.
3. If you copied the library `src/View` assets (JavaScript, styles, images) to a public directory, copy them again from the new version so that the new `jquery.min.js` is served.
4. Make sure the server has a CA bundle for cURL. If it has none, give the developer the path to a CA bundle file (see step 1 of the developer section).
5. Make sure the web server and every proxy in front of it forward the `X-JWS-Signature` header to PHP.
6. Allow outgoing HTTPS connections from the server to `secure.tpay.com` (and `secure.sandbox.tpay.com` if you use the sandbox).
7. Create the log directory outside the web root and make it writable for the PHP user, if file logging is to be used.
8. If file logging into the library `src/Logs` directory stays in use on NGINX, add a rule that denies HTTP access to that directory. The directory ships with `.htaccess` (Apache) and `web.config` (IIS) files, and NGINX ignores both.
9. Remove or move the old log files from the library `src/Logs` directory if that directory is reachable from the web.
10. Turn maintenance mode off after the checks in [Verify the upgrade](#verify-the-upgrade) pass.

### Upgrade steps for developers and integrators

#### 1. TLS verification of API requests is enabled

- **What changed:** `CURLOPT_SSL_VERIFYPEER` is now `true` and `CURLOPT_SSL_VERIFYHOST` is `2`. In `2.4.9` both checks were off.
- **Who is affected:** every integration that calls the Tpay API from a server without a usable CA bundle.
- **What to do:** set a CA bundle on the object that makes the request. Every class that extends `ObjectsHelper` (all API, form and notification classes) has the method `setCurlCaInfo()` and the property `$curlCaInfo`.

```php
// before (2.4.9): nothing to configure, the certificate was not verified

// after (3.0.0), only when cURL has no default CA bundle
$this->setCurlCaInfo('/path/to/cacert.pem');
```

`disableTlsVerification()` (or `$disableTlsVerification = true`) switches both checks off. It is insecure, it logs a warning and raises `E_USER_WARNING` for every request, and it must not be used in production.

#### 2. No log file is written by default

- **What changed:** `Logger::getLogger()` returns a `Psr\Log\NullLogger` until you configure a logger. In `2.4.9` it wrote daily files into the library `src/Logs` directory. Log files are now created with `0600` permissions, and an existing log file with other permissions is changed to `0600` before it is written. If the permissions cannot be changed (outside Windows), the entry is not written and PHP's `error_log` receives `Tpay library: unable to write log entry (...)`. Values of the keys listed in `Util::SENSITIVE_LOG_KEYS` are replaced with `[REDACTED]`.
- **Who is affected:** everyone who relied on the default log files, and everyone who reads API passwords, card tokens, e-mail addresses or similar values from the logs.
- **What to do:** choose one of the options below.

```php
use Tpay\OriginApi\Utilities\Logger;

// option A (recommended): your own PSR-3 logger
Logger::setLogger($yourPsrLogger);

// option B: daily files in a directory outside the web root
Logger::setLogPath('/var/log/tpay/');

// option C: the 2.4.9 location (library src/Logs directory)
Logger::enableLogging();
```

`Util::$customLogPatch` still enables file logging into the given directory. `Logger::disableLogging()` or `Util::$loggingEnabled = false` turns all logging off. `Logger::enableLogging()` throws `TException` with the message `Logging is already enabled` when another logger is already set.

#### 3. Card notifications: `sign` is verified inside `handleNotification()`

- **What changed:** `CardNotificationHandler::handleNotification()` now calls `validateCardNotificationSign($_POST)` before it prints the confirmation for Tpay. In `2.4.9` it confirmed the notification after the IP and field checks only.
- **Who is affected:** every integration that receives card notifications with `CardNotificationHandler`.
- **What to do:** make sure `$cardVerificationCode` and `$cardHashAlg` hold the values from the merchant panel. A wrong value now rejects every notification with `Card notification - invalid checksum`. Your code does not have to change; the additional `validateCardSign()` call shown in `examples/CardNotification.php` still works.

```php
final class CardNotification extends \Tpay\OriginApi\Notifications\CardNotificationHandler
{
    public function __construct()
    {
        $this->cardApiKey = 'your card API key';
        $this->cardApiPass = 'your card API password';
        $this->cardVerificationCode = 'your card verification code';
        $this->cardHashAlg = 'sha512'; // the algorithm set in the merchant panel
        parent::__construct();
    }
}

$notification = (new CardNotification())->handleNotification();
```

#### 4. Strict formats of the fields covered by a card `sign`

- **What changed:** the new class `Tpay\OriginApi\Utilities\CardSign` validates each field before the `sign` is compared. This applies to card notifications, to Card API responses and to the arguments of `PaymentCard::validateCardSign()`. The `sign` is compared case-insensitively and in constant time.
- **Who is affected:** integrations that call `validateCardSign()` with values in another format, and shops whose order IDs do not match the `order_id` format. `CardOptions::setOrderID()` throws `TException` (`Invalid order_id: ...`) for such an ID, so the card is never charged with it.
- **What to do:** check your values against `CardSign::FORMATS`:

| Field | Accepted value |
|---|---|
| `type` | `sale`, `refund` or `deregister` |
| `test_mode` | `0`, `1` or absent |
| `sale_auth`, `sale_ref`, `cli_auth` | 40 lowercase hexadecimal characters, or `t` followed by 39 lowercase hexadecimal characters (test mode) |
| `order_id` | 1-40 characters from `A-Z a-z 0-9 + / = _ . : # -` |
| `card` | `****1234` or `1234****` |
| `currency` | 3 digits, or 1-2 digits without a leading zero for codes below 100 (`036` or `36` for AUD); compared with the request as a 3-digit code |
| `amount` | digits without leading zeros, optionally a dot and up to 2 decimal digits |
| `date` | `YYYY-MM-DD HH:MM:SS` |
| `status` | `correct`, `declined` or `done` |

The card notification `sign` is checked over `type + test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status + reason` and the card verification code. The required fields depend on the notification type:

| Notification `type` | Required fields | Fields that must be absent |
|---|---|---|
| `sale` | `sale_auth`, `order_id`, `card`, `currency`, `amount`, `date`, `status` | `sale_ref` |
| `refund` | `sale_auth`, `order_id`, `card`, `currency`, `amount`, `date`, `status` | none |
| `deregister` | `cli_auth`, `date` | `sale_auth`, `sale_ref`, `order_id`, `card`, `currency`, `amount`, `status`, `reason` |

For notifications verified with `JWSVerifiedPaymentNotification::getCardNotification()` the `order_id` field is optional, and `card` and `date` are optional when `status` is `declined`.

A value in another format throws `TException` with a message that starts with `Invalid card field:` or `Missing card field:`. A field that must be absent throws `Unexpected card field:`.

#### 5. Card API responses are verified

- **What changed:** `CardApi` now runs `verifyCardApiResponse()` on the responses of `registerSale()`, `presale()` and `sale()`, and `CardRefunds::refund()` verifies its response too. A response that contains `status` must contain a valid `sign` calculated over the fields returned in the response (`test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status + reason` and the card verification code). `sale_auth`, `currency`, `amount` and `status` are required, and `date` too when `status` is `correct`. A successful response without `status` that carries `sale_auth` (for example `presale()`) must carry the short `sign`: `hash(sale_auth + verification code)`. After the `sign` check, the values known from the request are compared with the response: `amount` and `currency` for `registerSale()`, `sale_auth` and `cli_auth` for `sale()`, and the sale auth code (as `sale_ref`), `cli_auth`, `amount` and `currency` for a refund, if they were sent. A successful `sale()` or refund response without `status` is rejected. A `3ds_url` in the response must be an `https` URL on the Card API host. An empty `$cardVerificationCode` rejects every signed response.
- **Who is affected:** integrations that make card sale, presale or card refund requests.
- **What to do:** make sure `$cardVerificationCode` and `$cardHashAlg` hold the values from the merchant panel, set the amount and the currency on the object before `registerSale()`, as the examples do, and catch `TException`.

```php
try {
    $response = $this
        ->setAmount('12.50')
        ->setCurrency(985)
        ->registerSale($clientName, $clientEmail, $description);
} catch (\Tpay\OriginApi\Utilities\TException $e) {
    // e.g. 'Card API response - invalid checksum', 'Card API response - unexpected amount'
    // or 'Card API response - invalid 3ds_url'
}
```

#### 6. BLIK alias notifications require a JWS signature

- **What changed:** `BlikAliasNotificationHandler::checkAliasNotification()` rejects every request without a valid `X-JWS-Signature` header. The server IP and the `md5sum` field are no longer checked, and `disableValidationServerIP()` has no effect on this handler. The fields are read from the signed request body, not from `$_POST`. The `id` field must equal the configured `$merchantId`.
- **Who is affected:** every integration that receives BLIK alias notifications.
- **What to do:** set `$merchantId` and `$merchantSecret`, call `setJwsProductionMode(false)` when you test with the sandbox, and make sure the header reaches PHP.

```php
final class BlikAliasNotification extends \Tpay\OriginApi\Notifications\BlikAliasNotificationHandler
{
    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'your security code';
        parent::__construct();
    }
}

$handler = new BlikAliasNotification();
$handler->setJwsProductionMode(false); // sandbox only; omit in production
$notification = $handler->checkAliasNotification();
```

#### 7. `JWSVerifiedPaymentNotification`: card notifications need `getCardNotification()`

- **What changed:** `getNotification()` handles transfer notifications only. In `2.4.9` it switched to the card path when the request contained a `card` field. `getCardNotification()` now also verifies the card `sign`, so the constructor has new optional parameters: `__construct($merchantSecret, $productionMode = true, $cardHashAlg = 'sha1', $merchantId = null)`. `getNotification()` and `verifyJwsSignature()` require the merchant ID (constructor or `setMerchantId()`) and reject a notification whose `id` differs, because a JWS signature only proves that the notification comes from Tpay, not to which account it is addressed. `getNotification()` also rejects an empty security code, and `verifyJwsSignature()` checks the replay guard like the other methods. In both methods the JWS signature is verified first and the fields are parsed only from the signed request body (a JSON object, otherwise `application/x-www-form-urlencoded`). An empty body and `multipart/form-data` are rejected. `getCardNotification()` also accepts `deregister` notifications, and it no longer requires `order_id`, nor `card` and `date` in `declined` notifications (see step 4). Downloaded certificates are limited to 64 KiB, and validated certificates are cached in the PHP process for up to two hours.
- **Who is affected:** integrations that passed card notifications to `getNotification()`, and code that overrides `checkJwsSignature()` or reads `$_POST` around this class.
- **What to do:** use one instance per notification type.

```php
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

// before (2.4.9): one call for both types
$notification = (new JWSVerifiedPaymentNotification($securityCode, true))->getNotification();

// after (3.0.0): transfer notifications, bound to your merchant ID
$notification = (new JWSVerifiedPaymentNotification($securityCode, true, 'sha1', $merchantId))->getNotification();

// after (3.0.0): card notifications
$notification = (new JWSVerifiedPaymentNotification($cardVerificationCode, true, 'sha512'))
    ->getCardNotification();
```

If you override `getRequestBody()`, it must return the raw signed body.

#### 8. `X-Forwarded-For` is trusted only for your own proxies

- **What changed:** after `enableForwardedIPValidation()` the `X-Forwarded-For` header is used only when `REMOTE_ADDR` matches an address passed to `setTrustedProxies()`. In `2.4.9` the header was accepted from any sender.
- **Who is affected:** shops behind a reverse proxy or CDN that call `enableForwardedIPValidation()` in `BasicNotificationHandler` or `CardNotificationHandler` subclasses.
- **What to do:** pass the addresses of your proxies (IP or CIDR, IPv4 or IPv6).

```php
// before (2.4.9)
$this->enableForwardedIPValidation();

// after (3.0.0)
$this->setTrustedProxies(['203.0.113.10', '10.0.0.0/8']);
$this->enableForwardedIPValidation();
```

#### 9. `TException` messages

- **What changed:** `getMessage()` returns `<code> : <message>`. The suffix ` in file <path> line: <number>` was removed from the message; the file and line remain available through `getFile()` and `getLine()` and are written to the library log. Validation messages no longer include the rejected value. The second constructor argument is now passed to `Exception`, so `getCode()` returns it.
- **Who is affected:** code that parses exception messages.
- **What to do:** compare with the new text, or use `getCode()`.

#### 10. Templates, output encoding and jQuery

- **What changed:** the templates in `src/View/Templates` encode all values with the new helpers `Util::escapeHtml()` and `Util::escapeJs()`. URL values (`action_url`, `regulation_url`, `static_files_url`, `payment_redirect_path`, `actionPath`) first pass through the new `Util::sanitizeUrl()`, which returns an empty string for any scheme other than `http` or `https` (for example `javascript:`) and for protocol-relative URLs (`//host/...`); relative paths are kept. `gate.php` loads jQuery and the card scripts only when the page does not have them yet. The bank selection templates build the bank list with DOM methods and show a logo only when its URL is an `https` address in the `tpay.com` domain. `src/View/JS/jquery.min.js` is jQuery `3.7.1`. When `Util::$libraryPath` is not set, the static files URL is built from the path part of `REQUEST_URI` only.
- **Who is affected:** integrations with custom templates (`Util::$customTemplateDirectory`), integrations that passed ready-made HTML in template data, and pages that reuse the bundled jQuery for their own scripts.
- **What to do:**
  1. Set `Util::$libraryPath` to the public URL of the library `src/` directory.
  2. Copy the new templates to your custom template directory again and reapply your changes, or add the encoding to your own templates:
     ```php
     <form action="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['action_url'])); ?>" method="post">
     <script>alert(<?php echo Tpay\OriginApi\Utilities\Util::escapeJs($lang->get('acceptance_is_required')); ?>);</script>
     ```
     `Util::escapeJs()` returns a complete JavaScript string literal including the quotes.
  3. Test your own scripts that depend on the bundled jQuery against version `3.7.1`.

#### 11. Smaller behaviour changes

1. `CURLOPT_VERBOSE` is off by default. Call `enableVerbose()` on the `Curl` object only for local debugging.
2. Fields validated with the `url` filter must be absolute URLs that start with `http://` or `https://`. In `2.4.9` any value containing `http:` or `https:` passed.
3. The `phone` filter now removes every character other than digits, `+` and space.
4. Country codes are accepted in lower case as well.
5. `Curl::setPostData()` decodes a JSON string before the fields are sent.
6. `Util::parseTemplate()` uses its own nested output buffer and no longer clears and re-emits output buffered by the caller.
7. `BasicNotificationHandler::checkPayment()` checks the sender IP before the `md5sum`. The returned data and the method signature are unchanged.
8. `setTransactionID()` accepts only a transaction id starting with `TR-`, and `Util::parseTemplate()` only template names made of `A-Z a-z 0-9 _ -`.
9. `CardRefunds::refund()` rejects a `sale_auth` other than 40 characters.

#### 12. Optional: replay protection

Implement `Tpay\OriginApi\Webhook\NotificationReplayGuardInterface` (`isProcessed($fingerprint)`, `markProcessed($fingerprint)`) on top of shared, persistent storage and pass it with `setReplayGuard()`. With `JWSVerifiedPaymentNotification`, call `markNotificationProcessed()` after you have processed the notification. `BlikAliasNotificationHandler` marks the notification itself after it prints `TRUE`. A repeated notification throws `TException` with code `409` (`NotificationReplayGuardInterface::REPLAY_ERROR_CODE`).

#### 13. Transfer notifications: JWS and the fields not covered by `md5sum`

- **What changed:** `BasicNotificationHandler::checkPayment()` requires a valid `X-JWS-Signature` header and rejects notifications without it (fields come from the signed body, and `md5sum` and `id` are checked against your account). Because `md5sum` does not cover `tr_status`, `tr_paid`, `tr_error` and `test_mode`, a `TRUE` / `PAID` notification must have `tr_paid` equal to `tr_amount` and `tr_error` equal to `none`, and `test_mode = 1` is rejected in production mode. The notification is logged only after it has been verified, and the transaction ID is set only after the `md5sum` check.
- **Who is affected:** shops that receive sandbox notifications, accept overpayments or surcharges, or process test-mode notifications.
- **What to do:**
  ```php
  $handler->setJwsProductionMode(false);  // sandbox notifications (test_mode is accepted there)
  $handler->setStrictPaymentCheck(false); // only if the shop handles overpay / surcharge itself
  $handler->setAllowTestMode(true);       // only for test integrations
  ```

#### 14. SMS codes: `PaymentSMS` requires your widget hash

- **What changed:** `doSmsRequest()` checks the code against the hash (`tfHash`) of your own SMS widget, set with `setExpectedTfHash()`, instead of the hash posted by the browser. A posted hash of another widget is rejected, and only the exact status `1` from Tpay means a valid code (`-1` and other values are no longer treated as valid).
- **Who is affected:** every integration that uses `PaymentSMS`.
- **What to do:** call `setExpectedTfHash('<hash of your widget from the merchant panel>')` before `doSmsRequest()`.

### Verify the upgrade

- [ ] A sandbox transfer payment can be created and the payer is redirected to Tpay.
- [ ] The transfer notification is accepted: `checkPayment()` returns the notification data and the response body is `TRUE`.
- [ ] A sandbox card payment completes, and the card notification is accepted: `handleNotification()` returns the data and the response body is `{"result":"1"}`.
- [ ] A card notification with a changed `sign` is rejected with `Card notification - invalid checksum`.
- [ ] A BLIK alias notification from the sandbox is accepted after `setJwsProductionMode(false)`, and a request without the `X-JWS-Signature` header is rejected.
- [ ] A refund request returns a successful response.
- [ ] The payment forms render correctly, the bank list loads, and the browser console shows no JavaScript errors on the card form.
- [ ] Log entries appear in the logger or directory you configured, and they show `[REDACTED]` instead of passwords, card tokens and payer data.
- [ ] No new log file appears in the library `src/Logs` directory unless you called `Logger::enableLogging()`.
- [ ] The PHP error log contains no `E_USER_WARNING` about disabled TLS certificate verification.

### Rollback

1. Put the shop in maintenance mode.
2. Restore the previous library version:
   ```console
   composer require tpay-com/tpay-php:2.4.9
   ```
   For a manual installation restore the library directory from the backup.
3. Remove the calls to methods that do not exist in `2.4.9`: `setTrustedProxies()`, `setCurlCaInfo()`, `disableTlsVerification()`, `enableTlsVerification()`, `setJwsProductionMode()`, `setReplayGuard()`, `markNotificationProcessed()`, `Util::escapeHtml()`, `Util::escapeJs()`, `Util::sanitizeUrl()`, and the third argument of the `JWSVerifiedPaymentNotification` constructor.
4. Restore your previous custom templates and public copies of the library assets from the backup.
5. Turn maintenance mode off and repeat a test payment.

The upgrade changes no database schema and no stored data, so there is nothing to migrate back. Version `2.4.9` writes log files into the library `src/Logs` directory again; protect that directory from HTTP access.

### Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| API calls fail with a cURL certificate error right after the upgrade. | TLS verification is now on and cURL finds no CA bundle. | Call `setCurlCaInfo('/path/to/cacert.pem')` or install a system CA bundle. Do not use `disableTlsVerification()` in production. |
| `E_USER_WARNING` with the text `TLS certificate verification is DISABLED` appears. | The code calls `disableTlsVerification()`, `disableVerifyPeer()` or `setVerifyHost(0)`. | Remove the call and configure a CA bundle instead. |
| No log files are created any more. | File logging is off by default. | Call `Logger::setLogPath()`, `Logger::setLogger()` or `Logger::enableLogging()`. |
| `TException`: `Logging is already enabled`. | `Logger::enableLogging()` was called while another logger was already set. | Call it once, or use `Logger::setLogPath()` instead. |
| Log entries are missing and the PHP error log shows `Tpay library: unable to write log entry (...)`. | The log file or directory is not writable, or an existing log file (for example created by another system user) cannot be changed to `0600`. | Let the PHP user own the log files, or remove the old file of the current day so that it is created again. |
| Card notifications are rejected with `Card notification - invalid checksum`. | `$cardVerificationCode` or `$cardHashAlg` differs from the merchant panel settings. | Correct both values. |
| Card notifications or `validateCardSign()` fail with `Invalid card field: ...`, `Missing card field: ...` or `Unexpected card field: ...`. | A field does not match `CardSign::FORMATS`, for example an order ID with unsupported characters or longer than 40 characters, or a field required or forbidden for the notification type is missing or present. | Use values in the formats listed in step 4 of the developer section. |
| A card sale, presale or card refund throws `Card API response - invalid checksum`, `Missing card field: ...` or `Card verification code is not configured`. | The response `sign` does not match `$cardVerificationCode` and `$cardHashAlg`, the code is empty, or the response lacks a field required for the `sign`. | Set `$cardVerificationCode` and `$cardHashAlg` to the values from the merchant panel. |
| A card request throws `Card API response - unexpected amount` (or `currency`, `sale_auth`, `cli_auth`, `sale_ref`), or `Missing status in Card API response`. | The response does not belong to this request, or a successful `sale()` / refund response has no `status`. | Call `setAmount()` and `setCurrency()` with the values of this payment before `registerSale()` or a refund, and pass the right sale auth code and client token. Do not process the payment as successful. |
| BLIK alias notifications fail with `Missing X-JWS-Signature header - BLIK alias notification rejected`. | The header does not reach PHP, or the request does not come from Tpay. | Configure the web server or proxy to forward `X-JWS-Signature`. |
| JWS verification fails with `Wrong x5u url`. | The handler expects production notifications but receives sandbox ones, or the other way round. | Use `setJwsProductionMode(false)` or pass `false` as `$productionMode` for the sandbox. |
| JWS verification fails with `Unable to download JWS certificate`. | The server cannot fetch the certificate over HTTPS from the Tpay host. | Allow outgoing HTTPS to `secure.tpay.com` / `secure.sandbox.tpay.com` and make sure PHP can open HTTPS URLs. |
| JWS verification fails with `Invalid Tpay CA certificate` or `JWS certificate is too large`. | The downloaded file is not a valid certificate or is larger than 64 KiB, for example an error page returned by a proxy. | Make sure outgoing HTTPS requests to the Tpay host are not intercepted or rewritten. |
| BLIK alias or transfer notifications fail with `Notification is not addressed to this merchant`. | The `id` in the notification differs from `$merchantId`. | Set `$merchantId` to the ID of the account that receives the notifications. |
| `getNotification()` or `verifyJwsSignature()` throws `Merchant id is not configured`. | The merchant ID was not passed. | Pass it as the fourth constructor argument or call `setMerchantId()`. |
| Transfer notifications fail with `Paid amount differs from transaction amount`, `Payment notification with error status rejected` or `Test mode notification rejected`. | The paid amount, `tr_error` or `test_mode` does not describe a complete production payment. | Check the payment in the merchant panel; see step 13 for the switches. |
| `PaymentSMS::doSmsRequest()` throws `SMS widget hash is not configured` or `SMS code is not issued for this service`. | The widget hash is not set, or the code comes from another widget. | Call `setExpectedTfHash()` with the hash of your widget. |
| `setOrderID()` throws `Invalid order_id`. | The order ID has characters outside `A-Z a-z 0-9 + / = _ . : # -` or more than 40 characters. | Pass an ID in this format, for example base64 of your order number. |
| `getNotification()` throws `Not recognised or invalid notification type` for card notifications. | `getNotification()` handles transfer notifications only. | Call `getCardNotification()` on an instance created with the card verification code and hash algorithm. |
| Notifications are rejected with `Request is not from secure server` behind a proxy or CDN. | `X-Forwarded-For` is ignored because the proxy address is not trusted. | Call `setTrustedProxies()` with your proxy addresses and `enableForwardedIPValidation()`. |
| `TException`: `Value of field "..." contains illegal characters` for a URL field. | The value is not an absolute `http://` or `https://` URL. | Pass a full URL. |
| Custom templates show unencoded output, or your scripts fail with the new jQuery. | Custom templates are not updated by the upgrade. | Copy the new templates again and use `Util::escapeHtml()` / `Util::escapeJs()` and `Util::sanitizeUrl()` for URLs; test your scripts with jQuery `3.7.1`. |
| A form `action` or a link in the bundled templates is empty. | The URL passed in the template data uses a scheme other than `http` or `https` or starts with `//`, so `Util::sanitizeUrl()` removed it. | Pass an `http://`, `https://` or relative URL. |

## Polski

### Podsumowanie

- **Zmiana niekompatybilna:** zapytania do API weryfikują teraz certyfikat TLS i nazwę hosta Tpay. Serwer bez działającego pakietu certyfikatów CA nie połączy się z API, dopóki nie wskażesz bibliotece takiego pakietu.
- **Zmiana niekompatybilna:** biblioteka domyślnie nie zapisuje plików logów. Logowanie do plików trzeba włączyć jawnie, a wrażliwe wartości są zastępowane tekstem `[REDACTED]`.
- **Zmiana niekompatybilna:** obsługa powiadomień jest bardziej rygorystyczna. `CardNotificationHandler::handleNotification()` weryfikuje `sign` powiadomienia, `BlikAliasNotificationHandler::checkAliasNotification()` wymaga poprawnego nagłówka `X-JWS-Signature`, `JWSVerifiedPaymentNotification::getNotification()` nie obsługuje już powiadomień kartowych i wymaga ID sprzedawcy, `BasicNotificationHandler::checkPayment()` wymaga poprawnego nagłówka `X-JWS-Signature` i sprawdza `tr_paid`, `tr_error` oraz `test_mode`, `PaymentSMS::doSmsRequest()` wymaga hasha Twojego widżetu SMS, a nagłówek `X-Forwarded-For` jest uwzględniany tylko dla serwerów proxy podanych w `setTrustedProxies()`.
- **Zmiana niekompatybilna:** podpisane odpowiedzi Card API (rejestracja sprzedaży, presale, sprzedaż i zwrot kartowy) muszą mieć poprawny `sign` obliczony z otrzymanych pól i muszą zgadzać się z wartościami zapytania, a wszystkie pola objęte kartowym `sign` muszą mieć ściśle określony format.
- **Zmiana zachowania:** komunikaty `TException` nie zawierają już ścieżki pliku i numeru linii, `CURLOPT_VERBOSE` jest domyślnie wyłączone, dołączone szablony kodują każdą wartość, a dołączone jQuery ma wersję `3.7.1` zamiast `3.2.1`.
- **Nowa wersja główna:** z powodu powyższych zmian niekompatybilnych to wydanie ma numer `3.0.0`. Ograniczenie Composera takie jak `^2.4` albo `~2.4` w Twoim `composer.json` go nie zainstaluje; ograniczenie trzeba jawnie zmienić na `^3.0`.
- Żadna istniejąca metoda publiczna nie została usunięta i żaden istniejący parametr się nie zmienił. Nowe parametry są opcjonalne. Wymagania PHP i Composera pozostały bez zmian.

### Wymagania

Wymagania zapisane w `composer.json` nie zmieniły się między wersjami `2.4.9` i `3.0.0`, poza minimalną wersją PHP uzgodnioną z `phpseclib` (`5.6.1`).

| Wymaganie | 2.4.9 | 3.0.0 |
|---|---|---|
| PHP | `>=5.6.0` | `>=5.6.1` |
| Rozszerzenia PHP | `ext-curl`, `ext-json` | `ext-curl`, `ext-json` |
| `phpseclib/phpseclib` | `^2 \|\| ^3` | `^2 \|\| ^3` |
| `psr/log` | `^1 \|\| ^2 \|\| ^3` | `^1 \|\| ^2 \|\| ^3` |
| Dołączone jQuery (`src/View/JS/jquery.min.js`) | `3.2.1` | `3.7.1` |

Dwa warunki środowiskowe mają teraz większe znaczenie:

- Serwer musi mieć pakiet certyfikatów CA, z którego może korzystać cURL, ponieważ weryfikacja TLS jest włączona.
- Jeśli odbierasz powiadomienia o przelewach lub aliasów BLIK albo używasz `JWSVerifiedPaymentNotification`, serwer WWW musi przekazywać do PHP nagłówek `X-JWS-Signature`. Serwer musi też móc pobrać przez HTTPS certyfikaty podpisujące z adresu `https://secure.tpay.com/x509/` (dla sandboxa `https://secure.sandbox.tpay.com/x509/`).

### Zanim zaczniesz

1. Wykonaj kopię zapasową kodu aplikacji oraz katalogu z biblioteką (`vendor/tpay-com/tpay-php` albo kopia zainstalowana ręcznie).
2. Zachowaj dotychczasowe pliki logów z katalogu `src/Logs` biblioteki, jeśli są Ci potrzebne. Wersja `3.0.0` nie będzie tam zapisywać, dopóki tego nie włączysz.
3. Zanotuj, z których funkcji korzysta Twoja integracja: powiadomienia o przelewach (`BasicNotificationHandler::checkPayment()`), powiadomienia kartowe (`CardNotificationHandler::handleNotification()`), powiadomienia aliasów BLIK (`BlikAliasNotificationHandler::checkAliasNotification()`), powiadomienia weryfikowane podpisem JWS (`JWSVerifiedPaymentNotification`), szablony biblioteki oraz własne szablony ustawione przez `Util::$customTemplateDirectory`.
4. Przygotuj poniższe dane. Wszystkie pochodzą z Panelu Sprzedawcy Tpay i działająca integracja na `2.4.9` już ich używa:
   - ID sprzedawcy i kod bezpieczeństwa sprzedawcy (`$merchantId`, `$merchantSecret`),
   - klucz API kart, hasło API kart, kod weryfikacyjny kart oraz algorytm skrótu kart (`$cardApiKey`, `$cardApiPass`, `$cardVerificationCode`, `$cardHashAlg`).
5. Jeśli sklep działa za reverse proxy lub CDN, zbierz adresy IP albo zakresy CIDR **swoich** serwerów proxy.
6. Ustal ścieżkę do pliku z pakietem certyfikatów CA na serwerze (na przykład `cacert.pem`), na wypadek gdyby cURL nie miał pakietu domyślnego.
7. Wybierz katalog logów poza katalogiem publicznym serwera WWW albo zdecyduj, która implementacja `Psr\Log\LoggerInterface` będzie odbierać logi biblioteki.
8. Sprawdź ograniczenie wersji `tpay-com/tpay-php` w swoim `composer.json`. `3.0.0` to nowa wersja główna, więc ograniczenie takie jak `^2.4` albo `~2.4` nie pobierze jej przez `composer update`; trzeba je zmienić na `^3.0` (patrz krok 2 w sekcji dla właścicieli sklepów).
9. Przeprowadź aktualizację najpierw na środowisku testowym i wykonaj kontrole z sekcji [Sprawdzenie aktualizacji](#sprawdzenie-aktualizacji) na sandboxie Tpay.

### Kroki dla właścicieli sklepów i administratorów

Ten pakiet jest biblioteką, więc większość pracy wykonuje programista. Poniższe kroki dotyczą serwera.

1. Włącz w sklepie tryb konserwacji albo wybierz porę o małym ruchu.
2. Zaktualizuj bibliotekę. `3.0.0` to nowa wersja główna, więc samo `composer update` jej nie zainstaluje, dopóki `composer.json` dopuszcza tylko wersje `2.x`. Przy instalacji przez Composera uruchom poniższe polecenie; zmienia ono ograniczenie na `^3.0`:
   ```console
   composer require tpay-com/tpay-php:^3.0
   ```
   Przy instalacji ręcznej zastąp cały katalog biblioteki plikami wersji `3.0.0`.
3. Jeśli zasoby z katalogu `src/View` biblioteki (JavaScript, style, obrazy) zostały skopiowane do katalogu publicznego, skopiuj je ponownie z nowej wersji, aby serwowany był nowy plik `jquery.min.js`.
4. Upewnij się, że serwer ma pakiet certyfikatów CA dla cURL. Jeśli go nie ma, przekaż programiście ścieżkę do pliku z takim pakietem (patrz krok 1 w sekcji dla programistów).
5. Upewnij się, że serwer WWW i każde proxy przed nim przekazują do PHP nagłówek `X-JWS-Signature`.
6. Zezwól na wychodzące połączenia HTTPS z serwera do `secure.tpay.com` (oraz `secure.sandbox.tpay.com`, jeśli korzystasz z sandboxa).
7. Jeśli ma być używane logowanie do plików, utwórz katalog logów poza katalogiem publicznym i nadaj użytkownikowi PHP prawo zapisu.
8. Jeśli na serwerze NGINX nadal ma być używane logowanie do katalogu `src/Logs` biblioteki, dodaj regułę blokującą dostęp HTTP do tego katalogu. Katalog zawiera pliki `.htaccess` (Apache) i `web.config` (IIS), a NGINX ignoruje oba.
9. Usuń albo przenieś stare pliki logów z katalogu `src/Logs` biblioteki, jeśli jest on dostępny z sieci.
10. Wyłącz tryb konserwacji, gdy kontrole z sekcji [Sprawdzenie aktualizacji](#sprawdzenie-aktualizacji) zakończą się powodzeniem.

### Kroki dla programistów i integratorów

#### 1. Weryfikacja TLS zapytań do API jest włączona

- **Co się zmieniło:** `CURLOPT_SSL_VERIFYPEER` ma teraz wartość `true`, a `CURLOPT_SSL_VERIFYHOST` wartość `2`. W `2.4.9` obie kontrole były wyłączone.
- **Kogo dotyczy:** każdej integracji, która wywołuje API Tpay z serwera bez działającego pakietu certyfikatów CA.
- **Co zrobić:** ustaw pakiet CA na obiekcie wykonującym zapytanie. Każda klasa dziedzicząca po `ObjectsHelper` (wszystkie klasy API, formularzy i powiadomień) ma metodę `setCurlCaInfo()` i właściwość `$curlCaInfo`.

```php
// przed (2.4.9): brak konfiguracji, certyfikat nie był weryfikowany

// po (3.0.0), tylko gdy cURL nie ma domyślnego pakietu CA
$this->setCurlCaInfo('/path/to/cacert.pem');
```

Metoda `disableTlsVerification()` (lub `$disableTlsVerification = true`) wyłącza obie kontrole. Jest to niebezpieczne, przy każdym zapytaniu zapisuje ostrzeżenie w logu i zgłasza `E_USER_WARNING`, dlatego nie wolno jej używać na produkcji.

#### 2. Domyślnie nie powstaje żaden plik logu

- **Co się zmieniło:** `Logger::getLogger()` zwraca `Psr\Log\NullLogger`, dopóki nie skonfigurujesz loggera. W `2.4.9` biblioteka zapisywała dzienne pliki w swoim katalogu `src/Logs`. Pliki logów są teraz tworzone z uprawnieniami `0600`, a istniejący plik logu z innymi uprawnieniami jest przed zapisem zmieniany na `0600`. Jeśli uprawnień nie da się zmienić (poza Windows), wpis nie jest zapisywany, a do `error_log` PHP trafia `Tpay library: unable to write log entry (...)`. Wartości kluczy wymienionych w `Util::SENSITIVE_LOG_KEYS` są zastępowane tekstem `[REDACTED]`.
- **Kogo dotyczy:** wszystkich, którzy polegali na domyślnych plikach logów, oraz wszystkich, którzy odczytują z logów hasła API, tokeny kart, adresy e-mail i podobne wartości.
- **Co zrobić:** wybierz jedną z poniższych opcji.

```php
use Tpay\OriginApi\Utilities\Logger;

// opcja A (zalecana): własny logger PSR-3
Logger::setLogger($yourPsrLogger);

// opcja B: dzienne pliki w katalogu poza katalogiem publicznym
Logger::setLogPath('/var/log/tpay/');

// opcja C: lokalizacja z 2.4.9 (katalog src/Logs biblioteki)
Logger::enableLogging();
```

Właściwość `Util::$customLogPatch` nadal włącza logowanie do plików we wskazanym katalogu. `Logger::disableLogging()` albo `Util::$loggingEnabled = false` wyłącza całe logowanie. `Logger::enableLogging()` rzuca `TException` z komunikatem `Logging is already enabled`, gdy inny logger jest już ustawiony.

#### 3. Powiadomienia kartowe: `sign` jest weryfikowany wewnątrz `handleNotification()`

- **Co się zmieniło:** `CardNotificationHandler::handleNotification()` wywołuje teraz `validateCardNotificationSign($_POST)`, zanim wypisze potwierdzenie dla Tpay. W `2.4.9` potwierdzała powiadomienie już po sprawdzeniu adresu IP i pól.
- **Kogo dotyczy:** każdej integracji odbierającej powiadomienia kartowe przez `CardNotificationHandler`.
- **Co zrobić:** upewnij się, że `$cardVerificationCode` i `$cardHashAlg` mają wartości z Panelu Sprzedawcy. Błędna wartość powoduje teraz odrzucenie każdego powiadomienia z komunikatem `Card notification - invalid checksum`. Twój kod nie wymaga zmian; dodatkowe wywołanie `validateCardSign()` pokazane w `examples/CardNotification.php` nadal działa.

```php
final class CardNotification extends \Tpay\OriginApi\Notifications\CardNotificationHandler
{
    public function __construct()
    {
        $this->cardApiKey = 'your card API key';
        $this->cardApiPass = 'your card API password';
        $this->cardVerificationCode = 'your card verification code';
        $this->cardHashAlg = 'sha512'; // algorytm ustawiony w Panelu Sprzedawcy
        parent::__construct();
    }
}

$notification = (new CardNotification())->handleNotification();
```

#### 4. Ścisłe formaty pól objętych kartowym `sign`

- **Co się zmieniło:** nowa klasa `Tpay\OriginApi\Utilities\CardSign` sprawdza każde pole przed porównaniem `sign`. Dotyczy to powiadomień kartowych, odpowiedzi Card API oraz argumentów metody `PaymentCard::validateCardSign()`. `sign` jest porównywany bez rozróżniania wielkości liter i w stałym czasie.
- **Kogo dotyczy:** integracji wywołujących `validateCardSign()` z wartościami w innym formacie oraz sklepów, których identyfikatory zamówień nie pasują do formatu `order_id`. `CardOptions::setOrderID()` rzuca dla takiego identyfikatora `TException` (`Invalid order_id: ...`), więc karta nie zostanie z nim obciążona.
- **Co zrobić:** porównaj swoje wartości z `CardSign::FORMATS`:

| Pole | Akceptowana wartość |
|---|---|
| `type` | `sale`, `refund` albo `deregister` |
| `test_mode` | `0`, `1` albo brak |
| `sale_auth`, `sale_ref`, `cli_auth` | 40 małych znaków szesnastkowych albo `t` i 39 małych znaków szesnastkowych (tryb testowy) |
| `order_id` | od 1 do 40 znaków spośród `A-Z a-z 0-9 + / = _ . : # -` |
| `card` | `****1234` albo `1234****` |
| `currency` | 3 cyfry albo 1-2 cyfry bez zera wiodącego dla kodów poniżej 100 (`036` lub `36` dla AUD); z zapytaniem porównywany jako kod 3-cyfrowy |
| `amount` | cyfry bez zer wiodących, opcjonalnie kropka i najwyżej 2 cyfry po niej |
| `date` | `RRRR-MM-DD GG:MM:SS` |
| `status` | `correct`, `declined` albo `done` |

`sign` powiadomienia kartowego jest sprawdzany z pól `type + test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status + reason` oraz kodu weryfikacyjnego kart. Wymagane pola zależą od typu powiadomienia:

| `type` powiadomienia | Pola wymagane | Pola, których nie może być |
|---|---|---|
| `sale` | `sale_auth`, `order_id`, `card`, `currency`, `amount`, `date`, `status` | `sale_ref` |
| `refund` | `sale_auth`, `order_id`, `card`, `currency`, `amount`, `date`, `status` | brak |
| `deregister` | `cli_auth`, `date` | `sale_auth`, `sale_ref`, `order_id`, `card`, `currency`, `amount`, `status`, `reason` |

W powiadomieniach weryfikowanych przez `JWSVerifiedPaymentNotification::getCardNotification()` pole `order_id` jest opcjonalne, a `card` i `date` są opcjonalne, gdy `status` ma wartość `declined`.

Wartość w innym formacie powoduje `TException` z komunikatem zaczynającym się od `Invalid card field:` albo `Missing card field:`. Pole, którego nie może być, powoduje komunikat `Unexpected card field:`.

#### 5. Odpowiedzi Card API są weryfikowane

- **Co się zmieniło:** `CardApi` wykonuje teraz `verifyCardApiResponse()` na odpowiedziach `registerSale()`, `presale()` i `sale()`, a `CardRefunds::refund()` także weryfikuje swoją odpowiedź. Odpowiedź zawierająca `status` musi zawierać poprawny `sign` obliczony z pól otrzymanych w odpowiedzi (`test_mode + sale_auth + sale_ref + order_id + cli_auth + card + currency + amount + date + status + reason` oraz kod weryfikacyjny kart). Pola `sale_auth`, `currency`, `amount` i `status` są wymagane, a `date` także wtedy, gdy `status` ma wartość `correct`. Udana odpowiedź bez `status`, która zawiera `sale_auth` (na przykład z `presale()`), musi mieć krótki `sign`: `hash(sale_auth + kod weryfikacyjny)`. Po sprawdzeniu `sign` wartości znane z zapytania są porównywane z odpowiedzią: `amount` i `currency` dla `registerSale()`, `sale_auth` i `cli_auth` dla `sale()` oraz kod autoryzacji sprzedaży (jako `sale_ref`), `cli_auth`, `amount` i `currency` dla zwrotu, jeśli zostały wysłane. Udana odpowiedź `sale()` albo zwrotu bez `status` jest odrzucana. Pole `3ds_url` w odpowiedzi musi być adresem `https` na hoście Card API. Pusty `$cardVerificationCode` powoduje odrzucenie każdej podpisanej odpowiedzi.
- **Kogo dotyczy:** integracji wykonujących zapytania sprzedaży, presale albo zwrotu kartą.
- **Co zrobić:** upewnij się, że `$cardVerificationCode` i `$cardHashAlg` mają wartości z Panelu Sprzedawcy, przed `registerSale()` ustaw na obiekcie kwotę i walutę, tak jak w przykładach, i przechwytuj `TException`.

```php
try {
    $response = $this
        ->setAmount('12.50')
        ->setCurrency(985)
        ->registerSale($clientName, $clientEmail, $description);
} catch (\Tpay\OriginApi\Utilities\TException $e) {
    // np. 'Card API response - invalid checksum', 'Card API response - unexpected amount'
    // albo 'Card API response - invalid 3ds_url'
}
```

#### 6. Powiadomienia aliasów BLIK wymagają podpisu JWS

- **Co się zmieniło:** `BlikAliasNotificationHandler::checkAliasNotification()` odrzuca każde żądanie bez poprawnego nagłówka `X-JWS-Signature`. Adres IP serwera i pole `md5sum` nie są już sprawdzane, a `disableValidationServerIP()` nie ma wpływu na tę klasę. Pola są odczytywane z podpisanego ciała żądania, a nie z `$_POST`. Pole `id` musi być równe skonfigurowanemu `$merchantId`.
- **Kogo dotyczy:** każdej integracji odbierającej powiadomienia aliasów BLIK.
- **Co zrobić:** ustaw `$merchantId` i `$merchantSecret`, przy testach na sandboxie wywołaj `setJwsProductionMode(false)` i upewnij się, że nagłówek dociera do PHP.

```php
final class BlikAliasNotification extends \Tpay\OriginApi\Notifications\BlikAliasNotificationHandler
{
    public function __construct()
    {
        $this->merchantId = 1010;
        $this->merchantSecret = 'your security code';
        parent::__construct();
    }
}

$handler = new BlikAliasNotification();
$handler->setJwsProductionMode(false); // tylko sandbox; na produkcji pomiń
$notification = $handler->checkAliasNotification();
```

#### 7. `JWSVerifiedPaymentNotification`: powiadomienia kartowe wymagają `getCardNotification()`

- **Co się zmieniło:** `getNotification()` obsługuje wyłącznie powiadomienia o przelewach. W `2.4.9` metoda przechodziła na ścieżkę kartową, gdy żądanie zawierało pole `card`. `getCardNotification()` weryfikuje teraz także kartowy `sign`, dlatego konstruktor ma nowe, opcjonalne parametry: `__construct($merchantSecret, $productionMode = true, $cardHashAlg = 'sha1', $merchantId = null)`. `getNotification()` i `verifyJwsSignature()` wymagają ID sprzedawcy (w konstruktorze albo przez `setMerchantId()`) i odrzucają powiadomienie z innym `id`, bo podpis JWS potwierdza tylko, że powiadomienie pochodzi od Tpay, a nie do którego konta jest adresowane. `getNotification()` odrzuca też pusty kod bezpieczeństwa, a `verifyJwsSignature()` sprawdza ochronę przed powtórzeniem tak jak pozostałe metody. W obu metodach najpierw weryfikowany jest podpis JWS, a pola są odczytywane wyłącznie z podpisanego ciała żądania (obiekt JSON, w przeciwnym razie `application/x-www-form-urlencoded`). Puste ciało i `multipart/form-data` są odrzucane. `getCardNotification()` przyjmuje też powiadomienia `deregister` i nie wymaga już `order_id`, a w powiadomieniach `declined` także `card` i `date` (patrz krok 4). Pobierane certyfikaty mają limit 64 KiB, a zweryfikowane certyfikaty są przechowywane w pamięci procesu PHP przez maksymalnie dwie godziny.
- **Kogo dotyczy:** integracji, które przekazywały powiadomienia kartowe do `getNotification()`, oraz kodu, który nadpisuje `checkJwsSignature()` albo czyta `$_POST` wokół tej klasy.
- **Co zrobić:** używaj osobnej instancji dla każdego typu powiadomienia.

```php
use Tpay\OriginApi\Webhook\JWSVerifiedPaymentNotification;

// przed (2.4.9): jedno wywołanie dla obu typów
$notification = (new JWSVerifiedPaymentNotification($securityCode, true))->getNotification();

// po (3.0.0): powiadomienia o przelewach, powiązane z Twoim ID sprzedawcy
$notification = (new JWSVerifiedPaymentNotification($securityCode, true, 'sha1', $merchantId))->getNotification();

// po (3.0.0): powiadomienia kartowe
$notification = (new JWSVerifiedPaymentNotification($cardVerificationCode, true, 'sha512'))
    ->getCardNotification();
```

Jeśli nadpisujesz `getRequestBody()`, metoda musi zwracać surowe, podpisane ciało żądania.

#### 8. Nagłówek `X-Forwarded-For` jest brany pod uwagę tylko dla Twoich serwerów proxy

- **Co się zmieniło:** po wywołaniu `enableForwardedIPValidation()` nagłówek `X-Forwarded-For` jest używany tylko wtedy, gdy `REMOTE_ADDR` pasuje do adresu przekazanego do `setTrustedProxies()`. W `2.4.9` nagłówek był akceptowany od dowolnego nadawcy.
- **Kogo dotyczy:** sklepów za reverse proxy lub CDN, które wywołują `enableForwardedIPValidation()` w klasach dziedziczących po `BasicNotificationHandler` albo `CardNotificationHandler`.
- **Co zrobić:** przekaż adresy swoich serwerów proxy (IP albo CIDR, IPv4 albo IPv6).

```php
// przed (2.4.9)
$this->enableForwardedIPValidation();

// po (3.0.0)
$this->setTrustedProxies(['203.0.113.10', '10.0.0.0/8']);
$this->enableForwardedIPValidation();
```

#### 9. Komunikaty `TException`

- **Co się zmieniło:** `getMessage()` zwraca `<kod> : <komunikat>`. Z komunikatu usunięto końcówkę ` in file <ścieżka> line: <numer>`; plik i linia są nadal dostępne przez `getFile()` i `getLine()` oraz trafiają do logu biblioteki. Komunikaty walidacji nie zawierają już odrzuconej wartości. Drugi argument konstruktora jest teraz przekazywany do `Exception`, więc zwraca go `getCode()`.
- **Kogo dotyczy:** kodu, który analizuje treść komunikatów wyjątków.
- **Co zrobić:** porównuj z nową treścią albo użyj `getCode()`.

#### 10. Szablony, kodowanie danych wyjściowych i jQuery

- **Co się zmieniło:** szablony z `src/View/Templates` kodują wszystkie wartości nowymi metodami `Util::escapeHtml()` i `Util::escapeJs()`. Adresy URL (`action_url`, `regulation_url`, `static_files_url`, `payment_redirect_path`, `actionPath`) przechodzą najpierw przez nową metodę `Util::sanitizeUrl()`, która zwraca pusty napis dla każdego schematu innego niż `http` i `https` (na przykład `javascript:`) oraz dla adresów bez schematu (`//host/...`); ścieżki względne pozostają bez zmian. `gate.php` ładuje jQuery i skrypty kart tylko wtedy, gdy nie ma ich jeszcze na stronie. Szablony wyboru banku budują listę banków metodami DOM i pokazują logo tylko wtedy, gdy jego adres jest adresem `https` w domenie `tpay.com`. Plik `src/View/JS/jquery.min.js` to jQuery `3.7.1`. Gdy `Util::$libraryPath` nie jest ustawione, adres plików statycznych jest budowany wyłącznie ze ścieżki z `REQUEST_URI`.
- **Kogo dotyczy:** integracji z własnymi szablonami (`Util::$customTemplateDirectory`), integracji przekazujących gotowy HTML w danych szablonu oraz stron, które używają dołączonego jQuery we własnych skryptach.
- **Co zrobić:**
  1. Ustaw `Util::$libraryPath` na publiczny adres URL katalogu `src/` biblioteki.
  2. Skopiuj ponownie nowe szablony do własnego katalogu szablonów i nanieś swoje zmiany albo dodaj kodowanie we własnych szablonach:
     ```php
     <form action="<?php echo Tpay\OriginApi\Utilities\Util::escapeHtml(Tpay\OriginApi\Utilities\Util::sanitizeUrl($data['action_url'])); ?>" method="post">
     <script>alert(<?php echo Tpay\OriginApi\Utilities\Util::escapeJs($lang->get('acceptance_is_required')); ?>);</script>
     ```
     `Util::escapeJs()` zwraca kompletny literał tekstowy JavaScript razem z cudzysłowami.
  3. Przetestuj własne skrypty zależne od dołączonego jQuery z wersją `3.7.1`.

#### 11. Mniejsze zmiany zachowania

1. `CURLOPT_VERBOSE` jest domyślnie wyłączone. Metodę `enableVerbose()` na obiekcie `Curl` wywołuj wyłącznie przy lokalnej diagnostyce.
2. Pola sprawdzane filtrem `url` muszą być bezwzględnymi adresami zaczynającymi się od `http://` albo `https://`. W `2.4.9` przechodziła każda wartość zawierająca `http:` albo `https:`.
3. Filtr `phone` usuwa teraz każdy znak inny niż cyfry, `+` i spacja.
4. Kody krajów są akceptowane także małymi literami.
5. `Curl::setPostData()` dekoduje napis JSON przed wysłaniem pól.
6. `Util::parseTemplate()` używa własnego, zagnieżdżonego bufora wyjścia i nie czyści ani nie wypisuje ponownie treści zbuforowanej przez kod wywołujący.
7. `BasicNotificationHandler::checkPayment()` sprawdza adres IP nadawcy przed `md5sum`. Zwracane dane i sygnatura metody nie uległy zmianie.
8. `setTransactionID()` przyjmuje tylko ID transakcji zaczynające się od `TR-`, a `Util::parseTemplate()` tylko nazwy szablonów złożone z `A-Z a-z 0-9 _ -`.
9. `CardRefunds::refund()` odrzuca `sale_auth` o długości innej niż 40 znaków.

#### 12. Opcjonalnie: ochrona przed powtórzonymi powiadomieniami

Zaimplementuj `Tpay\OriginApi\Webhook\NotificationReplayGuardInterface` (`isProcessed($fingerprint)`, `markProcessed($fingerprint)`) w oparciu o wspólny, trwały magazyn danych i przekaż implementację przez `setReplayGuard()`. Przy `JWSVerifiedPaymentNotification` wywołaj `markNotificationProcessed()` po przetworzeniu powiadomienia. `BlikAliasNotificationHandler` oznacza powiadomienie samodzielnie po wypisaniu `TRUE`. Powtórzone powiadomienie powoduje `TException` z kodem `409` (`NotificationReplayGuardInterface::REPLAY_ERROR_CODE`).

#### 13. Powiadomienia o przelewach: JWS i pola spoza `md5sum`

- **Co się zmieniło:** `BasicNotificationHandler::checkPayment()` wymaga poprawnego nagłówka `X-JWS-Signature` i odrzuca powiadomienia bez niego (pola są odczytywane z podpisanego ciała, a `md5sum` i `id` są sprawdzane względem Twojego konta). `md5sum` nie obejmuje `tr_status`, `tr_paid`, `tr_error` i `test_mode`, dlatego powiadomienie `TRUE` / `PAID` musi mieć `tr_paid` równe `tr_amount` i `tr_error` równe `none`, a `test_mode = 1` jest odrzucany w trybie produkcyjnym. Powiadomienie trafia do logu dopiero po weryfikacji, a ID transakcji jest ustawiane dopiero po sprawdzeniu `md5sum`.
- **Kogo dotyczy:** sklepów odbierających powiadomienia z sandboxa, akceptujących nadpłaty lub dopłaty albo przetwarzających powiadomienia w trybie testowym.
- **Co zrobić:**
  ```php
  $handler->setJwsProductionMode(false);  // powiadomienia z sandboxa (tam test_mode jest akceptowany)
  $handler->setStrictPaymentCheck(false); // tylko jeśli sklep sam obsługuje overpay / surcharge
  $handler->setAllowTestMode(true);       // tylko dla integracji testowych
  ```

#### 14. Kody SMS: `PaymentSMS` wymaga hasha Twojego widżetu

- **Co się zmieniło:** `doSmsRequest()` sprawdza kod względem hasha (`tfHash`) Twojego widżetu SMS ustawionego przez `setExpectedTfHash()`, a nie hasha przesłanego przez przeglądarkę. Przesłany hash innego widżetu jest odrzucany, a za poprawny kod uznawany jest tylko status `1` zwrócony przez Tpay (`-1` i inne wartości nie są już traktowane jako poprawne).
- **Kogo dotyczy:** każdej integracji korzystającej z `PaymentSMS`.
- **Co zrobić:** przed `doSmsRequest()` wywołaj `setExpectedTfHash('<hash Twojego widżetu z panelu sprzedawcy>')`.

### Sprawdzenie aktualizacji

- [ ] Na sandboxie da się utworzyć płatność przelewem, a płacący jest przekierowywany do Tpay.
- [ ] Powiadomienie o przelewie jest przyjmowane: `checkPayment()` zwraca dane powiadomienia, a treścią odpowiedzi jest `TRUE`.
- [ ] Płatność kartą na sandboxie kończy się powodzeniem, a powiadomienie kartowe jest przyjmowane: `handleNotification()` zwraca dane, a treścią odpowiedzi jest `{"result":"1"}`.
- [ ] Powiadomienie kartowe ze zmienionym `sign` jest odrzucane z komunikatem `Card notification - invalid checksum`.
- [ ] Powiadomienie aliasu BLIK z sandboxa jest przyjmowane po wywołaniu `setJwsProductionMode(false)`, a żądanie bez nagłówka `X-JWS-Signature` jest odrzucane.
- [ ] Zapytanie o zwrot zwraca odpowiedź o powodzeniu.
- [ ] Formularze płatności wyświetlają się poprawnie, lista banków się ładuje, a konsola przeglądarki nie pokazuje błędów JavaScript na formularzu karty.
- [ ] Wpisy logów pojawiają się w skonfigurowanym loggerze lub katalogu i zawierają `[REDACTED]` zamiast haseł, tokenów kart i danych płacącego.
- [ ] W katalogu `src/Logs` biblioteki nie pojawia się nowy plik logu, chyba że wywołano `Logger::enableLogging()`.
- [ ] Log błędów PHP nie zawiera `E_USER_WARNING` o wyłączonej weryfikacji certyfikatu TLS.

### Wycofanie zmian

1. Włącz w sklepie tryb konserwacji.
2. Przywróć poprzednią wersję biblioteki:
   ```console
   composer require tpay-com/tpay-php:2.4.9
   ```
   Przy instalacji ręcznej przywróć katalog biblioteki z kopii zapasowej.
3. Usuń wywołania metod, których nie ma w `2.4.9`: `setTrustedProxies()`, `setCurlCaInfo()`, `disableTlsVerification()`, `enableTlsVerification()`, `setJwsProductionMode()`, `setReplayGuard()`, `markNotificationProcessed()`, `Util::escapeHtml()`, `Util::escapeJs()`, `Util::sanitizeUrl()` oraz trzeci argument konstruktora `JWSVerifiedPaymentNotification`.
4. Przywróć z kopii zapasowej poprzednie własne szablony i publiczne kopie zasobów biblioteki.
5. Wyłącz tryb konserwacji i powtórz płatność testową.

Aktualizacja nie zmienia schematu bazy danych ani zapisanych danych, więc nie ma czego migrować wstecz. Wersja `2.4.9` ponownie zapisuje pliki logów w katalogu `src/Logs` biblioteki; zabezpiecz ten katalog przed dostępem przez HTTP.

### Rozwiązywanie problemów

| Objaw | Przyczyna | Rozwiązanie |
|---|---|---|
| Zaraz po aktualizacji wywołania API kończą się błędem certyfikatu cURL. | Weryfikacja TLS jest włączona, a cURL nie znajduje pakietu CA. | Wywołaj `setCurlCaInfo('/path/to/cacert.pem')` albo zainstaluj systemowy pakiet CA. Nie używaj `disableTlsVerification()` na produkcji. |
| Pojawia się `E_USER_WARNING` z tekstem `TLS certificate verification is DISABLED`. | Kod wywołuje `disableTlsVerification()`, `disableVerifyPeer()` albo `setVerifyHost(0)`. | Usuń to wywołanie i skonfiguruj pakiet CA. |
| Pliki logów przestały powstawać. | Logowanie do plików jest domyślnie wyłączone. | Wywołaj `Logger::setLogPath()`, `Logger::setLogger()` albo `Logger::enableLogging()`. |
| `TException`: `Logging is already enabled`. | `Logger::enableLogging()` wywołano, gdy inny logger był już ustawiony. | Wywołaj tę metodę raz albo użyj `Logger::setLogPath()`. |
| Brakuje wpisów w logu, a log błędów PHP zawiera `Tpay library: unable to write log entry (...)`. | Plik lub katalog logów nie jest zapisywalny albo istniejącego pliku logu (na przykład utworzonego przez innego użytkownika systemu) nie da się zmienić na `0600`. | Nadaj użytkownikowi PHP własność plików logów albo usuń stary plik z bieżącego dnia, aby powstał ponownie. |
| Powiadomienia kartowe są odrzucane z komunikatem `Card notification - invalid checksum`. | `$cardVerificationCode` albo `$cardHashAlg` różni się od ustawień w Panelu Sprzedawcy. | Popraw obie wartości. |
| Powiadomienia kartowe albo `validateCardSign()` kończą się błędem `Invalid card field: ...`, `Missing card field: ...` lub `Unexpected card field: ...`. | Pole nie pasuje do `CardSign::FORMATS`, na przykład identyfikator zamówienia zawiera nieobsługiwane znaki albo ma ponad 40 znaków, albo brakuje pola wymaganego dla danego typu powiadomienia lub występuje pole niedozwolone. | Używaj wartości w formatach z kroku 4 sekcji dla programistów. |
| Sprzedaż, presale albo zwrot kartą rzuca `Card API response - invalid checksum`, `Missing card field: ...` albo `Card verification code is not configured`. | `sign` odpowiedzi nie zgadza się z `$cardVerificationCode` i `$cardHashAlg`, kod jest pusty albo w odpowiedzi brakuje pola wymaganego do `sign`. | Ustaw `$cardVerificationCode` i `$cardHashAlg` na wartości z Panelu Sprzedawcy. |
| Zapytanie kartowe rzuca `Card API response - unexpected amount` (albo `currency`, `sale_auth`, `cli_auth`, `sale_ref`) lub `Missing status in Card API response`. | Odpowiedź nie dotyczy tego zapytania albo udana odpowiedź `sale()` lub zwrotu nie zawiera `status`. | Przed `registerSale()` albo zwrotem wywołaj `setAmount()` i `setCurrency()` z wartościami tej płatności i przekaż właściwy kod autoryzacji sprzedaży oraz token klienta. Nie traktuj płatności jako udanej. |
| Powiadomienia aliasów BLIK kończą się błędem `Missing X-JWS-Signature header - BLIK alias notification rejected`. | Nagłówek nie dociera do PHP albo żądanie nie pochodzi z Tpay. | Skonfiguruj serwer WWW lub proxy tak, aby przekazywały `X-JWS-Signature`. |
| Weryfikacja JWS kończy się błędem `Wrong x5u url`. | Klasa oczekuje powiadomień produkcyjnych, a otrzymuje powiadomienia z sandboxa, albo odwrotnie. | Użyj `setJwsProductionMode(false)` albo przekaż `false` jako `$productionMode` dla sandboxa. |
| Weryfikacja JWS kończy się błędem `Unable to download JWS certificate`. | Serwer nie może pobrać certyfikatu przez HTTPS z hosta Tpay. | Zezwól na wychodzący ruch HTTPS do `secure.tpay.com` / `secure.sandbox.tpay.com` i upewnij się, że PHP może otwierać adresy HTTPS. |
| Weryfikacja JWS kończy się błędem `Invalid Tpay CA certificate` albo `JWS certificate is too large`. | Pobrany plik nie jest poprawnym certyfikatem albo ma ponad 64 KiB, na przykład jest to strona błędu zwrócona przez proxy. | Upewnij się, że wychodzące zapytania HTTPS do hosta Tpay nie są przechwytywane ani modyfikowane. |
| Powiadomienia aliasów BLIK lub przelewów kończą się błędem `Notification is not addressed to this merchant`. | `id` w powiadomieniu różni się od `$merchantId`. | Ustaw `$merchantId` na ID konta, które otrzymuje powiadomienia. |
| `getNotification()` lub `verifyJwsSignature()` rzuca `Merchant id is not configured`. | Nie przekazano ID sprzedawcy. | Przekaż je jako czwarty argument konstruktora albo wywołaj `setMerchantId()`. |
| Powiadomienia o przelewach kończą się błędem `Paid amount differs from transaction amount`, `Payment notification with error status rejected` lub `Test mode notification rejected`. | Zapłacona kwota, `tr_error` lub `test_mode` nie opisuje pełnej płatności produkcyjnej. | Sprawdź płatność w panelu sprzedawcy; przełączniki opisuje krok 13. |
| `PaymentSMS::doSmsRequest()` rzuca `SMS widget hash is not configured` lub `SMS code is not issued for this service`. | Hash widżetu nie jest ustawiony albo kod pochodzi z innego widżetu. | Wywołaj `setExpectedTfHash()` z hashem swojego widżetu. |
| `setOrderID()` rzuca `Invalid order_id`. | Identyfikator zamówienia zawiera znaki spoza `A-Z a-z 0-9 + / = _ . : # -` albo ma więcej niż 40 znaków. | Przekaż identyfikator w tym formacie, np. base64 numeru zamówienia. |
| `getNotification()` rzuca `Not recognised or invalid notification type` dla powiadomień kartowych. | `getNotification()` obsługuje wyłącznie powiadomienia o przelewach. | Wywołaj `getCardNotification()` na instancji utworzonej z kodem weryfikacyjnym kart i algorytmem skrótu. |
| Za proxy lub CDN powiadomienia są odrzucane z komunikatem `Request is not from secure server`. | `X-Forwarded-For` jest ignorowany, bo adres proxy nie jest zaufany. | Wywołaj `setTrustedProxies()` z adresami swoich proxy oraz `enableForwardedIPValidation()`. |
| `TException`: `Value of field "..." contains illegal characters` dla pola z adresem URL. | Wartość nie jest bezwzględnym adresem `http://` albo `https://`. | Przekaż pełny adres URL. |
| Własne szablony wypisują niezakodowane dane albo Twoje skrypty nie działają z nowym jQuery. | Aktualizacja nie zmienia własnych szablonów. | Skopiuj ponownie nowe szablony i użyj `Util::escapeHtml()` / `Util::escapeJs()` oraz `Util::sanitizeUrl()` dla adresów URL; przetestuj skrypty z jQuery `3.7.1`. |
| Atrybut `action` formularza albo link w dołączonych szablonach jest pusty. | Adres URL przekazany w danych szablonu używa schematu innego niż `http` lub `https` albo zaczyna się od `//`, więc `Util::sanitizeUrl()` go usunął. | Przekaż adres `http://`, `https://` albo względny. |
