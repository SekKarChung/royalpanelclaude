<?php
//settings.php
// NOTE: Schema migrations have been moved to CLI-only runner.
// Use: php core/module/admin/migrations/run_migration_cli.php

// Initialize potential message variables to prevent warnings in views
$error = null;
$errorText = '';
$success = null;
$successText = '';

// No-op stubs to neutralize any remaining logging calls
if (!function_exists('pm_log')) {
    function pm_log($event, $payload = []) {
        Logger::info('Payment method settings', ['event' => $event] + (is_array($payload) ? $payload : []), 'app');
    }
}
if (!function_exists('sm_log')) { function sm_log($event, $payload = []) { /* no-op */ } }
if (!function_exists('currency_log')) { function currency_log($event, $payload = []) { /* no-op */ } }

if (!function_exists('validate_provider_url')) {
    /**
     * Validate a provider API URL to prevent SSRF and API-key exfiltration.
     * Only HTTPS URLs to public hosts are allowed; internal/private IPs are blocked.
     *
     * @param string $url The URL to validate
     * @return array ['valid' => bool, 'error' => string]
     */
    function validate_provider_url(string $url): array {
        $url = trim($url);
        if ($url === '') {
            return ['valid' => false, 'error' => 'Provider API URL cannot be empty'];
        }

        // Require HTTPS
        $scheme = parse_url($url, PHP_URL_SCHEME);
        if ($scheme === null || $scheme === false) {
            return ['valid' => false, 'error' => 'Provider URL must include a scheme (https://)'];
        }
        if (strtolower($scheme) !== 'https') {
            return ['valid' => false, 'error' => 'Only HTTPS provider URLs are permitted'];
        }

        $host = parse_url($url, PHP_URL_HOST);
        if ($host === null || $host === false || $host === '') {
            return ['valid' => false, 'error' => 'Provider URL has no valid hostname'];
        }

        // Convert hostname to IP and block internal/reserved ranges
        $ip = gethostbyname($host);
        if ($ip === $host) {
            // gethostbyname failed to resolve; ensure it's not a raw IP
            $ip = $host;
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return ['valid' => false, 'error' => 'Provider URL resolves to a private or reserved IP address'];
        }

        // Block loopback explicitly
        $ipLong = ip2long($ip);
        if ($ipLong === false) {
            return ['valid' => false, 'error' => 'Provider URL hostname could not be resolved'];
        }
        // 127.0.0.0/8
        if (($ipLong & 0xFF000000) === 0x7F000000) {
            return ['valid' => false, 'error' => 'Provider URL must not point to localhost'];
        }

        return ['valid' => true, 'error' => ''];
    }
}

if (!function_exists('buildIntegrationIconUrl')) {
    /**
     * Build icon URL for an integration based on name or ID
     *
     * @param string $name Integration name
     * @param int $id Integration ID
     * @return string Icon URL path
     */
    function buildIntegrationIconUrl($name, $id) {
        // Define icon mapping by integration name (case-insensitive)
        $iconMap = [
            'Beamer' => 'Beamer.svg',
            'Getsitecontrol' => 'Getsitecontrol.svg',
            'Google Analytics 4' => 'Google Analytics.svg',
            'Google Analytics' => 'Google Analytics.svg',
            'Google Tag Manager' => 'Google Tag manager.svg',
            'JivoChat' => 'JivoChat.svg',
            'Onesignal' => 'Onesignal.svg',
            'Push alert' => 'Push alert.svg',
            'PushAlert' => 'Push alert.svg',
            'Smartsupp' => 'Smartsupp.svg',
            'Tawk.to' => 'Tawk.to.svg',
            'Tawk' => 'Tawk.to.svg',
            'Tidio' => 'Tidio.svg',
            'Zendesk Chat' => 'Zendesk Chat.svg',
            'Zendesk' => 'Zendesk Chat.svg',
            'Getbutton' => 'Getbutton.svg',
            'GetButton' => 'Getbutton.svg',
            'reCAPTCHA' => 'reCAPTCHA.svg',
            'AnnounceKit' => 'announcekit.svg',
            'Crisp' => 'crisp.svg',
            'Facebook Chat' => 'facebook-chat.svg',
            'Telegram' => 'telegram.svg',
            'WhatsApp' => 'whatsapp.svg',
            'SEO Settings' => 'Seo settings.png',
        ];

        // Map by ID for special integrations
        $idIconMap = [
            1 => 'Beamer.svg',
            2 => 'Getsitecontrol.svg',
            3 => 'Google Analytics.svg',
            4 => 'Google Tag manager.svg',
            5 => 'JivoChat.svg',
            6 => 'Onesignal.svg',
            7 => 'Push alert.svg',
            8 => 'Smartsupp.svg',
            9 => 'Tawk.to.svg',
            10 => 'Tidio.svg',
            11 => 'Zendesk Chat.svg',
            12 => 'Getbutton.svg',
            13 => 'reCAPTCHA.svg',
            14 => 'Seo settings.png',
            29 => 'whatsapp.svg',
            30 => 'announcekit.svg',
            31 => 'crisp.svg',
            32 => 'facebook-chat.svg',
            33 => 'telegram.svg',
        ];

        // Check ID map first
        if (isset($idIconMap[(int)$id])) {
            $filename = $idIconMap[(int)$id];
        }
        // Check name map (case-insensitive)
        elseif (isset($iconMap[$name])) {
            $filename = $iconMap[$name];
        }
        else {
            // Try to find partial match
            $nameLower = strtolower($name);
            foreach ($iconMap as $key => $value) {
                if (stripos($name, $key) !== false || stripos($key, $name) !== false) {
                    $filename = $value;
                    break;
                }
            }
            if (!isset($filename)) {
                // Fallback to default icon or empty
                $filename = 'default.svg';
            }
        }

        // Return the URL path to the icon
        return assets_url('images/integrations/' . $filename);
    }
}

if (!function_exists('assets_url')) {
    function assets_url($path = '') {
        $base = defined('BASE_URL') ? rtrim(BASE_URL, '/') : '';
        if (empty($base)) {
            // Fallback: construct from server variables
            $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $base = $scheme . '://' . $host;
        }
        return rtrim($base, '/') . '/assets/' . ltrim($path, '/');
    }
}

if (!function_exists('generalSettingsUpload')) {
    /**
     * Validate and store a general-settings image upload.
     *
     * @return array{path:string,error:string,uploaded:bool}
     */
    function generalSettingsUpload(string $field, string $currentPath): array {
        $file = $_FILES[$field] ?? null;
        if (!is_array($file) || (int)($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return ['path' => $currentPath, 'error' => '', 'uploaded' => false];
        }
        if ((int)($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return ['path' => $currentPath, 'error' => ucfirst($field) . ' upload failed.', 'uploaded' => false];
        }
        if ((int)($file['size'] ?? 0) <= 0 || (int)$file['size'] > 2 * 1024 * 1024) {
            return ['path' => $currentPath, 'error' => ucfirst($field) . ' must be a non-empty image no larger than 2 MB.', 'uploaded' => false];
        }
        $temporaryPath = (string)($file['tmp_name'] ?? '');
        $imageInfo = $temporaryPath !== '' ? @getimagesize($temporaryPath) : false;
        $mime = is_array($imageInfo) ? ($imageInfo['mime'] ?? '') : '';
        $extensions = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
        ];
        if (!isset($extensions[$mime])) {
            return ['path' => $currentPath, 'error' => ucfirst($field) . ' must be a JPEG, PNG, or GIF image.', 'uploaded' => false];
        }
        $relativePath = 'images/' . $field . '-' . bin2hex(random_bytes(12)) . '.' . $extensions[$mime];
        $absolutePath = rtrim((string)PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        if (!move_uploaded_file($temporaryPath, $absolutePath)) {
            return ['path' => $currentPath, 'error' => ucfirst($field) . ' could not be saved.', 'uploaded' => false];
        }
        return ['path' => $relativePath, 'error' => '', 'uploaded' => true];
    }
}

if (!function_exists('generalSettingsDeleteImage')) {
    function generalSettingsDeleteImage(string $relativePath): void {
        if ($relativePath === '' || !preg_match('#\Aimages/[A-Za-z0-9._-]+\z#', $relativePath)) {
            return;
        }
        $imagesRoot = realpath(rtrim((string)PATH, '/\\') . DIRECTORY_SEPARATOR . 'images');
        $filePath = realpath(rtrim((string)PATH, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $relativePath));
        if ($imagesRoot !== false && $filePath !== false && str_starts_with($filePath, $imagesRoot . DIRECTORY_SEPARATOR) && is_file($filePath)) {
            @unlink($filePath);
        }
    }
}

if (!route(2)):
    $route[2] = "general";
endif;

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

if (!empty($_SESSION["client"]["data"])):
    $data = $_SESSION["client"]["data"];
    foreach ($data as $key => $value)
    {
        $$key = $value;
    }
    unset($_SESSION["client"]);
endif;

$menuList = ["General" => "general", "Providers" => "providers", "Payment methods" => "payment-methods", "Modules" => "modules", "Integrations" => "integrations", "Notifications" => "alert", "Bonuses" => "payment-bonuses","Fake Order" => "site_count","Currency"=>"currency","Auto Reply"=>"subject", "Subscription Automation" => "subscription-automation" ];

if (route(2) == "general"):

    $access = !empty($user["access"]["general_settings"]);
    if ($access):

        $settings["user_balance_precision"] = $settings["user_balance_precision"] ?? 2;
        $settings["rate_rounding_precision"] = $settings["rate_rounding_precision"] ?? 4;
        $settings["minimum_dripfeed_interval"] = $settings["minimum_dripfeed_interval"] ?? 1;

        $currencies = $conn->prepare("SELECT * FROM currency WHERE nouse=:code ORDER BY name ASC");
        $currencies->execute(["code" => "2"]);
        $currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);

        $deleteColumn = route(3) === "delete-logo"
            ? "site_logo"
            : (route(3) === "delete-favicon" ? "favicon" : null);
        if ($deleteColumn !== null) {
            // S-ADM-06: POST-only mutation; the CSRF token must not travel in a URL.
            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                || !is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null)
                || $_POST["csrf_token"] === '' || $_SESSION["csrf_token"] === ''
                || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                $_SESSION["client"]["data"] = [
                    "error" => 1,
                    "errorText" => "Invalid CSRF token.",
                ];
                header("Location:" . site_url("admin/settings/general"));
                exit;
            }
            $oldPath = (string)($settings[$deleteColumn] ?? "");
            $delete = $conn->prepare("UPDATE settings SET {$deleteColumn}='' WHERE id=:id");
            if ($delete->execute(["id" => 1])) {
                generalSettingsDeleteImage($oldPath);
                $_SESSION["client"]["data"] = [
                    "success" => 1,
                    "successText" => ucfirst(str_replace("site_", "", $deleteColumn)) . " removed.",
                ];
            }
            header("Location:" . site_url("admin/settings/general"));
            exit;
        }

        if ($_POST):
            $submittedToken = (string)($_POST["csrf_token"] ?? "");
            $sessionToken = (string)($_SESSION["csrf_token"] ?? "");
            if ($submittedToken === "" || $sessionToken === "" || !hash_equals($sessionToken, $submittedToken)):
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF token.";
                header("Location:" . site_url("admin/settings/general"));
                exit;
            endif;

            $name = trim((string)($_POST["name"] ?? ""));
            $siteCurrency = filter_var($_POST["site_currency"] ?? null, FILTER_VALIDATE_INT);
            $balancePrecision = filter_var($_POST["user_balance_precision"] ?? null, FILTER_VALIDATE_INT);
            $ratePrecision = filter_var($_POST["rate_rounding_precision"] ?? null, FILTER_VALIDATE_INT);
            $minimumInterval = filter_var($_POST["minimum_dripfeed_interval"] ?? null, FILTER_VALIDATE_INT);
            $errors = [];
            if ($name === "") {
                $errors[] = "Panel name cannot be empty.";
            } elseif (mb_strlen($name) > 255) {
                $errors[] = "Panel name cannot exceed 255 characters.";
            }
            if ($balancePrecision === false || !in_array((int)$balancePrecision, [0, 1, 2, 3], true)) {
                $errors[] = "Select a valid user balance rounding format.";
            }
            if ($ratePrecision === false || !in_array((int)$ratePrecision, [0, 1, 2, 3, 4], true)) {
                $errors[] = "Select a valid services and orders rate rounding format.";
            }
            if ($minimumInterval === false || (int)$minimumInterval < 1 || (int)$minimumInterval > 525600) {
                $errors[] = "Minimum drip-feed interval must be between 1 and 525600 minutes.";
            }

            $currencyCheck = $conn->prepare("SELECT id FROM currency WHERE id=:id AND nouse=:nouse LIMIT 1");
            $currencyCheck->execute(["id" => (int)$siteCurrency, "nouse" => "2"]);
            if ($siteCurrency === false || !$currencyCheck->fetchColumn()) {
                $errors[] = "Select a valid active currency.";
            }

            $logoUpload = generalSettingsUpload("logo", (string)($settings["site_logo"] ?? ""));
            $faviconUpload = generalSettingsUpload("favicon", (string)($settings["favicon"] ?? ""));
            if ($logoUpload["error"] !== "") $errors[] = $logoUpload["error"];
            if ($faviconUpload["error"] !== "") $errors[] = $faviconUpload["error"];

            if ($errors !== []):
                if ($logoUpload["uploaded"]) generalSettingsDeleteImage($logoUpload["path"]);
                if ($faviconUpload["uploaded"]) generalSettingsDeleteImage($faviconUpload["path"]);
                $errorText = $errors[0];
                $error = 1;
            else:
                $enumFields = [
                    "enable_transfer_funds" => [1, 2], "coupon_code" => [1, 2],
                    "site_maintenance" => [1, 2], "resetpass" => [1, 2],
                    "cr_onn" => [1, 2], "terms_checkbox" => [1, 2],
                    "name_secret" => [1, 2], "skype_area" => [1, 2],
                    "ticket_system" => [1, 2], "registration_page" => [1, 2],
                    "neworder_terms" => [1, 2], "service_list" => [1, 2],
                    "auto_refill" => [1, 2], "avarage" => [1, 2],
                    "sms_verify" => [1, 2], "mail_verify" => [1, 2],
                    "otp" => [1, 2], "google" => [1, 2],
                    "notifacon_popup" => [1, 2], "panner_confirmation" => [1, 2],
                    "ser_sync" => [1, 2],
                ];
                $values = [];
                foreach ($enumFields as $field => $allowedValues) {
                    $fallbackKey = $field === "resetpass" ? "resetpass_page" : ($field === "registration_page" ? "register_page" : $field);
                    $candidate = filter_var($_POST[$field] ?? ($settings[$fallbackKey] ?? 1), FILTER_VALIDATE_INT);
                    $values[$field] = in_array((int)$candidate, $allowedValues, true) ? (int)$candidate : (int)($settings[$fallbackKey] ?? 1);
                }
                $maxTicket = filter_var($_POST["max_ticket"] ?? ($settings["max_ticket"] ?? 2), FILTER_VALIDATE_INT);
                if (!in_array((int)$maxTicket, [1,2,3,4,5,6,7,8,9,99], true)) $maxTicket = 2;
                $fundsTransferFees = filter_var($_POST["fundstransfer_fees"] ?? ($settings["fundstransfer_fees"] ?? 0), FILTER_VALIDATE_FLOAT);
                $fundsTransferFees = $fundsTransferFees === false ? 0 : min(100, max(0, (float)$fundsTransferFees));

                $timezone = filter_var($_POST["timezone"] ?? ($settings["site_timezone"] ?? 0), FILTER_VALIDATE_INT);
                $validTimezoneOffsets = array_map(static fn(array $zone): int => (int)$zone["timezone"], $timezones);
                if ($timezone === false || !in_array((int)$timezone, $validTimezoneOffsets, true)) {
                    $timezone = (int)($settings["site_timezone"] ?? 0);
                }

                $oldLogo = (string)($settings["site_logo"] ?? "");
                $oldFavicon = (string)($settings["favicon"] ?? "");
                try {
                    $conn->beginTransaction();
                // Rebase while settings still contains the old base ID. This is
                // essential: the rebase also converts all base-denominated data.
                if ((int)($settings["site_currency"] ?? 0) !== (int)$siteCurrency) {
                    currencyRebase($conn, (int)$siteCurrency);
                }
                $update = $conn->prepare("UPDATE settings SET
            ser_sync=:sync,
			site_maintenance=:site_maintenance,
			resetpass_page=:resetpass_page,
			site_name=:name,
			enable_transfer_funds=:enable_transfer_funds,

			coupon_code=:coupon_code,

			music_url=:music_url,
			site_logo=:logo,
			site_timezone=:timezone,
			site_currency=:site_currency,

				cr_onn=:cr_onn,



		    terms_checkbox=:terms_checkbox,
			favicon=:fv,
			max_ticket=:max_ticket,
			name_secret=:name_secret,
			skype_area=:skype_area,
			ticket_system=:ticket_system,
			register_page=:registration_page,
			neworder_terms=:neworder_terms,
			service_list=:service_list,
			auto_refill=:auto_refill,
            avarage=:avarage,
            sms_verify=:sms_verify,
            mail_verify=:mail_verify,

            otp=:otp,

            google=:google,
                        gkey=:gkey,
            gsecret=:gsecret,

			custom_header=:custom_header,
			custom_footer=:custom_footer,
		    fundstransfer_fees=:fundstransfer_fees,
		    notifacon_popup=:notifacon_popup,
			notifications_message=:notifications_message,
			notifications_url=:notifications_url,
			notifications_url_text=:notifications_url_text,
		    banner_text_ar=:banner_text_ar,
		     banner_text_en=:banner_text_en,
		     panner_confirmation=:panner_confirmation,
			banner_url=:banner_url,
			scraper_proxy=:scraper_proxy,
            user_balance_precision=:user_balance_precision,
            rate_rounding_precision=:rate_rounding_precision,
            minimum_dripfeed_interval=:minimum_dripfeed_interval
			WHERE id=:id ");
                $ok = $update->execute(array(
                    "enable_transfer_funds"=> $values["enable_transfer_funds"],

                    "coupon_code" => $values["coupon_code"],

                "music_url"=> trim((string)($_POST["music_url"] ?? "")),
                    "id" => 1,
                    "sync" => $values["ser_sync"],
                    "site_maintenance" => $values["site_maintenance"],
                    "resetpass_page" => $values["resetpass"],
                    "name" => $name,
                    "max_ticket" => $maxTicket,
                    "logo" => $logoUpload["path"],
                    "timezone" => $timezone,
                    "fv" => $faviconUpload["path"],
                    "site_currency" => (int)$siteCurrency,

                    "cr_onn" => $values["cr_onn"],


                    "terms_checkbox" => $values["terms_checkbox"],
                    "name_secret" => $values["name_secret"],
                    "skype_area" => $values["skype_area"],
                    "ticket_system" => $values["ticket_system"],
                    "registration_page" => $values["registration_page"],
                    "neworder_terms" => $values["neworder_terms"],
                    "service_list" => $values["service_list"],
                    "panner_confirmation" => $values["panner_confirmation"],
                    "auto_refill" => $values["auto_refill"],
                    "avarage" => $values["avarage"],
                    "sms_verify" => $values["sms_verify"],
                    "mail_verify" => $values["mail_verify"],

                    "otp"=> $values["otp"],


                    "google"=> $values["google"],
                                        "gkey"=> (string)($_POST["gkey"] ?? ""),

                                        "gsecret"=> (string)($_POST["gsecret"] ?? ""),

                    "custom_footer" => (string)($_POST["custom_footer"] ?? ""),
                    "custom_header" => (string)($_POST["custom_header"] ?? ""),
                    "fundstransfer_fees" => $fundsTransferFees,
                    "notifacon_popup" => $values["notifacon_popup"],
                 "notifications_message" => (string)($_POST["notifications_message"] ?? ($settings["notifications_message"] ?? "")),
                 "notifications_url" => (string)($_POST["notifications_url"] ?? ($settings["notifications_url"] ?? "")),
                 "notifications_url_text" => (string)($_POST["notifications_url_text"] ?? ($settings["notifications_url_text"] ?? "")),
                    "banner_text_ar"=> (string)($_POST["banner_text_ar"] ?? ""),
                     "banner_text_en"=> (string)($_POST["banner_text_en"] ?? ""),
                    "banner_url"=> trim((string)($_POST["banner_url"] ?? "")),
                    "scraper_proxy"=> trim((string)($_POST["scraper_proxy"] ?? "")),
                    "user_balance_precision" => (int)$balancePrecision,
                    "rate_rounding_precision" => (int)$ratePrecision,
                    "minimum_dripfeed_interval" => (int)$minimumInterval,
                ));

                if (!$ok) {
                    throw new RuntimeException("Settings update failed.");
                }
                        if ((int)($settings["site_currency"] ?? 0) === (int)$siteCurrency) {
                            $conn->prepare("UPDATE currency SET `default`='2' WHERE id<>:id")->execute(["id" => (int)$siteCurrency]);
                            $conn->prepare("UPDATE currency SET `default`='1', status='1', nouse='2', rate=1, value=1, inverse_value=1 WHERE id=:id")
                                ->execute(["id" => (int)$siteCurrency]);
                        }
                        $conn->commit();
                        if ($logoUpload["uploaded"] && $oldLogo !== $logoUpload["path"]) generalSettingsDeleteImage($oldLogo);
                        if ($faviconUpload["uploaded"] && $oldFavicon !== $faviconUpload["path"]) generalSettingsDeleteImage($oldFavicon);
                        $_SESSION["client"]["data"]["success"] = 1;
                        $_SESSION["client"]["data"]["successText"] = "General settings updated successfully.";
                        header("Location:" . site_url("admin/settings/general"));
                        exit;
                    } catch (Throwable $e) {
                        if ($conn->inTransaction()) { $conn->rollBack(); }
                        if ($logoUpload["uploaded"]) generalSettingsDeleteImage($logoUpload["path"]);
                        if ($faviconUpload["uploaded"]) generalSettingsDeleteImage($faviconUpload["path"]);
                        error_log("General settings update failed: " . $e->getMessage());
                        $errorText = "General settings could not be updated. Please try again.";
                        $error = 1;
                    }
            endif;
        endif;
    endif;


elseif (route(2) == "currency"):
    $access = !empty($user["access"]["currency_settings"]);
    $currencyAction = (string) (route(3) ?? '');
    $currencyJson = static function (bool $success, string $message, array $extra = []) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(array_merge([
            'success' => $success,
            'message' => $message,
            't' => $success ? 'success' : 'error',
            'm' => $message,
            's' => $success ? 'success' : 'error',
            'r' => $success ? site_url('admin/settings/currency') : '',
            'time' => 1,
        ], $extra), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    };

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $currencyAction !== '') {
        if (!$access) $currencyJson(false, 'Access denied.');
        $submittedToken = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? ''));
        $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
        if ($submittedToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $submittedToken)) {
            $currencyJson(false, 'Invalid security token. Please refresh and try again.');
        }

        try {
            if ($currencyAction === 'add') {
                $code = currencyNormaliseCode($_POST['name'] ?? '');
                $symbol = trim((string) ($_POST['symbol'] ?? ''));
                $displayName = trim((string) ($_POST['display_name'] ?? $code));
                $value = $_POST['value'] ?? null;
                if ($code === '') throw new InvalidArgumentException('Currency code must contain exactly three letters.');
                if ($symbol === '' || mb_strlen($symbol) > 16) throw new InvalidArgumentException('Currency symbol must be between 1 and 16 characters.');
                if ($displayName === '' || mb_strlen($displayName) > 255) throw new InvalidArgumentException('Currency name must be between 1 and 255 characters.');
                if (!currencyValidRate($value)) throw new InvalidArgumentException('Exchange rate must be a positive number.');

                $conn->beginTransaction();
                $exists = $conn->prepare('SELECT id FROM currency WHERE name=:name LIMIT 1 FOR UPDATE');
                $exists->execute(['name' => $code]);
                $id = (int) $exists->fetchColumn();
                $isBase = (int)$settings['site_currency'] === $id;
                $rate = $isBase ? 1.0 : (float) $value;
                if ($id > 0) {
                    $stmt = $conn->prepare("UPDATE currency SET display_name=:display_name, symbol=:symbol, value=:value,
                        inverse_value=:inverse, status='1', nouse='2', rate=1, rate_updated_at=NOW() WHERE id=:id");
                    $stmt->execute(['display_name'=>$displayName, 'symbol'=>$symbol, 'value'=>$rate, 'inverse'=>currencyInverse($rate), 'id'=>$id]);
                } else {
                    $sort = (int) $conn->query('SELECT COALESCE(MAX(sort_order),0)+1 FROM currency')->fetchColumn();
                    $stmt = $conn->prepare("INSERT INTO currency (sort_order,symbol,value,name,display_name,status,`default`,nouse,rate,inverse_value,rate_updated_at)
                        VALUES (:sort,:symbol,:value,:name,:display_name,'1','2','2',1,:inverse,NOW())");
                    $stmt->execute(['sort'=>$sort, 'symbol'=>$symbol, 'value'=>$rate, 'name'=>$code, 'display_name'=>$displayName, 'inverse'=>currencyInverse($rate)]);
                }
                $conn->commit();
                $currencyJson(true, $code . ' was added.');
            }

            if ($currencyAction === 'edit') {
                $id = filter_var(route(4), FILTER_VALIDATE_INT);
                $symbol = trim((string) ($_POST['symbol'] ?? ''));
                $displayName = trim((string) ($_POST['display_name'] ?? ''));
                $value = $_POST['currencyvalue'] ?? null;
                $status = filter_var($_POST['status'] ?? null, FILTER_VALIDATE_INT);
                if (!$id) throw new InvalidArgumentException('Invalid currency id.');
                if ($symbol === '' || mb_strlen($symbol) > 16) throw new InvalidArgumentException('Currency symbol must be between 1 and 16 characters.');
                if ($displayName === '' || mb_strlen($displayName) > 255) throw new InvalidArgumentException('Currency name must be between 1 and 255 characters.');
                if (!currencyValidRate($value)) throw new InvalidArgumentException('Exchange rate must be a positive number.');
                if (!in_array((int) $status, [1, 2], true)) throw new InvalidArgumentException('Invalid currency status.');
                $rowStmt = $conn->prepare("SELECT id FROM currency WHERE id=:id AND nouse='2' LIMIT 1");
                $rowStmt->execute(['id' => $id]);
                if (!$rowStmt->fetchColumn()) throw new InvalidArgumentException('Currency not found.');
                $isBase = (int) $settings['site_currency'] === (int) $id;
                $rate = $isBase ? 1.0 : (float) $value;
                $status = $isBase ? 1 : (int) $status;
                $stmt = $conn->prepare("UPDATE currency SET display_name=:display_name, symbol=:symbol, status=:status,
                    value=:value, inverse_value=:inverse, rate=1, rate_updated_at=NOW() WHERE id=:id");
                $stmt->execute(['display_name'=>$displayName, 'symbol'=>$symbol, 'status'=>$status, 'value'=>$rate, 'inverse'=>currencyInverse($rate), 'id'=>$id]);
                $currencyJson(true, 'Currency updated.');
            }

            if ($currencyAction === 'delete') {
                $id = filter_var(route(4), FILTER_VALIDATE_INT);
                if (!$id) throw new InvalidArgumentException('Invalid currency id.');
                if ((int) $id === (int) $settings['site_currency']) throw new InvalidArgumentException('The default currency cannot be removed.');
                $stmt = $conn->prepare("UPDATE currency SET nouse='1', status='2' WHERE id=:id AND nouse='2'");
                $stmt->execute(['id' => $id]);
                if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('Currency not found.');
                $currencyJson(true, 'Currency removed.');
            }

            if ($currencyAction === 'toggle_rate') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                $rateStatus = (string) ($_POST['rate_status'] ?? '');
                if (!$id || !in_array($rateStatus, ['on', 'off'], true)) throw new InvalidArgumentException('Invalid parameters.');
                if ((int) $id === (int) $settings['site_currency']) throw new InvalidArgumentException('The base currency rate is always 1 and cannot auto-update.');
                $stmt = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id AND nouse='2'");
                $stmt->execute(['rate' => $rateStatus === 'on' ? 2 : 1, 'id' => $id]);
                if ($stmt->rowCount() !== 1) throw new InvalidArgumentException('Currency not found or status is unchanged.');
                $currencyJson(true, 'Auto-rate setting updated.');
            }

            if ($currencyAction === 'set_default') {
                $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
                if (!$id) throw new InvalidArgumentException('Invalid currency id.');
                $conn->beginTransaction();
                currencyRebase($conn, (int) $id);
                $conn->commit();
                unset($_SESSION['curid']);
                $currencyJson(true, 'Default currency changed and all rates were rebased.');
            }

            if ($currencyAction === 'update_all_rates') {
                $conn->beginTransaction();
                $result = currencyApplyFloatrates($conn, (int) $settings['site_currency'], true);
                $conn->commit();
                $message = $result['updated'] . ' automatic exchange rates updated.';
                if ($result['missing']) $message .= ' No provider rate for: ' . implode(', ', $result['missing']) . '.';
                $currencyJson(true, $message, ['updated' => $result['updated'], 'provider_date' => $result['date']]);
            }

            if ($currencyAction === 'sync_catalogue') {
                $conn->beginTransaction();
                $result = currencyImportFloatratesCatalogue($conn, (int) $settings['site_currency']);
                $conn->commit();
                $currencyJson(true, $result['imported'] . ' currencies added and ' . $result['updated'] . ' refreshed.', $result);
            }

            if ($currencyAction === 'save_order') {
                $order = $_POST['order'] ?? [];
                if (!is_array($order) || $order === []) throw new InvalidArgumentException('Invalid order data.');
                $ids = array_map(static fn($id) => filter_var($id, FILTER_VALIDATE_INT), $order);
                if (in_array(false, $ids, true) || count($ids) !== count(array_unique($ids))) throw new InvalidArgumentException('Currency order contains invalid or duplicate ids.');
                $placeholders = implode(',', array_fill(0, count($ids), '?'));
                $check = $conn->prepare("SELECT COUNT(*) FROM currency WHERE nouse='2' AND id IN ($placeholders)");
                $check->execute($ids);
                if ((int) $check->fetchColumn() !== count($ids)) throw new InvalidArgumentException('Currency order contains unavailable currencies.');
                $conn->beginTransaction();
                $stmt = $conn->prepare('UPDATE currency SET sort_order=:position WHERE id=:id');
                foreach ($ids as $position => $id) $stmt->execute(['position' => $position + 1, 'id' => $id]);
                $conn->commit();
                $currencyJson(true, 'Currency order saved.');
            }

            $currencyJson(false, 'Unknown currency action.');
        } catch (Throwable $e) {
            if ($conn->inTransaction()) $conn->rollBack();
            error_log('Currency settings action failed: ' . $e->getMessage());
            $currencyJson(false, $e instanceof InvalidArgumentException ? $e->getMessage() : 'Currency operation failed. Please try again.');
        }
    }

    if ($access):
        $currencies = $conn->prepare("SELECT * FROM currency WHERE nouse='2' ORDER BY CASE WHEN `default`='1' THEN 0 ELSE 1 END, sort_order ASC, name ASC");
        $currencies->execute();
        $currencies = $currencies->fetchAll(PDO::FETCH_ASSOC);
    endif;
elseif( route(2) == "site_count" ):
    $access = !empty($user["access"]["general_settings"]) || !empty($user["access"]["admin_access"]);

    if ($access):
        if($_POST):
            if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST["csrf_token"] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]))):
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF token.";
                header("Location:" . site_url("admin/settings/site_count"));
                exit;
            endif;

            $min = isset($_POST["min"]) ? (int)$_POST["min"] : 0;
            $fake_order_max = isset($_POST["fake_order_max"]) ? (int)$_POST["fake_order_max"] : 0;
            $fake_order_service_enabled = isset($_POST["fake_order_service_enabled"]) ? (int)$_POST["fake_order_service_enabled"] : 1;

            if ($min < 0) { $min = 0; }
            if ($fake_order_max < 0) { $fake_order_max = 0; }

            if ($fake_order_max < $min) {
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Max value must be greater than or equal to Min value.";
                header("Location:" . site_url("admin/settings/site_count"));
                exit;
            }

            if (!in_array($fake_order_service_enabled, [1, 2])) { $fake_order_service_enabled = 1; }

            try {
                $conn->beginTransaction();
                $updateStmt = $conn->prepare("UPDATE settings SET fake_order_service_enabled=:fake_order_service_enabled, fake_order_max=:fake_order_max, `min`=:min WHERE id=:id");
                $success = $updateStmt->execute(array(
                    "fake_order_service_enabled" => $fake_order_service_enabled,
                    "fake_order_max" => $fake_order_max,
                    "min" => $min,
                    "id" => 1
                ));

                if ($success):
                    $conn->commit();
                    $_SESSION["client"]["data"]["success"] = 1;
                    $_SESSION["client"]["data"]["successText"] = "Fake order settings saved successfully.";
                else:
                    $conn->rollBack();
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Failed to save settings.";
                endif;

            } catch (Exception $e) {
                if ($conn->inTransaction()) { $conn->rollBack(); }
                $_SESSION["client"]["data"]["error"] = 1;
                $_SESSION["client"]["data"]["errorText"] = "Database error occurred.";
            }

            header("Location:" . site_url("admin/settings/site_count"));
            exit;
        endif;
    endif;

elseif (route(2) == "rate" && $_POST):
    // CSRF protection
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        echo "0"; exit();
    }
    $id = (int)$_POST["id"];
    $ok = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id")
               ->execute(["rate"=>2,"id"=>$id]);
    echo $ok ? "1" : "0"; exit();

elseif (route(2) == "rates" && $_POST):
    // CSRF protection
    if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
        http_response_code(403);
        echo "0"; exit();
    }
    $id = (int)$_POST["id"];
    $ok = $conn->prepare("UPDATE currency SET rate=:rate WHERE id=:id")
               ->execute(["rate"=>1,"id"=>$id]);
    echo $ok ? "1" : "0"; exit();

elseif (route(2) == "payment-methods"):
    $titleAdmin = "Payment Methods";
    $access = $user["access"]["payments"];
    if ($access):

        pm_log('init', ['route'=>route(3)]); // Do not log POST body - contains payment credentials

        if (route(3) == "edit" && $_POST):
            $id = route(4);
            pm_log('edit_request', ['id'=>$id, 'post_keys'=>array_keys($_POST)]);

            // CSRF validation
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || (!is_string($_POST['csrf_token'] ?? null) || !is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_POST['csrf_token'], $_SESSION['csrf_token']))) {
                pm_log('edit_csrf_fail', ['id'=>$id]);
                echo json_encode(["s" => "error", "m" => "Invalid CSRF token"]);
                exit();
            }

            if (strtolower((string) $id) === "perfectmoney") {
                echo json_encode(["s" => "error", "m" => "Perfect Money has been retired and cannot be edited."]);
                exit();
            }

            if (empty($id)) {
                $error = 1;
                $errorText = "Invalid payment method ID.";
                $icon = "error";
                echo json_encode(["s" => "error", "m" => $errorText]);
                exit();
            }

            // Validate numeric inputs
            $min = isset($_POST['min']) ? filter_var($_POST['min'], FILTER_VALIDATE_FLOAT) : null;
            $max = isset($_POST['max']) ? filter_var($_POST['max'], FILTER_VALIDATE_FLOAT) : null;
            $method_type = isset($_POST['method_type']) ? (int)$_POST['method_type'] : 1;

            if ($min === false) {
                echo json_encode(["s" => "error", "m" => "Minimum payment must be a valid number"]);
                exit();
            }

            if ($max === false) {
                echo json_encode(["s" => "error", "m" => "Maximum payment must be a valid number"]);
                exit();
            }

            if (!in_array($method_type, [1, 2])) {
                echo json_encode(["s" => "error", "m" => "Invalid method type"]);
                exit();
            }

            if (!countRow(["table" => "payment_methods", "where" => ["method_get" => $id]])):
                pm_log('edit_invalid_method', ['id'=>$id]);
                $error = 1;
                $icon = "error";
                $errorText = "Please choose valid payment method";
            else:
                // Begin transaction for data consistency
                $conn->beginTransaction();
                try {
                    $extras = $_POST;
                    unset($extras['min']);
                    unset($extras['max']);
                    unset($extras['method_type']);
                    unset($extras['csrf_token']);

                    $update = $conn->prepare("UPDATE payment_methods SET method_min=:min, method_max=:max, method_type=:type, method_extras=:extras WHERE method_get=:id ");
                    $ok = $update->execute(array(
                        "id" => $id,
                        "min" => $min,
                        "max" => $max,
                        "type" => $method_type,
                        "extras" => json_encode($extras, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE)
                    ));

                    if ($ok):
                        // Log the change for audit trail
                        $audit_log = $conn->prepare("INSERT INTO payment_method_audit (method_id, admin_id, action, changes, ip_address) VALUES (:method_id, :admin_id, :action, :changes, :ip)");
                        $audit_log->execute([
                            'method_id' => $id,
                            'admin_id' => $user['client_id'] ?? $user['id'] ?? 0,
                            'action' => 'update',
                            'changes' => json_encode(['min'=>$min, 'max'=>$max, 'type'=>$method_type]),
                            'ip' => $_SERVER['REMOTE_ADDR']
                        ]);

                        $conn->commit();
                        pm_log('edit_success', ['id'=>$id]);
                        $error = 1;
                        $icon = "success";
                        $errorText = "Payment method updated successfully";
                    else:
                        throw new Exception("Update failed");
                    endif;
                } catch (Exception $e) {
                    $conn->rollBack();
                    pm_log('edit_failed', ['id'=>$id, 'error'=>$e->getMessage()]);
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed: " . $e->getMessage();
                }
            endif;
            pm_log('edit_respond', ['id'=>$id, 'status'=>$icon, 'message'=>$errorText]);
            echo json_encode(["s" => $icon, "m" => $errorText, "r" => site_url("admin/settings/payment-methods")]);
            exit();
        elseif (route(3) == "type"):
            header('Content-Type: text/plain; charset=utf-8');
            pm_log('type_request', ['id'=>$id ?? 0, 'type'=>$type ?? '']); // Do not log full POST - may contain credentials
            if (function_exists('currency_log')) { currency_log('type_handler_enter', ['post'=>$_POST]); }
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                pm_log('type_bad_method', ['method'=>$_SERVER['REQUEST_METHOD']]);
                if (function_exists('currency_log')) { currency_log('type_bad_method', ['method'=>$_SERVER['REQUEST_METHOD']]); }
                echo "0";
                exit();
            }

            $id = isset($_POST["id"]) ? (int)$_POST["id"] : 0;
            $type = isset($_POST["type"]) ? (string)$_POST["type"] : '';
            $token = isset($_POST["csrf_token"]) ? $_POST["csrf_token"] : null;

            if (empty($token) || !isset($_SESSION['csrf_token']) || (!is_string($token) || !is_string($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $token))) {
                pm_log('type_csrf_fail', ['id'=>$id]);
                if (function_exists('currency_log')) { currency_log('type_csrf_fail', ['id'=>$id]); }
                echo "0";
                exit();
            }
            if (function_exists('currency_log')) { currency_log('type_csrf_ok', ['id'=>$id]); }

            if ($type == "off"):
                $type = 1;
            elseif ($type == "on"):
                $type = 2;
            else:
                pm_log('type_invalid_param', ['id'=>$id, 'type'=>$_POST['type']]);
                if (function_exists('currency_log')) { currency_log('type_invalid_param', ['id'=>$id, 'type'=>$_POST['type']]); }
                echo "0";
                exit();
            endif;
            if ($id <= 0) { pm_log('type_invalid_id', ['id'=>$id]); if (function_exists('currency_log')) { currency_log('type_invalid_id', ['id'=>$id]); } echo "0"; exit(); }
            $methodLookup = $conn->prepare("SELECT method_get FROM payment_methods WHERE id=:id LIMIT 1");
            $methodLookup->execute(["id" => $id]);
            if (strtolower((string) $methodLookup->fetchColumn()) === "perfectmoney") {
                pm_log('type_retired_method', ['id' => $id]);
                echo "0";
                exit();
            }
            $update = $conn->prepare("UPDATE payment_methods SET method_type=:type WHERE id=:id ");
            $ok = $update->execute(array(
                "id" => $id,
                "type" => $type
            ));
            if ($ok):
                pm_log('type_success', ['id'=>$id, 'type'=>$type]);
                if (function_exists('currency_log')) { currency_log('type_sql_ok', ['id'=>$id, 'type'=>$type]); }
                echo "1";
            else:
                pm_log('type_failed', ['id'=>$id, 'pdo_error'=>$update->errorInfo()]);
                if (function_exists('currency_log')) { currency_log('type_sql_fail', ['id'=>$id, 'err'=>$update->errorInfo()]); }
                echo "0";
            endif;
            exit();
        endif;
        // Search and pagination parameters
        $items_per_page = 20;
        $current_page = isset($_GET['page']) ? max(1, (int)$_GET['page']) : 1;
        $offset = ($current_page - 1) * $items_per_page;
        $search = isset($_GET['search']) ? trim($_GET['search']) : '';

        // Base query with optional search
        // Retired gateways stay in the database for payment-history integrity,
        // but must never be offered or managed as active payment methods.
        $where_clause = "COALESCE(method_visible, 1) = 1 AND LOWER(method_get) <> 'perfectmoney'";
        $search_param = '%' . $search . '%';

        if (!empty($search)) {
            $where_clause .= " AND (method_name LIKE :search OR method_get LIKE :search2)";
            $count_sql = "SELECT COUNT(*) as total FROM payment_methods WHERE $where_clause";
            $count_stmt = $conn->prepare($count_sql);
            $count_stmt->execute(['search' => $search_param, 'search2' => $search_param]);
        } else {
            $count_sql = "SELECT COUNT(*) as total FROM payment_methods WHERE $where_clause";
            $count_stmt = $conn->prepare($count_sql);
            $count_stmt->execute();
        }
        $total_items = (int)$count_stmt->fetch(PDO::FETCH_ASSOC)['total'];

        if (!empty($search)) {
            $methodList = $conn->prepare("SELECT * FROM payment_methods WHERE $where_clause ORDER BY method_line LIMIT :limit OFFSET :offset");
            $methodList->bindValue(':search', $search_param, PDO::PARAM_STR);
            $methodList->bindValue(':search2', $search_param, PDO::PARAM_STR);
        } else {
            $methodList = $conn->prepare("SELECT * FROM payment_methods WHERE $where_clause ORDER BY method_line LIMIT :limit OFFSET :offset");
        }
        $methodList->bindValue(':limit', $items_per_page, PDO::PARAM_INT);
        $methodList->bindValue(':offset', $offset, PDO::PARAM_INT);
        $methodList->execute();
        $methodList = $methodList->fetchAll(PDO::FETCH_ASSOC);

        // Pass pagination data to view
        $pagination_data = [
            'current_page' => $current_page,
            'total_pages' => max(1, ceil($total_items / $items_per_page)),
            'items_per_page' => $items_per_page,
            'total_items' => $total_items,
            'search' => $search
        ];
        pm_log('list_loaded', ['count'=>count($methodList), 'page'=>$current_page, 'total'=>$total_items, 'search'=>$search]);
        if (empty($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }
    endif;
    if (route(3)):
        header("Location:" . site_url("admin/settings/payment-methods"));
        exit;
    endif;

elseif (route(2) == "payment-bonuses"):
    $titleAdmin = "Payment Bonuses";
    $access = $user["access"]["payments_bonus"];
    // NOTE: Schema changes moved to CLI migrations.
    // If bonus_type column is missing, run: php core/module/admin/migrations/run_migration_cli.php
    if ($access):
        if (route(3) == "new" && $_POST):
            // CSRF validation
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || (!is_string($_POST['csrf_token'] ?? null) || !is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_POST['csrf_token'], $_SESSION['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid CSRF token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            // Sanitize numeric inputs
            $amount_val  = filter_var($amount ?? '', FILTER_VALIDATE_FLOAT);
            $from_val    = filter_var($from ?? '', FILTER_VALIDATE_FLOAT);
            $bonus_type_val = isset($bonus_type) && (int)$bonus_type === 1 ? 1 : 2;
            $referrer = site_url("admin/settings/payment-bonuses");

            if (empty($method_type)):
                $error = 1;
                $errorText = "Method cannot be empty";
                $icon = "error";
            elseif ($amount_val === false || $amount_val < 0):
                $error = 1;
                $errorText = "Bonus amount must be a valid non-negative number";
                $icon = "error";
            elseif ($bonus_type_val === 2 && $amount_val > 100):
                $error = 1;
                $errorText = "Bonus percentage cannot exceed 100%";
                $icon = "error";
            elseif ($from_val === false || $from_val < 0):
                $error = 1;
                $errorText = "Minimum payment must be a valid non-negative number";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $insert = $conn->prepare("INSERT INTO payments_bonus SET bonus_method=:method, bonus_from=:from, bonus_amount=:amount, bonus_type=:type");
                $ok = $insert->execute([
                    "method" => (int)$method_type,
                    "from"   => $from_val,
                    "amount" => $amount_val,
                    "type"   => $bonus_type_val
                ]);
                if ($ok):
                    $conn->commit();
                    echo json_encode(["t" => "success", "m" => "Bonus created successfully", "s" => "success", "r" => $referrer, "time" => 1]);
                    exit();
                else:
                    $conn->rollBack();
                    echo json_encode(["t" => "error", "m" => "Failed to create bonus", "s" => "error", "r" => $referrer]);
                    exit();
                endif;
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            // CSRF validation
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || (!is_string($_POST['csrf_token'] ?? null) || !is_string($_SESSION['csrf_token'] ?? null) || !hash_equals($_POST['csrf_token'], $_SESSION['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid CSRF token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $id = (int)route(4);
            $referrer = site_url("admin/settings/payment-bonuses");

            $amount_val  = filter_var($amount ?? '', FILTER_VALIDATE_FLOAT);
            $from_val    = filter_var($from ?? '', FILTER_VALIDATE_FLOAT);
            $bonus_type_val = isset($bonus_type) && (int)$bonus_type === 1 ? 1 : 2;

            if (empty($method_type)):
                $errorText = "Method cannot be empty"; $icon = "error";
            elseif ($amount_val === false || $amount_val < 0):
                $errorText = "Bonus amount must be a valid non-negative number"; $icon = "error";
            elseif ($bonus_type_val === 2 && $amount_val > 100):
                $errorText = "Bonus percentage cannot exceed 100%"; $icon = "error";
            elseif ($from_val === false || $from_val < 0):
                $errorText = "Minimum payment must be a valid non-negative number"; $icon = "error";
            elseif (!countRow(["table" => "payments_bonus", "where" => ["bonus_id" => $id]])):
                $errorText = "Bonus record not found"; $icon = "error";
            else:
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE payments_bonus SET bonus_method=:method, bonus_from=:from, bonus_amount=:amount, bonus_type=:type WHERE bonus_id=:id");
                $ok = $update->execute([
                    "method" => (int)$method_type,
                    "from"   => $from_val,
                    "amount" => $amount_val,
                    "type"   => $bonus_type_val,
                    "id"     => $id
                ]);
                if ($ok):
                    $conn->commit();
                    echo json_encode(["t" => "success", "m" => "Bonus updated successfully", "s" => "success", "r" => $referrer, "time" => 1]);
                    exit();
                else:
                    $conn->rollBack();
                    echo json_encode(["t" => "error", "m" => "Failed to update bonus", "s" => "error", "r" => $referrer]);
                    exit();
                endif;
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "delete"):
            // S-ADM-06: POST-only mutation; the CSRF token must not travel in a URL.
            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                || !is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null)
                || $_POST["csrf_token"] === '' || $_SESSION["csrf_token"] === ''
                || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                echo json_encode(["t" => "error", "m" => "Invalid CSRF token.", "s" => "error"]);
                exit();
            }
            $id = (int)route(4);
            $referrer = site_url("admin/settings/payment-bonuses");
            if (!countRow(["table" => "payments_bonus", "where" => ["bonus_id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid payout bonus";
            else:
                $delete = $conn->prepare("DELETE FROM payments_bonus WHERE bonus_id=:id ");
                $ok = $delete->execute(array(
                    "id" => $id
                ));

                if ($ok):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["t" => $icon == "success" ? "success" : "error", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 2]);
            exit();
        elseif (!route(3)):
            $bonusList = $conn->prepare("
                SELECT
                    payments_bonus.bonus_id,
                    payments_bonus.bonus_method,
                    payments_bonus.bonus_from,
                    payments_bonus.bonus_amount,
                    payments_bonus.bonus_type,
                    payment_methods.id AS method_id,
                    payment_methods.method_name
                FROM payments_bonus
                INNER JOIN payment_methods ON payment_methods.id = payments_bonus.bonus_method
                ORDER BY payments_bonus.bonus_from DESC
            ");
            $bonusList->execute(array());
            $bonusList = $bonusList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/payment-bonuses"));
        endif;
    endif;



elseif (route(2) == "providers"):
    $titleAdmin = "Providers";

    $access = $user["access"]["providers"];
    if ($access):

        if (route(3) == "new" && $_POST):
            // CSRF protection
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST['csrf_token']))) {
                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
                exit();
            }

            $url = trim($_POST['url']);
            $key = trim($_POST['key']);

            if (empty($url)):
                $error = 1;
                $errorText = "Provider API URL cannot be empty";
                $icon = "error";
            elseif (empty($key)):
                $error = 1;
                $errorText = "Provider API Key cannot be empty";
                $icon = "error";
            endif;

            // Validate URL to prevent SSRF and API-key exfiltration
            if (empty($error)):
                $urlValidation = validate_provider_url($url);
                if (!$urlValidation['valid']):
                    $error = 1;
                    $errorText = $urlValidation['error'];
                    $icon = "error";
                endif;
            endif;

            if (empty($error)):
                // Check if a provider with the same API URL already exists
                // Normalize URL for comparison
                $normalizedUrl = rtrim(trim($url), '/');
                $normalizedUrl = preg_replace('#/api/v2/?$#', '', $normalizedUrl);
                $normalizedUrl = preg_replace('#/api/?$#', '', $normalizedUrl);

                $check_duplicate = $conn->prepare("SELECT id FROM service_api WHERE api_url LIKE :url OR api_url LIKE :url2 OR api_url LIKE :url3");
                $check_duplicate->execute([
                    'url' => $normalizedUrl,
                    'url2' => $normalizedUrl . '/',
                    'url3' => $normalizedUrl . '/api/v2'
                ]);

                if ($check_duplicate->rowCount() > 0) {
                    $error = 1;
                    $errorText = "A provider with this API URL already exists.";
                    $icon = "error";
                }
            endif;

            if (empty($error)):
                    // Parse URL to extract meaningful name
                    $parsed = parse_url($url);
                    $name = $parsed['host'] ?? 'Unknown Provider';
                    if (isset($parsed['path'])) {
                        // Remove common API paths
                        $name .= ' ' . trim(str_replace(['/api/v2', '/api', '/v2'], '', $parsed['path']), '/');
                    }
                    // Clean up the name
                    $name = ucfirst(str_replace(['.', '-', '_'], ' ', $name));
                    $name = preg_replace('/\s+/', ' ', $name);
                    $name = trim($name);

                    $conn->beginTransaction();
                    $insert = $conn->prepare("INSERT INTO service_api SET api_name=:name, api_key=:key, api_url=:url, api_limit=:limit, min_balance=:min_balance, api_type=:type, api_alert=:alert ");
                    $insert = $insert->execute(array(
                        "name" => $name,
                        "key" => $key,
                        "url" => $url,
                        "limit" => "0",
                        "min_balance" => "0",
                        "type" => "1",
                        "alert" => 2
                    ));
                    if ($insert):
                        $providerId = $conn->lastInsertId();
                        $conn->commit();
                        $referrer = site_url("admin/settings/providers");
                        $error = 1;
                        $errorText = "Transaction successful";
                        $icon = "success";


                        // Prepare data for a new row to be injected via JS
                        $new_row_data = [
                            'id' => $providerId,
                            'api_name' => $name,
                            'balance' => '0.0000'
                        ];

                        // Fetch initial balance immediately after adding provider
                        try {
                            if (!class_exists('SMMApi')) {
                                require_once __DIR__ . '/../client/cron/smmapi.php';
                            }
                            $smmapi = new SMMApi();
                            $balance_response = $smmapi->action([
                                'key' => $key,
                                'action' => 'balance'
                            ], $url);

                            if (is_array($balance_response) && isset($balance_response['balance']) && is_numeric($balance_response['balance'])) {
                                $update_balance_stmt = $conn->prepare(
                                    "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                                );
                                $update_balance_stmt->execute([
                                    'balance' => $balance_response['balance'],
                                    'last_check' => date("Y-m-d H:i:s"),
                                    'id' => $providerId
                                ]);
                                $new_row_data['balance'] = $balance_response['balance'];
                            } elseif (is_object($balance_response) && isset($balance_response->balance) && is_numeric($balance_response->balance)) {
                                $update_balance_stmt = $conn->prepare(
                                    "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                                );
                                $update_balance_stmt->execute([
                                    'balance' => $balance_response->balance,
                                    'last_check' => date("Y-m-d H:i:s"),
                                    'id' => $providerId
                                ]);
                                $new_row_data['balance'] = $balance_response->balance;
                            } else {
                                $reason = '';
                                if (is_array($balance_response) && isset($balance_response['error'])) {
                                    $reason = (string)$balance_response['error'];
                                } elseif (is_object($balance_response) && isset($balance_response->error)) {
                                    $reason = (string)$balance_response->error;
                                } else {
                                    $reason = 'Unknown error from provider';
                                }
                                $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err WHERE id = :id");
                                $update_err->execute([
                                    'err' => substr($reason, 0, 255),
                                    'id' => $providerId
                                ]);
                            }
                        } catch (Exception $e) {
                            // Record exception as error reason
                            try {
                                $providerId = $conn->lastInsertId();
                                $_SESSION['new_provider_id_loading'] = $providerId;
                                $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err WHERE id = :id");
                                $update_err->execute([
                                    'err' => substr($e->getMessage(), 0, 255),
                                    'id' => $providerId
                                ]);
                            } catch (Exception $ignored) {}
                        }

                        // Also trigger full providers cron in background to ensure sync
                        try {
                            $cronPath = realpath(__DIR__ . '/../client/cron/providers.php');
                            if ($cronPath && is_file($cronPath)) {
                                if (stripos(PHP_OS, 'WIN') === false) {
                                    @exec('/usr/bin/php ' . escapeshellarg($cronPath) . ' > /dev/null 2>&1 &');
                                } else {
                                    // Windows fallback
                                    @pclose(@popen("start /B php " . escapeshellarg($cronPath), "r"));
                                }
                            }
                        } catch (Exception $e) {
                            // Ignore failures triggering background sync
                        }
                    else:
                        $conn->rollBack();
                        $error = 1;
                        $errorText = "Operation failed";
                        $icon = "error";
                    endif;
            endif;
            echo json_encode(["status" => ($icon === "success" ? "success" : "error"), "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1, "new_provider" => $new_row_data]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            $id = route(4);

            // CSRF protection
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST['csrf_token']))) {
                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
                exit();
            }

            $url = trim($_POST['url']);
            $name = trim($_POST['name']);
            $apikey = trim($_POST['apikey']);
            // If the user did not change the masked key, use the hidden real key
            if (strpos($apikey, '*') !== false && isset($_POST['actual_apikey'])) {
                $apikey = trim($_POST['actual_apikey']);
            }
            $limit = (int)trim($_POST['limit']);
            $minBalance = (float)trim($_POST['min_balance'] ?? '0');

            if (empty($url)):
                $error = 1;
                $errorText = "Provider API URL cannot be empty";
                $icon = "error";
            elseif (empty($name)):
                $error = 1;
                $errorText = "Provider name cannot be empty";
                $icon = "error";
            elseif (empty($apikey)):
                $error = 1;
                $errorText = "Provider API Key cannot be empty";
                $icon = "error";
            endif;

            // Validate URL to prevent SSRF and API-key exfiltration
            if (empty($error)):
                $urlValidation = validate_provider_url($url);
                if (!$urlValidation['valid']):
                    $error = 1;
                    $errorText = $urlValidation['error'];
                    $icon = "error";
                endif;
            endif;

            if (empty($error)):

                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE service_api SET api_name=:name, api_key=:key, api_url=:url, api_limit=:limit, min_balance=:min_balance WHERE id=:id ");
                $update = $update->execute(array(
                    "name" => $name,
                    "key" => $apikey,
                    "url" => $url,
                    "limit" => $limit,
                    "min_balance" => $minBalance,
                    "id" => $id
                ));
                if ($update):
                    @file_put_contents(PATH . "/logs/provider_edit_debug.log", date('[Y-m-d H:i:s]') . " PROVIDER-EDIT: admin=" . ((int)$user["client_id"]) . " updated provider id={$id} name={$name} limit={$limit} min_balance={$minBalance}\n", FILE_APPEND);
                    // Perform an immediate balance check after updating credentials
                    try {
                        if (!class_exists('SMMApi')) {
                            require_once __DIR__ . '/../client/cron/smmapi.php';
                        }
                        $smmapi = new SMMApi();
                        $balance_response = $smmapi->action([
                            'key' => $apikey,
                            'action' => 'balance'
                        ], $url);

                        $now = date("Y-m-d H:i:s");

                        if (is_array($balance_response) && isset($balance_response['balance']) && is_numeric($balance_response['balance'])) {
                            // Success: update balance and check time
                            $update_balance_stmt = $conn->prepare(
                                "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                            );
                            $update_balance_stmt->execute([
                                'balance' => $balance_response['balance'],
                                'last_check' => $now,
                                'id' => $id
                            ]);
                        } elseif (is_object($balance_response) && isset($balance_response->balance) && is_numeric($balance_response->balance)) {
                            // Success: update balance and check time (object response)
                            $update_balance_stmt = $conn->prepare(
                                "UPDATE service_api SET balance = :balance, last_balance_check = :last_check, balance_error = NULL WHERE id = :id"
                            );
                            $update_balance_stmt->execute([
                                'balance' => $balance_response->balance,
                                'last_check' => $now,
                                'id' => $id
                            ]);
                        } else {
                            // API Error: update error message and check time, reset balance
                            $reason = '';
                            if (is_array($balance_response) && isset($balance_response['error'])) {
                                $reason = (string)$balance_response['error'];
                            } elseif (is_object($balance_response) && isset($balance_response->error)) {
                                $reason = (string)$balance_response->error;
                            } else {
                                $reason = 'API did not return a valid balance.';
                            }
                            $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err, last_balance_check = :last_check, balance = 0 WHERE id = :id");
                            $update_err->execute([
                                'err' => substr($reason, 0, 255),
                                'last_check' => $now,
                                'id' => $id
                            ]);
                        }
                    } catch (Exception $e) {
                        // Connection/other Exception: update error message and check time, reset balance
                        $now = date("Y-m-d H:i:s");
                        $update_err = $conn->prepare("UPDATE service_api SET balance_error = :err, last_balance_check = :last_check, balance = 0 WHERE id = :id");
                        $update_err->execute([
                            'err' => substr($e->getMessage(), 0, 255),
                            'last_check' => $now,
                            'id' => $id
                        ]);
                    }

                    $conn->commit();
                    $referrer = site_url("admin/settings/providers");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["status" => ($icon === "success" ? "success" : "error"), "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1, "edited_provider_id" => $id, "provider_name" => $name]);
            exit();
        elseif (route(3) == "delete"):
            $id = route(4);
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST['csrf_token']))) {
                $error = 1;
                $icon = "error";
                $errorText = "CSRF token is invalid.";
                echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
                exit();
            }
            if (!countRow(["table" => "service_api", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid provider";
            else:
                $delete = $conn->prepare("DELETE FROM service_api WHERE id=:id ");
                $delete->execute(array(
                    "id" => $id
                ));
                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/settings/providers");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["status" => ($icon === "success" ? "success" : "error"), "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 0]);
            exit();
        elseif (route(3) == "sync-details" && $_SERVER["REQUEST_METHOD"] === "POST"):
            // Child panels: copy descriptions / average times from the main panel.
            header("Content-Type: application/json; charset=utf-8");
            if (!is_string($_SESSION["csrf_token"] ?? null) || !is_string($_POST["csrf_token"] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                echo json_encode(["status" => "error", "m" => "CSRF token is invalid."]);
                exit();
            }
            if (!royalpanelIsChildPanel()) {
                echo json_encode(["status" => "error", "m" => "Only available on a child panel."]);
                exit();
            }
            try {
                require_once PATH . "/core/lib/child_panel_tickets.php";
                require_once PATH . "/core/lib/child_panel_service_import.php";
                $mainProvider = childPanelTicketParentProvider($conn, royalpanelTenantParentUrl());
                if ($mainProvider === null) {
                    throw new RuntimeException("The main panel provider is missing.");
                }
                $wantDescriptions = !empty($_POST["descriptions"]);
                $wantAverageTimes = !empty($_POST["average_times"]);
                if (!$wantDescriptions && !$wantAverageTimes) {
                    throw new DomainException("Choose what to import.");
                }
                $detailsApi = new SMMApi();
                $detailsResponse = json_decode((string) json_encode($detailsApi->action(
                    ["key" => $mainProvider["api_key"], "action" => "services", "average_time" => "1"],
                    $mainProvider["api_url"],
                )), true);
                if (!is_array($detailsResponse) || isset($detailsResponse["error"]) || !array_is_list($detailsResponse)) {
                    throw new RuntimeException("The main panel did not return its service list.");
                }
                $defaultLanguageRow = $conn->prepare("SELECT language_code FROM languages WHERE default_language = 1 LIMIT 1");
                $defaultLanguageRow->execute();
                $defaultLanguageCode = (string) ($defaultLanguageRow->fetchColumn() ?: ($settings["site_language"] ?? "en"));
                $importStats = childPanelServiceImportApply(
                    $conn,
                    (int) $mainProvider["id"],
                    childPanelServiceImportIndex($detailsResponse),
                    $wantDescriptions,
                    $wantAverageTimes,
                    $defaultLanguageCode,
                );
                echo json_encode([
                    "status" => "success",
                    "m" => "Matched {$importStats["matched"]} services. Descriptions updated: {$importStats["descriptions"]}. Average times updated: {$importStats["average_times"]}.",
                ]);
            } catch (DomainException $e) {
                echo json_encode(["status" => "error", "m" => $e->getMessage()]);
            } catch (Throwable $e) {
                Logger::error("Child panel service detail import failed", ["error" => $e->getMessage()], "app");
                echo json_encode(["status" => "error", "m" => "Import failed. Please try again."]);
            }
            exit();
        elseif (!route(3)):
            // Generate CSRF token for the session if it doesn't exist
            if (empty($_SESSION["csrf_token"])) {
                $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
            }
            $providersList = $conn->prepare("SELECT * FROM service_api ");
            $providersList->execute(array());
            $providersList = $providersList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/providers"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/settings/providers"));
    endif;
elseif (route(2) == "bank-accounts"):
    $access = $user["access"]["bank_accounts"];
    if ($access):
        if (route(3) == "new" && $_POST):
            // CSRF protection
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            if (empty($bank_name)):
                $error = 1;
                $errorText = "Bank name cannot be empty";
                $icon = "error";
            elseif (empty($bank_alici)):
                $error = 1;
                $errorText = "Recipient cannot be empty";
                $icon = "error";
            elseif (empty($bank_sube)):
                $error = 1;
                $errorText = "Branch number cannot be empty";
                $icon = "error";
            elseif (empty($bank_hesap)):
                $error = 1;
                $errorText = "Account number cannot be empty";
                $icon = "error";
            elseif (empty($bank_iban)):
                $error = 1;
                $errorText = "IBAN cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $insert = $conn->prepare("INSERT INTO bank_accounts SET bank_name=:name, bank_sube=:sube, bank_hesap=:hesap, bank_iban=:iban, bank_alici=:alici ");
                $insert = $insert->execute(array(
                    "name" => $bank_name,
                    "sube" => $bank_sube,
                    "hesap" => $bank_hesap,
                    "iban" => $bank_iban,
                    "alici" => $bank_alici
                ));
                if ($insert):
                    $conn->commit();
                    $referrer = site_url("admin/settings/bank-accounts");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "edit" && $_POST):
            // CSRF protection
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $id = route(4);
            if (empty($bank_name)):
                $error = 1;
                $errorText = "Bank name cannot be empty";
                $icon = "error";
            elseif (empty($bank_alici)):
                $error = 1;
                $errorText = "Recipient cannot be empty";
                $icon = "error";
            elseif (empty($bank_sube)):
                $error = 1;
                $errorText = "Branch number cannot be empty";
                $icon = "error";
            elseif (empty($bank_hesap)):
                $error = 1;
                $errorText = "Account number cannot be empty";
                $icon = "error";
            elseif (empty($bank_iban)):
                $error = 1;
                $errorText = "IBAN cannot be empty";
                $icon = "error";
            else:
                $conn->beginTransaction();
                $update = $conn->prepare("UPDATE bank_accounts SET bank_name=:name, bank_sube=:sube, bank_hesap=:hesap, bank_iban=:iban, bank_alici=:alici WHERE id=:id ");
                $update = $update->execute(array(
                    "name" => $bank_name,
                    "sube" => $bank_sube,
                    "hesap" => $bank_hesap,
                    "iban" => $bank_iban,
                    "alici" => $bank_alici,
                    "id" => $id
                ));
                if ($update):
                    $conn->commit();
                    $referrer = site_url("admin/settings/bank-accounts");
                    $error = 1;
                    $errorText = "Transaction successful";
                    $icon = "success";
                else:
                    $conn->rollBack();
                    $error = 1;
                    $errorText = "Operation failed";
                    $icon = "error";
                endif;
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        elseif (route(3) == "delete" && $_SERVER['REQUEST_METHOD'] === 'POST'):
            // CSRF protection
            if (!isset($_POST['csrf_token']) || !isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token'])) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $id = route(4);
            if (!countRow(["table" => "bank_accounts", "where" => ["id" => $id]])):
                $error = 1;
                $icon = "error";
                $errorText = "Please select valid payout bonus";
            else:
                $delete = $conn->prepare("DELETE FROM bank_accounts WHERE id=:id ");
                $delete->execute(array(
                    "id" => $id
                ));
                if ($delete):
                    $error = 1;
                    $icon = "success";
                    $errorText = "Transaction successful";
                    $referrer = site_url("admin/settings/bank-accounts");
                else:
                    $error = 1;
                    $icon = "error";
                    $errorText = "Operation failed";
                endif;
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 0]);
            exit();
        elseif (!route(3)):
            $bankList = $conn->prepare("SELECT * FROM bank_accounts ");
            $bankList->execute(array());
            $bankList = $bankList->fetchAll(PDO::FETCH_ASSOC);
        else:
            header("Location:" . site_url("admin/settings/bank-accounts"));
        endif;
    endif;
    if (route(5)):
        header("Location:" . site_url("admin/settings/bank-accounts"));
    endif;
elseif (route(2) == "subscription-automation"):
    $titleAdmin = "Subscription Automation";
    $access = !empty($user["access"]["subscriptions"]) || !empty($user["access"]["general_settings"]);
    if ($access):
        require_once PATH . '/core/lib/subscription_automation.php';
        sa_load_dotenv();

        $saBack = site_url("admin/settings/subscription-automation");
        $saFlash = function (bool $ok, string $text) {
            $_SESSION["sa_flash"] = ["ok" => $ok, "text" => $text];
        };

        if (($_SERVER["REQUEST_METHOD"] ?? "GET") === "POST") {
            $csrfOk = is_string($_POST["csrf_token"] ?? null) && is_string($_SESSION["csrf_token"] ?? null)
                && hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"]);
            if (!$csrfOk) {
                $saFlash(false, "Invalid CSRF token. Please try again.");
                header("Location:" . $saBack);
                exit;
            }
            $saAction = (string) ($_POST["sa_action"] ?? "");
            $saPlatform = (string) ($_POST["platform"] ?? "");
            $saPlatformKnown = isset(sa_platforms()[$saPlatform]);

            if ($saAction === "save") {
                [$newCfg, $cfgErrors] = sa_sanitize_config($_POST);
                if ($cfgErrors) {
                    $saFlash(false, implode(" ", $cfgErrors));
                } else {
                    sa_update_state(function (array $st) use ($newCfg) {
                        $st["config"] = $newCfg;
                        return $st;
                    });
                    $saFlash(true, "Settings saved. The next cron run uses them.");
                }
            } elseif ($saAction === "upload_session" && in_array($saPlatform, sa_session_platforms(), true)) {
                $file = $_FILES["session_file"] ?? null;
                if (!$file || ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file["tmp_name"])) {
                    $saFlash(false, "Choose a session file to upload.");
                } else {
                    $problem = sa_store_session($saPlatform, (string) file_get_contents($file["tmp_name"]));
                    $saFlash($problem === null, $problem ?? (sa_platforms()[$saPlatform]["label"] . " session saved."));
                }
            } elseif ($saAction === "delete_session" && in_array($saPlatform, sa_session_platforms(), true)) {
                sa_delete_session($saPlatform);
                $saFlash(true, sa_platforms()[$saPlatform]["label"] . " session removed.");
            } elseif ($saAction === "resume" && $saPlatformKnown) {
                sa_update_state(function (array $st) use ($saPlatform) {
                    if (isset($st["health"][$saPlatform])) {
                        $st["health"][$saPlatform]["paused_until"] = 0;
                        $st["health"][$saPlatform]["consecutive_failures"] = 0;
                    }
                    return $st;
                });
                $saFlash(true, sa_platforms()[$saPlatform]["label"] . " resumed.");
            } elseif ($saAction === "retry_sub") {
                $subId = (int) ($_POST["order_id"] ?? 0);
                $sel = $conn->prepare("SELECT order_extras FROM orders WHERE order_id = :id AND subscriptions_type = 2 AND subscriptions_status IN ('active','limit')");
                $sel->execute(["id" => $subId]);
                $row = $sel->fetch(PDO::FETCH_ASSOC);
                $reset = 0;
                if ($row) {
                    // Drop the cron's empty-scrape counter so the retry starts with no back-off.
                    $extras = preg_replace('/^__loc_empty=\d+\R?/', '', (string) $row["order_extras"]);
                    $upd = $conn->prepare("UPDATE orders SET last_check = DATE_SUB(NOW(), INTERVAL 1 DAY), order_extras = :extras WHERE order_id = :id");
                    $upd->execute(["extras" => $extras, "id" => $subId]);
                    $reset = $upd->rowCount();
                }
                sa_update_state(function (array $st) use ($subId) {
                    unset($st["subs"][(string) $subId]);
                    return $st;
                });
                $saFlash($row !== false && $row !== null, $row ? "Subscription #$subId will be retried on the next cron run." : "Subscription #$subId is not active.");
            } elseif ($saAction === "clear_alerts") {
                sa_update_state(function (array $st) {
                    $st["alerts"] = [];
                    return $st;
                });
                $saFlash(true, "Alerts cleared.");
            } elseif ($saAction === "test" && $saPlatformKnown) {
                @set_time_limit(130);
                $res = sa_run_test($saPlatform, trim((string) ($_POST["test_username"] ?? "")));
                $_SESSION["sa_test"] = $res + ["platform" => $saPlatform, "username" => trim((string) ($_POST["test_username"] ?? ""))];
                $saFlash($res["ok"], $res["ok"]
                    ? "Test passed: {$res["posts"]} posts found in {$res["seconds"]}s."
                    : "Test failed: " . $res["error"]);
            } else {
                $saFlash(false, "Unknown action.");
            }
            header("Location:" . $saBack);
            exit;
        }

        $saState = sa_read_state();
        $saCfg = sa_config($saState);
        $saSessions = [];
        foreach (sa_session_platforms() as $p) {
            $saSessions[$p] = sa_session_info($p);
        }
        $saProblemSubs = [];
        $saIds = array_map('intval', array_keys($saState["subs"]));
        if ($saIds) {
            $in = implode(",", array_fill(0, count($saIds), "?"));
            $q = $conn->prepare("SELECT order_id, subscriptions_username, subscriptions_status FROM orders WHERE order_id IN ($in)");
            $q->execute($saIds);
            $byId = [];
            foreach ($q->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $byId[(int) $r["order_id"]] = $r;
            }
            foreach ($saState["subs"] as $id => $sub) {
                $row = $byId[(int) $id] ?? null;
                if ($row && in_array($row["subscriptions_status"], ["active", "limit"], true)) {
                    $saProblemSubs[] = $sub + ["order_id" => (int) $id, "username" => $row["subscriptions_username"]];
                }
            }
            usort($saProblemSubs, fn($a, $b) => $b["fails"] <=> $a["fails"]);
        }
        $saFlashData = $_SESSION["sa_flash"] ?? null;
        $saTest = $_SESSION["sa_test"] ?? null;
        unset($_SESSION["sa_flash"], $_SESSION["sa_test"]);
        $saCronAge = (function () {
            $log = PATH . '/logs/debug_cron_local_subs.log';
            return is_file($log) ? (time() - filemtime($log)) : null;
        })();
    endif;
elseif (route(2) == "alert"):
    $titleAdmin = "Bildirimler";
    $access = $user["access"]["alert_settings"];
    if ($access):

        // S-ADM-06: notification on/off toggles are POST-only mutations. Handle them
        // before the general settings POST block below, otherwise the toggle request
        // would be processed as a settings update with missing fields.
        if (route(3) == 'on' || route(3) == 'off')
        {
            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                || !is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null)
                || $_POST["csrf_token"] === '' || $_SESSION["csrf_token"] === ''
                || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                http_response_code(403);
                exit;
            }

            $allowed = [
                'alert_apibalance',
                'alert_newmanuelservice',
                'alert_newpayment',
                'alert_newbankpayment',
                'alert_failorder',
                'alert_serviceapialert',
                'alert_newticket'
            ];
            $col = route(4);
            if (!in_array($col, $allowed, true)) { http_response_code(400); exit; }
            $val = (route(3) == 'on') ? 2 : 1;
            $sql = "UPDATE settings SET {$col} = :val WHERE id = :id";
            $conn->prepare($sql)->execute(['val' => $val, 'id' => 1]);
            header("Location:" . site_url("admin/settings/alert"));
            exit;
        }

        if ($_POST):
            // Validate CSRF token
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                $_SESSION["alert_settings_error"] = true;
                $_SESSION["alert_settings_error_message"] = "Invalid CSRF token.";
                header("Location:" . site_url("admin/settings/alert"));
                exit;
            }

            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET
    admin_mail=:mail,
    admin_telephone=:telephone,
    alert_type=:alert_type,
    resetpass_sms=:resetsms,
    resetpass_email=:resetmail,
    sms_provider=:sms_provider,
    sms_title=:sms_title,
    sms_user=:sms_user,
    sms_pass=:sms_pass,
    smtp_user=:smtp_user,
    smtp_pass=:smtp_pass,
    smtp_server=:smtp_server,
    smtp_port=:smtp_port,
    smtp_protocol=:smtp_protocol
    WHERE id=:id ");
            $update = $update->execute(array(
                "id" => 1,
                "mail" => $admin_mail,
                "telephone" => $admin_telephone,
                "alert_type" => $alert_type,
                "resetsms" => $resetsms,
                "resetmail" => $resetmail,
                "sms_provider" => $sms_provider,
                "sms_title" => $sms_title,
                "sms_user" => $sms_user,
                "sms_pass" => $sms_pass,
                "smtp_user" => $smtp_user,
                "smtp_pass" => $smtp_pass,
                "smtp_server" => $smtp_server,
                "smtp_port" => $smtp_port,
                "smtp_protocol" => $smtp_protocol
            ));

            if ($update):
                $conn->commit();
                $_SESSION["alert_settings_success"] = true;
                $_SESSION["alert_settings_message"] = "Settings updated successfully";
                header("Location:" . site_url("admin/settings/alert"));
                exit;
            else:
                $conn->rollBack();
                $_SESSION["alert_settings_error"] = true;
                $_SESSION["alert_settings_error_message"] = "Failed to update settings. Please try again.";
                header("Location:" . site_url("admin/settings/alert"));
                exit;
            endif;
        endif;

    endif;
    if (route(3)):
        header("Location:" . site_url("admin/settings/alert"));
    endif;

elseif (route(2) == "modules"):
    $access = $user["access"]["modules"];
    if ($access):
        // Rate limiting check - only for POST (mutation) requests, not page loads
        if ($_POST):
            $rate_limit_key = 'module_action_' . ($_SESSION['user'] ?? $_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $rate_limit_file = sys_get_temp_dir() . '/module_rate_' . md5($rate_limit_key) . '.json';
            $now = time();
            $rate_data = ['count' => 0, 'first' => $now];

            if (file_exists($rate_limit_file)) {
                $rate_data = json_decode(file_get_contents($rate_limit_file), true) ?: $rate_data;
            }

            // Reset if more than 60 seconds since first request
            if ($now - $rate_data['first'] > 60) {
                $rate_data = ['count' => 0, 'first' => $now];
            }

            $rate_data['count']++;
            file_put_contents($rate_limit_file, json_encode($rate_data));

            // Allow max 10 module actions per minute
            if ($rate_data['count'] > 10) {
                http_response_code(429);
                echo json_encode(['t' => 'error', 'm' => 'Too many requests. Please wait.', 's' => 'error']);
                exit();
            }
        endif;

        if (route(3) == "module_child" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            // Validate and sanitize inputs
            $panel_selling = isset($_POST['panel_selling']) ? (int)$_POST['panel_selling'] : 1;
            $panel_price = isset($_POST['panel_price']) ? (float)$_POST['panel_price'] : 0;

            // Validate values are within acceptable range
            if (!in_array($panel_selling, [1, 2])) {
                $panel_selling = 1;
            }
            if ($panel_price < 0) {
                $panel_price = 0;
            }

            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET panel_selling=:panel_selling, panel_price=:panel_price WHERE id=:id ");
            $update = $update->execute(array(
                "panel_selling" => $panel_selling,
                "panel_price" => $panel_price,
                "id" => 1
            ));

            if (isset($panel_selling) && $panel_selling == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 2));

            if ($update && $ok2):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "success", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_balance" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET free_balance=:free, free_amount=:amount WHERE id=:id ");
            $update = $update->execute(array(
                "free" => $free_balance,
                "amount" => $free_amount,
                "id" => 1
            ));

            if (isset($free_balance) && $free_balance == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 3));

            if ($update && $ok2):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "success", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_cache" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET cache=:cache, cache_time=:cache_time WHERE id=:id ");
            $update = $update->execute(array(
                "cache" => $cache,
                "cache_time" => $cache_time,
                "id" => 1
            ));

            if (isset($cache) && $cache == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 6));

            if ($update && $ok2):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "success", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "ref" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            foreach ($_POST as $key => $value)
            {
                $$key = $value;
            }

            $ref_min = isset($_POST["ref_min"]) ? (float)$_POST["ref_min"] : 10.00;
            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET referral=:referral, ref_bonus=:ref_bonus, ref_max=:ref_max, ref_type=:ref_type, ref_min=:ref_min WHERE id=:id ");
            $update = $update->execute(array(
                "referral" => $referral,
                "ref_bonus" => $ref_bonus,
                "ref_max" => $ref_max,
                "ref_type" => $ref_type,
                "ref_min" => $ref_min,
                "id" => 1
            ));

            if (isset($referral) && $referral == 2){
                $status = 2;
            } else {
                $status = 1;
            }
            $update2 = $conn->prepare("UPDATE modules SET status=:status WHERE id=:id ");
            $ok2 = $update2->execute(array("status" => $status, "id" => 1));

            if ($update && $ok2):
                $conn->commit();
                $referrer = site_url("admin/settings/modules");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => "success", "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_level" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;

            $conn->beginTransaction();
            $updateModule = $conn->prepare("UPDATE modules SET status = :status WHERE id = 7");
            $updateModule->execute(["status" => $status]);

            // Save user level configurations
            $validTiers = 0;
            // Use DELETE instead of TRUNCATE to stay within the transaction boundary.
            // TRUNCATE implicitly commits, which would permanently erase all tiers even
            // when the subsequent validation rejects the save.
            $conn->exec("DELETE FROM user_levels");
            if (isset($_POST["levels"]) && is_array($_POST["levels"])) {
                foreach ($_POST["levels"] as $lvl) {
                    if (!empty($lvl["name"])) {
                        $insertLvl = $conn->prepare("INSERT INTO user_levels (name, min_spent, discount_percent) VALUES (:name, :min, :discount)");
                        $insertLvl->execute([
                            "name" => trim($lvl["name"]),
                            "min" => (float)$lvl["min_spent"],
                            "discount" => (float)$lvl["discount_percent"]
                        ]);
                        $validTiers++;
                    }
                }
            }

            if ($validTiers === 0) {
                $conn->rollBack();
                echo json_encode(["t" => "error", "m" => "At least one user tier is required. Cannot save an empty tier list.", "s" => "error", "r" => null, "time" => 1]);
                exit();
            }

            $conn->commit();
            $referrer = site_url("admin/settings/modules");
            echo json_encode(["t" => "success", "m" => "User levels updated successfully", "s" => "success", "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_updates" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;

            $conn->beginTransaction();
            $updateModule = $conn->prepare("UPDATE modules SET status = :status WHERE id = 8");
            $updateModule->execute(["status" => $status]);

            if (isset($_POST["clear_logs"]) && (int)$_POST["clear_logs"] === 1) {
                $conn->exec("TRUNCATE TABLE service_updates");
            }

            $conn->commit();
            $referrer = site_url("admin/settings/modules");
            echo json_encode(["t" => "success", "m" => "Service updates settings updated", "s" => "success", "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_google_signin" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
            $gkey = isset($_POST["gkey"]) ? trim($_POST["gkey"]) : '';
            $gsecret = isset($_POST["gsecret"]) ? trim($_POST["gsecret"]) : '';

            $conn->beginTransaction();
            $updateSettings = $conn->prepare("UPDATE settings SET google = :status, gkey = :gkey, gsecret = :gsecret WHERE id = 1");
            $updateSettings->execute([
                "status" => $status,
                "gkey" => $gkey,
                "gsecret" => $gsecret
            ]);

            $updateModule = $conn->prepare("UPDATE modules SET status = :status WHERE id = 10");
            $updateModule->execute(["status" => $status]);

            $conn->commit();
            $referrer = site_url("admin/settings/modules");
            echo json_encode(["t" => "success", "m" => "Google login credentials updated", "s" => "success", "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_invoices" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
            $prefix = isset($_POST["invoice_prefix"]) ? trim($_POST["invoice_prefix"]) : 'INV-';
            $c_name = isset($_POST["invoice_company_name"]) ? trim($_POST["invoice_company_name"]) : '';
            $c_addr = isset($_POST["invoice_company_address"]) ? trim($_POST["invoice_company_address"]) : '';
            $item_desc = isset($_POST["invoice_item_description"]) ? trim($_POST["invoice_item_description"]) : 'Deposit to account balance via {method_name}';

            $invoice_logo = $settings["invoice_logo"] ?? null;

            if (isset($_POST["remove_logo"]) && (int)$_POST["remove_logo"] === 1) {
                if ($invoice_logo && file_exists(PATH . '/' . $invoice_logo)) {
                    @unlink(PATH . '/' . $invoice_logo);
                }
                $invoice_logo = null;
            }

            if (isset($_FILES["invoice_logo"]) && $_FILES["invoice_logo"]["error"] == 0) {
                $allowed = ["image/jpeg", "image/jpg", "image/png", "image/gif"];
                if (in_array($_FILES["invoice_logo"]["type"], $allowed)) {
                    $ext = "." . pathinfo($_FILES["invoice_logo"]["name"], PATHINFO_EXTENSION);
                    $new_name = "images/logo_" . md5(rand(10, 999999)) . $ext;

                    if (!is_dir(PATH . '/images')) {
                        @mkdir(PATH . '/images', 0755, true);
                    }

                    if (move_uploaded_file($_FILES["invoice_logo"]["tmp_name"], PATH . '/' . $new_name)) {
                        if ($invoice_logo && file_exists(PATH . '/' . $invoice_logo)) {
                            @unlink(PATH . '/' . $invoice_logo);
                        }
                        $invoice_logo = $new_name;
                    }
                }
            }

            $conn->beginTransaction();
            $updateSettings = $conn->prepare("UPDATE settings SET invoice_prefix = :prefix, invoice_company_name = :c_name, invoice_company_address = :c_addr, invoice_item_description = :item_desc, invoice_logo = :logo WHERE id = 1");
            $updateSettings->execute([
                "prefix" => $prefix,
                "c_name" => $c_name,
                "c_addr" => $c_addr,
                "item_desc" => $item_desc,
                "logo" => $invoice_logo
            ]);

            $updateModule = $conn->prepare("UPDATE modules SET status = :status WHERE id = 11");
            $updateModule->execute(["status" => $status]);

            $conn->commit();
            $referrer = site_url("admin/settings/modules");
            echo json_encode(["t" => "success", "m" => "Invoices configuration updated successfully", "s" => "success", "r" => $referrer, "time" => 1]);
            exit();

        elseif (route(3) == "module_completed_orders" && $_POST):
            if (!isset($_POST['csrf_token']) || (!is_string($_SESSION['csrf_token'] ?? null) || !is_string($_POST['csrf_token'] ?? null) || !hash_equals($_SESSION['csrf_token'], $_POST['csrf_token']))) {
                echo json_encode(["t" => "error", "m" => "Invalid security token.", "s" => "error"]);
                exit();
            }
            $status = isset($_POST["status"]) ? (int)$_POST["status"] : 1;
            $itemsPerPage = isset($_POST["items_per_page"]) ? max(5, min(100, (int)$_POST["items_per_page"])) : 25;

            $conn->beginTransaction();
            $updateSettings = $conn->prepare("UPDATE settings SET completed_orders_per_page = :per_page WHERE id = 1");
            $updateSettings->execute(["per_page" => $itemsPerPage]);

            $updateModule = $conn->prepare("UPDATE modules SET status = :status WHERE id = 12");
            $updateModule->execute(["status" => $status]);

            $conn->commit();
            $referrer = site_url("admin/settings/modules");
            echo json_encode(["t" => "success", "m" => "Completed Orders configuration updated successfully", "s" => "success", "r" => $referrer, "time" => 1]);
            exit();

        endif;

        $enabled_modules = $conn->prepare("SELECT * FROM modules WHERE modules.status=:statu && modules.mod_sec=:mod");
        $enabled_modules->execute(array(
            "statu" => "2",
            "mod" => 1
        ));
        $enabled_modules = $enabled_modules->fetchAll(PDO::FETCH_ASSOC);

        $disabled_modules = $conn->prepare("SELECT * FROM modules WHERE modules.status=:statu && modules.mod_sec=:mod");
        $disabled_modules->execute(array(
            "statu" => "1",
            "mod" => 1
        ));
        $disabled_modules = $disabled_modules->fetchAll(PDO::FETCH_ASSOC);
        sm_log('modules_lists_loaded', ['enabled_count'=>is_array($enabled_modules)?count($enabled_modules):0,'disabled_count'=>is_array($disabled_modules)?count($disabled_modules):0]);

        $id = route(4);

        if ($id):
            sm_log('module_action_attempt', [
                'action' => route(3),
                'module_id' => $id,
                'user_id' => $_SESSION['user'] ?? 'unknown',
                'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
            ]);

            // S-ADM-06: module enable/disable is a POST mutation with a body token.
            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                || !is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null)
                || $_POST["csrf_token"] === '' || $_SESSION["csrf_token"] === ''
                || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                // Log potential CSRF attempt
                sm_log('csrf_attempt', ['action' => 'module_toggle', 'module_id' => $id, 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                header("Location:" . site_url("admin/settings/modules"));
                exit();
            }

            $action = route(3);
            if (!in_array($action, ['enable', 'disable'], true) || !is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) {
                http_response_code(400);
                exit('Invalid module action.');
            }
            require_once PATH . '/core/lib/admin_module_status.php';
            try {
                updateAdminModuleStatus($conn, (int) $id, $action === 'enable' ? 2 : 1, (int) ($_SESSION['user'] ?? 0), $_SERVER['REMOTE_ADDR'] ?? null);
            } catch (InvalidArgumentException $e) {
                sm_log('invalid_module_id', ['id' => $id, 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                http_response_code(404);
                exit('Module not found.');
            } catch (Throwable $e) {
                sm_log('module_toggle_failed', ['module_id' => $id]);
                http_response_code(500);
                exit('Unable to update module.');
            }

        endif;
    endif;
    if (route(3)):
        sm_log('redirect', ['to'=>'admin/settings/modules']);
        header("Location:" . site_url("admin/settings/modules"));
        exit();
    endif;

elseif (route(2) == "integrations"):
    $access = $user["access"]["modules"];
    if ($access):

        if ($_POST) {
            if (!is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                $error = 1;
                $errorText = "CSRF token mismatch.";
                $icon = "error";
                echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => "", "time" => 1]);
                exit();
            }
        }

        if (route(3) == "edit" && $_POST):
            // CSRF validation
            if (!isset($_POST["csrf_token"]) || !hash_equals($_SESSION["csrf_token"] ?? '', $_POST["csrf_token"] ?? '')) {
                sm_log('csrf_mismatch_integration', [
                    'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
                    'user_id' => $_SESSION['user'] ?? 'unknown'
                ]);
                echo json_encode(["t" => "error", "m" => "Security token mismatch. Please refresh the page.", "s" => "error", "r" => "", "time" => 2]);
                exit();
            }

            $id = route(4);
            // Handle WhatsApp button (id 29), Facebook chat (id 32), and Telegram button (id 33)
            if ((int)$id === 29 || (int)$id === 32 || (int)$id === 33) {

                // Determine which service this is
                $isTelegram = (int)$id === 33;
                $isFacebook = (int)$id === 32;
                $isWhatsApp = (int)$id === 29;

                // Gather and normalize inputs based on integration type
                if ($isTelegram) {
                    $username      = isset($_POST['tg_username']) ? trim($_POST['tg_username']) : '';
                    $dest_type     = isset($_POST['tg_dest_type']) ? $_POST['tg_dest_type'] : 'user';
                    $position      = isset($_POST['tg_position']) ? $_POST['tg_position'] : 'right';
                    $start_payload = isset($_POST['tg_start_payload']) ? trim($_POST['tg_start_payload']) : '';
                    $label         = isset($_POST['tg_label']) ? $_POST['tg_label'] : 'Telegram';
                    $icon_only     = !empty($_POST['tg_icon_only']) ? '1' : '0';
                    $size          = isset($_POST['tg_size']) ? $_POST['tg_size'] : 'md';
                    $show_mobile   = isset($_POST['tg_show_mobile']) ? $_POST['tg_show_mobile'] : '1';
                    $theme_color   = isset($_POST['tg_theme_color']) ? $_POST['tg_theme_color'] : '#0088cc'; // default brand color
                    $offset_x      = isset($_POST['tg_offset_x']) ? (int)$_POST['tg_offset_x'] : 16;
                    $offset_y      = isset($_POST['tg_offset_y']) ? (int)$_POST['tg_offset_y'] : 16;
                    $aria_label    = isset($_POST['tg_aria_label']) ? trim($_POST['tg_aria_label']) : 'Chat on Telegram';
                } elseif ($isFacebook) {
                    $username    = isset($_POST['fb_page']) ? trim($_POST['fb_page']) : '';
                    $position    = isset($_POST['fb_position']) ? $_POST['fb_position'] : 'right';
                    $label       = isset($_POST['fb_label']) ? $_POST['fb_label'] : 'Messenger';
                    $show_mobile = isset($_POST['fb_show_mobile']) ? $_POST['fb_show_mobile'] : '1';
                    $theme_color = isset($_POST['fb_theme_color']) ? $_POST['fb_theme_color'] : '#1877f2';

                    // NEW: extra controls
                    $size        = isset($_POST['fb_size']) ? $_POST['fb_size'] : 'md';
                    $icon_only   = !empty($_POST['fb_icon_only']) ? '1' : '0';
                    $offset_x    = isset($_POST['fb_offset_x']) ? (int)$_POST['fb_offset_x'] : 16;
                    $offset_y    = isset($_POST['fb_offset_y']) ? (int)$_POST['fb_offset_y'] : 16;
                    $aria_label  = isset($_POST['fb_aria_label']) ? $_POST['fb_aria_label'] : 'Messenger';
                    $ref_param   = isset($_POST['fb_ref']) ? trim($_POST['fb_ref']) : '';
                    $greeting    = isset($_POST['fb_greeting']) ? trim($_POST['fb_greeting']) : '';
                } else {
                    $username = isset($_POST['wa_phone']) ? trim($_POST['wa_phone']) : '';
                    $position = isset($_POST['wa_position']) ? $_POST['wa_position'] : 'right';
                    $message = isset($_POST['wa_message']) ? trim($_POST['wa_message']) : '';
                    $label = isset($_POST['wa_label']) ? $_POST['wa_label'] : 'WhatsApp';
                    $show_mobile = isset($_POST['wa_show_mobile']) ? $_POST['wa_show_mobile'] : '1';
                }
                // Provide safe defaults for non-Telegram integrations used in CSS generation
                if (!$isTelegram) {
                    if (!isset($size) || $size === '') { $size = 'md'; }
                    if (!isset($offset_x) || $offset_x === '') { $offset_x = 16; }
                    if (!isset($offset_y) || $offset_y === '') { $offset_y = 16; }
                }
                $visibility = (int)($_POST['visibility'] ?? 1);

                // Normalize username/link to proper URL format
                $href = '';
                if ($username !== '') {
                    if (preg_match('~^https?://~i', $username)) {
                        $href = $username;
                    } else {
                        // Clean username (remove @ if present)
                        $clean_username = ltrim(trim($username), '@');
                        if ($clean_username !== '') {
                            if ($isTelegram) {
                                $href = 'https://t.me/' . $clean_username;
                            } elseif ($isFacebook) {
                                $href = 'https://m.me/' . $clean_username;
                            } else {
                                $href = 'https://wa.me/' . preg_replace('/[^0-9]/', '', $username);
                            }
                        }
                    }
                }

                // Add message parameter if provided (only for WhatsApp, not Telegram or Facebook)
                if (!$isTelegram && !$isFacebook && isset($message) && $message !== '' && $href !== '') {
                    $separator = strpos($href, '?') === false ? '?' : '&';
                    $href .= $separator . 'text=' . rawurlencode($message);
                }

                // Add ref parameter for Facebook if provided
                if ($isFacebook && $href !== '' && isset($ref_param) && $ref_param !== '') {
                    $separator = strpos($href, '?') === false ? '?' : '&';
                    $href .= $separator . 'ref=' . rawurlencode($ref_param);
                }

                // Guard against accidental deactivation: require a valid target for handled integrations
                if (($isFacebook || $isTelegram || $isWhatsApp) && $href === '') {
                    $error = 1;
                    $errorText = 'Please provide a valid destination (Facebook page/URL, Telegram username/link, or WhatsApp phone/link).';
                    $icon = 'error';
                    echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "time" => 1]);
                    exit();
                }

                // Build enhanced floating button code
                $code = '';
                if ($href !== '') {
                    // Set colors and variables based on service
                    if ($isTelegram) {
                        $primaryColor = '#0088cc';
                        $secondaryColor = '#1da1f2';
                        $shadowColor = 'rgba(0,136,204,.55)';
                        $serviceName = 'telegram';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/telegram.svg') : __DIR__ . '/../../public/img/integrations/telegram.svg';
                    } elseif ($isFacebook) {
                        $primaryColor = '#1877f2';
                        $secondaryColor = '#4267B2';
                        $shadowColor = 'rgba(24,119,242,.55)';
                        $serviceName = 'facebook';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/facebook-chat.svg') : __DIR__ . '/../../public/img/integrations/facebook-chat.svg';
                    } else {
                        $primaryColor = '#25D366';
                        $secondaryColor = '#128C7E';
                        $shadowColor = 'rgba(37,211,102,.55)';
                        $serviceName = 'whatsapp';
                        $iconPath = defined('PATH') ? (PATH . '/img/integrations/whatsapp.svg') : __DIR__ . '/../../public/img/integrations/whatsapp.svg';
                    }

                    // Size presets
                    $sizeCss = [
                        'sm' => ['pad'=>'10px 12px','minh'=>'40px','icon'=>'22px','gap'=>'10px','text'=>'14px'],
                        'md' => ['pad'=>'14px 18px','minh'=>'48px','icon'=>'26px','gap'=>'12px','text'=>'15px'],
                        'lg' => ['pad'=>'16px 22px','minh'=>'54px','icon'=>'30px','gap'=>'14px','text'=>'16px'],
                    ];
                    $S = $sizeCss[$size] ?? $sizeCss['md'];

                    // Side and offsets (safe-area aware)
                    $sideCSS = ($position === 'left')
                        ? "left: calc({$offset_x}px + env(safe-area-inset-left)); right:auto;"
                        : "right: calc({$offset_x}px + env(safe-area-inset-right)); left:auto;";

                    // Mobile hide rule
                    $mobileCSS = ($show_mobile === '0')
                        ? '@media (max-width:768px){[data-integration="' . $serviceName . '"].wa-fab{display:none !important;}}'
                        : '';

                    // Icon-only rule
                    $iconOnlyCSS = ($icon_only === '1')
                        ? '[data-integration="' . $serviceName . '"].wa-fab .wa-label{ display:none; }'
                        : '';

                    // Build CSS
                    $code  = '<style>
:root{--primary:' . htmlspecialchars($primaryColor, ENT_QUOTES, 'UTF-8') . ';--secondary:' . $secondaryColor . ';--shadow:' . $shadowColor . ';}
[data-integration="' . $serviceName . '"].wa-fab{
  position:fixed; ' . $sideCSS . ' bottom:calc(' . (int)$offset_y . 'px + env(safe-area-inset-bottom));
  z-index:2147483000;
  display:inline-flex; align-items:center; gap:12px;
  padding:14px 18px; min-height:48px; border-radius:999px;
  text-decoration:none; color:#fff;
  background:linear-gradient(135deg,var(--primary) 0%,var(--secondary) 100%);
  border:1px solid rgba(255,255,255,.35);
  box-shadow:0 10px 30px var(--shadow);
  backdrop-filter:saturate(1.2) blur(1px);
  transform:translateZ(0);
  will-change:transform, box-shadow;
  font:600 15px/1.1 system-ui,-apple-system,Segoe UI,Roboto,Arial,sans-serif;
  letter-spacing:.2px;
  -webkit-tap-highlight-color:transparent;
  animation:wa-pop .45s cubic-bezier(.2,.9,.2,1.2) both, wa-pulse 2.2s ease-in-out infinite;
}
[data-integration="' . $serviceName . '"].wa-fab:hover{
  transform:translateY(-4px);
  box-shadow:0 16px 40px var(--shadow);
}
[data-integration="' . $serviceName . '"].wa-fab:active{
  transform:translateY(-1px) scale(.99);
}
[data-integration="' . $serviceName . '"].wa-fab:focus-visible{
  outline:none;
  box-shadow:0 0 0 3px rgba(255,255,255,.6), 0 0 0 6px ' . $shadowColor . ', 0 16px 40px var(--shadow);
}

/* Subtle attention ring & highlight */
[data-integration="' . $serviceName . '"].wa-fab::before,
[data-integration="' . $serviceName . '"].wa-fab::after{
  content:""; position:absolute; inset:-6px; border-radius:inherit; pointer-events:none;
}
[data-integration="' . $serviceName . '"].wa-fab::before{
  box-shadow:0 0 0 0 ' . str_replace('.55', '.45', $shadowColor) . ';
  animation:wa-ring 2.2s ease-out infinite;
}
[data-integration="' . $serviceName . '"].wa-fab::after{
  background:radial-gradient(40% 50% at 30% 30%, rgba(255,255,255,.35), transparent 60%);
  opacity:.55; mix-blend-mode:soft-light; filter:blur(.5px);
}

[data-integration="' . $serviceName . '"].wa-fab svg{
  width:26px; height:26px; flex:0 0 26px; display:block; fill:#fff;
  filter:drop-shadow(0 1px 0 rgba(0,0,0,.2));
}
[data-integration="' . $serviceName . '"].wa-fab .wa-label{
  font-size:15px; white-space:nowrap; text-shadow:0 1px 2px rgba(0,0,0,.25);
}

/* Compact on small screens (keep it noticeable but less obtrusive) */
@media (max-width:520px){
  [data-integration="' . $serviceName . '"].wa-fab{ padding:12px 14px; gap:10px; min-height:44px; }
  [data-integration="' . $serviceName . '"].wa-fab .wa-label{ display:none; }
}

/* Don\'t show on print */
@media print{ [data-integration="' . $serviceName . '"].wa-fab{ display:none !important; } }

/* Respect reduced motion */
@media (prefers-reduced-motion:reduce){
  [data-integration="' . $serviceName . '"].wa-fab{ animation:none !important; }
  [data-integration="' . $serviceName . '"].wa-fab::before{ animation:none !important; }
}

/* Animations */
@keyframes wa-pop{0%{opacity:0; transform:translateY(10px) scale(.9);} 100%{opacity:1; transform:translateY(0) scale(1);}}
@keyframes wa-pulse{0%,100%{box-shadow:0 10px 30px var(--shadow);} 50%{box-shadow:0 18px 48px var(--shadow);}}
@keyframes wa-ring{0%{box-shadow:0 0 0 0 ' . str_replace('.55', '.45', $shadowColor) . ';} 100%{box-shadow:0 0 0 16px rgba(' . str_replace(['rgba(', ',', '.55)'], ['', '', '0)'], $shadowColor) . ';}}
' . $mobileCSS . '
' . $iconOnlyCSS . '
</style>';

                    // Build the button HTML with appropriate icon
                    $code .= '<a class="wa-fab" data-integration="' . $serviceName . '" data-position="' . htmlspecialchars($position, ENT_QUOTES, 'UTF-8') . '" data-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '" data-username="' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '" data-show-mobile="' . htmlspecialchars($show_mobile, ENT_QUOTES, 'UTF-8') . '"';

                    // Include common sizing and offsets for Telegram/Facebook
                    if ($isTelegram || $isFacebook) {
                        $code .= ' data-size="' . htmlspecialchars($size, ENT_QUOTES, 'UTF-8') . '" data-icon-only="' . htmlspecialchars($icon_only, ENT_QUOTES, 'UTF-8') . '" data-offset-x="' . (int)$offset_x . '" data-offset-y="' . (int)$offset_y . '" data-aria-label="' . htmlspecialchars($aria_label, ENT_QUOTES, 'UTF-8') . '"';
                    }
                    // Service-specific
                    if ($isFacebook) {
                        $code .= ' data-theme-color="' . htmlspecialchars($theme_color, ENT_QUOTES, 'UTF-8') . '" data-ref="' . htmlspecialchars($ref_param, ENT_QUOTES, 'UTF-8') . '" data-greeting="' . htmlspecialchars($greeting, ENT_QUOTES, 'UTF-8') . '"';
                    }
                    if ($isWhatsApp) {
                        $code .= ' data-phone="' . htmlspecialchars($username, ENT_QUOTES, 'UTF-8') . '"';
                    }

                    $code .= ' href="' . htmlspecialchars($href, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener" aria-label="' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '">';

                    // Check if the icon file exists and include it
                    if (file_exists($iconPath)) {
                        $code .= file_get_contents($iconPath);
                    } else {
                        // Fallback to a simple text if icon doesn't exist
                        $code .= '<svg width="26" height="26" viewBox="0 0 26 26" fill="white"><circle cx="13" cy="13" r="12"/></svg>';
                    }

                    $code .= '<span class="wa-label">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span></a>';
                }
            } elseif (in_array((int)$id, [1,2,3,4,5,6,7,8,9,10,11,12,30,31], true)) {
                $iid = (int)$id;
                $visibility = (int)($_POST['visibility'] ?? 1);
                $code = '';
                $config = [];
                $service = [
                    1 => 'beamer',
                    2 => 'getsitecontrol',
                    3 => 'ga4',
                    4 => 'gtm',
                    5 => 'jivochat',
                    6 => 'onesignal',
                    7 => 'pushalert',
                    8 => 'smartsupp',
                    9 => 'tawkto',
                    10 => 'tidio',
                    11 => 'zendesk',
                    12 => 'getbutton',
                    30 => 'announcekit',
                    31 => 'crisp'
                ][$iid];

                // Build per integration
                if ($iid === 1) { // Beamer
                    $pid = trim($_POST['beamer_product_id'] ?? '');
                    if ($pid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"Beamer Product ID is required.","time"=>1]); exit(); }
                    $code = '<script>window.beamer_config = { product_id: "' . htmlspecialchars($pid, ENT_QUOTES, 'UTF-8') . '" };</script>'
                          . '<script src="https://app.getbeamer.com/js/beamer-embed.js" defer></script>';
                    $config = ['service'=>'beamer','beamer_product_id'=>$pid];
                } elseif ($iid === 2) { // Getsitecontrol
                    $code = trim($_POST['code'] ?? '');
                    // Robust normalization: accept raw code snippet or just a widget key
                    if ($code !== '') {
                        // If only a short key was pasted (e.g., d4exmxgw), build the script tag
                        if (preg_match('~^[A-Za-z0-9_-]{6,}$~', $code) && stripos($code, '<script') === false) {
                            $safeKey = htmlspecialchars($code, ENT_QUOTES, 'UTF-8');
                            $code = '<script type="text/javascript" async src="https://l.getsitecontrol.com/' . $safeKey . '.js"></script>';
                        }
                        // Convert protocol-relative getsitectrl URL to https
                        $code = preg_replace('~src=(["\'])(//l\.getsitecontrol\.com/[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    // Store minimal config descriptor
                    $config = ['service'=>'getsitecontrol'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 3) { // GA4
                    $mid = trim($_POST['ga_measurement_id'] ?? '');
                    $anon = !empty($_POST['ga_anonymize_ip']) ? 'true' : 'false';
                    if ($mid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"GA4 Measurement ID is required.","time"=>1]); exit(); }
                    $code = '<script async src="https://www.googletagmanager.com/gtag/js?id=' . htmlspecialchars($mid, ENT_QUOTES, 'UTF-8') . '"></script>'
                          . '<script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js", new Date());gtag("config","' . htmlspecialchars($mid, ENT_QUOTES, 'UTF-8') . '",{"anonymize_ip":' . $anon . '});</script>';
                    $config = ['service'=>'ga4','ga_measurement_id'=>$mid,'ga_anonymize_ip'=> $anon === 'true' ? '1' : '0'];
                } elseif ($iid === 4) { // GTM
                    $cid = trim($_POST['gtm_container_id'] ?? '');
                    if ($cid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"GTM Container ID is required.","time"=>1]); exit(); }
                    $code = '<script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({"gtm.start":new Date().getTime(),event:"gtm.js"});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!="dataLayer"?"&l="+l:"";j.async=true;j.src="https://www.googletagmanager.com/gtm.js?id="+i+dl;f.parentNode.insertBefore(j,f);})(window,document,"script","dataLayer","' . htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') . '");</script>'
                          . '<noscript><iframe src="https://www.googletagmanager.com/ns.html?id=' . htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') . '" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>';
                    $config = ['service'=>'gtm','gtm_container_id'=>$cid];
                } elseif ($iid === 5) { // JivoChat
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'jivochat'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 6) { // OneSignal
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'onesignal'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 7) { // PushAlert
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'pushalert'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 8) { // Smartsupp
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'smartsupp'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 9) { // Tawk.to
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'tawkto'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 10) { // Tidio
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'tidio'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 11) { // Zendesk
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'zendesk'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 12) { // GetButton send button
                    $code = trim($_POST['code'] ?? '');
                    if ($code !== '') {
                        $code = preg_replace('~src=(["\'])(//[^"\']+)\1~i', "src=$1https:$2$1", $code);
                    }
                    $config = ['service'=>'getbutton'];
                    $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                } elseif ($iid === 30) { // AnnounceKit
                    $rawCode = isset($_POST['code']) ? trim($_POST['code']) : '';
                    if ($rawCode !== '') {
                        $code = $rawCode;
                        $config = ['service' => 'announcekit'];
                    } else {
                        // Kept for backward compatibility, but modal doesn't have URL field now
                        $wurl = trim($_POST['announcekit_widget'] ?? '');
                        if ($wurl !== '') {
                             $code = '<script src="' . htmlspecialchars($wurl, ENT_QUOTES, 'UTF-8') . '" async></script>';
                             $config = ['service' => 'announcekit', 'announcekit_widget' => $wurl];
                        } else {
                            $code = '';
                            $config = ['service' => 'announcekit'];
                        }
                    }
                } elseif ($iid === 31) { // Crisp
                    $wid = trim($_POST['crisp_website_id'] ?? '');
                    $pos = in_array($_POST['crisp_position'] ?? '', ['left','right'], true) ? $_POST['crisp_position'] : 'right';
                    if ($wid === '') { echo json_encode(["t"=>"error","s"=>"error","m"=>"Crisp Website ID is required.","time"=>1]); exit(); }
                    $code = '<script type="text/javascript">window.$crisp=[];window.CRISP_WEBSITE_ID="' . htmlspecialchars($wid, ENT_QUOTES, 'UTF-8') . '";(function(){d=document;s=d.createElement("script");s.src="https://client.crisp.chat/l.js";s.async=1;d.getElementsByTagName("head")[0].appendChild(s);})();</script>';
                    if ($pos === 'left') {
                        $code .= '<script>window.addEventListener("DOMContentLoaded",function(){$crisp.push(["config","position:reverse",true])});</script>';
                    }
                    $config = ['service'=>'crisp','crisp_website_id'=>$wid, 'position'=>$pos];
                }

                $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            } else {
                $code = $_POST['code'];
                $visibility = (int)$_POST['visibility'];
            }

            if (!in_array((int)$visibility, [1, 2, 3], true)) {
                // Log invalid visibility attempt
                sm_log('invalid_visibility', [
                    'integration_id' => $id,
                    'invalid_value' => $visibility,
                    'user_id' => $_SESSION['user'] ?? 'unknown'
                ]);
                $visibility = 1;
            }

            // Build config JSON for no-code editing
            if ((int)$id === 29 || (int)$id === 32 || (int)$id === 33) {
                if ($isFacebook) {
                $config = [
                        'service'     => 'facebook',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                    'show_mobile' => $show_mobile,
                        'theme_color' => $theme_color,
                        'size'        => $size,
                        'icon_only'   => $icon_only,
                        'offset_x'    => (string)(int)$offset_x,
                        'offset_y'    => (string)(int)$offset_y,
                        'aria_label'  => $aria_label,
                        'ref'         => $ref_param,
                        'greeting'    => $greeting,
                    ];
                } elseif ($isTelegram) {
                    // Keep existing minimal Telegram config
                    $config = [
                        'service'     => 'telegram',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                        'show_mobile' => $show_mobile,
                    ];
                } else {
                    // WhatsApp config with message
                    $config = [
                        'service'     => 'whatsapp',
                        'username'    => $username,
                        'position'    => $position,
                        'label'       => $label,
                        'show_mobile' => $show_mobile,
                        'message'     => $message,
                    ];
                }
                $configJson = json_encode($config, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
            } elseif (in_array((int)$id, [1,2,3,4,5,6,7,8,9,10,11,12,31], true)) { // Removed 30 from here
                // $configJson already set in branch
                $configJson = isset($configJson) ? $configJson : null;
            } else {
                $configJson = null;
            }

            // Persist (with graceful fallback if "config" column doesn't exist)
            $conn->beginTransaction();
            try {
                if ($configJson !== null) {
                    $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility, config=:config WHERE id=:id ");
                    $ok = $update->execute([
                        "code" => $code,
                        "visibility" => $visibility,
                        "config" => $configJson,
                        "id" => $id
                    ]);
                } else {
                    $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility WHERE id=:id ");
                    $ok = $update->execute([
                        "code" => $code,
                        "visibility" => $visibility,
                        "id" => $id
                    ]);
                }
            } catch (Exception $e) {
                // Column may not exist; fallback to updating without config
                $update = $conn->prepare("UPDATE integrations SET code=:code, visibility=:visibility WHERE id=:id ");
                $ok = $update->execute([
                    "code" => $code,
                    "visibility" => $visibility,
                    "id" => $id
                ]);
            }

            // Only auto-enable an integration when its code becomes non-empty
            // AND the admin hasn't explicitly disabled it. Do not override a
            // deliberate disable decision.
            $currentStatus = $conn->prepare("SELECT status FROM integrations WHERE id=:id");
            $currentStatus->execute(["id" => $id]);
            $currentStatusRow = $currentStatus->fetch(PDO::FETCH_ASSOC);
            $currentStatusCode = $currentStatusRow ? (int)$currentStatusRow["status"] : 1;

            // Auto-enable only if it was already enabled or code was previously empty
            if ($currentStatusCode === 2 || $currentStatusCode === 1) {
                $newStatusCode = (trim($code) === "") ? 1 : $currentStatusCode;
                // If code is non-empty AND it was previously disabled by explicit toggle,
                // don't auto-re-enable. Only auto-enable if it was already enabled.
                if (trim($code) !== "" && $currentStatusCode === 2) {
                    $newStatusCode = 2; // Keep enabled
                } elseif (trim($code) !== "" && $currentStatusCode === 1) {
                    // Check if this is a first-time code set (status was never toggled)
                    // Keep the explicit disable; don't auto-enable
                    $newStatusCode = 1;
                }
                $setStatus = $conn->prepare("UPDATE integrations SET status=:status WHERE id=:id");
                $setStatus->execute([
                    "status" => $newStatusCode,
                    "id" => $id
                ]);
            }

            if ($ok):
                $conn->commit();
                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;

        if (route(3) == "seo" && $_POST):
            if (!is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null) || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {

                $error = 1;
                $errorText = "CSRF token is invalid.";
                $icon = "error";
                echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon]);
                exit();
            }


            $title = $_POST['title'] ?? '';
            $keywords = $_POST['keywords'] ?? '';
            $description = $_POST['description'] ?? '';
            $canonical_url = $_POST['canonical_url'] ?? '';
            $robots_meta = $_POST['robots_meta'] ?? 'index,follow';
            $head_extra = $_POST['head_extra'] ?? '';
            $foot_extra = $_POST['foot_extra'] ?? '';

            if (!in_array($robots_meta, ['index,follow','noindex,nofollow'], true)) {
                $robots_meta = 'index,follow';
            }

            $conn->beginTransaction();
            $update = $conn->prepare(
                "UPDATE settings SET site_title=:title, site_keywords=:keywords, site_description=:description, canonical_url=:canonical_url, robots_meta=:robots_meta, custom_header=:head_extra, custom_footer=:foot_extra WHERE id=:id "
            );
            $ok = $update->execute([
                "title" => $title,
                "keywords" => $keywords,
                "description" => $description,
                "canonical_url" => $canonical_url,
                "robots_meta" => $robots_meta,
                "head_extra" => $head_extra,
                "foot_extra" => $foot_extra,
                "id" => 1
            ]);

            if ($ok):
                $conn->commit();

                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();

                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;

            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;

        if (route(3) == "google" && $_POST):
            // Validate required fields
            $key = isset($_POST['key']) ? trim($_POST['key']) : '';
            $gsecret = isset($_POST['gsecret']) ? trim($_POST['gsecret']) : '';

            if (empty($key) || empty($gsecret)) {
                echo json_encode(["t" => "error", "m" => "Both Site Key and Secret Key are required.", "s" => "error", "r" => "", "time" => 1]);
                exit();
            }

            // Validate key format (basic check)
            if (!preg_match('/^[A-Za-z0-9_-]+$/', $key) || strlen($key) < 10) {
                echo json_encode(["t" => "error", "m" => "Invalid Site Key format.", "s" => "error", "r" => "", "time" => 1]);
                exit();
            }

            $conn->beginTransaction();
            $update = $conn->prepare("UPDATE settings SET recaptcha_key=:key, recaptcha_secret=:secret WHERE id=:id ");
            $update = $update->execute(array(
                "key" => $key,
                "secret" => $gsecret,
                "id" => 1
            ));

            if ($update):
                $conn->commit();
                $referrer = site_url("admin/settings/integrations");
                $error = 1;
                $errorText = "Transaction successful";
                $icon = "success";
            else:
                $conn->rollBack();
                $error = 1;
                $errorText = "Operation failed";
                $icon = "error";
            endif;
            echo json_encode(["t" => $icon, "m" => $errorText, "s" => $icon, "r" => $referrer, "time" => 1]);
            exit();
        endif;
        $active = $conn->prepare("SELECT * FROM integrations WHERE status=:status");
        $active->execute(array(
            "status" => "2"
        ));
        $active = $active->fetchAll(PDO::FETCH_ASSOC);

        // Generate icon_url for each active integration
        foreach ($active as &$int) {
            $int['icon_url'] = buildIntegrationIconUrl($int['name'], $int['id']);
        }
        unset($int); // Break reference

        $other = $conn->prepare("SELECT * FROM integrations WHERE status=:status");
        $other->execute(array(
            "status" => "1"
        ));
        $other = $other->fetchAll(PDO::FETCH_ASSOC);

        // Generate icon_url for each inactive integration
        foreach ($other as &$int) {
            $int['icon_url'] = buildIntegrationIconUrl($int['name'], $int['id']);
        }
        unset($int); // Break reference
        if (empty($_SESSION["csrf_token"])) {
            $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
        }

        if (route(3) == "enabled" || route(3) == "disabled")
        {
            // Rate limiting for integration toggles (only on actual toggle actions)
            $rateKey = 'integration_toggle_' . md5($_SERVER['REMOTE_ADDR'] ?? 'unknown');
            $rateFile = sys_get_temp_dir() . '/int_rate_' . $rateKey . '.json';
            $rateNow = time();
            $rateData = ['count' => 0, 'window' => $rateNow];

            if (file_exists($rateFile)) {
                $rateData = json_decode(file_get_contents($rateFile), true) ?: $rateData;
            }

            // Reset if window expired (30 seconds)
            if ($rateNow - $rateData['window'] > 30) {
                $rateData = ['count' => 0, 'window' => $rateNow];
            }

            $rateData['count']++;
            file_put_contents($rateFile, json_encode($rateData));

            if ($rateData['count'] > 5) {
                sm_log('rate_limit_integration', ['ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                header("Location:" . site_url("admin/settings/integrations?error=rate_limit"));
                exit;
            }

            // S-ADM-06: integration toggles are POST mutations with a body token.
            if (($_SERVER["REQUEST_METHOD"] ?? "GET") !== "POST"
                || !is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null)
                || $_POST["csrf_token"] === '' || $_SESSION["csrf_token"] === ''
                || !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])) {
                sm_log('csrf_reject', ['action' => 'integration_toggle', 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                header("Location:" . site_url("admin/settings/integrations"));
                exit;
            }

            $id = (int)route(4);

            // Validate integration ID exists
            $check = $conn->prepare("SELECT id FROM integrations WHERE id = :id LIMIT 1");
            $check->execute(['id' => $id]);
            if (!$check->fetch()) {
                sm_log('invalid_integration_id', ['id' => $id, 'ip' => $_SERVER['REMOTE_ADDR'] ?? 'unknown']);
                header("Location:" . site_url("admin/settings/integrations"));
                exit;
            }

            // Validate action type
            $newStatus = 2; // Default to enabled
            if (route(3) == "disabled") {
                $newStatus = 1;
            }

            $update = $conn->prepare("UPDATE integrations SET status=:status WHERE id=:id");
            $update = $update->execute([
                "status" => $newStatus,
                "id" => $id
            ]);

            header("Location:" . site_url("admin/settings/integrations"));
            exit;
        }

    endif;
    //  if( route(3) ): header("Location:".site_url("admin/settings/integrations")); endif;


    elseif (route(2) == "subject"):

        $access = !empty($user["access"]["admin_access"]) || !empty($user["access"]["subject"]);
        if ($access):

            if (route(3) == "edit"):
                if ($_POST):
                    // CSRF protection for subject edit
                    if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || (!is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null) || !hash_equals($_POST["csrf_token"], $_SESSION["csrf_token"]))) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF token. Please try again.";
                        header("Location:" . site_url("admin/settings/subject"));
                        exit;
                    }
                    $id = route(4);
                    $subject = $_POST['subject'] ?? '';

                    if (empty($subject)):
                        $error = 1;
                        $errorText = "Please write a title.";
                        $icon = "error";
                    else:
                        // Defaults for new fields
                        $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
                        $auto_reply = isset($_POST['auto_reply']) ? '1' : '0';
                        // Support multiple auto-reply messages: accept array or string
                        $content_prepared = '';
                        if (isset($_POST['content'])) {
                            if (is_array($_POST['content'])) {
                                $msgs = array_values(array_filter(array_map('trim', $_POST['content']), function($v){ return $v !== ''; }));
                                $content_prepared = json_encode($msgs, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                            } else {
                                $content_prepared = trim((string)$_POST['content']);
                            }
                        }

                        $update = $conn->prepare("UPDATE ticket_subjects SET subject=:subject, content=:content, auto_reply=:auto_reply, is_active=:is_active WHERE subject_id=:id ");
                        $result = $update->execute(array(
                            "id" => $id,
                            "subject" => $subject,
                            "content" => $content_prepared,
                            "auto_reply" => $auto_reply,
                            "is_active" => $is_active
                        ));
                        if ($result):
                            $_SESSION["client"]["data"]["success"] = 1;
                            $_SESSION["client"]["data"]["successText"] = "Transaction successful";
                        else:
                            $_SESSION["client"]["data"]["error"] = 1;
                            $_SESSION["client"]["data"]["errorText"] = "Operation failed";
                        endif;
                        header("Location:" . site_url("admin/settings/subject/edit/" . $id));
                        exit;
                    endif;
                endif;
                $post = $conn->prepare("SELECT * FROM ticket_subjects WHERE subject_id=:id");
                $post->execute(array(
                    "id" => route(4)
                ));
                $post = $post->fetch(PDO::FETCH_ASSOC);
                if (!$post):
                    header("Location:" . site_url("admin/settings/subject"));
                endif;

            elseif (route(3) == "save_order" && $_SERVER['REQUEST_METHOD'] === 'POST'):
                $csrfToken = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
                if (!isset($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrfToken)) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'Invalid security token.']);
                    exit();
                }
                header('Content-Type: application/json');
                $order = isset($_POST['order']) ? $_POST['order'] : [];
                if (!is_array($order)) {
                    $decoded = json_decode((string)$order, true);
                    if (is_array($decoded)) { $order = $decoded; }
                }
                if (!is_array($order) || empty($order)) {
                    echo json_encode(['success' => false, 'message' => 'Invalid order data']);
                    exit();
                }
                try {
                    $conn->beginTransaction();
                    foreach ($order as $position => $subjectId) {
                        $position = $position + 1; // Start at 1
                        $subjectId = (int)$subjectId;  // Cast to integer for safety
                        $update = $conn->prepare("UPDATE ticket_subjects SET sort_order = :position WHERE subject_id = :id");
                        $update->execute(['position' => $position, 'id' => $subjectId]);
                    }
                    $conn->commit();
                    echo json_encode(['success' => true, 'message' => 'Order saved successfully']);
                } catch (Exception $e) {
                    if ($conn->inTransaction()) { $conn->rollBack(); }
                    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
                }
                exit();

            elseif (!route(3)):

                if ($_POST):
                    // CSRF protection for subject create
                    if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || (!is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null) || !hash_equals($_POST["csrf_token"], $_SESSION["csrf_token"]))) {
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF token. Please try again.";
                        header("Location:" . site_url("admin/settings/subject"));
                        exit;
                    }

                    $subject = $_POST['subject'] ?? '';

                    if (empty($subject)):
                        $error = 1;
                        $errorText = "Please write a title.";
                        $icon = "error";
                    else:

                        // Defaults for new fields
                        $is_active = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
                        $auto_reply = isset($_POST['auto_reply']) ? '1' : '0';
                        // Support multiple auto-reply messages on insert
                        $content_prepared = '';
                        if (isset($_POST['content'])) {
                            if (is_array($_POST['content'])) {
                                $msgs = array_values(array_filter(array_map('trim', $_POST['content']), function($v){ return $v !== ''; }));
                                $content_prepared = json_encode($msgs, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
                            } else {
                                $content_prepared = trim((string)$_POST['content']);
                            }
                        }
                        // Determine next sort order
                        $maxStmt = $conn->prepare("SELECT COALESCE(MAX(sort_order),0) AS max_order FROM ticket_subjects");
                        $maxStmt->execute();
                        $maxRow = $maxStmt->fetch(PDO::FETCH_ASSOC);
                        $newOrder = isset($maxRow['max_order']) ? ((int)$maxRow['max_order'] + 1) : 1;

                        $insert = $conn->prepare("INSERT INTO ticket_subjects SET subject=:subject, content=:content, auto_reply=:auto_reply, is_active=:is_active, sort_order=:sort_order");

                        $insert = $insert->execute(array(
                            "subject" => $subject,
                            "content" => $content_prepared,
                            "auto_reply" => $auto_reply,
                            "is_active" => $is_active,
                            "sort_order" => $newOrder
                        ));

                        if ($insert):
                            $success = 1;
                            $successText = "Transaction successful";
                            $referrer = site_url("admin/settings/subject");
                        else:
                            $error = 1;
                            $errorText = "Operation failed";
                        endif;
                    endif;
                endif;

                $subjectList = $conn->prepare("SELECT * FROM ticket_subjects ORDER BY sort_order ASC, subject_id DESC ");
                $subjectList->execute(array());
                $subjectList = $subjectList->fetchAll(PDO::FETCH_ASSOC);

            elseif (route(3) == "delete" && $_SERVER['REQUEST_METHOD'] === 'POST'):
                // CSRF protection for subject delete
                if (!isset($_POST["csrf_token"]) || !isset($_SESSION["csrf_token"]) || (!is_string($_POST["csrf_token"] ?? null) || !is_string($_SESSION["csrf_token"] ?? null) || !hash_equals($_POST["csrf_token"], $_SESSION["csrf_token"]))) {
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Invalid CSRF token. Please try again.";
                    header("Location:" . site_url("admin/settings/subject"));
                    exit();
                }
                $id = route(4);
                if (!countRow(["table" => "ticket_subjects", "where" => ["subject_id" => $id]])):
                    $_SESSION["client"]["data"]["error"] = 1;
                    $_SESSION["client"]["data"]["errorText"] = "Please select a valid subject";
                else:
                    $delete = $conn->prepare("DELETE FROM ticket_subjects WHERE subject_id=:id ");
                    $ok = $delete->execute(array(
                        "id" => $id
                    ));

                    if ($ok):
                        $_SESSION["client"]["data"]["success"] = 1;
                        $_SESSION["client"]["data"]["successText"] = "Subject deleted successfully";
                    else:
                        $_SESSION["client"]["data"]["error"] = 1;
                        $_SESSION["client"]["data"]["errorText"] = "Operation failed";
                    endif;
                endif;
                header("Location:" . site_url("admin/settings/subject"));
                exit();
            else:
                header("Location:" . site_url("admin/settings/subject"));
            endif;
        endif;
        if (route(5)):
            header("Location:" . site_url("admin/settings/subject"));
        endif;

    endif;

    require admin_view('settings');
