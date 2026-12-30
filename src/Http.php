<?php

declare(strict_types=1);

namespace DigisellerRosKassa;

class Http
{
    /** @return array{code:int, body:string} code 0 means a network failure */
    public function request(string $method, string $url, string $body = '', array $headers = []): array
    {
        $ch = curl_init($url);
        $options = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_USERAGENT      => 'digiseller-roskassa/0.9',
        ];
        if ($method === 'POST') {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        curl_setopt_array($ch, $options);
        $response = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        return $response === false ? ['code' => 0, 'body' => ''] : ['code' => $code, 'body' => (string) $response];
    }
}
