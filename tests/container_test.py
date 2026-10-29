"""Exercise the packaged Nginx/PHP-FPM image on an isolated localhost container."""
import base64
import json
import subprocess
import time
import unittest
import http_test as base
class ContainerTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.name='concourse-container-security-test'
        subprocess.run(['docker','run','--rm','-d','--name',cls.name,'-p','127.0.0.1::80','-e','INSTALL_TOKEN=isolated-docker-test-installation-key','concourse-security:test'],check=True,capture_output=True)
        port=subprocess.check_output(['docker','port',cls.name,'80/tcp'],text=True).strip().rsplit(':',1)[1];cls.base='http://127.0.0.1:'+port;cls.client=base.Client(cls.base)
        for _ in range(100):
            try:
                if cls.client.request('/api/session')[0]==200:break
            except Exception:time.sleep(.1)
        else:raise RuntimeError('Container did not become healthy.')
        data={'driver':'sqlite','prefix':'web_','install_token':'isolated-docker-test-installation-key','name':'Container security test','base_url':cls.base,'username':'ContainerOwner','email':'container@example.invalid','password':base.PASSWORD,'samples':False}
        result=cls.client.post('/api/setup',data)
        if result[0]!=200:raise RuntimeError(result)
    @classmethod
    def tearDownClass(cls):subprocess.run(['docker','stop',cls.name],stdout=subprocess.DEVNULL,check=True)
    def test_container_private_paths_and_headers(self):
        for path in ['/config/local.php','/.env','/.git/config','/app/bootstrap.php','/storage/community.sqlite','/tests/php/db.php','/plugins/shoutbox/plugin.php','/plugins/shoutbox/manifest.json','/%2e%2e/config/local.php']:
            status,body,_=self.client.request(path);self.assertIn(status,[400,403,404],(path,status));self.assertNotIn('app_key',str(body))
        status,body,headers=self.client.request('/api/session');self.assertEqual(status,200);self.assertIsNone(headers.get('X-Powered-By'));self.assertNotIn('PHP',headers.get('Server',''));self.assertIn('no-store',headers.get('Cache-Control',''))
    def test_upload_remains_data_outside_document_root(self):
        result=self.client.post('/api/assets',{'name':'payload.txt','base64':base64.b64encode(b'Text containing <?php echo "inert"; ?>').decode()});self.assertEqual(result[0],200,result[1]);status,body,headers=self.client.request('/api/assets/'+str(result[1]['id']));self.assertEqual(status,200);self.assertIn('attachment',headers['Content-Disposition']);self.assertIn('<?php',body)
    def test_web_worker_cannot_modify_application_source(self):
        result=subprocess.run(['docker','exec','--user','www-data',self.name,'php','-r','exit(is_writable("/var/www/html/app/bootstrap.php")?1:0);']);self.assertEqual(result.returncode,0)
if __name__=='__main__':unittest.main(verbosity=2)
