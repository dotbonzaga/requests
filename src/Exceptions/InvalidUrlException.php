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

    public function fromDomain(string $url): static
    {
        $domain = self::getDomain($url);
        return new static("Invalid domain: $domain");
    }

    public static function getDomain(string $url): string
    {
        return parse_url($url, PHP_URL_HOST);
    }
}