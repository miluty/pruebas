<?php
require_once __DIR__ . '/config.php';

function json_response($data, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function get_json_input(): array {
    $raw = file_get_contents('php://input');
    if ($raw === false || $raw === '') return [];
    $data = json_decode($raw, true);
    return is_array($data) ? $data : [];
}

function ensure_csrf(): void {
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') return;
    init_session();
    $client = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $server = $_SESSION['csrf_token'] ?? '';
    if (!$server || !$client || !hash_equals($server, $client)) {
        json_response(['error' => 'CSRF token inválido o ausente'], 403);
    }
}

function csrf_token(): string {
    init_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_login(): int {
    init_session();
    if (empty($_SESSION['user_id'])) {
        json_response(['error' => 'No autenticado'], 401);
    }
    return intval($_SESSION['user_id']);
}

function require_admin(): void {
    $uid = require_login();
    $stmt = db()->prepare("SELECT role FROM users WHERE id=?");
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    if (!$row || $row['role'] !== 'admin') {
        json_response(['error' => 'No autorizado (admin requerido)'], 403);
    }
}

function validate_email(string $email): bool { return (bool)filter_var($email, FILTER_VALIDATE_EMAIL); }
function validate_password(string $pass): bool {
    return strlen($pass) >= 8 && preg_match('/[A-Za-z]/', $pass) && preg_match('/[0-9]/', $pass);
}
function str_clean(string $s, int $max = 255): string {
    $s = trim($s);
    $s = preg_replace('/\s+/', ' ', $s);
    if (mb_strlen($s) > $max) $s = mb_substr($s, 0, $max);
    return $s;
}
function number_positive($n): bool { return is_numeric($n) && floatval($n) > 0; }

function parse_route(): array {
    $q = $_GET['q'] ?? '';
    $q = trim($q, "/");
    $parts = $q !== '' ? explode('/', $q) : [];
    return $parts;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        require_once __DIR__ . '/Conexion.php';
        $pdo = (new Conexion())->getConexion();
    }
    return $pdo;
}

function notify(int $user_id, string $type, string $content): void {
    $stmt = db()->prepare("INSERT INTO notifications (user_id, type, content) VALUES (?, ?, ?)");
    $stmt->execute([$user_id, $type, $content]);
}

function ensure_upload_dir(): string {
    $dir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'uploads';
    if (!is_dir($dir)) mkdir($dir, 0775, true);
    return $dir;
}

function save_upload(string $field, array $allow_ext=['png','jpg','jpeg','webp']): ?string {
    if (!isset($_FILES[$field]) || $_FILES[$field]['error'] !== UPLOAD_ERR_OK) return null;
    $name = $_FILES[$field]['name'];
    $tmp = $_FILES[$field]['tmp_name'];
    $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
    if (!in_array($ext, $allow_ext, true)) return null;
    $destDir = ensure_upload_dir();
    $fname = date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
    $dest = $destDir . DIRECTORY_SEPARATOR . $fname;
    if (!move_uploaded_file($tmp, $dest)) return null;
    return '/uploads/' . $fname;
}
