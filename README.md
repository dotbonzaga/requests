# Easy curl (`dotbonzaga/requests`)

Lightweight PHP cURL wrapper with HTTP method enums and fluent TLS configuration.

## Installation

From GitHub:

```bash
git clone https://github.com/dotbonzaga/requests
cd requests
composer install
```

With Composer:

```bash
composer require dotbonzaga/requests
```

## Usage

### Basic GET and POST requests

```php
<?php

require 'vendor/autoload.php';

use Dotbonzaga\Requests\Request;

// Static GET shortcut
$res = Request::GET('https://http.cat/')->run('/200');
echo $res->httpCode(); // 200
echo $res;             // Response body

// Static POST shortcut
$res = Request::POST('https://httpbin.org/post', [
    'name' => 'dotbonzaga',
])->run();

echo $res;
```

### Using the `Methods` enum and JSON body

```php
<?php

use Dotbonzaga\Requests\Methods;
use Dotbonzaga\Requests\Request;

$res = Request::create('https://httpbin.org/patch')
    ->setMethod(Methods::PATCH)
    ->addHeaders([
        'Accept: application/json',
    ])
    ->withJson(['active' => true]) // encodes JSON and sets Content-Type: application/json
    ->run();

echo $res->httpCode();
```

You can also pass a raw body with `setBody()`, pass a method name string to `setMethod()` (e.g. `$req->setMethod('OPTIONS')`), or call any `Methods` case statically (all accept an optional `$options` array):

```php
$res = Request::GET('https://httpbin.org/get', [
    CURLOPT_TIMEOUT => 10,
])->run();

$res = Request::PUT('https://httpbin.org/put', [
    CURLOPT_POSTFIELDS => json_encode(['key' => 'value']),
])->run();

$res = Request::DELETE('https://httpbin.org/delete')->run();
$res = Request::OPTIONS('https://httpbin.org/get')->run();
```

### Initializing with custom cURL options

```php
$req = (new Request())->init('https://httpbin.org/get', [
    CURLOPT_TIMEOUT => 15,
    CURLOPT_CONNECTTIMEOUT => 5,
]);

$res = $req->setMethod(Methods::GET)->run();
```

### Headers and cookies

`addHeaders()` appends headers instead of overwriting previously added ones:

```php
$res = Request::create('https://httpbin.org/headers')
    ->setMethod(Methods::GET)
    ->addHeaders(['Authorization: Bearer YOUR_TOKEN'])
    ->addHeaders(['Accept: application/json'])
    ->setCookie('session=abc123; theme=dark') // inline Cookie header
    ->addCookie('/path/to/cookies.txt')       // sets both COOKIEFILE and COOKIEJAR
    ->run();
```

### TLS configuration

TLS certificate and host verification are enabled by default (`CURLOPT_SSL_VERIFYPEER => true`, `CURLOPT_SSL_VERIFYHOST => 2`).

```php
use Dotbonzaga\Requests\Methods;
use Dotbonzaga\Requests\Request;
use Dotbonzaga\Requests\TlsVersion;

// Restrict TLS version range
$res = Request::create('https://example.com')
    ->setMethod(Methods::GET)
    ->setTlsVersion(TlsVersion::TLS_1_2, TlsVersion::TLS_1_3)
    ->run();

// Use a custom CA bundle file or directory
$res = Request::create('https://internal.example.com')
    ->setMethod(Methods::GET)
    ->setCaBundle('/path/to/cacert.pem')
    ->run();

// Mutual TLS (mTLS) with client certificate and key
$res = Request::create('https://mtls.example.com')
    ->setMethod(Methods::GET)
    ->setClientCertificate(
        certPath: '/path/to/client.crt',
        keyPath: '/path/to/client.key',
        keyPassword: 'secret',
        certType: 'PEM'
    )
    ->run();

// Custom cipher suites
$res = Request::create('https://example.com')
    ->setMethod(Methods::GET)
    ->setTlsCiphers('DEFAULT@SECLEVEL=2', 'TLS_AES_256_GCM_SHA384')
    ->run();

// Disable TLS verification (only for local development / self-signed certs)
$res = Request::create('https://localhost:8443')
    ->setMethod(Methods::GET)
    ->verifyTls(false)
    ->run();
```

### Working with `Response`

```php
$res = Request::GET('https://httpbin.org/json')->run();

// Status code
$status = $res->httpCode();

// Headers (case-insensitive lookup)
$requestHost = $res->headerRequest('host');
$contentType = $res->headerResponse('Content-Type');
$allHeaders  = $res->allHeaders();

// Decode JSON body without mutating $res
$data = $res->json(true); // associative array

// Or convert the stored body in-place (defaults to convert = true)
$res->toJson(associative: true);
echo $res; // JSON string

// Raw cURL info
$totalTime = $res->getInfo('total_time');
$allInfo   = $res->getInfo(true);

// Debug output (request headers, response headers, cURL info, body)
$res->setDebug(true);
echo $res;
```

### Error handling

```php
use Dotbonzaga\PhpUtils\Exceptions\RequestException;
use Dotbonzaga\Requests\Exceptions\CurlException;
use Dotbonzaga\Requests\Exceptions\InvalidUrlException;
use Dotbonzaga\Requests\Exceptions\ResponseException;
use Dotbonzaga\Requests\Request;

try {
    $res = Request::GET('https://httpbin.org/json')->run();
    $data = $res->json(true);
} catch (InvalidUrlException $e) {
    // Invalid URL passed to create() / init()
} catch (CurlException $e) {
    // cURL transport / TLS error (extends RequestException)
} catch (ResponseException $e) {
    // Invalid JSON when calling json() or toJson()
} catch (RequestException $e) {
    // Invalid HTTP method, missing cert/CA path, or other request error
}
```
