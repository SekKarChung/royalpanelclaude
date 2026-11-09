<?php

function childPanelsStatuses(): array
{
    return ["all", "pending", "active", "frozen", "expired", "canceled"];
}

function childPanelsMutableStatuses(): array
{
    return ["pending", "active", "frozen", "expired", "canceled"];
}

function childPanelsSearchTypes(): array
{
    return ["panel_id", "username", "domain"];
}

function childPanelsPositivePage($value): int
{
    $page = filter_var($value, FILTER_VALIDATE_INT);
    return $page !== false && $page > 0 ? $page : 1;
}

function childPanelsPositiveId($value): int
{
    $v = filter_var($value, FILTER_VALIDATE_INT);
    return ($v !== false && $v > 0) ? $v : 0;
}

function childPanelsNormalizeDomain(string $value): string
{
    $domain = strtolower(rtrim(trim($value), "."));
    if ($domain === "" || strlen($domain) > 253) {
        return "";
    }
    if (
        preg_match("#^[a-z][a-z0-9+.-]*://#i", $domain) ||
        preg_match("/[\s\/:@?#]/", $domain)
    ) {
        return "";
    }

    $labels = explode(".", $domain);
    if (count($labels) < 2) {
        return "";
    }
    foreach ($labels as $label) {
        if (
            $label === "" ||
            strlen($label) > 63 ||
            !preg_match('/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', $label)
        ) {
            return "";
        }
    }
    if (!preg_match('/^[a-z]{2,63}$/', end($labels))) {
        return "";
    }
    return $domain;
}

function childPanelsLikeValue(string $value): string
{
    return "%" .
        strtr($value, [
            "\\" => "\\\\",
            "%" => "\\%",
            "_" => "\\_",
        ]) .
        "%";
}

function childPanelsBuildAdminFilter(string $status, array $query): array
{
    $safeStatus = in_array($status, childPanelsStatuses(), true)
        ? $status
        : "all";
    $searchType = isset($query["search_type"])
        ? trim((string) $query["search_type"])
        : "panel_id";
    $searchWord = isset($query["search"])
        ? trim(rawurldecode((string) $query["search"]))
        : "";

    $clauses = [];
    $params = [];

    if ($safeStatus !== "all") {
        $clauses[] = "cp.panel_status = :panel_status";
        $params["panel_status"] = $safeStatus;
    }

    if ($searchWord !== "") {
        if (!in_array($searchType, childPanelsSearchTypes(), true)) {
            $clauses[] = "1 = 0";
        } elseif ($searchType === "panel_id") {
            if (!ctype_digit($searchWord) || (int) $searchWord < 1) {
                $clauses[] = "1 = 0";
            } else {
                $clauses[] = "cp.id = :panel_id";
                $params["panel_id"] = (int) $searchWord;
            }
        } elseif ($searchType === "username") {
            $clauses[] = "c.username LIKE :search_like ESCAPE '\\\\'";
            $params["search_like"] = childPanelsLikeValue($searchWord);
        } elseif ($searchType === "domain") {
            $clauses[] = "cp.panel_domain LIKE :search_like ESCAPE '\\\\'";
            $params["search_like"] = childPanelsLikeValue(
                strtolower($searchWord),
            );
        }
    }

    return [
        "sql" => $clauses ? "WHERE " . implode(" AND ", $clauses) : "",
        "params" => $params,
        "search_type" => in_array($searchType, childPanelsSearchTypes(), true)
            ? $searchType
            : "panel_id",
        "search" => $searchWord,
    ];
}

function childPanelsBuildPaginationQuery(array $query): string
{
    $allowed = [];
    foreach (["search", "search_type"] as $key) {
        if (isset($query[$key]) && trim((string) $query[$key]) !== "") {
            $allowed[$key] = (string) $query[$key];
        }
    }
    return http_build_query($allowed, "", "&", PHP_QUERY_RFC3986);
}

function childPanelsCanTransition(string $from, string $to): bool
{
    $allowed = [
        "pending" => ["active", "canceled"],
        "active" => ["frozen", "expired", "canceled"],
        "frozen" => ["active", "expired", "canceled"],
        "expired" => ["active", "canceled"],
        "canceled" => [],
    ];
    return isset($allowed[$from]) && in_array($to, $allowed[$from], true);
}

function childPanelsCredentialKey(): string
{
    if (!extension_loaded('sodium') || !function_exists('sodium_crypto_secretbox')) {
        throw new RuntimeException('Child-panel credential encryption is unavailable.');
    }
    $encoded = getenv("CHILD_PANEL_CREDENTIAL_KEY");
    $key = is_string($encoded) ? base64_decode($encoded, true) : false;
    if ($key === false || strlen($key) !== SODIUM_CRYPTO_SECRETBOX_KEYBYTES) {
        throw new RuntimeException(
            "CHILD_PANEL_CREDENTIAL_KEY must be base64 for exactly 32 bytes",
        );
    }
    return $key;
}

function childPanelsEncryptCredential(string $plaintext): string
{
    $key = childPanelsCredentialKey();
    $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $ciphertext = sodium_crypto_secretbox(
        $plaintext,
        $nonce,
        $key,
    );
    return "v1:" . base64_encode($nonce . $ciphertext);
}

function childPanelsDecryptCredential(string $stored): string
{
    $key = childPanelsCredentialKey();
    if (substr($stored, 0, 3) !== "v1:") {
        throw new RuntimeException("Legacy plaintext credential detected");
    }
    $decoded = base64_decode(substr($stored, 3), true);
    if (
        $decoded === false ||
        strlen($decoded) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES
    ) {
        throw new RuntimeException("Invalid encrypted credential");
    }
    $nonce = substr($decoded, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $ciphertext = substr($decoded, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
    $plaintext = sodium_crypto_secretbox_open(
        $ciphertext,
        $nonce,
        $key,
    );
    if ($plaintext === false) {
        throw new RuntimeException("Credential decryption failed");
    }
    return $plaintext;
}
