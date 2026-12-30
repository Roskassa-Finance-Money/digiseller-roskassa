<?php

declare(strict_types=1);

namespace DigisellerRosKassa;

final class Signature
{
    /** Digiseller: "key:value;" for every pair sorted by key, HMAC-SHA256, hex. */
    public static function digiseller(array $params, string $secret): string
    {
        ksort($params, SORT_STRING);
        $line = '';
        foreach ($params as $key => $value) {
            $line .= $key . ':' . $value . ';';
        }
        return hash_hmac('sha256', $line, $secret);
    }

    public static function checkDigiseller(array $params, string $secret, string $signature): bool
    {
        // An empty secret would let anyone compute a valid signature.
        return $secret !== '' && hash_equals(self::digiseller($params, $secret), strtolower($signature));
    }

    /** RosKassa payment form and notifications: md5(sorted query string + secret). */
    public static function roskassa(array $params, string $secret): string
    {
        ksort($params);
        return md5(self::query($params) . $secret);
    }

    /** Query string that does not depend on the arg_separator.output setting of the hosting. */
    public static function query(array $params): string
    {
        return http_build_query($params, '', '&', PHP_QUERY_RFC1738);
    }

    public static function checkRosKassa(array $params, string $secret, string $signature): bool
    {
        return $secret !== '' && hash_equals(self::roskassa($params, $secret), strtolower($signature));
    }
}
