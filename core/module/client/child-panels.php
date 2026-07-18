<?php
require_once __DIR__ . "/../../lib/child_panels_page.php";

$title = $languageArray["childpanels.title"];

if ($_SESSION["neira_userlogin"] != 1 || $user["client_type"] == 1) {
    Header("Location:" . site_url("logout"));
    exit();
}

if ($_SESSION["neira_userlogin"] == 1):
    if ($settings["sms_verify"] == 2 && $user["sms_verify"] != 2) {
        header("Location:" . site_url("verify/sms"));
        exit();
    }
    if ($settings["mail_verify"] == 2 && $user["mail_verify"] != 2) {
        header("Location:" . site_url("verify/mail"));
        exit();
    }
endif;

if ($settings["panel_selling"] == 1) {
    $route[0] = "404";
    $templateDir = "404";
    require controller("404");
    return;
}

$tickets = $conn->prepare(
    "SELECT id,
            panel_domain,
            panel_currency,
            panel_status,
            panel_price,
            panel_created
     FROM child_panels
     WHERE client_id = :client_id
     ORDER BY panel_created DESC, id DESC",
);
$tickets->execute(["client_id" => (int) $user["client_id"]]);
$ticketList = [];
foreach ($tickets->fetchAll(PDO::FETCH_ASSOC) as $ticket) {
    $ticket["panel_status"] = isset(
        $languageArray["childpanels.status." . $ticket["panel_status"]],
    )
        ? $languageArray["childpanels.status." . $ticket["panel_status"]]
        : ucfirst((string) $ticket["panel_status"]);
    $ticketList[] = $ticket;
}

if (
    empty($_SESSION["child_panel_request_key"]) ||
    !preg_match(
        '/^[a-f0-9]{64}$/',
        (string) $_SESSION["child_panel_request_key"],
    )
) {
    $_SESSION["child_panel_request_key"] = bin2hex(random_bytes(32));
}
$childPanelRequestKey = $_SESSION["child_panel_request_key"];
$data = [
    "domain" => "",
    "panel_currency" => "",
    "admin_username" => "admin",
];

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    $data = [
        "domain" => trim(
            (string) (isset($_POST["domain"]) ? $_POST["domain"] : ""),
        ),
        "panel_currency" => trim(
            (string) (isset($_POST["panel_currency"])
                ? $_POST["panel_currency"]
                : ""),
        ),
        "admin_username" => trim(
            (string) (isset($_POST["admin_username"])
                ? $_POST["admin_username"]
                : ""),
        ),
    ];

    $csrfToken = (string) (isset($_POST["csrf_token"])
        ? $_POST["csrf_token"]
        : "");
    $requestKey = (string) (isset($_POST["request_key"])
        ? $_POST["request_key"]
        : "");
    $adminPassword = (string) (isset($_POST["admin_password"])
        ? $_POST["admin_password"]
        : "");
    $confirmPassword = (string) (isset($_POST["confirm_password"])
        ? $_POST["confirm_password"]
        : "");
    $domain = childPanelsNormalizeDomain($data["domain"]);
    $panelCurrency = $data["panel_currency"];
    $adminUsername = $data["admin_username"];
    $price = max(0.0, (float) $settings["panel_price"]);

    try {
        if (
            empty($_SESSION["csrf_token"]) ||
            !hash_equals((string) $_SESSION["csrf_token"], $csrfToken)
        ) {
            throw new DomainException($languageArray["error.child.csrf"]);
        }
        if (
            !preg_match('/^[a-f0-9]{64}$/', $requestKey) ||
            !hash_equals($childPanelRequestKey, $requestKey)
        ) {
            throw new DomainException($languageArray["error.child.duplicate"]);
        }
        if ($domain === "") {
            throw new DomainException($languageArray["error.child.domain"]);
        }
        if (!preg_match('/^[A-Za-z0-9._-]{3,64}$/', $adminUsername)) {
            throw new DomainException($languageArray["error.child.username"]);
        }
        if (strlen($adminPassword) < 12 || strlen($adminPassword) > 128) {
            throw new DomainException($languageArray["error.child.password"]);
        }
        if (!hash_equals($adminPassword, $confirmPassword)) {
            throw new DomainException(
                $languageArray["error.child.password.notmatch"],
            );
        }

        $currencyStmt = $conn->prepare(
            "SELECT name
             FROM currency
             WHERE name = :currency_name
               AND status = '1'
             LIMIT 1",
        );
        $currencyStmt->execute(["currency_name" => $panelCurrency]);
        if ($currencyStmt->fetchColumn() === false) {
            throw new DomainException($languageArray["error.child.currency"]);
        }

        $conn->beginTransaction();

        $clientStmt = $conn->prepare(
            "SELECT balance, spent, balance_type, debit_limit
             FROM clients
             WHERE client_id = :client_id
             FOR UPDATE",
        );
        $clientStmt->execute([
            "client_id" => (int) $user["client_id"],
        ]);
        $lockedClient = $clientStmt->fetch(PDO::FETCH_ASSOC);
        if (!$lockedClient) {
            throw new RuntimeException("Client account not found.");
        }

        $existingRequest = $conn->prepare(
            "SELECT id
             FROM child_panels
             WHERE client_id = :client_id
               AND request_key = :request_key
             LIMIT 1",
        );
        $existingRequest->execute([
            "client_id" => (int) $user["client_id"],
            "request_key" => $requestKey,
        ]);
        if ($existingRequest->fetchColumn() !== false) {
            throw new DomainException($languageArray["error.child.duplicate"]);
        }

        $insufficient =
            ((int) $lockedClient["balance_type"] === 2 &&
                $price > (float) $lockedClient["balance"]) ||
            ((int) $lockedClient["balance_type"] === 1 &&
                (float) $lockedClient["balance"] - $price <
                    -1 * (float) $lockedClient["debit_limit"]);
        if ($insufficient) {
            throw new DomainException($languageArray["error.child.balance"]);
        }

        $insert = $conn->prepare(
            "INSERT INTO child_panels
             SET client_id = :client_id,
                 panel_domain = :panel_domain,
                 panel_domain_claim = :panel_domain_claim,
                 panel_currency = :panel_currency,
                 panel_price = :panel_price,
                 panel_status = 'pending',
                 panel_admin_username = :admin_username,
                 panel_admin_password = :admin_password,
                 request_key = :request_key,
                 panel_created = :panel_created",
        );
        $insert->execute([
            "client_id" => (int) $user["client_id"],
            "panel_domain" => $domain,
            "panel_domain_claim" => $domain,
            "panel_currency" => $panelCurrency,
            "panel_price" => $price,
            "admin_username" => $adminUsername,
            "admin_password" => childPanelsEncryptCredential($adminPassword),
            "request_key" => $requestKey,
            "panel_created" => date("Y-m-d H:i:s"),
        ]);
        if ($insert->rowCount() !== 1) {
            throw new RuntimeException("Panel order insert failed.");
        }
        $lastId = (int) $conn->lastInsertId();

        $balanceUpdate = $conn->prepare(
            "UPDATE clients
             SET balance = balance - :balance_price,
                 spent = spent + :spent_price
             WHERE client_id = :client_id",
        );
        $balanceUpdate->execute([
            "balance_price" => $price,
            "spent_price" => $price,
            "client_id" => (int) $user["client_id"],
        ]);
        if ($balanceUpdate->rowCount() !== 1) {
            throw new RuntimeException("Balance update failed.");
        }

        $report = $conn->prepare(
            "INSERT INTO client_report
             SET client_id = :client_id,
                 action = :action,
                 report_ip = :ip,
                 report_date = :report_date",
        );
        $report->execute([
            "client_id" => (int) $user["client_id"],
            "action" => "{$price} balance charged for child panel #{$lastId}.",
            "ip" => GetIP(),
            "report_date" => date("Y-m-d H:i:s"),
        ]);
        if ($report->rowCount() !== 1) {
            throw new RuntimeException("Client report insert failed.");
        }

        $conn->commit();
        $_SESSION["child_panel_request_key"] = bin2hex(random_bytes(32));
        $childPanelRequestKey = $_SESSION["child_panel_request_key"];
        $data = [
            "domain" => "",
            "panel_currency" => "",
            "admin_username" => "admin",
        ];
        $success = 1;
        $successText = $languageArray["error.child.success"];
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        if ((int) (isset($e->errorInfo[1]) ? $e->errorInfo[1] : 0) === 1062) {
            $error = 1;
            $errorText =
                strpos($e->getMessage(), "uq_child_panels_domain_claim") !==
                false
                    ? $languageArray["error.child.domain.used"]
                    : $languageArray["error.child.duplicate"];
        } else {
            error_log("CHILD_PANEL_ORDER PDO error: " . $e->getMessage());
            $error = 1;
            $errorText = $languageArray["error.child.fail"];
        }
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $error = 1;
        $errorText =
            $e instanceof DomainException
                ? $e->getMessage()
                : $languageArray["error.child.fail"];
        if (!($e instanceof DomainException)) {
            error_log("CHILD_PANEL_ORDER error: " . $e->getMessage());
        }
    }
}

// Supply template variables via controllerData so Twig receives request_key and form state
$GLOBALS["controllerData"] = [
    "childPanelRequestKey" => $childPanelRequestKey ?? "",
    "data" => $data ?? ["domain" => "", "panel_currency" => "", "admin_username" => "admin"],
    "ticketList" => $ticketList ?? [],
    "error" => $error ?? 0,
    "errorText" => $errorText ?? "",
    "success" => $success ?? 0,
    "successText" => $successText ?? "",
];
