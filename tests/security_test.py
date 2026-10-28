"""Adversarial HTTP regression tests. Only the isolated application/test database is targeted."""
import concurrent.futures
import base64
import hashlib
import hmac
import json
import os
import signal
import subprocess
import re
import socket
from pathlib import Path
import struct
import time
import unittest
import urllib.parse
import http_test as base

class SecurityTests(base.ForumTests):
    @classmethod
    def setUpClass(cls):
        os.environ['PHP_CLI_SERVER_WORKERS']='4'
        super().setUpClass()
    def setUp(self):
        self.sql('DELETE FROM {rate_limits}')
    def account(self,name,role='member',permissions=None,scopes=None):
        key=name.lower();email=key+'@example.invalid'
        self.sql('INSERT INTO {users} (username,username_key,email,password_hash,role,admin_permissions,created_at,verified) SELECT ?,?,?,password_hash,?,?,created_at,1 FROM {users} WHERE id=?',[name,key,email,role,json.dumps(permissions or []),self.owner_id])
        uid=self.sql('SELECT id FROM {users} WHERE username_key=?',[key])[0]['id']
        for scope in scopes or []:self.sql('INSERT INTO {moderator_scopes}(user_id,forum_id,capabilities) VALUES(?,?,?)',[uid,scope,json.dumps(['edit','hide','lock','move','approve'])])
        client=base.Client(self.base);client.get('/api/session');self.assertEqual(client.post('/api/auth/login',{'identity':name,'password':base.PASSWORD})[0],200)
        return client,uid
    def token(self,client):
        result=client.post('/api/me/tokens',{'name':'Security regression token','scopes':['read','write']});self.assertEqual(result[0],200,result[1]);return result[1]['token']
    def bearer(self,token,path='/api/me',method='GET',body=None):
        return base.Client(self.base).request(path,method,body,{'Authorization':'Bearer '+token})
    def queued_token(self,user):
        body=self.sql('SELECT body FROM {mail_queue} WHERE recipient=(SELECT email FROM {users} WHERE id=?) ORDER BY id DESC LIMIT 1',[user])[0]['body']
        return body.split('token=')[1].split()[0]
    def otp(self,secret,offset=0):
        digest=hmac.new(base64.b32decode(secret),struct.pack('>Q',int(time.time()+offset)//30),hashlib.sha1).digest();i=digest[-1]&15
        return str((struct.unpack('>I',digest[i:i+4])[0]&0x7fffffff)%1000000).zfill(6)
    def test_security_01_password_change_and_reset_revoke_tokens(self):
        client,uid=self.account('PasswordVictim');token=self.token(client)
        client.post('/api/me/password',{'current_password':base.PASSWORD,'password':base.PASSWORD+'-new'})
        self.assertEqual(self.bearer(token)[0],401)
        token=self.token(client);client.post('/api/auth/forgot',{'email':'passwordvictim@example.invalid'});reset=self.queued_token(uid)
        result=client.post('/api/auth/reset',{'token':reset,'password':base.PASSWORD});self.assertEqual(result[0],200,result[1]);self.assertEqual(self.bearer(token)[0],401)
    def test_security_02_restricted_admin_has_no_implicit_moderator_access(self):
        limited,uid=self.account('MemberManager','admin',['members']);topic=self.topic(self.alice)
        self.assertEqual(limited.post(f'/api/moderation/topics/{topic}',{'action':'lock'})[0],403)
        self.assertEqual(limited.request('/api/moderation')[0],403)
        self.assertEqual(limited.request('/api/topics/1')[0],200)
        self.assertEqual(limited.post('/api/content',{'kind':'article','title':'Unauthorised article','body':'Must not be published.'})[0],403)
    def test_security_03_staff_cannot_publish_private_uploads_by_id(self):
        mod,uid=self.account('UploadModerator','moderator')
        asset=self.alice.post('/api/assets',{'name':'private.txt','base64':base64.b64encode(b'Private attachment owned by Alice').decode()})[1]['id']
        self.assertEqual(mod.request(f'/api/assets/{asset}')[0],404)
        result=mod.post('/api/content',{'kind':'download','title':'Stolen private upload','body':'This must fail.','asset_id':asset,'metadata':{'version':'1.0'}})
        self.assertEqual(result[0],403,result[1]);self.assertEqual(self.guest.request(f'/api/assets/{asset}')[0],404)
    def test_security_04_scoped_moderator_cannot_warn_globally(self):
        mod,uid=self.account('ScopedSecurityModerator','moderator',scopes=[2])
        self.assertEqual(mod.post('/api/moderation/warnings',{'user_id':self.bob_id,'reason':'This warning is outside delegated powers.','points':10})[0],403)
        article=self.owner.post('/api/content',{'kind':'article','title':'Protected article','body':'Unrelated to the delegated forum.'})[1]['id']
        self.assertEqual(mod.post(f'/api/moderation/content/{article}',{})[0],403)
    def test_security_05_mfa_reconfiguration_and_old_sessions(self):
        client,uid=self.account('MfaVictim');other=base.Client(self.base);other.get('/api/session');other.post('/api/auth/login',{'identity':'MfaVictim','password':base.PASSWORD});token=self.token(client)
        setup=client.post('/api/me/mfa/setup',{'password':base.PASSWORD});secret=setup[1]['secret']
        enabled=client.post('/api/me/mfa/enable',{'code':self.otp(secret)});self.assertEqual(enabled[0],200,enabled[1]);self.assertEqual(other.request('/api/me')[0],401);self.assertEqual(self.bearer(token)[0],401)
        self.assertEqual(client.post('/api/me/mfa/setup',{'password':base.PASSWORD})[0],409)
    def test_security_06_totp_cannot_be_replayed(self):
        client,uid=self.account('TotpReplayVictim');secret=client.post('/api/me/mfa/setup',{'password':base.PASSWORD})[1]['secret'];code=self.otp(secret)
        client.post('/api/me/mfa/enable',{'code':code})
        attacker=base.Client(self.base);attacker.get('/api/session')
        self.assertEqual(attacker.post('/api/auth/login',{'identity':'TotpReplayVictim','password':base.PASSWORD,'code':code})[0],403)
    def test_security_07_readonly_club_and_posting_restrictions(self):
        owner,uid=self.account('ClubReadOnlyOwner');member,mid=self.account('ClubReadOnlyMember')
        club=owner.post('/api/clubs',{'name':'Read only club','description':'A club with a restricted discussion feed.','visibility':'readonly'})[1]['id']
        owner.post(f'/api/clubs/{club}/members',{'user_id':mid,'status':'member'})
        self.assertEqual(member.post(f'/api/clubs/{club}/posts',{'body':'A member must not bypass read-only mode.'})[0],403)
        event=member.post('/api/calendar',{'title':'Before posting restriction','body':'Event created for the restriction test.','location':'Local test','starts_at':'2027-01-01T12:00:00Z','ends_at':'2027-01-01T13:00:00Z'})[1]['id']
        self.sql('UPDATE {users} SET posting_until=? WHERE id=?',['2099-01-01T00:00:00Z',mid])
        self.assertEqual(member.request(f'/api/calendar/{event}','PATCH',{'title':'Edited despite restriction','body':'Must be rejected.','location':'Local test','starts_at':'2027-01-01T12:00:00Z','ends_at':'2027-01-01T13:00:00Z'})[0],403)
    def test_security_08_reset_token_concurrent_single_use(self):
        client,uid=self.account('ConcurrentResetVictim');client.post('/api/auth/forgot',{'email':'concurrentresetvictim@example.invalid'});token=self.queued_token(uid)
        clients=[base.Client(self.base) for _ in range(4)]
        for c in clients:c.get('/api/session')
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:results=list(pool.map(lambda c:c.post('/api/auth/reset',{'token':token,'password':base.PASSWORD+'-rotated'})[0],clients))
        self.assertEqual(results.count(200),1,results);self.assertTrue(all(s in [200,400] for s in results),results)
    def test_security_09_recovery_code_concurrent_single_use(self):
        client,uid=self.account('ConcurrentRecoveryVictim');secret=client.post('/api/me/mfa/setup',{'password':base.PASSWORD})[1]['secret'];recovery=client.post('/api/me/mfa/enable',{'code':self.otp(secret)})[1]['recovery_codes'][0]
        clients=[base.Client(self.base) for _ in range(4)]
        for c in clients:c.get('/api/session')
        with concurrent.futures.ThreadPoolExecutor(max_workers=4) as pool:results=list(pool.map(lambda c:c.post('/api/auth/login',{'identity':'ConcurrentRecoveryVictim','password':base.PASSWORD,'code':recovery})[0],clients))
        self.assertEqual(results.count(200),1,results);self.assertTrue(all(s in [200,403] for s in results),results)
    def test_security_10_sql_and_object_reference_attacks(self):
        for endpoint in ['/api/members?q=','/api/search?q=','/api/topics?tag=']:
            for payload in ["' OR 1=1--",'\\\\%_','\";DROP TABLE users;--']:
                result=self.guest.request(endpoint+urllib.parse.quote(payload));self.assertIn(result[0],[200,400],result[1])
        for endpoint in ['/api/messages/999999','/api/posts/999999/history','/api/me/export','/api/me/assets','/api/me/tokens']:
            self.assertEqual(self.guest.request(endpoint)[0],401,endpoint)
        self.assertNotIn('password_hash',json.dumps(self.guest.get('/api/members')))
    def test_security_11_headers_json_limits_and_private_paths(self):
        status,body,headers=self.guest.request('/api/session');self.assertEqual(status,200)
        self.assertEqual(headers['X-Content-Type-Options'],'nosniff');self.assertIn("frame-ancestors 'none'",headers['Content-Security-Policy']);self.assertEqual(headers['Cache-Control'],'private, no-store')
        for path in ['/config/local.php','/storage/uploads/anything.bin','/.env','/app/bootstrap.php','/tests/php/db.php','/../config/local.php','/%2e%2e/config/local.php']:
            result=self.guest.request(path);self.assertNotIn('password_hash',str(result[1]));self.assertNotIn('app_key',str(result[1]));self.assertNotIn('<?php',str(result[1]))
        self.assertEqual(self.alice.request('/api/me','PATCH',{'bio':'x'*(512*1024+100)})[0],413)
        self.assertEqual(self.alice.request('/api/me','PATCH',{'bio':'bad'},{'Origin':'null'})[0],403)
    def test_security_12_uploads_are_not_executable(self):
        for name,content in [('payload.svg',b'<svg xmlns="http://www.w3.org/2000/svg" onload="alert(1)"/>'),('script.php',b'<?php echo "owned"; ?>'),('bad.png',b'not a valid image')]:
            result=self.alice.post('/api/assets',{'name':name,'base64':base64.b64encode(content).decode()});self.assertEqual(result[0],400,result[1])
        result=self.alice.post('/api/assets',{'name':'safe.txt','base64':base64.b64encode(b'Text document with harmless test content.').decode()});self.assertEqual(result[0],200)
        status,body,headers=self.alice.request('/api/assets/'+str(result[1]['id']));self.assertEqual(status,200);self.assertIn('attachment;',headers['Content-Disposition']);self.assertEqual(headers['X-Content-Type-Options'],'nosniff');self.assertIn("default-src 'none'",headers['Content-Security-Policy'])
    def test_security_13_session_expiry_and_epoch(self):
        client,uid=self.account('SessionVictim');cookies=list(client.jar);self.assertTrue(any(c.name=='CONCOURSEID' and c.has_nonstandard_attr('HttpOnly') for c in cookies))
        self.sql('UPDATE {users} SET auth_epoch=auth_epoch+1 WHERE id=?',[uid]);self.assertEqual(client.request('/api/me')[0],401)
    def test_security_14_nul_password_rejected_cleanly(self):
        client,uid=self.account('NulPasswordVictim');result=client.post('/api/me/password',{'current_password':base.PASSWORD,'password':'validlengthpass\x00hidden'});self.assertEqual(result[0],400,result[1])
    def test_security_15_request_host_is_validated(self):
        self.assertEqual(self.guest.request('/api/session',headers={'Host':'attacker.invalid'})[0],400)

    def test_security_16_all_declared_admin_and_staff_routes_deny_members(self):
        result=subprocess.run([*base.PHP_ARGS,'tests/php/routes.php'],cwd=base.ROOT,env=self.env,text=True,capture_output=True,check=True)
        checked=0
        for route in json.loads(result.stdout):
            permission=route['permission']
            if not permission:continue
            path=route['pattern'][2:-3].replace(r'(\d+)','999999').replace('([a-zA-Z0-9-]+)','en').replace('([a-f0-9]{64})','a'*64).replace('(rank|badge)','badge')
            body={}if route['method']not in ['GET','HEAD']else None
            status=self.guest.request(path,route['method'],body)[0];self.assertEqual(status,401,(route,status))
            if permission=='staff'or permission.startswith('admin:'):
                status=self.alice.request(path,route['method'],body)[0];self.assertEqual(status,403,(route,status));checked+=1
        self.assertGreater(checked,30)
    def test_security_17_rate_limits_do_not_trust_forwarded_addresses(self):
        statuses=[]
        for i in range(13):statuses.append(self.guest.post('/api/auth/login',{'identity':'AbsentAccount','password':'wrong-password-value'})[0])
        self.assertEqual(statuses[-1],429,statuses)
        client=base.Client(self.base);client.get('/api/session')
        self.assertEqual(client.request('/api/auth/login','POST',{'identity':'AbsentAccount','password':'wrong-password-value'},{'X-Forwarded-For':'203.0.113.42'})[0],429)
    def test_security_18_idle_and_absolute_session_expiry(self):
        client,uid=self.account('IdleSessionVictim');sid=next(c.value for c in client.jar if c.name=='CONCOURSEID');path=next((base.ROOT/'storage'/'sessions').glob('*/sess_'+sid))
        value=path.read_text();path.write_text(re.sub(r'last_seen_at\|i:\d+;',f'last_seen_at|i:{int(time.time())-1801};',value));self.assertEqual(client.request('/api/me')[0],401)
        client.post('/api/auth/login',{'identity':'IdleSessionVictim','password':base.PASSWORD});sid=next(c.value for c in client.jar if c.name=='CONCOURSEID');path=next((base.ROOT/'storage'/'sessions').glob('*/sess_'+sid))
        value=path.read_text();path.write_text(re.sub(r'authenticated_at\|i:\d+;',f'authenticated_at|i:{int(time.time())-43201};',value));self.assertEqual(client.request('/api/me')[0],401)
    def test_security_19_private_forum_and_audit_boundaries_for_scoped_staff(self):
        mod,uid=self.account('PrivateScopeModerator','moderator',scopes=[2]);limited,lid=self.account('PrivateLimitedAdmin','admin',['members'])
        secret=self.topic(self.owner,forum=4,title='StaffOnlyUnlistedSecret')
        self.assertEqual(mod.request(f'/api/topics/{secret}')[0],404)
        self.assertEqual(limited.request(f'/api/topics/{secret}')[0],404)
        result=mod.get('/api/moderation');self.assertTrue(all(x['actor_id']==uid for x in result['log']))
        self.assertEqual(self.owner.post('/api/moderation/warnings',{'user_id':self.owner_id,'reason':'Do not lock out the owner.','points':10})[0],403)


    def test_security_20_concurrent_totp_single_use(self):
        client,uid=self.account('ConcurrentTotpVictim');secret=client.post('/api/me/mfa/setup',{'password':base.PASSWORD})[1]['secret'];client.post('/api/me/mfa/enable',{'code':self.otp(secret)})
        clients=[base.Client(self.base) for _ in range(4)]
        for c in clients:c.get('/api/session')
        code=self.otp(secret,30)
        with concurrent.futures.ThreadPoolExecutor(max_workers=4)as pool:results=list(pool.map(lambda c:c.post('/api/auth/login',{'identity':'ConcurrentTotpVictim','password':base.PASSWORD,'code':code})[0],clients))
        self.assertEqual(results.count(200),1,results);self.assertTrue(all(s in [200,403]for s in results),results)
    def test_security_21_upload_quota_cannot_race(self):
        client,uid=self.account('QuotaVictim');other=base.Client(self.base);other.get('/api/session');other.post('/api/auth/login',{'identity':'QuotaVictim','password':base.PASSWORD})
        self.sql('INSERT INTO {assets}(owner_id,name,mime,storage_name,sha256,size,created_at) VALUES(?,?,?,?,?,?,?)',[uid,'quota.txt','text/plain','test-quota-only.bin','0'*64,100*1024*1024-100,'2026-10-28T00:00:00Z'])
        payload={'name':'small.txt','base64':base64.b64encode(b'a'*80).decode()}
        with concurrent.futures.ThreadPoolExecutor(max_workers=2)as pool:results=list(pool.map(lambda c:c.post('/api/assets',payload)[0],[client,other]))
        self.assertEqual(sorted(results),[200,403],results)
    def test_security_22_session_cookie_is_isolated_per_installation(self):
        client,uid=self.account('IsolationVictim');sid=next(c.value for c in client.jar if c.name=='CONCOURSEID')
        with socket.socket()as sock:sock.bind(('127.0.0.1',0));port=sock.getsockname()[1]
        path=Path(self.temp.name)/'isolated-config.php';original=Path(self.env['CONCOURSE_CONFIG']).read_text();path.write_text(original.replace(self.base,f'http://127.0.0.1:{port}').replace("'app_key' => '","'app_key' => 'different-installation-"))
        env=self.env.copy();env['CONCOURSE_CONFIG']=str(path);env.pop('PHP_CLI_SERVER_WORKERS',None)
        process=subprocess.Popen([*base.PHP_ARGS,'-S',f'127.0.0.1:{port}','-t','public','public/router.php'],cwd=base.ROOT,env=env,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL)
        try:
            other=base.Client(f'http://127.0.0.1:{port}')
            for _ in range(100):
                try:other.get('/api/session');break
                except Exception:time.sleep(.05)
            self.assertEqual(other.request('/api/me',headers={'Cookie':'CONCOURSEID='+sid})[0],401)
            self.assertEqual(client.request('/api/me')[0],200)
        finally:process.terminate();process.wait(timeout=5)


    def test_security_23_admin_capabilities_are_independent(self):
        routes={'system':('/api/admin/overview','GET'),'members':('/api/admin/users','GET'),'forums':('/api/admin/forums','GET'),'settings':('/api/admin/settings','GET'),'content':('/api/admin/databases','POST')}
        for section in routes:
            client,uid=self.account('Capability'+section,'admin',[section])
            for capability,(path,method)in routes.items():
                status=client.request(path,method,{}if method=='POST'else None)[0]
                self.assertEqual(status,(400 if method=='POST'else 200)if section==capability else 403,(section,capability,status))
            if section=='content':self.assertEqual(client.post('/api/moderation/warnings',{'user_id':self.alice_id,'reason':'Content permissions are not member sanctions.','points':10})[0],403)


def load_tests(loader,tests,pattern):
    return unittest.TestSuite(SecurityTests(name) for name in sorted(dir(SecurityTests)) if name.startswith('test_security_'))

if __name__=='__main__':unittest.main(verbosity=2)
