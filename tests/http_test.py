"""Real HTTP acceptance tests for the shipped PHP application, using only the Python standard library."""
import base64
import hashlib
import hmac
import http.cookiejar
import json
import os
from pathlib import Path
import re
import socket
import struct
import signal
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.request

ROOT=Path(__file__).resolve().parents[1]
PHP=os.environ.get('PHP_BINARY','php')
PHP_ARGS=[PHP]+(['-c',os.environ['PHP_INI']] if os.environ.get('PHP_INI') else [])
PASSWORD='test-only-correct-horse-password'

class Client:
    def __init__(self,base):
        self.base=base
        self.jar=http.cookiejar.CookieJar()
        self.opener=urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        self.csrf=''
    def request(self,path,method='GET',body=None,headers=None):
        request=urllib.request.Request(self.base+path,data=json.dumps(body).encode() if body is not None else None,method=method,headers={'Content-Type':'application/json','X-CSRF-Token':self.csrf,**(headers or {})})
        try:response=self.opener.open(request,timeout=15)
        except urllib.error.HTTPError as error:response=error
        raw=response.read()
        result=json.loads(raw) if response.headers.get('Content-Type','').startswith('application/json') else raw.decode(errors='replace')
        if isinstance(result,dict) and result.get('csrf'):self.csrf=result['csrf']
        return response.status,result,response.headers
    def get(self,path):return self.request(path)[1]
    def post(self,path,data=None):return self.request(path,'POST',data or {})

class ForumTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp=tempfile.TemporaryDirectory(prefix='concourse-php-test-')
        cls.env=os.environ.copy()
        cls.env['INSTALL_TOKEN']='test-install-token-'+os.urandom(16).hex()
        cls.env['CONCOURSE_CONFIG']=str(Path(cls.temp.name)/'local.php')
        cls.env['CONCOURSE_SQLITE_PATH']=str(Path(cls.temp.name)/'forum.sqlite')
        with socket.socket() as sock:sock.bind(('127.0.0.1',0));cls.port=sock.getsockname()[1]
        cls.base=f'http://127.0.0.1:{cls.port}'
        cls.log=open(Path(cls.temp.name)/'server.log','w+')
        cls.server=subprocess.Popen([*PHP_ARGS,'-S',f'127.0.0.1:{cls.port}','-t','public','public/router.php'],cwd=ROOT,env=cls.env,stdout=cls.log,stderr=cls.log,start_new_session=True)
        cls.owner=Client(cls.base)
        for _ in range(100):
            try:status,session,_=cls.owner.request('/api/session');break
            except (OSError,urllib.error.URLError):time.sleep(.05)
        else:raise RuntimeError('PHP server failed to start.')
        if status!=200:raise RuntimeError(session)
        cls.driver=os.environ.get('TEST_DATABASE_DRIVER','sqlite')
        cls.install={'driver':cls.driver,'prefix':'qa_'+os.urandom(3).hex()+'_','host':os.environ.get('TEST_DB_HOST','127.0.0.1'),'port':int(os.environ.get('TEST_DB_PORT','3306')),'database':os.environ.get('TEST_DB_NAME','concourse_test'),'db_username':os.environ.get('TEST_DB_USER','concourse'),'db_password':os.environ.get('TEST_DB_PASSWORD','test-database-password'),'install_token':cls.env['INSTALL_TOKEN'],'name':'A Different Forum Name','base_url':cls.base,'username':'Owner','email':'owner@example.invalid','password':PASSWORD,'samples':True}
        wrong=cls.owner.post('/api/install/test',{**cls.install,'install_token':'wrong'})
        if wrong[0]!=403:raise RuntimeError(wrong)
        checked=cls.owner.post('/api/install/test',cls.install)
        if checked[0]!=200:raise RuntimeError(checked)
        installed=cls.owner.post('/api/setup',cls.install)
        if installed[0]!=200:raise RuntimeError(installed)
        cls.owner_id=installed[1]['user']['id']
        cls.alice=Client(cls.base);cls.bob=Client(cls.base);cls.charlie=Client(cls.base);cls.guest=Client(cls.base)
        for client,name in [(cls.alice,'Alice'),(cls.bob,'Bob'),(cls.charlie,'Charlie')]:
            client.get('/api/session');registered=client.post('/api/auth/register',{'username':name,'email':name.lower()+'@example.invalid','password':PASSWORD})
            if registered[0]!=200:raise RuntimeError(registered)
            setattr(cls,name.lower()+'_id',registered[1]['user']['id'])
        cls.guest.get('/api/session')
    @classmethod
    def tearDownClass(cls):
        if os.name=='posix':os.killpg(cls.server.pid,signal.SIGTERM)
        else:cls.server.terminate()
        try:cls.server.wait(timeout=5)
        except subprocess.TimeoutExpired:cls.server.kill()
        cleanup=subprocess.run([*PHP_ARGS,'tests/php/cleanup.php'],cwd=ROOT,env=cls.env,text=True,capture_output=True,check=True)
        owned=json.loads(cleanup.stdout)
        for name in owned['assets']:
            if re.fullmatch(r'[a-f0-9]{48}\.bin',name):
                file=ROOT/'storage'/'uploads'/name
                if file.is_file():file.unlink()
        directory=ROOT/'storage'/'sessions'/owned['sessions']
        if directory.is_dir():
            for file in directory.iterdir():
                if file.is_file():file.unlink()
            directory.rmdir()
        cls.log.close();cls.temp.cleanup()
    @classmethod
    def sql(cls,sql,params=None):
        process=subprocess.run([*PHP_ARGS,'tests/php/db.php'],cwd=ROOT,env=cls.env,input=json.dumps({'sql':sql,'params':params or []}),text=True,capture_output=True,check=True)
        return json.loads(process.stdout)['rows']
    def topic(self,client=None,forum=2,**extra):
        result=(client or self.alice).post('/api/topics',{'forum_id':forum,'title':'A test discussion '+os.urandom(3).hex(),'body':'A useful original test discussion.',**extra})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']
    def test_00_installer_name_lock_and_configuration_privacy(self):
        session=self.owner.get('/api/session');self.assertTrue(session['installed']);self.assertEqual(session['settings']['name'],'A Different Forum Name')
        self.assertEqual(self.owner.post('/api/setup',self.install)[0],409)
        self.assertEqual(self.owner.request('/api/admin/overview')[0],200)
        config=Path(self.env['CONCOURSE_CONFIG']).read_text();self.assertIn("'prefix' => '"+self.install['prefix']+"'",config)
        self.assertNotIn('db_password',json.dumps(session));self.assertEqual(self.guest.request('/api/admin/users')[0],401)
    def test_01_csrf_origin_and_role_boundaries(self):
        self.assertEqual(self.alice.request('/api/me','PATCH',{'bio':'forged'},{'X-CSRF-Token':'bad'})[0],403)
        self.assertEqual(self.alice.request('/api/me','PATCH',{'bio':'forged'},{'Origin':'https://attacker.invalid'})[0],403)
        self.assertEqual(self.alice.request('/api/admin/overview')[0],403)
        self.assertEqual(self.guest.post('/api/topics',{})[0],401)
    def test_02_private_forums_search_profiles_and_attachments(self):
        upload=self.owner.post('/api/assets',{'name':'private.txt','base64':base64.b64encode(b'Private staff attachment').decode()});self.assertEqual(upload[0],200,upload[1]);asset=upload[1]['id']
        topic=self.topic(self.owner,forum=4,title='UniqueStaffSecretNeedle',body='HiddenBodyNeedle',attachments=[asset])
        self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],404)
        self.assertEqual(self.alice.get('/api/search?q=HiddenBodyNeedle')['total'],0)
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],404)
        self.assertEqual(self.owner.request(f'/api/assets/{asset}')[0],200)
        self.assertFalse(any(t['id']==topic for t in self.guest.get(f'/api/members/{self.owner_id}')['topics']))
    def test_03_replies_revisions_reactions_bookmarks_and_tags(self):
        topic=self.topic(tags=['Original'])
        reply=self.bob.post(f'/api/topics/{topic}/posts',{'body':'An answer worth reading.'});self.assertEqual(reply[0],200,reply[1]);post=reply[1]['id']
        self.assertEqual(self.alice.request(f'/api/posts/{post}','PATCH',{'body':'Not mine'})[0],403)
        self.assertEqual(self.bob.request(f'/api/posts/{post}','PATCH',{'body':'An edited answer.'})[0],200)
        self.assertEqual(len(self.bob.get(f'/api/posts/{post}/history')['items']),1)
        self.assertEqual(self.alice.post(f'/api/posts/{post}/react',{'kind':'thanks'})[0],200)
        self.assertEqual(self.bob.post(f'/api/posts/{post}/react',{'kind':'like'})[0],400)
        self.bob.post(f'/api/topics/{topic}/bookmark');self.assertTrue(any(t['id']==topic for t in self.bob.get('/api/topics?filter=bookmarks')['items']))
        self.assertEqual(self.guest.get(f'/api/topics/{topic}')['tags'],['original'])
    def test_04_multiple_poll_questions_choices_and_close_dates(self):
        topic=self.topic(polls=[{'question':'Pick two','options':['One','Two','Three'],'max_choices':2},{'question':'A second question','options':['Yes','No']}])
        polls=self.bob.get(f'/api/topics/{topic}')['polls'];self.assertEqual(len(polls),2)
        ids=[p['id'] for p in polls[0]['options']]
        self.assertEqual(self.bob.post(f'/api/polls/{polls[0]["id"]}/vote',{'option_ids':ids[:2]})[0],200)
        self.assertEqual(self.bob.post(f'/api/polls/{polls[0]["id"]}/vote',{'option_ids':ids})[0],400)
        self.bob.post(f'/api/polls/{polls[0]["id"]}/vote',{'option_ids':[ids[2]]})
        self.assertEqual(sum(p['votes'] for p in self.bob.get(f'/api/topics/{topic}')['polls'][0]['options']),1)
    def test_05_approval_nested_forums_and_cycle_rejection(self):
        structure=self.owner.get('/api/admin/forums');base={'category_id':structure['categories'][0]['id'],'title':'Nested approval forum','description':'Moderated forum','parent_id':2,'require_approval':True,'permissions':[{'group_id':1,'can_view':True},{'group_id':2,'can_view':True,'can_create':True,'can_reply':True},{'group_id':3,'can_view':True,'can_create':True,'can_reply':True}]}
        created=self.owner.post('/api/admin/forums',base);self.assertEqual(created[0],200,created[1]);forum=created[1]['id']
        topic=self.topic(forum=forum);self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],404)
        queue=self.owner.get('/api/moderation')['queue'];post=next(p for p in queue if p['topic_id']==topic)
        self.assertEqual(self.owner.post(f'/api/moderation/posts/{post["id"]}',{'action':'approve'})[0],200)
        self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],200)
        self.assertEqual(self.owner.request(f'/api/admin/forums/{forum}','PATCH',{**base,'parent_id':forum})[0],400)
    def test_06_split_merge_recycle_and_lock(self):
        topic=self.topic();post=self.bob.post(f'/api/topics/{topic}/posts',{'body':'Move this reply to another topic.'})[1]['id']
        split=self.owner.post('/api/moderation/split',{'topic_id':topic,'post_ids':[post],'title':'A split discussion'});self.assertEqual(split[0],200,split[1]);other=split[1]['id']
        self.assertEqual(self.guest.get(f'/api/topics/{other}')['posts'][0]['id'],post)
        self.assertEqual(self.owner.post('/api/moderation/merge',{'target_id':topic,'source_ids':[other]})[0],200)
        self.owner.post(f'/api/moderation/topics/{topic}',{'action':'lock'});self.assertEqual(self.bob.post(f'/api/topics/{topic}/posts',{'body':'Blocked by lock.'})[0],403)
        self.owner.post(f'/api/moderation/topics/{topic}',{'action':'delete'});self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],404)
        self.owner.post(f'/api/moderation/topics/{topic}',{'action':'restore'});self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],200)
    def test_07_private_messages_attachments_and_leave(self):
        thread=self.alice.post('/api/messages',{'recipients':[self.bob_id],'title':'Private test','body':'Participants only.'});self.assertEqual(thread[0],200,thread[1]);thread=thread[1]['id']
        self.assertEqual(self.owner.request(f'/api/messages/{thread}')[0],404)
        self.assertEqual(self.bob.request(f'/api/messages/{thread}')[0],200)
        self.assertTrue(any(m['read_at'] for m in self.alice.get(f'/api/messages/{thread}')['members']))
        self.assertEqual(self.bob.post(f'/api/messages/{thread}/leave')[0],200)
        self.assertEqual(self.bob.request(f'/api/messages/{thread}')[0],404)
    def test_08_closed_private_clubs_invites_and_ownership(self):
        club=self.alice.post('/api/clubs',{'name':'Closed test club','description':'A club with approval.','visibility':'closed'})[1]['id']
        self.alice.post(f'/api/clubs/{club}/posts',{'body':'A members-only conversation.'})
        self.assertEqual(self.bob.get(f'/api/clubs/{club}')['posts'],[])
        self.assertEqual(self.bob.post(f'/api/clubs/{club}/join')[1]['status'],'pending')
        self.alice.post(f'/api/clubs/{club}/members',{'user_id':self.bob_id,'status':'member'})
        self.assertEqual(len(self.bob.get(f'/api/clubs/{club}')['posts']),1)
        self.alice.post(f'/api/clubs/{club}/members',{'user_id':self.bob_id,'status':'owner'})
        self.assertEqual(self.alice.post(f'/api/clubs/{club}/leave')[0],200)
        private=self.alice.post('/api/clubs',{'name':'Private test club','description':'Hidden from nonmembers.','visibility':'private'})[1]['id']
        self.assertEqual(self.bob.request(f'/api/clubs/{private}')[0],404)
        self.alice.post(f'/api/clubs/{private}/members',{'user_id':self.bob_id,'status':'invited'})
        self.assertEqual(self.bob.post(f'/api/clubs/{private}/join')[1]['status'],'member')
    def test_09_events_recurrence_rsvp_and_calendar_export(self):
        data={'title':'A recurring gathering','body':'Meet the community every week.','location':'Online','starts_at':'2027-01-01T18:00:00Z','ends_at':'2027-01-01T19:00:00Z','recurrence':'weekly'}
        event=self.alice.post('/api/calendar',data);self.assertEqual(event[0],200,event[1]);event=event[1]['id']
        self.bob.post(f'/api/calendar/{event}/rsvp',{'response':'going'})
        self.assertEqual(self.alice.get(f'/api/calendar/{event}/attendees')['items'][0]['id'],self.bob_id)
        self.assertIn('RRULE:FREQ=WEEKLY',self.guest.get(f'/api/calendar/{event}/ical'))
        self.assertEqual(self.bob.request(f'/api/calendar/{event}','PATCH',data)[0],403)
    def test_10_content_revisions_moderation_and_release_history(self):
        blog=self.alice.post('/api/content',{'kind':'blog','title':'A sample blog entry','body':'An original entry.'});self.assertEqual(blog[0],200,blog[1]);blog=blog[1]['id']
        self.bob.post(f'/api/content/{blog}/comments',{'body':'A public comment.'});comment=self.guest.get(f'/api/content/{blog}')['comments'][0]['id']
        self.bob.post(f'/api/comments/{comment}/report',{'reason':'Please review this test comment.'})
        self.owner.post('/api/moderation/items',{'type':'comment','id':comment});self.assertEqual(self.guest.get(f'/api/content/{blog}')['comments'],[])
        self.alice.request(f'/api/content/{blog}','PATCH',{'title':'An edited blog entry','body':'Updated content.'})
        self.assertEqual(len(self.alice.get(f'/api/content/{blog}/history')['items']),1)
        uploads=[]
        for version in ['1.0','2.0']:
            uploaded=self.alice.post('/api/assets',{'name':f'file-{version}.txt','base64':base64.b64encode(('Version '+version).encode()).decode()});self.assertEqual(uploaded[0],200,uploaded[1]);uploads.append(uploaded[1]['id'])
        download=self.alice.post('/api/content',{'kind':'download','title':'A versioned download','body':'A release.','asset_id':uploads[0],'metadata':{'version':'1.0','changelog':'First release'}})[1]['id']
        self.alice.request(f'/api/content/{download}','PATCH',{'title':'A versioned download','body':'Another release.','asset_id':uploads[1],'metadata':{'version':'2.0','changelog':'Second release'}})
        releases=self.guest.get(f'/api/content/{download}')['releases'];self.assertEqual(len(releases),2)
        self.assertIn('Version 1.0',self.guest.get(f'/api/content/{download}/download?release={releases[1]["id"]}'))
    def test_11_courses_stable_ids_quiz_grading_and_certificates(self):
        meta={'lessons':[{'id':'stable-first','title':'First lesson','body':'Learn something useful.'}],'quiz':[{'question':'Which is correct?','options':['One','Two'],'correct':1}],'pass_percent':100}
        course=self.owner.post('/api/content',{'kind':'course','title':'A graded course','body':'Learn and demonstrate understanding.','metadata':meta});self.assertEqual(course[0],200,course[1]);course=course[1]['id']
        visible=self.alice.get(f'/api/content/{course}');self.assertNotIn('correct',visible['metadata']['quiz'][0])
        self.alice.post(f'/api/content/{course}/progress',{'lesson_id':'stable-first'})
        self.assertFalse(self.alice.post(f'/api/content/{course}/quiz',{'answers':[0]})[1]['passed'])
        self.assertTrue(self.alice.post(f'/api/content/{course}/quiz',{'answers':[1]})[1]['passed'])
        complete=self.alice.get(f'/api/content/{course}');self.assertIsNotNone(complete['certificate'])
        self.assertEqual(self.guest.get('/api/certificates/'+complete['certificate']['code'])['username'],'Alice')
    def test_12_drafts_saved_streams_and_api_token_scopes(self):
        self.alice.post('/api/me/drafts',{'key':'reply:test','body':'A server-side draft.'});self.assertTrue(self.alice.get('/api/me/drafts')['items'])
        stream=self.alice.post('/api/me/streams',{'name':'My filter','filters':{'author':self.bob_id,'sort':'oldest'}});self.assertEqual(stream[0],200)
        token=self.alice.post('/api/me/tokens',{'name':'Read-only integration','scopes':['read']});self.assertEqual(token[0],200,token[1]);token=token[1]
        self.assertEqual(self.guest.request('/api/me',headers={'Authorization':'Bearer '+token['token']})[0],200)
        self.assertEqual(self.guest.request('/api/me','PATCH',{'bio':'Forbidden'},{'Authorization':'Bearer '+token['token']})[0],403)
        self.alice.request(f'/api/me/tokens/{token["id"]}','DELETE',{})
        self.assertEqual(self.guest.request('/api/me',headers={'Authorization':'Bearer '+token['token']})[0],401)
    def test_13_seo_sitemap_and_safe_rendering(self):
        topic=self.topic(title='SEO & escaping <script>',body='<script>alert(1)</script>\n**Safe formatting**')
        status,html,_=self.guest.request(f'/topic/{topic}');self.assertEqual(status,200,html);self.assertIn('&lt;script&gt;',html);self.assertNotIn('<script>alert',html);self.assertIn('rel="canonical"',html)
        sitemap=self.guest.get('/sitemap.xml');self.assertIn(f'/topic/{topic}',sitemap)
        private=self.topic(self.owner,forum=4,title='Private SEO test');self.assertNotIn(f'/topic/{private}<',sitemap)
    def test_14_structured_pages_database_and_approval(self):
        database=self.owner.post('/api/admin/databases',{'title':'Knowledge library','fields':[{'key':'reference','label':'Reference URL','type':'url','required':True}],'member_submissions':True});self.assertEqual(database[0],200,database[1]);database=database[1]['id']
        record=self.alice.post(f'/api/databases/{database}/records',{'title':'A useful record','values':{'reference':'https://example.com'}});self.assertEqual(record[0],200,record[1]);record=record[1]['id']
        self.assertEqual(self.guest.get(f'/api/databases/{database}/records')['total'],0)
        self.owner.post(f'/api/admin/records/{record}/approve')
        self.assertEqual(self.guest.get(f'/api/databases/{database}/records')['total'],1)
        self.assertEqual(self.owner.post('/api/content',{'kind':'page','title':'My page','body':'','metadata':{'layout':'two','blocks':[{'type':'record_feed','database_id':database,'limit':5}]}})[0],200)
    def test_15_custom_groups_and_owner_protection(self):
        group=self.owner.post('/api/admin/groups',{'name':'Custom access group','min_posts':2});self.assertEqual(group[0],200,group[1])
        self.assertEqual(self.owner.request(f'/api/admin/users/{self.owner_id}','PATCH',{'role':'member'})[0],400)
        self.assertEqual(self.owner.request(f'/api/admin/users/{self.owner_id}','PATCH',{'banned':True})[0],400)
    def test_16_gallery_albums_profile_images_and_private_files(self):
        image='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j0uoAAAAASUVORK5CYII='
        upload=self.alice.post('/api/assets',{'name':'profile.png','base64':image});self.assertEqual(upload[0],200,upload[1]);asset=upload[1]['id']
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],404)
        self.assertEqual(self.alice.request('/api/me','PATCH',{'bio':'A profile','location':'Somewhere','signature':'My signature','avatar_id':asset})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],200)
        self.assertEqual(self.bob.request('/api/me','PATCH',{'avatar_id':asset})[0],400)
        album=self.alice.post('/api/albums',{'title':'Test image album','description':'A real image fixture.'});self.assertEqual(album[0],200,album[1])
        item=self.alice.post('/api/content',{'kind':'gallery','title':'A gallery image','body':'An original image fixture.','album_id':album[1]['id'],'asset_id':asset,'metadata':{'images':[asset]}});self.assertEqual(item[0],200,item[1])
        self.assertEqual(self.guest.get(f'/api/content/{item[1]["id"]}')['images'][0]['id'],asset)
    def test_17_scoped_moderators_and_restricted_administrators(self):
        client=Client(self.base);client.get('/api/session')
        result=client.post('/api/auth/register',{'username':'Scoped Moderator','email':'scoped@example.invalid','password':PASSWORD});self.assertEqual(result[0],200,result[1]);member=result[1]['user']['id']
        self.assertEqual(self.owner.request(f'/api/admin/users/{member}','PATCH',{'role':'moderator','scopes':[{'forum_id':2,'capabilities':['hide','edit','approve']}]})[0],200)
        self.assertEqual(client.post('/api/auth/login',{'identity':'Scoped Moderator','password':PASSWORD})[0],200)
        allowed=self.topic();other=self.topic(forum=3)
        first=self.owner.get(f'/api/topics/{allowed}')['posts'][0]['id'];second=self.owner.get(f'/api/topics/{other}')['posts'][0]['id']
        self.assertEqual(client.post(f'/api/moderation/posts/{first}',{})[0],200)
        self.assertEqual(client.post(f'/api/moderation/posts/{second}',{})[0],403)
        self.assertEqual(client.request('/api/admin/users')[0],403)
        self.assertEqual(self.owner.request(f'/api/admin/users/{member}','PATCH',{'role':'admin','admin_permissions':['members']})[0],200)
        self.assertEqual(client.post('/api/auth/login',{'identity':'Scoped Moderator','password':PASSWORD})[0],200)
        self.assertEqual(client.request('/api/admin/users')[0],200)
        self.assertEqual(client.request('/api/admin/forums')[0],403)
        self.assertEqual(client.request('/api/admin/settings')[0],403)
        self.assertEqual(client.request(f'/api/admin/users/{self.owner_id}','PATCH',{'role':'member'})[0],403)
    def test_18_case_insensitive_names_and_private_parent_inheritance(self):
        client=Client(self.base);client.get('/api/session')
        self.assertEqual(client.post('/api/auth/register',{'username':'oWnEr','email':'different@example.invalid','password':PASSWORD})[0],409)
        created=self.owner.post('/api/admin/forums',{'category_id':1,'parent_id':4,'title':'Child of a private forum','description':'Inherited visibility','permissions':[{'group_id':1,'can_view':True},{'group_id':2,'can_view':True,'can_create':True,'can_reply':True}]});self.assertEqual(created[0],200,created[1]);forum=created[1]['id']
        topic=self.topic(self.owner,forum=forum)
        self.assertEqual(self.guest.request(f'/api/topics/{topic}')[0],404)
        self.assertFalse(any(f['id']==forum for category in self.guest.get('/api/forums')['categories'] for f in category['forums']))
    def test_19_theme_settings_permissions_validation_and_persistence(self):
        self.assertEqual(self.guest.request('/api/admin/appearance')[0],401)
        self.assertEqual(self.alice.request('/api/admin/appearance')[0],403)
        original=self.owner.get('/api/admin/appearance')
        changed=self.owner.request('/api/admin/appearance','PATCH',{'light':{'accent':'#6d28d9'},'font':'serif','font_size':16,'content_width':1200,'radius':14,'density':'compact','hero':False})
        self.assertEqual(changed[0],200,changed[1])
        saved=self.owner.get('/api/admin/appearance')['theme'];self.assertEqual(saved['light']['accent'],'#6d28d9');self.assertEqual(saved['radius'],14)
        self.assertEqual(saved['dark'],original['theme']['dark'])
        css=self.guest.get('/api/appearance/style');self.assertIn('--accent:#6d28d9;',css);self.assertIn('--content-width:1200px',css);self.assertIn('.main .hero{display:none}',css)
        for invalid in [{'font':'url(https://evil.invalid)'},{'light':{'accent':'red;display:none'}},{'radius':1000},{'sidebar':'false'},{'css':'body{display:none}'}]:
            self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',invalid)[0],400)
        self.assertEqual(self.owner.get('/api/admin/appearance')['theme'],saved)
        self.assertIn('community-theme',self.guest.get('/'))
        self.owner.request('/api/admin/appearance','PATCH',{'light':original['theme']['light'],'font':'system','font_size':14,'content_width':1680,'radius':8,'density':'comfortable','hero':True})
    def test_20_language_selection_import_fallback_and_rtl(self):
        self.assertEqual(self.alice.request('/api/admin/languages')[0],403)
        packs=self.owner.get('/api/admin/languages');self.assertEqual(packs['source']['code'],'en');self.assertGreater(len(packs['source']['messages']),500)
        self.assertEqual(self.guest.request('/api/session',headers={'Accept-Language':'fr-CA, de;q=0.8'})[1]['settings']['language'],'fr')
        arabic=self.guest.request('/',headers={'Accept-Language':'ar'})[1];self.assertIn('lang="ar" dir="rtl"',arabic)
        pack={'code':'zh-Hant-TW','name':'繁體中文','direction':'ltr','messages':{'Forums':'討論區','Theme settings':'佈景主題設定','Welcome {0}':'歡迎 {0}'}}
        self.assertEqual(self.owner.post('/api/admin/languages/packs',pack)[0],200)
        enabled=self.guest.get('/api/languages')['enabled']
        self.assertIn('zh-hant-tw',enabled)
        status,result,_=self.owner.request('/api/admin/languages','PATCH',{'default':'zh-hant-tw','automatic':False,'enabled':['en','ar','zh-hant-tw']});self.assertEqual(status,200,result)
        selected=self.guest.get('/api/session')['settings'];self.assertEqual(selected['language'],'zh-hant-tw')
        custom=self.guest.get('/api/languages/zh-hant-tw');self.assertEqual(custom['messages']['Forums'],'討論區');self.assertNotIn('Unread content',custom['messages'])
        self.assertEqual(self.guest.request('/api/languages/fr')[0],404)
        chosen=self.guest.request('/api/session',headers={'Cookie':'concourse_language=ar'})[1]['settings'];self.assertEqual(chosen['language'],'ar')
        self.assertEqual(self.owner.request('/api/admin/languages','PATCH',{'default':'fr','automatic':False,'enabled':['en']})[0],400)
        self.assertEqual(self.owner.post('/api/admin/languages/packs',{**pack,'code':'../config/local.php'})[0],400)
        self.assertEqual(self.owner.post('/api/admin/languages/packs',{**pack,'messages':{'Forums':'<img src=x onerror=alert(1)>'}})[0],400)
        self.assertEqual(self.owner.post('/api/admin/languages/packs',{**pack,'messages':{'Welcome {0}':'歡迎'}})[0],400)
        self.assertEqual(self.owner.post('/api/admin/languages/packs',{**pack,'code':'en'})[0],400)
        self.owner.request('/api/admin/languages','PATCH',{'default':'en','automatic':True,'enabled':['en','de','fr','es','ar','zh-hant-tw']})
    def test_21_large_pack_chunks_and_logo_authorisation(self):
        # More than a MariaDB TEXT column: the pack must round-trip across chunks.
        phrases={f'Phrase number {i}':('翻譯內容'*12)+str(i) for i in range(500)}
        pack={'code':'ja','name':'日本語','direction':'ltr','messages':phrases}
        result=self.owner.post('/api/admin/languages/packs',pack);self.assertEqual(result[0],200,result[1])
        self.assertEqual(self.owner.get('/api/admin/languages/ja')['messages'],phrases)
        # A much smaller replacement removes stale chunks instead of leaking old phrases.
        pack['messages']={'Forums':'フォーラム'};self.assertEqual(self.owner.post('/api/admin/languages/packs',pack)[0],200)
        self.assertEqual(self.owner.get('/api/admin/languages/ja')['messages'],pack['messages'])
        png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aarsAAAAASUVORK5CYII='
        upload=self.owner.post('/api/assets',{'name':'logo.png','base64':png});self.assertEqual(upload[0],200,upload[1]);asset=upload[1]['id']
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],404)
        self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'logo_id':asset})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],200)
        self.owner.request('/api/admin/appearance','PATCH',{'logo_id':None})
        self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],404)

    def test_80_email_tokens_are_single_use_and_expire(self):
        self.charlie.post('/api/me/verify')
        body=self.sql('SELECT body FROM {mail_queue} WHERE recipient=? ORDER BY id DESC LIMIT 1',['charlie@example.invalid'])[0]['body']
        token=re.search(r'token=([a-f0-9]{64})',body).group(1)
        self.assertEqual(self.guest.post('/api/auth/verify',{'token':token})[0],200)
        self.assertEqual(self.guest.post('/api/auth/verify',{'token':token})[0],400)
        self.charlie.post('/api/auth/forgot',{'email':'charlie@example.invalid'})
        body=self.sql('SELECT body FROM {mail_queue} WHERE recipient=? ORDER BY id DESC LIMIT 1',['charlie@example.invalid'])[0]['body'];token=re.search(r'token=([a-f0-9]{64})',body).group(1)
        self.assertEqual(self.guest.post('/api/auth/reset',{'token':token,'password':'new-test-password-12345'})[0],200)
        self.assertEqual(self.charlie.request('/api/me')[0],401)
        self.assertEqual(self.guest.post('/api/auth/reset',{'token':token,'password':'another-test-password'})[0],400)
    def test_81_two_factor_setup_login_and_recovery(self):
        setup=self.bob.post('/api/me/mfa/setup',{'password':PASSWORD});self.assertEqual(setup[0],200,setup[1]);secret=setup[1]['secret']
        def otp(offset=0):
            key=base64.b32decode(secret);digest=hmac.new(key,struct.pack('>Q',int(time.time()+offset)//30),hashlib.sha1).digest();offset=digest[-1]&15
            return str((struct.unpack('>I',digest[offset:offset+4])[0]&0x7fffffff)%1000000).zfill(6)
        enabled=self.bob.post('/api/me/mfa/enable',{'code':otp()});self.assertEqual(enabled[0],200,enabled[1]);codes=enabled[1]['recovery_codes']
        other=Client(self.base);other.get('/api/session')
        self.assertEqual(other.post('/api/auth/login',{'identity':'Bob','password':PASSWORD})[0],403)
        self.assertEqual(other.post('/api/auth/login',{'identity':'Bob','password':PASSWORD,'code':codes[0]})[0],200)
        another=Client(self.base);another.get('/api/session');self.assertEqual(another.post('/api/auth/login',{'identity':'Bob','password':PASSWORD,'code':codes[0]})[0],403)
        self.assertEqual(other.post('/api/me/mfa/disable',{'password':PASSWORD,'code':otp(30)})[0],200)
    def test_90_suspension_revokes_sessions_and_ignores_block_messages(self):
        self.bob.get('/api/session');self.assertEqual(self.bob.post('/api/auth/login',{'identity':'Bob','password':PASSWORD})[0],200)
        self.alice.post('/api/me/ignore',{'user_id':self.bob_id})
        self.assertEqual(self.bob.post('/api/messages',{'recipients':[self.alice_id],'title':'Blocked message','body':'Should be blocked.'})[0],403)
        result=self.owner.post(f'/api/admin/users/{self.bob_id}/restriction',{'action':'permanent','reason':'Permanent account restriction regression.'});self.assertEqual(result[0],200,result[1]);self.assertEqual(self.bob.request('/api/me')[0],401)

if __name__=='__main__':unittest.main(verbosity=2)
