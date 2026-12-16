<?php

declare(strict_types=1);

namespace LiteCartDigitalGoods;

/**
 * Minimal cURL transport for webhook POSTs. Kept independent of LiteCart so it
 * can be unit tested and run from the background job and cron endpoint.
 */
final class CurlHttpTransport implements HttpTransport
{
    /**
     * @param array<string, string> $headers
     */
    public function send(string $method, string $url, array $headers, string $body, int $timeout): HttpResponse
    {
        if (!function_exists('curl_init')) {
            return new HttpResponse(null, '', 'PHP cURL extension is not available.');
        }

        $handle = curl_init($url);
        if ($handle === false) {
            return new HttpResponse(null, '', 'Could not initialize the cURL handle.');
        }

        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headerLines,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
        ]);

        $responseBody = curl_exec($handle);
        $statusCode = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = $responseBody === false ? (string) curl_error($handle) : '';
        curl_close($handle);

        if ($responseBody === false) {
            return new HttpResponse($statusCode > 0 ? $statusCode : null, '', $error !== '' ? $error : 'Request failed.');
        }

        return new HttpResponse($statusCode > 0 ? $statusCode : null, (string) $responseBody);
    }
}
