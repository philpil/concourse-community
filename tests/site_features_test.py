"""Calendar ranges, custom pages, menus, plugin lifecycle and Shout Box through real HTTP."""
import concurrent.futures
import json
import os
import unittest
from urllib.parse import urlencode
import http_test as base


class SiteFeaturesTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        os.environ['PHP_CLI_SERVER_WORKERS']='4'
        base.ForumTests.setUpClass();cls.fixture=base.ForumTests
        for key in ['owner','owner_id','guest','alice','alice_id','base']:
            setattr(cls,key,getattr(cls.fixture,key))

    @classmethod
    def tearDownClass(cls):cls.fixture.tearDownClass()
    def sql(self,sql,args=None):return self.fixture.sql(sql,args)
    def setUp(self):
        self.sql('DELETE FROM {rate_limits}')
        self.sql("DELETE FROM {settings} WHERE setting_key IN ('navigation_config','plugin_shoutbox_state')")
        self.sql("DELETE FROM {settings} WHERE setting_key LIKE ? ESCAPE '='",['plugin=_shoutbox=_r=_%'])
    def account(self,role='member',permissions=None):
        name='Site'+os.urandom(4).hex()
        self.sql('INSERT INTO {users}(username,username_key,email,password_hash,role,admin_permissions,created_at,verified) SELECT ?,?,?,password_hash,?,?,created_at,1 FROM {users} WHERE id=?',[name,name.lower(),name.lower()+'@example.invalid',role,json.dumps(permissions or []),self.owner_id])
        uid=self.sql('SELECT id FROM {users} WHERE username=?',[name])[0]['id'];client=base.Client(self.base);client.get('/api/session')
        self.assertEqual(client.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})[0],200)
        return client,uid
    def event(self,start,end,recurrence='none',**extra):
        result=self.owner.post('/api/calendar',{'title':'Calendar regression','body':'A calendar regression event.','location':'Online','starts_at':start,'ends_at':end,'recurrence':recurrence,**extra})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']
    def period(self,start,end,client=None):return (client or self.guest).get('/api/calendar?'+urlencode({'from':start,'to':end}))
    def page(self,**extra):
        result=self.owner.post('/api/admin/pages',{'title':'Custom page '+os.urandom(3).hex(),'body':'A custom introduction.','metadata':{'blocks':[{'type':'text','text':'A page body.'}]},**extra})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']
    def link(self,id,type='route',target='/events',**extra):return {'id':id,'label':id,'type':type,'target':target,'icon':'file','audience':'everyone','enabled':True,**extra}
    def enable(self,**extra):
        body={'enabled':True,'settings':{'title':'Shout Box','max_length':300,'history_limit':30,'guest_read':True},**extra}
        result=self.owner.request('/api/admin/plugins/shoutbox','PATCH',body);self.assertEqual(result[0],200,result[1]);return body

    def test_01_calendar_recurring_month_week_leap_and_overlap(self):
        monthly=self.event('2024-01-31T12:00:00Z','2024-01-31T13:00:00Z','monthly')
        self.assertFalse([e for e in self.period('2024-02-01T00:00:00Z','2024-03-01T00:00:00Z')['occurrences']if e['id']==monthly])
        march=[e for e in self.period('2024-03-01T00:00:00Z','2024-04-01T00:00:00Z')['occurrences']if e['id']==monthly]
        self.assertEqual([e['starts_at']for e in march],['2024-03-31T12:00:00Z']);self.assertEqual(march[0]['series_starts_at'],'2024-01-31T12:00:00Z')
        weekly=self.event('2024-01-01T10:00:00Z','2024-01-01T11:00:00Z','weekly')
        week=self.period('2026-10-05T00:00:00Z','2026-10-12T00:00:00Z')
        self.assertEqual([e['starts_at']for e in week['occurrences']if e['id']==weekly],['2026-10-05T10:00:00Z'])
        leap=self.event('2024-02-29T10:00:00Z','2024-02-29T11:00:00Z','yearly')
        self.assertFalse([e for e in self.period('2025-02-01T00:00:00Z','2025-03-01T00:00:00Z')['occurrences']if e['id']==leap])
        self.assertTrue([e for e in self.period('2028-02-01T00:00:00Z','2028-03-01T00:00:00Z')['occurrences']if e['id']==leap])
        overnight=self.event('2026-10-05T23:00:00Z','2026-10-06T01:00:00Z')
        self.assertTrue([e for e in self.period('2026-10-06T00:00:00Z','2026-10-07T00:00:00Z')['occurrences']if e['id']==overnight])
        self.assertFalse([e for e in self.period('2026-10-06T01:00:00Z','2026-10-07T00:00:00Z')['occurrences']if e['id']==overnight])

    def test_02_calendar_privacy_and_range_limits(self):
        club=self.owner.post('/api/clubs',{'name':'Private calendar','description':'A private calendar test club.','visibility':'private'})[1]['id']
        event=self.event('2026-10-01T12:00:00Z','2026-10-01T13:00:00Z','weekly',club_id=club)
        for client in [self.guest,self.alice]:
            result=self.period('2026-10-01T00:00:00Z','2026-11-01T00:00:00Z',client)
            self.assertNotIn(event,[e['id']for e in result['items']]);self.assertNotIn(event,[e['id']for e in result['occurrences']])
        self.assertIn(event,[e['id']for e in self.period('2026-10-01T00:00:00Z','2026-11-01T00:00:00Z',self.owner)['occurrences']])
        for query in [{'from':'bad','to':'bad'},{'from':'2026-10-01'},{'from':'2026-10-01','to':'2026-09-01'},{'from':'2026-01-01','to':'2026-12-01'}]:
            self.assertEqual(self.guest.request('/api/calendar?'+urlencode(query))[0],400)

    def test_03_custom_pages_drafts_publishing_revisions_and_roles(self):
        pid=self.page();self.assertEqual(self.guest.request(f'/api/content/{pid}')[0],404)
        self.assertIn(pid,[p['id']for p in self.owner.get('/api/admin/pages')['items']])
        self.assertEqual(self.owner.request(f'/api/admin/pages/{pid}','PATCH',{'title':'Published guide','published':True})[0],200)
        page=self.guest.get(f'/api/content/{pid}');self.assertEqual(page['body'],'A custom introduction.');self.assertEqual(page['metadata']['blocks'][0]['text'],'A page body.')
        self.assertEqual(len(self.owner.get(f'/api/content/{pid}/history')['items']),1)
        self.assertEqual(self.owner.request(f'/api/admin/pages/{pid}','PATCH',{'publish_at':'2099-01-01T00:00:00Z'})[0],200)
        self.assertEqual(self.guest.request(f'/api/content/{pid}')[0],404)
        content_admin,_=self.account('admin',['content']);settings,_=self.account('admin',['settings'])
        self.assertEqual(content_admin.request(f'/api/admin/pages/{pid}','PATCH',{'publish_at':None})[0],200)
        self.assertEqual(self.guest.request(f'/api/content/{pid}')[0],200)
        for client,expected in [(self.guest,401),(self.alice,403),(settings,403)]:
            self.assertEqual(client.request('/api/admin/pages')[0],expected)
            self.assertEqual(client.post('/api/admin/pages',{'title':'Unauthorized page'})[0],expected)
        for values in [{'title':'x'},{'published':1},{'published':None},{'metadata':{'blocks':[{'type':'script','text':'alert(1)'}]}},{'metadata':{'blocks':[{'type':'text','text':'x'}]*41}}]:
            self.assertEqual(self.owner.request(f'/api/admin/pages/{pid}','PATCH',values)[0],400)
        self.assertEqual(self.owner.request(f'/api/admin/pages/{pid}','PATCH',{'title':'Forged write'},{'X-CSRF-Token':'wrong'})[0],403)

    def test_04_menu_filtering_order_pages_audiences_and_validation(self):
        public=self.page(published=True);draft=self.page();private=self.page(published=True,metadata={'allowed_groups':[3]})
        items=[self.link('public','page',public),self.link('draft','page',draft),self.link('private','page',private),self.link('external','external','https://example.com/docs'),self.link('members',audience='members'),self.link('guests',audience='guests')]
        menus={'primary':items,'sidebar':[self.link('sidebar',label='Custom events')]}
        self.assertEqual(self.owner.request('/api/admin/navigation','PATCH',{'menus':menus})[0],200)
        self.assertEqual([i['id']for i in self.guest.get('/api/navigation')['menus']['primary']],['public','external','guests'])
        self.assertEqual([i['id']for i in self.alice.get('/api/session')['settings']['menus']['primary']],['public','external','members'])
        self.assertIn('private',[i['id']for i in self.owner.get('/api/navigation')['menus']['primary']])
        self.owner.request(f'/api/admin/pages/{public}','PATCH',{'published':False})
        self.assertNotIn('public',[i['id']for i in self.guest.get('/api/navigation')['menus']['primary']])
        settings,_=self.account('admin',['settings']);self.assertEqual(settings.request('/api/admin/navigation')[0],200)
        self.assertNotIn(private,[p['id']for p in settings.get('/api/admin/navigation')['pages']])
        for client,expected in [(self.guest,401),(self.alice,403)]:self.assertEqual(client.request('/api/admin/navigation','PATCH',{'menus':menus})[0],expected)
        for invalid in [self.link('x','external','javascript:alert(1)'),self.link('x',target='//attacker.invalid'),self.link('x',icon='<svg>'),self.link('x','page',99999999)]:
            self.assertEqual(self.owner.request('/api/admin/navigation','PATCH',{'menus':{'primary':[invalid],'sidebar':[]}})[0],400)
        for invalid in [[self.link('same')]*2,[self.link('x'+str(i))for i in range(31)]]:
            self.assertEqual(self.owner.request('/api/admin/navigation','PATCH',{'menus':{'primary':invalid,'sidebar':[]}})[0],400)

    def test_05_plugin_enable_disable_permissions_and_private_source(self):
        self.assertFalse(next(p for p in self.owner.get('/api/admin/plugins')['items'] if p['id']=='shoutbox')['enabled'])
        self.assertEqual(self.guest.request('/api/plugins/shoutbox/messages')[0],404)
        settings,_=self.account('admin',['settings']);system,_=self.account('admin',['system'])
        for client,expected in [(self.guest,401),(self.alice,403),(settings,403)]:
            self.assertEqual(client.request('/api/admin/plugins')[0],expected)
            self.assertEqual(client.request('/api/admin/plugins/shoutbox','PATCH',{'enabled':True,'settings':{}})[0],expected)
        self.assertEqual(system.request('/api/admin/plugins/shoutbox','PATCH',{'enabled':True,'settings':{}})[0],200)
        descriptor=self.guest.get('/api/session')['settings']['plugins'][0];self.assertEqual(descriptor['id'],'shoutbox');self.assertEqual(descriptor['blocks'][0]['key'],'main')
        self.assertIn('plugin_shoutbox_main',[b['id']for b in self.owner.get('/api/admin/appearance')['theme']['home_blocks']])
        self.assertEqual(self.guest.request('/plugin-shoutbox.js')[0],200)
        for path in ['/plugins/shoutbox/plugin.php','/plugins/shoutbox/manifest.json']:
            self.assertEqual(self.guest.request(path)[0],404)
        self.assertEqual(self.owner.request('/api/admin/plugins/shoutbox','PATCH',{'enabled':False,'settings':{}})[0],200)
        self.assertEqual(self.guest.get('/api/session')['settings']['plugins'],[])
        self.assertEqual(self.guest.request('/api/plugins/shoutbox/messages')[0],404)
        self.assertEqual(self.owner.request('/api/admin/plugins/shoutbox','PATCH',{'enabled':True,'settings':{'max_length':10000}})[0],400)

    def test_06_shoutbox_post_read_moderation_and_approval_boundaries(self):
        self.enable();member,uid=self.account();other,_=self.account();message=member.post('/api/plugins/shoutbox/messages',{'body':'<img src=x onerror=alert(1)>'})
        self.assertEqual(message[0],200,message[1]);mid=message[1]['id'];self.assertEqual(len(mid),64)
        self.assertEqual(self.guest.get('/api/plugins/shoutbox/messages')['items'][0]['author']['id'],uid)
        self.assertEqual(self.guest.post('/api/plugins/shoutbox/messages',{'body':'Guest write'})[0],401)
        self.assertEqual(other.request('/api/plugins/shoutbox/messages/'+mid,'DELETE',{})[0],403)
        scoped,sid=self.account('moderator');self.sql('INSERT INTO {moderator_scopes}(user_id,forum_id,capabilities) VALUES(?,?,?)',[sid,2,'["edit"]'])
        self.assertEqual(scoped.request('/api/plugins/shoutbox/messages/'+mid,'DELETE',{})[0],403)
        self.assertEqual(member.request('/api/plugins/shoutbox/messages/'+mid,'DELETE',{})[0],200)
        self.assertEqual(self.guest.get('/api/plugins/shoutbox/messages')['items'],[])
        self.sql('UPDATE {users} SET approval_required=1 WHERE id=?',[uid]);self.assertEqual(member.post('/api/plugins/shoutbox/messages',{'body':'Bypass approval'})[0],403)
        body=self.enable(settings={'title':'Private chat','max_length':20,'history_limit':10,'guest_read':False})
        self.assertEqual(self.guest.request('/api/plugins/shoutbox/messages')[0],401)
        self.assertEqual(other.post('/api/plugins/shoutbox/messages',{'body':'x'*21})[0],400)
        self.assertEqual(other.request('/api/plugins/shoutbox/messages','POST',{'body':'CSRF denied'},{'X-CSRF-Token':'wrong'})[0],403)
        self.assertEqual(other.request('/api/plugins/shoutbox/messages','POST',{'body':'Origin denied'},{'Origin':'https://attacker.invalid'})[0],403)

    def test_07_shoutbox_rate_retention_and_concurrent_messages(self):
        self.enable(settings={'title':'Chat','max_length':300,'history_limit':100,'guest_read':True})
        for i in range(105):
            self.sql('INSERT INTO {settings}(setting_key,value) VALUES(?,?)',['plugin_shoutbox_r_'+format(i,'064x'),json.dumps({'author_id':self.owner_id,'body':'Seed '+str(i),'created_at':'2020-01-01T00:00:00Z','deleted':False})])
        self.sql('INSERT INTO {settings}(setting_key,value) VALUES(?,?)',['pluginXshoutboxXrXother',json.dumps({'body':'Another namespace'})])
        clients=[self.account()[0]for _ in range(4)]
        with concurrent.futures.ThreadPoolExecutor(max_workers=4)as pool:results=list(pool.map(lambda pair:pair[1].post('/api/plugins/shoutbox/messages',{'body':'Concurrent '+str(pair[0])}),enumerate(clients)))
        self.assertEqual([r[0]for r in results],[200]*4)
        items=self.guest.get('/api/plugins/shoutbox/messages')['items'];self.assertEqual(len(items),100)
        self.assertEqual(sum(i['body'].startswith('Concurrent ')for i in items),4)
        self.assertEqual(len(self.sql('SELECT * FROM {settings} WHERE setting_key=?',['pluginXshoutboxXrXother'])),1)
        client=clients[0]
        for i in range(4):self.assertEqual(client.post('/api/plugins/shoutbox/messages',{'body':'Rate '+str(i)})[0],200)
        self.assertEqual(client.post('/api/plugins/shoutbox/messages',{'body':'Too fast'})[0],429)
        self.owner.request('/api/admin/plugins/shoutbox','PATCH',{'enabled':False,'settings':{}});self.enable()
        self.assertTrue(self.guest.get('/api/plugins/shoutbox/messages')['items'])

if __name__=='__main__':unittest.main(verbosity=2)
