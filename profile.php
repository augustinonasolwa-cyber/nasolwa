<?php
declare(strict_types=1);
session_start();
if(empty($_SESSION['user_id'])){header('Location: index.php');exit;}$roleGate=require __DIR__.'/config.php';$roleDb=new PDO('mysql:host='.$roleGate['host'].';dbname='.$roleGate['database'].';charset=utf8mb4',$roleGate['username'],$roleGate['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);$roleStmt=$roleDb->prepare('SELECT role FROM users WHERE id=?');$roleStmt->execute([(int)$_SESSION['user_id']]);$activeRole=$roleStmt->fetchColumn();if(!in_array($activeRole,['admin','user','customer'],true)){http_response_code(403);exit('Access denied.');}
$configFile=__DIR__.'/config.php';
if(!is_file($configFile)){header('Location: setup.php');exit;}
$config=require $configFile;
$pdo=new PDO('mysql:host='.$config['host'].';dbname='.$config['database'].';charset=utf8mb4',$config['username'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$columns=$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch();
if(!$columns)$pdo->exec("ALTER TABLE users ADD avatar_path VARCHAR(255) NULL");
if(empty($_SESSION['csrf']))$_SESSION['csrf']=bin2hex(random_bytes(32));
function e($v):string{return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
$userId=(int)$_SESSION['user_id'];
$st=$pdo->prepare('SELECT id,username,avatar_path,created_at FROM users WHERE id=? LIMIT 1');$st->execute([$userId]);$user=$st->fetch();
if(!$user){session_destroy();header('Location: index.php');exit;}
$error='';$success='';
$uploadDir=__DIR__.'/uploads';
if(!is_dir($uploadDir))mkdir($uploadDir,0755,true);
$htaccess=$uploadDir.'/.htaccess';
if(!is_file($htaccess))file_put_contents($htaccess,"Options -Indexes\n<FilesMatch \"\\.(php|phtml|php[0-9]*)$\">\nRequire all denied\n</FilesMatch>\n");
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(!hash_equals($_SESSION['csrf'],$_POST['csrf']??'')){http_response_code(403);exit('Invalid request token. Refresh and try again.');}
 $action=$_POST['action']??'';
 if($action==='upload'){
  if(!isset($_FILES['profile_picture'])||$_FILES['profile_picture']['error']!==UPLOAD_ERR_OK)$error='Choose a picture to upload.';
  elseif($_FILES['profile_picture']['size']>3*1024*1024)$error='Picture must be 3 MB or smaller.';
  else{
   $tmp=$_FILES['profile_picture']['tmp_name'];$info=@getimagesize($tmp);
   $mime=$info['mime']??'';$extensions=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   if(!$info||!isset($extensions[$mime]))$error='Use a JPG, PNG or WEBP image.';
   else{
    $ext=$extensions[$mime];$filename='profile_'.$userId.'.'.$ext;$target=$uploadDir.'/'.$filename;
    foreach(['jpg','png','webp'] as $oldExt){$old=$uploadDir.'/profile_'.$userId.'.'.$oldExt;if(is_file($old))unlink($old);}
    if(move_uploaded_file($tmp,$target)){
     $relative='uploads/'.$filename;$pdo->prepare('UPDATE users SET avatar_path=? WHERE id=?')->execute([$relative,$userId]);$success='Profile picture updated successfully.';
    }else $error='Could not save the picture. Check folder permissions and try again.';
   }
  }
 }elseif($action==='remove'){
  if(!empty($user['avatar_path'])){$old=__DIR__.'/'.$user['avatar_path'];if(is_file($old))unlink($old);}
  $pdo->prepare('UPDATE users SET avatar_path=NULL WHERE id=?')->execute([$userId]);$success='Profile picture removed.';
 }
 $st->execute([$userId]);$user=$st->fetch();
}
$avatar=!empty($user['avatar_path'])&&is_file(__DIR__.'/'.$user['avatar_path'])?$user['avatar_path']:'';
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><link rel="icon" type="image/svg+xml" href="assets/stockwise-logo.svg"><title>My Profile | Stockwise</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet"><link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet"><link href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css" rel="stylesheet"><style>
.stockwise-logo{height:48px;width:auto;max-width:250px;display:block;background:#fff;border-radius:10px;padding:4px 9px;box-shadow:0 2px 10px rgba(0,0,0,.10)}.stockwise-login-logo{width:min(100%,340px);height:auto;display:block;margin:0 auto 8px}@media(max-width:480px){.stockwise-logo{height:42px;max-width:210px;padding:4px 7px}}

*{box-sizing:border-box}body{margin:0;min-height:100vh;background:#fff;color:#1d2939;font:14px Inter,system-ui,sans-serif}.navbar{height:58px;background:linear-gradient(110deg,#10243b,#1b3658)}.brand-mark{width:34px;height:34px;border-radius:11px;background:#4dd5a4;color:#103c36;display:inline-grid;place-items:center;font-weight:900}.profile-wrap{max-width:760px;margin:42px auto;padding:0 18px}.profile-card{padding:30px;border:1px solid rgba(255,255,255,.7);border-radius:22px;background:rgba(255,255,255,.35);box-shadow:0 12px 35px rgba(31,45,61,.08);backdrop-filter:blur(6px)}.avatar{width:148px;height:148px;border-radius:50%;object-fit:cover;border:5px solid rgba(255,255,255,.85);background:#edf2f7}.avatar-placeholder{width:148px;height:148px;border-radius:50%;display:grid;place-items:center;background:#edf2f7;color:#8290a3;font-size:58px;border:5px solid #fff}.muted{color:#778397;font-size:13px}.crop-stage{display:none;max-width:100%;height:340px;margin:12px auto;overflow:hidden;background:#f1f5f9;border-radius:14px}.crop-stage img{display:block;max-width:100%}.crop-help{font-size:12px;color:#778397}@media(max-width:576px){.profile-wrap{margin:22px auto}.profile-card{padding:22px}}

/* Clear current-page indicator in the navigation */
.navbar .navbar-nav .nav-link.active,
.navbar .nav-link.active,
.navbar a.nav-link[aria-current="page"]{position:relative;background:rgba(255,255,255,.16)!important;box-shadow:inset 0 -3px 0 #75b7ff,0 3px 12px rgba(0,0,0,.12);border-radius:8px;color:#fff!important;font-weight:700;text-shadow:0 1px 2px rgba(0,0,0,.18)}
.navbar .navbar-nav .nav-link:not(.active),.navbar a.nav-link:not(.active){transition:background .18s ease,box-shadow .18s ease}
.navbar .navbar-nav .nav-link:not(.active):hover,.navbar a.nav-link:not(.active):hover{background:rgba(255,255,255,.09);border-radius:8px}
.navbar{display:none!important}</style><style id="stockwise-page-background">body{background-color:#f6f0fa!important;background-image:radial-gradient(ellipse at 10% 12%,rgba(157,105,189,.20),transparent 35%),radial-gradient(ellipse at 90% 86%,rgba(75,156,173,.17),transparent 34%),linear-gradient(135deg,#fffaff,#f2eafa 58%,#eaf5f5)!important;background-attachment:fixed!important}
</style></head><body><?php require __DIR__."/sidebar.php"; ?>
<?php $navAvatar=''; try { $ac=$pdo->query("SHOW COLUMNS FROM users LIKE 'avatar_path'")->fetch(); if($ac){$aq=$pdo->prepare('SELECT avatar_path FROM users WHERE id=? LIMIT 1');$aq->execute([(int)$_SESSION['user_id']]);$candidate=(string)($aq->fetchColumn()?:'');if($candidate!==''&&is_file(__DIR__.'/'.$candidate))$navAvatar=$candidate;} } catch(Throwable $ignored) {} ?><nav class="navbar navbar-dark"><div class="container-fluid px-3 px-lg-4"><a class="navbar-brand d-flex align-items-center" href="index.php"><img src="assets/stockwise-logo.svg" alt="StockWise" class="stockwise-logo"></a><div class="d-flex align-items-center gap-2"><a href="profile.php" class="text-white text-decoration-none d-flex align-items-center gap-2 me-2"><?php if($navAvatar):?><img src="<?=htmlspecialchars($navAvatar,ENT_QUOTES,'UTF-8')?>?v=<?=filemtime(__DIR__.'/'.$navAvatar)?>" alt="Profile picture" style="width:36px;height:36px;object-fit:cover;border-radius:50%;border:2px solid rgba(255,255,255,.85);box-shadow:0 2px 8px rgba(0,0,0,.18)"><?php else:?><i class="bi bi-person-circle fs-5"></i><?php endif;?><span class="small fw-semibold"><?=e(mb_strtoupper((string)$user["username"],"UTF-8"))?></span></a><a href="settings.php" class="btn btn-sm btn-outline-light"><i class="bi bi-gear me-1"></i>Settings</a><a href="index.php" class="btn btn-sm btn-outline-light"><i class="bi bi-arrow-left me-1"></i>Back to dashboard</a></div></div></nav>
<main class="profile-wrap"><div class="mb-3"><div class="text-uppercase small fw-bold text-primary">Account settings</div><h1 class="h3 fw-bold mt-1">My Profile</h1><p class="muted">Manage your account photo.</p></div>
<section class="profile-card text-center">
<div class="mb-3"><?php if($avatar):?><img class="avatar" src="<?=e($avatar)?>?v=<?=filemtime(__DIR__.'/'.$avatar)?>" alt="Profile picture"><?php else:?><div class="avatar-placeholder mx-auto"><i class="bi bi-person"></i></div><?php endif;?></div>
<h2 class="h5 fw-bold mb-1"><?=e(mb_strtoupper((string)$user['username'],'UTF-8'))?> <span title="Online" aria-label="Online" style="display:inline-block;width:9px;height:9px;border-radius:50%;background:#22c55e;border:1px solid #bbf7d0;box-shadow:0 0 0 3px rgba(34,197,94,.16);vertical-align:middle"></span></h2><p class="muted mb-4">Stockwise user profile</p>
<?php if($error):?><div class="alert alert-danger"><?=e($error)?></div><?php endif;?><?php if($success):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?>
<form id="profileUploadForm" method="post" enctype="multipart/form-data" class="text-start mx-auto" style="max-width:430px"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="upload"><label for="profile_picture" class="form-label fw-semibold">Insert or change profile picture</label><input class="form-control mb-2" id="profile_picture" name="profile_picture" type="file" accept="image/jpeg,image/png,image/webp" required><div class="crop-stage" id="cropStage"><img id="cropImage" alt="Choose the part of the picture to show"></div><div class="crop-help mb-3">After choosing a picture, drag it and adjust the frame to show only the face/head or any part you want. The square crop is what will appear on your profile. JPG, PNG or WEBP; maximum 3 MB.</div><button class="btn btn-primary w-100" type="submit"><i class="bi bi-camera me-1"></i><?= $avatar?'Update picture':'Upload picture'?></button></form>
<?php if($avatar):?><form method="post" class="mt-3"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf'])?>"><input type="hidden" name="action" value="remove"><button class="btn btn-outline-danger" type="submit" onclick="return confirm('Remove your profile picture?')"><i class="bi bi-trash me-1"></i>Remove picture</button></form><?php endif;?>
</section></main><script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script><script>
(()=>{const form=document.getElementById("profileUploadForm"),input=document.getElementById("profile_picture"),stage=document.getElementById("cropStage"),img=document.getElementById("cropImage");let cropper=null,ready=false;input.addEventListener("change",()=>{const file=input.files&&input.files[0];if(!file)return;if(cropper){cropper.destroy();cropper=null;}const reader=new FileReader();reader.onload=()=>{img.src=reader.result;stage.style.display="block";if(cropper)cropper.destroy();cropper=new Cropper(img,{aspectRatio:1,viewMode:1,dragMode:"move",autoCropArea:.8,background:false,zoomable:true,rotatable:true,scalable:false, guides:true,center:true,highlight:false});};reader.readAsDataURL(file);});form.addEventListener("submit",event=>{if(ready)return;if(!cropper)return;event.preventDefault();const button=form.querySelector("button[type=submit]");button.disabled=true;button.textContent="Preparing cropped picture...";cropper.getCroppedCanvas({width:512,height:512,imageSmoothingQuality:"high"}).toBlob(blob=>{if(!blob){button.disabled=false;button.textContent="Upload picture";return;}const cropped=new File([blob],"profile-cropped.jpg",{type:"image/jpeg"});const transfer=new DataTransfer();transfer.items.add(cropped);input.files=transfer.files;ready=true;form.requestSubmit();},"image/jpeg",.92);});})();
</script><script src="language.js"></script></body></html>