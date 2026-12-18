<?php
require __DIR__.'/config.php';
// All dates and times follow Philippine time, in PHP and in MySQL.
date_default_timezone_set('Asia/Manila');
if (PHP_SAPI !== 'cli' && !headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
}
// Independent login sessions: same domain/database, different cookie names.
// Admin management routes and actions use UWC_ADMIN_SID; members use UWC_MEMBER_SID.
function uwc_is_admin_request(): bool {
    if (defined('UWC_ADMIN_ENTRY')) return true;
    $page = (string)($_GET['p'] ?? 'home');
    if (in_array($page, ['adminlogin','admin-dashboard','manage-services','manage-site','editevent'], true)) return true;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $action = (string)($_POST['a'] ?? '');
        return in_array($action, [
            'adminlogin','announce','event','service_save','service_delete','delevent',
            'prayer_status','inquiry_status','inquiry_delete','settings_save',
            'item_save','item_delete','team_save','team_delete'
        ], true);
    }
    return false;
}
$uwcAdminSession = uwc_is_admin_request();
if (session_status() === PHP_SESSION_NONE) {
    session_name($uwcAdminSession ? 'UWC_ADMIN_SID' : 'UWC_MEMBER_SID');
    if (PHP_SAPI !== 'cli') {
        ini_set('session.use_strict_mode', '1');
        session_set_cookie_params([
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Lax',
            'path' => '/',
        ]);
    }
    session_start();
}
function db(){static $p;if(!$p){$p=new PDO('mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);$p->exec("SET time_zone='+08:00'");}return $p;}
function q($sql,$a=[]){$s=db()->prepare($sql);$s->execute($a);return $s;}
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function user(){static $u=false;if($u===false){$u=null;if(isset($_SESSION['uid'])){$r=q('SELECT * FROM users WHERE id=?',[$_SESSION['uid']])->fetch();$expected=uwc_is_admin_request()?'admin':'member';if($r && $r['role']===$expected)$u=$r;else unset($_SESSION['uid']);}}return $u;}
function csrf(){return $_SESSION['t']??=bin2hex(random_bytes(16));}
function check(){if(!hash_equals(csrf(),$_POST['t']??''))die('Invalid request');}
function flash($m=null){if($m!==null){$_SESSION['f']=$m;return '';}$f=$_SESSION['f']??'';unset($_SESSION['f']);return $f;}
function go($p){header('Location: '.($p==='adminlogin'?'admin.php':'index.php?p='.$p));exit;}
// Removes an old uploaded image when it is replaced or deleted.
function delete_upload($fn){$fn=basename((string)$fn);if($fn!==''&&preg_match('/^[0-9a-f]{32}\.(jpe?g|png|webp)$/',$fn)&&is_file(__DIR__.'/../uploads/'.$fn))@unlink(__DIR__.'/../uploads/'.$fn);}
function need_admin(){$u=user();if(!$u||$u['role']!=='admin')go('adminlogin');}
function send_mail($to,$subj,$body){$h="From: ".MAIL_FROM_NAME." <".MAIL_FROM.">\r\nContent-Type: text/plain; charset=UTF-8";return @mail($to,'=?UTF-8?B?'.base64_encode($subj).'?=',$body,$h);}
