<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['user_id'])){header('Location: index.php');exit;}
$configFile=__DIR__.'/config.php';
if(!file_exists($configFile)){header('Location: setup.php');exit;}
$config=require $configFile;
$pdo=new PDO('mysql:host='.$config['host'].';dbname='.$config['database'].';charset=utf8mb4',$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec("CREATE TABLE IF NOT EXISTS products(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(180) NOT NULL,sku VARCHAR(80) NOT NULL UNIQUE,category VARCHAR(100) DEFAULT '',quantity INT NOT NULL DEFAULT 0,price DECIMAL(12,2) NOT NULL DEFAULT 0,reorder_level INT NOT NULL DEFAULT 5,supplier VARCHAR(180) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_products_name(name),INDEX idx_products_category(category)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");$roleRead=$pdo->prepare('SELECT role FROM users WHERE id=?');$roleRead->execute([(int)$_SESSION['user_id']]);$currentRole=$roleRead->fetchColumn();if(!in_array($currentRole,['admin','user'],true)){header('Location: customer.php');exit;}
$pdo->exec("CREATE TABLE IF NOT EXISTS stock_movements(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,product_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,change_qty INT NOT NULL,balance INT NOT NULL,notes VARCHAR(255) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_movement_product FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,CONSTRAINT fk_movement_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function money($v):string{return 'TZS '.number_format((float)$v,2);}
function checkToken():void{if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Invalid request token. Refresh the page.');}}

if($_SERVER['REQUEST_METHOD']==='POST'){checkToken();$action=$_POST['action']??'';$roleCheck=$pdo->prepare('SELECT role FROM users WHERE id=?');$roleCheck->execute([(int)$_SESSION['user_id']]);$pageRole=$roleCheck->fetchColumn();if(in_array($action,['save','delete','adjust'],true)&&$pageRole!=='admin'){http_response_code(403);exit('Admin pekee ndiye anayeruhusiwa kuongeza, kubadilisha au kufuta bidhaa.');}if($pageRole==='customer'){header('Location: customer.php');exit;}
 if($action==='save'){$id=(int)($_POST['id']??0);$d=[trim($_POST['name']??''),trim($_POST['sku']??''),trim($_POST['category']??''),max(0,(int)($_POST['quantity']??0)),max(0,(float)($_POST['price']??0)),max(0,(int)($_POST['reorder_level']??5)),trim($_POST['supplier']??'')];if($d[0]!==''&&$d[1]!==''){if($id){$old=$pdo->prepare('SELECT quantity FROM products WHERE id=?');$old->execute([$id]);$before=$old->fetchColumn();$pdo->prepare('UPDATE products SET name=?,sku=?,category=?,quantity=?,price=?,reorder_level=?,supplier=? WHERE id=?')->execute([...$d,$id]);$delta=$d[3]-(int)$before;if($before!==false&&$delta!==0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$delta,$d[3],'Quantity changed while editing product']);}else{$pdo->prepare('INSERT INTO products(name,sku,category,quantity,price,reorder_level,supplier) VALUES(?,?,?,?,?,?,?)')->execute($d);$id=(int)$pdo->lastInsertId();if($d[3]>0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$d[3],$d[3],'Opening stock']);}}}
 if($action==='delete')$pdo->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['id']]);
 if($action==='adjust'){$id=(int)$_POST['id'];$direction=(int)($_POST['delta']??0);$amount=max(1,(int)($_POST['amount']??1));$delta=$direction*$amount;$note=trim($_POST['notes']??'Stock adjustment');if($note==='')$note='Stock adjustment';$pdo->beginTransaction();try{$st=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE');$st->execute([$id]);$before=$st->fetchColumn();if($before!==false){$after=max(0,(int)$before+$delta);$actual=$after-(int)$before;$pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$after,$id]);if($actual!==0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$actual,$after,substr($note,0,255)]);}$pdo->commit();}catch(Throwable $ex){$pdo->rollBack();}}
 header('Location: products.php');exit;
}
$q=trim($_GET['q']??'');$st=$pdo->prepare('SELECT * FROM products WHERE name LIKE ? OR sku LIKE ? OR supplier LIKE ? ORDER BY name');$st->execute(["%$q%","%$q%","%$q%"]);$products=$st->fetchAll();
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" type="image/svg+xml" href="assets/stockwise-logo.svg"><title>Products & Inventory</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
.stockwise-logo{height:48px;width:auto;max-width:250px;display:block;background:#fff;border-radius:10px;padding:4px 9px;box-shadow:0 2px 10px rgba(0,0,0,.10)}.stockwise-login-logo{width:min(100%,340px);height:auto;display:block;margin:0 auto 8px}@media(max-width:480px){.stockwise-logo{height:42px;max-width:210px;padding:4px 7px}}

:root{--navy:#14263e;--blue:#4169e1;--muted:#778397;--bg:#f4f7fb}html,body{scrollbar-width:none;-ms-overflow-style:none}html::-webkit-scrollbar,body::-webkit-scrollbar{display:none;width:0;height:0}body{color:#1d2939;font-family:Inter,system-ui,sans-serif;font-size:14px}.navbar{background:linear-gradient(110deg,#10243b,#1b3658);box-shadow:0 5px 24px #10243b20}.brand-mark{width:34px;height:34px;border-radius:11px;background:#4dd5a4;color:#103c36;display:inline-grid;place-items:center;font-weight:900}.app-shell{display:flex;min-height:calc(100vh - 58px)}.side-navigation{width:238px;flex:0 0 238px;background:rgba(255,255,255,.94);border-right:1px solid #e8edf3;padding:26px 16px}.nav-caption{font-size:10px;font-weight:800;letter-spacing:1.2px;color:#98a2b3;padding:0 12px;margin:8px 0 12px}.side-navigation .nav-link{display:flex;gap:12px;color:#64748b;font-weight:650;font-size:13px;padding:11px 12px;border-radius:10px;margin-bottom:5px;text-decoration:none}.side-navigation .nav-link:hover,.side-navigation .nav-link.active{background:#edf2ff;color:#4169e1}.side-navigation .nav-link i{font-size:17px}.app-main{min-width:0;flex:1}.panel{background:rgba(255,255,255,.94);border:1px solid #e9edf3;border-radius:17px;box-shadow:0 7px 24px #23344d08}.eyebrow{color:var(--blue);font-size:11px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}.muted{color:var(--muted)}.form-control,.form-select{border-color:#e0e6ee;border-radius:10px;padding:10px 12px;font-size:13px}.btn{border-radius:10px;font-weight:650;font-size:13px;padding:9px 14px}.btn-primary{background:var(--blue);border-color:var(--blue)}.table{vertical-align:middle}.table thead th{background:#f8fafd;color:#8490a2;text-transform:uppercase;font-size:10px;letter-spacing:.8px;padding:14px;border-bottom:1px solid #edf0f5;white-space:nowrap}.table tbody td{padding:14px;border-color:#f0f2f6;font-size:12px}.badge-low{background:#fff1e8;color:#c45b24}.badge-ok{background:#e9f8f1;color:#16835b}.icon-btn{width:30px;height:30px;padding:0;display:inline-grid;place-items:center}.modal-content{border:0;border-radius:18px}.form-label{font-size:12px;font-weight:700;color:#586579}@media(max-width:767px){.app-shell{display:block}.side-navigation{width:100%;padding:9px 12px;border-right:0;border-bottom:1px solid #e8edf3;display:flex;gap:6px;overflow-x:auto;white-space:nowrap}.nav-caption{display:none}.side-navigation .nav-link{margin:0;padding:9px 12px;flex:0 0 auto}.app-main{padding:20px!important}}

/* Fixed workspace chrome; only the central workspace scrolls. */
body{background-image:url('https://images.ctfassets.net/zuzzsqg9enty/5m2O1WbdJlcKBTBILPG53/5a5e478e6d4366d6eb26e9757ca937b7/AdobeStock_481003062.jpeg')!important;background-position:center center!important;background-size:cover!important;background-repeat:no-repeat!important;background-attachment:fixed!important}
.navbar{position:fixed!important;top:0;left:0;right:0;height:58px;z-index:1040}
.app-shell{position:fixed!important;top:58px;left:0;right:0;bottom:0;height:auto!important;min-height:0!important;overflow:hidden!important}
.side-navigation{position:absolute!important;top:0;bottom:0;left:0;overflow-y:auto;overscroll-behavior:contain}
.app-main{height:100%;overflow-y:auto;overscroll-behavior:contain;background:transparent!important}
@media(max-width:767px){
 .app-shell{display:block!important}
 .side-navigation{left:0;right:0;top:0;bottom:auto;height:56px;min-height:0!important;overflow-x:auto;overflow-y:hidden}
 .app-main{height:calc(100% - 56px);margin-left:0!important;margin-top:56px;overflow-y:auto}
}

/* Keep the content column beside the fixed sidebar on desktop. */
@media(min-width:768px){
 .side-navigation{width:238px!important}
 .app-main{margin-left:238px!important;width:calc(100% - 238px)!important}
}
@media(max-width:767px){
 .app-main{margin-left:0!important;width:100%!important}
}

/* Responsive glass workspace: one layout system for desktop and phones. */
.app-shell{
 display:flex!important;flex-direction:row!important;align-items:stretch!important;
 position:fixed!important;top:58px!important;left:0!important;right:0!important;bottom:0!important;
 width:100%!important;height:auto!important;min-height:0!important;overflow:hidden!important;
}
.side-navigation{
 position:relative!important;inset:auto!important;flex:0 0 238px!important;width:238px!important;
 height:100%!important;min-height:0!important;overflow-y:auto!important;overflow-x:hidden!important;
 background:rgba(255,255,255,.13)!important;
 border-right:1px solid rgba(255,255,255,.28)!important;
 border-bottom:0!important;backdrop-filter:blur(24px) saturate(180%)!important;
 -webkit-backdrop-filter:blur(24px) saturate(180%)!important;
}
.app-main{
 position:relative!important;flex:1 1 auto!important;min-width:0!important;width:auto!important;
 height:100%!important;margin:0!important;padding:clamp(16px,3vw,40px)!important;
 overflow-y:auto!important;overflow-x:hidden!important;overscroll-behavior:contain!important;
 background:transparent!important;
}
.stat-card,.content-card,.panel,.login-card{
 background:rgba(255,255,255,.13)!important;
 border:1px solid rgba(255,255,255,.30)!important;
 box-shadow:0 8px 32px rgba(15,35,60,.12),inset 0 1px 0 rgba(255,255,255,.22)!important;
 backdrop-filter:blur(24px) saturate(180%)!important;
 -webkit-backdrop-filter:blur(24px) saturate(180%)!important;
}
.side-navigation .nav-link{background:rgba(255,255,255,.08)!important;color:#26384c!important}
.side-navigation .nav-link:hover,.side-navigation .nav-link.active{background:rgba(255,255,255,.30)!important;color:#153c70!important}
.side-navigation .side-note{background:rgba(255,255,255,.13)!important}
.table{--bs-table-bg:transparent!important;--bs-table-hover-bg:rgba(255,255,255,.12)!important}
.table thead th{background:rgba(255,255,255,.16)!important}
.table tbody td{background:rgba(255,255,255,.035)!important}
.form-control,.form-select{background:rgba(255,255,255,.22)!important;border-color:rgba(255,255,255,.38)!important;backdrop-filter:blur(12px)!important}
.modal-content{background:rgba(245,249,255,.88)!important;backdrop-filter:blur(24px)!important;-webkit-backdrop-filter:blur(24px)!important}
@media(max-width:767px){
 .app-shell{flex-direction:column!important}
 .side-navigation{
  order:0!important;flex:0 0 58px!important;width:100%!important;height:58px!important;
  min-height:58px!important;padding:7px 10px!important;display:flex!important;
  flex-direction:row!important;align-items:center!important;gap:6px!important;
  overflow-x:auto!important;overflow-y:hidden!important;white-space:nowrap!important;
  border-right:0!important;border-bottom:1px solid rgba(255,255,255,.28)!important;
 }
 .side-navigation .nav-caption,.side-navigation .side-note{display:none!important}
 .side-navigation .nav-link{flex:0 0 auto!important;margin:0!important;padding:9px 11px!important;font-size:12px!important}
 .app-main{
  order:1!important;flex:1 1 auto!important;width:100%!important;height:auto!important;
  min-height:0!important;margin:0!important;padding:16px!important;overflow-y:auto!important;
 }
 .stat-card{padding:13px!important}
 .content-card,.panel{border-radius:15px!important}
 .table-responsive{max-width:100%;overflow-x:auto!important;-webkit-overflow-scrolling:touch}
 .table{min-width:620px}
 .page-title{font-size:clamp(22px,6vw,28px)!important}
 .login-shell{min-height:calc(100vh - 58px)!important;padding:18px!important}
}


/* True transparent glass: keep the warehouse photo clearly visible behind panels. */
.side-navigation{
 background:rgba(255,255,255,.045)!important;
 border-color:rgba(255,255,255,.18)!important;
 backdrop-filter:blur(7px) saturate(125%)!important;
 -webkit-backdrop-filter:blur(7px) saturate(125%)!important;
}
.stat-card,.content-card,.panel,.login-card,
.app-main .card,.app-main .table-responsive{
 background:rgba(255,255,255,.045)!important;
 border:1px solid rgba(255,255,255,.20)!important;
 box-shadow:0 6px 22px rgba(0,0,0,.07),inset 0 1px 0 rgba(255,255,255,.12)!important;
 backdrop-filter:blur(7px) saturate(125%)!important;
 -webkit-backdrop-filter:blur(7px) saturate(125%)!important;
}
.side-navigation .nav-link{background:rgba(255,255,255,.025)!important}
.side-navigation .nav-link:hover,.side-navigation .nav-link.active{background:rgba(255,255,255,.13)!important}
.side-navigation .side-note{background:rgba(255,255,255,.04)!important}
.table{--bs-table-bg:transparent!important;--bs-table-hover-bg:rgba(255,255,255,.07)!important}
.table thead th{background:rgba(255,255,255,.07)!important}
.table tbody td{background:rgba(255,255,255,.015)!important}
.form-control,.form-select{
 background:rgba(255,255,255,.055)!important;
 border-color:rgba(255,255,255,.24)!important;
 backdrop-filter:blur(5px)!important;-webkit-backdrop-filter:blur(5px)!important;
}
.modal-content{background:rgba(255,255,255,.14)!important;backdrop-filter:blur(10px)!important;-webkit-backdrop-filter:blur(10px)!important}
.alert{backdrop-filter:blur(6px)!important;-webkit-backdrop-filter:blur(6px)!important}


/* Clean white background theme */
html,body{background:#ffffff!important;background-image:none!important;background-color:#ffffff!important}
body{color:#1d2939!important}
.app-shell,.app-main,.login-shell{background:#ffffff!important;background-image:none!important}
.side-navigation{background:#ffffff!important;border-color:#e8edf3!important}
.stat-card,.content-card,.panel,.login-card{background:#ffffff!important;border-color:#e9edf3!important}
.table,.table-responsive{--bs-table-bg:#ffffff;background:#ffffff!important}
.table thead th{background:#f8fafd!important}
.table tbody td{background:#ffffff!important}
.form-control,.form-select{background-color:#ffffff!important}
.modal-content{background:#ffffff!important}


/* Pure glass surfaces over the clean white page */
.app-shell,.app-main{background:transparent!important}
.side-navigation{background:rgba(255,255,255,.20)!important;border-right:1px solid rgba(120,140,165,.18)!important;backdrop-filter:blur(5px) saturate(115%);-webkit-backdrop-filter:blur(5px) saturate(115%)}
.stat-card,.content-card,.panel,.login-card,.card,.modal-content{
 background:rgba(255,255,255,.16)!important;
 border:1px solid rgba(255,255,255,.58)!important;
 box-shadow:0 8px 28px rgba(31,45,61,.07),inset 0 1px 0 rgba(255,255,255,.55)!important;
 backdrop-filter:blur(5px) saturate(120%)!important;
 -webkit-backdrop-filter:blur(5px) saturate(120%)!important;
}
.table,.table-responsive{--bs-table-bg:transparent!important;background:transparent!important}
.table thead th{background:rgba(255,255,255,.18)!important}
.table tbody td{background:rgba(255,255,255,.08)!important}
.form-control,.form-select{background:rgba(255,255,255,.22)!important;border-color:rgba(130,145,165,.24)!important;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
.side-navigation .nav-link,.side-navigation .side-note{background:rgba(255,255,255,.16)!important;border:1px solid rgba(255,255,255,.35)!important;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}
.btn-light,.btn-outline-secondary{background:rgba(255,255,255,.20)!important;backdrop-filter:blur(4px);-webkit-backdrop-filter:blur(4px)}


/* Clear current-page indicator in the navigation */
.navbar .navbar-nav .nav-link.active,
.navbar .nav-link.active,
.navbar a.nav-link[aria-current="page"]{position:relative;background:rgba(255,255,255,.16)!important;box-shadow:inset 0 -3px 0 #75b7ff,0 3px 12px rgba(0,0,0,.12);border-radius:8px;color:#fff!important;font-weight:700;text-shadow:0 1px 2px rgba(0,0,0,.18)}
.navbar .navbar-nav .nav-link:not(.active),.navbar a.nav-link:not(.active){transition:background .18s ease,box-shadow .18s ease}
.navbar .navbar-nav .nav-link:not(.active):hover,.navbar a.nav-link:not(.active):hover{background:rgba(255,255,255,.09);border-radius:8px}

/* Strong, consistent current-page highlight for the left workspace menu */
.side-navigation .nav-link{position:relative;transition:background .18s ease,color .18s ease,box-shadow .18s ease,transform .18s ease}
.side-navigation .nav-link.active,
.side-navigation .nav-link[aria-current="page"]{
 background:linear-gradient(105deg,#e4ecff 0%,#f2f6ff 100%)!important;
 color:#244fc4!important;
 font-weight:800!important;
 box-shadow:0 5px 15px rgba(49,86,180,.16),inset 0 0 0 1px rgba(65,105,225,.13);
}
.side-navigation .nav-link.active::before,
.side-navigation .nav-link[aria-current="page"]::before{
 content:"";position:absolute;left:0;top:7px;bottom:7px;width:4px;border-radius:0 5px 5px 0;background:#4169e1;
}
.side-navigation .nav-link.active i,
.side-navigation .nav-link[aria-current="page"] i{
 color:#315bd0;background:#fff;border-radius:8px;width:29px;height:29px;display:inline-grid;place-items:center;
 box-shadow:0 2px 7px rgba(49,86,180,.13);
}
.side-navigation .nav-link:not(.active):hover{background:#f4f7fc;color:#315bd0;transform:translateX(2px)}
@media(max-width:767px){
 .side-navigation .nav-link.active,.side-navigation .nav-link[aria-current="page"]{box-shadow:0 3px 10px rgba(49,86,180,.15),inset 0 0 0 1px rgba(65,105,225,.13)}
 .side-navigation .nav-link.active::before,.side-navigation .nav-link[aria-current="page"]::before{left:7px;right:7px;top:auto;bottom:0;width:auto;height:3px}
}
</style><style id="stockwise-page-background">body{background-color:#edf3ff!important;background-image:radial-gradient(ellipse at 10% 12%,rgba(65,105,225,.20),transparent 34%),radial-gradient(ellipse at 90% 85%,rgba(87,166,207,.15),transparent 34%),linear-gradient(135deg,#f8faff,#e8efff 60%,#edf7fc)!important;background-attachment:fixed!important}
</style></head><body><?php $navAvatar=''; try { $ac=$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch(); if($ac){$aq=$pdo->prepare('SELECT avatar_path FROM users WHERE id=? LIMIT 1');$aq->execute([(int)$_SESSION['user_id']]);$candidate=(string)($aq->fetchColumn()?:'');if($candidate!==''&&is_file(__DIR__.'/'.$candidate))$navAvatar=$candidate;} } catch(Throwable $ignored) {} ?><nav class="navbar navbar-dark"><div class="container-fluid px-3 px-lg-4"><a class="navbar-brand" href="index.php" aria-label="Home"><img src="assets/stockwise-logo.svg" alt="StockWise" class="stockwise-logo"></a><div class="d-flex align-items-center gap-3"><a class="text-white-50 small text-decoration-none d-flex align-items-center gap-2" href="profile.php" title="Open profile"><?php if($navAvatar):?><img src="<?=htmlspecialchars($navAvatar,ENT_QUOTES,'UTF-8')?>?v=<?=filemtime(__DIR__.'/'.$navAvatar)?>" alt="Profile picture" style="width:36px;height:36px;object-fit:cover;border-radius:50%;border:2px solid rgba(255,255,255,.85);box-shadow:0 2px 8px rgba(0,0,0,.18)"><?php else:?><i class="bi bi-person-circle fs-5"></i><?php endif;?><?=e(mb_strtoupper((string)$_SESSION["username"],"UTF-8"))?><span title="Online" aria-label="Online" style="display:inline-block;width:9px;height:9px;min-width:9px;border-radius:50%;background:#22c55e;border:1px solid #bbf7d0;box-shadow:0 0 0 3px rgba(34,197,94,.16)"></span><i class="bi bi-pencil-square small"></i></a><form method="post" action="index.php"><button class="btn btn-sm btn-outline-light" name="logout" value="1">Sign out</button></form></div></div></nav><div class="app-shell"><aside class="side-navigation"><div class="nav-caption">WORKSPACE</div><a class="nav-link" href="index.php"><i class="bi bi-grid-1x2"></i>Dashboard</a><a class="nav-link active" href="products.php"><i class="bi bi-box-seam"></i>Products &amp; inventory</a><a class="nav-link" href="sales.php"><i class="bi bi-cart-check"></i>Record sale</a><a class="nav-link" href="stock-in.php"><i class="bi bi-box-arrow-in-down"></i>Receive stock</a><a class="nav-link" href="activity.php"><i class="bi bi-clock-history"></i>Stock activity</a><a class="nav-link" href="calendar.php"><i class="bi bi-calendar3"></i>Kalenda</a><a class="nav-link" href="meetings.php"><i class="bi bi-camera-video"></i>Meetings &amp; notices</a><a class="nav-link" href="profile.php"><i class="bi bi-person-circle"></i>Profile / picha</a><a class="nav-link" href="settings.php"><i class="bi bi-gear"></i>Settings</a></aside><main class="app-main p-4 p-lg-5"><div class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><div class="eyebrow mb-2">Catalogue management</div><h1 class="h2 fw-bold mb-1">Products &amp; inventory</h1><p class="muted mb-0">Create products, update stock and manage suppliers.</p></div><button class="btn btn-primary" onclick="openAdd()"><i class="bi bi-plus-lg me-1"></i>Add product</button></div><section class="panel p-3 p-lg-4"><form class="row g-2 mb-3"><div class="col-md-8"><input class="form-control" name="q" value="<?=e($q)?>" placeholder="Search name, SKU or supplier"></div><div class="col-md-2"><button class="btn btn-light border w-100">Search</button></div><div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="products.php">Clear</a></div></form><div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Quantity</th><th>Price</th><th>Supplier</th><th class="text-end">Actions</th></tr></thead><tbody><?php foreach($products as $p):?><tr><td class="fw-bold"><?=e($p['name'])?></td><td><?=e($p['sku'])?></td><td><?=e($p['category']?:'—')?></td><td><span class="badge rounded-pill <?=$p['quantity']<=$p['reorder_level']?'badge-low':'badge-ok'?>"><?= (int)$p['quantity']?><?=$p['quantity']<=$p['reorder_level']?' · Low':''?></span></td><td><?=e(money($p['price']))?></td><td><?=e($p['supplier']?:'—')?></td><td><div class="d-flex justify-content-end gap-1"><form method="post" class="d-flex flex-wrap justify-content-end align-items-center gap-1"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="adjust"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><input class="form-control form-control-sm text-center" style="width:64px;padding:5px" type="number" name="amount" min="1" value="1" aria-label="Quantity to adjust" title="Quantity to adjust"><input class="form-control form-control-sm" style="width:112px;padding:5px" name="notes" placeholder="Reason" aria-label="Reason for stock change"><button class="btn btn-sm btn-outline-danger" name="delta" value="-1" title="Remove stock"><i class="bi bi-dash-lg me-1"></i>Remove</button><button class="btn btn-sm btn-outline-success" name="delta" value="1" title="Add stock"><i class="bi bi-plus-lg me-1"></i>Add</button></form><button class="btn btn-light icon-btn" onclick='editProduct(<?=json_encode($p,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)'><i class="bi bi-pencil"></i></button><form method="post" onsubmit="return confirm('Delete this product?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button class="btn btn-light icon-btn text-danger"><i class="bi bi-trash3"></i></button></form></div></td></tr><?php endforeach;?><?php if(!$products):?><tr><td colspan="7" class="text-center py-5 muted">No products found. Add your first product.</td></tr><?php endif;?></tbody></table></div><div class="small muted">Showing <?=count($products)?> product(s)</div></section></main></div>
<div class="modal fade" id="productModal" tabindex="-1"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post"><div class="modal-header"><h2 class="modal-title fs-5 fw-bold" id="modalTitle">Add product</h2><button type="button" class="btn-close" data-bs-dismiss="modal"></button></div><div class="modal-body"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="pid"><div class="row g-3"><?php foreach(['name'=>'Product name','sku'=>'SKU','category'=>'Category','quantity'=>'Quantity','price'=>'Unit price (TZS)','reorder_level'=>'Reorder level','supplier'=>'Supplier'] as $key=>$label):?><div class="col-md-6"><label class="form-label"><?=e($label)?></label><input class="form-control" name="<?=$key?>" id="p<?=$key?>" <?=$key==='name'||$key==='sku'?'required':''?> <?=$key==='quantity'||$key==='price'||$key==='reorder_level'?'type="number" min="0"':''?>></div><?php endforeach;?></div></div><div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save product</button></div></form></div></div></div><script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script>const modal=new bootstrap.Modal(document.getElementById('productModal'));function openAdd(){document.querySelector('#productModal form').reset();document.getElementById('pid').value='';document.getElementById('modalTitle').textContent='Add product';modal.show()}function editProduct(p){for(const k of ['id','name','sku','category','quantity','price','reorder_level','supplier'])document.getElementById('p'+k).value=p[k]??'';document.getElementById('modalTitle').textContent='Edit product';modal.show()}</script><script src="language.js"></script></body></html>