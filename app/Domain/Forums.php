<?php
declare(strict_types=1);
namespace Concourse\Domain;

use Concourse\App;
use Concourse\Support\HttpError as E;
use Concourse\Support\Input as I;

final class Forums
{
    public function __construct(private readonly App $app) {}
    public function register():void
    {
        $a=$this->app;$db=$a->db;
        $a->route('GET','/api/forums',function()use($a,$db):array {
            $forums=[];$topics=0;$posts=0;
            foreach($db->all('SELECT * FROM {forums} ORDER BY position,id')as$f)if($a->access->can((int)$f['id'])){
                $normal='hidden=0 AND approved=1 AND deleted_at IS NULL AND (publish_at IS NULL OR publish_at<=?)';
                $f['can_create']=$a->user&&$a->access->can((int)$f['id'],'create_topic')&&!$f['redirect_url'];$f['prefixes']=I::json($f['prefixes']);
                $f['topic_count']=(int)$db->scalar("SELECT COUNT(*) FROM {topics} WHERE forum_id=? AND $normal",[$f['id'],I::now()]);
                $f['post_count']=(int)$db->scalar("SELECT COUNT(*) FROM {posts} p JOIN {topics} t ON t.id=p.topic_id WHERE t.forum_id=? AND t.hidden=0 AND t.approved=1 AND t.deleted_at IS NULL AND (t.publish_at IS NULL OR t.publish_at<=?) AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL",[$f['id'],I::now()]);
                $f['latest']=$db->one("SELECT t.id,t.title,t.updated_at,u.id AS author_id,u.username,u.avatar_id FROM {topics} t JOIN {users} u ON u.id=t.author_id WHERE t.forum_id=? AND t.$normal ORDER BY t.updated_at DESC,t.id DESC LIMIT 1",[$f['id'],I::now()]);
                if($f['latest'])$f['latest']=$a->avatarData($f['latest'],'author_id');
                $topics+=$f['topic_count'];$posts+=$f['post_count'];$forums[]=$f;
            }
            $categories=[];foreach($db->all('SELECT * FROM {categories} ORDER BY position,id')as$c){$c['forums']=array_values(array_filter($forums,static fn(array $f):bool=>(int)$f['category_id']===(int)$c['id']));if($c['forums'])$categories[]=$c;}
            return ['categories'=>$categories,'stats'=>['topics'=>$topics,'posts'=>$posts,'members'=>(int)$db->scalar('SELECT COUNT(*) FROM {users} WHERE banned=0')]];
        });
        $a->route('GET','/api/topics',fn(array $b,array $p,array $q):array=>$this->listing($q));
        $a->route('GET','/api/search',function(array $b,array $p,array $q):array {I::text($q['q']??null,'Search query',100,2);return $this->listing($q);});
        $a->route('POST','/api/topics',function(array $b)use($a,$db):array {
            $a->requireUser(true);$a->limit('post:'.$a->user['id'],20,60);$forum=I::id($b['forum_id']??null);$f=$db->one('SELECT * FROM {forums} WHERE id=?',[$forum]);
            E::check($f!==null&&$a->access->can($forum,'create_topic')&&!$f['redirect_url'],403,'You cannot start discussions here.');
            $title=I::text($b['title']??null,'Title',180,3);$body=$a->filterBody(I::text($b['body']??null,'Post',60000,2));$tags=$this->tags($b['tags']??[]);$prefix=I::text($b['prefix']??'','Topic prefix',40,0);
            E::check($prefix===''||in_array($prefix,I::json($f['prefixes']),true),400,'Select a configured topic prefix.');
            $approved=(int)($a->access->moderate($forum,'approve')||!$f['require_approval']&&!$a->needsApproval());
            $publish=empty($b['publish_at'])?null:I::date($b['publish_at'],'publication date');E::check(!$publish||$a->access->moderate($forum,'edit'),403,'Only moderators can schedule topics.');
            $id=$db->transaction(function()use($a,$db,$b,$forum,$title,$body,$tags,$prefix,$approved,$publish):int {
                $id=$db->insert('topics',['forum_id'=>$forum,'author_id'=>$a->user['id'],'title'=>$title,'prefix'=>$prefix,'tags'=>json_encode($tags),'approved'=>$approved,'publish_at'=>$publish]);
                $post=$db->insert('posts',['topic_id'=>$id,'author_id'=>$a->user['id'],'body'=>$body,'approved'=>$approved]);(new Assets($a))->attach('post',$post,$b['attachments']??null);$db->insert('follows',['topic_id'=>$id,'user_id'=>$a->user['id']]);
                $polls=$b['polls']??(isset($b['poll'])?[$b['poll']]:[]);E::check(is_array($polls)&&count($polls)<=5,400,'Add up to five poll questions.');foreach($polls as$poll)$this->createPoll($id,$poll);
                return $id;
            });
            $a->award((int)$a->user['id']);if($approved&&(!$publish||$publish<=I::now()))foreach($db->all('SELECT user_id FROM {forum_follows} WHERE forum_id=?',[$forum])as$u)if((int)$u['user_id']!==(int)$a->user['id'])$a->notify((int)$u['user_id'],'A forum you follow has a new discussion.','#/topic/'.$id);
            return ['id'=>$id,'pending'=>!$approved];
        },'member');
        $a->route('GET','/api/topics/(\d+)',fn(array $b,array $p,array $q):array=>$this->topic((int)$p[0],$q));
        $a->route('PATCH','/api/topics/(\d+)',function(array $b,array $p)use($a,$db):array {
            $a->requireUser(true);$t=$a->access->topic((int)$p[0]);E::check($a->access->moderate((int)$t['forum_id'],'edit')||((int)$t['author_id']===(int)$a->user['id']&&!$t['locked']),403,'You cannot edit this discussion.');
            $data=['title'=>I::text($b['title']??$t['title'],'Title',180,3),'tags'=>json_encode($this->tags($b['tags']??I::json($t['tags'])))];$db->update('topics',$data,'id=?',[$t['id']]);$a->audit('edit-title','topic',(int)$t['id']);return ['ok'=>true];
        },'member');
        $a->route('POST','/api/topics/(\d+)/posts',function(array $b,array $p)use($a,$db):array {
            $a->requireUser(true);$a->limit('post:'.$a->user['id'],30,60);$t=$a->access->topic((int)$p[0]);E::check($a->access->can((int)$t['forum_id'],'reply')&&(!$t['locked']||$a->access->moderate((int)$t['forum_id'],'lock')),403,'Replies are closed.');
            $body=$a->filterBody(I::text($b['body']??null,'Reply',60000,2));$approved=(int)($a->access->moderate((int)$t['forum_id'],'approve')||!$t['require_approval']&&!$a->needsApproval());
            $id=$db->transaction(function()use($a,$db,$b,$t,$body,$approved):int {$id=$db->insert('posts',['topic_id'=>$t['id'],'author_id'=>$a->user['id'],'body'=>$body,'approved'=>$approved]);(new Assets($a))->attach('post',$id,$b['attachments']??null);if($approved)$db->update('topics',['updated_at'=>I::now()],'id=?',[$t['id']]);return $id;});
            $a->award((int)$a->user['id']);if($approved)$this->notifyReplies($t,$body);return ['id'=>$id,'pending'=>!$approved];
        },'member');
        $a->route('PATCH','/api/posts/(\d+)',function(array $b,array $p)use($a,$db):array {
            $a->requireUser(true);$post=$a->access->post((int)$p[0]);$t=$a->access->topic((int)$post['topic_id']);E::check($a->access->moderate((int)$t['forum_id'],'edit')||(int)$post['author_id']===(int)$a->user['id']&&!$t['locked']&&$a->access->can((int)$t['forum_id'],'reply'),403,'You cannot edit this post.');
            $body=$a->filterBody(I::text($b['body']??null,'Post',60000,2));$db->transaction(function()use($a,$db,$post,$body,$b):void {$db->insert('post_revisions',['post_id'=>$post['id'],'editor_id'=>$a->user['id'],'body'=>$post['body'],'reason'=>I::text($b['reason']??'','Edit reason',300,0)]);$db->update('posts',['body'=>$body,'edited_at'=>I::now()],'id=?',[$post['id']]);});$a->audit('edit','post',(int)$post['id']);return ['ok'=>true];
        },'member');
        $a->route('GET','/api/posts/(\d+)/history',function(array $b,array $p)use($a,$db):array {$post=$a->access->post((int)$p[0]);$t=$a->access->topic((int)$post['topic_id']);E::check((int)$post['author_id']===(int)$a->user['id']||$a->access->moderate((int)$t['forum_id'],'edit'),403,'Post history is visible to its author and moderators.');return ['items'=>$db->all('SELECT r.*,u.username FROM {post_revisions} r JOIN {users} u ON u.id=r.editor_id WHERE r.post_id=? ORDER BY r.id DESC',[$post['id']])];},'member');
        $a->route('POST','/api/posts/(\d+)/react',function(array $b,array $p)use($a,$db):array {
            $a->requireUser(true);$post=$a->access->post((int)$p[0]);E::check((int)$post['author_id']!==(int)$a->user['id'],400,'You cannot react to your own post.');$kind=I::choice($b['kind']??null,I::json($a->setting('reaction_types','["like","thanks","insightful","celebrate"]')),'reaction');
            $existing=$db->one('SELECT kind FROM {reactions} WHERE post_id=? AND user_id=?',[$post['id'],$a->user['id']]);if($existing&&$existing['kind']===$kind)$db->run('DELETE FROM {reactions} WHERE post_id=? AND user_id=?',[$post['id'],$a->user['id']]);else$db->upsert('reactions',['post_id'=>$post['id'],'user_id'=>$a->user['id'],'kind'=>$kind],['post_id','user_id']);$a->award((int)$post['author_id']);return ['ok'=>true];
        },'member');
        foreach(['follow'=>'follows','bookmark'=>'bookmarks']as$action=>$table)$a->route('POST','/api/topics/(\d+)/'.$action,function(array $b,array $p)use($a,$db,$table):array {$t=$a->access->topic((int)$p[0]);$exists=$db->one("SELECT * FROM {{$table}} WHERE topic_id=? AND user_id=?",[$t['id'],$a->user['id']]);if($exists)$db->run("DELETE FROM {{$table}} WHERE topic_id=? AND user_id=?",[$t['id'],$a->user['id']]);else$db->insert($table,['topic_id'=>$t['id'],'user_id'=>$a->user['id']]);return ['active'=>!$exists];},'member');
        $a->route('POST','/api/forums/(\d+)/follow',function(array $b,array $p)use($a,$db):array {$id=(int)$p[0];E::check($a->access->can($id),404,'Forum not found.');$exists=$db->one('SELECT * FROM {forum_follows} WHERE forum_id=? AND user_id=?',[$id,$a->user['id']]);if($exists)$db->run('DELETE FROM {forum_follows} WHERE forum_id=? AND user_id=?',[$id,$a->user['id']]);else$db->insert('forum_follows',['forum_id'=>$id,'user_id'=>$a->user['id']]);return ['active'=>!$exists];},'member');
        $a->route('POST','/api/topics/(\d+)/solution',function(array $b,array $p)use($a,$db):array {$t=$a->access->topic((int)$p[0]);E::check((bool)$t['is_qa']&&((int)$t['author_id']===(int)$a->user['id']||$a->access->moderate((int)$t['forum_id'],'edit')),403,'Only the question author or moderator may accept an answer.');$post=$a->access->post(I::id($b['post_id']??null));E::check((int)$post['topic_id']===(int)$t['id']&&$post['approved']&&!$post['hidden'],400,'Select a published answer in this question.');$db->update('topics',['solution_post_id'=>(int)$t['solution_post_id']===(int)$post['id']?null:$post['id']],'id=?',[$t['id']]);return ['ok'=>true];},'member');
        $a->route('POST','/api/polls/(\d+)/vote',function(array $b,array $p)use($a,$db):array {
            $a->requireUser(true);$poll=$db->one('SELECT * FROM {polls} WHERE id=?',[(int)$p[0]]);E::check($poll!==null,404,'Poll not found.');$t=$a->access->topic((int)$poll['topic_id']);E::check(!$t['locked']&&$a->access->can((int)$t['forum_id'],'reply')&&(!$poll['closes_at']||$poll['closes_at']>I::now()),403,'Voting is closed.');
            $options=$b['option_ids']??[$b['option_id']??null];E::check(is_array($options),400,'Invalid choices.');$options=array_values(array_unique(array_map(static fn(mixed $id):int=>I::id($id),$options)));E::check(count($options)>0&&count($options)<=(int)$poll['max_choices'],400,'Too many or too few choices.');foreach($options as$id)E::check($db->one('SELECT id FROM {poll_options} WHERE id=? AND poll_id=?',[$id,$poll['id']])!==null,400,'Invalid choice.');
            $db->transaction(function()use($a,$db,$poll,$options):void {$db->run('DELETE FROM {poll_votes} WHERE poll_id=? AND user_id=?',[$poll['id'],$a->user['id']]);foreach($options as$id)$db->insert('poll_votes',['poll_id'=>$poll['id'],'user_id'=>$a->user['id'],'option_id'=>$id]);});return ['ok'=>true];
        },'member');
        $a->route('POST','/api/posts/(\d+)/report',fn(array $b,array $p):array=>$this->report('post',(int)$p[0],$b),'member');
        $a->route('GET','/api/me/drafts',fn():array=>['items'=>$db->all('SELECT * FROM {drafts} WHERE user_id=? ORDER BY updated_at DESC LIMIT 50',[$a->requireUser()['id']])],'member');
        $a->route('POST','/api/me/drafts',function(array $b)use($a,$db):array {$key=I::text($b['key']??null,'Draft key',120);$db->upsert('drafts',['user_id'=>$a->user['id'],'draft_key'=>$key,'title'=>I::text($b['title']??'','Title',180,0),'body'=>I::text($b['body']??'','Draft',60000,0),'updated_at'=>I::now()],['user_id','draft_key']);return ['ok'=>true];},'member');
        $a->route('DELETE','/api/me/drafts/(\d+)',function(array $b,array $p)use($a,$db):array {$db->run('DELETE FROM {drafts} WHERE id=? AND user_id=?',[(int)$p[0],$a->user['id']]);return ['ok'=>true];},'member');
        $a->route('GET','/api/me/streams',fn():array=>['items'=>array_map(static fn(array $s):array=>[...$s,'filters'=>I::json($s['filters'])],$db->all('SELECT * FROM {streams} WHERE user_id=? ORDER BY id',[$a->requireUser()['id']]))],'member');
        $a->route('POST','/api/me/streams',function(array $b)use($a,$db):array {$allowed=array_intersect_key(is_array($b['filters']??null)?$b['filters']:[],array_flip(['q','forum','author','tag','after','before','filter','sort']));return ['id'=>$db->insert('streams',['user_id'=>$a->user['id'],'name'=>I::text($b['name']??null,'Stream name',100),'filters'=>json_encode($allowed)])];},'member');
        $a->route('DELETE','/api/me/streams/(\d+)',function(array $b,array $p)use($a,$db):array {$db->run('DELETE FROM {streams} WHERE id=? AND user_id=?',[(int)$p[0],$a->user['id']]);return ['ok'=>true];},'member');
        $a->route('GET','/api/members',function(array $b,array $p,array $q)use($a,$db):array {$page=I::page($q,24);$search='%'.mb_substr((string)($q['q']??''),0,100).'%';return [...$page,'items'=>array_map([$a,'publicMember'],$db->all('SELECT * FROM {users} WHERE banned=0 AND username LIKE ? ORDER BY username LIMIT ? OFFSET ?',[$search,$page['size'],$page['offset']])),'total'=>(int)$db->scalar('SELECT COUNT(*) FROM {users} WHERE banned=0 AND username LIKE ?',[$search])];});
        $a->route('GET','/api/members/(\d+)',function(array $b,array $p)use($a,$db):array {$user=$db->one('SELECT * FROM {users} WHERE id=? AND banned=0',[(int)$p[0]]);E::check($user!==null,404,'Member not found.');$topics=$this->listing(['author'=>$user['id']]);$rep=$this->reputation((int)$user['id']);$rank=$db->one('SELECT name FROM {ranks} WHERE points<=? ORDER BY points DESC LIMIT 1',[$rep]);return [...$a->publicMember($user),'topics'=>$topics['items'],'total_topics'=>$topics['total'],'reputation'=>$rep,...(new \Concourse\Support\Recognition($a))->display((int)$user['id']),'following'=>$a->user?(bool)$db->one('SELECT * FROM {user_follows} WHERE target_id=? AND user_id=?',[$user['id'],$a->user['id']]):false];});
        $a->route('POST','/api/members/(\d+)/follow',function(array $b,array $p)use($a,$db):array {$id=(int)$p[0];E::check($id!==(int)$a->user['id']&&$db->one('SELECT id FROM {users} WHERE id=? AND banned=0',[$id])!==null,400,'Choose another member.');$exists=$db->one('SELECT * FROM {user_follows} WHERE target_id=? AND user_id=?',[$id,$a->user['id']]);if($exists)$db->run('DELETE FROM {user_follows} WHERE target_id=? AND user_id=?',[$id,$a->user['id']]);else$db->insert('user_follows',['target_id'=>$id,'user_id'=>$a->user['id']]);return ['active'=>!$exists];},'member');
        $a->route('GET','/api/leaderboard',function()use($a,$db):array {$ids=$a->access->ids();if(!$ids)return ['items'=>[]];$items=$db->all('SELECT u.id,u.username,u.color,u.avatar_id,u.role,COUNT(r.post_id) AS reputation FROM {users} u LEFT JOIN {posts} p ON p.author_id=u.id AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL LEFT JOIN {topics} t ON t.id=p.topic_id AND t.hidden=0 AND t.approved=1 AND t.deleted_at IS NULL AND (t.publish_at IS NULL OR t.publish_at<=?) AND t.forum_id IN ('.$db->listMarks($ids).') LEFT JOIN {reactions} r ON r.post_id=p.id AND t.id IS NOT NULL WHERE u.banned=0 GROUP BY u.id,u.username,u.color,u.avatar_id,u.role ORDER BY reputation DESC,u.id LIMIT 30',[I::now(),...$ids]);return ['items'=>array_map([$a,'avatarData'],$items)];});
    }
    public function listing(array $q):array
    {
        $a=$this->app;$db=$a->db;$ids=$a->access->ids();$page=I::page($q);if(!$ids)return [...$page,'items'=>[],'total'=>0];
        $where=['t.forum_id IN ('.$db->listMarks($ids).')','t.hidden=0','t.approved=1','t.deleted_at IS NULL','(t.publish_at IS NULL OR t.publish_at<=?)'];$params=[...$ids,I::now()];
        if(!empty($q['forum'])){$where[]='t.forum_id=?';$params[]=I::id($q['forum']);}
        if(!empty($q['author'])){$where[]='t.author_id=?';$params[]=I::id($q['author']);}
        if(!empty($q['q'])){$term=I::text($q['q'],'Query',100,2);$like='%'.str_replace(['=','%','_'],['==','=%','=_'],$term).'%';$where[]="(t.title LIKE ? ESCAPE '=' OR EXISTS(SELECT 1 FROM {posts} sp WHERE sp.topic_id=t.id AND sp.hidden=0 AND sp.approved=1 AND sp.deleted_at IS NULL AND sp.body LIKE ? ESCAPE '='))";array_push($params,$like,$like);}
        if(!empty($q['tag'])){$where[]='t.tags LIKE ?';$params[]='%"'.str_replace(['%','_'],['',''],I::text($q['tag'],'Tag',25)).'"%';}
        if(!empty($q['after'])){$where[]='t.created_at>=?';$params[]=I::date($q['after']);}if(!empty($q['before'])){$where[]='t.created_at<=?';$params[]=I::date($q['before']);}
        $filter=$q['filter']??'';if(in_array($filter,['unread','following','bookmarks'],true)){$a->requireUser();if($filter==='unread'){$where[]='NOT EXISTS(SELECT 1 FROM {topic_reads} tr WHERE tr.topic_id=t.id AND tr.user_id=? AND tr.read_at>=t.updated_at)';$params[]=$a->user['id'];}else{$table=$filter==='following'?'follows':'bookmarks';$where[]="EXISTS(SELECT 1 FROM {{$table}} tf WHERE tf.topic_id=t.id AND tf.user_id=?)";$params[]=$a->user['id'];}}
        if($filter==='featured')$where[]='t.featured=1';
        $where=implode(' AND ',$where);$sort=match($q['sort']??'latest'){'oldest'=>'t.created_at ASC','views'=>'t.views DESC','replies'=>'post_count DESC',default=>'t.pinned DESC,t.updated_at DESC,t.id DESC'};
        $items=$db->all("SELECT t.*,u.username,u.color,u.avatar_id,f.title AS forum_title,f.is_qa,(SELECT COUNT(*) FROM {posts} p WHERE p.topic_id=t.id AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL) post_count FROM {topics} t JOIN {users} u ON u.id=t.author_id JOIN {forums} f ON f.id=t.forum_id WHERE $where ORDER BY $sort LIMIT ? OFFSET ?",[...$params,$page['size'],$page['offset']]);
        foreach($items as&$t){$t=$a->avatarData($t,'author_id');$t['tags']=I::json($t['tags']);$t['can_moderate']=$a->access->moderate((int)$t['forum_id']);$t['read_at']=$a->user?$db->scalar('SELECT read_at FROM {topic_reads} WHERE topic_id=? AND user_id=?',[$t['id'],$a->user['id']]):null;$t['bookmarked']=$a->user?(bool)$db->one('SELECT * FROM {bookmarks} WHERE topic_id=? AND user_id=?',[$t['id'],$a->user['id']]):false;}
        return [...$page,'items'=>$items,'total'=>(int)$db->scalar("SELECT COUNT(*) FROM {topics} t WHERE $where",$params)];
    }
    public function topic(int $id,array $q=[]):array
    {
        $a=$this->app;$db=$a->db;$t=$a->access->topic($id);$id=(int)$t['id'];$page=I::page($q,20);$mod=$a->access->moderate((int)$t['forum_id']);$params=[$id];
        $where='p.topic_id=?';if(!$mod){$where.=' AND p.hidden=0 AND p.deleted_at IS NULL AND (p.approved=1 OR p.author_id=?)';$params[]=$a->user['id']??0;}
        $posts=$db->all("SELECT p.*,u.username,u.color,u.role,u.bio,u.signature,u.avatar_id,u.created_at AS joined_at FROM {posts} p JOIN {users} u ON u.id=p.author_id WHERE $where ORDER BY p.id LIMIT ? OFFSET ?",[...$params,$page['size'],$page['offset']]);
        $recognition=new \Concourse\Support\Recognition($a);foreach($posts as&$p){$p=$a->avatarData($p,'author_id');$p['recognition']=$recognition->display((int)$p['author_id']);$p['author_posts']=(int)$db->scalar('SELECT COUNT(*) FROM {posts} WHERE author_id=? AND hidden=0 AND approved=1 AND deleted_at IS NULL',[$p['author_id']]);$p['attachments']=$db->all('SELECT a.id,a.name,a.mime,a.size FROM {assets} a JOIN {post_assets} pa ON pa.asset_id=a.id WHERE pa.post_id=?',[$p['id']]);$p['reactions']=$db->all('SELECT kind,COUNT(*) count FROM {reactions} WHERE post_id=? GROUP BY kind',[$p['id']]);$p['my_reaction']=$a->user?$db->scalar('SELECT kind FROM {reactions} WHERE post_id=? AND user_id=?',[$p['id'],$a->user['id']]):null;$p['can_edit']=$a->user&&($a->access->moderate((int)$t['forum_id'],'edit')||(int)$p['author_id']===(int)$a->user['id']&&!$t['locked']&&$a->access->can((int)$t['forum_id'],'reply'));$p['ignored']=$a->user&&(bool)$db->one('SELECT * FROM {ignored_users} WHERE user_id=? AND target_id=?',[$a->user['id'],$p['author_id']]);}
        $polls=$db->all('SELECT * FROM {polls} WHERE topic_id=? ORDER BY id',[$id]);foreach($polls as&$poll){$poll['options']=$db->all('SELECT o.*,(SELECT COUNT(*) FROM {poll_votes} v WHERE v.option_id=o.id) votes FROM {poll_options} o WHERE poll_id=?',[$poll['id']]);$poll['my_votes']=$a->user?array_map('intval',array_column($db->all('SELECT option_id FROM {poll_votes} WHERE poll_id=? AND user_id=?',[$poll['id'],$a->user['id']]),'option_id')):[];$poll['my_vote']=$poll['my_votes'][0]??null;$poll['closed']=$t['locked']||$poll['closes_at']&&$poll['closes_at']<=I::now();}unset($poll);
        $db->run('UPDATE {topics} SET views=views+1 WHERE id=?',[$id]);if($a->user)$db->upsert('topic_reads',['topic_id'=>$id,'user_id'=>$a->user['id'],'read_at'=>I::now()],['topic_id','user_id']);
        return [...$t,...$page,'tags'=>I::json($t['tags']),'posts'=>$posts,'poll'=>$polls[0]??null,'polls'=>$polls,'total'=>(int)$db->scalar("SELECT COUNT(*) FROM {posts} p WHERE $where",$params),'can_reply'=>$a->user&&$a->access->can((int)$t['forum_id'],'reply')&&(!$t['locked']||$a->access->moderate((int)$t['forum_id'],'lock')),'can_moderate'=>$mod,'following'=>$a->user&&(bool)$db->one('SELECT * FROM {follows} WHERE topic_id=? AND user_id=?',[$id,$a->user['id']]),'bookmarked'=>$a->user&&(bool)$db->one('SELECT * FROM {bookmarks} WHERE topic_id=? AND user_id=?',[$id,$a->user['id']])];
    }
    public function report(string $type,int $id,array $b):array
    {
        $a=$this->app;$a->requireUser();$a->limit('report:'.$a->user['id'],10,3600);
        if($type==='post')$a->access->post($id);
        elseif($type==='club_post'){$p=$a->db->one('SELECT * FROM {club_posts} WHERE id=?',[$id]);E::check($p!==null&&$a->access->club((int)$p['club_id'])['can_read'],404,'Post not found.');}
        elseif($type==='comment'){$p=$a->db->one('SELECT * FROM {content_comments} WHERE id=?',[$id]);E::check($p!==null,404,'Comment not found.');$a->access->content((int)$p['content_id']);}
        else $a->access->content($id);
        E::check(!$a->db->one("SELECT id FROM {reports} WHERE target_type=? AND target_id=? AND reporter_id=? AND status='open'",[$type,$id,$a->user['id']]),409,'You have already reported this item.');$a->db->insert('reports',['target_type'=>$type,'target_id'=>$id,'reporter_id'=>$a->user['id'],'reason'=>I::text($b['reason']??null,'Reason',2000,5)]);return ['ok'=>true];
    }
    private function tags(mixed $tags):array {E::check(is_array($tags)&&count($tags)<=8,400,'Use up to eight tags.');return array_values(array_unique(array_map(static fn(mixed $v):string=>mb_strtolower(I::text($v,'Tag',25)),$tags)));}
    private function createPoll(int $topic,array $p):void
    {
        $db=$this->app->db;$options=$p['options']??[];E::check(is_array($options)&&count($options)>=2&&count($options)<=10,400,'Each poll needs 2–10 options.');$max=I::id($p['max_choices']??1,'Maximum choices',1,count($options));
        $id=$db->insert('polls',['topic_id'=>$topic,'question'=>I::text($p['question']??null,'Poll question',200),'max_choices'=>$max,'closes_at'=>empty($p['closes_at'])?null:I::date($p['closes_at']),'anonymous'=>(int)(($p['anonymous']??true)===true)]);foreach($options as$option)$db->insert('poll_options',['poll_id'=>$id,'label'=>I::text($option,'Poll option',150)]);
    }
    private function notifyReplies(array $t,string $body):void
    {
        $a=$this->app;$recipients=array_column($a->db->all('SELECT user_id FROM {follows} WHERE topic_id=?',[$t['id']]),'user_id');$recipients[]=$t['author_id'];
        if(preg_match_all('/@(?:"([^"]{3,40})"|([\p{L}\p{N}_-]{3,40}))/u',$body,$matches,PREG_SET_ORDER))foreach($matches as$match){$name=$match[1]?:($match[2]??'');$user=$a->db->one('SELECT id FROM {users} WHERE username=?',[$name]);if($user)$recipients[]=$user['id'];}
        foreach(array_unique($recipients)as$id)if((int)$id!==(int)$a->user['id'])$a->notify((int)$id,'There is new activity in a discussion you follow or were mentioned in.','#/topic/'.$t['id']);
    }
    private function reputation(int $id):int
    {
        $ids=$this->app->access->ids();if(!$ids)return 0;
        return (int)$this->app->db->scalar('SELECT COUNT(*) FROM {reactions} r JOIN {posts} p ON p.id=r.post_id JOIN {topics} t ON t.id=p.topic_id WHERE p.author_id=? AND p.hidden=0 AND p.approved=1 AND p.deleted_at IS NULL AND t.hidden=0 AND t.approved=1 AND t.deleted_at IS NULL AND t.forum_id IN ('.$this->app->db->listMarks($ids).')',[$id,...$ids]);
    }
}
