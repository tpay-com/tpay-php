# Tpay

Biblioteka dla wszystkich metod płatności dostępnych w [Tpay](https://docs.tpay.com/).

[![Najnowsza stabilna wersja](https://img.shields.io/packagist/v/tpay-com/tpay-php.svg?label=obecna%20wersja)](https://packagist.org/packages/tpay-com/tpay-php)
[![Wersja PHP](https://img.shields.io/packagist/php-v/tpay-com/tpay-php.svg)](https://php.net)
[![Licencja](https://img.shields.io/github/license/tpay-com/tpay-php.svg?label=licencja)](LICENSE)
[![CI status](https://github.com/tpay-com/tpay-php/actions/workflows/ci.yaml/badge.svg?branch=master)](https://github.com/tpay-com/tpay-php/actions)
[![Pokrycie typami](https://shepherd.dev/github/tpay-com/tpay-php/coverage.svg)](https://shepherd.dev/github/tpay-com/tpay-php)

[English version :gb: wersja angielska](./README.md)

## Instalacja

Instalacja poprzez [Composer](https://getcomposer.org):
```console
composer require tpay-com/tpay-php
```

Instalacja poprzez [Git](https://git-scm.com) z SSH:
```console
git clone git@github.com:tpay-com/tpay-php.git
```

Instalacja poprzez [Git](https://git-scm.com) z HTTPS:
```console
git clone https://github.com/tpay-com/tpay-php.git
```

Ręczne pobieranie:
https://github.com/tpay-com/tpay-php/archive/master.zip

## Konfiguracja

Jedyne, co musisz zrobić, to ustawić dane dostępu do API za pomocą `$this->` ([zobacz przykłady](examples)).
Klucze dostępu możesz wygenerować w [panelu sprzedawcy Tpay](https://secure.tpay.com/panel).

Plik [`loader.php`](examples/BasicPaymentForm.php) obsługuje ładowanie wszystkich wymaganych klas, więc możesz dołączyć ten plik do dowolnego pliku, który edytujesz.
(pamiętaj o poprawnym skonfigurowaniu bieżącej ścieżki roboczej).

Wszystkie metody opisane w [dokumentacji Tpay](https://docs.tpay.com) można łatwo wykonać poprzez rozszerzenie wymaganej klasy z katalogu głównego [`src`](src) ([zobacz przykłady](examples)).

##### Podstawowe płatności i formularze wyboru banku

Przykłady użycia: [podstawowy](examples/BasicPaymentForm.php), [formularz HTML wyboru banku](examples/BankSelection.php), [formularz API wyboru banku](examples/BankSelectionAPI.php), [formularz BLIK](examples/BlikTransactionExample.php).

##### API transakcji / tworzenie, odbieranie, zwrot, zgłoszenie

Przykład użycia: [utwórz transakcję](examples/TransactionApiExample.php), [zwrot transakcji](examples/TransactionRefund.php), [zwrot statusu transakcji](examples/TransactionRefundStatus.php).

##### Karta podstawowa / Karta On-Site

Przykłady użycia: [podstawowy formularz karty](examples/CardBasic.php), [bramka na stronie karty](examples/CardGate.php), [konstruktor linków do płatności kartą](examples/CardPaymentLinkBuilder.php ), [bramka karty na stronie z zapisanymi kartami](examples/CardGateExtended.php).

## Logi

Biblioteka posiada własny system logowania potwierdzeń i powiadomień wysyłanych przez serwer Tpay.com, zapytań wychodzących oraz wyjątków.
Hasła API, tokeny kart (`cli_auth`), dane kart, kody i aliasy BLIK oraz dane osobowe płatników są maskowane (`[REDACTED]`) przed zapisem.

**Od wersji 3.0.0 biblioteka domyślnie nie zapisuje żadnych plików logów.** Logi trafiają wyłącznie do skonfigurowanego loggera:

Przekaż własny logger kompatybilny z `Psr\Log\LoggerInterface` (zalecane):
```php
Logger::setLogger(new CustomLogger());
```

Albo włącz logowanie do plików w katalogu **poza katalogiem publicznym serwera WWW** (pliki z uprawnieniami `0600`, osobny na każdy dzień):
 ```php
Logger::setLogPath('/my/own/path/Logs/');
 ```

`Logger::enableLogging()` włącza logowanie do katalogu `src/Logs` biblioteki. Używaj go tylko, gdy biblioteka jest zainstalowana poza katalogiem publicznym
(katalog zawiera `.htaccess` i `web.config` blokujące dostęp HTTP, ale NGINX je ignoruje - dodaj własną regułę blokującą).

Całe logowanie wyłączysz poleceniem:
 ```php
Logger::disableLogging(); // lub Util::$loggingEnabled = false;
 ```

## Bezpieczeństwo

* **TLS:** zapytania do API weryfikują certyfikat i nazwę hosta Tpay (`CURLOPT_SSL_VERIFYPEER = true`, `CURLOPT_SSL_VERIFYHOST = 2`).
  Jeśli serwer nie ma pakietu certyfikatów CA, wskaż go przez `$this->setCurlCaInfo('/path/to/cacert.pem')` (lub właściwość `$curlCaInfo`).
  Weryfikację można wyłączyć tylko jawnie przez `$this->disableTlsVerification()` (lub `$disableTlsVerification = true`) - jest to niebezpieczne,
  każde takie zapytanie zapisuje ostrzeżenie w logu i zgłasza `E_USER_WARNING`. Nigdy nie używaj tego na produkcji.
  `CURLOPT_VERBOSE` jest domyślnie wyłączone (libcurl zapisywałby linię żądania z kluczem API do logu błędów serwera);
  `enableVerbose()` służy wyłącznie do lokalnej diagnostyki.
* **Odpowiedzi Card API:** odpowiedzi ze statusem płatności lub zwrotu muszą mieć poprawny `sign` obliczony z otrzymanych pól. Odpowiedzi `register_sale` i `presale` zawierające tylko `sale_auth` używają krótkiego podpisu. Kwota, waluta i identyfikatory znane z żądania są porównywane osobno. Adres 3DS musi wskazywać na host Card API po HTTPS.
* **Powiadomienia:** `CardNotificationHandler::handleNotification()` weryfikuje `sign` powiadomienia przed jego potwierdzeniem.
* **`sign` kart (powiadomienia, odpowiedzi Card API, `validateCardSign()`):** Tpay skleja pola bez separatorów, dlatego biblioteka
  wymaga ścisłych formatów i pól wymaganych dla danego typu powiadomienia (`CardSign`): `type` `sale`/`refund`/`deregister`,
  `test_mode` `0`/`1` lub brak, `sale_auth`/`sale_ref`/`cli_auth` 40 znaków hex na produkcji lub `t` + 39 znaków hex w trybie testowym, `order_id` 1-40 znaków (opcjonalne w powiadomieniach podpisanych JWS) `A-Z a-z 0-9 + / = _ . : # -`,
  `card` `****1234` lub `1234****`, `currency` 3 cyfry, `amount` z maksymalnie 2 miejscami po przecinku i bez wiodących zer, `date` `RRRR-MM-DD GG:MM:SS`,
  `status` `correct`/`declined`/`done`. Wszystko inne jest odrzucane (`TException`) przed porównaniem `sign`.
  Nagłówek `X-Forwarded-For` jest brany pod uwagę tylko dla żądań z Twoich serwerów proxy ustawionych przez `setTrustedProxies(['10.0.0.0/8', ...])`
  i `enableForwardedIPValidation()`.
* **Powiadomienia aliasów BLIK:** `BlikAliasNotificationHandler::checkAliasNotification()` wymaga podpisu JWS Tpay (`X-JWS-Signature`) -
  Tpay podpisuje każde powiadomienie aliasu. Weryfikuje podpis (ta sama weryfikacja co w `JWSVerifiedPaymentNotification`) oraz `id` sprzedawcy;
  adres IP serwera nie jest sprawdzany, bo Tpay nie publikuje adresów IP powiadomień. Dla powiadomień z sandboxa wywołaj `setJwsProductionMode(false)`.
  Powiadomienie bez nagłówka `X-JWS-Signature` (lub z pustym) albo z nieprawidłowym podpisem jest zawsze odrzucane (`TException`, nic nie jest
  wypisywane) - także z adresu IP serwera Tpay i niezależnie od `disableValidationServerIP()`; przestarzałe pole `md5sum` nie jest weryfikowane.
  **Zmiana zachowania:** usunięto dotychczasową ścieżkę zapasową (brak nagłówka JWS + IP serwera Tpay + `md5sum`) - upewnij się, że serwer WWW / proxy
  przekazuje nagłówek `X-JWS-Signature` do PHP. `id` musi być dokładnie skonfigurowanym ID sprzedawcy (same cyfry).
* **Powiadomienia podpisane JWS (`JWSVerifiedPaymentNotification`, aliasy BLIK):** najpierw weryfikowany jest podpis (także daty ważności
  certyfikatu podpisującego), potem pola są odczytywane **wyłącznie z podpisanego ciała żądania** (obiekt JSON, w przeciwnym razie
  `application/x-www-form-urlencoded`) - nigdy z `$_POST`. Puste ciało i `multipart/form-data` są odrzucane. `md5sum` / `sign` kart
  są porównywane w stałym czasie po weryfikacji JWS. Powiadomienia o przelewach (`getNotification()`) i `verifyJwsSignature()`
  wymagają ID sprzedawcy (konstruktor albo `setMerchantId()`) i odrzucają powiadomienia adresowane do innego konta.
  `BasicNotificationHandler::checkPayment()` wymaga podpisu JWS (powiadomienie bez niego jest odrzucane), a dla
  `TRUE` / `PAID` wymaga `tr_paid` = `tr_amount` i `tr_error` = `none`; `test_mode` jest odrzucany w trybie produkcyjnym.
  Pobieranie certyfikatów ma limit rozmiaru, a zweryfikowane certyfikaty trafiają do cache na maksymalnie dwie godziny.
  Jeśli nadpisujesz `getRequestBody()` (np. w testach), musi zwracać surowe, podpisane ciało.
* **Ochrona przed powtórzeniem (opcjonalna):** powiadomienia Tpay nie zawierają znacznika czasu objętego podpisem. Zaimplementuj
  `NotificationReplayGuardInterface` (wspólny, trwały magazyn odcisków SHA-256 podpisanych ciał) i przekaż go przez `setReplayGuard()`
  do `JWSVerifiedPaymentNotification` (po przetworzeniu wywołaj `markNotificationProcessed()`) albo `BlikAliasNotificationHandler`
  (oznaczane automatycznie po `TRUE`). Powtórzone powiadomienie jest odrzucane `TException` z kodem `409`. Logika zamówień i tak powinna być
  idempotentna (np. ignorować powiadomienie o płatności dla już opłaconego zamówienia).
* **Szablony:** wszystkie wartości są kodowane (HTML/JS). Ustaw `Util::$libraryPath` (publiczny URL katalogu `src/` biblioteki) - w przeciwnym razie ścieżka jest wyliczana z adresu żądania.
  Jeśli używasz własnych szablonów (`Util::$customTemplateDirectory`), koduj wartości przez `Util::escapeHtml()` / `Util::escapeJs()` i ogranicz schematy URL przez `Util::sanitizeUrl()`.

## Niestandardowa ścieżka szablonów

Możesz ustawić własną ścieżkę szablonów, dzięki czemu możesz kopiować i modyfikować pliki szablonów `phtml` z tej biblioteki.
 ```php
Util::$customTemplateDirectory = '/my/own/templates/path/';
 ```

## Język

Obecnie biblioteka obsługuje dwa języki (angielski i polski). Domyślnym językiem jest angielski.
Przykład zmiany języka:
```php
// Wszystkie konstruktory klas Tpay ładują klasę Lang
$tpay = new BankSelectionExample();

// Po tej linii wszystkie komunikaty statyczne (etykiety, tytuły przycisków itp.) będą wyświetlane w języku polskim
(new Util())->setLanguage('pl');

// Jeśli chcesz ręcznie uzyskać dostęp do tłumaczeń, użyj:
$language = new Lang();
$language->setLang('pl'); // do ustawienia języka
$language->l('pay'); // aby wyświetlić przetłumaczony klucz
```

## Licencja

Ta biblioteka jest udostępniana na [licencji MIT](http://www.opensource.org/licenses/MIT),
ale korzysta z zewnętrznych bibliotek, które są rozpowszechniane na ich własnych warunkach ([zobacz `LICENSE-3RD-PARTY.md`](LICENSE-3RD-PARTY.md)).
