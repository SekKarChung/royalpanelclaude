<?php
declare(strict_types=1);
/**
 * Database-free tests for child-panel tenancy, the admin guard, the
 * installer helpers, ticket-forwarding rules and the service-detail import.
 */
$root = dirname(__DIR__, 2);
require_once $root . "/core/lib/Database.php";
require_once $root . "/core/lib/tenant.php";
require_once $root . "/core/lib/child_panel_guard.php";
require_once $root . "/core/lib/child_panel_provision.php";
require_once $root . "/core/lib/child_panel_tickets.php";
require_once $root . "/core/lib/child_panel_service_import.php";

$passes = 0;
$fails = 0;
function check(bool $condition, string $message): void
{
    global $passes, $fails;
    if ($condition) { $passes++; echo "PASS: {$message}\n"; }
    else { $fails++; echo "FAIL: {$message}\n"; }
}

// --- host resolution ---
check(royalpanelTenantNormalizeHost("Shop.Example.com:443") === "shop.example.com", "host is lowercased and port removed");
check(royalpanelTenantNormalizeHost("127.0.0.1:8080") === "", "an IP address is never a child-panel host");
check(royalpanelTenantNormalizeHost("evil.com/path") === "", "host with a path is rejected");
check(royalpanelTenantHostCandidates("www.shop.example.com") === ["www.shop.example.com", "shop.example.com"], "www host also matches the bare domain");
check(royalpanelTenantHostCandidates("shop.example.com") === ["shop.example.com"], "bare host matches only itself");
check(royalpanelTenantHostCandidates("bad host") === [], "invalid host yields no candidates");

// --- database identifiers ---
check(royalpanelTenantDatabaseName("royalpanel", 12) === "royalpanel_cp12", "child database name derives from main name and id");
check(royalpanelTenantDatabaseName("royal-panel;drop", 3) === "royal_panel_drop_cp3", "unsafe characters never reach a database name");
check(strlen(royalpanelTenantDatabaseName(str_repeat("a", 64), 2147483647)) <= 64, "child database name fits MySQL's 64 characters");
check(royalpanelTenantDatabaseUser(2147483647) === "rpcp_2147483647" && strlen(royalpanelTenantDatabaseUser(2147483647)) <= 32, "child database user fits MySQL's 32 characters");
check(!royalpanelTenantIdentifierIsSafe("a`b", 64) && !royalpanelTenantIdentifierIsSafe("", 64) && royalpanelTenantIdentifierIsSafe("rp_cp1", 64), "identifier safety check");

// --- session isolation ---
$session = ["neira_userid" => 1, "neira_adminlogin" => 1, "rp_tenant" => "child:5"];
check(royalpanelTenantBindSession($session, "main") === true && !isset($session["neira_userid"]) && $session["rp_tenant"] === "main", "a child-panel session is wiped when presented to the main panel");
$session = ["neira_userid" => 1, "rp_tenant" => "child:5"];
check(royalpanelTenantBindSession($session, "child:6") === true && !isset($session["neira_userid"]), "a child-panel session is wiped on a sibling child panel");
$session = ["neira_userid" => 7];
check(royalpanelTenantBindSession($session, "main") === false && $session["neira_userid"] === 7 && $session["rp_tenant"] === "main", "an existing main-panel session survives the upgrade");
$session = ["neira_userid" => 7];
check(royalpanelTenantBindSession($session, "child:5") === true && !isset($session["neira_userid"]), "an unmarked session is never trusted on a child panel");
$session = ["neira_userid" => 9, "rp_tenant" => "child:5"];
check(royalpanelTenantBindSession($session, "child:5") === false && $session["neira_userid"] === 9, "a session stays valid on its own panel");

// --- parent URL ---
putenv("CHILD_PANEL_PARENT_URL=");
putenv("ALLOWED_HOSTS=panel.example.com,www.panel.example.com");
check(royalpanelTenantParentUrl() === "https://panel.example.com", "parent URL defaults to the first allowed host");
putenv("CHILD_PANEL_PARENT_URL=https://main.example.com/");
check(royalpanelTenantParentUrl() === "https://main.example.com", "configured parent URL is used without a trailing slash");
putenv("CHILD_PANEL_PARENT_URL=https://main.example.com/api");
$threw = false;
try { royalpanelTenantParentUrl(); } catch (RuntimeException $e) { $threw = true; }
check($threw, "a parent URL with a path is refused");
putenv("CHILD_PANEL_PARENT_URL=");

// --- admin guard ---
$deny = static fn(array $route, array $post = [], string $method = "POST"): bool => childPanelGuardDenial($route, $method, $post) !== null;
check($deny([1 => "settings", 2 => "providers", 3 => "new"]), "child panel cannot add a provider");
check($deny([1 => "settings", 2 => "providers", 3 => "edit", 4 => "1"]), "child panel cannot edit a provider");
check($deny([1 => "settings", 2 => "providers", 3 => "delete", 4 => "1"]), "child panel cannot delete a provider");
check($deny([1 => "Settings", 2 => "Providers", 3 => "NEW"]), "guard ignores letter case");
check(!$deny([1 => "settings", 2 => "providers"], [], "GET"), "child panel can view its provider");
check(!$deny([1 => "settings", 2 => "providers", 3 => "sync-details"]), "child panel can import service details");
check($deny([1 => "ajax_data"], ["action" => "new_provider"]), "add-provider dialog is refused");
check($deny([1 => "ajax_data"], ["action" => " Edit_Provider "]), "edit-provider dialog is refused");
check(!$deny([1 => "ajax_data"], ["action" => "import_services"]), "service import stays available");
check($deny([1 => "child-panels"]), "child panel cannot manage child panels");
check($deny([1 => "settings", 2 => "modules", 3 => "module_child"]), "child panel cannot enable child-panel sales");
check($deny([1 => "appearance", 2 => "themes", 3 => "Perfect"], ["code" => "<html>"]), "shared theme files cannot be edited");
check(!$deny([1 => "appearance", 2 => "themes", 3 => "Perfect", 4 => "builder", 5 => "save"], ["code" => "x"]), "visual builder stays available");
check(!$deny([1 => "orders"]), "ordinary admin pages stay available");

// --- installer helpers ---
$sql = "/*!40101 SET NAMES utf8mb4 */;\n-- comment\n\nCREATE TABLE IF NOT EXISTS `a` (\n  `id` int(11) NOT NULL,\n  `v` varchar(9) DEFAULT 'x;y'\n) ENGINE=InnoDB;\n/*!40101 SET character_set_client = utf8 */;\n";
$statements = childPanelProvisionSplitSql($sql);
check(count($statements) === 3, "schema dump splits into its statements");
check(str_starts_with($statements[1], "CREATE TABLE") && str_contains($statements[1], "'x;y'") && str_ends_with($statements[1], "ENGINE=InnoDB"), "a multi-line CREATE TABLE stays whole");
$realStatements = childPanelProvisionSplitSql((string) file_get_contents($root . "/db/schema.sql"));
$creates = array_filter($realStatements, static fn(string $s): bool => str_starts_with($s, "CREATE TABLE"));
check(count($creates) === substr_count((string) file_get_contents($root . "/db/schema.sql"), "CREATE TABLE IF NOT EXISTS"), "every table in the base schema becomes exactly one statement");
check(count(array_filter($creates, static fn(string $s): bool => !preg_match('/\) ENGINE=InnoDB[^;]*\z/', $s))) === 0, "every CREATE TABLE statement is complete");
foreach (["child_panels", "ticket_forwards", "services"] as $table) {
    check((bool) preg_grep('/\ACREATE TABLE IF NOT EXISTS `' . $table . '`/', $realStatements), "base schema contains {$table}");
}
check(str_contains((string) file_get_contents($root . "/db/schema.sql"), "`service_avg_seconds` int(11) DEFAULT NULL"), "base schema has the imported average-time column");

check(childPanelProvisionAdminUsername("john.doe") === "john_doe", "installer maps dots in a legacy admin username");
$extras = json_encode(["name" => "Stripe", "min" => "1", "fee" => "2", "secret_key" => "sk_live_x", "nested" => ["api_key" => "k", "currency" => "USD"]]);
$clean = json_decode(childPanelProvisionSanitizePaymentExtras((string) $extras), true);
check($clean["name"] === "Stripe" && $clean["fee"] === "2" && $clean["nested"]["currency"] === "USD", "public payment settings are copied");
check($clean["secret_key"] === "" && $clean["nested"]["api_key"] === "", "payment credentials are never copied to a child panel");
check(childPanelProvisionSanitizePaymentExtras("not json") === "", "unreadable payment settings are dropped");
putenv("CHILD_PANEL_DB_ADMIN_USER");
putenv("CHILD_PANEL_DB_ADMIN_PASS");
check(childPanelProvisionConfigured() === false, "installer reports itself unconfigured without admin credentials");

// --- the purchase helper must accept the application's connection wrapper ---
foreach (["childPanelPurchaseWallet", "childPanelDebitPurchase", "cancelChildPanel"] as $function) {
    if ($function === "cancelChildPanel") require_once $root . "/core/lib/child_panel_cancellation.php";
    $type = (string) (new ReflectionFunction($function))->getParameters()[0]->getType();
    check(str_contains($type, "LoggedPDO") && str_contains($type, "PDO"), "{$function} accepts the application's LoggedPDO connection");
}

// --- ticket forwarding rules ---
check(childPanelTicketTypeForSubject("Request Refill") === "refill", "refill subject maps to refill");
check(childPanelTicketTypeForSubject("Request Refund (Partial or Cancellation)") === "refund", "refund subject maps to refund");
check(childPanelTicketTypeForSubject("Speed Up") === "speedup", "speed-up subject maps to speedup");
check(childPanelTicketTypeForSubject("Payment") === null, "other subjects are not forwarded");
check(array_values(CHILD_PANEL_TICKET_TYPES) === TICKET_ORDER_ACTIONS, "forwarded types match the ticket form's order actions");
check(childPanelTicketOrderAllowed("refill", "Completed") && !childPanelTicketOrderAllowed("refill", "pending"), "refill needs a completed or partial order");
check(childPanelTicketOrderAllowed("refund", "inprogress") && !childPanelTicketOrderAllowed("refund", "canceled") && !childPanelTicketOrderAllowed("refund", "completed"), "refund excludes canceled and completed orders");
check(childPanelTicketOrderAllowed("speedup", "processing") && !childPanelTicketOrderAllowed("speedup", "completed"), "speed-up needs an order in progress");
check(!childPanelTicketOrderAllowed("other", "pending"), "unknown request type is refused");
check(childPanelTicketRefIsValid("shop.example.com#15") && !childPanelTicketRefIsValid("shop.example.com#0") && !childPanelTicketRefIsValid("Shop.example.com#1") && !childPanelTicketRefIsValid("a b#1"), "ticket reference format is enforced");
check(childPanelTicketLikeEscape("50%_a\\") === "50\\%\\_a\\\\", "LIKE wildcards in a reference are escaped");

// --- service detail import ---
$index = childPanelServiceImportIndex([
    ["service" => "10", "desc" => "Fast", "average_time" => 3600],
    ["service" => 11, "desc" => null, "average_time" => null],
    ["service" => 12, "average_time" => "-5"],
    ["name" => "no id"],
    "garbage",
]);
check(array_keys($index) === [10, 11, 12], "service list is indexed by service id and bad rows are skipped");
check($index[10] === ["desc" => "Fast", "average_time" => 3600], "description and average time are read");
check($index[11]["average_time"] === null && $index[12]["average_time"] === null, "missing or negative average time becomes null");

// --- wiring ---
$schedule = require $root . "/core/lib/cron_schedule.php";
$byFile = array_column($schedule["jobs"], null, "file");
check(($byFile["child_panel_provision.php"]["scope"] ?? "") === "main", "installer job runs only for the main panel");
check(isset($byFile["child_ticket_sync.php"]) && !isset($byFile["child_ticket_sync.php"]["scope"]), "ticket sync job runs for child panels");
foreach ($schedule["jobs"] as $job) {
    check(is_file($root . "/core/module/client/cron/" . $job["file"]), "cron file exists: " . $job["file"]);
}
$registry = require $root . "/core/module/admin/migrations/migration_registry.php";
check(isset($registry["20261201_child_panel_tenancy.php"]), "tenancy migration is registered");

echo "\n{$passes} passed, {$fails} failed\n";
exit($fails === 0 ? 0 : 1);
