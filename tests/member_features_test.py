"""Member sanctions, earned rewards and logo branding against real HTTP/SQL."""
import base64
import concurrent.futures
from datetime import datetime, timezone
import json
import os
import unittest
import http_test as base


# Tiny generated image fixtures keep the suite independent of imaging libraries.
BADGE_IMAGES={'png': 'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAFklEQVR4nGMUqe9hYGBgYmBgYGBgAAANJgEjOH+8yQAAAABJRU5ErkJggg==', 'jpg': '/9j/4AAQSkZJRgABAQAAAQABAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAACAAIDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwDn6KKK9Y+OP//Z', 'gif': 'R0lGODdhAgACAIEAABR/jAAAAAAAAAAAACwAAAAAAgACAAAIBgABCAQQEAA7', 'webp': 'UklGRjgAAABXRUJQVlA4ICwAAACQAQCdASoCAAIAAUAmJaACdLoAA5gA/u7/n+rsT4UIJ/9NI/40j/jSPlNAAA=='}

class MemberFeaturesTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        os.environ['PHP_CLI_SERVER_WORKERS']='4'
        base.ForumTests.setUpClass()
        cls.fixture=base.ForumTests
        for key in ['owner','owner_id','guest','alice','alice_id','base']:
            setattr(cls,key,getattr(cls.fixture,key))

    @classmethod
    def tearDownClass(cls):
        cls.fixture.tearDownClass()

    def setUp(self):
        self.sql('DELETE FROM {rate_limits}')
        self.sql('DELETE FROM {user_badges}')
        self.sql('DELETE FROM {badges}')
        self.sql('DELETE FROM {ranks}')
        self.sql("DELETE FROM {settings} WHERE setting_key LIKE 'reward_%'")

    def sql(self,sql,args=None):
        return self.fixture.sql(sql,args)

    def account(self,role='member',permissions=None):
        name='Feature'+os.urandom(4).hex()
        self.sql('INSERT INTO {users}(username,username_key,email,password_hash,role,admin_permissions,created_at,verified) SELECT ?,?,?,password_hash,?,?,created_at,1 FROM {users} WHERE id=?',[name,name.lower(),name.lower()+'@example.invalid',role,json.dumps(permissions or []),self.owner_id])
        uid=self.sql('SELECT id FROM {users} WHERE username=?',[name])[0]['id']
        client=base.Client(self.base);client.get('/api/session')
        self.assertEqual(client.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})[0],200)
        return client,uid,name

    def block(self,uid,action='temporary',reason='Repeated personal attacks.',**values):
        return self.owner.post(f'/api/admin/users/{uid}/restriction',{'action':action,'reason':reason,**values})

    def topic(self,client,forum=2):
        result=client.post('/api/topics',{'forum_id':forum,'title':'Feature regression discussion','body':'An approved public contribution.'})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']

    def reward(self,**values):
        result=self.owner.post('/api/admin/rewards',{'kind':'badge','name':'First contribution','description':'A public contribution.','threshold_posts':1,'threshold_reputation':0,'icon':'star','title':'New contributor',**values})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']

    def test_01_24_hour_block_reason_revocation_and_expiry(self):
        member,uid,name=self.account();token=member.post('/api/me/tokens',{'name':'Before block','scopes':['read','write']})[1]['token']
        before=datetime.now(timezone.utc)
        status,result,_=self.block(uid,hours=24)
        self.assertEqual(status,200,result);until=datetime.fromisoformat(result['restriction']['until'].replace('Z','+00:00'))
        self.assertTrue(86390<=(until-before).total_seconds()<=86405)
        self.assertEqual(member.request('/api/me')[0],401)
        self.assertEqual(base.Client(self.base).request('/api/me',headers={'Authorization':'Bearer '+token})[0],401)
        other=base.Client(self.base);other.get('/api/session')
        wrong=other.post('/api/auth/login',{'identity':name,'password':'not-the-password'})
        self.assertEqual(wrong[0],401);self.assertNotIn('personal attacks',json.dumps(wrong[1]))
        blocked=other.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})
        self.assertEqual(blocked[0],403);self.assertIn('Repeated personal attacks.',blocked[1]['error']);self.assertIn('UTC',blocked[1]['error'])
        self.sql("UPDATE {users} SET suspended_until='2000-01-01T00:00:00Z' WHERE id=?",[uid])
        self.assertEqual(other.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})[0],200)

    def test_02_permanent_block_and_lift_audit(self):
        member,uid,name=self.account()
        self.assertEqual(self.block(uid,'permanent',reason='A permanent rules violation.')[0],200)
        member.get('/api/session');denied=member.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})
        self.assertEqual(denied[0],403);self.assertIn('permanently',denied[1]['error'])
        self.assertEqual(self.block(uid,'lift',reason='Appeal accepted after review.')[0],200)
        self.assertEqual(member.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})[0],200)
        control=self.owner.get(f'/api/admin/users/{uid}/control')
        self.assertIsNone(control['restriction']);self.assertEqual(len(control['history']),2)
        self.assertEqual(control['history'][0]['detail']['reason'],'Appeal accepted after review.')

    def test_03_owner_staff_and_capability_boundaries(self):
        manager,mid,_=self.account('admin',['members']);settings,_,_=self.account('admin',['settings']);member,uid,_=self.account()
        endpoint=f'/api/admin/users/{uid}/restriction';body={'action':'permanent','reason':'A protected administration action.'}
        self.assertEqual(self.guest.post(endpoint,body)[0],401)
        self.assertEqual(member.post(endpoint,body)[0],403)
        self.assertEqual(settings.post(endpoint,body)[0],403)
        self.assertEqual(self.block(self.owner_id,'permanent')[0],403)
        self.assertEqual(manager.post(f'/api/admin/users/{self.owner_id}/restriction',body)[0],403)
        admin,aid,_=self.account('admin',['members'])
        self.assertEqual(manager.post(f'/api/admin/users/{aid}/restriction',body)[0],403)
        self.assertEqual(manager.post(f'/api/admin/users/{mid}/restriction',body)[0],403)
        self.assertEqual(manager.post(endpoint,body)[0],200)
        self.assertEqual(settings.request('/api/admin/rewards')[0],403)
        self.assertEqual(self.alice.request('/api/admin/rewards')[0],403)
        self.assertEqual(manager.request('/api/admin/rewards')[0],200)
        self.assertEqual(self.guest.request(f'/api/admin/users/{uid}/control')[0],401)
        self.assertEqual(self.alice.request(f'/api/admin/users/{uid}/control')[0],403)

    def test_04_sanction_validation_and_bearer_restriction(self):
        _,uid,_=self.account()
        body={'action':'permanent','reason':'Protected request validation.'}
        self.assertEqual(self.owner.request(f'/api/admin/users/{uid}/restriction','POST',body,{'X-CSRF-Token':'wrong'})[0],403)
        self.assertEqual(self.owner.request(f'/api/admin/users/{uid}/restriction','POST',body,{'Origin':'https://attacker.invalid'})[0],403)
        for values in [{'hours':0},{'hours':8761},{'reason':''},{'reason':'x'},{'action':'unknown'}]:
            self.assertEqual(self.block(uid,**values)[0],400,values)
        token=self.owner.post('/api/me/tokens',{'name':'No interactive admin access','scopes':['read','write']})[1]['token']
        result=base.Client(self.base).request(f'/api/admin/users/{uid}/restriction','POST',{'action':'permanent','reason':'Cannot use a bearer token.'},{'Authorization':'Bearer '+token})
        self.assertEqual(result[0],403)
        self.assertEqual(self.owner.request(f'/api/admin/users/{uid}','PATCH',{'banned':True})[0],400)
        self.assertEqual(base.Client(self.base).request(f'/api/admin/users/{uid}','PATCH',{'banned':True},{'Authorization':'Bearer '+token})[0],403)
        self.assertIsNone(self.owner.get(f'/api/admin/users/{uid}/control')['restriction'])

    def test_05_post_rewards_titles_icons_edit_and_delete(self):
        member,uid,_=self.account();bid=self.reward();topic=self.topic(member)
        data=self.guest.get(f'/api/topics/{topic}')['posts'][0]['recognition']
        self.assertEqual(data['rank'],'New contributor');self.assertEqual(next(b for b in data['badges']if b['id']==bid)['icon'],'star')
        updated=self.owner.request(f'/api/admin/rewards/badge/{bid}','PATCH',{'name':'Contributor star','description':'Updated badge','threshold_posts':1,'icon':'heart','title':'Helpful contributor'})
        self.assertEqual(updated[0],200,updated[1])
        self.assertEqual(self.guest.get(f'/api/topics/{topic}')['posts'][0]['recognition']['rank'],'Helpful contributor')
        self.assertEqual(self.owner.request(f'/api/admin/rewards/badge/{bid}','DELETE',{})[0],200)
        self.assertFalse(self.sql('SELECT * FROM {user_badges} WHERE badge_id=?',[bid]))

    def test_06_private_and_pending_posts_do_not_qualify(self):
        member,uid,_=self.account();bid=self.reward(threshold_posts=1,title='Public contributor')
        forum=self.owner.post('/api/admin/forums',{'category_id':1,'title':'Private feature test','permissions':[{'group_id':1,'can_view':False,'can_create':False,'can_reply':False},{'group_id':2,'can_view':True,'can_create':True,'can_reply':True}]})[1]['id']
        self.topic(member,forum)
        self.assertFalse(self.sql('SELECT * FROM {user_badges} WHERE user_id=? AND badge_id=?',[uid,bid]))
        self.sql('UPDATE {users} SET approval_required=1 WHERE id=?',[uid])
        topic=self.topic(member)
        self.assertFalse(self.sql('SELECT * FROM {user_badges} WHERE user_id=? AND badge_id=?',[uid,bid]))
        post=self.sql('SELECT id FROM {posts} WHERE topic_id=?',[topic])[0]['id']
        self.assertEqual(self.owner.post(f'/api/moderation/posts/{post}',{'action':'approve'})[0],200)
        self.assertTrue(self.sql('SELECT * FROM {user_badges} WHERE user_id=? AND badge_id=?',[uid,bid]))

    def test_07_public_post_title_and_concurrent_awards(self):
        member,uid,_=self.account();self.reward(title='First-post member')
        self.reward(kind='rank',name='Two-post member',points=2,metric='posts')
        self.topic(member);topic=self.topic(member)
        self.assertEqual(self.guest.get(f'/api/topics/{topic}')['posts'][0]['recognition']['rank'],'Two-post member')
        bid=self.reward(title='',threshold_posts=2)
        def read(_):
            return base.Client(self.base).request(f'/api/topics/{topic}')[0]
        with concurrent.futures.ThreadPoolExecutor(max_workers=4)as pool:
            self.assertEqual(list(pool.map(read,range(4))),[200]*4)
        self.assertEqual(len(self.sql('SELECT * FROM {user_badges} WHERE user_id=? AND badge_id=?',[uid,bid])),1)

    def test_08_reward_validation_and_access(self):
        for values in [{'icon':'<script>'},{'threshold_posts':-1},{'title':'x'*101}]:
            self.assertEqual(self.owner.post('/api/admin/rewards',{'kind':'badge','name':'Invalid reward',**values})[0],400)
        for method,path,body in [('POST','/api/admin/rewards',{'kind':'rank','name':'Fake','points':0}),('PATCH','/api/admin/rewards/rank/1',{'name':'Fake'}),('DELETE','/api/admin/rewards/rank/1',{})]:
            self.assertEqual(self.guest.request(path,method,body)[0],401)
            self.assertEqual(self.alice.request(path,method,body)[0],403)

    def test_09_logo_only_branding_and_private_asset_protection(self):
        png='iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGm0AAAAASUVORK5CYII='
        logo=self.owner.post('/api/assets',{'name':'logo.png','base64':png})
        self.assertEqual(logo[0],200,logo[1]);lid=logo[1]['id']
        result=self.owner.request('/api/admin/appearance','PATCH',{'logo_id':lid,'brand_mode':'logo-only'})
        self.assertEqual(result[0],200,result[1])
        self.assertEqual(self.guest.request(f'/api/assets/{lid}')[0],200)
        self.assertIn('.brand>span{display:none}',self.guest.get('/api/appearance/style'))
        self.assertEqual(self.guest.get('/api/session')['settings']['theme']['brand_mode'],'logo-only')
        self.assertEqual(self.alice.request('/api/admin/appearance','PATCH',{'brand_mode':'logo-only'})[0],403)
        self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'brand_mode':'unsafe-mode'})[0],400)
        other,_,_=self.account();private=other.post('/api/assets',{'name':'private.png','base64':png})[1]['id']
        self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'logo_id':private})[0],400)
        self.owner.request('/api/admin/appearance','PATCH',{'logo_id':None})
        self.assertNotIn('.brand>span{display:none}',self.guest.get('/api/appearance/style'))


    def image(self,client=None,extension='png',content=None):
        result=(client or self.owner).post('/api/assets',{'name':'badge.'+extension,'base64':content or BADGE_IMAGES[extension]})
        self.assertEqual(result[0],200,result[1]);return result[1]['id']

    def test_10_custom_badge_artwork_lifecycle_and_other_editor(self):
        member,uid,_=self.account();manager,_,_=self.account('admin',['members'])
        image=self.image();self.assertEqual(self.guest.request(f'/api/assets/{image}')[0],404)
        bid=self.reward(icon_asset_id=image);topic=self.topic(member)
        public=self.guest.request(f'/api/assets/{image}')
        self.assertEqual(public[0],200);self.assertEqual(public[2]['Content-Type'],'image/png')
        self.assertEqual(public[2]['X-Content-Type-Options'],'nosniff')
        self.assertIn("default-src 'none'",public[2]['Content-Security-Policy'])
        badge=next(b for b in self.guest.get(f'/api/topics/{topic}')['posts'][0]['recognition']['badges']if b['id']==bid)
        self.assertEqual(badge['icon_asset_id'],image)
        self.assertEqual(self.guest.get(f'/api/members/{uid}')['badges'][0]['icon_asset_id'],image)
        # Another member administrator may edit the rule without re-uploading its image.
        body={'name':'Updated artwork badge','threshold_posts':1,'icon':'heart'}
        self.assertEqual(manager.request(f'/api/admin/rewards/badge/{bid}','PATCH',body)[0],200)
        self.assertEqual(self.owner.get('/api/admin/rewards')['badges'][0]['icon_asset_id'],image)
        replacement=self.image(manager)
        self.assertEqual(manager.request(f'/api/admin/rewards/badge/{bid}','PATCH',{**body,'icon_asset_id':replacement})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{image}')[0],404)
        self.assertEqual(self.guest.request(f'/api/assets/{replacement}')[0],200)
        self.assertEqual(manager.request(f'/api/admin/rewards/badge/{bid}','PATCH',{**body,'icon_asset_id':None})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{replacement}')[0],404)
        display=self.guest.get(f'/api/topics/{topic}')['posts'][0]['recognition']['badges'][0]
        self.assertIsNone(display['icon_asset_id']);self.assertEqual(display['icon'],'heart')
        # Removing one of two referencing definitions must keep the remaining artwork public.
        first=self.reward(icon_asset_id=image);second=self.reward(icon_asset_id=image)
        self.assertEqual(self.owner.request(f'/api/admin/rewards/badge/{first}','DELETE',{})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{image}')[0],200)
        self.assertEqual(self.owner.request(f'/api/admin/rewards/badge/{second}','DELETE',{})[0],200)
        self.assertEqual(self.guest.request(f'/api/assets/{image}')[0],404)

    def test_11_badge_artwork_cannot_publish_private_or_invalid_uploads(self):
        member,_,_=self.account();private=self.image(member);own=self.image()
        body={'kind':'badge','name':'Protected badge','icon':'star','icon_asset_id':own}
        for invalid in [private,99999999,-1,0,'https://attacker.invalid/badge.png','<img onerror=alert(1)>']:
            result=self.owner.post('/api/admin/rewards',{**body,'icon_asset_id':invalid})
            self.assertEqual(result[0],400,result[1])
        text=self.owner.post('/api/assets',{'name':'private.txt','base64':base64.b64encode(b'Private document, not a badge image.').decode()})[1]['id']
        oversized=self.image(content=base64.b64encode(base64.b64decode(BADGE_IMAGES['png'])+b'\0'*(2*1024*1024)).decode())
        for invalid in [text,oversized]:
            self.assertEqual(self.owner.post('/api/admin/rewards',{**body,'icon_asset_id':invalid})[0],400)
        settings,_,_=self.account('admin',['settings'])
        for client,expected in [(self.guest,401),(member,403),(settings,403)]:
            self.assertEqual(client.post('/api/admin/rewards',body)[0],expected)
        for headers in [{'X-CSRF-Token':'wrong'},{'Origin':'https://attacker.invalid'}]:
            self.assertEqual(self.owner.request('/api/admin/rewards','POST',body,headers)[0],403)
        self.assertEqual(self.guest.request(f'/api/assets/{private}')[0],404)
        self.assertEqual(self.guest.request(f'/api/assets/{own}')[0],404)
        for name,content in [('unsafe.svg',b'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),('unsafe.php',b'<?php echo "unsafe"; ?>'),('fake.png',b'not an image')]:
            self.assertEqual(self.owner.post('/api/assets',{'name':name,'base64':base64.b64encode(content).decode()})[0],400)

    def test_12_badge_image_formats_and_retained_image_ownership(self):
        manager,_,_=self.account('admin',['members']);mime={'png':'image/png','jpg':'image/jpeg','gif':'image/gif','webp':'image/webp'}
        for extension in BADGE_IMAGES:
            image=self.image(extension=extension);bid=self.reward(icon_asset_id=image)
            self.assertEqual(self.guest.request(f'/api/assets/{image}')[2]['Content-Type'],mime[extension])
            body={'name':'Retained badge image','icon_asset_id':image}
            self.assertEqual(manager.request(f'/api/admin/rewards/badge/{bid}','PATCH',body)[0],200)
            # Retaining existing public artwork does not permit publishing another user's private image.
            private=self.image(extension=extension)
            self.assertEqual(manager.request(f'/api/admin/rewards/badge/{bid}','PATCH',{**body,'icon_asset_id':private})[0],400)
            self.assertEqual(self.guest.request(f'/api/assets/{private}')[0],404)


    def test_13_profile_picture_and_background_follow_member_across_lists(self):
        member,uid,_=self.account();image=self.image(member);topic=self.topic(member)
        self.assertEqual(member.request('/api/me','PATCH',{'bio':'Preserve this biography.','avatar_id':image})[0],200)
        self.assertEqual(member.request('/api/me','PATCH',{'avatar_color':'#f7df91'})[0],200)
        self.assertEqual(member.get('/api/me')['bio'],'Preserve this biography.')
        def check(row):
            self.assertEqual(row['avatar_id'],image);self.assertEqual(row['avatar_color'],'#f7df91')
        check(member.get('/api/session')['user']);check(self.guest.get(f'/api/members/{uid}'))
        check(next(u for u in self.guest.get('/api/members')['items']if u['id']==uid))
        check(next(t for t in self.guest.get('/api/topics')['items']if t['id']==topic))
        check(self.guest.get(f'/api/topics/{topic}')['posts'][0])
        latest=next(f for c in self.guest.get('/api/forums')['categories']for f in c['forums']if f['id']==2)['latest'];check(latest)
        check(next(u for u in self.guest.get('/api/leaderboard')['items']if u['id']==uid))
        self.assertEqual(self.guest.request(f'/api/assets/{image}')[0],200)
        for invalid in ['red','url(https://attacker.invalid)','<script>',{},True]:
            self.assertEqual(member.request('/api/me','PATCH',{'avatar_color':invalid})[0],400)
        self.assertEqual(member.request('/api/me','PATCH',{'avatar_color':'#112233'},{'Origin':'https://attacker.invalid'})[0],403)
        self.assertEqual(member.request('/api/me','PATCH',{'avatar_color':None})[0],200)
        self.assertIsNone(member.get('/api/me')['avatar_color'])
        before=self.owner.get('/api/admin/appearance')['theme']
        try:
            result=self.owner.request('/api/admin/appearance','PATCH',{'light':{'avatar':'#234567'},'dark':{'avatar':'#eeeeee'}})
            self.assertEqual(result[0],200,result[1]);style=self.guest.get('/api/appearance/style')
            self.assertIn('--avatar-default:#234567;',style);self.assertIn('--avatar-default:#eeeeee;',style)
            self.assertIsNone(self.guest.get(f'/api/topics/{topic}')['posts'][0]['avatar_color'])
        finally:self.owner.request('/api/admin/appearance','PATCH',before)

    def test_14_page_and_header_images_are_public_only_when_configured(self):
        before=self.owner.get('/api/admin/appearance')['theme'];page=self.image();header=self.image()
        other,_,_=self.account();private=self.image(other);settings,_,_=self.account('admin',['settings'])
        try:
            self.assertEqual(self.guest.request(f'/api/assets/{page}')[0],404)
            result=self.owner.request('/api/admin/appearance','PATCH',{'page_background_id':page,'header_background_id':header})
            self.assertEqual(result[0],200,result[1]);style=self.guest.get('/api/appearance/style')
            self.assertIn(f'body{{background-image:url("/api/assets/{page}")',style)
            self.assertIn(f'.topbar{{background-image:url("/api/assets/{header}")',style)
            self.assertEqual(self.guest.request(f'/api/assets/{page}')[0],200)
            self.assertEqual(self.guest.request(f'/api/assets/{header}')[0],200)
            # A different settings administrator may retain the current artwork.
            self.assertEqual(settings.request('/api/admin/appearance','PATCH',{'page_background_id':page})[0],200)
            self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'header_background_id':private})[0],400)
            oversized=self.image(content=base64.b64encode(base64.b64decode(BADGE_IMAGES['png'])+b'\0'*(4*1024*1024)).decode())
            text=self.owner.post('/api/assets',{'name':'not-a-background.txt','base64':base64.b64encode(b'Private text document.').decode()})[1]['id']
            for invalid in [oversized,text,'https://attacker.invalid/background.jpg',-1]:
                self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'page_background_id':invalid})[0],400)
            for client,expected in [(self.guest,401),(other,403)]:
                self.assertEqual(client.request('/api/admin/appearance','PATCH',{'page_background_id':page})[0],expected)
            self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'page_background_id':None},{'X-CSRF-Token':'wrong'})[0],403)
            self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'page_background_id':None})[0],200)
            self.assertEqual(self.guest.request(f'/api/assets/{page}')[0],404)
            self.assertEqual(self.guest.request(f'/api/assets/{header}')[0],200)
            self.assertEqual(self.owner.get('/api/admin/appearance')['theme']['logo_id'],before['logo_id'])
        finally:self.owner.request('/api/admin/appearance','PATCH',before)
        self.assertEqual(self.guest.request(f'/api/assets/{header}')[0],404)
        self.assertEqual(self.guest.request(f'/api/assets/{private}')[0],404)

    def test_15_homepage_layout_reorders_columns_and_validates_blocks(self):
        before=self.owner.get('/api/admin/appearance')['theme'];blocks=[dict(b)for b in reversed(before['home_blocks'])]
        blocks[0]['region']='main';blocks[1]['visible']=False
        try:
            self.assertEqual(self.owner.request('/api/admin/appearance','PATCH',{'home_blocks':blocks})[0],200)
            self.assertEqual(self.guest.get('/api/session')['settings']['theme']['home_blocks'],blocks)
            invalids=[None,[],{},blocks[:-1],[blocks[0]]*5,[{**b,'id':'script'}for b in blocks],[{**b,'region':'https://attacker.invalid'}for b in blocks],[{**b,'visible':'true'}for b in blocks],[{**b,'html':'<script>'}for b in blocks]]
            for invalid in invalids:
                result=self.owner.request('/api/admin/appearance','PATCH',{'home_blocks':invalid})
                self.assertEqual(result[0],400,result[1])
            self.assertEqual(self.owner.get('/api/admin/appearance')['theme']['home_blocks'],blocks)
            self.assertEqual(self.alice.request('/api/admin/appearance','PATCH',{'home_blocks':blocks})[0],403)
        finally:self.owner.request('/api/admin/appearance','PATCH',before)


    def test_16_profile_picture_in_messages_clubs_and_publishing(self):
        member,uid,_=self.account();image=self.image(member)
        self.assertEqual(member.request('/api/me','PATCH',{'avatar_id':image,'avatar_color':'#112233'})[0],200)
        def check(row):
            self.assertEqual(row['avatar_id'],image);self.assertEqual(row['avatar_color'],'#112233')
        thread=member.post('/api/messages',{'recipients':[self.alice_id],'title':'Avatar consistency','body':'An avatar in a private conversation.'})[1]['id']
        data=member.get(f'/api/messages/{thread}');check(data['items'][0]);check(next(u for u in data['members']if u['id']==uid))
        club=member.post('/api/clubs',{'name':'Avatar consistency','description':'A public club for the avatar test.','visibility':'open'})[1]['id']
        member.post(f'/api/clubs/{club}/posts',{'body':'A public club contribution.'})
        data=self.guest.get(f'/api/clubs/{club}');check(data['posts'][0]);check(next(u for u in data['members']if u['id']==uid))
        blog=member.post('/api/content',{'kind':'blog','title':'Avatar consistency','body':'A public blog contribution.'})[1]['id']
        member.post(f'/api/content/{blog}/comments',{'body':'A public comment with an avatar.'})
        data=self.guest.get(f'/api/content/{blog}');check(data);check(data['comments'][0]);check(next(c for c in self.guest.get('/api/content?kind=blog')['items']if c['id']==blog))


if __name__=='__main__':
    unittest.main(verbosity=2)
