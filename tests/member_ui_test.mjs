import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFile} from 'node:fs/promises';

// Unit-test rendered admin HTML without a browser session or real credentials.
globalThis.document={addEventListener(){}};
const dataUrl=code=>'data:text/javascript;base64,'+Buffer.from(code).toString('base64');
const source=name=>readFile(new URL('../public/'+name,import.meta.url),'utf8');
const i18nUrl=dataUrl(await source('i18n.js'));
const uiUrl=dataUrl((await source('ui.js')).replace("'./i18n.js'",JSON.stringify(i18nUrl)));
const linked=async name=>dataUrl((await source(name)).replaceAll("'./i18n.js'",JSON.stringify(i18nUrl)).replaceAll("'./ui.js'",JSON.stringify(uiUrl)));
const {configure,page}=await import(await linked('member-tools.js'));
const {css}=await import(await linked('customization.js'));
const attack='<img src=x onerror="alert(1)">';
let protectedAccount=false;
configure({api:async path=>path.includes('/control')?{
  member:{username:attack},restriction:{permanent:true,reason:attack},can_restrict:!protectedAccount,
  history:[{detail:{kind:'permanent',reason:attack},moderator:attack,created_at:'2026-01-01T00:00:00Z'}]
}:{icons:['star','heart'],ranks:[{id:1,name:attack,points:1,metric:'posts'}],badges:[{id:1,name:attack,description:attack,icon:'star',title:attack,threshold_posts:1,threshold_reputation:0}]}});
const member=await page('/admin/member/2');
assert(!member.includes(attack));assert(member.includes('&lt;img'));
assert(member.includes('data-member-form="restriction"'));assert(member.includes('value="permanent"'));assert(member.includes('value="temporary"'));assert(member.includes('value="lift"'));assert(member.includes('minlength="5"'));
protectedAccount=true;
assert(!(await page('/admin/member/1')).includes('data-member-form="restriction"'));
const rewards=await page('/admin/rewards');assert(!rewards.includes(attack));assert(rewards.includes('&lt;img'));assert(rewards.includes('name="threshold_posts"'));assert(rewards.includes('name="title"'));assert(rewards.includes('name="icon"'));assert(rewards.includes('name="metric"'));
// Legacy enhancements must not duplicate the member editor's fields:
// duplicate approval inputs become a RadioNodeList and lose .checked.
const editorUrl=await linked('editor.js');
const featuresUrl=dataUrl((await source('features.js')).replaceAll("'./i18n.js'",JSON.stringify(i18nUrl)).replaceAll("'./ui.js'",JSON.stringify(uiUrl)).replaceAll("'./editor.js'",JSON.stringify(editorUrl)));
const features=await import(featuresUrl);
const inserted=[];
const mockModal={querySelector:selector=>selector==='[data-error]'?{insertAdjacentHTML:(_,html)=>inserted.push(html)}:null,querySelectorAll:()=>[]};
document.querySelector=selector=>selector==='#modal'?mockModal:null;
for(const is_owner of [true,false]){
  features.configureFeatures({session:()=>({user:{role:'admin',is_owner}}),adminData:()=>({items:[{username:'Tester',approval_required:true,admin_permissions:['members'],scopes:[]}]})});
  features.enhanceModal('Manage Tester');
  assert.equal(inserted.length,0,'member controls are already rendered by the member editor');
}
const php=process.env.PHP_BINARY||'php',args=process.env.PHP_INI?['-c',process.env.PHP_INI]:[];
const result=spawnSync(php,[...args,'-r','require "app/bootstrap.php"; echo json_encode(Concourse\\Support\\Appearance::defaults());'],{encoding:'utf8'});
assert.equal(result.status,0,result.stderr);const theme=JSON.parse(result.stdout);
theme.brand_mode='logo-only';theme.logo_id=42;
assert(css(theme).includes('.brand>span{display:none}'));
theme.logo_id=null;assert(!css(theme).includes('.brand>span{display:none}'));
console.log('Admin UI: protected-account controls, sanction/reward form fields, HTML injection escaping, member editor field ownership and logo fallback passed.');
