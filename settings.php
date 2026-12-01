<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['user_id'])){header('Location: index.php');exit;}
if($_SERVER['REQUEST_METHOD']==='POST'){
 $lang=$_POST['language']??'en';
 if(!in_array($lang,['en','sw'],true))$lang='en';
 $_SESSION['language']=$lang;
 if($lang==='sw')setcookie('googtrans','/en/sw',['expires'=>time()+31536000,'path'=>'/','samesite'=>'Lax']);
 else setcookie('googtrans','',['expires'=>time()-3600,'path'=>'/','samesite'=>'Lax']);
 header('Location: settings.php?changed=1');exit;
}
$lang=$_SESSION['language']??'en';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" type="image/svg+xml" href="assets/stockwise-logo.svg"><title>Settings | Stockwise</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><style>
.stockwise-logo{height:48px;width:auto;max-width:250px;display:block;background:#fff;border-radius:10px;padding:4px 9px;box-shadow:0 2px 10px rgba(0,0,0,.10)}.stockwise-login-logo{width:min(100%,340px);height:auto;display:block;margin:0 auto 8px}@media(max-width:480px){.stockwise-logo{height:42px;max-width:210px;padding:4px 7px}}
body{background:#fff;color:#1d2939;font:14px Inter,system-ui,sans-serif}.navbar{background:linear-gradient(110deg,#10243b,#1b3658)}.brand-mark{width:34px;height:34px;border-radius:11px;background:#4dd5a4;color:#103c36;display:inline-grid;place-items:center;font-weight:900}.wrap{max-width:760px;margin:40px auto;padding:0 18px}.panel{padding:28px;border:1px solid #e9edf3;border-radius:18px;background:rgba(255,255,255,.5);box-shadow:0 8px 28px rgba(31,45,61,.07)}.form-select,.btn{border-radius:10px;padding:10px 13px}
/* Clear current-page indicator in the navigation */
.navbar .navbar-nav .nav-link.active,
.navbar .nav-link.active,
.navbar a.nav-link[aria-current="page"]{position:relative;background:rgba(255,255,255,.16)!important;box-shadow:inset 0 -3px 0 #75b7ff,0 3px 12px rgba(0,0,0,.12);border-radius:8px;color:#fff!important;font-weight:700;text-shadow:0 1px 2px rgba(0,0,0,.18)}
.navbar .navbar-nav .nav-link:not(.active),.navbar a.nav-link:not(.active){transition:background .18s ease,box-shadow .18s ease}
.navbar .navbar-nav .nav-link:not(.active):hover,.navbar a.nav-link:not(.active):hover{background:rgba(255,255,255,.09);border-radius:8px}
</style></head><body><nav class="navbar navbar-dark"><div class="container-fluid px-3"><a class="navbar-brand d-flex align-items-center" href="index.php"><img src="assets/stockwise-logo.svg" alt="StockWise" class="stockwise-logo"></a><a href="index.php" class="btn btn-sm btn-outline-light">Back to dashboard</a></div></nav><main class="wrap"><div class="eyebrow text-primary fw-bold small mb-2">PREFERENCES</div><h1 class="h3 fw-bold mb-2">Settings</h1><p class="text-secondary mb-4">Choose the language used across your Stockwise workspace.</p><section class="panel"><h2 class="h5 fw-bold mb-2"><i class="bi bi-translate me-2"></i>Language / Lugha</h2><p class="text-secondary">You can switch between English and Kiswahili at any time.</p><?php if(isset($_GET['changed'])):?><div class="alert alert-success">Language preference saved. The page will translate when the translation service loads.</div><?php endif;?><form method="post"><label for="language" class="form-label fw-semibold">Select language / Chagua lugha</label><select class="form-select mb-3" id="language" name="language"><option value="en" <?=$lang==='en'?'selected':''?>>English</option><option value="sw" <?=$lang==='sw'?'selected':''?>>Kiswahili (Swahili)</option></select><button class="btn btn-primary" type="submit">Save language / Hifadhi lugha</button></form><p class="small text-secondary mt-3 mb-0">Translation is provided automatically and may depend on your internet connection.</p></section></main><script src="language.js"></script></body></html>