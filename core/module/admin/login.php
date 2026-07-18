<?php
$success = false;
$error = false;
$successText = "";
$errorText = "";

// Generate CSRF token if not exists
if (!isset($_SESSION["login_csrf_token"])) {
    $_SESSION["login_csrf_token"] = bin2hex(random_bytes(32));
}

if (!isset($settings["recaptcha"])) {
    $settings["recaptcha"] = 1;
}

if (!isset($_SESSION["recaptcha"])) {
    $_SESSION["recaptcha"] = false;
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Validate CSRF token
    $csrfToken = $_POST["csrf_token"] ?? "";
    if (!hash_equals($_SESSION["login_csrf_token"] ?? "", $csrfToken)) {
        $error = 1;
        $errorText =
            "Security token mismatch. Please refresh the page and try again.";
        if ($settings["recaptcha"] == 2) {
            $_SESSION["recaptcha"] = true;
        }
    } else {
        // SECURITY: Login rate limiting — max 5 attempts per 60 seconds per IP
        $rateLimitFile = sys_get_temp_dir() . '/admin_login_ratelimit_' . md5(GetIP()) . '.lock';
        $rateLimitWindow = 60;
        $rateLimitMax = 5;
        $rateLimitAttempts = [];
        if (file_exists($rateLimitFile)) {
            $rateLimitAttempts = json_decode(file_get_contents($rateLimitFile), true) ?: [];
        }
        $rateLimitAttempts = array_values(array_filter($rateLimitAttempts, function($ts) use ($rateLimitWindow) {
            return $ts > (time() - $rateLimitWindow);
        }));
        if (count($rateLimitAttempts) >= $rateLimitMax) {
            $error = 1;
            $errorText = "Too many login attempts. Please try again later.";
            Logger::warn("Admin login rate limit hit", ["ip" => GetIP()], "app");
        } else {
            $rateLimitAttempts[] = time();
            file_put_contents($rateLimitFile, json_encode($rateLimitAttempts), LOCK_EX);

        $username = trim($_POST["username"] ?? "");
        $pass = $_POST["password"] ?? "";
        $captcha = $_POST["g-recaptcha-response"] ?? "";
        $remember = isset($_POST["remember"]) ? (int) $_POST["remember"] : 0;
        $googlesecret = $settings["recaptcha_secret"] ?? "";

        // Validate reCAPTCHA if enabled and session requires it
        $captchaValid = true;
        if ($settings["recaptcha"] == 2 && !empty($_SESSION["recaptcha"])) {
            if (!empty($googlesecret) && !empty($captcha)) {
                $captchaResponse = robot(
                    "https://www.google.com/recaptcha/api/siteverify?secret=$googlesecret&response=" .
                        $captcha .
                        "&remoteip=" .
                        $_SERVER["REMOTE_ADDR"],
                );
                $captchaData = json_decode($captchaResponse);
                $captchaValid = $captchaData->success ?? false;
            } else {
                $captchaValid = false;
            }
        }

        if (
            $settings["recaptcha"] == 2 &&
            !$captchaValid &&
            !empty($_SESSION["recaptcha"])
        ) {
            $error = 1;
            $errorText = "Please verify that you are not a robot.";
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userdata_check("username", $username)) {
            $error = 1;
            $errorText = "Username not found in the system.";
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } elseif (!userlogin_check($username, $pass)) {
            $error = 1;
            $errorText = "Your information does not match.";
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
            $errorText = "Your account is suspended.";
            if ($settings["recaptcha"] == 2) {
                $_SESSION["recaptcha"] = true;
            }
        } else {
            // Fetch user by username, then verify password in PHP
            $row = $conn->prepare(
                "SELECT * FROM clients WHERE username = :username",
            );
            $row->execute(["username" => $username]);
            $row = $row->fetch(PDO::FETCH_ASSOC);

            // Verify password: bcrypt-first, legacy MD5 fallback
            $passwordOk = false;
            if ($row) {
                if (strpos($row["password"] ?? '', '$2y$') === 0) {
                    $passwordOk = password_verify($pass, $row["password"]);
                } else {
                    $passwordOk = ($row["password"] === md5(sha1(md5($pass))));
                    // Auto-upgrade legacy password to bcrypt
                    if ($passwordOk) {
                        $upd = $conn->prepare("UPDATE clients SET password=:pw WHERE client_id=:id");
                        $upd->execute(['pw' => password_hash($pass, PASSWORD_BCRYPT), 'id' => $row['client_id']]);
                    }
                }
            }

            if (!$row || !$passwordOk) {
                $error = 1;
                $errorText = "Login failed. Please try again.";
                if ($settings["recaptcha"] == 2) {
                    $_SESSION["recaptcha"] = true;
                }
            } else {
                $access = json_decode($row["access"] ?? "{}", true);

                $currentIp = GetIP();
                $lastLoginIp = !empty($row["login_ip"])
                    ? trim((string) $row["login_ip"])
                    : "";
                $otpEnabled = isset($settings["otp"]) && $settings["otp"] == 2;

                // Normalize IPs for comparison
                $currentIp = trim((string) $currentIp);

                $ipIsTrusted =
                    !empty($lastLoginIp) && $lastLoginIp === $currentIp;

                if (!empty($access["admin_access"])) {
                    // If OTP is enabled, only require it if the IP has changed
                    if ($otpEnabled && !$ipIsTrusted) {
                        // Store minimal session data for OTP verification
                        $_SESSION["email"] = $row["email"]; // Required by otp.php bootstrap
                        $_SESSION["otp_pending_username"] = $username;
                        $_SESSION["otp_pending_userid"] = $row["client_id"];
                        $_SESSION["otp_pending_email"] = $row["email"];
                        $_SESSION["otp_pending_remember"] = $remember;
                        $_SESSION["otp_pending_ip"] = $currentIp;
                        // OTP pending state — password hash NOT stored in session

                        // Clear any previous OTP session
                        if (isset($_SESSION["admin_otp"])) {
                            unset($_SESSION["admin_otp"]);
                        }

                        // Generate OTP code
                        try {
                            $otpCode = (string) random_int(100000, 999999);
                        } catch (Exception $e) {
                            $otpCode = (string) mt_rand(100000, 999999);
                        }

                        // Store OTP data in session
                        $_SESSION["admin_otp"] = [
                            "hash" => password_hash($otpCode, PASSWORD_DEFAULT),
                            "expires_at" => time() + 300, // 5 minutes
                            "attempts" => 0,
                            "email" => $row["email"],
                            "generated_at" => time(),
                        ];

                        // Send OTP email
                        $email = $row["email"];
                        $emailSubject = "Your Admin Login Verification Code";
                        $emailBody = "<p>Hello,</p>
                                    <p>Your administrator login verification code is: <strong>$otpCode</strong></p>
                                    <p>This code will expire in 5 minutes.</p>
                                    <p>If you did not request this code, please contact support immediately.</p>";

                        if (
                            sendMail([
                                "subject" => $emailSubject,
                                "body" => $emailBody,
                                "mail" => $email,
                            ])
                        ) {
                            header("Location: " . site_url("otp"));
                            exit();
                        } else {
                            // Email sending failed - log error and provide alternative
                            error_log(
                                "OTP email failed to send for: " . $email,
                            );
                            $error = 1;
                            $errorText =
                                "Unable to send verification email. Please contact support.";
                            // Clear OTP session on failure
                            unset($_SESSION["email"]);
                            unset($_SESSION["admin_otp"]);
                            unset($_SESSION["otp_pending_username"]);
                            unset($_SESSION["otp_pending_userid"]);
                            unset($_SESSION["otp_pending_email"]);
                            unset($_SESSION["otp_pending_remember"]);
                            unset($_SESSION["otp_pending_ip"]);
                        }
                    } else {
                        // OTP not required or IP is trusted - proceed with login
                        $_SESSION["neira_adminlogin"] = 1;
                        $_SESSION["neira_userlogin"] = 1;
                        $_SESSION["neira_userid"] = $row["client_id"];
                        $_SESSION["recaptcha"] = false;

                        // Automatically verify OTP if trusted IP
                        if ($ipIsTrusted) {
                            $_SESSION["otp_verified"] = true;
                        }

                        // Set remember me cookies
                        if ($remember) {
                            if (!empty($access["admin_access"])) {
                                royalpanel_setcookie(
                                    "a_login",
                                    "ok",
                                    time() + 60 * 60 * 24 * 7,
                                );
                            }

                            // SECURITY: Use session-based remember token instead of password hash
                            $rememberToken = bin2hex(random_bytes(32));
                            $_SESSION["remember_token"] = $rememberToken;

                            royalpanel_setcookie(
                                "u_id",
                                (string)$row["client_id"],
                                time() + 60 * 60 * 24 * 7,
                            );
                            royalpanel_setcookie(
                                "u_remember",
                                $rememberToken,
                                time() + 60 * 60 * 24 * 7,
                            );
                            royalpanel_setcookie(
                                "u_login",
                                "ok",
                                time() + 60 * 60 * 24 * 7,
                            );
                        }

                        // Log login and update last login info
                        $insert = $conn->prepare(
                            "INSERT INTO client_report SET client_id = :c_id, action = :action, report_ip = :ip, report_date = :date",
                        );
                        $insert->execute([
                            "c_id" => $row["client_id"],
                            "action" => "Admin logged in.",
                            "ip" => $currentIp,
                            "date" => date("Y-m-d H:i:s"),
                        ]);

                        $update = $conn->prepare(
                            "UPDATE clients SET login_date = :date, login_ip = :ip WHERE client_id = :c_id",
                        );
                        $update->execute([
                            "c_id" => $row["client_id"],
                            "date" => date("Y.m.d H:i:s"),
                            "ip" => $currentIp,
                        ]);

                        // Regenerate session ID for security
                        session_regenerate_id(true);

                        // Generate new CSRF token for next request
                        $_SESSION["login_csrf_token"] = bin2hex(
                            random_bytes(32),
                        );

                        header("Location: " . site_url("admin"));
                        exit();
                    }
                } else {
                    $error = 1;
                    $errorText =
                        "Administrator account with this information was not found.";
                    if ($settings["recaptcha"] == 2) {
                        $_SESSION["recaptcha"] = true;
                    }
                }
            }
        }
        // Clear rate limit file on successful login
        }
        @unlink($rateLimitFile);
    }
}

// Auto-redirect if already logged in with valid admin session
if (
    !empty($user["access"]["admin_access"]) &&
    isset($_SESSION["neira_adminlogin"]) &&
    $_SESSION["neira_adminlogin"] &&
    (!isset($settings["otp"]) ||
        $settings["otp"] != 2 ||
        isset($_SESSION["otp_verified"]))
) {
    header("Location: " . site_url("admin"));
    exit();
} else {
    // Regenerate CSRF token for the form
    $_SESSION["login_csrf_token"] = bin2hex(random_bytes(32));

    require admin_view("login");
}
?>
