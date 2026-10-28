<?php
declare(strict_types=1);
namespace Concourse\Support;

use Concourse\App;

/** SMTP transport with verified TLS and queue retries; no email is sent without explicit server configuration. */
final class Mailer
{
    public function __construct(private readonly App $app){}
    public function flush(int $limit=50):array
    {
        if(!getenv('SMTP_HOST'))return ['sent'=>0,'failed'=>0,'disabled'=>true];
        $sent=0;$failed=0;
        foreach($this->app->db->all('SELECT * FROM {mail_queue} WHERE sent_at IS NULL AND attempts<5 ORDER BY id LIMIT ?',[$limit])as$mail){
            try{$this->send($mail['recipient'],$mail['subject'],$mail['body']);$this->app->db->update('mail_queue',['sent_at'=>Input::now(),'attempts'=>(int)$mail['attempts']+1,'last_error'=>null],'id=?',[$mail['id']]);$sent++;}
            catch(\Throwable $error){$this->app->db->update('mail_queue',['attempts'=>(int)$mail['attempts']+1,'last_error'=>'SMTP delivery failed; check server transport configuration.'],'id=?',[$mail['id']]);$failed++;}
        }
        return ['sent'=>$sent,'failed'=>$failed,'disabled'=>false];
    }
    public function digests():int
    {
        $a=$this->app;$queued=0;
        foreach($a->db->all("SELECT p.*,u.email AS address FROM {notification_preferences} p JOIN {users} u ON u.id=p.user_id WHERE p.digest<>'off' AND u.verified=1 AND u.banned=0")as$p){$seconds=$p['digest']==='weekly'?7*86400:86400;$last=$p['last_digest_at']?:gmdate('Y-m-d\TH:i:s\Z',time()-$seconds);if(strtotime($last)>time()-$seconds)continue;$items=$a->db->all('SELECT text,href FROM {notifications} WHERE user_id=? AND created_at>? ORDER BY id DESC LIMIT 50',[$p['user_id'],$last]);$a->db->transaction(function()use($a,$p,$items,&$queued):void{if($items){$body=$a->setting('name','Community')." activity summary\n\n";foreach($items as$item)$body.=$item['text']."\n".$a->config['base_url'].'/'.$item['href']."\n\n";$body.="Manage these emails in your forum account settings.";$a->mail($p['address'],'Your community digest',$body);$queued++;}$a->db->update('notification_preferences',['last_digest_at'=>Input::now()],'user_id=?',[$p['user_id']]);});}
        return $queued;
    }
    public function send(string $recipient,string $subject,string $body):void
    {
        $host=(string)getenv('SMTP_HOST');$port=(int)(getenv('SMTP_PORT')?:587);$mode=getenv('SMTP_ENCRYPTION')?:'starttls';$from=Input::email(getenv('MAIL_FROM')?:'');Input::email($recipient);
        if(!in_array($mode,['starttls','tls'],true))throw new \RuntimeException('SMTP requires TLS.');
        $context=stream_context_create(['ssl'=>['verify_peer'=>true,'verify_peer_name'=>true,'peer_name'=>$host]]);
        $socket=stream_socket_client(($mode==='tls'?'tls':'tcp').'://'.$host.':'.$port,$number,$message,15,STREAM_CLIENT_CONNECT,$context);
        if(!$socket)throw new \RuntimeException('SMTP connection failed.');stream_set_timeout($socket,15);
        $read=static function(int $expected)use($socket):void {$reply='';do{$line=fgets($socket,2048);if($line===false)throw new \RuntimeException('SMTP response missing.');$reply.=$line;}while(isset($line[3])&&$line[3]==='-');if((int)substr($reply,0,3)!==$expected)throw new \RuntimeException('SMTP command rejected.');};
        $command=static function(string $text,int $expected)use($socket,$read):void {fwrite($socket,$text."\r\n");$read($expected);};
        try{$read(220);$command('EHLO concourse.local',250);if($mode==='starttls'){$command('STARTTLS',220);if(!stream_socket_enable_crypto($socket,true,STREAM_CRYPTO_METHOD_TLS_CLIENT))throw new \RuntimeException('TLS negotiation failed.');$command('EHLO concourse.local',250);}if(getenv('SMTP_USERNAME')){$command('AUTH LOGIN',334);$command(base64_encode((string)getenv('SMTP_USERNAME')),334);$command(base64_encode((string)getenv('SMTP_PASSWORD')),235);}$command('MAIL FROM:<'.$from.'>',250);$command('RCPT TO:<'.$recipient.'>',250);$command('DATA',354);$encoded='=?UTF-8?B?'.base64_encode(str_replace(["\r","\n"],' ',$subject)).'?=';$body=str_replace(["\r\n","\r"],"\n",$body);$body=preg_replace('/^\./m','..',$body);$message="From: <$from>\r\nTo: <$recipient>\r\nSubject: $encoded\r\nDate: ".gmdate('D, d M Y H:i:s +0000')."\r\nMessage-ID: <".bin2hex(random_bytes(16))."@concourse.local>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n".str_replace("\n","\r\n",$body);$command($message."\r\n.",250);$command('QUIT',221);}finally{fclose($socket);}
    }
}
