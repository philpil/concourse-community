"""Local-only TLS SMTP tests. No external provider or real recipient is contacted."""
import os
import json
from pathlib import Path
import socket
import ssl
import subprocess
import tempfile
import threading
import unittest
import http_test as base

class SMTPTests(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        cls.temp=tempfile.TemporaryDirectory(prefix='concourse-smtp-test-');cls.root=Path(cls.temp.name)
        subprocess.run(['openssl','req','-x509','-newkey','rsa:2048','-nodes','-keyout',str(cls.root/'key.pem'),'-out',str(cls.root/'cert.pem'),'-days','1','-subj','/CN=localhost','-addext','subjectAltName=DNS:localhost'],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL,check=True)
        (cls.root/'config.php').write_text("<?php return ['base_url'=>'http://localhost','database'=>['driver'=>'sqlite','prefix'=>'smtp_','path'=>"+repr(str(cls.root/'test.sqlite'))+"]];")
    @classmethod
    def tearDownClass(cls):cls.temp.cleanup()
    def exchange(self,mode='starttls',trusted=True,recipient='recipient@example.invalid',subject='Normal subject\r\nBcc: injected@example.invalid',refuse_tls=False):
        listener=socket.socket();listener.bind(('127.0.0.1',0));listener.listen(1);listener.settimeout(6);port=listener.getsockname()[1];received=[];commands=[]
        context=ssl.SSLContext(ssl.PROTOCOL_TLS_SERVER);context.load_cert_chain(self.root/'cert.pem',self.root/'key.pem')
        def serve():
            try:
                conn,_=listener.accept();conn.settimeout(5)
                if mode=='tls':conn=context.wrap_socket(conn,server_side=True)
                stream=conn.makefile('rwb',buffering=0);stream.write(b'220 local test SMTP\r\n')
                while True:
                    line=stream.readline()
                    if not line:break
                    commands.append(line.decode(errors='replace').strip())
                    if line.startswith(b'EHLO'):stream.write(b'250-localhost\r\n250 STARTTLS\r\n')
                    elif line.startswith(b'STARTTLS'):
                        if refuse_tls:stream.write(b'454 TLS unavailable\r\n');break
                        stream.write(b'220 Start TLS\r\n');stream.close();conn=context.wrap_socket(conn,server_side=True);stream=conn.makefile('rwb',buffering=0)
                    elif line.startswith((b'MAIL FROM',b'RCPT TO')):stream.write(b'250 OK\r\n')
                    elif line==b'DATA\r\n':
                        stream.write(b'354 Send data\r\n')
                        while True:
                            part=stream.readline()
                            if part in [b'.\r\n',b'']:break
                            received.append(part)
                        stream.write(b'250 Accepted\r\n')
                    elif line==b'QUIT\r\n':stream.write(b'221 Bye\r\n');break
                    else:stream.write(b'500 Rejected\r\n')
                stream.close();conn.close()
            except (OSError,ssl.SSLError):pass
            finally:listener.close()
        thread=threading.Thread(target=serve,daemon=True);thread.start()
        env=os.environ.copy();env.update({'CONCOURSE_CONFIG':str(self.root/'config.php'),'SMTP_HOST':'localhost','SMTP_PORT':str(port),'SMTP_ENCRYPTION':mode,'MAIL_FROM':'sender@example.invalid','SMTP_USERNAME':'','SMTP_PASSWORD':''})
        args=[*base.PHP_ARGS]+(['-d','openssl.cafile='+str(self.root/'cert.pem')]if trusted else[])
        code='require "app/bootstrap.php";$input=json_decode(stream_get_contents(STDIN),true);try{(new Concourse\\Support\\Mailer(new Concourse\\App(null,false)))->send($input["recipient"],$input["subject"],"First line\\n.\\n..leading\\nFinal line");echo "sent";}catch(Throwable $e){echo "rejected";}'
        process=subprocess.run([*args,'-r',code],cwd=base.ROOT,env=env,input=json.dumps({'recipient':recipient,'subject':subject}),capture_output=True,text=True,timeout=15)
        thread.join(timeout=7);listener.close();self.assertEqual(process.returncode,0,process.stderr)
        return process.stdout,b''.join(received).decode(),commands
    def test_verified_starttls_and_header_dot_injection(self):
        status,message,commands=self.exchange();self.assertEqual(status,'sent');self.assertIn('STARTTLS',commands);self.assertNotIn('\r\nBcc:',message);self.assertIn('\r\n..\r\n...leading\r\n',message)
    def test_verified_implicit_tls(self):self.assertEqual(self.exchange(mode='tls')[0],'sent')
    def test_untrusted_certificate_rejected(self):
        status,message,commands=self.exchange(trusted=False);self.assertEqual(status,'rejected');self.assertEqual(message,'');self.assertFalse(any(c.startswith('RCPT TO')for c in commands))
    def test_starttls_cannot_downgrade(self):
        status,message,commands=self.exchange(refuse_tls=True);self.assertEqual(status,'rejected');self.assertEqual(message,'');self.assertFalse(any(c.startswith('MAIL FROM')for c in commands))
    def test_recipient_injection_rejected(self):self.assertEqual(self.exchange(recipient='recipient@example.invalid\r\nRCPT TO:<bad@example.invalid>')[0],'rejected')

if __name__=='__main__':unittest.main(verbosity=2)
