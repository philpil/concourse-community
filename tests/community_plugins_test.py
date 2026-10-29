"""Announcements, opt-in celebrations and native event reminder delivery over HTTP/CLI."""
import concurrent.futures
import datetime as dt
import json
import os
import subprocess
import unittest
import http_test as base
import site_features_test as site_base


class CommunityPluginsTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        os.environ['PHP_CLI_SERVER_WORKERS']='4'
        base.ForumTests.setUpClass();cls.fixture=base.ForumTests
        for key in ['owner','owner_id','guest','alice','alice_id','base']:
            setattr(cls,key,getattr(cls.fixture,key))
    @classmethod
    def tearDownClass(cls):cls.fixture.tearDownClass()
    def sql(self,sql,args=None):return self.fixture.sql(sql,args)
    account=site_base.SiteFeaturesTests.account
    event=site_base.SiteFeaturesTests.event
    def setUp(self):
        self.sql('DELETE FROM {rate_limits}')
        self.sql("DELETE FROM {settings} WHERE setting_key LIKE ? ESCAPE '='",['plugin=_announcements=_%'])
        self.sql("DELETE FROM {settings} WHERE setting_key LIKE ? ESCAPE '='",['plugin=_celebrations=_%'])
        self.sql('DELETE FROM {event_rsvps}')
        self.sql('DELETE FROM {notifications}')
    def enable(self,id):
        result=self.owner.request('/api/admin/plugins/'+id,'PATCH',{'enabled':True,'settings':{}})
        self.assertEqual(result[0],200,result[1])
    def banner(self,**values):
        data={'title':'Community news','body':'Some community news.','audience':'everyone','style':'info','enabled':True,'dismissible':True,'homepage_only':False,'groups':[],'starts_at':None,'ends_at':None,**values}
        result=self.owner.post('/api/plugins/announcements/admin',data)
        self.assertEqual(result[0],200,result[1]);return result[1]['id'],data
    def reminders(self,now=None,uid=None):
        result=subprocess.run([*base.PHP_ARGS,'tests/php/event_reminders.php',now or dt.datetime.now(dt.timezone.utc).isoformat(),*([str(uid)]if uid else [])],cwd=base.ROOT,env=self.fixture.env,text=True,capture_output=True)
        self.assertEqual(result.returncode,0,result.stderr);return json.loads(result.stdout)['sent']
    def test_01_banner_audience_scheduling_groups_and_permissions(self):
        self.enable('announcements');public,_=self.banner(body='<img src=x onerror=alert(1)>')
        member,_=self.banner(audience='members');guest,_=self.banner(audience='guests');staff,_=self.banner(audience='staff')
        draft,_=self.banner(enabled=False);future,_=self.banner(starts_at='2099-01-01T00:00:00Z');expired,_=self.banner(ends_at='2000-01-01T00:00:00Z')
        group=self.sql('SELECT id FROM {groups} WHERE id>2 ORDER BY id LIMIT 1')[0]['id'];restricted,_=self.banner(groups=[group])
        ids=lambda client:[b['id']for b in client.get('/api/plugins/announcements/banners')['items']]
        self.assertEqual(set(ids(self.guest)),{public,guest});self.assertEqual(set(ids(self.alice)),{public,member})
        self.sql('INSERT INTO {user_groups}(user_id,group_id) VALUES(?,?)',[self.alice_id,group]);self.assertIn(restricted,ids(self.alice))
        for client,code in [(self.guest,401),(self.alice,403)]:
            self.assertEqual(client.request('/api/plugins/announcements/admin')[0],code)
            self.assertEqual(client.post('/api/plugins/announcements/admin',{})[0],code)
        self.assertIn(staff,ids(self.owner))
        system,_=self.account('admin',['system']);settings,_=self.account('admin',['settings'])
        self.assertEqual(system.request('/api/plugins/announcements/admin')[0],200);self.assertEqual(settings.request('/api/plugins/announcements/admin')[0],403)
        self.assertEqual(next(b for b in self.guest.get('/api/plugins/announcements/banners')['items'] if b['id']==public)['body'],'<img src=x onerror=alert(1)>')
    def test_02_banner_updates_validation_csrf_and_disable(self):
        self.enable('announcements');id,data=self.banner();old=self.guest.get('/api/plugins/announcements/banners')['items'][0]['revision']
        self.assertEqual(self.owner.request('/api/plugins/announcements/admin/'+id,'PATCH',{**data,'title':'Updated news'})[0],200)
        self.assertNotEqual(self.guest.get('/api/plugins/announcements/banners')['items'][0]['revision'],old)
        for change in [{'audience':'bad'},{'style':'<script>'},{'enabled':1},{'groups':[999999]},{'groups':'2'},{'starts_at':'bad'},{'starts_at':'2026-02-02','ends_at':'2026-02-01'},{'body':'x'*2001}]:
            self.assertEqual(self.owner.post('/api/plugins/announcements/admin',{**data,**change})[0],400)
        self.assertEqual(self.owner.request('/api/plugins/announcements/admin','POST',data,{'X-CSRF-Token':'bad'})[0],403)
        self.assertEqual(self.owner.request('/api/plugins/announcements/admin','POST',data,{'Origin':'https://evil.invalid'})[0],403)
        for _ in range(19):self.banner()
        self.assertEqual(self.owner.post('/api/plugins/announcements/admin',data)[0],400)
        self.owner.request('/api/admin/plugins/announcements','PATCH',{'enabled':False,'settings':{}})
        self.assertEqual(self.guest.request('/api/plugins/announcements/banners')[0],404)
        self.enable('announcements');self.assertEqual(len(self.owner.get('/api/plugins/announcements/admin')['items']),20)
    def test_03_celebration_opt_in_privacy_and_validation(self):
        self.enable('celebrations');member,uid=self.account();other,otherid=self.account();today=dt.datetime.now(dt.timezone.utc);day=today.strftime('%m-%d')
        self.sql('UPDATE {users} SET created_at=? WHERE id=?',[str(today.year-2)+today.strftime('-%m-%dT12:00:00Z'),uid])
        self.assertEqual(member.get('/api/plugins/celebrations/me'),{'birthday':'','show_birthday':False,'show_anniversary':False})
        self.assertEqual(member.get('/api/plugins/celebrations/today')['birthdays'],[])
        prefs={'birthday':day,'show_birthday':True,'show_anniversary':True}
        self.assertEqual(member.request('/api/plugins/celebrations/me','PATCH',prefs)[0],200)
        result=other.get('/api/plugins/celebrations/today');self.assertEqual(result['birthdays'][0]['id'],uid);self.assertEqual(result['anniversaries'][0]['years'],2)
        self.assertNotIn('birthday',result['birthdays'][0]);self.assertNotIn('email',result['birthdays'][0]);self.assertNotIn('show_birthday',self.guest.get('/api/members/'+str(uid)))
        self.assertEqual(self.guest.request('/api/plugins/celebrations/today')[0],401)
        self.assertEqual(self.guest.request('/api/plugins/celebrations/me')[0],401)
        self.assertEqual(other.get('/api/plugins/celebrations/me')['birthday'],'')
        for change in [{'birthday':'02-30'},{'birthday':'2000-01-01'},{'birthday':''},{'show_birthday':1},{'show_anniversary':None}]:
            self.assertEqual(member.request('/api/plugins/celebrations/me','PATCH',{**prefs,**change})[0],400)
        self.assertEqual(member.request('/api/plugins/celebrations/me','PATCH',prefs,{'X-CSRF-Token':'bad'})[0],403)
        self.assertEqual(member.request('/api/plugins/celebrations/me','PATCH',{**prefs,'birthday':'02-29'})[0],200)
        member.request('/api/plugins/celebrations/me','PATCH',prefs);self.sql('UPDATE {users} SET banned=1 WHERE id=?',[uid]);self.assertEqual(other.get('/api/plugins/celebrations/today')['birthdays'],[])
        self.sql('UPDATE {users} SET banned=0 WHERE id=?',[uid]);member.request('/api/plugins/celebrations/me','PATCH',{'birthday':'','show_birthday':False,'show_anniversary':False})
        self.assertEqual(other.get('/api/plugins/celebrations/today')['birthdays'],[])
    def test_04_event_reminder_native_notifications_and_preferences(self):
        member,uid=self.account();now=dt.datetime.now(dt.timezone.utc);start=now+dt.timedelta(minutes=30);fmt=lambda x:x.strftime('%Y-%m-%dT%H:%M:%SZ')
        event=self.event(fmt(start),fmt(start+dt.timedelta(hours=1)))
        self.assertEqual(member.get('/api/me')['event_reminder'],'60');member.post(f'/api/calendar/{event}/rsvp',{'response':'going'})
        result=member.get('/api/notifications');notices=[n for n in result['items']if n['kind']=='event_reminder'];self.assertEqual(len(notices),1);self.assertIn('event='+str(event),notices[0]['href']);self.assertEqual(result['unread'],1)
        self.assertEqual(self.reminders(),0);self.assertEqual(member.post('/api/notifications/read')[0],200);self.assertEqual(member.get('/api/notifications')['unread'],0)
        self.assertEqual(member.request('/api/me/event-reminders','PATCH',{'lead':'off'})[0],200)
        self.assertEqual(member.get('/api/me')['event_reminder'],'off')
        event2=self.event(fmt(start),fmt(start+dt.timedelta(hours=1)));member.post(f'/api/calendar/{event2}/rsvp',{'response':'maybe'});self.assertEqual(self.reminders(),0)
        member.request('/api/me/event-reminders','PATCH',{'lead':'1440'});self.assertEqual(self.reminders(),1)
        for lead in [None,True,60,'1','<script>']:self.assertEqual(member.request('/api/me/event-reminders','PATCH',{'lead':lead})[0],400)
        self.assertEqual(self.guest.request('/api/me/event-reminders','PATCH',{'lead':'off'})[0],401)
        self.assertEqual(member.request('/api/me/event-reminders','PATCH',{'lead':'off'},{'X-CSRF-Token':'bad'})[0],403)
    def test_05_reminder_recurrence_dedup_concurrency_and_rsvp_removal(self):
        member,uid=self.account();event=self.event('2024-01-31T12:00:00Z','2024-01-31T13:00:00Z','monthly');member.post(f'/api/calendar/{event}/rsvp',{'response':'going'})
        self.assertEqual(self.reminders('2026-02-28T11:30:00Z'),0)
        with concurrent.futures.ThreadPoolExecutor(max_workers=2)as pool:
            results=list(pool.map(lambda _:self.reminders('2026-03-31T11:30:00Z'),range(2)))
        self.assertEqual(sum(results),1);self.assertEqual(self.reminders('2026-05-31T11:30:00Z'),1)
        member.post(f'/api/calendar/{event}/rsvp',{'response':'remove'});self.assertEqual(self.reminders('2026-07-31T11:30:00Z'),0)
        member.post(f'/api/calendar/{event}/rsvp',{'response':'going'});self.assertEqual(self.reminders('2026-07-31T12:00:00Z'),0)
        long_event=self.event('2020-01-01T12:00:00Z','2099-01-01T13:00:00Z','weekly');member.post(f'/api/calendar/{long_event}/rsvp',{'response':'going'})
        self.assertEqual(self.reminders('2026-01-07T11:30:00Z'),1)
    def test_06_reminder_permissions_delivery_preferences_and_club_revocation(self):
        member,uid=self.account();other,oid=self.account();club=self.owner.post('/api/clubs',{'name':'Private reminder club','description':'Private club test.','visibility':'private'})[1]['id']
        self.owner.post(f'/api/clubs/{club}/members',{'user_id':uid,'status':'invited'});member.post(f'/api/clubs/{club}/join',{})
        event=self.event('2090-01-01T12:00:00Z','2090-01-01T13:00:00Z',club_id=club);self.assertEqual(member.post(f'/api/calendar/{event}/rsvp',{'response':'going'})[0],200)
        self.owner.post(f'/api/clubs/{club}/members',{'user_id':uid,'status':'remove'});self.assertEqual(self.reminders('2090-01-01T11:30:00Z'),0)
        self.sql('INSERT INTO {club_members}(club_id,user_id,status) VALUES(?,?,?)',[club,uid,'member']);self.sql('UPDATE {users} SET banned=1 WHERE id=?',[uid]);self.assertEqual(self.reminders('2090-01-01T11:30:00Z'),0)
        self.sql('UPDATE {users} SET banned=0 WHERE id=?',[uid]);self.assertEqual(self.reminders('2090-01-01T11:30:00Z',oid),0)
        member.request('/api/me/preferences','PATCH',{'in_app':False,'email':True,'digest':'off','browser':False});self.sql('UPDATE {users} SET verified=1 WHERE id=?',[uid]);self.assertEqual(self.reminders('2090-01-01T11:30:00Z'),1)
        self.assertFalse(self.sql("SELECT * FROM {notifications} WHERE user_id=? AND kind='event_reminder'",[uid]));self.assertTrue(self.sql('SELECT * FROM {mail_queue} WHERE recipient=?',[''+self.sql('SELECT email FROM {users} WHERE id=?',[uid])[0]['email']]))
        self.assertEqual(self.reminders('2090-01-01T11:30:00Z'),0)


if __name__=='__main__':unittest.main(verbosity=2)
