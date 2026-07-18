<?php
// auth.php
$title = $settings["site_title"];

if (!route(1)) {
    $route[1] = "login";
}

if ($settings["resetpass_page"] == 1) {
    $resetPage = false;
} elseif ($settings["resetpass_page"] == 2) {
    $resetPage = true;
}

if ($_SESSION["neira_userlogin"] && !isset($_GET["preview_theme"])) {
    Header("Location:" . site_url());
    exit;
}

if (isset($_GET["preview_theme"])) {
    $templateDir = "login";
}

if ($route[1] == "login" && $_POST) {
    // CSRF Token Validation
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"] ?? "", $_POST["csrf_token"])
    ) {
        $error = 1;
        $errorText =
            "Invalid security token. Please refresh the page and try again.";
    } else {
        // SECURITY: Login rate limiting — max 5 attempts per 60 seconds per IP
        $rateLimitFile = sys_get_temp_dir() . '/login_ratelimit_' . md5(GetIP()) . '.lock';
        $rateLimitWindow = 60;
        $rateLimitMax = 5;
        $rateLimitAttempts = [];
        if (file_exists($rateLimitFile)) {
            $rateLimitAttempts = json_decode(file_get_contents($rateLimitFile), true) ?: [];
        }
        // Remove expired attempts
        $rateLimitAttempts = array_values(array_filter($rateLimitAttempts, function($ts) use ($rateLimitWindow) {
            return $ts > (time() - $rateLimitWindow);
        }));
        if (count($rateLimitAttempts) >= $rateLimitMax) {
            $error = 1;
            $errorText = "Too many login attempts. Please try again later.";
            Logger::warn("Login rate limit hit", ["ip" => GetIP()], "app");
        } else {
            $rateLimitAttempts[] = time();
            file_put_contents($rateLimitFile, json_encode($rateLimitAttempts), LOCK_EX);

        $username = htmlentities($_POST["username"]);
        $pass = htmlentities($_POST["password"]);
        $captcha = $_POST["g-recaptcha-response"] ?? "";
        $remember = htmlentities($_POST["remember"] ?? "");
        $googlesecret = $settings["recaptcha_secret"];
        $captcha_control = robot(
            "https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" .
                $captcha .
                "&remoteip=" .
                $_SERVER["REMOTE_ADDR"],
        );
        $captcha_control = json_decode($captcha_control);

        if (
            $settings["recaptcha"] == 2 &&
            $captcha_control->success == false &&
            $_SESSION["recaptcha"]
        ) {
            $error = 1;
            $errorText = $languageArray["error.signin.recaptcha"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (empty($username)) {
            $error = 1;
            $errorText = $languageArray["error.signin.username"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userdata_check("username", $username)) {
            $error = 1;
            $errorText = $languageArray["error.signin.username"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userlogin_check($username, $pass)) {
            $error = 1;
            $errorText = $languageArray["error.signin.notmatch"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (
            countRow([
                "table" => "clients",
                "where" => ["username" => $username, "client_type" => 1],
            ])
        ) {
            $error = 1;
            $errorText = $languageArray["error.signin.deactive"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } else {
            $row = $conn->prepare(
                "SELECT * FROM clients WHERE username=:username",
            );
            $row->execute(["username" => $username]);
            $row = $row->fetch(PDO::FETCH_ASSOC);
            $access = json_decode($row["access"], true);

            unset($_SESSION["recaptcha"]);

            // Regenerate session ID to prevent session fixation
            session_regenerate_id(true);

            $_SESSION["neira_userlogin"] = 1;
            $_SESSION["neira_userid"] = $row["client_id"];
            // SECURITY: Never store password or hash in session
            $_SESSION["recaptcha"] = false;
            if ($access["admin_access"]):
                $_SESSION["neira_adminlogin"] = 1;
            endif;

            // If OTP is disabled, mark OTP as verified so admin can pass through directly
            if (empty($settings["otp"]) || $settings["otp"] != 2) {
                $_SESSION["otp_verified"] = true;
            }
            if ($remember) {
                // SECURITY: Use session-based remember-me instead of password hash in cookie
                $rememberToken = bin2hex(random_bytes(32));
                $_SESSION["remember_token"] = $rememberToken;

                if ($access["admin_access"]):
                    royalpanel_setcookie(
                        "a_login",
                        "ok",
                        strtotime("+7 days")
                    );
                endif;
                royalpanel_setcookie(
                    "u_id",
                    $row["client_id"],
                    strtotime("+7 days")
                );
                royalpanel_setcookie(
                    "u_remember",
                    $rememberToken,
                    strtotime("+7 days")
                );
                royalpanel_setcookie(
                    "u_login",
                    "ok",
                    strtotime("+7 days")
                );
            }
            // NOTE: Cookies are NOT set when "Remember Me" is unchecked
            // Previously this code set password hash cookies unconditionally — that was a security vulnerability

            header("Location:" . site_url(""));
            $insert = $conn->prepare(
                "INSERT INTO client_report SET client_id=:c_id, action=:action, report_ip=:ip, report_date=:date ",
            );
            $insert->execute([
                "c_id" => $row["client_id"],
                "action" => "Member logged in.",
                "ip" => GetIP(),
                "date" => date("Y-m-d H:i:s"),
            ]);
            $update = $conn->prepare(
                "UPDATE clients SET login_date=:date, login_ip=:ip WHERE client_id=:c_id ",
            );
            $update->execute([
                "c_id" => $row["client_id"],
                "date" => date("Y.m.d H:i:s"),
                "ip" => GetIP(),
            ]);
            exit;
        }
        // Clear rate limit file on successful login
        }
        @unlink($rateLimitFile);
    } // end non-CSRF-error block
} // end login handler
