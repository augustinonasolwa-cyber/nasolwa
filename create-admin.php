<?php
declare(strict_types=1);
session_start();
$configFile = __DIR__ . '/config.php';
if (!is_file($configFile)) { http_response_code(503); exit('Database setup is not complete.'); }
$config = require $configFile;
try {
    $pdo = new PDO('mysql:host='.$config['host'].';dbname='.$config['database'].';charset=utf8mb4', $config['username'], $config['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $count = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
} catch (Throwable $e) { http_response_code(500); exit('Cannot access the users table. Refresh Stockwise once to initialize the database.'); }
if ($count > 0) { http_response_code(404); exit('Administrator already exists.'); }
if (empty($_SESSION['admin_setup_csrf'])) $_SESSION['admin_setup_csrf']=bin2hex(random_bytes(32));
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    if (!hash_equals($_SESSION['admin_setup_csrf'], $_POST['csrf'] ?? '')) { http_response_code(403); exit('Invalid request. Refresh and try again.'); }
    $username=trim($_POST['username'] ?? '');
    $password=(string)($_POST['password'] ?? '');
    $confirm=(string)($_POST['confirm'] ?? '');
    if (!preg_match('/^[A-Za-z0-9_.-]{3,80}$/',$username)) $error='Username must be 3–80 characters (letters, numbers, dot, dash or underscore).';
    elseif (strlen($password)<10) $error='Choose a password with at least 10 characters.';
    elseif ($password!==$confirm) $error='Passwords do not match.';
    else {
        try {
            $pdo->beginTransaction();
            $lock=(int)$pdo->query('SELECT COUNT(*) FROM users FOR UPDATE')->fetchColumn();
            if ($lock!==0) throw new RuntimeException('An administrator account already exists.');
            $stmt=$pdo->prepare('INSERT INTO users (username,password_hash) VALUES (?,?)');
            $stmt->execute([$username,password_hash($password,PASSWORD_DEFAULT)]);
            $pdo->commit();
            unset($_SESSION['admin_setup_csrf']);
            header('Location: index.php?admin_created=1'); exit;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            $error='Could not create the account. Refresh and try again; an account may already exist.';
        }
    }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Create Stockwise administrator</title><style>*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:22px;background:#f3f6fb;color:#17243a;font:15px/1.5 system-ui,Arial}.card{width:min(100%,440px);background:#fff;padding:28px;border:1px solid #e3e9f1;border-radius:16px;box-shadow:0 12px 40px #14243b12}h1{font-size:24px}.field{display:grid;gap:6px;margin:15px 0}.field input{padding:12px;border:1px solid #d5deea;border-radius:8px;font:inherit;width:100%}button{width:100%;padding:13px;background:#2855d9;color:white;border:0;border-radius:8px;font-weight:700;font-size:15px;cursor:pointer}.muted{color:#68778b}.error{padding:10px;background:#fff0f0;color:#a52c36;border-radius:8px}a{color:#2855d9}</style></head><body><main class="card"><h1>Create administrator</h1><p class="muted">Create the first Stockwise login. This page locks automatically after the first account is created.</p><?php if($error!==''): ?><p class="error"><?=htmlspecialchars($error,ENT_QUOTES,'UTF-8')?></p><?php endif; ?><form method="post"><input type="hidden" name="csrf" value="<?=htmlspecialchars($_SESSION['admin_setup_csrf'],ENT_QUOTES,'UTF-8')?>"><div class="field"><label>Username</label><input name="username" minlength="3" maxlength="80" required autocomplete="username"></div><div class="field"><label>Password (at least 10 characters)</label><input type="password" name="password" minlength="10" required autocomplete="new-password"></div><div class="field"><label>Confirm password</label><input type="password" name="confirm" minlength="10" required autocomplete="new-password"></div><button>Create administrator</button></form><p class="muted"><a href="index.php">Back to sign in</a></p></main></body></html>
