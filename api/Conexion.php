<?php
require_once __DIR__ . '/config.php';

class Conexion {
    private $conexion;

    public function __construct() {
        $cfg = [
            'driver' => DB_DRIVER,
            'host' => DB_HOST,
            'port' => DB_PORT,
            'db' => DB_NAME,
            'user' => DB_USER,
            'pass' => DB_PASS,
            'sslmode' => DB_SSLMODE,
        ];
        $dsn = db_dsn($cfg);
        try {
            $this->conexion = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
        } catch (PDOException $e) {
            http_response_code(500);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['error' => 'DB connection failed', 'detail' => $e->getMessage(), 'driver'=>DB_DRIVER]);
            exit;
        }
    }

    public function getConexion() {
        return $this->conexion;
    }
}
