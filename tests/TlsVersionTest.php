<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use Dotbonzaga\Requests\TlsVersion;
use PHPUnit\Framework\TestCase;

final class TlsVersionTest extends TestCase
{
    public function testVersionValuesMatchCurlConstants(): void
    {
        $this->assertSame(CURL_SSLVERSION_DEFAULT, TlsVersion::DEFAULT->value);
        $this->assertSame(CURL_SSLVERSION_TLSv1_0, TlsVersion::TLS_1_0->value);
        $this->assertSame(CURL_SSLVERSION_TLSv1_1, TlsVersion::TLS_1_1->value);
        $this->assertSame(CURL_SSLVERSION_TLSv1_2, TlsVersion::TLS_1_2->value);
        $this->assertSame(CURL_SSLVERSION_TLSv1_3, TlsVersion::TLS_1_3->value);
    }

    public function testMaxFlagMatchesCurlConstants(): void
    {
        $this->assertSame(CURL_SSLVERSION_MAX_DEFAULT, TlsVersion::DEFAULT->maxFlag());
        $this->assertSame(CURL_SSLVERSION_MAX_TLSv1_0, TlsVersion::TLS_1_0->maxFlag());
        $this->assertSame(CURL_SSLVERSION_MAX_TLSv1_1, TlsVersion::TLS_1_1->maxFlag());
        $this->assertSame(CURL_SSLVERSION_MAX_TLSv1_2, TlsVersion::TLS_1_2->maxFlag());
        $this->assertSame(CURL_SSLVERSION_MAX_TLSv1_3, TlsVersion::TLS_1_3->maxFlag());
    }
}
