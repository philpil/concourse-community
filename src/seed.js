import { now, insertId } from './database.js';

/** Optional fictional sample content. Sample accounts have no password and cannot sign in. */
export function seedCommunity(s,adminId,samples) {
  s.run('INSERT INTO categories(title,position) VALUES(?,?)','Community',0);
  s.run('INSERT INTO categories(title,position) VALUES(?,?)','Create & explore',1);
  s.run('INSERT INTO categories(title,position) VALUES(?,?)','Staff workspace',2);
  const definitions = [
    [1,'Announcements','The latest news, updates and things worth knowing.','spark','#d5953c',0],
    [1,'General discussion','Good conversations start here. Pull up a chair.','chat','#147f8c',0],
    [1,'Introductions','New around here? Tell us a little about yourself.','wave','#9478cb',0],
    [2,'Show & tell','Share something you have been making.','grid','#4d8f68',0],
    [2,'Questions & answers','Ask a question. Find an answer. Help someone along.','help','#5884bc',1],
    [2,'Ideas & feedback','Help shape the next chapter of the community.','bulb','#c78062',0],
    [3,'Staff room','Private conversations for the community team.','shield','#6f7e91',0],
  ];
  definitions.forEach(([category,title,description,icon,color,qa],i) => {
    const id = insertId(s.run('INSERT INTO forums(category_id,title,description,icon,color,is_qa,position) VALUES(?,?,?,?,?,?,?)',category,title,description,icon,color,qa,i));
    s.run('INSERT INTO forum_permissions VALUES(?,?,?,?,?)',id,1,Number(i<6),0,0);
    s.run('INSERT INTO forum_permissions VALUES(?,?,?,?,?)',id,2,Number(i<6),Number(i>0 && i<6),Number(i<6));
    s.run('INSERT INTO forum_permissions VALUES(?,?,?,?,?)',id,3,1,1,1);
  });
  const timestamp = now();
  const welcome = insertId(s.run('INSERT INTO topics(forum_id,author_id,title,tags,pinned,created_at,updated_at) VALUES(?,?,?,?,1,?,?)',1,adminId,'Welcome to our new community',JSON.stringify(['welcome','community']),timestamp,timestamp));
  s.run('INSERT INTO posts(topic_id,author_id,body,created_at) VALUES(?,?,?,?)',welcome,adminId,'# You belong here\n\nThis is our space to share ideas, ask questions and connect. Start with an introduction, explore the forums and make yourself at home.\n\n**A few simple rules**\n- Be kind and constructive.\n- Keep private information private.\n- Share what you know and credit other people’s work.\n\nUse the report button if something needs a moderator’s attention.',timestamp);
  s.run('INSERT INTO follows VALUES(?,?)',welcome,adminId);
  if (!samples) return;
  const members = [['Alex Morgan','#557fb1'],['Jamie Chen','#b67e5e'],['Sam Rivera','#7b65ae'],['Taylor Brooks','#4b8d77']].map(([name,color],i) => insertId(s.run('INSERT INTO users(username,email,color,bio) VALUES(?,?,?,?)',name,`sample-${i}@example.invalid`,color,'Fictional sample member. This account cannot sign in.')));
  const titles = [
    [2,'What are you working on this week?',['weekly','creativity']],
    [2,'The little things that make an online community feel like home',['community']],
    [2,'Your favourite discovery of the month',['recommendations']],
    [3,'Hello everyone — happy to be here',['introductions']],
    [4,'A small project that turned into something bigger',['showcase','design']],
    [5,'How do you find time for a side project?',['help','workflow']],
    [6,'What would make this community better for you?',['feedback']],
    [4,'My latest weekend experiment',['showcase']],
    [7,'Planning our next community update',['staff']],
  ];
  titles.forEach(([forum,title,tags],i) => {
    const time = new Date(Date.now()-(i+1)*3700_000).toISOString(), author = members[i%members.length];
    const id = insertId(s.run('INSERT INTO topics(forum_id,author_id,title,tags,created_at,updated_at) VALUES(?,?,?,?,?,?)',forum,author,title,JSON.stringify(tags),time,time));
    const postId = insertId(s.run('INSERT INTO posts(topic_id,author_id,body,created_at) VALUES(?,?,?,?)',id,author,'I would love to hear what everyone thinks. This is a fictional sample discussion to help you explore your new community.\n\nShare an idea, ask a question, or tell us about your experience.',time));
    if (i<6) {
      s.run('INSERT INTO posts(topic_id,author_id,body,created_at) VALUES(?,?,?,?)',id,members[(i+1)%members.length],'Thanks for starting this conversation! Small, consistent steps have made the biggest difference for me.',time);
      s.run('INSERT INTO reactions VALUES(?,?,?)',postId,members[(i+1)%members.length],'like');
    }
    if (forum === 5) { const answer = s.one('SELECT id FROM posts WHERE topic_id=? ORDER BY id DESC LIMIT 1',id); s.run('UPDATE topics SET solution_post_id=? WHERE id=?',answer.id,id); }
    if (i===0) { const poll = insertId(s.run('INSERT INTO polls(topic_id,question) VALUES(?,?)',id,'What are you creating this week?')); for (const label of ['Something digital','Something physical','Still finding inspiration']) s.run('INSERT INTO poll_options(poll_id,label) VALUES(?,?)',poll,label); }
  });
  const club = insertId(s.run('INSERT INTO clubs(owner_id,name,description,visibility,color,created_at) VALUES(?,?,?,?,?,?)',adminId,'The Makers’ Corner','For curious people who like turning ideas into things. Share work in progress, exchange feedback and learn together.','open','#647b54',timestamp));
  for (const id of [adminId,...members.slice(0,2)]) s.run('INSERT INTO club_members VALUES(?,?,?)',club,id,id === adminId ? 'leader' : 'member');
  s.run('INSERT INTO club_posts(club_id,author_id,body,created_at) VALUES(?,?,?,?)',club,adminId,'Welcome, makers! What would you like to create next?',timestamp);
  s.run('INSERT INTO events(author_id,title,body,location,starts_at,ends_at,created_at) VALUES(?,?,?,?,?,?,?)',adminId,'Community coffee & catch-up','Bring your questions, ideas and a warm drink. An informal chance to meet the people behind the profiles.','Online · link shared by the organiser',new Date(Date.now()+3*86400_000).toISOString(),new Date(Date.now()+3*86400_000+3600_000).toISOString(),timestamp);
  for (const item of [
    ['article','A new home for good conversations','We built this space around a simple idea: the best communities are made by the people in them.\n\nExplore, contribute and help shape what comes next.',{}],
    ['blog','Notes from behind the scenes','A small update on how our community is coming together. Thoughtful conversations matter more than busy feeds.',{}],
    ['page','Community guidelines','Our shared agreement.',{ blocks:[{ type:'heading',text:'Make room for each other' },{ type:'text',text:'Treat people with respect. Disagree with ideas thoughtfully and give others the benefit of the doubt.' },{ type:'callout',text:'Need a hand? Report a post or message a member of the community team.' }] }],
    ['course','Getting started in the community','A short introduction to finding your way around.',{ lessons:[{ title:'Find your people',body:'Explore the forum categories and clubs. Read a few conversations and introduce yourself when you feel ready.' },{ title:'Start a conversation',body:'Choose the right forum, write a clear title and share enough context for other people to join in.' },{ title:'Keep it constructive',body:'Credit your sources, be kind, and use the report button when a moderator should take a look.' }] }],
  ]) s.run('INSERT INTO content(author_id,kind,title,body,metadata,created_at,updated_at) VALUES(?,?,?,?,?,?,?)',adminId,item[0],item[1],item[2],JSON.stringify(item[3]),timestamp,timestamp);
  const bytes = Buffer.from('Welcome to Concourse Community. This is an original sample resource.\n');
  const asset = insertId(s.run('INSERT INTO assets(owner_id,name,mime,bytes,size,created_at) VALUES(?,?,?,?,?,?)',adminId,'welcome.txt','text/plain',bytes,bytes.length,timestamp));
  s.run('INSERT INTO content(author_id,kind,title,body,metadata,asset_id,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?)',adminId,'download','Community welcome pack','A small sample download. Replace it with resources for your own members.',JSON.stringify({ version:'1.0.0',changelog:'Initial sample release.' }),asset,timestamp,timestamp);
}
