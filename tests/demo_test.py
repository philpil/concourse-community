"""Exercise the Codespaces launcher and first-use setup with disposable data."""
import http.cookiejar
import json
import os
from pathlib import Path
import re
import shutil
import signal
import socket
import subprocess
import tempfile
import time
import unittest
import urllib.error
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[1]


class DemoTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp = tempfile.TemporaryDirectory(prefix='concourse-demo-test-')
        cls.root = Path(cls.temp.name)
        for directory in ['app', 'public', 'languages', '.devcontainer']:
            shutil.copytree(ROOT / directory, cls.root / directory)
        (cls.root / 'config').mkdir()
        (cls.root / 'storage').mkdir()
        with socket.socket() as sock:
            sock.bind(('127.0.0.1', 0))
            cls.port = sock.getsockname()[1]
        cls.base = f'http://127.0.0.1:{cls.port}'
        cls.env = {**os.environ, 'CONCOURSE_DEMO_PORT': str(cls.port)}
        for key in ['CODESPACE_NAME', 'GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN', 'CONCOURSE_DEMO_DIR', 'CONCOURSE_DEMO_URL']:
            cls.env.pop(key, None)
        cls.jar = http.cookiejar.CookieJar()
        cls.client = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(cls.jar))
        cls.start()
        for _ in range(100):
            try:
                cls.page = cls.get('/').read().decode()
                break
            except (OSError, urllib.error.URLError):
                time.sleep(.05)
        else:
            raise RuntimeError('Demo did not start: ' + (cls.root / '.openai/codespaces/server.log').read_text())
        cls.csrf = re.search(r'name="csrf" value="([a-f0-9]+)"', cls.page)[1]

    @classmethod
    def start(cls):
        return subprocess.run(['sh', '.devcontainer/start-demo.sh'], cwd=cls.root, env=cls.env, check=True, capture_output=True, text=True).stdout

    @classmethod
    def get(cls, path):
        return cls.client.open(cls.base + path, timeout=10)

    def post(self, data, **headers):
        request = urllib.request.Request(self.base + '/demo/start', data=urllib.parse.urlencode(data).encode(), headers=headers)
        try:
            return self.client.open(request, timeout=10)
        except urllib.error.HTTPError as error:
            return error

    def test_01_welcome_and_boundaries(self):
        self.assertIn('Try the forum as its administrator.', self.page)
        self.assertNotIn('name="install_token"', self.page)
        self.assertEqual(self.get('/styles.css').status, 200)
        request = urllib.request.Request(self.base, headers={'Host': 'attacker.invalid'})
        with self.assertRaises(urllib.error.HTTPError) as error:
            self.client.open(request)
        self.assertEqual(error.exception.code, 400)
        self.assertEqual(self.post({'csrf': self.csrf}, Origin='https://attacker.invalid').status, 403)
        self.assertEqual(self.post({'csrf': 'wrong'}).status, 403)
        self.assertFalse((self.root / '.openai/codespaces/local.php').exists())

    def test_02_password_validation(self):
        self.assertEqual(self.post({'csrf': self.csrf, 'password': 'short', 'confirm': 'short'}).status, 400)
        self.assertEqual(self.post({'csrf': self.csrf, 'password': 'test-only-demo-password', 'confirm': 'different'}).status, 400)

    def test_03_install_and_admin_session(self):
        response = self.post({'csrf': self.csrf, 'name': 'My Demo Forum', 'password': 'test-only-demo-password', 'confirm': 'test-only-demo-password'})
        self.assertEqual(response.status, 200)
        self.assertIn('/#/admin', response.url)
        session = json.load(self.get('/api/session'))
        self.assertEqual(session['user']['username'], 'DemoOwner')
        self.assertEqual(session['user']['role'], 'admin')
        self.assertEqual(self.get('/api/admin/users').status, 200)
        self.assertTrue((self.root / '.openai/codespaces/forum.sqlite').exists())

    def test_04_restart_preserves_installation(self):
        config = self.root / '.openai/codespaces/local.php'
        original = config.read_bytes()
        self.assertIn('already listening', self.start())
        self.post({'csrf': self.csrf, 'password': 'another-test-password', 'confirm': 'another-test-password'})
        self.assertEqual(config.read_bytes(), original)
        self.assertEqual(json.load(self.get('/api/session'))['user']['username'], 'DemoOwner')
        with self.assertRaises(urllib.error.HTTPError) as error:
            self.get('/.openai/codespaces/local.php')
        self.assertIn(error.exception.code, [403, 404])

    def test_05_codespaces_default_origin_and_refresh(self):
        # This used to silently become localhost if the forwarding-domain
        # variable was missing, and an alive worker retained that bad origin.
        self.env['CODESPACE_NAME'] = 'sample-codespace'
        self.assertIn('already listening', self.start())
        origin = self.root / '.openai/codespaces/origin.txt'
        expected = f'https://sample-codespace-{self.port}.app.github.dev'
        self.assertEqual(origin.read_text(), expected)
        request = urllib.request.Request(self.base + '/api/session', headers={'Host': 'localhost:' + str(self.port), 'X-Forwarded-Host': urllib.parse.urlparse(expected).netloc})
        # The installed forum has a different origin, so it must fail closed.
        with self.assertRaises(urllib.error.HTTPError) as error:
            self.client.open(request)
        self.assertEqual(error.exception.code, 400)
        self.env['CONCOURSE_DEMO_URL'] = self.base
        self.start()
        self.assertEqual(origin.read_text(), self.base)
        self.assertEqual(self.get('/api/session').status, 200)

    def test_06_proxy_and_origin_rules(self):
        php = self.env.get('PHP_BINARY', 'php')
        command = [php] + (['-c', self.env['PHP_INI']] if self.env.get('PHP_INI') else [])
        result = subprocess.run(command + ['tests/php/demo_proxy_test.php'], cwd=ROOT, capture_output=True, text=True)
        self.assertEqual(result.returncode, 0, result.stdout + result.stderr)

    @classmethod
    def tearDownClass(cls):
        pid = int((cls.root / '.openai/codespaces/server.pid').read_text())
        os.kill(pid, signal.SIGTERM)
        cls.temp.cleanup()


if __name__ == '__main__':
    unittest.main(verbosity=2)
