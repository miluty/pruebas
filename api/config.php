<?php
// ===== Config Neon / Railway (env-first) =====
function envval(string $key, $default = null) {
    $v = getenv($key);
    if ($v === false || $v === null || $v === '') return $default;
    return $v;
}

function parse_db_url(): array {
    $url = envval('DATABASE_URL', envval('DB_URL', ''));
    if ($url) {
        $p = parse_url($url);
        $scheme = $p['scheme'] ?? 'postgresql';
        $driver = ($scheme === 'postgres' || $scheme === 'postgresql') ? 'pgsql' : (($scheme === 'mysql') ? 'mysql' : envval('DB_DRIVER','pgsql'));
        $host = $p['host'] ?? envval('DB_HOST','localhost');
        $port = $p['port'] ?? ($driver==='pgsql' ? 5432 : 3306);
        $user = $p['user'] ?? envval('DB_USER','root');
        $pass = $p['pass'] ?? envval('DB_PASS','');
        $db   = isset($p['path']) ? ltrim($p['path'],'/') : envval('DB_NAME','redsocialquetzales');
        parse_str($p['query'] ?? '', $q);
        $sslmode = $q['sslmode'] ?? envval('DB_SSLMODE', ($driver==='pgsql' ? 'require' : ''));
        return compact('driver','host','port','user','pass','db','sslmode');
    }
    // explicit envs (fallback)
    $driver = envval('DB_DRIVER','pgsql');
    $host = envval('DB_HOST','localhost');
    $port = intval(envval('DB_PORT', $driver==='pgsql'?5432:3306));
    $user = envval('DB_USER','root');
    $pass = envval('DB_PASS','');
    $db   = envval('DB_NAME','redsocialquetzales');
    $sslmode = envval('DB_SSLMODE', $driver==='pgsql'?'require':'');
    return compact('driver','host','port','user','pass','db','sslmode');
}

function db_dsn(array $cfg): string {
    if ($cfg['driver'] === 'pgsql') {
        $dsn = "pgsql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['db']}";
        if (!empty($cfg['sslmode'])) $dsn .= ";sslmode={$cfg['sslmode']}";
        return $dsn;
    } else {
        return "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['db']};charset=utf8mb4";
    }
}

$DBC = parse_db_url();
define('DB_DRIVER', $DBC['driver']);
define('DB_HOST', $DBC['host']);
define('DB_PORT', $DBC['port']);
define('DB_NAME', $DBC['db']);
define('DB_USER', $DBC['user']);
define('DB_PASS', $DBC['pass']);
define('DB_SSLMODE', $DBC['sslmode']);

// Quetzales rate
define('RATE_FIAT_PER_Q', floatval(envval('RATE_FIAT_PER_Q', '10000')));

// ===== Sesiones (ajustadas para local y prod) =====
function init_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        $secure = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
        $secure = boolval(envval('COOKIE_SECURE', $secure ? '1' : '0'));
        session_name('QUETZALESSESS');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure,
        ]);
        session_start();
    }
}
