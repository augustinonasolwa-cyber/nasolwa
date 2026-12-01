<?php
declare(strict_types=1);
session_start();

/*
 * Stockwise Inventory Management
 * InfinityFree: copy config.example.php to config.php and enter your MySQL details.
 */
$configFile = __DIR__ . '/config.php';
if (!file_exists($configFile)) {
    http_response_code(503);
    echo '<h1>Stockwise setup required</h1><p><a href="setup.php">Open the database configuration page</a> to connect your InfinityFree MySQL database. Stockwise creates its database tables automatically.</p>';
    exit;
}
$config = require $configFile;
try {
    $pdo = new PDO(
        'mysql:host=' . $config['host'] . ';dbname=' . $config['database'] . ';charset=utf8mb4',
        $config['username'],
        $config['password'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (Throwable $e) {
    http_response_code(500);
    exit('Database connection failed. Check config.php and database.sql setup.');
}

/* Automatically provision required tables on first visit. */
$schema = [
    "CREATE TABLE IF NOT EXISTS users (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        username VARCHAR(80) NOT NULL UNIQUE,
        password_hash VARCHAR(255) NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS products (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(180) NOT NULL,
        sku VARCHAR(80) NOT NULL UNIQUE,
        category VARCHAR(100) DEFAULT '',
        quantity INT NOT NULL DEFAULT 0,
        price DECIMAL(12,2) NOT NULL DEFAULT 0,
        reorder_level INT NOT NULL DEFAULT 5,
        supplier VARCHAR(180) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        INDEX idx_products_name (name),
        INDEX idx_products_category (category)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
    "CREATE TABLE IF NOT EXISTS stock_movements (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        product_id INT UNSIGNED NOT NULL,
        user_id INT UNSIGNED NOT NULL,
        change_qty INT NOT NULL,
        balance INT NOT NULL,
        notes VARCHAR(255) DEFAULT '',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        CONSTRAINT fk_movement_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
        CONSTRAINT fk_movement_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];
try {
    foreach ($schema as $statement) $pdo->exec($statement);
} catch (Throwable $e) {
    http_response_code(500);
    exit('Database connected, but Stockwise could not create its tables. Check MySQL user permissions.');
}
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money($v): string { return 'TZS ' . number_format((float)$v, 2); }
function go(): never { header('Location: index.php'); exit; }

if (isset($_POST['login'])) {
    $stmt = $pdo->prepare('SELECT id, username, password_hash FROM users WHERE username = ? LIMIT 1');
    $stmt->execute([trim($_POST['username'] ?? '')]);
    $user = $stmt->fetch();
    if ($user && password_verify($_POST['password'] ?? '', $user['password_hash'])) {
        session_regenerate_id(true); $_SESSION['user_id'] = $user['id']; $_SESSION['username'] = $user['username']; go();
    }
    $loginError = 'Username or password is incorrect.';
}
if (isset($_POST['logout'])) { session_destroy(); go(); }
if (!empty($_SESSION['user_id']) && $_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['login']) && !isset($_POST['logout'])) {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) { http_response_code(403); exit('Invalid request token.'); }
    $action = $_POST['action'] ?? '';
    if ($action === 'save') {
        $id = (int)($_POST['id'] ?? 0);
        $data = [trim($_POST['name'] ?? ''), trim($_POST['sku'] ?? ''), trim($_POST['category'] ?? ''), max(0,(int)($_POST['quantity'] ?? 0)), max(0,(float)($_POST['price'] ?? 0)), max(0,(int)($_POST['reorder_level'] ?? 5)), trim($_POST['supplier'] ?? '')];
        if ($data[0] !== '' && $data[1] !== '') {
            if ($id) { $data[] = $id; $stmt=$pdo->prepare('UPDATE products SET name=?,sku=?,category=?,quantity=?,price=?,reorder_level=?,supplier=? WHERE id=?'); }
            else { $stmt=$pdo->prepare('INSERT INTO products (name,sku,category,quantity,price,reorder_level,supplier) VALUES (?,?,?,?,?,?,?)'); }
            $stmt->execute($data);
        }
        go();
    }
    if ($action === 'delete') { $pdo->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['id']]); go(); }
    if ($action === 'adjust') {
        $id=(int)$_POST['id']; $delta=(int)$_POST['delta'];
        $pdo->prepare('UPDATE products SET quantity=GREATEST(0,quantity+?) WHERE id=?')->execute([$delta,$id]);
        $p=$pdo->prepare('SELECT quantity FROM products WHERE id=?'); $p->execute([$id]); $qty=(int)$p->fetchColumn();
        $pdo->prepare('INSERT INTO stock_movements (product_id,user_id,change_qty,balance,notes) VALUES (?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$delta,$qty,'Manual stock adjustment']);
        go();
    }
}
$loggedIn = !empty($_SESSION['user_id']);
if ($loggedIn) {
    $q=trim($_GET['q'] ?? ''); $category=trim($_GET['category'] ?? '');
    $sql='SELECT * FROM products WHERE (name LIKE ? OR sku LIKE ? OR supplier LIKE ?)';
    $params=["%$q%","%$q%","%$q%"];
    if ($category !== '') { $sql.=' AND category=?'; $params[]=$category; }
    $sql.=' ORDER BY name';
    $stmt=$pdo->prepare($sql); $stmt->execute($params); $products=$stmt->fetchAll();
    $stats=$pdo->query('SELECT COUNT(*) products, COALESCE(SUM(quantity),0) units, COALESCE(SUM(quantity*price),0) value, COALESCE(SUM(quantity<=reorder_level),0) low FROM products')->fetch();
    $categories=$pdo->query("SELECT DISTINCT category FROM products WHERE category<>'' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Stockwise | Inventory Management</title>
<style>
:root{--ink:#17212b;--muted:#718096;--line:#e6ebf0;--bg:#f5f7fa;--blue:#2855d9;--green:#16845b;--red:#c43b45}*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 Inter,system-ui,Arial,sans-serif}.top{background:#14243b;color:#fff;padding:17px 4%;display:flex;justify-content:space-between;align-items:center}.brand{font-size:21px;font-weight:800;letter-spacing:-.5px}.brand span{color:#70d6b1}.wrap{max-width:1240px;margin:28px auto;padding:0 20px}.sub{color:var(--muted);margin:4px 0 22px}.stats{display:grid;grid-template-columns:repeat(4,1fr);gap:15px}.card,.panel{background:#fff;border:1px solid var(--line);border-radius:13px;padding:19px;box-shadow:0 3px 12px #14243b08}.metric{font-size:25px;font-weight:800;margin-top:5px}.muted{color:var(--muted);font-size:13px}.toolbar{display:flex;gap:10px;flex-wrap:wrap;margin:20px 0}.input,select{border:1px solid #d9e0e8;border-radius:8px;padding:10px 12px;font:inherit;background:#fff;min-width:0}.toolbar .input{flex:1;min-width:190px}button,.btn{border:0;border-radius:8px;background:var(--blue);color:#fff;padding:10px 15px;font:600 14px inherit;cursor:pointer;text-decoration:none;display:inline-block}.secondary{background:#edf1f8;color:#27364a}.danger{background:#fff0f0;color:var(--red)}.tablewrap{overflow:auto}table{width:100%;border-collapse:collapse;min-width:760px}th,td{text-align:left;padding:13px 11px;border-bottom:1px solid var(--line)}th{font-size:12px;text-transform:uppercase;color:var(--muted);letter-spacing:.05em}.pill{padding:4px 9px;border-radius:20px;background:#e9f7f0;color:var(--green);font-size:12px}.pill.low{background:#fff0e9;color:#bd5b20}.actions{display:flex;gap:6px;align-items:center}.actions button{padding:6px 9px}.modal{display:none;position:fixed;inset:0;background:#101b2c88;align-items:center;justify-content:center;padding:15px}.modal.open{display:flex}.dialog{background:#fff;border-radius:14px;padding:23px;width:min(520px,100%);max-height:90vh;overflow:auto}.formgrid{display:grid;grid-template-columns:1fr 1fr;gap:12px}.field{display:flex;flex-direction:column;gap:5px}.field.full{grid-column:1/-1}.field label{font-size:13px;color:var(--muted)}.dialog h2{margin-top:0}.end{display:flex;justify-content:flex-end;gap:8px;margin-top:18px}.login{max-width:420px;margin:8vh auto}.login .field{margin:14px 0}.login input{width:100%}.alert{color:var(--red);background:#fff0f0;padding:10px;border-radius:8px}@media(max-width:760px){.stats{grid-template-columns:repeat(2,1fr)}.wrap{margin:20px auto;padding:0 13px}.top{padding:15px}.formgrid{grid-template-columns:1fr}.field.full{grid-column:auto}}
</style></head><body>
<header class="top"><div class="brand">stock<span>wise</span></div><?php if($loggedIn): ?><form method="post"><button class="secondary" name="logout" value="1">Sign out</button></form><?php endif; ?></header>
<?php if(!$loggedIn): ?><main class="login panel"><h1>Welcome back</h1><p class="sub">Sign in to manage your business inventory.</p><?php if(!empty($loginError)): ?><p class="alert"><?=e($loginError)?></p><?php endif; ?><form method="post"><div class="field"><label>Username</label><input class="input" name="username" required autocomplete="username"></div><div class="field"><label>Password</label><input class="input" type="password" name="password" required autocomplete="current-password"></div><button name="login" value="1" style="width:100%">Sign in</button></form><p class="muted">First time here? <a href="create-admin.php">Create the administrator account</a>.</p></main>
<?php else: ?><main class="wrap"><h1>Inventory overview</h1><p class="sub">Monitor products, stock levels and inventory value.</p>
<section class="stats"><div class="card"><div class="muted">Products</div><div class="metric"><?= (int)$stats['products']?></div></div><div class="card"><div class="muted">Units in stock</div><div class="metric"><?= (int)$stats['units']?></div></div><div class="card"><div class="muted">Inventory value</div><div class="metric" style="font-size:21px"><?=e(money($stats['value']))?></div></div><div class="card"><div class="muted">Low stock alerts</div><div class="metric" style="color:var(--red)"><?= (int)$stats['low']?></div></div></section>
<div class="toolbar"><form style="display:flex;gap:8px;flex:1;flex-wrap:wrap"><input class="input" name="q" placeholder="Search name, SKU or supplier..." value="<?=e($q)?>"><select name="category"><option value="">All categories</option><?php foreach($categories as $c): ?><option <?= $category===$c?'selected':''?>><?=e($c)?></option><?php endforeach;?></select><button>Search</button></form><button onclick="openModal()">+ Add product</button><button class="secondary" onclick="exportCSV()">Export CSV</button></div>
<section class="panel"><div class="tablewrap"><table id="products"><thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Quantity</th><th>Unit price</th><th>Stock value</th><th>Supplier</th><th>Actions</th></tr></thead><tbody>
<?php foreach($products as $p): ?><tr><td><strong><?=e($p['name'])?></strong></td><td><?=e($p['sku'])?></td><td><?=e($p['category'])?></td><td><span class="pill <?=$p['quantity']<=$p['reorder_level']?'low':''?>"><?= (int)$p['quantity']?> <?= $p['quantity']<=$p['reorder_level']?'· Low':''?></span></td><td><?=e(money($p['price']))?></td><td><?=e(money($p['quantity']*$p['price']))?></td><td><?=e($p['supplier'])?></td><td><div class="actions"><button class="secondary" onclick='editProduct(<?=json_encode($p,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'>Edit</button><form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button class="danger">Delete</button></form></div></td></tr><?php endforeach; ?>
<?php if(!$products): ?><tr><td colspan="8" class="muted">No products found. Add your first product.</td></tr><?php endif;?></tbody></table></div></section></main>
<div class="modal" id="modal"><div class="dialog"><h2 id="modalTitle">Add product</h2><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="pid"><div class="formgrid">
<div class="field full"><label>Product name *</label><input class="input" name="name" id="name" required></div><div class="field"><label>SKU *</label><input class="input" name="sku" id="sku" required></div><div class="field"><label>Category</label><input class="input" name="category" id="categoryInput"></div><div class="field"><label>Quantity</label><input class="input" type="number" min="0" name="quantity" id="quantity" value="0"></div><div class="field"><label>Unit price (TZS)</label><input class="input" type="number" min="0" step=".01" name="price" id="price" value="0"></div><div class="field"><label>Reorder level</label><input class="input" type="number" min="0" name="reorder_level" id="reorder" value="5"></div><div class="field"><label>Supplier</label><input class="input" name="supplier" id="supplier"></div></div><div class="end"><button type="button" class="secondary" onclick="closeModal()">Cancel</button><button>Save product</button></div></form></div></div>
<script>
const modal=document.getElementById('modal');function openModal(){document.getElementById('modalTitle').textContent='Add product';document.querySelector('#modal form').reset();document.getElementById('pid').value='';modal.classList.add('open')}function closeModal(){modal.classList.remove('open')}function editProduct(p){openModal();document.getElementById('modalTitle').textContent='Edit product';for(const [k,id] of Object.entries({id:'pid',name:'name',sku:'sku',category:'categoryInput',quantity:'quantity',price:'price',reorder_level:'reorder',supplier:'supplier'}))document.getElementById(id).value=p[k]??''}modal.addEventListener('click',e=>{if(e.target===modal)closeModal()});function exportCSV(){let rows=[...document.querySelectorAll('#products tr')].map(r=>[...r.querySelectorAll('th,td')].slice(0,7).map(c=>'"'+c.innerText.replaceAll('"','""')+'"').join(','));let a=document.createElement('a');a.href=URL.createObjectURL(new Blob([rows.join('\n')],{type:'text/csv'}));a.download='stockwise-inventory.csv';a.click();URL.revokeObjectURL(a.href)}
</script><?php endif; ?></body></html>