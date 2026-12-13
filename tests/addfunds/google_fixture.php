<?php
declare(strict_types=1);

// Exercise the real callback and database writes in a separate CLI process.
// No network requests, real identities or SDK credentials are used.
namespace Google {
    final class Client {
        public function setClientId($id) {}
        public function setClientSecret($secret) {}
        public function setRedirectUri($uri) {}
        public function addScope($scope) {}
        public function fetchAccessTokenWithAuthCode($code) { return ['access_token' => 'fixture']; }
        public function setAccessToken($token) {}
    }
}
namespace Google\Service {
    final class Oauth2 {
        public $userinfo;
        public function __construct(\Google\Client $client) { $this->userinfo = $this; }
        public function get() {
            return (object)['id' => 'fixture', 'verifiedEmail' => true,
                'email' => 'oauth@example.invalid', 'name' => 'OAuth Fixture'];
        }
    }
}
namespace {
    if (PHP_SAPI !== 'cli' || !getenv('CUSTOMER_FIXTURE_URL')) exit(1);
    require __DIR__ . '/../backend/bootstrap.php';
    $conn = backend_test_connection();
    $settings = ['google' => 2, 'gsecret' => 'fixture', 'gkey' => 'fixture', 'site_timezone' => 0];
    function site_url($path = '') { return '/' . $path; }
    function GetIP() { return '127.0.0.1'; }
    function royalpanel_setcookie(...$args) {}
    function userdata_check($field, $value) {
        global $conn;
        if (!in_array($field, ['username', 'email'], true)) throw new \LogicException('Unexpected field');
        $q = $conn->prepare("SELECT 1 FROM clients WHERE $field=?");
        $q->execute([$value]);
        return (bool)$q->fetchColumn();
    }
    session_start();
    $_SESSION['google_oauth_state'] = $_GET['state'] = bin2hex(random_bytes(12));
    $_REQUEST['code'] = 'fixture';
    register_shutdown_function(function () use ($conn) {
        $row = $conn->query("SELECT * FROM clients WHERE email='oauth@example.invalid'")->fetch();
        $loggedIn = $_SESSION['neira_userid'] ?? null;
        session_destroy();
        if (!$row || !$loggedIn || (int)$loggedIn !== (int)$row['client_id'] ||
            (float)$row['debit_limit'] !== 0.0 || (float)$row['coustm_rate'] !== 0.0 ||
            !$row['register_ip'] || !$row['login_ip'] || !$row['login_date']) {
            throw new \RuntimeException('Google callback failed to create and sign in a prepaid account');
        }
    });
    require __DIR__ . '/../../core/module/client/google.php';
}
