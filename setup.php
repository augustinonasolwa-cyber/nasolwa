<?php
declare(strict_types=1);
session_start();

$configFile = __DIR__ . '/config.php';
if (file_exists($configFile)) {
    http_response_code(404);
    exit('Setup is already complete.');
}

if (empty($_SESSION['setup_csrf'])) {
    $_SESSION['setup_csrf'] = bin2hex(random_bytes(32));
}
function h(string $value): string {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

$error = '';
$success = false;
$host = '';
$database = '';
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['setup_csrf'], $_POST['csrf'] ?? '')) {
        http_response_code(403);
        exit('Invalid request. Refresh the page and try again.');
    }

    $host = trim($_POST['host'] ?? '');
    $database = trim($_POST['database'] ?? '');
    $username = trim($_POST['username'] ?? '');
    $password = (string)($_POST['password'] ?? '');

    if ($host === '' || $database === '' || $username === '' || $password === '') {
        $error = 'Please complete all four database fields.';
    } else {
        try {
            $pdo = new PDO(
                'mysql:host=' . $host . ';dbname=' . $database . ';charset=utf8mb4',
                $username,
                $password,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 8]
            );

            $config = "<?php\n// Private Stockwise database configuration. Do not publish this file.\nreturn " .
                var_export([
                    'host' => $host,
                    'database' => $database,
                    'username' => $username,
                    'password' => $password,
                ], true) . ";\n";

            if (file_put_contents($configFile, $config, LOCK_EX) === false) {
                throw new RuntimeException('Could not write config.php. Check folder permissions.');
            }
            @chmod($configFile, 0600);
            $success = true;
            unset($_SESSION['setup_csrf']);
        } catch (Throwable $e) {
            if (file_exists($configFile)) {
                @unlink($configFile);
            }
            $error = 'Connection or save failed. Check the MySQL details and try again.';
        }
    }
}
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Stockwise | Database Setup</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;display:grid;place-items:center;padding:24px;background:#f3f6fb;color:#17243a;font:15px/1.55 Inter,system-ui,Arial,sans-serif}.card{width:min(100%,520px);background:#fff;padding:30px;border:1px solid #e3e9f1;border-radius:18px;box-shadow:0 14px 45px #14243b12}.brand{font-weight:800;font-size:22px;color:#14243b}.brand span{color:#16845b}h1{font-size:25px;margin:22px 0 6px}.muted{color:#68778b}.field{display:grid;gap:6px;margin:16px 0}.field label{font-weight:650;font-size:13px}.field input{width:100%;padding:12px;border:1px solid #d5deea;border-radius:9px;font:inherit}.field input:focus{outline:2px solid #c9d7ff;border-color:#3159d8}button,.btn{display:block;width:100%;border:0;border-radius:9px;padding:13px;background:#2855d9;color:#fff;font-weight:700;font-size:15px;text-align:center;text-decoration:none;cursor:pointer}.note{padding:12px 14px;background:#f0f5ff;border-radius:10px;color:#334b72;font-size:13px;margin:18px 0}.error{padding:12px;background:#fff0f0;color:#a52c36;border-radius:9px}.success{padding:15px;background:#ecf9f1;color:#176b43;border-radius:10px}.success a{color:inherit;font-weight:700}.small{font-size:12px;margin-top:18px}
</style>
</head>
<body><main class="card">
<div class="brand">stock<span>wise</span></div>
<h1>Database configuration</h1>
<p class="muted">Connect Stockwise to your InfinityFree MySQL database.</p>
<?php if ($success): ?>
<div class="success"><strong>Database connection successful.</strong><p>Your private config.php file has been created.</p><p>Now import <strong>database.sql</strong> in phpMyAdmin, then open <a href="index.php">Stockwise</a>.</p></div>
<?php else: ?>
<div class="note"><strong>Before you start:</strong> Create a MySQL database in your InfinityFree Control Panel and import database.sql using phpMyAdmin. Use the MySQL hostname shown there — not ftpupload.net.</div>
<?php if ($error !== ''): ?><p class="error"><?=h($error)?></p><?php endif; ?>
<form method="post" autocomplete="off">
<input type="hidden" name="csrf" value="<?=h($_SESSION['setup_csrf'])?>">
<div class="field"><label for="host">MySQL hostname</label><input id="host" name="host" value="<?=h($host)?>" placeholder="sqlXXX.infinityfree.com" required></div>
<div class="field"><label for="database">Database name</label><input id="database" name="database" value="<?=h($database)?>" required></div>
<div class="field"><label for="username">Database username</label><input id="username" name="username" value="<?=h($username)?>" required></div>
<div class="field"><label for="password">Database password</label><input id="password" name="password" type="password" required></div>
<button type="submit">Test connection and save</button>
</form>
<p class="small muted">Credentials are sent to this server to create config.php. The setup page locks itself as soon as config.php exists. Never share your database password.</p>
<?php endif; ?>
</main></body></html>
