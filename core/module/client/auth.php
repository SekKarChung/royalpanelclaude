<?php
// auth.php
// Legacy compatibility: rows created while signup HTML-encoded the password can still
// authenticate once, then are transparently re-hashed from the raw bytes (S-AUTH-02).
if (!function_exists("royalpanel_upgrade_legacy_encoded_password")) {
    function royalpanel_upgrade_legacy_encoded_password($conn, string $username, string $pass): bool
    {
        $stmt = $conn->prepare("SELECT client_id, password FROM clients WHERE username=:u");
        $stmt->execute(["u" => $username]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row || strpos((string) $row["password"], '$2y$') !== 0) {
            return false;
        }
        $encoded = htmlentities($pass, ENT_QUOTES | ENT_SUBSTITUTE, "UTF-8");
        if ($encoded === $pass || !password_verify($encoded, (string) $row["password"])) {
            return false;
        }
        $conn->prepare("UPDATE clients SET password=:pw WHERE client_id=:id")
            ->execute(["pw" => password_hash($pass, PASSWORD_BCRYPT), "id" => $row["client_id"]]);
        return true;
    }
}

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
        require_once PATH . '/core/lib/auth_rate_limit.php';
        try {
            $allowed = auth_rate_limit('client:ip', (string) GetIP())
                && auth_rate_limit('client:account', strtolower(trim((string) ($_POST['username'] ?? ''))) . '|' . (string) GetIP());
        } catch (RuntimeException $exception) {
            $allowed = false;
            $errorText = "Authentication temporarily unavailable. Please try again later.";
        }
        if (!$allowed) {
            $error = 1;
            if (empty($errorText)) $errorText = "Too many login attempts. Please try again later.";
        } else {
        $username = trim((string) ($_POST["username"] ?? ""));
        $pass = (string) ($_POST["password"] ?? "");
        $captcha = $_POST["g-recaptcha-response"] ?? "";
        $remember = htmlentities($_POST["remember"] ?? "");
        $googlesecret = $settings["recaptcha_secret"];
        $captcha_control = null;
        if ($settings["recaptcha"] == 2) {
            $captcha_control = robot(
                "https://www.google.com/recaptcha/api/siteverify?secret=" . rawurlencode((string) $googlesecret)
                . "&response=" . rawurlencode((string) $captcha)
                . "&remoteip=" . rawurlencode((string) ($_SERVER["REMOTE_ADDR"] ?? ""))
            );
            $captcha_control = json_decode((string) $captcha_control);
        }

        if (
            $settings["recaptcha"] == 2 &&
            (empty($captcha_control) || empty($captcha_control->success))
        ) {
            $error = 1;
            $errorText = $languageArray["error.signin.recaptcha"];
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (empty($username)) {
            $error = 1;
            $errorText = "Login failed. Please check your credentials.";
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userdata_check("username", $username)) {
            $error = 1;
            $errorText = "Login failed. Please check your credentials.";
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userlogin_check($username, $pass) && !royalpanel_upgrade_legacy_encoded_password($conn, $username, $pass)) {
            $error = 1;
            $errorText = "Login failed. Please check your credentials.";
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
            unset($_SESSION["neira_adminlogin"], $_SESSION["otp_verified"], $_SESSION["admin_otp"]);

            $_SESSION["neira_userlogin"] = 1;
            $_SESSION["neira_userid"] = $row["client_id"];
            $_SESSION["auth_version"] = (int) $row["auth_version"];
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
                $conn->prepare(
                    "UPDATE clients SET remember_token_hash = :h,
                            remember_token_expires = DATE_ADD(NOW(), INTERVAL 7 DAY)
                      WHERE client_id = :id"
                )->execute([
                    "h" => hash("sha256", $rememberToken),
                    "id" => $row["client_id"],
                ]);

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
        } // end rate-limit else
    } // end non-CSRF-error block
} // end login handler
