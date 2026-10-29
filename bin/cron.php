<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/app/bootstrap.php';
$app=new Concourse\App(null,false);
if(!$app->db)throw new RuntimeException('Install the forum first.');
$lock=fopen(ROOT.'/storage/cron.lock','c');if(!flock($lock,LOCK_EX|LOCK_NB))exit;
try{
    if(in_array('--retry-failed',$argv,true))$app->db->run('UPDATE {mail_queue} SET attempts=0,last_error=NULL WHERE sent_at IS NULL');
    $reminders=(new Concourse\Support\EventReminders($app))->run();
    $mailer=new Concourse\Support\Mailer($app);$digests=$mailer->digests();$mail=$mailer->flush();
    $app->db->run('DELETE FROM {rate_limits} WHERE expires_at<?',[time()-86400]);
    $app->db->run('DELETE FROM {auth_tokens} WHERE expires_at<?',[gmdate('Y-m-d\TH:i:s\Z',time()-7*86400)]);
    echo json_encode(['event_reminders'=>$reminders,'digests'=>$digests,'mail'=>$mail,'completed_at'=>gmdate('c')],JSON_PRETTY_PRINT).PHP_EOL;
}finally{flock($lock,LOCK_UN);fclose($lock);}
