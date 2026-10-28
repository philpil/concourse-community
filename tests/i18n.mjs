import assert from 'node:assert/strict';
import {readFile} from 'node:fs/promises';
const code=await readFile(new URL('../public/i18n.js',import.meta.url),'utf8');
const {t,html,msg,htmlText,initialise}=await import('data:text/javascript;base64,'+Buffer.from(code).toString('base64'));
globalThis.document={documentElement:{},querySelector:()=>null};globalThis.localStorage={getItem:()=>null};
await initialise({installed:true,settings:{language:'ar',languages:{enabled:['en','ar'],items:[]}}},async()=>({code:'ar',direction:'rtl',messages:{'Forums':'المنتديات','Hello {0}':'مرحبًا {0}','Danger':'<img src=x onerror=alert(1)>','Search':'بحث','{0} replies':'{0} ردود'}}));
assert.equal(t('Forums'),'المنتديات');assert.equal(t('Missing phrase'),'Missing phrase');assert.equal(msg`Hello ${'Phil'}`,'مرحبًا Phil');
assert.equal(document.documentElement.dir,'rtl');
assert.equal(html`<h1>Forums</h1><p>${'Forums'}</p>`,'<h1>المنتديات</h1><p>Forums</p>'); // Member text remains untouched.
assert.equal(html`<p>${3} replies</p>`,'<p>3 ردود</p>');
assert.equal(htmlText('<input placeholder="Search" name="search">'),'<input placeholder="بحث" name="search">');
assert.equal(html`<p>Danger</p>`,'<p>&lt;img src=x onerror=alert(1)&gt;</p>');
assert.equal(html`<p>${'<b>Already escaped by caller</b>'}</p>`,'<p><b>Already escaped by caller</b></p>');
assert.equal(html`<a href="${'/api/user/1'}">Forums</a>`,'<a href="/api/user/1">المنتديات</a>');
for(const locale of ['en','de','fr','es','ar']){const pack=JSON.parse(await readFile(new URL('../languages/'+locale+'.json',import.meta.url)));assert.equal(pack.code,locale);assert.ok(pack.messages.Forums);for(const [key,value]of Object.entries(pack.messages))assert.deepEqual([...key.matchAll(/\{\d+\}/g)].map(x=>x[0]).sort(),[...value.matchAll(/\{\d+\}/g)].map(x=>x[0]).sort());}
console.log('Translation templates, fallbacks, RTL, content isolation and pack placeholders passed.');
