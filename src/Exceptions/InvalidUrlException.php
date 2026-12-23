<?php

namespace Dotbonzaga\Requests\Exceptions;

use Dotbonzaga\PhpUtils\Exceptions\RequestException;

use function parse_url;

class InvalidUrlException extends RequestException
{
    public static function fromUrl(string $url): static
    {
        return new static("Invalid url: $url");
    }

    public static function fromDomain(string $url): static
    {
        $domain = self::getDomain($url) ?? $url;
        return new static("Invalid domain: $domain");
    }

    public static function getDomain(string $url): ?string
    {
        $host = parse_url($url, PHP_URL_HOST);
        return \is_string($host) ? $host : null;
    }
}
