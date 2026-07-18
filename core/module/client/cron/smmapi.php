<?php
class SMMApi
{
    public $api_url = "";
    public $apiKEY = "";
    public function action($data, $api)
    {
        $ch = curl_init($api);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_USERAGENT => "SMMCron/1.0 (+cron-job.org)",
            CURLOPT_ENCODING => "",
            CURLOPT_HEADER => 0,
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_FOLLOWLOCATION => true,
        ]);
        $result = curl_exec($ch);

        // Capture HTTP status code for rate-limit / error detection
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch) != 0 && empty($result)) {
            curl_close($ch);
            return [
                "error" => "Curl error: " . curl_error($ch),
                "_http_code" => $httpCode ?: 0,
            ];
        }

        curl_close($ch);

        // Always decode to array for consistency
        $decoded = json_decode($result, true);
        if (!is_array($decoded)) {
            $decoded = [];
        }
        // Attach HTTP status code so callers can handle 429 etc.
        $decoded["_http_code"] = $httpCode;

        return $decoded;
    }
}
class socialsmedia_api
{
    private $data = [];
    function query($data = [])
    {
        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $data["apiurl"],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 12,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                "jsonapi" => json_encode(
                    array_merge($this->data, $data),
                    JSON_UNESCAPED_UNICODE,
                ),
            ]),
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1,
            CURLOPT_USERAGENT => "SMMCron/1.0 (+cron-job.org)",
        ]);
        $cr = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (curl_errno($ch) == 0 && !empty($cr)) {
            $decoded = @json_decode($cr, true);
            if (is_array($decoded)) {
                $decoded["_http_code"] = $httpCode;
            }
            return $decoded;
        } else {
            return ["error" => "Curl error", "_http_code" => $httpCode ?: 0];
        }
    }
}
