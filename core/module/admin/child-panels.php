<?php
require_once __DIR__ . "/../../lib/child_panels_page.php";

if (empty($user["access"]["child_panels"])) {
    header("Location:" . site_url("admin"));
    exit();
}

$flash = isset($_SESSION["admin_child_panels_flash"])
    ? $_SESSION["admin_child_panels_flash"]
    : [];
unset($_SESSION["admin_child_panels_flash"]);
$success = (isset($flash["type"]) ? $flash["type"] : "") === "success" ? 1 : 0;
$error = (isset($flash["type"]) ? $flash["type"] : "") === "error" ? 1 : 0;
$successText = $success
    ? (string) (isset($flash["message"]) ? $flash["message"] : "")
    : "";
$errorText = $error
    ? (string) (isset($flash["message"]) ? $flash["message"] : "")
    : "";

$redirectWithFlash = function (string $type, string $message): void {
    $_SESSION["admin_child_panels_flash"] = [
        "type" => $type,
        "message" => $message,
    ];
    header("Location:" . site_url("admin/child-panels"));
    exit();
};

$assertPostCsrf = function (): void {
    $sessionToken = (string) (isset($_SESSION["csrf_token"])
        ? $_SESSION["csrf_token"]
        : "");
    $postedToken = (string) (isset($_POST["csrf_token"])
        ? $_POST["csrf_token"]
        : "");
    if (
        $_SERVER["REQUEST_METHOD"] !== "POST" ||
        $sessionToken === "" ||
        !hash_equals($sessionToken, $postedToken)
    ) {
        http_response_code(403);
        throw new RuntimeException("Invalid security token.");
    }
};

if (route(2) === "set-status") {
    try {
        $assertPostCsrf();
        $id = childPanelsPositiveId(route(3));
        if ($id === 0) {
            throw new DomainException("Invalid panel ID.");
        }
        $targetStatus = trim(
            (string) (isset($_POST["panel_status"])
                ? $_POST["panel_status"]
                : ""),
        );
        if (
            !in_array($targetStatus, childPanelsMutableStatuses(), true) ||
            $targetStatus === "canceled"
        ) {
            throw new DomainException("Invalid target status.");
        }

        $conn->beginTransaction();
        $stmt = $conn->prepare(
            "SELECT id, panel_status
             FROM child_panels
             WHERE id = :id
             FOR UPDATE",
        );
        $stmt->execute(["id" => $id]);
        $panel = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$panel) {
            throw new DomainException("Panel not found.");
        }
        if (
            !childPanelsCanTransition(
                (string) $panel["panel_status"],
                $targetStatus,
            )
        ) {
            throw new DomainException("Invalid panel status transition.");
        }

        $update = $conn->prepare(
            "UPDATE child_panels
             SET panel_status = :panel_status
             WHERE id = :id",
        );
        $update->execute([
            "panel_status" => $targetStatus,
            "id" => $id,
        ]);
        if ($update->rowCount() !== 1) {
            throw new RuntimeException("Panel status update failed.");
        }
        $conn->commit();
        $redirectWithFlash("success", "Panel status updated.");
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $redirectWithFlash("error", $e->getMessage());
    }
}

if (route(2) === "reveal-credential") {
    try {
        $assertPostCsrf();
        $panelId = childPanelsPositiveId(route(3));
        if ($panelId === 0) {
            throw new DomainException("Invalid panel ID.");
        }

        $stmt = $conn->prepare(
            "SELECT panel_admin_password FROM child_panels WHERE id = :id",
        );
        $stmt->execute(["id" => $panelId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            throw new DomainException("Panel not found.");
        }

        $plaintext = childPanelsDecryptCredential(
            (string) $row["panel_admin_password"],
        );

        // Audit the credential reveal
        $auditStmt = $conn->prepare(
            "INSERT INTO admin_logs (admin_id, action, detail, ip_address)
             VALUES (:aid, 'reveal_child_panel_credential', :detail, :ip)",
        );
        $auditStmt->execute([
            "aid" => (int) ($user["id"] ?? 0),
            "detail" => "Revealed credential for child panel ID #{$panelId}",
            "ip" => $_SERVER["REMOTE_ADDR"] ?? "",
        ]);

        echo json_encode([
            "t" => "success",
            "m" => $plaintext,
            "s" => "success",
        ]);
        exit();
    } catch (Throwable $e) {
        echo json_encode([
            "t" => "error",
            "m" => $e->getMessage(),
            "s" => "error",
        ]);
        exit();
    }
}

if (route(2) === "cancel") {
    try {
        $assertPostCsrf();
        $id = childPanelsPositiveId(route(3));
        if ($id === 0) {
            throw new DomainException("Invalid panel ID.");
        }

        $conn->beginTransaction();
        $stmt = $conn->prepare(
            "SELECT cp.id,
                    cp.client_id,
                    cp.panel_status,
                    cp.panel_price
             FROM child_panels cp
             WHERE cp.id = :id
             FOR UPDATE",
        );
        $stmt->execute(["id" => $id]);
        $panel = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$panel) {
            throw new DomainException("Panel not found.");
        }
        if (
            !childPanelsCanTransition(
                (string) $panel["panel_status"],
                "canceled",
            )
        ) {
            throw new DomainException(
                "This panel cannot be canceled from its current status.",
            );
        }

        $refund = (float) $panel["panel_price"];
        $updatePanel = $conn->prepare(
            "UPDATE child_panels
             SET panel_status = 'canceled',
                 panel_domain_claim = NULL,
                 panel_refund_amount = :refund_amount,
                 panel_refunded_at = NOW()
             WHERE id = :id",
        );
        $updatePanel->execute([
            "refund_amount" => $refund,
            "id" => $id,
        ]);

        $updateClient = $conn->prepare(
            "UPDATE clients
             SET balance = balance + :balance_refund,
                 spent = GREATEST(0, spent - :spent_refund)
             WHERE client_id = :client_id",
        );
        $updateClient->execute([
            "balance_refund" => $refund,
            "spent_refund" => $refund,
            "client_id" => (int) $panel["client_id"],
        ]);

        if ($updatePanel->rowCount() !== 1 || $updateClient->rowCount() !== 1) {
            throw new RuntimeException("Cancel and refund failed.");
        }

        $report = $conn->prepare(
            "INSERT INTO client_report
             SET client_id = :client_id,
                 action = :action,
                 report_ip = :ip,
                 report_date = :report_date",
        );
        $report->execute([
            "client_id" => (int) $panel["client_id"],
            "action" => "Child panel #{$id} canceled and {$refund} refunded.",
            "ip" => GetIP(),
            "report_date" => date("Y-m-d H:i:s"),
        ]);
        if ($report->rowCount() !== 1) {
            throw new RuntimeException("Refund audit insert failed.");
        }

        $conn->commit();
        $redirectWithFlash("success", "Panel canceled and refunded.");
    } catch (Throwable $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        $redirectWithFlash("error", $e->getMessage());
    }
}

$page = childPanelsPositivePage(route(2));
$status = in_array(route(3), childPanelsStatuses(), true) ? route(3) : "all";
$filter = childPanelsBuildAdminFilter($status, $_GET);
$search_where = $filter["search_type"];
$search_word = $filter["search"];
$perPage = 50;

$countStmt = $conn->prepare(
    "SELECT COUNT(*)
     FROM child_panels cp
     INNER JOIN clients c ON c.client_id = cp.client_id
     {$filter["sql"]}",
);
$countStmt->execute($filter["params"]);
$count = (int) $countStmt->fetchColumn();
$pageCount = max(1, (int) ceil($count / $perPage));
$page = min($page, $pageCount);
$offset = ($page - 1) * $perPage;

$panelStmt = $conn->prepare(
    "SELECT cp.id,
            cp.client_id,
            cp.panel_domain,
            cp.panel_currency,
            cp.panel_status,
            cp.panel_price,
            cp.panel_created,
            cp.panel_admin_username,
            cp.panel_refund_amount,
            cp.panel_refunded_at,
            c.username
     FROM child_panels cp
     INNER JOIN clients c ON c.client_id = cp.client_id
     {$filter["sql"]}
     ORDER BY cp.id DESC
     LIMIT {$offset}, {$perPage}",
);
$panelStmt->execute($filter["params"]);
$panels = $panelStmt->fetchAll(PDO::FETCH_ASSOC);
// Passwords are NOT decrypted in the listing — use the reveal-credential endpoint for on-demand access
foreach ($panels as &$panel) {
    $panel["panel_admin_password_plain"] = "";
}
unset($panel);

$statusCountStmt = $conn->query(
    "SELECT panel_status, COUNT(*) AS total
     FROM child_panels
     GROUP BY panel_status",
);
$statusCounts = array_fill_keys(childPanelsMutableStatuses(), 0);
$allStatusCount = 0;
foreach ($statusCountStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
    $rowStatus = (string) $row["panel_status"];
    $rowTotal = (int) $row["total"];
    if (array_key_exists($rowStatus, $statusCounts)) {
        $statusCounts[$rowStatus] = $rowTotal;
    }
    $allStatusCount += $rowTotal;
}

$paginationQuery = childPanelsBuildPaginationQuery($_GET);
$paginationArr = [
    "count" => $count === 0 ? 0 : $pageCount,
    "current" => $page,
    "next" => min($page + 1, $pageCount),
    "previous" => max($page - 1, 1),
];

require admin_view("child-panels");
