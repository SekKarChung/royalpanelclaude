<?php
declare(strict_types=1);

// Polyfill for PHP < 8.1
if (!function_exists("array_is_list")) {
    function array_is_list(array $array): bool
    {
        if ($array === []) {
            return true;
        }
        return array_keys($array) === range(0, count($array) - 1);
    }
}

final class ThemeBuilderHttpException extends RuntimeException
{
    public string $errorCode;
    public int $status;
    public array $extra;

    public function __construct(
        string $errorCode,
        string $message,
        int $status,
        array $extra = []
    ) {
        $this->errorCode = $errorCode;
        $this->status = $status;
        $this->extra = $extra;
        parent::__construct($message);
    }
}

function themeBuilderThrowHttp(
    string $code,
    string $message,
    int $status,
    array $extra = []
): void {
    throw new ThemeBuilderHttpException($code, $message, $status, $extra);
}

function themeBuilderJsonResponse(array $payload, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    http_response_code($status);
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
    );
    exit();
}

function themeBuilderJsonError(
    string $code,
    string $message,
    int $status,
    array $extra = []
): void {
    themeBuilderJsonResponse(
        array_merge(
            [
                "success" => false,
                "code" => $code,
                "message" => $message,
            ],
            $extra
        ),
        $status
    );
}

function themeBuilderRequireCsrf(array $input = []): void
{
    $token =
        $_SERVER["HTTP_X_CSRF_TOKEN"] ??
        ($_SERVER["HTTP_X_CSRF"] ?? ($input["_csrf"] ?? ""));

    if (
        !is_string($token) ||
        $token === "" ||
        !hash_equals((string) ($_SESSION["csrf_token"] ?? ""), $token)
    ) {
        themeBuilderJsonError(
            "CSRF_INVALID",
            "Your session token expired. Refresh the builder and retry.",
            403,
        );
    }
}

function themeBuilderReadJsonBody(): array
{
    $rawBody = (string) file_get_contents("php://input");
    try {
        $decoded = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        themeBuilderJsonError(
            "JSON_INVALID",
            "The request body is not valid JSON.",
            400,
        );
    }

    // Accept a JSON object, including the empty object {}. A top-level JSON
    // array or scalar is not a valid builder request (assoc decoding makes {}
    // and [] look identical, so inspect the raw first non-space character).
    $looksLikeObject = str_starts_with(ltrim($rawBody), "{");
    if (!is_array($decoded) || !$looksLikeObject) {
        themeBuilderJsonError(
            "JSON_OBJECT_REQUIRED",
            "The request body must be a JSON object.",
            400,
        );
    }

    return $decoded;
}
