<?php
declare(strict_types=1);
namespace Concourse;

final class Seed
{
    public static function run(Database $db,int $owner,bool $samples):void
    {
        $category=$db->insert('categories',['title'=>'Community','position'=>0]);
        $staff=$db->insert('categories',['title'=>'Staff workspace','position'=>1]);
        foreach([['Announcements','News and updates.',false],['General discussion','Good conversations start here.',false],['Questions & answers','Ask a question and help someone along.',true],['Staff room','Private planning for the community team.',false]] as $index=>[$title,$description,$qa]) {
            $forum=$db->insert('forums',['category_id'=>$index===3?$staff:$category,'title'=>$title,'description'=>$description,'is_qa'=>(int)$qa,'position'=>$index]);
            foreach([1,2,3] as $group)$db->insert('forum_permissions',['forum_id'=>$forum,'group_id'=>$group,'can_view'=>(int)($index!==3||$group===3),'can_create'=>(int)($group>1&&($index!==0||$group===3)&&($index!==3||$group===3)),'can_reply'=>(int)($group>1&&($index!==3||$group===3))]);
        }
        $topic=$db->insert('topics',['forum_id'=>1,'author_id'=>$owner,'title'=>'Welcome to our community','tags'=>'["welcome"]','pinned'=>1]);
        $db->insert('posts',['topic_id'=>$topic,'author_id'=>$owner,'body'=>"# Welcome\n\nThis is your community. Introduce yourself, share what you know and enjoy the conversation.\n\n- Be kind and constructive.\n- Respect other people’s privacy.\n- Use Report if a moderator should take a look."]);
        foreach([['New voice',0],['Regular',25],['Community champion',100]] as [$name,$points])$db->insert('ranks',['name'=>$name,'points'=>$points]);
        $db->insert('badges',['name'=>'First contribution','description'=>'Started contributing to the community.','threshold_posts'=>1]);
        if(!$samples)return;
        $user=$db->insert('users',['username'=>'Alex Sample','email'=>'alex@example.invalid','bio'=>'Fictional sample account; this account has no password.','verified'=>1]);
        $topic=$db->insert('topics',['forum_id'=>2,'author_id'=>$user,'title'=>'What are you working on this week?','tags'=>'["weekly","creativity"]']);
        $db->insert('posts',['topic_id'=>$topic,'author_id'=>$user,'body'=>'Share a project, an idea or a little progress. This is fictional sample content you can edit or remove.']);
        $club=$db->insert('clubs',['owner_id'=>$owner,'name'=>'The Makers’ Corner','description'=>'For curious people who enjoy making things.','visibility'=>'open']);
        $db->insert('club_members',['club_id'=>$club,'user_id'=>$owner,'status'=>'leader']);
        $db->insert('club_posts',['club_id'=>$club,'author_id'=>$owner,'body'=>'Welcome, makers! What would you like to create next?']);
        $db->insert('events',['author_id'=>$owner,'title'=>'Community catch-up','body'=>'Bring your ideas and a warm drink.','location'=>'Online','starts_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+3*86400),'ends_at'=>gmdate('Y-m-d\TH:i:s\Z',time()+3*86400+3600)]);
        $db->insert('content',['author_id'=>$owner,'kind'=>'article','title'=>'A new home for good conversations','body'=>'Explore, contribute and help shape what comes next.']);
        $db->insert('content',['author_id'=>$owner,'kind'=>'page','title'=>'Community guidelines','body'=>'Our shared agreement.','metadata'=>json_encode(['blocks'=>[['type'=>'heading','text'=>'Make room for each other'],['type'=>'callout','text'=>'Be kind, credit your sources and respect privacy.']]])]);
        $db->insert('content',['author_id'=>$owner,'kind'=>'course','title'=>'Getting started in the community','body'=>'Find your way around.','metadata'=>json_encode(['lessons'=>[['id'=>'welcome','title'=>'Find your people','body'=>'Explore the forums and clubs, then introduce yourself.']], 'quiz'=>[],'pass_percent'=>70])]);
    }
}
