<?php
// core/module/client/otp.php

// Use centralized Logger; display_errors controlled by config

// Function to write to OTP log via centralized Logger
function writeOtpLog($message)
{
    Logger::info($message, [
        "otp" => true,
        "user" => $_SESSION["neira_userid"] ?? null,
    ], "app");
}

// Generate CSRF token for OTP page
if (!isset($_SESSION["otp_csrf_token"])) {
    $_SESSION["otp_csrf_token"] = bin2hex(random_bytes(32));
}

// Bootstrap email for admin OTP if missing to avoid redirect loops
if (!isset($_SESSION["email"])) {
    if (
        !empty($user) &&
        !empty($user["access"]["admin_access"]) &&
        !empty($user["email"])
    ) {
        $_SESSION["email"] = $user["email"];
        writeOtpLog(
            "[OTP DEBUG] Bootstrapped email from current admin user: " .
                $_SESSION["email"],
        );
    } else {
        header("Location: " . site_url("admin/login"));
        exit();
    }
}

$email = trim((string) $_SESSION["email"]);
$success = false;
$error = false;
$successText = "";
$errorText = "";

$otpSessionKey = "admin_otp";
$otpConfig = [
    "expires_in" => 300,
    "resend_wait" => 60,
    "max_attempts" => 5,
    "hourly_cap" => 5,
    "window_seconds" => 3600,
];

function otp_json_response(array $payload, int $code = 200): void
{
    http_response_code($code);
    header("Content-Type: application/json; charset=UTF-8");
    echo json_encode($payload);
    exit();
}

$row = $conn->prepare("SELECT * FROM clients WHERE email=:email LIMIT 1");
$row->execute(["email" => $email]);
$user = $row->fetch(PDO::FETCH_ASSOC);
$access = $user ? json_decode((string) $user["access"], true) : null;

if (!$user || empty($access["admin_access"])) {
    header("Location: " . site_url("admin/login"));
    exit();
}

$now = time();

// Handle OTP resend request (AJAX endpoint)
if (route(1) === "send") {
    if (strcasecmp($_SERVER["REQUEST_METHOD"] ?? "GET", "POST") !== 0) {
        otp_json_response(
            ["status" => "error", "message" => "Invalid request method."],
            405,
        );
    }

    // Verify CSRF token for AJAX request
    $csrfToken = $_POST["csrf_token"] ?? "";
    if (!hash_equals($_SESSION["otp_csrf_token"] ?? "", $csrfToken)) {
        otp_json_response(
            ["status" => "error", "message" => "Security token mismatch."],
            403,
        );
    }

    $otpData = $_SESSION[$otpSessionKey] ?? [
        "hash" => null,
        "expires_at" => 0,
        "attempts" => 0,
        "last_sent" => 0,
        "email" => $email,
        "resend_count" => 0,
        "window_start" => $now,
    ];

    if (
        empty($otpData["window_start"]) ||
        $now - (int) $otpData["window_start"] > $otpConfig["window_seconds"]
    ) {
        $otpData["window_start"] = $now;
        $otpData["resend_count"] = 0;
    }

    if (
        !empty($otpData["last_sent"]) &&
        $now - (int) $otpData["last_sent"] < $otpConfig["resend_wait"]
    ) {
        $wait =
            $otpConfig["resend_wait"] - ($now - (int) $otpData["last_sent"]);
        otp_json_response(
            [
                "status" => "error",
                "message" =>
                    "Please wait " .
                    $wait .
                    " seconds before requesting a new code.",
                "resend_after" => $wait,
            ],
            429,
        );
    }

    if ((int) $otpData["resend_count"] >= $otpConfig["hourly_cap"]) {
        $remaining = max(
            0,
            $otpConfig["window_seconds"] -
                ($now - (int) $otpData["window_start"]),
        );
        otp_json_response(
            [
                "status" => "error",
                "message" =>
                    "Too many requests. Try again in " .
                    $remaining .
                    " seconds.",
            ],
            429,
        );
    }

    try {
        $otpCode = (string) random_int(100000, 999999);
    } catch (Exception $e) {
        otp_json_response(
            [
                "status" => "error",
                "message" => "Unable to generate an OTP. Please try again.",
            ],
            500,
        );
    }

    $otpData["hash"] = password_hash($otpCode, PASSWORD_DEFAULT);
    $otpData["expires_at"] = $now + $otpConfig["expires_in"];
    $otpData["attempts"] = 0;
    $otpData["last_sent"] = $now;
    $otpData["email"] = $email;
    $otpData["resend_count"] = (int) $otpData["resend_count"] + 1;
    $_SESSION[$otpSessionKey] = $otpData;

    $body = "<p>Hello,</p>";
    $body .=
        "<p>Your administrator login verification code is <strong>" .
        $otpCode .
        "</strong>.</p>";
    $body .=
        "<p>This code will expire in " .
        $otpConfig["expires_in"] / 60 .
        " minute(s).</p>";
    $body .=
        "<p>If you did not request this code, please contact support immediately.</p>";

    if (
        sendMail([
            "subject" => "Administrator OTP Verification",
            "body" => $body,
            "mail" => $email,
        ])
    ) {
        otp_json_response([
            "status" => "success",
            "expires_at" => $otpData["expires_at"],
            "resend_after" => $otpConfig["resend_wait"],
        ]);
    }

    unset($_SESSION[$otpSessionKey]);
    otp_json_response(
        ["status" => "error", "message" => "Failed to send email."],
        500,
    );
}

$otpData = $_SESSION[$otpSessionKey] ?? null;

// Check for expiration on page load (GET request)
if ($otpData && time() > ($otpData["expires_at"] ?? 0)) {
    unset($_SESSION[$otpSessionKey]);
    header("Location: " . site_url("admin/login"));
    exit();
}

// Only generate initial OTP if this is NOT a form submission and no OTP exists
if (!$otpData || ($otpData["email"] ?? null) !== $email) {
    if ($_SERVER["REQUEST_METHOD"] !== "POST") {
        // Enforce hourly cap for initial generation too
        $hourlyCount = $_SESSION["otp_hourly_count"] ?? [
            "count" => 0,
            "window_start" => $now,
        ];

        if (
            empty($hourlyCount["window_start"]) ||
            $now - $hourlyCount["window_start"] > $otpConfig["window_seconds"]
        ) {
            $hourlyCount = ["count" => 0, "window_start" => $now];
        }

        if ($hourlyCount["count"] >= $otpConfig["hourly_cap"]) {
            $remaining = max(
                0,
                $otpConfig["window_seconds"] -
                    ($now - $hourlyCount["window_start"]),
            );
            $error = 1;
            $errorText =
                "Too many OTP requests. Please try again in " .
                ceil($remaining / 60) .
                " minutes.";
            require admin_view("otp");
            exit();
        }

        writeOtpLog(
            "[OTP DEBUG] Generating initial OTP for email: $email (GET request)",
        );
        try {
            $otpCode = (string) random_int(100000, 999999);
        } catch (Exception $e) {
            $error = 1;
            $errorText =
                "Unable to generate a verification code. Please try logging in again.";
            require admin_view("otp");
            exit();
        }

        $otpData = [
            "hash" => password_hash($otpCode, PASSWORD_DEFAULT),
            "expires_at" => $now + $otpConfig["expires_in"],
            "attempts" => 0,
            "last_sent" => $now,
            "email" => $email,
            "resend_count" => 1,
            "window_start" => $now,
        ];
        $_SESSION[$otpSessionKey] = $otpData;

        // Update hourly count
        $hourlyCount["count"]++;
        $_SESSION["otp_hourly_count"] = $hourlyCount;

        $body = "<p>Hello,</p>";
        $body .=
            "<p>Your administrator login verification code is <strong>" .
            $otpCode .
            "</strong>.</p>";
        $body .=
            "<p>This code will expire in " .
            $otpConfig["expires_in"] / 60 .
            " minute(s).</p>";
        $body .=
            "<p>If you did not request this code, please contact support immediately.</p>";

        if (
            !sendMail([
                "subject" => "Administrator OTP Verification",
                "body" => $body,
                "mail" => $email,
            ])
        ) {
            unset($_SESSION[$otpSessionKey]);
            $error = 1;
            $errorText =
                "Failed to send verification email. Please try logging in again.";
        }
    }
}

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    // Verify CSRF token for form submission
    $csrfToken = $_POST["csrf_token"] ?? "";
    if (!hash_equals($_SESSION["otp_csrf_token"] ?? "", $csrfToken)) {
        $error = 1;
        $errorText =
            "Security token mismatch. Please refresh the page and try again.";
    } else {
        $otpData = $_SESSION[$otpSessionKey] ?? null;
        $submittedOtp = trim((string) ($_POST["otp"] ?? ""));
        $now = time();

        if (!$otpData) {
            $error = 1;
            $errorText = "No active verification. Please request a new code.";
        } elseif ($now > (int) $otpData["expires_at"]) {
            unset($_SESSION[$otpSessionKey]);
            $error = 1;
            $errorText =
                "The verification code has expired. Please request a new one.";
        } elseif ((int) $otpData["attempts"] >= $otpConfig["max_attempts"]) {
            unset($_SESSION[$otpSessionKey]);
            $error = 1;
            $errorText =
                "Too many invalid attempts. Request a new verification code.";
        } elseif (!preg_match('/^\d{6}$/', $submittedOtp)) {
            $otpData["attempts"] = ((int) $otpData["attempts"]) + 1;
            $_SESSION[$otpSessionKey] = $otpData;
            $remaining = max(
                $otpConfig["max_attempts"] - (int) $otpData["attempts"],
                0,
            );
            $error = 1;
            $errorText = "Invalid code format. {$remaining} attempt(s) remaining.";
        } elseif (
            !password_verify($submittedOtp, (string) ($otpData["hash"] ?? ""))
        ) {
            writeOtpLog("OTP verification failed.");
            $otpData["attempts"] = ((int) $otpData["attempts"]) + 1;
            $remaining = max(
                $otpConfig["max_attempts"] - (int) $otpData["attempts"],
                0,
            );

            if ((int) $otpData["attempts"] >= $otpConfig["max_attempts"]) {
                unset($_SESSION[$otpSessionKey]);
                writeOtpLog(
                    "[OTP DEBUG] Too many attempts, clearing session for email: $email",
                );
                $error = 1;
                $errorText =
                    "Too many invalid attempts. Request a new verification code.";
            } else {
                $_SESSION[$otpSessionKey] = $otpData;
                writeOtpLog(
                    "[OTP DEBUG] Wrong OTP, attempts now: " .
                        $otpData["attempts"] .
                        " for email: $email",
                );
                $error = 1;
                $errorText = "Incorrect verification code. {$remaining} attempt(s) remaining.";
            }
        } else {
            writeOtpLog(
                "[OTP DEBUG] Correct OTP entered for email: $email, logging in user",
            );
            $row = $conn->prepare(
                "SELECT * FROM clients WHERE email=:email LIMIT 1",
            );
            $row->execute(["email" => $email]);
            $row = $row->fetch(PDO::FETCH_ASSOC);

            $freshAccess = $row ? json_decode((string) ($row["access"] ?? ""), true) : null;
            $pendingId = (int) ($_SESSION["otp_pending_userid"] ?? 0);
            $sessionId = !empty($_SESSION["neira_userlogin"]) ? (int) ($_SESSION["neira_userid"] ?? 0) : 0;
            $challengeVersion = $pendingId ? (int) ($_SESSION["otp_pending_auth_version"] ?? 0) : (int) ($_SESSION["auth_version"] ?? 0);
            if (!$row || (int) $row["client_type"] === 1 || empty($freshAccess["admin_access"])
                || (($pendingId ?: $sessionId) !== (int) $row["client_id"])
                || $challengeVersion < 1 || $challengeVersion !== (int) $row['auth_version']) {
                unset($_SESSION[$otpSessionKey]);
                writeOtpLog("OTP account validation failed.");
                $error = 1;
                $errorText = "Account could not be found.";
            } else {
                unset($_SESSION[$otpSessionKey]);
                writeOtpLog(
                    "[OTP DEBUG] Login successful for email: $email, user ID: " .
                        $row["client_id"],
                );

                $access = $row["access"]
                    ? json_decode((string) $row["access"], true)
                    : [];

                session_regenerate_id(true);
                writeOtpLog(
                    "[OTP DEBUG] Session regenerated for email: $email",
                );
                $_SESSION["neira_adminlogin"] = 1;
                $_SESSION["neira_userlogin"] = 1;
                $_SESSION["neira_userid"] = $row["client_id"];
                $_SESSION["auth_version"] = (int) $row["auth_version"];
                $_SESSION["recaptcha"] = false;
                $_SESSION["otp_verified"] = true;
                writeOtpLog(
                    "[OTP DEBUG] Session variables set for login: adminlogin=" .
                        $_SESSION["neira_adminlogin"] .
                        ", userlogin=" .
                        $_SESSION["neira_userlogin"],
                );

                $isHttps =
                    !empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off";

                // Set remember me cookies if requested during login
                if (
                    isset($_SESSION["otp_pending_remember"]) &&
                    $_SESSION["otp_pending_remember"]
                ) {
                    if (!empty($access["admin_access"])) {
                        royalpanel_setcookie(
                            "a_login",
                            "ok",
                            time() + 604800,
                        );
                    }

                    royalpanel_setcookie(
                        "u_id",
                        (string) $row["client_id"],
                        time() + 604800,
                    );
                    royalpanel_setcookie(
                        "u_login",
                        "ok",
                        time() + 604800,
                    );
                }

                // Clear pending OTP session variables
                $pendingVars = [
                    "otp_pending_username",
                    "otp_pending_userid",
                    "otp_pending_auth_version",
                    "otp_pending_email",
                    "otp_pending_remember",
                    "otp_pending_ip",
                    "otp_hourly_count",
                ];
                foreach ($pendingVars as $var) {
                    if (isset($_SESSION[$var])) {
                        unset($_SESSION[$var]);
                    }
                }

                $insert = $conn->prepare(
                    "INSERT INTO client_report (client_id, action, report_ip, report_date) VALUES (:c_id, :action, :ip, :date)",
                );
                $insert->execute([
                    "c_id" => $row["client_id"],
                    "action" => "Admin logged in.",
                    "ip" => GetIP(),
                    "date" => date("Y-m-d H:i:s"),
                ]);

                $update = $conn->prepare(
                    "UPDATE clients SET login_date=:date, login_ip=:ip WHERE client_id=:c_id",
                );
                $update->execute([
                    "c_id" => $row["client_id"],
                    "date" => date("Y-m-d H:i:s"),
                    "ip" => GetIP(),
                ]);

                // Clear OTP CSRF token after successful login
                unset($_SESSION["otp_csrf_token"]);

                header("Location: " . site_url("admin"));
                writeOtpLog(
                    "[OTP DEBUG] Redirecting to admin for email: $email",
                );
                exit();
            }
        }
    }
}

// Regenerate CSRF token for the form
$_SESSION["otp_csrf_token"] = bin2hex(random_bytes(32));

require admin_view("otp");
exit();
?>
