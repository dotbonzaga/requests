<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use CurlHandle;
use Dotbonzaga\NetscapeCookie\Config;
use Dotbonzaga\NetscapeCookie\Cookie;
use Dotbonzaga\NetscapeCookie\FileHandler;
use Dotbonzaga\PhpUtils\Exceptions\RequestException;
use Dotbonzaga\Requests\Exceptions\CurlException;
use Dotbonzaga\Requests\Exceptions\InvalidUrlException;
use Dotbonzaga\Requests\Methods;
use Dotbonzaga\Requests\Request;
use Dotbonzaga\Requests\TlsVersion;
use LogicException;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

final class RequestTest extends TestCase
{
    public function testDefaultOptionsEnableTlsVerificationAndUserAgent(): void
    {
        $this->assertTrue(Request::$default_opts[CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, Request::$default_opts[CURLOPT_SSL_VERIFYHOST]);
        $this->assertSame('dotbonzaga/requests v' . Request::VERSION, Request::$default_opts[CURLOPT_USERAGENT]);
    }

    public function testCreateAndGetCurlInstance(): void
    {
        $req = Request::create('https://example.com');
        $this->assertInstanceOf(CurlHandle::class, $req->getCurlInstance());
    }

    public function testInitThrowsOnInvalidUrl(): void
    {
        $this->expectException(InvalidUrlException::class);
        Request::create('not-a-valid-url');
    }

    public function testAddOptThrowsWhenCurlIsNotInitialized(): void
    {
        $req = new Request();

        $this->expectException(RequestException::class);
        $req->addOpt(CURLOPT_TIMEOUT, 10);
    }

    public function testSetMethodAcceptsEnumAndString(): void
    {
        $req = Request::create('https://example.com');

        $this->assertSame($req, $req->setMethod(Methods::GET));
        $this->assertSame($req, $req->setMethod(Methods::OPTIONS));
        $this->assertSame($req, $req->setMethod('patch'));
    }

    public function testSetMethodRejectsInvalidString(): void
    {
        $req = Request::create('https://example.com');

        $this->expectException(RequestException::class);
        $req->setMethod('TRACE');
    }

    public function testStaticShortcutsAndCallStatic(): void
    {
        $get = Request::GET('https://example.com', [CURLOPT_TIMEOUT => 5]);
        $post = Request::POST('https://example.com', ['a' => 1], [CURLOPT_TIMEOUT => 5]);
        $options = Request::OPTIONS('https://example.com');

        $this->assertInstanceOf(Request::class, $get);
        $this->assertInstanceOf(Request::class, $post);
        $this->assertInstanceOf(Request::class, $options);
    }

    public function testCallStaticRejectsInvalidMethod(): void
    {
        $this->expectException(RequestException::class);
        Request::INVALID('https://example.com');
    }

    public function testHeadersAccumulateAndWithJsonAvoidsDuplicateContentType(): void
    {
        $req = Request::create('https://example.com')
            ->addHeaders(['Authorization: Bearer token'])
            ->withJson(['name' => 'demo'])
            ->withJson(['name' => 'updated'])
            ->setCookie('session=abc')
            ->setBody('raw');

        $prop = new ReflectionProperty($req, 'headers');
        $headers = $prop->getValue($req);

        $this->assertContains('Authorization: Bearer token', $headers);
        $contentTypes = array_filter(
            $headers,
            static fn (string $header): bool => stripos($header, 'content-type:') === 0
        );
        $this->assertCount(1, $contentTypes);
    }

    public function testWithJsonThrowsOnUnencodableData(): void
    {
        $req = Request::create('https://example.com');

        $this->expectException(RequestException::class);
        $req->withJson(['bad' => NAN]);
    }

    public function testCookieFileMethodsReturnRequest(): void
    {
        $cookieFile = tempnam(sys_get_temp_dir(), 'req_cookie_');
        $this->assertNotFalse($cookieFile);

        try {
            $req = Request::create('https://example.com');
            $this->assertSame($req, $req->addCookieFile($cookieFile));
            $this->assertSame($req, $req->addCookieJar($cookieFile));
            $this->assertSame($req, $req->addCookie($cookieFile));
        } finally {
            @unlink($cookieFile);
        }
    }

    public function testCookieFileMethodsAcceptFileHandler(): void
    {
        $dir = sys_get_temp_dir() . '/req_cookie_dir_' . uniqid('', true);
        $handler = (new FileHandler(new Config($dir, true)))
            ->setFileName('cookies.txt')
            ->add(Cookie::create('example.com', false, '/', true, 0, 'sid', 'abc', true))
            ->save();

        try {
            $req = Request::create('https://example.com');
            $this->assertSame($req, $req->addCookieFile($handler));
            $this->assertSame($req, $req->addCookieJar($handler));
            $this->assertSame($req, $req->addCookie($handler));
        } finally {
            @unlink($handler->getFileName());
            @rmdir($dir);
        }
    }

    public function testCookieFileMethodsThrowWhenFileHandlerHasNoFileName(): void
    {
        $handler = new FileHandler(new Config(sys_get_temp_dir()));
        $req = Request::create('https://example.com');

        $this->expectException(LogicException::class);
        $req->addCookie($handler);
    }

    public function testAddNetscapeCookieAndCookiesPopulateCurlCookieList(): void
    {
        $cookie1 = Cookie::create('.example.com', true, '/', true, time() + 3600, 'sid', 'xyz', true);
        $cookie2 = Cookie::create('example.com', false, '/', false, 0, 'empty', '');

        $req = Request::create('https://example.com')
            ->addNetscapeCookie($cookie1)
            ->addNetscapeCookies([$cookie2]);

        $rawList = curl_getinfo($req->getCurlInstance(), CURLINFO_COOKIELIST);
        $this->assertIsArray($rawList);
        $this->assertCount(2, $rawList);

        $parsed = array_map(static fn (string $line): array => Cookie::fromLine($line)->toArray(), $rawList);
        $this->assertSame('sid', $parsed[0]['name']);
        $this->assertSame('xyz', $parsed[0]['value']);
        $this->assertTrue($parsed[0]['httpOnly']);
        $this->assertSame('empty', $parsed[1]['name']);
        $this->assertSame('', $parsed[1]['value']);
    }

    public function testAddNetscapeCookiesAcceptsFileHandler(): void
    {
        $handler = (new FileHandler(new Config(sys_get_temp_dir())))
            ->add(Cookie::create('example.com', false, '/', false, 0, 'theme', 'dark'));

        $req = Request::create('https://example.com')
            ->addNetscapeCookies($handler);

        $rawList = curl_getinfo($req->getCurlInstance(), CURLINFO_COOKIELIST);
        $this->assertCount(1, $rawList);
        $this->assertSame('theme', Cookie::fromLine($rawList[0])->getName());
    }

    public function testAddNetscapeCookiesRejectsInvalidItems(): void
    {
        $req = Request::create('https://example.com');

        $this->expectException(RequestException::class);
        $req->addNetscapeCookies(['not-a-cookie']);
    }

    public function testTlsMethodsConfigureCurlOptions(): void
    {
        $tmpDir = sys_get_temp_dir();
        $certFile = tempnam($tmpDir, 'req_cert_');
        $keyFile = tempnam($tmpDir, 'req_key_');
        $this->assertNotFalse($certFile);
        $this->assertNotFalse($keyFile);

        try {
            $req = Request::create('https://example.com');
            $this->assertSame($req, $req->verifyTls(true));
            $this->assertSame($req, $req->verifyTls(false));
            $this->assertSame($req, $req->setTlsVersion(TlsVersion::TLS_1_2));
            $this->assertSame($req, $req->setTlsVersion(TlsVersion::TLS_1_2, TlsVersion::TLS_1_3));
            $this->assertSame($req, $req->setCaBundle($certFile));
            $this->assertSame($req, $req->setCaBundle($tmpDir));
            $this->assertSame($req, $req->setClientCertificate($certFile, $keyFile, 'secret', 'PEM'));
            $this->assertSame($req, $req->setTlsCiphers('DEFAULT@SECLEVEL=2', 'TLS_AES_256_GCM_SHA384'));
            $this->assertSame($req, $req->setTlsCiphers());
        } finally {
            @unlink($certFile);
            @unlink($keyFile);
        }
    }

    public function testSetCaBundleThrowsForMissingPath(): void
    {
        $req = Request::create('https://example.com');

        $this->expectException(RequestException::class);
        $req->setCaBundle(sys_get_temp_dir() . '/missing_ca_bundle_' . uniqid('', true));
    }

    public function testSetClientCertificateThrowsForMissingCert(): void
    {
        $req = Request::create('https://example.com');

        $this->expectException(RequestException::class);
        $req->setClientCertificate(sys_get_temp_dir() . '/missing_cert_' . uniqid('', true));
    }

    public function testSetClientCertificateThrowsForMissingKey(): void
    {
        $certFile = tempnam(sys_get_temp_dir(), 'req_cert_');
        $this->assertNotFalse($certFile);

        try {
            $req = Request::create('https://example.com');
            $this->expectException(RequestException::class);
            $req->setClientCertificate($certFile, sys_get_temp_dir() . '/missing_key_' . uniqid('', true));
        } finally {
            @unlink($certFile);
        }
    }

    public function testRunResetsHeaderCallbackEncodesEndpointAndThrowsCurlException(): void
    {
        $req = Request::create('file:///nonexistent_requests_test_file');
        $cbProp = new ReflectionProperty($req, 'headerCallback');
        $cb = $cbProp->getValue($req);
        $cb->rawResponseHeaders = 'stale';
        $cb->arrayResponseHeaders = ['X-Stale' => ['1']];

        try {
            $req->run('/users/john doe?a=1&b=2');
            $this->fail('Expected CurlException to be thrown');
        } catch (CurlException $e) {
            $this->assertInstanceOf(RequestException::class, $e);
        }

        $this->assertSame('', $cb->rawResponseHeaders);
        $this->assertSame([], $cb->arrayResponseHeaders);
        $this->assertSame(
            'file:///nonexistent_requests_test_file/users/john%20doe?a=1&b=2',
            curl_getinfo($req->getCurlInstance(), CURLINFO_EFFECTIVE_URL)
        );
    }

    public function testRunHandlesLocalFileRequestEndToEnd(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'req_body_');
        $this->assertNotFalse($tmpFile);
        file_put_contents($tmpFile, '{"status":"ok"}');

        try {
            $cookie = Cookie::create('example.com', false, '/', false, 0, 'token', 'abc123');
            $res = Request::create('file://' . $tmpFile)
                ->addNetscapeCookie($cookie)
                ->run();
            $this->assertSame('{"status":"ok"}', $res->body());
            $this->assertSame(['status' => 'ok'], $res->json(true));
            $this->assertCount(1, $res->cookies());
            $this->assertSame('abc123', $res->cookie('token')?->getValue());
        } finally {
            @unlink($tmpFile);
        }
    }
}
