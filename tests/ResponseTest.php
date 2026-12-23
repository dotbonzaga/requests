<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use Dotbonzaga\Requests\Exceptions\ResponseException;
use Dotbonzaga\Requests\Response;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ResponseTest extends TestCase
{
    private function makeResponse(string $body = '{"ok":true,"count":2}'): Response
    {
        $headers = new stdClass();
        $headers->request = ['Host' => ['example.com']];
        $headers->response = ['Content-Type' => ['application/json']];

        $info = [
            'http_code' => 200,
            'total_time' => 0.123,
        ];

        return new Response($body, $headers, $info);
    }

    public function testHttpCodeAndGetInfo(): void
    {
        $response = $this->makeResponse();

        $this->assertSame(200, $response->httpCode());
        $this->assertSame(0.123, $response->getInfo('total_time'));
        $this->assertNull($response->getInfo('missing_key'));
        $this->assertNull($response->getInfo(false));
        $this->assertSame(['http_code' => 200, 'total_time' => 0.123], $response->getInfo(true));
    }

    public function testHeadersLookupIsCaseInsensitive(): void
    {
        $response = $this->makeResponse();

        $this->assertSame(['example.com'], $response->headerRequest('host'));
        $this->assertSame(['application/json'], $response->headerResponse('content-type'));
        $this->assertSame([], $response->headerResponse('x-missing'));
        $this->assertSame([
            'request' => ['Host' => ['example.com']],
            'response' => ['Content-Type' => ['application/json']],
        ], $response->allHeaders());
    }

    public function testJsonDecodesWithoutMutatingBody(): void
    {
        $response = $this->makeResponse();

        $this->assertSame(['ok' => true, 'count' => 2], $response->json(true));
        $this->assertIsString($response->body());

        $obj = $response->json(false);
        $this->assertInstanceOf(stdClass::class, $obj);
        $this->assertTrue($obj->ok);
    }

    public function testJsonThrowsOnInvalidOrScalarJson(): void
    {
        $invalid = $this->makeResponse('{invalid');

        $this->expectException(ResponseException::class);
        $invalid->json();
    }

    public function testJsonThrowsOnScalarValue(): void
    {
        $scalar = $this->makeResponse('"hello"');

        $this->expectException(ResponseException::class);
        $scalar->json();
    }

    public function testToJsonDefaultsToTrueAndSupportsToStringAndDebugInfo(): void
    {
        $response = $this->makeResponse();
        $response->toJson(associative: true);

        $this->assertSame(['ok' => true, 'count' => 2], $response->body());
        $this->assertSame('{"ok":true,"count":2}', (string) $response);

        $response->setDebug(true);
        $debug = (string) $response;
        $this->assertStringContainsString('# Headers-request', $debug);
        $this->assertStringContainsString('# Headers-response', $debug);
        $this->assertStringContainsString('# Curl information', $debug);
        $this->assertStringContainsString('{"ok":true,"count":2}', $debug);
    }

    public function testToJsonWithObjectAndRepeatedCalls(): void
    {
        $response = $this->makeResponse('{"a":1}');
        $response->toJson();

        $this->assertInstanceOf(stdClass::class, $response->body());
        $response->toJson();

        $this->assertSame('{"a":1}', (string) $response);
        $this->assertSame(['a' => 1], $response->json(true));
    }

    public function testToJsonWithConvertFalseDoesNotModifyBody(): void
    {
        $raw = '{"a":1}';
        $response = $this->makeResponse($raw);
        $response->toJson(false);

        $this->assertSame($raw, $response->body());
    }
}
