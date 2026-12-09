<?php

declare(strict_types=1);

namespace MotoGuard\Sim;

final class HttpTransport implements Transport
{
    public int $errors = 0;
    public ?string $lastError = null;

    public function __construct(private float $timeout = 3.0) {}

    public function send(string $url, array $params, string $method = 'GET'): ?array
    {
        $query = http_build_query($params);
        $opts = [
            'method' => $method,
            'header' => "Accept: application/json\r\nUser-Agent: MotoGuard-Simulator/1.0\r\n",
            'timeout' => $this->timeout,
            'ignore_errors' => true,
        ];
        if ($method === 'POST') {
            $opts['header'] .= "Content-Type: application/x-www-form-urlencoded\r\n";
            $opts['content'] = $query;
        } else {
            $url .= (str_contains($url, '?') ? '&' : '?') . $query;
        }
        $body = @file_get_contents($url, false, stream_context_create(['http' => $opts]));
        $status = isset($http_response_header[0]) ? (int) (explode(' ', $http_response_header[0])[1] ?? 0) : 0;
        if ($body === false || $status !== 200) {
            ++$this->errors;
            $this->lastError = $status . ' ' . mb_substr((string) $body, 0, 120);

            return null;
        }
        $json = json_decode($body, true);

        return is_array($json) ? $json : [];
    }
}
