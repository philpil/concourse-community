"""Parse actual PHP/JS render output from malicious Markdown; no browser shortcuts."""
from html.parser import HTMLParser
from pathlib import Path
import json
import os
import random
import subprocess
from urllib.parse import urlsplit
ROOT=Path(__file__).resolve().parents[1]
PHP=os.environ.get('PHP_BINARY','php');ARGS=[PHP]+(['-c',os.environ['PHP_INI']]if os.environ.get('PHP_INI')else[])
class Check(HTMLParser):
    def handle_starttag(self,tag,attrs):
        assert tag in {'p','div','h3','h4','blockquote','pre','code','strong','em','a'},(tag,attrs)
        for key,value in attrs:
            assert key in {'class','href','rel','target'},(key,value)
            if key=='href':assert urlsplit(value).scheme in {'http','https'},value
            if key=='class':assert value in {'paragraph-gap','list-line'},value
payloads=['<script>alert(1)</script>','<img src=x onerror=alert(1)>','[x](javascript:alert(1))','[x](data:text/html,<script>alert(1)</script>)','[x](https://example.com/&quot; onclick=&quot;alert(1))','[x](https://example.com/"onmouseover="alert(1))','```html\n<script>alert(1)</script>\n```','\x00'+'999'+'\x00','<svg><a xlink:href="javascript:alert(1)">a</a></svg>','[a](https://example.com/?x=**bold**&y=`code`)']
rng=random.Random(20261028);atoms=['<','>','"',"'",'&quot;','&#x3c;','[x](',')','javascript:','https://example.com/','**','`','\n','<script>','onerror=','<svg>','</style>']
for _ in range(600):payloads.append(''.join(rng.choices(atoms,k=rng.randint(2,20))))
js=subprocess.run(['node','tests/render_security.mjs'],cwd=ROOT,input=json.dumps(payloads),text=True,capture_output=True,check=True)
php=subprocess.run([*ARGS,'-r','require "app/bootstrap.php";$input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);echo json_encode(array_map([Concourse\\Support\\Markdown::class,"render"],$input),JSON_THROW_ON_ERROR);'],cwd=ROOT,input=json.dumps(payloads),text=True,capture_output=True,check=True)
for name,data in [('JavaScript',js.stdout),('PHP',php.stdout)]:
    outputs=json.loads(data)
    for output in outputs:
        if output is None:continue
        parser=Check(convert_charrefs=True);parser.feed(output);parser.close()
    print(f'{name}: {len(outputs)} malicious/edge Markdown inputs passed the HTML allowlist check.')
