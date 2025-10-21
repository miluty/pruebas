<?php
declare(strict_types=1);
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/helpers.php';

init_session();
header('Content-Type: application/json; charset=utf-8');

$parts = parse_route();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// -------- Health --------
if (($parts[0] ?? '') === 'health' && $method === 'GET') {
    json_response(['ok'=>true,'ts'=>time(),'driver'=>DB_DRIVER]);
}

// -------- Rutas públicas --------

if (($parts[0] ?? '') === 'csrf' && $method === 'GET') {
    json_response(['csrf' => csrf_token()]);
}

if (($parts[0] ?? '') === 'install' && $method === 'GET') {
    try {
        $cfg = ['driver'=>DB_DRIVER,'host'=>DB_HOST,'port'=>DB_PORT,'db'=>DB_NAME,'user'=>DB_USER,'pass'=>DB_PASS,'sslmode'=>DB_SSLMODE];
        if ($cfg['driver'] === 'mysql') {
            $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};charset=utf8mb4";
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $sql = file_get_contents(__DIR__ . '/schema.mysql.sql');
            $pdo->exec($sql);
        } else {
            $dsn = db_dsn($cfg);
            $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]);
            $sql = file_get_contents(__DIR__ . '/schema.pg.sql');
            $pdo->exec($sql);
        }
        json_response(['ok' => true, 'message' => 'Esquema instalado/actualizado', 'driver'=>DB_DRIVER]);
    } catch (Throwable $e) {
        json_response(['error' => 'Error instalando la base de datos', 'detail' => $e->getMessage(), 'driver'=>DB_DRIVER], 500);
    }
}

// Con DB
$pdo = db();
$LIKE = (DB_DRIVER === 'pgsql') ? 'ILIKE' : 'LIKE';

// helper para INSERT returning id (PG) / lastInsertId (MySQL)
function insert_id_after_exec(PDO $pdo, string $sql, array $args = []) {
    if (DB_DRIVER === 'pgsql') {
        $stmt = $pdo->prepare($sql . " RETURNING id");
        $stmt->execute($args);
        return intval($stmt->fetchColumn());
    } else {
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        return intval($pdo->lastInsertId());
    }
}

// -------- Auth --------
if (($parts[0] ?? '') === 'auth') {
    if (($parts[1] ?? '') === 'register' && $method === 'POST') {
        ensure_csrf();
        $d = get_json_input();
        $name = str_clean($d['name'] ?? '', 120);
        $email = strtolower(trim($d['email'] ?? ''));
        $pass = $d['password'] ?? '';
        if ($name === '' || $email === '' || $pass === '') json_response(['error' => 'Campos requeridos: name, email, password'], 422);
        if (!validate_email($email)) json_response(['error' => 'Email no válido'], 422);
        if (!validate_password($pass)) json_response(['error' => 'Contraseña débil (mín.8 con letras y números)'], 422);
        $stmt = $pdo->prepare('SELECT id FROM users WHERE email=?');
        $stmt->execute([$email]);
        if ($stmt->fetch()) json_response(['error' => 'El email ya está registrado'], 409);
        try {
            $pdo->beginTransaction();
            $uid = insert_id_after_exec($pdo, 'INSERT INTO users (name, email, password_hash, role) VALUES (?,?,?,?)', [$name, $email, password_hash($pass, PASSWORD_DEFAULT), 'user']);
            $pdo->prepare('INSERT INTO wallets (user_id, balance) VALUES (?, 0.00)')->execute([$uid]);
            $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
            $pdo->commit();
            $_SESSION['user_id'] = $uid;
            json_response(['ok' => true, 'user' => ['id'=>$uid,'name'=>$name,'email'=>$email,'role'=>'user']]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error' => 'No se pudo registrar', 'detail' => $e->getMessage()], 500);
        }
    }

    if (($parts[1] ?? '') === 'login' && $method === 'POST') {
        ensure_csrf();
        $d = get_json_input();
        $email = strtolower(trim($d['email'] ?? ''));
        $pass = $d['password'] ?? '';
        if (!validate_email($email) || $pass === '') json_response(['error' => 'Credenciales inválidas'], 422);
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email=?');
        $stmt->execute([$email]);
        $u = $stmt->fetch();
        if (!$u || !password_verify($pass, $u['password_hash'])) json_response(['error' => 'Email o contraseña incorrectos'], 401);
        $_SESSION['user_id'] = intval($u['id']);
        json_response(['ok' => true, 'user' => ['id'=>$u['id'],'name'=>$u['name'],'email'=>$u['email'],'role'=>$u['role']]]);
    }

    if (($parts[1] ?? '') === 'logout' && $method === 'POST') {
        ensure_csrf();
        init_session();
        $_SESSION = [];
        if (ini_get("session.use_cookies")) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', $params['secure'] ?? false, $params['httponly'] ?? true);
        }
        session_destroy();
        json_response(['ok' => true]);
    }
}

// -------- Yo --------
if (($parts[0] ?? '') === 'me') {
    if ($method === 'GET' && count($parts) === 1) {
        $uid = require_login();
        $stmt = $pdo->prepare('SELECT id, name, email, role, created_at FROM users WHERE id=?');
        $stmt->execute([$uid]);
        $user = $stmt->fetch();
        $stmt = $pdo->prepare('SELECT avatar_path, bio, skills, location, rating_avg, rating_count FROM profiles WHERE user_id=?');
        $stmt->execute([$uid]);
        $profile = $stmt->fetch();
        $stmt = $pdo->prepare('SELECT balance FROM wallets WHERE user_id=?');
        $stmt->execute([$uid]);
        $wallet = $stmt->fetch();
        json_response(['user'=>$user, 'profile'=>$profile, 'wallet'=>$wallet]);
    }

    if (($parts[1] ?? '') === 'profile' && $method === 'POST') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $bio = str_clean($d['bio'] ?? '', 1000);
        $skills = str_clean($d['skills'] ?? '', 255);
        $location = str_clean($d['location'] ?? '', 120);
        $stmt = $pdo->prepare('UPDATE profiles SET bio=?, skills=?, location=? WHERE user_id=?');
        $stmt->execute([$bio, $skills, $location, $uid]);
        json_response(['ok'=>true]);
    }

    if (($parts[1] ?? '') === 'avatar' && $method === 'POST') {
        ensure_csrf();
        $uid = require_login();
        $path = save_upload('avatar');
        if (!$path) json_response(['error' => 'Archivo inválido'], 422);
        $stmt = $pdo->prepare('UPDATE profiles SET avatar_path=? WHERE user_id=?');
        $stmt->execute([$path, $uid]);
        json_response(['ok'=>true, 'avatar'=>$path]);
    }
}

// -------- Usuarios --------
if (($parts[0] ?? '') === 'users') {
    if ($method === 'GET' && count($parts) === 1) {
        $q = trim($_GET['q'] ?? '');
        $loc = trim($_GET['location'] ?? '');
        $minr = intval($_GET['min_rating'] ?? 0);
        $sql = "SELECT u.id, u.name, p.location, p.skills, p.rating_avg, p.rating_count, p.avatar_path
                FROM users u JOIN profiles p ON u.id=p.user_id WHERE 1=1";
        $args = [];
        if ($q !== '') {
            if (DB_DRIVER === 'pgsql') {
                $sql .= " AND (u.name ILIKE ? OR p.skills ILIKE ? OR p.bio ILIKE ?)";
                $like="%$q%"; $args = array_merge($args, [$like,$like,$like]);
            } else {
                $sql .= " AND (LOWER(u.name) LIKE LOWER(?) OR LOWER(p.skills) LIKE LOWER(?) OR LOWER(p.bio) LIKE LOWER(?))";
                $like="%$q%"; $args = array_merge($args, [$like,$like,$like]);
            }
        }
        if ($loc !== '') {
            if (DB_DRIVER === 'pgsql') { $sql .= " AND p.location ILIKE ?"; $args[]="%$loc%"; }
            else { $sql .= " AND LOWER(p.location) LIKE LOWER(?)"; $args[]="%$loc%"; }
        }
        if ($minr>0) { $sql .= " AND p.rating_avg >= ?"; $args[]=$minr; }
        $sql .= " ORDER BY p.rating_avg DESC, u.name ASC LIMIT 100";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($method === 'GET' && count($parts) === 2) {
        $id = intval($parts[1]);
        $stmt = $pdo->prepare("SELECT u.id, u.name, u.email, p.* FROM users u JOIN profiles p ON u.id=p.user_id WHERE u.id=?");
        $stmt->execute([$id]);
        $user = $stmt->fetch();
        if (!$user) json_response(['error'=>'Usuario no encontrado'], 404);
        json_response(['item'=>$user]);
    }
}

// -------- Servicios --------
if (($parts[0] ?? '') === 'services') {
    if ($method === 'GET' && count($parts) === 1) {
        $q = trim($_GET['qtext'] ?? '');
        $cat = trim($_GET['category'] ?? '');
        $loc = trim($_GET['location'] ?? '');
        $pmin = $_GET['pmin'] ?? '';
        $pmax = $_GET['pmax'] ?? '';
        $sql = "SELECT s.id, s.title, s.description, s.category, s.location, s.price, s.rating_avg, s.rating_count, u.name as seller
                FROM services s JOIN users u ON s.user_id=u.id
                WHERE s.status='active' AND s.is_approved=TRUE";
        $args = [];
        if ($q !== '') {
            if (DB_DRIVER === 'pgsql') { $sql .= " AND (s.title ILIKE ? OR s.description ILIKE ?)"; $args = array_merge($args, ["%$q%","%$q%"]); }
            else { $sql .= " AND (LOWER(s.title) LIKE LOWER(?) OR LOWER(s.description) LIKE LOWER(?))"; $args = array_merge($args, ["%$q%","%$q%"]); }
        }
        if ($cat !== '') {
            if (DB_DRIVER === 'pgsql') { $sql .= " AND s.category ILIKE ?"; $args[]="%$cat%"; }
            else { $sql .= " AND LOWER(s.category) LIKE LOWER(?)"; $args[]="%$cat%"; }
        }
        if ($loc !== '') {
            if (DB_DRIVER === 'pgsql') { $sql .= " AND s.location ILIKE ?"; $args[]="%$loc%"; }
            else { $sql .= " AND LOWER(s.location) LIKE LOWER(?)"; $args[]="%$loc%"; }
        }
        if ($pmin !== '' && is_numeric($pmin)) { $sql .= " AND s.price >= ?"; $args[]=$pmin; }
        if ($pmax !== '' && is_numeric($pmax)) { $sql .= " AND s.price <= ?"; $args[]=$pmax; }
        $sql .= " ORDER BY s.created_at DESC LIMIT 200";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($args);
        json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($method === 'GET' && count($parts) === 2) {
        $id = intval($parts[1]);
        $stmt = $pdo->prepare("SELECT s.*, u.name as seller FROM services s JOIN users u ON s.user_id=u.id WHERE s.id=?");
        $stmt->execute([$id]);
        $svc = $stmt->fetch();
        if (!$svc) json_response(['error'=>'Servicio no encontrado'], 404);
        $stmt = $pdo->prepare("SELECT path FROM service_images WHERE service_id=? ORDER BY id ASC");
        $stmt->execute([$id]);
        $imgs = $stmt->fetchAll();
        $svc['images'] = array_map(fn($r) => $r['path'], $imgs ?: []);
        json_response(['item'=>$svc]);
    }

    if ($method === 'POST' && count($parts) === 1) {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $title = str_clean($d['title'] ?? '', 140);
        $desc = str_clean($d['description'] ?? '', 5000);
        $cat  = str_clean($d['category'] ?? '', 80);
        $loc  = str_clean($d['location'] ?? '', 120);
        $price = $d['price'] ?? '';
        if ($title===''||$desc===''||!number_positive($price)) json_response(['error'=>'Datos inválidos (title, description, price>0)'], 422);
        if (DB_DRIVER === 'pgsql') {
            $stmt = $pdo->prepare("INSERT INTO services (user_id, title, description, category, location, price) VALUES (?,?,?,?,?,?) RETURNING id");
            $stmt->execute([$uid,$title,$desc,$cat,$loc,number_format((float)$price,2,'.','')]);
            $id = intval($stmt->fetchColumn());
        } else {
            $stmt = $pdo->prepare("INSERT INTO services (user_id, title, description, category, location, price) VALUES (?,?,?,?,?,?)");
            $stmt->execute([$uid,$title,$desc,$cat,$loc,number_format((float)$price,2,'.','')]);
            $id = intval($pdo->lastInsertId());
        }
        json_response(['ok'=>true,'id'=>$id],201);
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'update') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $id = intval($d['id'] ?? 0);
        if ($id<=0) json_response(['error'=>'id requerido'],422);
        $stmt = $pdo->prepare("SELECT user_id FROM services WHERE id=?");
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row || intval($row['user_id']) !== $uid) json_response(['error'=>'No autorizado'],403);
        $title = str_clean($d['title'] ?? '', 140);
        $desc  = str_clean($d['description'] ?? '', 5000);
        $cat   = str_clean($d['category'] ?? '', 80);
        $loc   = str_clean($d['location'] ?? '', 120);
        $price = $d['price'] ?? '';
        $status= ($d['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
        $stmt = $pdo->prepare("UPDATE services SET title=?, description=?, category=?, location=?, price=?, status=? WHERE id=?");
        $stmt->execute([$title,$desc,$cat,$loc,number_format((float)$price,2,'.',''),$status,$id]);
        json_response(['ok'=>true]);
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'upload_image') {
        ensure_csrf();
        $uid = require_login();
        $service_id = intval($_POST['service_id'] ?? 0);
        if ($service_id<=0) json_response(['error'=>'service_id requerido'],422);
        $stmt = $pdo->prepare("SELECT user_id FROM services WHERE id=?");
        $stmt->execute([$service_id]);
        $row = $stmt->fetch();
        if (!$row || intval($row['user_id']) !== $uid) json_response(['error'=>'No autorizado'],403);
        $path = save_upload('image', ['png','jpg','jpeg','webp']);
        if (!$path) json_response(['error'=>'Archivo inválido'],422);
        $stmt = $pdo->prepare("INSERT INTO service_images (service_id, path) VALUES (?,?)");
        $stmt->execute([$service_id, $path]);
        json_response(['ok'=>true, 'path'=>$path]);
    }
}

// -------- Conversaciones & Mensajes --------
if (($parts[0] ?? '') === 'conversations') {
    if ($method === 'POST' && ($parts[1] ?? '') === 'start') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $service_id = intval($d['service_id'] ?? 0);
        if ($service_id<=0) json_response(['error'=>'service_id requerido'],422);
        $stmt = $pdo->prepare("SELECT id, user_id FROM services WHERE id=?");
        $stmt->execute([$service_id]);
        $s = $stmt->fetch();
        if (!$s) json_response(['error'=>'Servicio no encontrado'], 404);
        $buyer_id = $uid;
        $seller_id = intval($s['user_id']);
        if ($buyer_id === $seller_id) json_response(['error'=>'No puedes conversar contigo mismo'], 400);
        $stmt = $pdo->prepare("SELECT id FROM conversations WHERE service_id=? AND buyer_id=? AND seller_id=?");
        $stmt->execute([$service_id,$buyer_id,$seller_id]);
        $c = $stmt->fetch();
        if ($c) { json_response(['ok'=>true,'conv_id'=>intval($c['id'])]); }
        if (DB_DRIVER === 'pgsql') {
            $stmt = $pdo->prepare("INSERT INTO conversations (service_id,buyer_id,seller_id) VALUES (?,?,?) RETURNING id");
            $stmt->execute([$service_id,$buyer_id,$seller_id]);
            $cid = intval($stmt->fetchColumn());
        } else {
            $stmt = $pdo->prepare("INSERT INTO conversations (service_id,buyer_id,seller_id) VALUES (?,?,?)");
            $stmt->execute([$service_id,$buyer_id,$seller_id]);
            $cid = intval($pdo->lastInsertId());
        }
        notify($seller_id, 'message', 'Nueva conversación iniciada');
        json_response(['ok'=>true,'conv_id'=>$cid]);
    }

    if ($method === 'GET' && count($parts) === 1) {
        $uid = require_login();
        $stmt = $pdo->prepare("
            SELECT c.id, c.service_id, s.title, u1.name as buyer, u2.name as seller
            FROM conversations c
            JOIN services s ON c.service_id=s.id
            JOIN users u1 ON c.buyer_id=u1.id
            JOIN users u2 ON c.seller_id=u2.id
            WHERE c.buyer_id=? OR c.seller_id=?
            ORDER BY c.id DESC
        ");
        $stmt->execute([$uid,$uid]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
}

if (($parts[0] ?? '') === 'messages') {
    if ($method === 'GET' && count($parts) === 2) {
        $uid = require_login();
        $cid = intval($parts[1]);
        $stmt = $pdo->prepare("SELECT * FROM conversations WHERE id=? AND (buyer_id=? OR seller_id=?)");
        $stmt->execute([$cid,$uid,$uid]);
        $c = $stmt->fetch();
        if (!$c) json_response(['error'=>'No autorizado'],403);
        $stmt = $pdo->prepare("SELECT m.*, u.name as sender_name FROM messages m JOIN users u ON m.sender_id=u.id WHERE m.conv_id=? ORDER BY m.id ASC");
        $stmt->execute([$cid]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
    if ($method === 'POST' && ($parts[1] ?? '') === 'send') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $cid = intval($d['conv_id'] ?? 0);
        $body = str_clean($d['body'] ?? '', 2000);
        if ($cid<=0 || $body==='') json_response(['error'=>'conv_id y body requeridos'],422);
        $stmt = $pdo->prepare("SELECT * FROM conversations WHERE id=?");
        $stmt->execute([$cid]);
        $c = $stmt->fetch();
        if (!$c || ($uid!==intval($c['buyer_id']) && $uid!==intval($c['seller_id']))) json_response(['error'=>'No autorizado'],403);
        $stmt = $pdo->prepare("INSERT INTO messages (conv_id, sender_id, body) VALUES (?,?,?)");
        $stmt->execute([$cid,$uid,$body]);
        $other = $uid===intval($c['buyer_id']) ? intval($c['seller_id']) : intval($c['buyer_id']);
        notify($other, 'message', 'Nuevo mensaje recibido');
        json_response(['ok'=>true]);
    }
}

// -------- Wallet --------
if (($parts[0] ?? '') === 'wallet') {
    if ($method === 'GET' && ($parts[1] ?? '') === 'history') {
        $uid = require_login();
        $stmt = $pdo->prepare("SELECT * FROM wallet_movements WHERE wallet_id=? ORDER BY id DESC LIMIT 200");
        $stmt->execute([$uid]);
        json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'topup') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $fiat = $d['fiat_amount'] ?? null;
        $q = $d['q_amount'] ?? null;
        if ($fiat !== null) {
            if (!number_positive($fiat)) json_response(['error'=>'fiat_amount inválido'],422);
            $q_amount = floatval($fiat) / RATE_FIAT_PER_Q;
        } else {
            if (!number_positive($q)) json_response(['error'=>'q_amount inválido'],422);
            $q_amount = floatval($q);
        }
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($q_amount,2,'.',''), $uid]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description) VALUES (?,?,?,?)")
                ->execute([$uid, 'topup', number_format($q_amount,2,'.',''), 'Recarga (simulada)']);
            $pdo->commit();
            $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id=?");
            $stmt->execute([$uid]);
            $bal = $stmt->fetch();
            json_response(['ok'=>true, 'balance'=>$bal['balance'], 'q_amount'=>$q_amount]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo recargar','detail'=>$e->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'transfer') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $email = strtolower(trim($d['to_email'] ?? ''));
        $amount = $d['q_amount'] ?? '';
        if (!validate_email($email) || !number_positive($amount)) json_response(['error'=>'Datos inválidos'],422);
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email=?");
        $stmt->execute([$email]);
        $to = $stmt->fetch();
        if (!$to) json_response(['error'=>'Usuario destino no encontrado'],404);
        $to_id = intval($to['id']);
        if ($to_id === $uid) json_response(['error'=>'No puedes transferirte a ti mismo'],400);
        $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id=?");
        $stmt->execute([$uid]);
        $bal = floatval(($stmt->fetch())['balance']);
        $amount = floatval($amount);
        if ($bal < $amount) json_response(['error'=>'Saldo insuficiente'],400);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), $uid]);
            $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), $to_id]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description) VALUES (?,?,?,?)")->execute([$uid,'transfer_out',number_format($amount,2,'.',''),'Transferencia a '.$email]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description) VALUES (?,?,?,?)")->execute([$to_id,'transfer_in',number_format($amount,2,'.',''),'Transferencia de usuario #'.$uid]);
            $pdo->commit();
            notify($to_id,'wallet','Has recibido Q ' . strval($amount));
            json_response(['ok'=>true]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo transferir','detail'=>$e->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'withdraw') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $fiat = $d['fiat_amount'] ?? null;
        $q = $d['q_amount'] ?? null;
        $q_amount = null;
        if ($fiat !== null) {
            if (!number_positive($fiat)) json_response(['error'=>'fiat_amount inválido'],422);
            $q_amount = floatval($fiat) / RATE_FIAT_PER_Q;
        } else {
            if (!number_positive($q)) json_response(['error'=>'q_amount inválido'],422);
            $q_amount = floatval($q);
        }
        $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id=?");
        $stmt->execute([$uid]);
        $bal = floatval(($stmt->fetch())['balance']);
        if ($bal < $q_amount) json_response(['error'=>'Saldo insuficiente'],400);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id=?")->execute([number_format($q_amount,2,'.',''), $uid]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description) VALUES (?,?,?,?)")->execute([$uid,'withdraw',number_format($q_amount,2,'.',''),'Retiro (simulado)']);
            $pdo->commit();
            json_response(['ok'=>true]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo retirar','detail'=>$e->getMessage()],500);
        }
    }
}

// -------- Escrow --------
if (($parts[0] ?? '') === 'escrow') {
    if ($method === 'POST' && ($parts[1] ?? '') === 'create') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $service_id = intval($d['service_id'] ?? 0);
        if ($service_id<=0) json_response(['error'=>'service_id requerido'],422);
        $stmt = $pdo->prepare("SELECT id, user_id, price FROM services WHERE id=? AND status='active' AND is_approved=TRUE");
        $stmt->execute([$service_id]);
        $s = $stmt->fetch();
        if (!$s) json_response(['error'=>'Servicio no disponible'],404);
        $price = floatval($s['price']);
        $seller_id = intval($s['user_id']);
        if ($seller_id === $uid) json_response(['error'=>'No puedes comprar tu propio servicio'],400);
        $stmt = $pdo->prepare("SELECT balance FROM wallets WHERE user_id=?");
        $stmt->execute([$uid]);
        $bal = floatval(($stmt->fetch())['balance']);
        if ($bal < $price) json_response(['error'=>'Saldo insuficiente'],400);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE wallets SET balance = balance - ? WHERE user_id=?")->execute([number_format($price,2,'.',''), $uid]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description, ref_id) VALUES (?,?,?,?,?)")
                ->execute([$uid,'escrow_hold',number_format($price,2,'.',''),'Fondos retenidos en escrow', 'S'.strval($service_id)]);
            if (DB_DRIVER === 'pgsql') {
                $stmt = $pdo->prepare("INSERT INTO escrows (buyer_id, seller_id, service_id, amount) VALUES (?,?,?,?) RETURNING id");
                $stmt->execute([$uid,$seller_id,$service_id,number_format($price,2,'.','')]);
                $eid = intval($stmt->fetchColumn());
            } else {
                $pdo->prepare("INSERT INTO escrows (buyer_id, seller_id, service_id, amount) VALUES (?,?,?,?)")->execute([$uid,$seller_id,$service_id,number_format($price,2,'.','')]);
                $eid = intval($pdo->lastInsertId());
            }
            $pdo->commit();
            notify($seller_id,'escrow','Nuevo escrow #' . $eid . ' creado');
            json_response(['ok'=>true,'escrow_id'=>$eid]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo crear el escrow','detail'=>$e->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'release') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $eid = intval($d['escrow_id'] ?? 0);
        if ($eid<=0) json_response(['error'=>'escrow_id requerido'],422);
        $stmt = $pdo->prepare("SELECT * FROM escrows WHERE id=?");
        $stmt->execute([$eid]);
        $e = $stmt->fetch();
        if (!$e) json_response(['error'=>'Escrow no encontrado'],404);
        if (intval($e['buyer_id']) !== $uid) json_response(['error'=>'Solo el comprador puede liberar'],403);
        if ($e['status']!=='hold' && $e['status']!=='disputed') json_response(['error'=>'Estado inválido para liberar'],400);
        $amount = floatval($e['amount']);
        $seller = intval($e['seller_id']);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE escrows SET status='released', updated_at=NOW() WHERE id=?")->execute([$eid]);
            $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), $seller]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description, ref_id) VALUES (?,?,?,?,?)")
                ->execute([$seller,'escrow_release',number_format($amount,2,'.',''),'Liberación de escrow #'.$eid, 'E'.strval($eid)]);
            $pdo->commit();
            notify($seller,'escrow','Escrow #' . $eid . ' liberado');
            json_response(['ok'=>true]);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo liberar','detail'=>$ex->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'refund') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $eid = intval($d['escrow_id'] ?? 0);
        if ($eid<=0) json_response(['error'=>'escrow_id requerido'],422);
        $stmt = $pdo->prepare("SELECT * FROM escrows WHERE id=?");
        $stmt->execute([$eid]);
        $e = $stmt->fetch();
        if (!$e) json_response(['error'=>'Escrow no encontrado'],404);
        if (intval($e['buyer_id']) !== $uid) json_response(['error'=>'Solo el comprador puede solicitar devolución'],403);
        if ($e['status']!=='hold' && $e['status']!=='disputed') json_response(['error'=>'Estado inválido para devolución'],400);
        $amount = floatval($e['amount']);
        try {
            $pdo->beginTransaction();
            $pdo->prepare("UPDATE escrows SET status='refunded', updated_at=NOW() WHERE id=?")->execute([$eid]);
            $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), $uid]);
            $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description, ref_id) VALUES (?,?,?,?,?)")
                ->execute([$uid,'refund',number_format($amount,2,'.',''),'Reembolso de escrow #'.$eid, 'E'.strval($eid)]);
            $pdo->commit();
            notify(intval($e['seller_id']),'escrow','Escrow #' . $eid . ' reembolsado');
            json_response(['ok'=>true]);
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo reembolsar','detail'=>$ex->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'dispute') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $eid = intval($d['escrow_id'] ?? 0);
        $reason = str_clean($d['reason'] ?? '', 255);
        if ($eid<=0 || $reason==='') json_response(['error'=>'escrow_id y reason requeridos'],422);
        $stmt = $pdo->prepare("SELECT * FROM escrows WHERE id=?");
        $stmt->execute([$eid]);
        $e = $stmt->fetch();
        if (!$e) json_response(['error'=>'Escrow no encontrado'],404);
        if ($uid!==intval($e['buyer_id']) and $uid!==intval($e['seller_id'])) json_response(['error'=>'No autorizado'],403);
        if ($e['status']==='released' || $e['status']==='refunded') json_response(['error'=>'El escrow ya fue cerrado'],400);
        $pdo->prepare("INSERT INTO disputes (escrow_id, opened_by, reason) VALUES (?,?,?)")->execute([$eid,$uid,$reason]);
        $pdo->prepare("UPDATE escrows SET status='disputed', updated_at=NOW() WHERE id=?")->execute([$eid]);
        notify(1,'dispute','Nueva disputa abierta #'.$eid);
        json_response(['ok'=>true]);
    }

    if ($method === 'GET' && ($parts[1] ?? '') === 'my') {
        $uid = require_login();
        $stmt = $pdo->prepare("SELECT * FROM escrows WHERE buyer_id=? OR seller_id=? ORDER BY id DESC");
        $stmt->execute([$uid,$uid]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
}

// -------- Reviews --------
if (($parts[0] ?? '') === 'reviews') {
    if ($method === 'POST' && ($parts[1] ?? '') === 'create') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $service_id = intval($d['service_id'] ?? 0);
        $rating = intval($d['rating'] ?? 0);
        $comment = str_clean($d['comment'] ?? '', 1000);
        if ($service_id<=0 || $rating<1 || $rating>5) json_response(['error'=>'Datos inválidos'],422);
        $stmt = $pdo->prepare("SELECT user_id FROM services WHERE id=?");
        $stmt->execute([$service_id]);
        $s = $stmt->fetch();
        if (!$s) json_response(['error'=>'Servicio no encontrado'],404);
        $seller_id = intval($s['user_id']);
        if ($seller_id === $uid) json_response(['error'=>'No puedes calificar tu propio servicio'],400);
        $pdo->prepare("INSERT INTO reviews (service_id, rater_id, rated_user_id, rating, comment) VALUES (?,?,?,?,?)")
            ->execute([$service_id,$uid,$seller_id,$rating,$comment]);
        $pdo->prepare("UPDATE services SET rating_avg=(SELECT COALESCE(AVG(rating),0) FROM reviews WHERE service_id=?), rating_count=(SELECT COUNT(1) FROM reviews WHERE service_id=?) WHERE id=?")
            ->execute([$service_id,$service_id,$service_id]);
        $pdo->prepare("UPDATE profiles SET rating_avg=(SELECT COALESCE(AVG(rating),0) FROM reviews WHERE rated_user_id=?), rating_count=(SELECT COUNT(1) FROM reviews WHERE rated_user_id=?) WHERE user_id=?")
            ->execute([$seller_id,$seller_id,$seller_id]);
        notify($seller_id,'review','Has recibido una nueva calificación');
        json_response(['ok'=>true]);
    }

    if ($method === 'GET' && count($parts) === 2) {
        $service_id = intval($parts[1]);
        $stmt = $pdo->prepare("SELECT r.*, u.name as rater_name FROM reviews r JOIN users u ON r.rater_id=u.id WHERE r.service_id=? ORDER BY r.id DESC");
        $stmt->execute([$service_id]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
}

// -------- Notificaciones --------
if (($parts[0] ?? '') === 'notifications') {
    if ($method === 'GET') {
        $uid = require_login();
        $stmt = $pdo->prepare("SELECT * FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 100");
        $stmt->execute([$uid]);
        json_response(['items'=>$stmt->fetchAll()]);
    }
    if ($method === 'POST' && ($parts[1] ?? '') === 'read') {
        ensure_csrf();
        $uid = require_login();
        $d = get_json_input();
        $id = intval($d['id'] ?? 0);
        if ($id<=0) json_response(['error'=>'id requerido'],422);
        $pdo->prepare("UPDATE notifications SET is_read=TRUE WHERE id=? AND user_id=?")->execute([$id,$uid]);
        json_response(['ok'=>true]);
    }
}

// -------- Admin --------
if (($parts[0] ?? '') === 'admin') {
    if ($method === 'GET' && ($parts[1] ?? '') === 'metrics') {
        require_admin();
        $out = [];
        $out['users'] = (int)$pdo->query("SELECT COUNT(*) c FROM users")->fetch()['c'];
        $out['services'] = (int)$pdo->query("SELECT COUNT(*) c FROM services")->fetch()['c'];
        $out['escrows_hold'] = (int)$pdo->query("SELECT COUNT(*) c FROM escrows WHERE status='hold'")->fetch()['c'];
        $out['escrows_released'] = (int)$pdo->query("SELECT COUNT(*) c FROM escrows WHERE status='released'")->fetch()['c'];
        $out['volume_q'] = (float)$pdo->query("SELECT COALESCE(SUM(amount),0) s FROM escrows WHERE status IN ('hold','released')")->fetch()['s'];
        $out['top_categories'] = $pdo->query("SELECT COALESCE(category,'General') category, COUNT(*) cnt FROM services GROUP BY category ORDER BY cnt DESC LIMIT 5")->fetchAll();
        json_response(['metrics'=>$out]);
    }

    if ($method === 'GET' && ($parts[1] ?? '') === 'disputes') {
        require_admin();
        $stmt = $pdo->query("SELECT d.*, e.buyer_id, e.seller_id FROM disputes d JOIN escrows e ON d.escrow_id=e.id WHERE d.status='open' ORDER BY d.id DESC");
        json_response(['items'=>$stmt->fetchAll()]);
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'resolve_dispute') {
        ensure_csrf();
        require_admin();
        $d = get_json_input();
        $did = intval($d['dispute_id'] ?? 0);
        $action = $d['action'] ?? '';
        if ($did<=0 || !in_array($action, ['release','refund','dismiss'], true)) json_response(['error'=>'Parámetros inválidos'],422);
        $stmt = $pdo->prepare("SELECT d.*, e.amount, e.seller_id, e.buyer_id FROM disputes d JOIN escrows e ON d.escrow_id=e.id WHERE d.id=?");
        $stmt->execute([$did]);
        $row = $stmt->fetch();
        if (!$row) json_response(['error'=>'Disputa no encontrada'],404);
        $eid = intval($row['escrow_id']);
        $amount = floatval($row['amount']);
        try {
            $pdo->beginTransaction();
            if ($action==='release') {
                $pdo->prepare("UPDATE escrows SET status='released', updated_at=NOW() WHERE id=?")->execute([$eid]);
                $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), intval($row['seller_id'])]);
                $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description, ref_id) VALUES (?,?,?,?,?)")
                    ->execute([intval($row['seller_id']),'escrow_release',number_format($amount,2,'.',''),'Liberación de escrow (disputa) #'.$eid, 'E'.strval($eid)]);
                $pdo->prepare("UPDATE disputes SET status='resolved_release', updated_at=NOW() WHERE id=?")->execute([$did]);
            } elseif ($action==='refund') {
                $pdo->prepare("UPDATE escrows SET status='refunded', updated_at=NOW() WHERE id=?")->execute([$eid]);
                $pdo->prepare("UPDATE wallets SET balance = balance + ? WHERE user_id=?")->execute([number_format($amount,2,'.',''), intval($row['buyer_id'])]);
                $pdo->prepare("INSERT INTO wallet_movements (wallet_id, type, amount, description, ref_id) VALUES (?,?,?,?,?)")
                    ->execute([intval($row['buyer_id']),'refund',number_format($amount,2,'.',''),'Reembolso de escrow (disputa) #'.$eid, 'E'.strval($eid)]);
                $pdo->prepare("UPDATE disputes SET status='resolved_refund', updated_at=NOW() WHERE id=?")->execute([$did]);
            } else {
                $pdo->prepare("UPDATE disputes SET status='dismissed', updated_at=NOW() WHERE id=?")->execute([$did]);
            }
            $pdo->commit();
            json_response(['ok'=>true]);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            json_response(['error'=>'No se pudo resolver','detail'=>$e->getMessage()],500);
        }
    }

    if ($method === 'POST' && ($parts[1] ?? '') === 'approve_service') {
        ensure_csrf();
        require_admin();
        $d = get_json_input();
        $id = intval($d['service_id'] ?? 0);
        $approved = !!($d['approved'] ?? true);
        if ($id<=0) json_response(['error'=>'service_id requerido'],422);
        $pdo->prepare("UPDATE services SET is_approved=? WHERE id=?")->execute([$approved?true:false, $id]);
        json_response(['ok'=>true]);
    }
}

// -------- Reports --------
if (($parts[0] ?? '') === 'reports') {
    if ($method === 'GET' && ($parts[1] ?? '') === 'wallet_csv') {
        $uid = require_login();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="wallet.csv"');
        $out = fopen('php://output','w');
        fputcsv($out, ['id','type','amount','description','ref_id','created_at']);
        $stmt = $pdo->prepare("SELECT id,type,amount,description,ref_id,created_at FROM wallet_movements WHERE wallet_id=? ORDER BY id DESC");
        $stmt->execute([$uid]);
        while($r=$stmt->fetch(PDO::FETCH_NUM)) fputcsv($out,$r);
        fclose($out);
        exit;
    }
}

// -------- Not Found --------
json_response(['error' => 'Ruta no encontrada', 'route' => $parts, 'method' => $method], 404);
