<?php
require __DIR__.'/includes/lib.php';
$p=$_GET['p']??'home'; $u=user(); $err='';
// Admin sign-in has a dedicated entrance; it is never promoted in member navigation.
// Knowing the URL does not grant access: authentication and role checks are server-side.
if ($p === 'adminlogin' && !defined('UWC_ADMIN_ENTRY')) {
  header('Location: admin.php', true, 302);
  exit;
}
if (defined('UWC_ADMIN_ENTRY')) {
  if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['a'] ?? '') !== 'adminlogin') {
    http_response_code(403);
    exit('Access denied.');
  }
  $p='adminlogin';
  header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
  header('Pragma: no-cache');
}

// Christmas visuals automatically run in December (Asia/Manila).
$christmasMode = (int)(new DateTimeImmutable('now', new DateTimeZone('Asia/Manila')))->format('n') === 12;
$allowedPages=['home','about','services','events','involve','give','contact','login','adminlogin','register','dashboard','member-dashboard','admin-dashboard','editevent','manage-services','manage-site'];
if(!in_array($p,$allowedPages,true)){$p='home';}
// Service schedule comes from MySQL; administrators maintain the actual church services.

// A member may attend UWC without joining any ministry yet.
$MIN=['Music','Youth','Kids','None'];
function ministry_display($ministry){
 return in_array($ministry,['None',''],true) ? 'None' : $ministry;
}
function member_classification($ministry){
 return in_array($ministry,['None',''],true) ? 'Attender / Member' : 'Ministry Member';
}
// An event or announcement is for everyone unless it names one ministry.
function for_all($m){return !in_array($m,['Music','Youth','Kids'],true);}
// Site settings (About story, Give details, Watch link, contact info) are edited by admins.
function setting($k){static $s=null;if($s===null){$s=[];foreach(q('SELECT k,v FROM settings') as $r)$s[$r['k']]=$r['v'];}return $s[$k]??'';}
function items($kind){return q('SELECT * FROM page_items WHERE kind=? ORDER BY sort_order,id',[$kind])->fetchAll();}
$KINDS=['value'=>'Core Values','belief'=>'What We Believe','faq'=>'Frequently Asked Questions','involve'=>'Get Involved Cards'];
// Validated image upload. Returns the new file name, '' when no file was chosen, or false when invalid.
function save_image($field){
 if(empty($_FILES[$field]['name'])||$_FILES[$field]['error']===UPLOAD_ERR_NO_FILE)return '';
 $f=$_FILES[$field];$ext=strtolower(pathinfo($f['name'],PATHINFO_EXTENSION));
 if($f['error']!==0||!in_array($ext,['jpg','jpeg','png','webp'],true)||$f['size']>=3000000||!is_uploaded_file($f['tmp_name'])
  ||!in_array((new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']),['image/jpeg','image/png','image/webp'],true)||!@getimagesize($f['tmp_name']))return false;
 @mkdir(__DIR__.'/uploads',0755,true);$fn=bin2hex(random_bytes(16)).'.'.$ext;
 return move_uploaded_file($f['tmp_name'],__DIR__.'/uploads/'.$fn)?$fn:false;
}
function clip($s,$n){return mb_substr(trim((string)$s),0,$n);}

if($_SERVER['REQUEST_METHOD']==='POST'){ check(); $a=$_POST['a']??'';
 if($a==='register'){
  $n=trim($_POST['name']??'');$m=strtolower(trim($_POST['email']??''));$pw=$_POST['pw']??'';$mn=in_array($_POST['ministry']??'',$MIN,true)?$_POST['ministry']:'None';
  if(!$n || strlen($n)>120)$err='Enter your full name (up to 120 characters).';
  elseif(!filter_var($m,FILTER_VALIDATE_EMAIL))$err='Enter a valid email address.';
  elseif(strlen($pw)<8)$err='Your password must be at least 8 characters.';
  elseif(q('SELECT id FROM users WHERE email=?',[$m])->fetch())$err='An account already uses this email. Please log in instead.';
  else{ // Public registration must never grant administrator privileges.
   q('INSERT INTO users(name,email,pass,ministry,role) VALUES(?,?,?,?,?)',[$n,$m,password_hash($pw,PASSWORD_DEFAULT),$mn,'member']);
   session_regenerate_id(true);$_SESSION['uid']=db()->lastInsertId();flash('Welcome, '.$n.'!');go('member-dashboard');}
  $p='register';
 }
 if($a==='login' || $a==='adminlogin'){
  $expectedRole=$a==='adminlogin'?'admin':'member';
  $fails=$_SESSION['login_fails']??[];$fails=array_filter($fails,fn($t)=>$t>time()-300);
  if(count($fails)>=5){$err='Too many wrong attempts. Please wait 5 minutes and try again.';$p=$expectedRole==='admin'?'adminlogin':'login';}
  else{
  $r=q('SELECT * FROM users WHERE email=?',[strtolower(trim($_POST['email']??''))])->fetch();
  if($r && password_verify($_POST['pw']??'',$r['pass']) && $r['role']===$expectedRole){
   session_regenerate_id(true);$_SESSION['uid']=$r['id'];unset($_SESSION['login_fails']);
   go($expectedRole==='admin'?'admin-dashboard':'member-dashboard');
  }
  $fails[]=time();$_SESSION['login_fails']=$fails;usleep(400000);
  $err='Invalid login details or account type.';
  $p=$expectedRole==='admin'?'adminlogin':'login';
  }
 }
 if($a==='prayer_submit'){
  if(!$u || $u['role']!=='member')go('login');
  $topic=trim($_POST['prayer_title']??'');
  $message=trim($_POST['prayer_message']??'');
  if($topic===''||mb_strlen($topic)>120||mb_strlen($message)<10||mb_strlen($message)>3000){
    flash('Please enter a title (up to 120 characters) and a prayer request of 10–3,000 characters.');go('member-dashboard');
  }
  q('INSERT INTO prayer_requests (user_id,title,message,status) VALUES (?,?,?,?)',[(int)$u['id'],$topic,$message,'new']);
  // Store the request before attempting email: email failures must never discard prayers.
  $requestId=(int)db()->lastInsertId();
  $mailAttempted=0;
  $mailAccepted=0;
  try {
    // Each authorized admin receives a notification at the email saved on their account.
    $admins=q("SELECT email FROM users WHERE role='admin' AND email IS NOT NULL AND email<>''")->fetchAll();
    $subject='UWC: New private prayer request #'.$requestId;
    // Email contains only a notification. Sensitive prayer details stay in the private dashboard.
    $dashboard=rtrim(SITE_URL,'/').'/index.php?p=admin-dashboard';
    $body="A church member has submitted a new private prayer request.\n\n"
         ."Request #".$requestId."\n\nPlease sign in to your UWC Admin Dashboard to view it:\n".$dashboard
         ."\n\nPlease keep this request confidential.\n";
    foreach($admins as $admin){
      $email=(string)$admin['email'];
      if(!filter_var($email,FILTER_VALIDATE_EMAIL))continue;
      ++$mailAttempted;
      if(send_mail($email,$subject,$body))++$mailAccepted;
    }
    if($mailAttempted===0)error_log('UWC prayer request #'.$requestId.': no admin email recipients configured.');
    elseif($mailAccepted<$mailAttempted)error_log('UWC prayer request #'.$requestId.': '.($mailAttempted-$mailAccepted).' email notifications could not be handed to the mail transport.');
  } catch(Throwable $mailError){
    // Do not leak private contents or server details to the member.
    error_log('UWC prayer request #'.$requestId.': admin email notification failed.');
  }
  flash('Your prayer request was received privately. Church administrators can read it in their dashboard.');go('member-dashboard');
 }
 if($a==='prayer_status'){
  need_admin();
  $id=(int)($_POST['request_id']??0);
  $status=$_POST['status']??'';
  if($id>0 && in_array($status,['new','prayed_for'],true)){
    q('UPDATE prayer_requests SET status=? WHERE id=?',[$status,$id]);
    flash('Prayer request updated.');
  } else flash('Invalid prayer request update.');
  go('admin-dashboard');
 }
 if($a==='logout'){
    // Log out only the current role; leave the other portal signed in.
    $wasAdmin = uwc_is_admin_request();
    $_SESSION=[];
    if (ini_get('session.use_cookies')) {
        $params=session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires'=>time()-3600,
            'path'=>$params['path'] ?: '/',
            'domain'=>$params['domain'],
            'secure'=>$params['secure'],
            'httponly'=>$params['httponly'],
            'samesite'=>$params['samesite'] ?? 'Lax',
        ]);
    }
    session_destroy();
    header('Location: '.($wasAdmin?'admin.php':'index.php?p=login'));
    exit;
   }
 if($a==='rsvp'&&$u){
  if($u['role']!=='member'){flash('RSVP is available to members only.');go('admin-dashboard');}
  $id=(int)($_POST['id']??0);
  $event=q('SELECT id,day,ministry FROM events WHERE id=?',[$id])->fetch();
  if(!$event || $event['day']<date('Y-m-d')){flash('This event is no longer available.');go('events');}
  if(!for_all($event['ministry']) && $event['ministry']!==$u['ministry']){flash('This event is for another ministry.');go('events');}
  if(q('SELECT 1 FROM rsvps WHERE user_id=? AND event_id=?',[$u['id'],$id])->fetch())q('DELETE FROM rsvps WHERE user_id=? AND event_id=?',[$u['id'],$id]);
  else q('INSERT INTO rsvps VALUES(?,?)',[$u['id'],$id]);
  header('Location: '.($_POST['back']==='events'?'index.php?p=events':'index.php?p='.($u['role']==='admin'?'admin-dashboard':'member-dashboard')));exit;}
 if($a==='announce'){need_admin();$t=trim($_POST['title']??'');$b=trim($_POST['body']??'');$to=$_POST['to']??'All';
  if(!in_array($to,['Music','Youth','Kids'],true)){$to='All';}
  if(!$t||!$b||strlen($t)>160){flash('Enter a title (max 160 characters) and message.');go('admin-dashboard');}
  q('INSERT INTO announcements(title,body,audience) VALUES(?,?,?)',[$t,$b,$to]);
  $rs=$to==='All'?q('SELECT name,email FROM users')->fetchAll():q('SELECT name,email FROM users WHERE ministry=?',[$to])->fetchAll();
  $c=0;foreach($rs as $r){if(send_mail($r['email'],$t,"Hi {$r['name']},\n\n$b\n\n- Urdaneta Worship Center\n".SITE_URL))$c++;}
  flash("Sent to $c of ".count($rs)." members.");go('admin-dashboard');}
 if($a==='event'){need_admin();$id=(int)($_POST['id']??0);$t=trim($_POST['title']??'');$back=$id?'editevent&id='.$id:'admin-dashboard';
  if(!$t||strlen($t)>160||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$_POST['day']??'')||!checkdate((int)substr($_POST['day'],5,2),(int)substr($_POST['day'],8,2),(int)substr($_POST['day'],0,4))){flash('Enter a valid event name and date.');go($back);}
  if($id&&!q('SELECT id FROM events WHERE id=?',[$id])->fetch()){flash('Event not found.');go('admin-dashboard');}
  $img=$id?(string)q('SELECT image FROM events WHERE id=?',[$id])->fetchColumn():'';
  $up=save_image('image');
  if($up===false){flash('Invalid image. Use JPG, PNG or WEBP under 3 MB.');go($back);}
  $oldImg=$img;
  if($up!=='')$img=$up; elseif(!empty($_POST['rmimg']))$img='';
  if($oldImg!==$img)delete_upload($oldImg);
  $min=in_array($_POST['ministry']??'',['All','Music','Youth','Kids'],true)?$_POST['ministry']:'All';
  $v=[$t,$_POST['day'],date('g:i A',strtotime($_POST['time']?:'18:00')),substr(trim($_POST['place']??''),0,160),trim($_POST['descr']??''),$min,$img];
  if($id){$v[]=$id;q('UPDATE events SET title=?,day=?,time=?,place=?,descr=?,ministry=?,image=? WHERE id=?',$v);flash('Changes saved.');}
  else{q('INSERT INTO events(title,day,time,place,descr,ministry,image) VALUES(?,?,?,?,?,?,?)',$v);flash('Event posted.');}
  go('admin-dashboard');}
 if($a==='service_save'){
  need_admin();
  $id=(int)($_POST['id']??0);
  $name=trim($_POST['service_name']??'');
  $day=trim($_POST['service_day']??'');
  $time=trim($_POST['service_time']??'');
  $desc=trim($_POST['service_desc']??'');
  if($name===''||strlen($name)>120||$day===''||strlen($day)>80||strlen($time)>80||strlen($desc)>2000){
    flash('Service name and day are required. Please check field lengths.');go('manage-services');
  }
  if($id>0){
    if(!q('SELECT id FROM services WHERE id=?',[$id])->fetch()){flash('Service not found.');go('manage-services');}
    q('UPDATE services SET name=?,day_label=?,time_label=?,description=? WHERE id=?',[$name,$day,$time,$desc,$id]);
    flash('Service updated.');
  }else{
    q('INSERT INTO services(name,day_label,time_label,description) VALUES(?,?,?,?)',[$name,$day,$time,$desc]);
    flash('Service added.');
  }
  go('manage-services');
 }
 if($a==='service_delete'){
  need_admin();$id=(int)($_POST['id']??0);
  if($id>0){q('DELETE FROM services WHERE id=?',[$id]);flash('Service deleted.');}
  go('manage-services');
 }
 if($a==='delevent'){need_admin();$deleteId=(int)($_POST['id']??0);$oldImg=(string)q('SELECT image FROM events WHERE id=?',[$deleteId])->fetchColumn();db()->beginTransaction();try{q('DELETE FROM rsvps WHERE event_id=?',[$deleteId]);q('DELETE FROM events WHERE id=?',[$deleteId]);db()->commit();}catch(Throwable $ex){db()->rollBack();throw $ex;}delete_upload($oldImg);flash('Event deleted.');go('admin-dashboard');}

 // ---- Public forms: Contact and Get Involved (visitors and members) ----
 if($a==='inquiry_submit'){
  $kind=($_POST['kind']??'')==='interest'?'interest':'contact';$back=$kind==='interest'?'involve#interest':'contact#message';
  if(trim($_POST['website']??'')!=='')go($back); // hidden spam trap: real visitors leave it empty
  $name=clip($_POST['name']??'',120);$email=strtolower(clip($_POST['email']??'',190));$phone=clip($_POST['phone']??'',40);
  $topic=clip($_POST['topic']??'',160);$msg=trim($_POST['message']??'');
  if($kind==='interest'){$ok=array_column(items('involve'),'title');if(!in_array($topic,$ok,true)){flash('Please choose how you would like to get involved.');go($back);}}
  elseif(!in_array($topic,['General question','Planning a visit','Other'],true))$topic='General question';
  if($name===''){flash('Please enter your name.');go($back);}
  if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL)){flash('Please enter a valid email address.');go($back);}
  if($email===''&&$phone===''){flash('Please give an email or a phone number so we can reply.');go($back);}
  if(mb_strlen($msg)>3000||($kind==='contact'&&mb_strlen($msg)<5)){flash($kind==='contact'?'Please write a short message (up to 3,000 characters).':'Your message is too long (up to 3,000 characters).');go($back);}
  if(time()-($_SESSION['last_inquiry']??0)<60){flash('Thank you! Please wait a minute before sending another message.');go($back);}
  $_SESSION['last_inquiry']=time();
  q('INSERT INTO inquiries(kind,user_id,name,email,phone,topic,message) VALUES(?,?,?,?,?,?,?)',[$kind,$u?(int)$u['id']:null,$name,$email,$phone,$topic,$msg]);
  $iid=(int)db()->lastInsertId();
  try{ // Notification only; the details stay in the private Admin Dashboard.
   foreach(q("SELECT email FROM users WHERE role='admin'")->fetchAll() as $ad)if(filter_var($ad['email'],FILTER_VALIDATE_EMAIL))
    send_mail($ad['email'],'UWC: New '.($kind==='interest'?'Get Involved request':'message').' #'.$iid,"Someone sent a new ".($kind==='interest'?'Get Involved request':'message')." through the UWC website.\n\nPlease sign in to the Admin Dashboard to read it:\n".rtrim(SITE_URL,'/')."/index.php?p=admin-dashboard\n");
  }catch(Throwable $mailError){error_log('UWC inquiry #'.$iid.': admin email notification failed.');}
  flash($kind==='interest'?'Thank you! A church leader will get in touch with you soon.':'Thank you! Your message was sent to the church team.');go($back);
 }
 // ---- Admin: inquiries inbox ----
 if($a==='inquiry_status'){need_admin();$id=(int)($_POST['id']??0);$st=($_POST['status']??'')==='done'?'done':'new';
  q('UPDATE inquiries SET status=? WHERE id=?',[$st,$id]);flash('Message updated.');go('admin-dashboard#inbox');}
 if($a==='inquiry_delete'){need_admin();q('DELETE FROM inquiries WHERE id=?',[(int)($_POST['id']??0)]);flash('Message deleted.');go('admin-dashboard#inbox');}
 // ---- Admin: site content ----
 if($a==='settings_save'){need_admin();
  $watch=clip($_POST['watch_url']??'',300);
  if($watch!==''&&(!filter_var($watch,FILTER_VALIDATE_URL)||!preg_match('#^https?://#i',$watch))){flash('The Watch Live link must start with https://');go('manage-site#settings');}
  $mail=clip($_POST['contact_email']??'',190);
  if($mail!==''&&!filter_var($mail,FILTER_VALIDATE_EMAIL)){flash('Please enter a valid church email address.');go('manage-site#settings');}
  $vals=['about_story'=>clip($_POST['about_story']??'',6000),'mission'=>clip($_POST['mission']??'',600),'watch_url'=>$watch,
   'give_intro'=>clip($_POST['give_intro']??'',2000),'give_details'=>clip($_POST['give_details']??'',3000),'contact_email'=>$mail,'contact_phone'=>clip($_POST['contact_phone']??'',40)];
  $qr=save_image('give_qr');if($qr===false){flash('Invalid QR image. Use JPG, PNG or WEBP under 3 MB.');go('manage-site#settings');}
  if($qr!==''||!empty($_POST['rmqr'])){delete_upload(setting('give_qr'));$vals['give_qr']=$qr;}
  foreach($vals as $k=>$v)q('INSERT INTO settings(k,v) VALUES(?,?) ON DUPLICATE KEY UPDATE v=VALUES(v)',[$k,$v]);
  flash('Site details saved.');go('manage-site#settings');}
 if($a==='item_save'){need_admin();$kind=$_POST['kind']??'';$id=(int)($_POST['id']??0);
  if(!isset($KINDS[$kind]))go('manage-site');
  $t=clip($_POST['title']??'',160);$b=trim($_POST['body']??'');$so=(int)($_POST['sort_order']??0);
  if($t===''||mb_strlen($b)>3000){flash('Enter a title (up to 160 characters) and text up to 3,000 characters.');go('manage-site#'.$kind);}
  if($id>0)q('UPDATE page_items SET title=?,body=?,sort_order=? WHERE id=? AND kind=?',[$t,$b,$so,$id,$kind]);
  else q('INSERT INTO page_items(kind,title,body,sort_order) VALUES(?,?,?,?)',[$kind,$t,$b,$so]);
  flash($id?'Changes saved.':'Added.');go('manage-site#'.$kind);}
 if($a==='item_delete'){need_admin();$kind=$_POST['kind']??'';q('DELETE FROM page_items WHERE id=?',[(int)($_POST['id']??0)]);flash('Deleted.');go('manage-site#'.(isset($KINDS[$kind])?$kind:''));}
 if($a==='team_save'){need_admin();$id=(int)($_POST['id']??0);$n=clip($_POST['name']??'',120);$r=clip($_POST['role']??'',120);$so=(int)($_POST['sort_order']??0);
  if($n===''){flash('Enter the name of the team member.');go('manage-site#team');}
  $photo=$id?(string)q('SELECT photo FROM team WHERE id=?',[$id])->fetchColumn():'';
  $up=save_image('photo');if($up===false){flash('Invalid photo. Use JPG, PNG or WEBP under 3 MB.');go('manage-site#team');}
  $oldPhoto=$photo;
  if($up!=='')$photo=$up; elseif(!empty($_POST['rmphoto']))$photo='';
  if($oldPhoto!==$photo)delete_upload($oldPhoto);
  if($id>0)q('UPDATE team SET name=?,role=?,photo=?,sort_order=? WHERE id=?',[$n,$r,$photo,$so,$id]);
  else q('INSERT INTO team(name,role,photo,sort_order) VALUES(?,?,?,?)',[$n,$r,$photo,$so]);
  flash($id?'Changes saved.':'Team member added.');go('manage-site#team');}
 if($a==='team_delete'){need_admin();$tid=(int)($_POST['id']??0);delete_upload(q('SELECT photo FROM team WHERE id=?',[$tid])->fetchColumn());q('DELETE FROM team WHERE id=?',[$tid]);flash('Team member removed.');go('manage-site#team');}
}
if($p==='dashboard')go($u ? ($u['role']==='admin'?'admin-dashboard':'member-dashboard') : 'login');
if($p==='member-dashboard' && (!$u || $u['role']!=='member'))go('login');
if($p==='admin-dashboard' && (!$u || $u['role']!=='admin'))go('adminlogin');
if($p==='manage-services'||$p==='manage-site')need_admin();
if($p==='editevent'){need_admin();$edit=q('SELECT * FROM events WHERE id=?',[(int)($_GET['id']??0)])->fetch();if(!$edit)go('admin-dashboard');}
if(in_array($p,['login','register'],true)&&$u)go('member-dashboard');
if($p==='adminlogin' && $u)go('admin-dashboard');
$services=q('SELECT * FROM services ORDER BY sort_order ASC,id ASC')->fetchAll();
// Christmas cards: every event this December, loaded from the editable events table.
$christmasEvents = [];
if ($christmasMode && $p==='home') {
 $christmasEvents=q("SELECT * FROM events WHERE day BETWEEN ? AND ? ORDER BY day ASC,id ASC",[date('Y').'-12-01',date('Y').'-12-31'])->fetchAll();
}
$events=q('SELECT * FROM events WHERE day>=CURDATE() ORDER BY day')->fetchAll();
if($u&&$u['role']==='admin'&&$p==='admin-dashboard')$events=q('SELECT * FROM events ORDER BY day DESC')->fetchAll();
$going=($u&&$u['role']==='member')?array_column(q('SELECT event_id FROM rsvps WHERE user_id=?',[$u['id']])->fetchAll(),'event_id'):[];
function form($a,$extra=''){return '<input type="hidden" name="a" value="'.$a.'"><input type="hidden" name="t" value="'.csrf().'">'.$extra;}
function evcard($x,$rs,$back){global $going,$u;$on=in_array($x['id'],$going);
 $eligible=!$u||$u['role']==='admin'||for_all($x['ministry'])||$x['ministry']===$u['ministry'];
 $upcoming=$x['day']>=date('Y-m-d');$t=strtotime($x['day']);
 $h='<article class="card ev">'.($x['image']?'<img class="cover" src="uploads/'.e($x['image']).'" alt="">':'').'<div class="date">'.date('j',$t).'<small>'.date('M',$t).'</small></div><h3>'.e($x['title']).'</h3><p class="meta">'.e($x['time']).' · '.e($x['place']).'</p><p style="margin:0 0 12px">'.nl2br(e($x['descr'])).'</p><span class="tag">For: '.e(for_all($x['ministry'])?'All Members':$x['ministry']).'</span><div class="acts">';
 if($rs && $u && $u['role']==='member' && $eligible && $upcoming)$h.='<form method="post">'.form('rsvp','<input type="hidden" name="id" value="'.$x['id'].'"><input type="hidden" name="back" value="'.$back.'">').'<button class="btn '.($on?'ghost':'').'">'.($on?'Going ✓':'I’m Going').'</button></form>';
 if($u&&$u['role']==='admin'&&$back==='admin-dashboard')$h.='<a class="btn ghost" href="index.php?p=editevent&id='.$x['id'].'">Edit</a><form method="post" onsubmit="return confirm(\'Delete this event?\')">'.form('delevent','<input type="hidden" name="id" value="'.$x['id'].'">').'<button class="btn ghost">Delete</button></form>';
 return $h.'</div></article>';}
function eventform($x){$v=function($k,$d='')use($x){return e($x[$k]??$d);};
 $h='<div class="panel" style="margin-bottom:20px"><h3>'.($x?'Edit Event':'Add Event').'</h3><form method="post" enctype="multipart/form-data">'.form('event',$x?'<input type="hidden" name="id" value="'.$x['id'].'">':'').'<label>Name<input name="title" required value="'.$v('title').'"></label><div class="uwc-two"><div><label>Date<input name="day" type="date" required value="'.$v('day').'"></label></div><div><label>Time<input name="time" type="time" value="'.e($x?date('H:i',strtotime($x['time'])):'18:00').'"></label></div></div><label>Venue<input name="place" value="'.$v('place','Main Sanctuary').'"></label><label>For<select name="ministry">';
 foreach(['All'=>'All Members','Music'=>'Music','Youth'=>'Youth','Kids'=>'Kids'] as $m=>$lb)$h.='<option value="'.$m.'"'.((($x['ministry']??'All')===$m||($m==='All'&&for_all($x['ministry']??'')))?' selected':'').'>'.$lb.'</option>';
 return $h.'</select></label><label>Description<textarea name="descr">'.$v('descr').'</textarea></label><label>Image (optional)<input name="image" type="file" accept="image/*"></label>'.($x&&$x['image']?'<label style="font-weight:400"><input type="checkbox" name="rmimg" value="1" style="width:auto"> Remove current image</label>':'').'<button class="btn" style="margin-top:14px">'.($x?'Save Changes':'Post Event').'</button>'.($x?' <a class="btn ghost" href="index.php?p=admin-dashboard">Cancel</a>':'').'</form></div>';}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Urdaneta Worship Center</title><link rel="icon" href="assets/logo.webp">
<link href="https://fonts.googleapis.com/css2?family=Fraunces:opsz,wght@9..144,500;9..144,700&family=Figtree:wght@400;500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/style.css"></head><body class="<?= $christmasMode ? 'christmas-mode' : '' ?>">
<?php // Service times bar on every page, built from the editable services table.
$times=array_map(fn($s)=>trim($s['day_label'].' '.$s['time_label']).' · '.$s['name'],array_slice($services,0,3));
$watch=setting('watch_url'); ?>
<div class="uwc-topbar"><div class="wrap"><span class="uwc-topbar-times"><?php if($times){ ?><b>Service Times:</b> <?=e(implode('  |  ',$times))?><?php }else{ ?>Urdaneta Worship Center · Bolaoen, Urdaneta City<?php } ?></span><?php if($watch){ ?><a href="<?=e($watch)?>" target="_blank" rel="noopener noreferrer"><span class="uwc-live-dot" aria-hidden="true"></span>Watch Live ↗</a><?php } ?></div></div>
<header><div class="wrap bar"><a class="brand" href="index.php"><img src="assets/logo.webp" alt="UWC logo">Urdaneta Worship Center</a>
<button class="menu-toggle" type="button" aria-controls="primary-nav" aria-expanded="false" aria-label="Open navigation">☰ <span>Menu</span></button>
<nav id="primary-nav"><?php foreach(['home'=>'Home','about'=>'About','services'=>'Services','events'=>'Events'] as $k=>$v)echo '<a href="index.php?p='.$k.'"'.($p===$k?' aria-current="page"':'').'>'.$v.'</a>';
$inConnect=in_array($p,['involve','contact'],true); ?>
<details class="nav-drop"><summary<?=$inConnect?' class="is-current"':''?>>Connect</summary><div class="nav-drop-menu">
<a href="index.php?p=involve"<?=$p==='involve'?' aria-current="page"':''?>>Get Involved<small>Ministries &amp; serving</small></a>
<?php if($watch){ ?><a href="<?=e($watch)?>" target="_blank" rel="noopener noreferrer">Watch Live ↗<small>Services on Facebook</small></a><?php } ?>
<a href="index.php?p=contact"<?=$p==='contact'?' aria-current="page"':''?>>Contact Us<small>Questions &amp; first visits</small></a>
</div></details>
<a href="index.php?p=give"<?=$p==='give'?' aria-current="page"':''?>>Give</a>
<?php
// Keep the private admin entry free of member-authentication links.
// Permission checks remain server-side and use the role-specific session.
if (uwc_is_admin_request()) {
    if ($u && $u['role'] === 'admin') {
        echo '<a class="btn" href="index.php?p=admin-dashboard">Admin Dashboard</a>';
    }
} elseif ($u && $u['role'] === 'member') {
    echo '<a class="btn" href="index.php?p=member-dashboard">My Dashboard</a>';
} else {
    echo '<a href="index.php?p=login">Member Login</a>';
}
?></nav></div></header>
<main>
<?php if($christmasMode && $p==='home'){ ?>
<div class="christmas-ribbon" role="note"><span aria-hidden="true">✦</span> A season of hope, love & togetherness <span aria-hidden="true">✦</span></div>
<?php } ?>
<?php if($f=flash())echo '<div class="wrap"><div class="ok">'.e($f).'</div></div>';
if($p==='home'){ ?>
<div class="hero"><div class="wrap"><div><span class="rule"></span>
<?php if($christmasMode){ ?>
<p class="christmas-eyebrow">URDANETA WORSHIP CENTER · CHRISTMAS SEASON</p>
<h1>Hope is here<span class="christmas-dot">.</span></h1>
<p>This Christmas, join us in celebrating hope, love, and faith. You belong here.</p>
<?php }else{ ?>
<h1>Feels like home.</h1><p>A faith community in Urdaneta. Whether it is your first visit or your hundredth, you are welcome here.</p>
<?php } ?><a class="btn on" href="index.php?p=about#visit">Plan Your Visit</a> <a class="btn ghost" style="color:#fff;border-color:rgba(255,255,255,.6)" href="index.php?p=<?=$u?($u['role']==='admin'?'admin-dashboard':'member-dashboard'):'register'?>"><?=$u?'Go to Dashboard':'Create Account'?></a></div>
<div class="next"><h3>UWC Services</h3><?php if($services){$featured=$services[0];?><p><b><?=e($featured['name'])?></b></p><p><?=e($featured['day_label'])?><?=!empty($featured['time_label'])?' · '.e($featured['time_label']):''?></p><p style="opacity:.85;font-size:14px;margin-top:10px"><?=e($featured['description'])?></p><?php }else{?><p>The latest church service schedules will be posted here.</p><?php }?></div></div></div>
<?php if($christmasMode){ ?>
<section class="xmas-feature" id="christmas-uwc" aria-labelledby="xmas-heading">
 <div class="wrap">
  <div class="xmas-feature-heading"><span class="xmas-kicker">DECEMBER <?=date('Y')?> · URDANETA WORSHIP CENTER</span><h2 id="xmas-heading">Christmas at UWC</h2><p>Special gatherings this Christmas — together in faith and gratitude.</p></div>
  <?php if(date('Y')==='2026'){ // this poster lists the 2026 dates; replace the image for later years ?><a href="index.php?p=events" class="xmas-poster-link" aria-label="See all UWC events"><img class="xmas-poster" src="assets/christmas-at-uwc.webp" alt="Christmas at UWC poster: December 12, 19, 20, 24 and 27, 2026" width="1958" height="745"></a><?php } ?>
  <div class="xmas-events-heading"><h3>Christmas Activities</h3><?php if($u&&$u['role']==='admin'){ ?><span>Admins can edit these in the Admin Dashboard.</span><?php } ?></div>
  <?php if($christmasEvents){ ?>
   <div class="grid xmas-event-grid"><?php foreach($christmasEvents as $x) echo evcard($x,(bool)$u,'events'); ?></div>
  <?php }else{ ?>
   <p class="xmas-empty">Christmas activities will be posted here soon. <a href="index.php?p=events">See all events</a>.</p>
  <?php } ?>
 </div>
</section>
<?php } ?>
<section><div class="wrap"><h2>Upcoming Events</h2><p class="sub"><?=$u?'See what\'s coming up at UWC.':'Log in to RSVP and get email reminders.'?></p><div class="grid"><?php foreach(array_slice($events,0,3) as $x)echo evcard($x,false,'');if(!$events)echo '<p class="empty">No upcoming events yet. Please check back soon.</p>'; ?></div></div></section>
<section class="visit-uwc" id="visit-us" aria-labelledby="visit-heading">
  <div class="wrap visit-uwc-inner">
    <div><p class="visit-eyebrow">VISIT US</p><h2 id="visit-heading">We'd love to see you.</h2>
      <p>Join us at Urdaneta Worship Center.</p>
      <address>Bolaoen, Urdaneta City, Pangasinan 2428, Philippines</address>
      <div class="uwc-connect-actions">
        <a class="btn visit-directions" href="https://maps.app.goo.gl/9DkFo5q7Xieoqymn7" target="_blank" rel="noopener noreferrer" aria-label="Get directions to Urdaneta Worship Center on Google Maps">Get Directions ↗</a>
        <a class="btn ghost uwc-fb-link" href="https://www.facebook.com/u.worshipcenter" target="_blank" rel="noopener noreferrer" aria-label="Visit Urdaneta Worship Center official Facebook page"><svg aria-hidden="true" focusable="false" viewBox="0 0 24 24" width="18" height="18" fill="currentColor"><path d="M22 12a10 10 0 1 0-11.563 9.876v-6.988H7.898V12h2.539V9.797c0-2.507 1.492-3.891 3.777-3.891 1.094 0 2.238.195 2.238.195v2.461h-1.261c-1.243 0-1.63.772-1.63 1.562V12h2.773l-.443 2.888h-2.33v6.988A10.001 10.001 0 0 0 22 12Z"/></svg> Follow us on Facebook</a>
      </div>
    </div>
    <div class="visit-place" aria-hidden="true"><span>📍</span><strong>Urdaneta Worship Center</strong><small>Bolaoen · Urdaneta City</small></div>
  </div>
</section>
<?php } elseif($p==='about'){ $story=setting('about_story');$mission=setting('mission');$values=items('value');$beliefs=items('belief');$faqs=items('faq');$team=q('SELECT * FROM team ORDER BY sort_order,id')->fetchAll();$isAd=$u&&$u['role']==='admin'; ?>
<div class="uwc-page-hero"><div class="wrap"><p class="uwc-kicker">ABOUT US</p><h1>About Urdaneta Worship Center</h1><p><?=$mission!==''?e($mission):'A faith community in Bolaoen, Urdaneta City. Whether it is your first visit or your hundredth, you are welcome here.'?></p>
<div class="uwc-page-links"><a href="#visit">Plan Your Visit</a><?php if($values){?><a href="#values">Core Values</a><?php } if($beliefs){?><a href="#beliefs">What We Believe</a><?php } if($team){?><a href="#team">Our Team</a><?php } ?></div></div></div>
<?php if($story!==''||$isAd){ ?>
<section><div class="wrap uwc-story"><div><p class="uwc-kicker">OUR STORY</p><h2>How it started</h2></div><div><?php if($story!==''){ ?><div class="uwc-prose"><?=nl2br(e($story))?></div><?php }else{ ?><p class="uwc-admin-hint">Visitors can't see this section yet. Add the church's story in <a href="index.php?p=manage-site#settings">Site Content</a>.</p><?php } ?></div></div></section>
<?php } ?>
<section class="alt" id="visit"><div class="wrap"><p class="uwc-kicker">PLAN YOUR VISIT</p><h2>We'd love to see you.</h2><p class="sub">Here's what to know before your first Sunday at UWC.</p>
 <div class="uwc-visit-grid">
  <div class="panel"><h3>Service Times</h3><?php if($services){ foreach($services as $s){ ?><div class="uwc-time-row"><b><?=e($s['day_label'])?><?=$s['time_label']!==''?' · '.e($s['time_label']):''?></b><span><?=e($s['name'])?></span></div><?php } }else{ ?><p class="meta">The service schedule will be posted soon.</p><?php } ?><a class="btn ghost" href="index.php?p=services" style="margin-top:14px">All Services</a></div>
  <div class="panel"><h3>Location</h3><address class="uwc-address">Urdaneta Worship Center<br>Bolaoen, Urdaneta City,<br>Pangasinan 2428, Philippines</address><div class="uwc-connect-actions"><a class="btn" href="https://maps.app.goo.gl/9DkFo5q7Xieoqymn7" target="_blank" rel="noopener noreferrer">Get Directions ↗</a><a class="btn ghost" href="index.php?p=contact">Ask a Question</a></div></div>
 </div>
 <?php if($faqs){ ?><h3 class="uwc-sub-h">Frequently Asked Questions</h3><div class="uwc-faq"><?php foreach($faqs as $f){ ?><details><summary><?=e($f['title'])?></summary><p><?=nl2br(e($f['body']))?></p></details><?php } ?></div><?php } ?>
</div></section>
<?php if($values||$isAd){ ?>
<section id="values"><div class="wrap"><p class="uwc-kicker">WHAT WE VALUE</p><h2>Our Core Values</h2>
<?php if($values){ ?><div class="grid uwc-numbered"><?php foreach($values as $i=>$x){ ?><article class="card"><span class="uwc-num"><?=str_pad((string)($i+1),2,'0',STR_PAD_LEFT)?></span><h3><?=e($x['title'])?></h3><p class="meta" style="margin:0"><?=nl2br(e($x['body']))?></p></article><?php } ?></div><?php }else{ ?><p class="uwc-admin-hint">Visitors can't see this section yet. Add core values in <a href="index.php?p=manage-site#value">Site Content</a>.</p><?php } ?>
</div></section>
<?php } if($beliefs||$isAd){ ?>
<section class="alt" id="beliefs"><div class="wrap"><p class="uwc-kicker">OUR FAITH</p><h2>What We Believe</h2>
<?php if($beliefs){ ?><div class="uwc-faq uwc-beliefs"><?php foreach($beliefs as $x){ ?><details><summary><?=e($x['title'])?></summary><p><?=nl2br(e($x['body']))?></p></details><?php } ?></div><?php }else{ ?><p class="uwc-admin-hint">Visitors can't see this section yet. Add your statement of faith in <a href="index.php?p=manage-site#belief">Site Content</a>.</p><?php } ?>
</div></section>
<?php } if($team||$isAd){ ?>
<section id="team"><div class="wrap"><p class="uwc-kicker">MEET THE TEAM</p><h2>Our Pastors &amp; Leaders</h2>
<?php if($team){ ?><div class="uwc-team"><?php foreach($team as $m){ $ini=implode('',array_map(fn($w)=>mb_substr($w,0,1),array_slice(preg_split('/\s+/',trim($m['name'])),0,2))); ?><article class="uwc-person"><?=$m['photo']?'<img src="uploads/'.e($m['photo']).'" alt="Photo of '.e($m['name']).'" loading="lazy">':'<span class="uwc-initials" aria-hidden="true">'.e(mb_strtoupper($ini)).'</span>'?><h3><?=e($m['name'])?></h3><p><?=e($m['role'])?></p></article><?php } ?></div><?php }else{ ?><p class="uwc-admin-hint">Visitors can't see this section yet. Add pastors and leaders in <a href="index.php?p=manage-site#team">Site Content</a>.</p><?php } ?>
</div></section>
<?php } ?>
<section class="uwc-cta"><div class="wrap"><div><h2>Find your place at UWC.</h2><p>Join a ministry, serve on Sundays, or simply come and worship with us.</p></div><div class="uwc-connect-actions"><a class="btn on" href="index.php?p=involve">Get Involved</a><a class="btn uwc-btn-outline" href="index.php?p=contact">Contact Us</a></div></div></section>

<?php } elseif($p==='involve'){ $inv=items('involve');$pick=(int)($_GET['topic']??0);$pickTitle='';foreach($inv as $x)if((int)$x['id']===$pick)$pickTitle=$x['title']; ?>
<div class="uwc-page-hero"><div class="wrap"><p class="uwc-kicker">GET INVOLVED</p><h1>Find your place to belong and serve.</h1><p>Church is better together. Pick a ministry below and tell us you're interested — a church leader will reach out to you.</p></div></div>
<section><div class="wrap">
 <div class="uwc-steps"><div><span>1</span><b>Come &amp; worship</b><small><a href="index.php?p=services">See service times</a></small></div><div><span>2</span><b>Create an account</b><small><?=$u?'You\'re signed in ✓':'<a href="index.php?p=register">Register as a member</a>'?></small></div><div><span>3</span><b>Join a ministry</b><small><a href="#interest">Tell us you're interested</a></small></div></div>
 <?php if($inv){ ?><div class="grid uwc-involve-grid"><?php foreach($inv as $x){ ?><article class="card"><h3><?=e($x['title'])?></h3><p class="meta"><?=nl2br(e($x['body']))?></p><div class="acts"><a class="btn ghost" href="index.php?p=involve&amp;topic=<?=(int)$x['id']?>#interest">I'm Interested</a></div></article><?php } ?></div><?php }else{ ?><p class="empty">Ministry details will be posted here soon.</p><?php } ?>
</div></section>
<?php if($inv){ ?>
<section class="alt" id="interest"><div class="wrap uwc-form-wrap"><div><p class="uwc-kicker">LET'S TALK</p><h2>I'd like to get involved</h2><p class="sub">Send this form and a church leader will contact you. You don't need an account.</p></div>
<form method="post" class="panel uwc-public-form"><?=form('inquiry_submit','<input type="hidden" name="kind" value="interest">')?>
 <label for="i-topic">I'm interested in</label><select id="i-topic" name="topic" required><option value="">Choose one…</option><?php foreach($inv as $x)echo '<option'.($x['title']===$pickTitle?' selected':'').'>'.e($x['title']).'</option>'; ?></select>
 <label for="i-name">Your name</label><input id="i-name" name="name" maxlength="120" required value="<?=e($u['name']??'')?>" autocomplete="name">
 <div class="uwc-two"><div><label for="i-email">Email</label><input id="i-email" name="email" type="email" maxlength="190" value="<?=e($u['email']??'')?>" autocomplete="email"></div><div><label for="i-phone">Mobile number</label><input id="i-phone" name="phone" maxlength="40" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX"></div></div>
 <p class="meta" style="margin:6px 0 0">Give at least one: email or mobile number.</p>
 <label for="i-msg">Anything you'd like us to know? <span class="meta">(optional)</span></label><textarea id="i-msg" name="message" maxlength="3000" rows="4"></textarea>
 <div class="uwc-hp" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
 <button class="btn" type="submit" style="margin-top:16px">Send</button></form>
</div></section>
<?php } ?>

<?php } elseif($p==='give'){ $gi=setting('give_intro');$gd=setting('give_details');$gq=setting('give_qr');$isAd=$u&&$u['role']==='admin'; ?>
<div class="uwc-page-hero"><div class="wrap"><p class="uwc-kicker">GIVE</p><h1>Give joyfully.</h1><p>“Let each man give according as he has determined in his heart; not grudgingly, or under compulsion; for God loves a cheerful giver.” — 2 Corinthians 9:7 (WEB)</p></div></div>
<section><div class="wrap uwc-give">
 <div><h2>Ways to Give</h2><?php if($gi!==''){ ?><p class="sub"><?=nl2br(e($gi))?></p><?php } ?>
  <?php if($gd!==''){ ?><div class="panel uwc-give-details"><h3>Giving Details</h3><div class="uwc-prose"><?=nl2br(e($gd))?></div></div><?php }elseif(!$gq){ ?><div class="panel"><p class="meta" style="margin:0">For online giving details, please <a href="index.php?p=contact">contact the church team</a>.</p><?php if($isAd){ ?><p class="uwc-admin-hint" style="margin-top:12px">Add GCash or bank details and a QR code in <a href="index.php?p=manage-site#settings">Site Content</a>.</p><?php } ?></div><?php } ?>
  <p class="meta" style="margin-top:16px">Questions about giving? <a href="index.php?p=contact">Send us a message</a>.</p>
 </div>
 <?php if($gq){ ?><figure class="panel uwc-qr"><img src="uploads/<?=e($gq)?>" alt="QR code for giving to Urdaneta Worship Center"><figcaption>Scan to give</figcaption></figure><?php } ?>
</div></section>

<?php } elseif($p==='contact'){ $cEmail=setting('contact_email');$cPhone=setting('contact_phone');$watch=setting('watch_url'); ?>
<div class="uwc-page-hero"><div class="wrap"><p class="uwc-kicker">CONTACT US</p><h1>We're here for you.</h1><p>Have a question, planning your first visit, or need someone to talk to? Send us a message.</p></div></div>
<section id="message"><div class="wrap uwc-form-wrap">
 <div class="panel uwc-contact-card"><h3>Urdaneta Worship Center</h3>
  <div class="uwc-contact-line"><span aria-hidden="true">📍</span><div>Bolaoen, Urdaneta City,<br>Pangasinan 2428, Philippines<br><a href="https://maps.app.goo.gl/9DkFo5q7Xieoqymn7" target="_blank" rel="noopener noreferrer">Get Directions ↗</a></div></div>
  <?php if($cEmail){ ?><div class="uwc-contact-line"><span aria-hidden="true">✉</span><a href="mailto:<?=e($cEmail)?>"><?=e($cEmail)?></a></div><?php } ?>
  <?php if($cPhone){ ?><div class="uwc-contact-line"><span aria-hidden="true">☎</span><a href="tel:<?=e(preg_replace('/[^0-9+]/','',$cPhone))?>"><?=e($cPhone)?></a></div><?php } ?>
  <div class="uwc-contact-line"><span aria-hidden="true">f</span><a href="https://www.facebook.com/u.worshipcenter" target="_blank" rel="noopener noreferrer">facebook.com/u.worshipcenter ↗</a></div>
  <?php if($services){ ?><h4 style="margin:20px 0 6px">Service Times</h4><?php foreach($services as $s){ ?><div class="uwc-time-row"><b><?=e($s['day_label'])?><?=$s['time_label']!==''?' · '.e($s['time_label']):''?></b><span><?=e($s['name'])?></span></div><?php } } ?>
  <?php if($u && $u['role']==='member'){ ?><p class="meta" style="margin-top:18px">Need prayer? <a href="index.php?p=member-dashboard#prayer-request">Send a private prayer request</a>.</p><?php } ?>
 </div>
 <form method="post" class="panel uwc-public-form"><h3>Send a Message</h3><?=form('inquiry_submit','<input type="hidden" name="kind" value="contact">')?>
  <label for="c-topic">Topic</label><select id="c-topic" name="topic"><?php foreach(['General question','Planning a visit','Other'] as $t)echo '<option>'.$t.'</option>'; ?></select>
  <label for="c-name">Your name</label><input id="c-name" name="name" maxlength="120" required value="<?=e($u['name']??'')?>" autocomplete="name">
  <div class="uwc-two"><div><label for="c-email">Email</label><input id="c-email" name="email" type="email" maxlength="190" value="<?=e($u['email']??'')?>" autocomplete="email"></div><div><label for="c-phone">Mobile number</label><input id="c-phone" name="phone" maxlength="40" inputmode="tel" autocomplete="tel" placeholder="09XX XXX XXXX"></div></div>
  <p class="meta" style="margin:6px 0 0">Give at least one: email or mobile number.</p>
  <label for="c-msg">Message</label><textarea id="c-msg" name="message" minlength="5" maxlength="3000" rows="5" required></textarea>
  <div class="uwc-hp" aria-hidden="true"><label>Leave this empty<input name="website" tabindex="-1" autocomplete="off"></label></div>
  <button class="btn" type="submit" style="margin-top:16px">Send Message</button>
 </form>
</div></section>

<?php } elseif($p==='manage-site'){ $team=q('SELECT * FROM team ORDER BY sort_order,id')->fetchAll(); $gq=setting('give_qr'); ?>
<div class="wrap" style="padding:40px 20px 56px">
 <div class="row" style="margin-bottom:16px"><div><h1>Site Content</h1><p class="sub" style="margin-bottom:0">Edit the About, Give, Contact and Get Involved pages. Changes show on the website right away.</p></div><a class="btn ghost" href="index.php?p=admin-dashboard">Back to Dashboard</a></div>
 <div class="uwc-chips"><a href="#settings">Church Details</a><?php foreach($KINDS as $k=>$lb)echo '<a href="#'.$k.'">'.e($lb).'</a>'; ?><a href="#team">Team</a></div>
 <form method="post" enctype="multipart/form-data" class="panel uwc-admin-block" id="settings"><h3>Church Details</h3><?=form('settings_save')?>
  <label>Mission statement <span class="meta">(short, shown at the top of the About page)</span><input name="mission" maxlength="600" value="<?=e(setting('mission'))?>"></label>
  <label>Our Story <span class="meta">(About page)</span><textarea name="about_story" maxlength="6000" rows="6"><?=e(setting('about_story'))?></textarea></label>
  <label>Watch Live link <span class="meta">(Facebook page or YouTube channel)</span><input name="watch_url" type="url" maxlength="300" value="<?=e(setting('watch_url'))?>" placeholder="https://www.facebook.com/u.worshipcenter"></label>
  <div class="uwc-two"><div><label>Church email<input name="contact_email" type="email" maxlength="190" value="<?=e(setting('contact_email'))?>"></label></div><div><label>Church phone<input name="contact_phone" maxlength="40" value="<?=e(setting('contact_phone'))?>"></label></div></div>
  <label>Give page introduction<textarea name="give_intro" maxlength="2000" rows="3"><?=e(setting('give_intro'))?></textarea></label>
  <label>Giving details <span class="meta">(e.g. GCash name and number, bank account name)</span><textarea name="give_details" maxlength="3000" rows="4"><?=e(setting('give_details'))?></textarea></label>
  <label for="give-qr">Giving QR code <span class="meta">(optional image)</span></label><?php if($gq){ ?><img src="uploads/<?=e($gq)?>" alt="Current QR code" class="uwc-thumb"><label style="font-weight:400"><input type="checkbox" name="rmqr" value="1" style="width:auto"> Remove current QR code</label><?php } ?><input id="give-qr" name="give_qr" type="file" accept="image/jpeg,image/png,image/webp">
  <button class="btn" type="submit" style="margin-top:16px">Save Church Details</button></form>
 <?php foreach($KINDS as $kind=>$label){ $rows=items($kind); ?>
 <div class="panel uwc-admin-block" id="<?=$kind?>"><h3><?=e($label)?></h3><p class="meta"><?=['value'=>'Shown on the About page. Leave empty to hide the section.','belief'=>'Your statement of faith on the About page. Leave empty to hide the section.','faq'=>'Questions first-time visitors ask, shown under Plan Your Visit.','involve'=>'Cards on the Get Involved page. Visitors pick one of these in the interest form.'][$kind]?></p>
  <?php foreach($rows as $x){ ?><div class="uwc-item-edit"><form method="post"><?=form('item_save','<input type="hidden" name="kind" value="'.$kind.'"><input type="hidden" name="id" value="'.(int)$x['id'].'">')?><div class="uwc-item-fields"><div><label>Title<input name="title" maxlength="160" required value="<?=e($x['title'])?>"></label></div><div><label>Order<input name="sort_order" type="number" value="<?=(int)$x['sort_order']?>"></label></div></div><label>Text<textarea name="body" maxlength="3000" rows="3"><?=e($x['body'])?></textarea></label><button class="btn" type="submit">Save</button></form><form method="post" onsubmit="return confirm('Delete this item?')"><?=form('item_delete','<input type="hidden" name="kind" value="'.$kind.'"><input type="hidden" name="id" value="'.(int)$x['id'].'">')?><button class="btn ghost" type="submit">Delete</button></form></div><?php } ?>
  <details class="uwc-add"><summary>+ Add new</summary><form method="post"><?=form('item_save','<input type="hidden" name="kind" value="'.$kind.'">')?><div class="uwc-item-fields"><div><label>Title<input name="title" maxlength="160" required></label></div><div><label>Order<input name="sort_order" type="number" value="<?=count($rows)+1?>"></label></div></div><label>Text<textarea name="body" maxlength="3000" rows="3"></textarea></label><button class="btn" type="submit">Add</button></form></details>
 </div>
 <?php } ?>
 <div class="panel uwc-admin-block" id="team"><h3>Team</h3><p class="meta">Pastors and leaders on the About page. Leave empty to hide the section.</p>
  <?php foreach($team as $m){ ?><div class="uwc-item-edit"><form method="post" enctype="multipart/form-data"><?=form('team_save','<input type="hidden" name="id" value="'.(int)$m['id'].'">')?><div class="uwc-item-fields uwc-three"><div><label>Name<input name="name" maxlength="120" required value="<?=e($m['name'])?>"></label></div><div><label>Role<input name="role" maxlength="120" value="<?=e($m['role'])?>" placeholder="e.g. Senior Pastor"></label></div><div><label>Order<input name="sort_order" type="number" value="<?=(int)$m['sort_order']?>"></label></div></div><label for="photo-<?=(int)$m['id']?>">Photo <span class="meta">(optional)</span></label><?php if($m['photo']){ ?><img src="uploads/<?=e($m['photo'])?>" alt="" class="uwc-thumb uwc-thumb-round"><label style="font-weight:400"><input type="checkbox" name="rmphoto" value="1" style="width:auto"> Remove photo</label><?php } ?><input id="photo-<?=(int)$m['id']?>" name="photo" type="file" accept="image/jpeg,image/png,image/webp"><button class="btn" type="submit" style="margin-top:12px">Save</button></form><form method="post" onsubmit="return confirm('Remove this team member?')"><?=form('team_delete','<input type="hidden" name="id" value="'.(int)$m['id'].'">')?><button class="btn ghost" type="submit">Remove</button></form></div><?php } ?>
  <details class="uwc-add"<?=$team?'':' open'?>><summary>+ Add team member</summary><form method="post" enctype="multipart/form-data"><?=form('team_save')?><div class="uwc-item-fields uwc-three"><div><label>Name<input name="name" maxlength="120" required></label></div><div><label>Role<input name="role" maxlength="120" placeholder="e.g. Senior Pastor"></label></div><div><label>Order<input name="sort_order" type="number" value="<?=count($team)+1?>"></label></div></div><label>Photo <span class="meta">(optional)</span><input name="photo" type="file" accept="image/jpeg,image/png,image/webp"></label><button class="btn" type="submit" style="margin-top:12px">Add</button></form></details>
 </div>
</div>
<?php } elseif($p==='services'){ ?>
<div class="wrap page-h"><h1 style="font-size:clamp(34px,5vw,52px)">Services</h1><p class="sub">Official worship schedule of Urdaneta Worship Center.</p></div><div class="wrap" style="padding-bottom:56px"><div class="list"><?php foreach($services as $s){?><div class="card svc"><div><b><?=e($s['day_label'])?></b><div class="meta" style="margin:0"><?=e($s['time_label'])?></div></div><div><h3 style="font-size:19px"><?=e($s['name'])?></h3><p style="margin:0;color:var(--muted)"><?=nl2br(e($s['description']))?></p></div></div><?php } if(!$services){?><p class="empty">No church service schedule has been posted yet.</p><?php }?></div></div>
<?php } elseif($p==='events'){ ?>
<div class="wrap page-h"><h1 style="font-size:clamp(34px,5vw,52px)">Events</h1><p class="sub"><?=$u?'Select I’m Going to let the church know you plan to attend.':'Log in to RSVP.'?></p></div><div class="wrap" style="padding-bottom:56px"><div class="event-finder"><label for="event-search">Search Events</label><input id="event-search" type="search" placeholder="Name, venue, ministry…" autocomplete="off" aria-controls="event-results"><span id="event-search-status" role="status" aria-live="polite"></span></div><div class="grid" id="event-results"><?php foreach($events as $x)echo evcard($x,(bool)$u,'events'); if(!$events)echo '<p class="empty">No upcoming events have been posted yet.</p>'; ?></div></div>
<?php } elseif(in_array($p,['login','adminlogin','register'],true)){ $up=$p==='register'; $adminLogin=$p==='adminlogin'; ?>
<div class="auth"><h1 style="font-size:34px;margin-bottom:16px"><?=$up?'Create a Member Account':($adminLogin?'Admin Login':'Member Login')?></h1>
<p class="meta" style="margin-bottom:14px"><?=$adminLogin?'For authorized church administrators only.':($up?'Join UWC as a member. Public registration creates member accounts only.':'Sign in to view church activities, announcements, and RSVPs.')?></p>
<?php if(!$adminLogin){ ?><div class="auth-switch"><a href="index.php?p=login" class="active">Member Login</a><a href="index.php?p=register">Create Account</a></div><?php } ?>
<?php if(!$adminLogin){ ?><p class="meta">No member account yet? <a href="index.php?p=register">Register here</a>.</p><?php } ?>
<form method="post" action="<?=$adminLogin?'admin.php':($up?'index.php?p=register':'index.php?p=login')?>"><?=form($up?'register':($adminLogin?'adminlogin':'login'))?>
<?php if($up){ ?><label>Full Name<input name="name" required value="<?=e($_POST['name']??'')?>"></label><label>Ministry<select name="ministry" required><?php foreach($MIN as $m){ $selected=(($_POST['ministry']??'None')===$m)?' selected':''; $label=$m==='None'?'None – Attender / Member':$m; echo '<option value="'.e($m).'"'.$selected.'>'.e($label).'</option>'; } ?></select></label><p class="meta" style="margin:6px 0 12px">Select None if you have not joined a ministry. You can still register as a church member.</p><?php } ?>
<label>Email<input name="email" type="email" required value="<?=e($_POST['email']??'')?>"></label><label>Password<input name="pw" type="password" required minlength="8" autocomplete="<?=$up?'new-password':'current-password'?>"></label>
<p class="err" role="alert"><?=e($err)?></p><button class="btn" style="width:100%">Continue</button></form></div>
<?php } elseif($p==='manage-services'){ ?>
<div class="wrap" style="padding:40px 20px 56px">
 <div class="row" style="margin-bottom:20px"><div><h1>Manage Church Services</h1><p class="sub">Manage only the actual services held at your church.</p></div><a class="btn ghost" href="index.php?p=admin-dashboard">Back to Dashboard</a></div>
 <div class="panel" style="margin-bottom:20px"><h3>Add Service</h3>
  <form method="post"><?=form('service_save')?><div class="service-fields"><div><label>Service Name<input name="service_name" maxlength="120" placeholder="e.g. Sunday Worship" required></label></div><div><label>Day / Schedule<input name="service_day" maxlength="80" placeholder="e.g. Sunday" required></label></div><div><label>Time<input name="service_time" maxlength="80" value="9:00 AM" placeholder="9:00 AM"></label></div></div><label>Description<textarea name="service_desc" maxlength="2000" placeholder="Optional details"></textarea></label><button class="btn" type="submit">Add Service</button></form>
 </div>
 <h2>Current Services</h2>
 <?php if(!$services){?><p class="empty">No services yet. Add your first service above.</p><?php } ?>
 <div class="service-management-grid"><?php foreach($services as $s){?><div class="panel"><form method="post"><?=form('service_save','<input type="hidden" name="id" value="'.(int)$s['id'].'">')?><div class="service-fields"><div><label>Name<input name="service_name" maxlength="120" value="<?=e($s['name'])?>" required></label></div><div><label>Day / Schedule<input name="service_day" maxlength="80" value="<?=e($s['day_label'])?>" required></label></div><div><label>Time<input name="service_time" maxlength="80" value="<?=e($s['time_label'])?>"></label></div></div><label>Description<textarea name="service_desc" maxlength="2000"><?=e($s['description'])?></textarea></label><button class="btn" type="submit">Save Changes</button></form><form method="post" onsubmit="return confirm('Are you sure you want to delete this service?')" style="margin-top:10px"><?=form('service_delete','<input type="hidden" name="id" value="'.(int)$s['id'].'">')?><button class="btn ghost" type="submit">Delete Service</button></form></div><?php }?></div>
</div>
<?php } elseif($p==='editevent'){ ?>
<div class="wrap" style="padding:40px 20px;max-width:640px"><?=eventform($edit)?></div>
<?php } elseif(in_array($p,['member-dashboard','admin-dashboard'],true)){ $ad=$u['role']==='admin';
 $prayers=$ad
   ? q('SELECT pr.id,pr.title,pr.message,pr.status,pr.created_at,us.name AS member_name FROM prayer_requests pr JOIN users us ON us.id=pr.user_id ORDER BY (pr.status=\'new\') DESC,pr.created_at DESC LIMIT 50')->fetchAll()
   : q('SELECT id,title,message,status,created_at FROM prayer_requests WHERE user_id=? ORDER BY created_at DESC LIMIT 20',[(int)$u['id']])->fetchAll();
 $anns=$ad?q('SELECT * FROM announcements ORDER BY id DESC LIMIT 10')->fetchAll():q("SELECT * FROM announcements WHERE audience IN ('All',?) ORDER BY id DESC LIMIT 10",[$u['ministry']])->fetchAll(); ?>
<div class="wrap" style="padding:40px 20px 56px"><div class="row" style="margin-bottom:20px"><div><h1 style="font-size:clamp(30px,5vw,44px)">Hello, <?=e(explode(' ',$u['name'])[0])?></h1><p class="meta"><?=$ad?'Admin':e(member_classification($u['ministry']))?> · <?=e($u['email'])?></p></div><form method="post"><?=form('logout')?><button class="btn ghost">Log Out</button></form></div>
<?php if(!$ad){ ?>
<div class="uwc-member-welcome">
 <div><span class="uwc-eyebrow">MEMBER SPACE</span><h2>Your Church Community</h2><p>Stay connected, explore upcoming gatherings, and share prayer requests with our church team.</p></div>
 <a class="uwc-dashboard-primary" href="#prayer-request">Send a Prayer Request <span aria-hidden="true">↗</span></a>
</div>
<div class="uwc-member-tiles">
 <a class="uwc-member-tile" href="index.php?p=events"><span aria-hidden="true">📅</span><strong>Upcoming Events</strong><small>View gatherings and RSVP</small></a>
 <a class="uwc-member-tile" href="index.php?p=services"><span aria-hidden="true">⛪</span><strong>Service Times</strong><small>Plan your next visit</small></a>
 <a class="uwc-member-tile" href="#prayer-request"><span aria-hidden="true">♡</span><strong>Prayer Requests</strong><small>Share what's on your heart</small></a>
 <a class="uwc-member-tile" href="index.php?p=involve"><span aria-hidden="true">🤝</span><strong>Get Involved</strong><small>Join a ministry or serve</small></a>
</div>
<?php } ?>
<div class="dash"><div>
<?php if($ad){ ?>
<div class="panel" style="margin-bottom:20px"><h3>Church Service Schedule</h3><p class="meta">Add, edit, or remove services to reflect UWC’s actual schedule.</p><a class="btn" href="index.php?p=manage-services">Manage Services</a></div>
<div class="panel" style="margin-bottom:20px"><h3>Website Content</h3><p class="meta">Edit the About page (story, values, beliefs, FAQs, team), Get Involved cards, Give details and contact info.</p><a class="btn" href="index.php?p=manage-site">Edit Site Content</a></div>
<div class="panel" style="margin-bottom:20px"><h3>Post an Announcement</h3><form method="post"><?=form('announce')?><label>Title<input name="title" required></label><label>Message<textarea name="body" required></textarea></label><label>Audience<select name="to"><option value="All">All Members</option><?php foreach(['Music','Youth','Kids'] as $m)echo "<option>$m</option>"; ?></select></label><button class="btn" style="margin-top:14px">Send by Email</button></form></div>
<?=eventform(null)?>
<?php } else { ?>
<section class="uwc-prayer-panel panel" id="prayer-request" aria-labelledby="prayer-heading">
  <span class="uwc-eyebrow">WE'RE HERE TO PRAY WITH YOU</span>
  <h3 id="prayer-heading">Submit a Prayer Request</h3>
  <p class="meta">Your request is private. Only authorized church administrators can read it.</p>
  <form method="post" class="uwc-prayer-form"><?=form('prayer_submit')?>
    <label for="prayer_title">Prayer Topic</label>
    <input id="prayer_title" name="prayer_title" maxlength="120" placeholder="e.g. Family, health, guidance" required>
    <label for="prayer_message">How can we pray for you?</label>
    <textarea id="prayer_message" name="prayer_message" minlength="10" maxlength="3000" rows="5" placeholder="Share your request with the UWC prayer team…" required></textarea>
    <button class="btn" type="submit">Send Prayer Request</button>
  </form>
</section>
<section class="panel uwc-prayer-history"><h3>My Prayer Requests</h3>
  <?php if(!$prayers){ ?><p class="meta">You haven't submitted a prayer request yet.</p><?php } ?>
  <?php foreach($prayers as $r){ ?>
    <article class="uwc-prayer-entry"><div class="uwc-prayer-heading"><strong><?=e($r['title'])?></strong><span class="uwc-status <?= $r['status']==='prayed_for'?'uwc-status-done':'' ?>"><?= $r['status']==='prayed_for'?'Prayed For':'Received' ?></span></div>
    <p><?=nl2br(e($r['message']))?></p><small><?=e(date('M j, Y',strtotime($r['created_at'])))?></small></article>
  <?php } ?>
</section>
<?php } ?>
<div class="panel"><h3><?=$ad?'All Events (Including Past)':'Upcoming Events'?></h3><div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))"><?php foreach($events as $x)echo evcard($x,true,$ad?'admin-dashboard':'member-dashboard'); if(!$events)echo '<p class="empty">No events yet.</p>'; ?></div></div></div>
<div><div class="panel" style="margin-bottom:20px"><h3>Announcements</h3><?php foreach($anns as $x)echo '<div class="ann"><h4>'.e($x['title']).'</h4><p class="meta" style="margin:2px 0 4px">'.date('M j',strtotime($x['created'])).' · for '.e(for_all($x['audience'])?'All Members':$x['audience']).'</p><p style="margin:0">'.nl2br(e($x['body'])).'</p></div>'; if(!$anns)echo '<p>No announcements yet.</p>'; ?></div>
<?php if($ad){ ?>
<?php $inq=q('SELECT * FROM inquiries ORDER BY (status=\'new\') DESC,created_at DESC LIMIT 50')->fetchAll();$newInq=count(array_filter($inq,fn($r)=>$r['status']==='new')); ?>
<section class="panel uwc-prayer-inbox" id="inbox" style="margin-bottom:20px"><h3>Messages &amp; Requests<?php if($newInq){ ?> <span class="uwc-status"><?=$newInq?> new</span><?php } ?></h3><p class="meta">From the Contact and Get Involved pages. Please reply by email or phone.</p>
 <?php if(!$inq){ ?><p class="meta">No messages yet.</p><?php } ?>
 <?php foreach($inq as $r){ ?><article class="uwc-prayer-entry"><div class="uwc-prayer-heading"><strong><?=e($r['kind']==='interest'?'Get Involved: '.$r['topic']:$r['topic'])?></strong><span class="uwc-status <?=$r['status']==='done'?'uwc-status-done':''?>"><?=$r['status']==='done'?'Replied':'New'?></span></div>
 <small><?=e($r['name'])?> · <?=e(date('M j, Y g:i A',strtotime($r['created_at'])))?></small>
 <p class="uwc-inq-contact"><?php if($r['email']!==''){ ?><a href="mailto:<?=e($r['email'])?>"><?=e($r['email'])?></a><?php } if($r['phone']!==''){ ?><a href="tel:<?=e(preg_replace('/[^0-9+]/','',$r['phone']))?>"><?=e($r['phone'])?></a><?php } ?></p>
 <?php if(trim($r['message'])!==''){ ?><p><?=nl2br(e($r['message']))?></p><?php } ?>
 <div class="uwc-inq-actions"><form method="post" class="uwc-prayer-action"><?=form('inquiry_status','<input type="hidden" name="id" value="'.(int)$r['id'].'"><input type="hidden" name="status" value="'.($r['status']==='done'?'new':'done').'">')?><button class="btn ghost" type="submit"><?=$r['status']==='done'?'Mark as New':'Mark as Replied'?></button></form><form method="post" class="uwc-prayer-action" onsubmit="return confirm('Delete this message?')"><?=form('inquiry_delete','<input type="hidden" name="id" value="'.(int)$r['id'].'">')?><button class="btn ghost" type="submit">Delete</button></form></div>
 </article><?php } ?></section>
<section class="panel uwc-prayer-inbox"><h3>Prayer Request Inbox</h3><p class="meta">Private requests submitted by church members. Please handle them confidentially.</p>
 <?php if(!$prayers){ ?><p class="meta">No prayer requests yet.</p><?php } ?>
 <?php foreach($prayers as $r){ ?><article class="uwc-prayer-entry"><div class="uwc-prayer-heading"><strong><?=e($r['title'])?></strong><span class="uwc-status <?= $r['status']==='prayed_for'?'uwc-status-done':'' ?>"><?= $r['status']==='prayed_for'?'Prayed For':'New' ?></span></div><small>From <?=e($r['member_name'])?> · <?=e(date('M j, Y',strtotime($r['created_at'])))?></small><p><?=nl2br(e($r['message']))?></p>
 <form method="post" class="uwc-prayer-action"><?=form('prayer_status','<input type="hidden" name="request_id" value="'.(int)$r['id'].'">')?><input type="hidden" name="status" value="<?= $r['status']==='prayed_for'?'new':'prayed_for' ?>"><button class="btn ghost" type="submit"><?= $r['status']==='prayed_for'?'Mark as New':'Mark as Prayed For' ?></button></form>
 </article><?php } ?></section>
<div class="panel"><h3>Members</h3><div class="scroll"><table><tr><th>Name</th><th>Ministry</th><th>Classification</th></tr><?php foreach(q('SELECT name,ministry FROM users WHERE role=? ORDER BY name',['member']) as $m)echo '<tr><td>'.e($m['name']).'</td><td>'.e(ministry_display($m['ministry'])).'</td><td>'.e(member_classification($m['ministry'])).'</td></tr>'; ?></table></div></div><?php } ?>
</div></div></div>
<?php } ?>
</main>
<?php $cEmail=setting('contact_email');$cPhone=setting('contact_phone'); ?>
<footer><div class="wrap uwc-footer-grid">
 <div class="uwc-footer-brand"><img src="assets/logo.webp" alt=""><b style="font-family:var(--serif);font-size:18px">Urdaneta Worship Center</b><div style="opacity:.85;margin-top:6px"><?= $christmasMode ? 'Christmas at UWC · Feels like home.' : 'Feels like home.' ?></div><div class="uwc-copyright" style="opacity:.8;font-size:12px;line-height:1.6;margin-top:10px">&copy; <?= date('Y') ?> Urdaneta Worship Center. All Rights Reserved.</div></div>
 <div class="uwc-footer-col"><h4>Visit</h4><span>Bolaoen, Urdaneta City, Pangasinan 2428</span><a href="https://maps.app.goo.gl/9DkFo5q7Xieoqymn7" target="_blank" rel="noopener noreferrer">View on Google Maps ↗</a><a href="index.php?p=services">Service Times</a><a href="index.php?p=about#visit">Plan Your Visit</a></div>
 <div class="uwc-footer-col"><h4>Connect</h4><a href="index.php?p=about">About UWC</a><a href="index.php?p=involve">Get Involved</a><a href="index.php?p=events">Events</a><?php if($watch){ ?><a href="<?=e($watch)?>" target="_blank" rel="noopener noreferrer">Watch Live ↗</a><?php } ?><a href="index.php?p=give">Give</a></div>
 <div class="uwc-footer-col uwc-footer-address"><h4>Contact</h4><a href="index.php?p=contact">Send a Message</a><?php if($cEmail){ ?><a href="mailto:<?=e($cEmail)?>"><?=e($cEmail)?></a><?php } if($cPhone){ ?><a href="tel:<?=e(preg_replace('/[^0-9+]/','',$cPhone))?>"><?=e($cPhone)?></a><?php } ?><a class="uwc-footer-fb" href="https://www.facebook.com/u.worshipcenter" target="_blank" rel="noopener noreferrer" aria-label="Urdaneta Worship Center on Facebook">Facebook · Urdaneta Worship Center ↗</a></div>
</div></footer>
<script src="assets/ui-enhancements.js" defer></script>
</body></html>
