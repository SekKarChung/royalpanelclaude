<?php
namespace RoyalPanel\Provider;

/** One bounded transport for both public requests and workers. Never retries a purchase. */
final class Transport
{
    public static function post(string $url, array $fields, array $timeouts): array
    {
        return self::request($url, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($fields)], $timeouts);
    }

    /** Read-only GET with the same URL checks, TLS verification and size limit as post(). */
    public static function get(string $url, array $timeouts): array
    {
        return self::request($url, [CURLOPT_HTTPGET => true], $timeouts);
    }

    private static function request(string $url, array $method, array $timeouts): array
    {
        $parts = parse_url($url);
        if (!is_array($parts) || !in_array(strtolower($parts['scheme'] ?? ''), ['http','https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return ['body'=>null, 'status'=>0, 'error'=>'Invalid provider URL', 'retry_after'=>null];
        }
        $ch = curl_init($url);
        $body = ''; $retryAfter = null;
        curl_setopt_array($ch, $method + [
            CURLOPT_RETURNTRANSFER => false,
            CURLOPT_ENCODING => '',
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_USERAGENT => 'RoyalPanel/1.0',
            CURLOPT_CONNECTTIMEOUT => $timeouts[CURLOPT_CONNECTTIMEOUT],
            CURLOPT_TIMEOUT => $timeouts[CURLOPT_TIMEOUT],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
                if (stripos($line, 'Retry-After:') === 0) {
                    $value = trim(substr($line, 12));
                    $seconds = ctype_digit($value) ? (int)$value : max(1, (int)strtotime($value) - time());
                    $retryAfter = max(1, min(3600, $seconds));
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > 16 * 1024 * 1024) return 0;
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $transportError = curl_error($ch);
        $failed = curl_errno($ch) !== 0;
        curl_close($ch);
        return ['body'=>$failed ? null : $body, 'status'=>$httpCode,
            'error'=>$failed ? 'Curl error: ' . $transportError : null, 'retry_after'=>$retryAfter];
    }

    public static function decode(array $response, bool $associative): object|array
    {
        $decoded = $response['body'] === null ? null : json_decode($response['body'], $associative);
        if ($response['error'] !== null || (!is_object($decoded) && !is_array($decoded))) {
            $error = ['error'=>$response['error'] ?? 'Invalid JSON response from provider API',
                '_http_code'=>$response['status'], '_outcome_uncertain'=>true];
            return $associative ? $error : (object)$error;
        }
        // Catalog lists stay lists for the legacy web contract.
        if ($associative) {
            $decoded['_http_code'] = $response['status'];
            if ($response['retry_after'] !== null) $decoded['retry_after'] = $response['retry_after'];
        } elseif (is_object($decoded)) {
            $decoded->_http_code = $response['status'];
            if ($response['retry_after'] !== null) $decoded->retry_after = $response['retry_after'];
        }
        return $decoded;
    }
}

class Api
{
    public $api_url = '';
    public $apiKEY = '';
    public function __construct(private array $timeouts, private bool $associative) {}
    public function action($data, $api): object|array
    {
        return Transport::decode(Transport::post((string)$api, $data, $this->timeouts), $this->associative);
    }
}
class JsonApi
{
    public function __construct(private array $timeouts) {}
    public function query($data = []): array
    {
        return Transport::decode(Transport::post((string)($data['apiurl'] ?? ''),
            ['jsonapi'=>json_encode($data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)], $this->timeouts), true);
    }
}
