<?php

declare(strict_types=1);

namespace Dotbonzaga\Requests\Tests;

use Dotbonzaga\Requests\Methods;
use PHPUnit\Framework\TestCase;

final class MethodsTest extends TestCase
{
    public function testAllCasesHaveMatchingUppercaseStringValues(): void
    {
        $expected = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS', 'HEAD'];
        $actual = array_map(static fn (Methods $method): string => $method->value, Methods::cases());

        $this->assertSame($expected, $actual);
    }

    public function testTryFromResolvesValidAndRejectsInvalidMethods(): void
    {
        $this->assertSame(Methods::GET, Methods::tryFrom('GET'));
        $this->assertSame(Methods::OPTIONS, Methods::tryFrom('OPTIONS'));
        $this->assertNull(Methods::tryFrom('TRACE'));
    }
}
