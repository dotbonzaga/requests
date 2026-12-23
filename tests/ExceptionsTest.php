<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use Dotbonzaga\PhpUtils\Exceptions\RequestException;
use Dotbonzaga\Requests\Exceptions\CurlException;
use Dotbonzaga\Requests\Exceptions\InvalidUrlException;
use PHPUnit\Framework\TestCase;

final class ExceptionsTest extends TestCase
{
    public function testCurlExceptionFormatsMessageAndCode(): void
    {
        $exception = CurlException::curlError('Could not resolve host', 6);

        $this->assertInstanceOf(RequestException::class, $exception);
        $this->assertSame('Curl error (6): Could not resolve host', $exception->getMessage());
        $this->assertSame(6, $exception->getCode());
    }

    public function testInvalidUrlExceptionHelpers(): void
    {
        $fromUrl = InvalidUrlException::fromUrl('bad-url');
        $this->assertSame('Invalid url: bad-url', $fromUrl->getMessage());

        $this->assertSame('example.com', InvalidUrlException::getDomain('https://example.com/a'));
        $this->assertNull(InvalidUrlException::getDomain('not-a-url'));

        $fromDomain = InvalidUrlException::fromDomain('https://example.com/a');
        $this->assertSame('Invalid domain: example.com', $fromDomain->getMessage());

        $fallback = InvalidUrlException::fromDomain('not-a-url');
        $this->assertSame('Invalid domain: not-a-url', $fallback->getMessage());
    }
}
