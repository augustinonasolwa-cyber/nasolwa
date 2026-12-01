<?php
declare(strict_types=1);
session_start();
$configFile=__DIR__.'/config.php';
if(!file_exists($configFile)){http_response_code(503);exit('<main style="font:16px Arial;padding:40px"><h1>Stockwise setup required</h1><p><a href="setup.php">Configure database</a>. Tables are created automatically.</p></main>');}
$config=require $configFile;
try{$pdo=new PDO('mysql:host='.$config['host'].';dbname='.$config['database'].';charset=utf8mb4',$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}
catch(Throwable $e){http_response_code(500);exit('Database connection failed. Check your database configuration.');}
$schema=[
"CREATE TABLE IF NOT EXISTS users(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,username VARCHAR(80) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS products(id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,name VARCHAR(180) NOT NULL,sku VARCHAR(80) NOT NULL UNIQUE,category VARCHAR(100) DEFAULT '',quantity INT NOT NULL DEFAULT 0,price DECIMAL(12,2) NOT NULL DEFAULT 0,reorder_level INT NOT NULL DEFAULT 5,supplier VARCHAR(180) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_products_name(name),INDEX idx_products_category(category)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",
"CREATE TABLE IF NOT EXISTS stock_movements(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,product_id INT UNSIGNED NOT NULL,user_id INT UNSIGNED NOT NULL,change_qty INT NOT NULL,balance INT NOT NULL,notes VARCHAR(255) DEFAULT '',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,CONSTRAINT fk_movement_product FOREIGN KEY(product_id) REFERENCES products(id) ON DELETE CASCADE,CONSTRAINT fk_movement_user FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
];
try{foreach($schema as $sql)$pdo->exec($sql);
try{$pdo->exec("ALTER TABLE users ADD COLUMN role ENUM('admin','user','customer') NOT NULL DEFAULT 'user'");}catch(Throwable $ignored){} try{$pdo->exec("ALTER TABLE users MODIFY role ENUM('admin','user','customer') NOT NULL DEFAULT 'user'");}catch(Throwable $ignored){}
$pdo->exec("UPDATE users SET role='admin' WHERE id=(SELECT first_id FROM (SELECT MIN(id) first_id FROM users) first_user) AND NOT EXISTS (SELECT 1 FROM users WHERE role='admin')");
$pdo->exec("CREATE TABLE IF NOT EXISTS notifications(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,admin_id INT UNSIGNED NOT NULL,actor_id INT UNSIGNED NULL,event_type VARCHAR(50) NOT NULL,message VARCHAR(255) NOT NULL,is_read TINYINT(1) NOT NULL DEFAULT 0,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_notifications_admin_read(admin_id,is_read,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
$pdo->exec("CREATE TABLE IF NOT EXISTS online_orders(id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,order_number VARCHAR(32) NOT NULL UNIQUE,customer_name VARCHAR(160) NOT NULL,customer_phone VARCHAR(50) NOT NULL,customer_email VARCHAR(160) DEFAULT '',delivery_address VARCHAR(255) NOT NULL,notes VARCHAR(500) DEFAULT '',items_json LONGTEXT NOT NULL,total DECIMAL(12,2) NOT NULL,status ENUM('pending','confirmed','rejected','completed') NOT NULL DEFAULT 'pending',created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_orders_status(status,created_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");try{$pdo->exec('ALTER TABLE online_orders ADD customer_id INT UNSIGNED NULL');}catch(Throwable $ignored){}
try{$pdo->exec("CREATE TRIGGER stockwise_stock_notice AFTER INSERT ON stock_movements FOR EACH ROW INSERT INTO notifications(admin_id,actor_id,event_type,message) SELECT id,NEW.user_id,'stock_change',CONCAT('Stock imebadilika: ',(SELECT name FROM products WHERE id=NEW.product_id),' (',IF(NEW.change_qty>0,'+',''),NEW.change_qty,'). ',COALESCE(NEW.notes,'')) FROM users WHERE role='admin'");}catch(Throwable $ignored){}
try{$pdo->exec("CREATE TRIGGER stockwise_product_add AFTER INSERT ON products FOR EACH ROW INSERT INTO notifications(admin_id,actor_id,event_type,message) SELECT id,NULLIF(@stockwise_actor_id,0),'product_added',CONCAT('Bidhaa mpya imeongezwa: ',NEW.name) FROM users WHERE role='admin'");}catch(Throwable $ignored){}
try{$pdo->exec("CREATE TRIGGER stockwise_product_edit AFTER UPDATE ON products FOR EACH ROW INSERT INTO notifications(admin_id,actor_id,event_type,message) SELECT id,NULLIF(@stockwise_actor_id,0),'product_updated',CONCAT('Bidhaa imebadilishwa: ',NEW.name) FROM users WHERE role='admin'");}catch(Throwable $ignored){}
try{$pdo->exec("CREATE TRIGGER stockwise_product_delete AFTER DELETE ON products FOR EACH ROW INSERT INTO notifications(admin_id,actor_id,event_type,message) SELECT id,NULLIF(@stockwise_actor_id,0),'product_deleted',CONCAT('Bidhaa imefutwa: ',OLD.name) FROM users WHERE role='admin'");}catch(Throwable $ignored){}

}catch(Throwable $e){http_response_code(500);exit('Database connected, but table setup failed. Check MySQL permissions.');}
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function money($v):string{return 'TZS '.number_format((float)$v,2);}
function redirectHome():never{$r=$_SESSION['role']??'user';header('Location: '.($r==='admin'?'admin.php':($r==='customer'?'customer.php':'staff.php')));exit;}
$loginError='';
if($_SERVER['REQUEST_METHOD']==='POST' && isset($_POST['login'])){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){$loginError='Session expired. Refresh and try again.';}
 else{$st=$pdo->prepare('SELECT id,username,password_hash,role FROM users WHERE username=? LIMIT 1');$st->execute([trim($_POST['username']??'')]);$u=$st->fetch();
 if($u&&password_verify($_POST['password']??'',$u['password_hash'])){session_regenerate_id(true);$_SESSION['user_id']=$u['id'];$_SESSION['username']=$u['username'];$_SESSION['role']=$u['role']??'user';redirectHome();}
 $loginError='Username or password is incorrect.';}
}
if(isset($_POST['logout'])){session_destroy();redirectHome();}
$loggedIn=!empty($_SESSION['user_id']);if($loggedIn){$roleCheck=$pdo->prepare('SELECT role FROM users WHERE id=?');$roleCheck->execute([(int)$_SESSION['user_id']]);$_SESSION['role']=$roleCheck->fetchColumn()?:'user';if($_SESSION['role']==='customer'){header('Location: customer.php');exit;}if($_SESSION['role']==='admin'){header('Location: admin.php');exit;}if($_SESSION['role']==='user'){header('Location: staff.php');exit;}$pdo->exec('SET @stockwise_actor_id = '.(int)$_SESSION['user_id']);}
$dashboardAvatar='';
$navUnreadCount=0;
if($loggedIn){
 if(($_SESSION['role']??'user')==='admin'){try{$noticeCount=$pdo->prepare('SELECT COUNT(*) FROM notifications WHERE admin_id=? AND is_read=0');$noticeCount->execute([(int)$_SESSION['user_id']]);$navUnreadCount=(int)$noticeCount->fetchColumn();}catch(Throwable $e){$navUnreadCount=0;}}
 try{
  $avatarColumn=$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch();
  if($avatarColumn){
   $avatarQuery=$pdo->prepare('SELECT avatar_path FROM users WHERE id=? LIMIT 1');
   $avatarQuery->execute([(int)$_SESSION['user_id']]);
   $avatarPath=(string)($avatarQuery->fetchColumn()?:'');
   if($avatarPath!==''&&is_file(__DIR__.'/'.$avatarPath))$dashboardAvatar=$avatarPath;
  }
 }catch(Throwable $e){$dashboardAvatar='';}
}
if($loggedIn&&$_SERVER['REQUEST_METHOD']==='POST'&&!isset($_POST['logout'])){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Invalid request token. Refresh the page.');}
 $action=$_POST['action']??'';if(in_array($action,['save','delete','adjust'],true)){http_response_code(403);exit('Tumia kurasa za Staff kwa shughuli za stock na mauzo. Usimamizi wa bidhaa ni wa Admin.');}
 if($action==='save'){
  $id=(int)($_POST['id']??0);$data=[trim($_POST['name']??''),trim($_POST['sku']??''),trim($_POST['category']??''),max(0,(int)($_POST['quantity']??0)),max(0,(float)($_POST['price']??0)),max(0,(int)($_POST['reorder_level']??5)),trim($_POST['supplier']??'')];
  if($data[0]!==''&&$data[1]!==''){
   if($id){$old=$pdo->prepare('SELECT quantity FROM products WHERE id=?');$old->execute([$id]);$before=$old->fetchColumn();$st=$pdo->prepare('UPDATE products SET name=?,sku=?,category=?,quantity=?,price=?,reorder_level=?,supplier=? WHERE id=?');$st->execute([...$data,$id]);$delta=$data[3]-(int)$before;if($before!==false&&$delta!==0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$delta,$data[3],'Quantity changed while editing product']);}
   else{$st=$pdo->prepare('INSERT INTO products(name,sku,category,quantity,price,reorder_level,supplier) VALUES(?,?,?,?,?,?,?)');$st->execute($data);$id=(int)$pdo->lastInsertId();if($data[3]>0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$data[3],$data[3],'Opening stock']);}
  }redirectHome();
 }
 if($action==='delete'){$pdo->prepare('DELETE FROM products WHERE id=?')->execute([(int)$_POST['id']]);redirectHome();}
 if($action==='adjust'){$id=(int)$_POST['id'];$delta=(int)$_POST['delta'];$pdo->beginTransaction();try{$st=$pdo->prepare('SELECT quantity FROM products WHERE id=? FOR UPDATE');$st->execute([$id]);$current=$st->fetchColumn();if($current===false)throw new RuntimeException();$new=max(0,(int)$current+$delta);$actual=$new-(int)$current;$pdo->prepare('UPDATE products SET quantity=? WHERE id=?')->execute([$new,$id]);if($actual!==0)$pdo->prepare('INSERT INTO stock_movements(product_id,user_id,change_qty,balance,notes) VALUES(?,?,?,?,?)')->execute([$id,$_SESSION['user_id'],$actual,$new,'Stock adjustment']);$pdo->commit();}catch(Throwable $e){$pdo->rollBack();}redirectHome();}
}
if($loggedIn){
 $q=trim($_GET['q']??'');$category=trim($_GET['category']??'');
 $sql='SELECT * FROM products WHERE (name LIKE ? OR sku LIKE ? OR supplier LIKE ?)';$params=["%$q%","%$q%","%$q%"];
 if($category!==''){$sql.=' AND category=?';$params[]=$category;}$sql.=' ORDER BY name';
 $st=$pdo->prepare($sql);$st->execute($params);$products=$st->fetchAll();
 $stats=$pdo->query('SELECT COUNT(*) products,COALESCE(SUM(quantity),0) units,COALESCE(SUM(quantity*price),0) value,COALESCE(SUM(quantity<=reorder_level),0) low FROM products')->fetch();
 $categories=$pdo->query("SELECT DISTINCT category FROM products WHERE category<>'' ORDER BY category")->fetchAll(PDO::FETCH_COLUMN);
 $recent=$pdo->query('SELECT sm.*,p.name,p.sku,UPPER(u.username) AS username FROM stock_movements sm JOIN products p ON p.id=sm.product_id JOIN users u ON u.id=sm.user_id ORDER BY sm.created_at DESC LIMIT 6')->fetchAll();
}
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" type="image/svg+xml" href="assets/stockwise-logo.svg"><meta name="theme-color" content="#12243a"><title>Stockwise | Inventory Management</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
<style>
.stockwise-logo{height:48px;width:auto;max-width:250px;display:block;background:#fff;border-radius:10px;padding:4px 9px;box-shadow:0 2px 10px rgba(0,0,0,.10)}.stockwise-login-logo{width:min(100%,340px);height:auto;display:block;margin:0 auto 8px}@media(max-width:480px){.stockwise-logo{height:42px;max-width:210px;padding:4px 7px}}

:root{--navy:#14263e;--blue:#4169e1;--mint:#dff7ed;--muted:#778397;--surface:#fff;--bg:#f4f7fb}
body{color:#1d2939;font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif;font-size:14px}
/* Hide scrollbar chrome without disabling scrolling. */
html,body{scrollbar-width:none;-ms-overflow-style:none}html::-webkit-scrollbar,body::-webkit-scrollbar{display:none;width:0;height:0}
.navbar{background:linear-gradient(110deg,#10243b,#1b3658);box-shadow:0 5px 24px #10243b20}.brand-mark{width:34px;height:34px;border-radius:11px;background:#4dd5a4;color:#103c36;display:inline-grid;place-items:center;font-weight:900;margin-right:9px}.navbar-brand{font-weight:800;letter-spacing:-.5px}.navbar-brand span{color:#70dfb8}
.page-wrap{max-width:1440px}.eyebrow{color:var(--blue);font-size:11px;font-weight:800;letter-spacing:1.4px;text-transform:uppercase}.page-title{font-weight:800;letter-spacing:-1.2px}.muted{color:var(--muted)}
.stat-card,.content-card{border:1px solid #e9edf3;border-radius:17px;background:rgba(255,255,255,.94);box-shadow:0 7px 24px #23344d08}.stat-card{padding:20px;height:100%;position:relative;overflow:hidden}.stat-icon{width:42px;height:42px;border-radius:13px;display:grid;place-items:center;font-size:19px}.stat-value{font-size:clamp(20px,2.4vw,27px);font-weight:800;letter-spacing:-.8px;margin-top:13px}.stat-label{font-size:12px;color:var(--muted);font-weight:600}.toolbar-search{max-width:370px}.form-control,.form-select{border-color:#e0e6ee;border-radius:10px;padding:10px 12px;font-size:13px}.form-control:focus,.form-select:focus{border-color:#91a8ff;box-shadow:0 0 0 .2rem #4169e11a}.btn{border-radius:10px;font-weight:650;padding:9px 14px;font-size:13px}.btn-primary{background:var(--blue);border-color:var(--blue)}.btn-primary:hover{background:#3155c4;border-color:#3155c4}.table{margin:0;vertical-align:middle}.table thead th{background:#f8fafd;color:#8490a2;text-transform:uppercase;font-size:10px;letter-spacing:.8px;font-weight:800;padding:14px 15px;border-bottom:1px solid #edf0f5;white-space:nowrap}.table tbody td{padding:14px 15px;border-color:#f0f2f6;font-size:12px}.table tbody tr:hover{background:#fbfcff}.product-name{font-size:13px;font-weight:750}.sku{font-size:11px;color:#8792a2}.stock-pill{display:inline-flex;align-items:center;gap:5px;border-radius:30px;padding:5px 9px;font-weight:700;font-size:11px;background:#e9f8f1;color:#16835b}.stock-pill.low{background:#fff1e8;color:#c45b24}.icon-btn{width:30px;height:30px;border-radius:8px;padding:0;display:inline-grid;place-items:center}.login-shell{min-height:calc(100vh - 65px);display:grid;place-items:center;padding:25px;position:relative;isolation:isolate;overflow:hidden;background:#eaf1fb}.login-showcase{position:absolute;inset:0;z-index:0;overflow:hidden;background:#193452}.login-slide{position:absolute;inset:0;background-size:cover;background-position:center;background-repeat:no-repeat;opacity:0;animation:stockwiseSlide 25s infinite;transform:scale(1.02)}.login-slide:nth-child(1){background-image:url('https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&w=2000&q=85');animation-delay:0s}.login-slide:nth-child(2){background-image:url('https://images.unsplash.com/photo-1553413077-190dd305871c?auto=format&fit=crop&w=2000&q=85');animation-delay:5s}.login-slide:nth-child(3){background-image:url('https://images.unsplash.com/photo-1587293852726-70cdb56c2866?auto=format&fit=crop&w=2000&q=85');animation-delay:10s}.login-slide:nth-child(4){background-image:url('https://images.unsplash.com/photo-1567789884554-0b844b597180?auto=format&fit=crop&w=2000&q=85');animation-delay:15s}.login-slide:nth-child(5){background-image:url('assets/login-portrait.jpg');background-size:contain!important;background-position:center center!important;background-repeat:no-repeat!important;background-color:#674a7d;animation-delay:20s}.login-showcase:after{content:"";position:absolute;inset:0;background:linear-gradient(110deg,rgba(9,28,53,.48),rgba(12,43,75,.22) 48%,rgba(12,32,57,.38))}@keyframes stockwiseSlide{0%{opacity:1;transform:scale(1)}18%{opacity:1;transform:scale(1)}20%{opacity:0;transform:scale(1)}100%{opacity:0;transform:scale(1)}}@media(prefers-reduced-motion:reduce){.login-slide{animation:none}.login-slide:first-child{opacity:1}}.login-card{position:relative;z-index:1;width:min(430px,100%);border:1px solid #e8edf4;border-radius:22px;box-shadow:0 24px 70px #14263e12;background:rgba(255,255,255,.96);padding:34px}.login-symbol{width:54px;height:54px;border-radius:17px;background:#e3f8ef;color:#16835b;display:grid;place-items:center;font-size:25px}.modal-content{border:0;border-radius:18px;box-shadow:0 25px 80px #10243b30}.modal-header,.modal-footer{border-color:#edf0f5}.form-label{font-size:12px;font-weight:700;color:#586579}.section-title{font-size:15px;font-weight:800}.activity-dot{width:8px;height:8px;border-radius:50%;display:inline-block;background:#3db88b;margin-right:7px}
.app-shell{display:flex;align-items:stretch;min-height:calc(100vh - 58px)}.side-navigation{width:238px;flex:0 0 238px;background:rgba(255,255,255,.94);border-right:1px solid #e8edf3;padding:26px 16px;min-height:calc(100vh - 58px)}.side-navigation .nav-caption{font-size:10px;font-weight:800;letter-spacing:1.2px;color:#98a2b3;padding:0 12px;margin:8px 0 12px}.side-navigation .nav-link{display:flex;align-items:center;gap:12px;color:#64748b;font-weight:650;font-size:13px;padding:11px 12px;border-radius:10px;margin-bottom:5px;text-decoration:none}.side-navigation .nav-link:hover,.side-navigation .nav-link.active{background:#edf2ff;color:#4169e1}.side-navigation .nav-link i{font-size:17px}.app-main{min-width:0;flex:1}.side-navigation .side-note{margin:28px 4px 0;padding:14px;border-radius:12px;background:#f4f7fb;color:#778397;font-size:11px;line-height:1.5}@media(max-width:767px){.page-title{font-size:25px}.stat-card{padding:15px}.toolbar-search{max-width:none;width:100%}.login-card{padding:25px}.navbar .container{padding-left:16px;padding-right:16px}.app-shell{display:block}.side-navigation{width:100%;min-height:0;padding:9px 12px;border-right:0;border-bottom:1px solid #e8edf3;display:flex;gap:6px;overflow-x:auto;white-space:nowrap}.side-navigation .nav-caption,.side-navigation .side-note{display:none}.side-navigation .nav-link{margin:0;padding:9px 12px;flex:0 0 auto}}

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
</style><style id="stockwise-page-background">body{background-color:#edf3ff!important;background-image:radial-gradient(ellipse at 12% 12%,rgba(93,132,235,.25),transparent 34%),radial-gradient(ellipse at 88% 82%,rgba(58,191,173,.20),transparent 32%),linear-gradient(135deg,#f7f9ff,#e8efff 55%,#eefaf8)!important;background-attachment:fixed!important}
</style></head><body>
<nav class="navbar navbar-expand-lg navbar-dark"><div class="container-fluid page-wrap px-3 px-lg-4"><a class="navbar-brand d-flex align-items-center" href="index.php" aria-label="Home"><img src="assets/stockwise-logo.svg" alt="StockWise" class="stockwise-logo"></a><a class="btn btn-sm btn-outline-light ms-auto me-3" href="shop.php"><i class="bi bi-shop me-1"></i>Duka la mtandaoni</a><?php if($loggedIn):?><div class="d-flex align-items-center gap-3"><?php if(($_SESSION['role']??'user')==='admin'):?><a class="btn btn-sm btn-outline-light position-relative" href="admin.php"><i class="bi bi-bell me-1"></i>Admin<?php if($navUnreadCount>0):?><span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:10px"><?=$navUnreadCount?></span><?php endif;?></a><?php endif;?><a class="text-white-50 small text-decoration-none d-flex align-items-center gap-2" href="profile.php" title="Open profile"><?php if($dashboardAvatar):?><img src="<?=e($dashboardAvatar)?>?v=<?=filemtime(__DIR__.'/'.$dashboardAvatar)?>" alt="Profile picture" style="width:34px;height:34px;object-fit:cover;border-radius:50%;border:2px solid rgba(255,255,255,.8)"><?php else:?><i class="bi bi-person-circle fs-5"></i><?php endif;?><?=e(mb_strtoupper((string)$_SESSION['username'],'UTF-8'))?><span title="Online" aria-label="Online" style="display:inline-block;width:9px;height:9px;min-width:9px;border-radius:50%;background:#22c55e;border:1px solid #bbf7d0;box-shadow:0 0 0 3px rgba(34,197,94,.16)"></span><i class="bi bi-pencil-square small"></i></a><form method="post" autocomplete="on"><button class="btn btn-sm btn-outline-light" name="logout" value="1"><i class="bi bi-box-arrow-right me-1"></i>Sign out</button></form></div><?php endif;?></div></nav>
<?php if(!$loggedIn):?><main class="login-shell"><div class="login-showcase" aria-hidden="true"><div class="login-slide"></div><div class="login-slide"></div><div class="login-slide"></div><div class="login-slide"></div><div class="login-slide"></div></div><section class="login-card"><div class="mb-4"><img src="assets/stockwise-logo.svg" alt="StockWise" class="stockwise-login-logo"></div><div class="eyebrow mb-2">Employee / Staff access</div><h1 class="h3 fw-bold mb-2">Staff Login</h1><p class="muted mb-4">Ingia kutumia mfumo wa kazi wa StockWise. Akaunti za wafanyakazi hutenganishwa na wateja wa duka.</p><?php if($loginError):?><div class="alert alert-danger py-2 small"><?=e($loginError)?></div><?php endif;?><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><div class="mb-3"><label class="form-label">Username</label><input class="form-control" name="username" placeholder="Enter your username" required autocomplete="username"></div><div class="mb-4"><label class="form-label">Password</label><input class="form-control" type="password" name="password" placeholder="Enter your password" required autocomplete="current-password"></div><button class="btn btn-primary w-100 py-2" name="login" value="1">Sign in <i class="bi bi-arrow-right ms-1"></i></button></form><div class="small text-center mt-4 d-grid gap-2"><a href="admin-login.php" class="text-decoration-none fw-semibold">Admin Login</a><a href="customer-login.php" class="text-decoration-none fw-semibold">Customer Login / Ingia Mteja</a><a href="customer-register.php" class="text-decoration-none">Fungua akaunti ya Customer</a><a href="shop.php" class="text-decoration-none">Customer Store / Duka la wateja</a><span class="muted mt-1">Staff, Admin na Customer wana kurasa tofauti za kuingia.</span></div><p class="small muted text-center mt-3 mb-0">First setup? <a href="create-admin.php" class="text-decoration-none fw-semibold">Create administrator account</a></p></section></main>
<?php else:?><div class="app-shell"><aside class="side-navigation" aria-label="Main navigation"><div class="nav-caption">WORKSPACE</div><a class="nav-link active" href="index.php"><i class="bi bi-grid-1x2"></i>Dashboard</a><a class="nav-link" href="products.php"><i class="bi bi-box-seam"></i>Products &amp; inventory</a><a class="nav-link" href="sales.php"><i class="bi bi-cart-check"></i>Record sale</a><a class="nav-link" href="stock-in.php"><i class="bi bi-box-arrow-in-down"></i>Receive stock</a><a class="nav-link" href="activity.php"><i class="bi bi-clock-history"></i>Stock activity</a><a class="nav-link" href="settings.php"><i class="bi bi-gear"></i>Settings</a><div class="side-note"><i class="bi bi-shield-check me-1"></i> Your inventory workspace is ready.</div></aside><main class="container-fluid page-wrap app-main px-3 px-lg-4 py-4 py-lg-5">
<div id="overview" class="d-flex flex-wrap justify-content-between align-items-end gap-3 mb-4"><div><div class="eyebrow mb-2">Business overview</div><h1 class="page-title h2 mb-1">Inventory dashboard</h1><p class="muted mb-0">Here's what's happening with your inventory today.</p></div><div class="small muted"><i class="bi bi-calendar3 me-1"></i><?=date('D, d M Y')?></div></div>
<div class="row g-3 mb-4">
<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><span class="stat-label">TOTAL PRODUCTS</span><span class="stat-icon" style="background:#edf2ff;color:#4169e1"><i class="bi bi-boxes"></i></span></div><div class="stat-value"><?=number_format((int)$stats['products'])?></div><div class="small muted mt-1">Unique items in catalogue</div></div></div>
<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><span class="stat-label">UNITS IN STOCK</span><span class="stat-icon" style="background:#e8f8f1;color:#16835b"><i class="bi bi-stack"></i></span></div><div class="stat-value"><?=number_format((int)$stats['units'])?></div><div class="small muted mt-1">Total available quantity</div></div></div>
<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><span class="stat-label">INVENTORY VALUE</span><span class="stat-icon" style="background:#fff4e8;color:#c47b28"><i class="bi bi-wallet2"></i></span></div><div class="stat-value fs-4"><?=e(money($stats['value']))?></div><div class="small muted mt-1">Current stock at unit cost</div></div></div>
<div class="col-6 col-xl-3"><div class="stat-card"><div class="d-flex justify-content-between align-items-center"><span class="stat-label">LOW STOCK ALERTS</span><span class="stat-icon" style="background:#fff0f0;color:#cf4b53"><i class="bi bi-exclamation-triangle"></i></span></div><div class="stat-value" style="color:#cf4b53"><?=number_format((int)$stats['low'])?></div><div class="small muted mt-1">At or below reorder level</div></div></div>
</div>
<div id="inventory" class="content-card p-3 p-lg-4 mb-4"><div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3"><div><h2 class="section-title mb-1">Product inventory</h2><p class="muted small mb-0">Manage products, quantities and suppliers.</p></div><button class="btn btn-primary" onclick="openAdd()"><i class="bi bi-plus-lg me-1"></i> Add product</button></div>
<form class="row g-2 align-items-center mb-3"><div class="col-12 col-md"><div class="input-group"><span class="input-group-text bg-white border-end-0" style="border-color:#e0e6ee;border-radius:10px 0 0 10px"><i class="bi bi-search muted"></i></span><input class="form-control border-start-0" style="border-radius:0 10px 10px 0" name="q" placeholder="Search product, SKU or supplier..." value="<?=e($q)?>"></div></div><div class="col-8 col-md-3"><select class="form-select" name="category"><option value="">All categories</option><?php foreach($categories as $c):?><option value="<?=e($c)?>" <?=$category===$c?'selected':''?>><?=e($c)?></option><?php endforeach;?></select></div><div class="col-4 col-md-auto d-grid"><button class="btn btn-light border"><i class="bi bi-funnel me-1"></i>Filter</button></div><div class="col-12 col-md-auto"><button type="button" onclick="exportCSV()" class="btn btn-outline-secondary w-100"><i class="bi bi-download me-1"></i>Export CSV</button></div></form>
<div class="table-responsive"><table class="table" id="products"><thead><tr><th>Product</th><th>SKU</th><th>Category</th><th>Quantity</th><th>Unit price</th><th>Stock value</th><th>Supplier</th><th class="text-end">Actions</th></tr></thead><tbody>
<?php foreach($products as $p):?><tr><td><div class="product-name"><?=e($p['name'])?></div><div class="sku">Product #<?= (int)$p['id']?></div></td><td class="fw-semibold"><?=e($p['sku'])?></td><td><?=e($p['category']?:'—')?></td><td><span class="stock-pill <?=$p['quantity']<=$p['reorder_level']?'low':''?>"><i class="bi bi-circle-fill" style="font-size:6px"></i><?=number_format((int)$p['quantity'])?><?=$p['quantity']<=$p['reorder_level']?' · Low':''?></span></td><td><?=e(money($p['price']))?></td><td class="fw-semibold"><?=e(money($p['quantity']*$p['price']))?></td><td><?=e($p['supplier']?:'—')?></td><td><div class="d-flex justify-content-end gap-1"><form method="post" class="d-flex gap-1"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="adjust"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button class="btn btn-light icon-btn" name="delta" value="-1" title="Remove one unit"><i class="bi bi-dash"></i></button><button class="btn btn-light icon-btn" name="delta" value="1" title="Add one unit"><i class="bi bi-plus"></i></button></form><button class="btn btn-light icon-btn" onclick='editProduct(<?=json_encode($p,JSON_HEX_APOS|JSON_HEX_QUOT|JSON_HEX_TAG|JSON_HEX_AMP)?>)' title="Edit"><i class="bi bi-pencil"></i></button><form method="post" onsubmit="return confirm('Delete this product permanently?')"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?=(int)$p['id']?>"><button class="btn btn-light icon-btn text-danger" title="Delete"><i class="bi bi-trash3"></i></button></form></div></td></tr><?php endforeach;?>
<?php if(!$products):?><tr><td colspan="8" class="text-center py-5"><div class="fs-2 muted mb-2"><i class="bi bi-inbox"></i></div><div class="fw-semibold">No products found</div><div class="muted small">Try another search or add your first product.</div></td></tr><?php endif;?></tbody></table></div><div class="d-flex justify-content-between align-items-center pt-3"><span class="small muted">Showing <?=count($products)?> product(s)</span><span class="small muted"><i class="bi bi-shield-check me-1 text-success"></i>Inventory data is up to date</span></div></div>
<div id="activity" class="content-card p-3 p-lg-4"><div class="d-flex justify-content-between align-items-center mb-3"><div><h2 class="section-title mb-1">Recent stock activity</h2><p class="muted small mb-0">Latest inventory quantity changes.</p></div><span class="badge rounded-pill text-bg-light"><?=count($recent)?> recent</span></div><?php if(!$recent):?><p class="muted small mb-0">No stock movements recorded yet. Changes to product quantities will appear here.</p><?php else:?><div class="table-responsive"><table class="table"><thead><tr><th>Product</th><th>Change</th><th>New balance</th><th>Updated by</th><th>Date</th></tr></thead><tbody><?php foreach($recent as $r):?><tr><td><div class="product-name"><?=e($r['name'])?></div><div class="sku"><?=e($r['sku'])?></div></td><td class="<?=$r['change_qty']>0?'text-success':'text-danger'?> fw-bold"><?=$r['change_qty']>0?'+':''?><?= (int)$r['change_qty']?></td><td><?= (int)$r['balance']?></td><td><?=e(mb_strtoupper((string)$r['username'],'UTF-8'))?></td><td class="muted"><?=e(date('d M Y, H:i',strtotime($r['created_at'])))?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></div>
</main></div>
<div class="modal fade" id="productModal" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="post"><div class="modal-header px-4 py-3"><div><div class="eyebrow mb-1">Inventory item</div><h2 class="modal-title fs-5 fw-bold" id="modalTitle">Add new product</h2></div><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div><div class="modal-body p-4"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="save"><input type="hidden" name="id" id="pid"><div class="row g-3"><div class="col-12"><label class="form-label">Product name *</label><input class="form-control" name="name" id="pname" required maxlength="180" placeholder="e.g. Wireless keyboard"></div><div class="col-md-6"><label class="form-label">SKU *</label><input class="form-control" name="sku" id="psku" required maxlength="80" placeholder="e.g. KEY-001"></div><div class="col-md-6"><label class="form-label">Category</label><input class="form-control" name="category" id="pcategory" maxlength="100" placeholder="e.g. Electronics"></div><div class="col-md-6"><label class="form-label">Quantity</label><input class="form-control" type="number" min="0" name="quantity" id="pquantity" value="0"></div><div class="col-md-6"><label class="form-label">Unit price (TZS)</label><input class="form-control" type="number" min="0" step=".01" name="price" id="pprice" value="0"></div><div class="col-md-6"><label class="form-label">Reorder level</label><input class="form-control" type="number" min="0" name="reorder_level" id="preorder" value="5"></div><div class="col-md-6"><label class="form-label">Supplier</label><input class="form-control" name="supplier" id="psupplier" maxlength="180" placeholder="Supplier name"></div></div></div><div class="modal-footer px-4 py-3"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>Save product</button></div></form></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script><script>
const productModal=new bootstrap.Modal(document.getElementById('productModal'));
function openAdd(){document.querySelector('#productModal form').reset();document.getElementById('pid').value='';document.getElementById('modalTitle').textContent='Add new product';productModal.show()}
function editProduct(p){document.querySelector('#productModal form').reset();document.getElementById('modalTitle').textContent='Edit product';const fields={id:'pid',name:'pname',sku:'psku',category:'pcategory',quantity:'pquantity',price:'pprice',reorder_level:'preorder',supplier:'psupplier'};for(const [key,id] of Object.entries(fields))document.getElementById(id).value=p[key]??'';productModal.show()}
function exportCSV(){const rows=[...document.querySelectorAll('#products tr')].map(row=>[...row.querySelectorAll('th,td')].slice(0,7).map(cell=>'"'+cell.innerText.replaceAll('"','""').trim()+'"').join(','));const blob=new Blob(['\ufeff'+rows.join('\r\n')],{type:'text/csv;charset=utf-8;'});const url=URL.createObjectURL(blob);const a=document.createElement('a');a.href=url;a.download='stockwise-inventory.csv';a.click();URL.revokeObjectURL(url)}
</script><?php endif;?><script src="language.js"></script><style>.password-toggle-wrap{position:relative;display:block;width:100%}.password-toggle-wrap>input{padding-right:3.2rem!important}.password-toggle-btn{position:absolute;right:7px;top:50%;transform:translateY(-50%);border:0;background:transparent;color:#526176;padding:6px 9px;cursor:pointer}</style><script>document.addEventListener("DOMContentLoaded",function(){document.querySelectorAll("input[type=password]").forEach(function(field){if(field.dataset.toggleReady==="1")return;field.dataset.toggleReady="1";var wrap=document.createElement("span");wrap.className="password-toggle-wrap";field.parentNode.insertBefore(wrap,field);wrap.appendChild(field);var btn=document.createElement("button");btn.type="button";btn.className="password-toggle-btn";btn.textContent="👁";btn.setAttribute("aria-label","Onyesha password");btn.addEventListener("click",function(){var show=field.type==="password";field.type=show?"text":"password";btn.textContent=show?"🙈":"👁";btn.setAttribute("aria-label",show?"Ficha password":"Onyesha password");});wrap.appendChild(btn);});});</script></body></html>
