<?php

namespace Dotbonzaga\Requests;

use Dotbonzaga\NetscapeCookie\Cookie;
use Dotbonzaga\NetscapeCookie\FileHandler;
use Dotbonzaga\Requests\Exceptions\ResponseException;
use stdClass;

class Response
{
    private string|stdClass|array $body = '';
    private stdClass $headers;
    private array $info;

    /** @var list<Cookie> */
    private array $cookies;

    private bool $debug = false;

    /**
     * @param list<Cookie> $cookies
     */
    public function __construct(mixed $body, stdClass $headers, array $curlInfo, array $cookies = [])
    {
        $this->body = $body;
        $this->headers = $headers;
        $this->info = $curlInfo;
        $this->cookies = \array_values($cookies);
    }

    /**
     * Enable debug info in __toString
     */
    public function setDebug(bool $debug = true): Response
    {
        $this->debug = $debug;
        return $this;
    }

    public function debugInfo(): string
    {
        $headers_request = $this->headers->request;
        $header_request = '';

        foreach ($headers_request as $key => $value) {
            $header_request .= $key . ': ' . implode(',', $value) . PHP_EOL;
        }

        $headers_response = $this->headers->response;
        $header_response = '';

        foreach ($headers_response as $key => $value) {
            $header_response .= $key . ': ' . implode(',', $value) . PHP_EOL;
        }

        $curl_info = '';
        foreach ($this->info as $key => $value) {
            $curl_info .= $key . ': ' . var_export($value, true) . PHP_EOL;
        }

        $body = $this->bodyToString();

        $context = <<<EOF
        # Headers-request
        {$header_request}
        # Headers-response
        {$header_response}
        # Curl information
        {$curl_info}
        # Body
        {$body}
        EOF;
        return $context;
    }

    /**
     * Convert response body to json
     * @throws ResponseException
     */
    public function toJson(bool $convert = true, bool $associative = false): Response
    {
        if (!$convert || !\is_string($this->body)) {
            return $this;
        }

        try {
            $this->body = \json_decode($this->body, $associative, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new ResponseException($e->getMessage(), 0, $e);
        }

        return $this;
    }

    /**
     * Decode response body as JSON without mutating the stored body
     * @throws ResponseException
     */
    public function json(bool $associative = true): array|stdClass
    {
        if (\is_array($this->body) || $this->body instanceof stdClass) {
            return $associative && $this->body instanceof stdClass
                ? \json_decode(\json_encode($this->body), true)
                : $this->body;
        }

        try {
            $decoded = \json_decode($this->body, $associative, flags: JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            throw new ResponseException($e->getMessage(), 0, $e);
        }

        if (!\is_array($decoded) && !$decoded instanceof stdClass) {
            throw new ResponseException('JSON response body is not an object or array');
        }

        return $decoded;
    }

    public function allHeaders(): array
    {
        return [
            'request' => $this->headers->request,
            'response' => $this->headers->response,
        ];
    }

    /**
     * Get a sent header (case-insensitive)
     */
    public function headerRequest(string $key): array
    {
        return Utils::findHeader($this->headers->request, $key);
    }

    /**
     * Get a received header (case-insensitive)
     */
    public function headerResponse(string $key): array
    {
        return Utils::findHeader($this->headers->response, $key);
    }

    /**
     * Get cookies captured from cURL's cookie engine as Netscape Cookie instances
     *
     * @return list<Cookie>
     */
    public function cookies(): array
    {
        return $this->cookies;
    }

    /**
     * Find a captured cookie by name (and optional domain filter)
     */
    public function cookie(string $name, ?string $domain = null): ?Cookie
    {
        foreach ($this->cookies as $cookie) {
            if ($cookie->getName() !== $name) {
                continue;
            }

            if ($domain !== null && $cookie->getDomain() !== $domain) {
                continue;
            }

            return $cookie;
        }

        return null;
    }

    /**
     * Add captured cookies to a Netscape cookie FileHandler and save it to disk
     */
    public function saveCookies(FileHandler $handler): FileHandler
    {
        return $handler
            ->addMany($this->cookies)
            ->save();
    }

    /**
     * Get request body
     */
    public function body(): string|stdClass|array
    {
        return $this->body;
    }

    /**
     * Get response http code
     */
    public function httpCode(): int
    {
        return (int) $this->getInfo('http_code');
    }

    /**
     * Get curl info or a specific key
     * Pass true to get all info
     */
    public function getInfo(string|bool $key = false): mixed
    {
        if ($key === true) {
            return $this->info;
        }

        if ($key === false) {
            return null;
        }

        return $this->info[$key] ?? null;
    }

    /**
     * Convert body to string
     */
    protected function bodyToString(): string
    {
        $body = $this->body();

        return match (true) {
            \is_array($body), $body instanceof stdClass => (string) \json_encode($body),
            default => (string) $body
        };
    }

    public function __toString(): string
    {
        if ($this->debug) {
            return $this->debugInfo();
        }

        return $this->bodyToString();
    }
}
