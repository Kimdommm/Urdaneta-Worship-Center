<?php
// Daily cron: php /home/USER/public_html/cron/cron_reminders.php
if(PHP_SAPI!=='cli')exit;
require dirname(__DIR__).'/includes/lib.php';
$ev=q('SELECT * FROM events WHERE day=DATE_ADD(CURDATE(),INTERVAL 1 DAY)')->fetchAll();
foreach($ev as $x){foreach(q('SELECT u.name,u.email FROM rsvps r JOIN users u ON u.id=r.user_id WHERE r.event_id=?',[$x['id']]) as $u){
send_mail($u['email'],'Tomorrow: '.$x['title'],"Hi {$u['name']},\n\nReminder: {$x['title']} is tomorrow at {$x['time']}".($x['place']?", {$x['place']}":'').".\n\nSee you there!\n- Urdaneta Worship Center\n".SITE_URL);}}
