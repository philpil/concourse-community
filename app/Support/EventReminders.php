<?php
declare(strict_types=1);
namespace Concourse\Support;
use Concourse\App;
use Concourse\Access;

/** Core notifications for current Going/Maybe RSVPs; no plugin is required. */
final class EventReminders
{
    public function __construct(private readonly App $app){}
    public function preference(int $user):string{return Input::json($this->app->setting('event_reminders_'.$user,'{}'))['lead']??'60';}
    public function save(int $user,mixed $lead):void{$this->app->set('event_reminders_'.$user,['lead'=>Input::choice($lead,['off','60','1440'],'event reminder')]);}
    public function run(?int $userId=null,?\DateTimeImmutable $clock=null):int
    {
        $a=$this->app;$db=$a->db;$now=($clock??new \DateTimeImmutable())->getTimestamp();$from=gmdate('Y-m-d\TH:i:s\Z',$now);$to=gmdate('Y-m-d\TH:i:s\Z',$now+86401);$sent=0;$lastEvent=0;$lastUser=0;
        do{
            $rows=$db->all("SELECT r.event_id,r.user_id FROM {event_rsvps} r JOIN {events} e ON e.id=r.event_id WHERE r.response IN ('going','maybe') AND (e.recurrence<>'none' OR e.starts_at>=? AND e.starts_at<?) AND (r.event_id>? OR r.event_id=? AND r.user_id>?)".($userId===null?'':' AND r.user_id=?').' ORDER BY r.event_id,r.user_id LIMIT 200',[$from,$to,$lastEvent,$lastEvent,$lastUser,...($userId===null?[]:[$userId])]);
            foreach($rows as$row){$lastEvent=(int)$row['event_id'];$lastUser=(int)$row['user_id'];
                $sent+=$db->transaction(function()use($a,$db,$row,$now,$from,$to):int{
                    $db->run('UPDATE {events} SET title=title WHERE id=?',[$row['event_id']]);
                    $event=$db->one("SELECT e.* FROM {events} e JOIN {event_rsvps} r ON r.event_id=e.id WHERE e.id=? AND r.user_id=? AND r.response IN ('going','maybe')",[$row['event_id'],$row['user_id']]);
                    $user=$db->one('SELECT * FROM {users} WHERE id=?',[$row['user_id']]);$lead=$this->preference((int)$row['user_id']);
                    if(!$event||!$user||$a->restriction($user)||$lead==='off')return 0;
                    if($event['club_id'])try{HttpError::check((new Access($db,$user))->club((int)$event['club_id'])['can_read'],403,'Club access required.');}catch(HttpError $error){if(in_array($error->status,[403,404],true))return 0;throw $error;}
                    $count=0;foreach(Calendar::occurrences([...$event,'ends_at'=>gmdate('Y-m-d\TH:i:s\Z',strtotime($event['starts_at'])+1)],$from,$to)as$instance){$start=strtotime($instance['starts_at']);if($start<=$now||$start-$now>(int)$lead*60)continue;
                        $key='event-reminder:'.$event['id'].':'.$user['id'].':'.$instance['starts_at'];
                        if(!$a->consumeChallenge($key,$start+7*86400))continue;
                        $href='#/events?'.http_build_query(['view'=>'month','date'=>substr($instance['starts_at'],0,10),'event'=>$event['id'],'occurrence'=>$instance['starts_at']]);
                        $a->notify((int)$user['id'],'Event reminder: '.$event['title'].' starts at '.$instance['starts_at'].' (UTC).',$href,'event_reminder');$count++;
                    }return $count;
                });
            }
        }while(count($rows)===200);
        return $sent;
    }
}
