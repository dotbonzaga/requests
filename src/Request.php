<?php

namespace Dotbonzaga\Requests;

use CurlHandle;
use Dotbonzaga\NetscapeCookie\Cookie;
use Dotbonzaga\NetscapeCookie\FileHandler;
use Dotbonzaga\PhpUtils\Exceptions\RequestException;
use Dotbonzaga\Requests\Exceptions\CurlException;
use stdClass;

class Request
{
    public const VERSION = '1.1';

    private stdClass $headerCallback;

    /**
     * cURL resource
     */
    protected ?CurlHandle $ch = null;

    protected string $url;

    protected array $headers = [];

    /**
     * Error data (curl error)
     */
    public stdClass $error;

    public static array $default_opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HEADER => false,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_AUTOREFERER => true,
        CURLOPT_CONNECTTIMEOUT => 30,
        CURLOPT_TIMEOUT => 60,
        CURLINFO_HEADER_OUT => true,
        CURLOPT_USERAGENT => 'dotbonzaga/requests v' . self::VERSION,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    public function __construct()
    {
        $this->headerCallback = new stdClass();
        $this->headerCallback->rawResponseHeaders = '';
        $this->headerCallback->arrayResponseHeaders = [];

        $this->error = new stdClass();
        $this->error->message = '';
        $this->error->error = false;
    }

    /**
     * Initialize a new request
     */
    public static function create(string $url): Request
    {
        return (new self())->init($url);
    }

    /**
     * Start curlHandle
     *
     * @param string $url URL to make request
     * @param array $options An array specifying which options to set and their values. The keys should be valid curl_setopt constants or their integer equivalents
     */
    public function init(string $url, array $options = []): Request
    {
        Utils::ValidateUrl($url);
        $this->url = $url;

        if ($this->ch == null) {
            $this->ch = \curl_init($this->url);
            $this->addOpt(
                CURLOPT_HEADERFUNCTION,
                Utils::createHeaderCallback($this->headerCallback)
            );
        }
        // Default CURL options
        $this->addOpts(self::$default_opts);

        if (!empty($options)) {
            return $this->addOpts($options);
        }
        return $this;
    }

    /**
     * Create new instance with HTTP method GET
     */
    public static function GET(string $url, array $options = []): Request
    {
        return (new self())
            ->init($url, $options)
            ->addOpt(CURLOPT_HTTPGET, true);
    }

    /**
     * Create new instance with HTTP method POST
     */
    public static function POST(string $url, mixed $postfields, array $options = []): Request
    {
        return (new self())
            ->init($url, $options)
            ->addOpts([
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $postfields,
            ]);
    }

    /**
     * Create methods defined in the Methods enum
     */
    public static function __callStatic(string $method, array $arguments): Request
    {
        $httpMethod = Methods::tryFrom(\strtoupper($method));

        if ($httpMethod === null) {
            throw new RequestException('Invalid http method: ' . $method);
        }

        $instance = new self();
        $url = \array_shift($arguments);

        $instance->init($url, $arguments[0] ?? []);
        $instance->setMethod($httpMethod);

        return $instance;
    }

    /**
     * Add curl options
     */
    public function addOpts(array $opts): Request
    {
        if (!$this->ch instanceof CurlHandle) {
            throw new RequestException('Curl no init');
        }

        try {
            curl_setopt_array($this->ch, $opts);
            return $this;
        } catch (\Throwable $e) {
            throw new RequestException($e->getMessage(), 500, $e);
        }
    }

    /**
     * Add curl option
     */
    public function addOpt(int $option, mixed $value): Request
    {
        return $this->addOpts([$option => $value]);
    }

    /**
     * Add headers to request (appends to previously added headers)
     *
     * An array of HTTP header fields to set, in the format `array('Content-type: text/plain', 'Content-length: 100')`
     */
    public function addHeaders(array $headers): Request
    {
        $this->headers = \array_values(\array_merge($this->headers, $headers));
        return $this->addOpt(CURLOPT_HTTPHEADER, $this->headers);
    }

    /**
     * Set raw request body / post fields
     */
    public function setBody(mixed $data): Request
    {
        return $this->addOpt(CURLOPT_POSTFIELDS, $data);
    }

    /**
     * Set a JSON-encoded request body and Content-Type header (if not already set)
     */
    public function withJson(array|object $data): Request
    {
        try {
            $payload = \json_encode($data, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new RequestException($e->getMessage(), 0, $e);
        }

        $hasContentType = false;
        foreach ($this->headers as $header) {
            if (\stripos($header, 'content-type:') === 0) {
                $hasContentType = true;
                break;
            }
        }

        if (!$hasContentType) {
            $this->addHeaders(['Content-Type: application/json']);
        }

        return $this->setBody($payload);
    }

    /**
     * Set inline Cookie header string (e.g. "foo=bar; baz=qux")
     */
    public function setCookie(string $cookie): Request
    {
        return $this->addOpt(CURLOPT_COOKIE, $cookie);
    }

    /**
     * Add a Netscape Cookie instance directly to cURL's in-memory cookie list
     */
    public function addNetscapeCookie(Cookie $cookie): Request
    {
        return $this->addOpt(CURLOPT_COOKIELIST, $cookie->get());
    }

    /**
     * Add multiple Netscape Cookie instances from an iterable or FileHandler
     *
     * @param FileHandler|iterable<Cookie> $cookies
     */
    public function addNetscapeCookies(FileHandler|iterable $cookies): Request
    {
        $items = $cookies instanceof FileHandler ? $cookies->getCookies() : $cookies;

        foreach ($items as $cookie) {
            if (!$cookie instanceof Cookie) {
                throw new RequestException(sprintf(
                    'All items passed to addNetscapeCookies() must be instances of %s.',
                    Cookie::class
                ));
            }

            $this->addNetscapeCookie($cookie);
        }

        return $this;
    }

    /**
     * Add cookie file using `addCookieJar` and `addCookieFile`
     */
    public function addCookie(FileHandler|string $cookie): Request
    {
        $path = $this->resolveCookiePath($cookie);

        return $this->addCookieFile($path)
            ->addCookieJar($path);
    }

    /**
     * The name of a file to save all internal cookies
     */
    public function addCookieJar(FileHandler|string $file): Request
    {
        return $this->addOpt(
            CURLOPT_COOKIEJAR,
            $this->resolveCookiePath($file)
        );
    }

    /**
     * The name of the file containing the cookie data.
     */
    public function addCookieFile(FileHandler|string $cookie): Request
    {
        return $this->addOpt(
            CURLOPT_COOKIEFILE,
            $this->resolveCookiePath($cookie)
        );
    }

    private function resolveCookiePath(FileHandler|string $file): string
    {
        return $file instanceof FileHandler ? $file->getFileName() : $file;
    }

    /**
     * Set HTTP Method using the Methods enum or a method name string
     */
    public function setMethod(Methods|string $method): Request
    {
        $httpMethod = $method instanceof Methods
            ? $method
            : Methods::tryFrom(\strtoupper($method));

        if ($httpMethod === null) {
            throw new RequestException('Invalid http method: ' . $method);
        }

        return $this->addOpt(CURLOPT_CUSTOMREQUEST, $httpMethod->value);
    }

    /**
     * Enable or disable TLS certificate and host verification
     */
    public function verifyTls(bool $verify = true): Request
    {
        return $this->addOpts([
            CURLOPT_SSL_VERIFYPEER => $verify,
            CURLOPT_SSL_VERIFYHOST => $verify ? 2 : 0,
        ]);
    }

    /**
     * Set minimum (and optional maximum) TLS version
     */
    public function setTlsVersion(TlsVersion $min, ?TlsVersion $max = null): Request
    {
        $version = $max !== null
            ? ($min->value | $max->maxFlag())
            : $min->value;

        return $this->addOpt(CURLOPT_SSLVERSION, $version);
    }

    /**
     * Set custom CA bundle file or directory path for TLS verification
     */
    public function setCaBundle(string $path): Request
    {
        if (\is_dir($path)) {
            return $this->addOpt(CURLOPT_CAPATH, $path);
        }

        if (\is_file($path)) {
            return $this->addOpt(CURLOPT_CAINFO, $path);
        }

        throw new RequestException('Invalid CA bundle path: ' . $path);
    }

    /**
     * Set client certificate (and optional private key) for mutual TLS (mTLS)
     */
    public function setClientCertificate(
        string $certPath,
        ?string $keyPath = null,
        ?string $keyPassword = null,
        ?string $certType = null
    ): Request {
        if (!\is_file($certPath)) {
            throw new RequestException('Client certificate file not found: ' . $certPath);
        }

        $opts = [
            CURLOPT_SSLCERT => $certPath,
        ];

        if ($keyPath !== null) {
            if (!\is_file($keyPath)) {
                throw new RequestException('Client key file not found: ' . $keyPath);
            }
            $opts[CURLOPT_SSLKEY] = $keyPath;
        }

        if ($keyPassword !== null) {
            $opts[CURLOPT_SSLKEYPASSWD] = $keyPassword;
        }

        if ($certType !== null) {
            $opts[CURLOPT_SSLCERTTYPE] = $certType;
        }

        return $this->addOpts($opts);
    }

    /**
     * Set allowed TLS cipher suites (TLS 1.2 and below, and/or TLS 1.3)
     */
    public function setTlsCiphers(?string $ciphers = null, ?string $tls13Ciphers = null): Request
    {
        $opts = [];

        if ($ciphers !== null) {
            $opts[CURLOPT_SSL_CIPHER_LIST] = $ciphers;
        }

        if ($tls13Ciphers !== null) {
            $opts[CURLOPT_TLS13_CIPHERS] = $tls13Ciphers;
        }

        if (empty($opts)) {
            return $this;
        }

        return $this->addOpts($opts);
    }

    public function run(?string $endpoint = null): Response
    {
        $this->headerCallback->rawResponseHeaders = '';
        $this->headerCallback->arrayResponseHeaders = [];

        if ($endpoint !== null && $endpoint !== '') {
            $baseUrl = \rtrim($this->url, '/');
            $targetUrl = \str_starts_with($endpoint, '?')
                ? $baseUrl . $endpoint
                : $baseUrl . '/' . \ltrim($endpoint, '/');

            if (\filter_var($targetUrl, FILTER_VALIDATE_URL) === false) {
                $parts = \explode('?', $endpoint, 2);
                $encodedPath = \implode('/', \array_map('rawurlencode', \explode('/', \ltrim($parts[0], '/'))));
                $targetUrl = $baseUrl . ($encodedPath !== '' ? '/' . $encodedPath : '');
                if (isset($parts[1])) {
                    $targetUrl .= '?' . \str_replace(' ', '%20', $parts[1]);
                }
            }

            $this->addOpt(CURLOPT_URL, $targetUrl);
        }

        $response = \curl_exec($this->ch);
        $info = \curl_getinfo($this->ch);
        $headers = new stdClass();

        if ($response === false) {
            $this->error->error = true;
            $this->error->errno = \curl_errno($this->ch);
            $this->error->message = \curl_error($this->ch);
            $this->error->msg = 'Curl error (' . $this->error->errno . '): ' . $this->error->message;
            throw CurlException::curlError($this->error->message, $this->error->errno);
        } else {
            $headers->request = Utils::parseHeadersHandle($info['request_header'] ?? '');
            $headers->response = $this->headerCallback->arrayResponseHeaders;
        }

        $rawCookies = \curl_getinfo($this->ch, CURLINFO_COOKIELIST);
        $cookies = [];
        if (\is_array($rawCookies)) {
            foreach ($rawCookies as $line) {
                if (\is_string($line) && $line !== '') {
                    $cookies[] = Cookie::fromLine($line);
                }
            }
        }

        return new Response($response, $headers, $info, $cookies);
    }

    /**
     * Return CurlHandle instance
     */
    public function getCurlInstance(): ?CurlHandle
    {
        return $this->ch;
    }
}
