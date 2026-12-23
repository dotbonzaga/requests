<?php

namespace Dotbonzaga\Requests;

enum TlsVersion: int
{
    case DEFAULT = CURL_SSLVERSION_DEFAULT;
    case TLS_1_0 = CURL_SSLVERSION_TLSv1_0;
    case TLS_1_1 = CURL_SSLVERSION_TLSv1_1;
    case TLS_1_2 = CURL_SSLVERSION_TLSv1_2;
    case TLS_1_3 = CURL_SSLVERSION_TLSv1_3;

    public function maxFlag(): int
    {
        return match ($this) {
            self::DEFAULT => CURL_SSLVERSION_MAX_DEFAULT,
            self::TLS_1_0 => CURL_SSLVERSION_MAX_TLSv1_0,
            self::TLS_1_1 => CURL_SSLVERSION_MAX_TLSv1_1,
            self::TLS_1_2 => CURL_SSLVERSION_MAX_TLSv1_2,
            self::TLS_1_3 => CURL_SSLVERSION_MAX_TLSv1_3,
        };
    }
}
