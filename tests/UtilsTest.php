<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use Dotbonzaga\Requests\Exceptions\InvalidUrlException;
use Dotbonzaga\Requests\Utils;
use PHPUnit\Framework\TestCase;
use stdClass;

final class UtilsTest extends TestCase
{
    public function testValidateUrlAcceptsValidUrl(): void
    {
        Utils::ValidateUrl('https://example.com/path?a=1');
        $this->addToAssertionCount(1);
    }

    public function testValidateUrlThrowsForInvalidOrEmptyUrl(): void
    {
        $this->expectException(InvalidUrlException::class);
        Utils::ValidateUrl('');
    }

    public function testCreateHeaderCallbackParsesSchemeAndHeadersWithOrWithoutSpace(): void
    {
        $store = new stdClass();
        $store->rawResponseHeaders = '';
        $store->arrayResponseHeaders = [];

        $callback = Utils::createHeaderCallback($store);

        $line1 = "HTTP/2 200 OK\r\n";
        $line2 = "Content-Type:application/json\r\n";
        $line3 = "X-Custom:  value with spaces \r\n";

        $this->assertSame(strlen($line1), $callback(null, $line1));
        $this->assertSame(strlen($line2), $callback(null, $line2));
        $this->assertSame(strlen($line3), $callback(null, $line3));

        $this->assertSame($line1 . $line2 . $line3, $store->rawResponseHeaders);
        $this->assertSame(['HTTP/2 200 OK'], $store->arrayResponseHeaders['scheme']);
        $this->assertSame(['application/json'], $store->arrayResponseHeaders['Content-Type']);
        $this->assertSame(['value with spaces'], $store->arrayResponseHeaders['X-Custom']);
    }

    public function testParseHeadersHandleParsesRequestHeadersConsistently(): void
    {
        $raw = "GET /test HTTP/1.1\r\nHost: example.com\r\nAccept:application/json\r\n";
        $parsed = Utils::parseHeadersHandle($raw);

        $this->assertSame(['GET /test HTTP/1.1'], $parsed['scheme']);
        $this->assertSame(['example.com'], $parsed['Host']);
        $this->assertSame(['application/json'], $parsed['Accept']);
    }

    public function testParseHeadersHandleReturnsEmptyArrayForEmptyInput(): void
    {
        $this->assertSame([], Utils::parseHeadersHandle(''));
    }

    public function testFindHeaderMatchesCaseInsensitively(): void
    {
        $headers = [
            'Content-Type' => ['application/json'],
            'X-Test' => ['1'],
        ];

        $this->assertSame(['application/json'], Utils::findHeader($headers, 'Content-Type'));
        $this->assertSame(['application/json'], Utils::findHeader($headers, 'content-type'));
        $this->assertSame([], Utils::findHeader($headers, 'missing'));
    }
}
