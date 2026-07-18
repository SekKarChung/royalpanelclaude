<?php
class SMMApi
{
    public $api_url = "";
    public $apiKEY = "";
    public function action($data, $api)
    {
        $ch = curl_init($api);
        curl_setopt_array($ch, [
            CURLOPT_ENCODING => "",
            CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
            CURLOPT_RETURNTRANSFER => 1,
            CURLOPT_POST => 1,
            CURLOPT_HEADER => 0,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_SSL_VERIFYPEER => 0,
            CURLOPT_SSL_VERIFYHOST => 0,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_POSTFIELDS => http_build_query($data),
            CURLOPT_USERAGENT => "Mozilla/4.0 (compatible; MSIE 5.01; Windows NT 5.0)",
            CURLOPT_TIMEOUT => 30,
        ]);
        $result = curl_exec($ch);

        // Capture HTTP status code for rate-limit / error detection
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if (curl_errno($ch) != 0 && empty($result)) {
            curl_close($ch);
            $ret = new stdClass();
            $ret->error = "Curl error: " . curl_error($ch);
            $ret->_http_code = $httpCode ?: 0;
            return $ret;
        }

        curl_close($ch);

        $decoded = json_decode($result);
        if ($decoded === null || (!is_object($decoded) && !is_array($decoded))) {
            $decoded = new stdClass();
            $decoded->error = "Invalid JSON response from provider API";
        }
        if (is_object($decoded)) {
            $decoded->_http_code = $httpCode;
        }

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
            CURLOPT_CONNECTTIMEOUT => 15,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                "jsonapi" => json_encode(
                    array_merge($this->data, $data),
                    JSON_UNESCAPED_UNICODE,
                ),
            ]),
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
