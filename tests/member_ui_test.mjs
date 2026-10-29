import assert from 'node:assert/strict';
import {spawnSync} from 'node:child_process';
import {readFile} from 'node:fs/promises';

// Unit-test rendered admin HTML without a browser session or real credentials.
const memberEvents={};
globalThis.document={addEventListener(name,handler){memberEvents[name]=handler;}};
const dataUrl=code=>'data:text/javascript;base64,'+Buffer.from(code).toString('base64');
const source=name=>readFile(new URL('../public/'+name,import.meta.url),'utf8');
const i18nUrl=dataUrl(await source('i18n.js'));
const uiUrl=dataUrl((await source('ui.js')).replace("'./i18n.js'",JSON.stringify(i18nUrl)));
const linked=async name=>dataUrl((await source(name)).replaceAll("'./i18n.js'",JSON.stringify(i18nUrl)).replaceAll("'./ui.js'",JSON.stringify(uiUrl)));
const {configure,page,rewardInput}=await import(await linked('member-tools.js'));
const {badgeIcon,avatar,avatarStyle,homeLayout}=await import(uiUrl);
const {css}=await import(await linked('customization.js'));
const attack='<img src=x onerror="alert(1)">';
let protectedAccount=false;
configure({api:async path=>path.includes('/control')?{
  member:{username:attack},restriction:{permanent:true,reason:attack},can_restrict:!protectedAccount,
  history:[{detail:{kind:'permanent',reason:attack},moderator:attack,created_at:'2026-01-01T00:00:00Z'}]
}:{icons:['star','heart'],ranks:[{id:1,name:attack,points:1,metric:'posts'}],badges:[{id:1,name:attack,description:attack,icon:'star',icon_asset_id:42,title:attack,threshold_posts:1,threshold_reputation:0}]}});
const member=await page('/admin/member/2');
assert(!member.includes(attack));assert(member.includes('&lt;img'));
assert(member.includes('data-member-form="restriction"'));assert(member.includes('value="permanent"'));assert(member.includes('value="temporary"'));assert(member.includes('value="lift"'));assert(member.includes('minlength="5"'));
protectedAccount=true;
assert(!(await page('/admin/member/1')).includes('data-member-form="restriction"'));
const rewards=await page('/admin/rewards');assert(!rewards.includes(attack));assert(rewards.includes('&lt;img'));assert(rewards.includes('name="threshold_posts"'));assert(rewards.includes('name="title"'));assert(rewards.includes('name="icon"'));assert(rewards.includes('name="metric"'));
assert(rewards.includes('name="badge_image"'));assert(rewards.includes('name="icon_source"'));assert(rewards.includes('value="custom" selected'));assert(rewards.includes('/api/assets/42'));
assert(badgeIcon({icon_asset_id:42},'/community').includes('src="/community/api/assets/42"'));
assert(badgeIcon({icon:'heart'}).startsWith('<svg'));
assert(badgeIcon({icon_asset_id:attack,icon:attack}).startsWith('<svg'));
assert(!badgeIcon({icon_asset_id:attack,icon:attack}).includes(attack));
const uploaded=[];
configure({api:async(...args)=>{uploaded.push(args);return {id:77};}});
const image={name:'art.png',size:3,arrayBuffer:async()=>new Uint8Array([0,128,255]).buffer};
const imageForm={dataset:{kind:'badge'},elements:{badge_image:{files:[image],value:'art.png'},icon_asset_id:{value:''}}};
const input={icon_source:'custom',icon:'heart',icon_asset_id:'',badge_image:image,threshold_posts:'1'};
const payload=await rewardInput(input,imageForm);
assert.equal(payload.icon_asset_id,77);assert.equal(payload.threshold_posts,1);assert(!('badge_image' in payload));assert(!('icon_source' in payload));
assert.deepEqual(uploaded,[['/api/assets','POST',{name:'art.png',base64:'AID/'}]]);
assert.equal(imageForm.elements.icon_asset_id.value,'77');assert.equal(imageForm.elements.badge_image.value,'');
imageForm.elements.badge_image.files=[];
assert.equal((await rewardInput({...input,icon_asset_id:'77'},imageForm)).icon_asset_id,77);
assert.equal(uploaded.length,1,'retaining an image must not upload again');
imageForm.elements.badge_image.files=[{...image,size:2*1024*1024+1}];
await assert.rejects(rewardInput(input,imageForm),/2 MB/);
assert.equal((await rewardInput({...input,icon_source:'builtin'},imageForm)).icon_asset_id,null);
assert.equal(uploaded.length,1,'built-in mode must ignore a selected file');
imageForm.elements.badge_image.files=[];
await assert.rejects(rewardInput(input,imageForm),/Choose a badge image/);
// Exercise the real change handler: preview images must use the allowed data: scheme.
const preview={},builtin={},custom={};
const previewFile={size:100};
const previewForm={elements:{icon_source:{value:'custom'},icon:{value:'heart'},icon_asset_id:{value:''},badge_image:{files:[previewFile],setCustomValidity(message){this.error=message;}}},querySelector(selector){return {'[data-badge-preview]':preview,'[data-badge-builtin]':builtin,'[data-badge-custom]':custom}[selector];}};
preview.replaceChildren=img=>{preview.image=img;};document.createElement=()=>({});
globalThis.FileReader=class {readAsDataURL(file){assert.equal(file,previewFile);this.result='data:image/png;base64,AID/';this.onload();}};
const changeInput={name:'badge_image',matches:()=>false,closest:()=>previewForm};
memberEvents.change({target:changeInput});
assert.equal(preview.image.src,'data:image/png;base64,AID/');assert.equal(builtin.hidden,true);assert.equal(custom.hidden,false);assert.equal(previewForm.elements.badge_image.disabled,false);
previewForm.elements.icon_source.value='builtin';changeInput.name='icon_source';memberEvents.change({target:changeInput});
assert.equal(custom.hidden,true);assert.equal(previewForm.elements.badge_image.disabled,true);assert(preview.innerHTML.startsWith('<svg'));
document.querySelector=()=>null;
assert(avatar({username:'DemoOwner',avatar_id:42,avatar_color:null}).includes('/api/assets/42'));
assert(!avatar({username:'DemoOwner',avatar_id:42}).includes('>D<'));
assert(!avatar({username:'DemoOwner',color:'#147f8c'}).includes('--avatar:'));
assert(avatar({username:'DemoOwner',avatar_color:'#f7df91'}).includes('--avatar:#f7df91'));
assert(avatarStyle('#ffffff').includes('--avatar-ink:#17242b'));
assert.equal(avatarStyle('url(https://attacker.invalid)'), '');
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
theme.page_background_id=7;theme.header_background_id=8;theme.light.avatar='#ffffff';
assert(css(theme,'/community').includes('body{background-image:url("/community/api/assets/7")'));
const phpCss=spawnSync(php,[...args,'-r','require "app/bootstrap.php"; echo Concourse\\Support\\Appearance::css(json_decode(stream_get_contents(STDIN),true),"/community");'],{input:JSON.stringify(theme),encoding:'utf8'});
assert.equal(phpCss.status,0,phpCss.stderr);assert.equal(css(theme,'/community'),phpCss.stdout,'saved and preview styles must agree');
const fragments={welcome:'Welcome fragment',forums:'Forums fragment',community:'Community fragment',latest:'Latest fragment',events:'Events fragment'};
let layout=homeLayout(theme,fragments);assert(layout.indexOf('Welcome fragment')<layout.indexOf('Forums fragment'));
const reordered=structuredClone(theme);reordered.home_blocks.reverse();reordered.home_blocks.find(b=>b.id==='events').region='main';reordered.home_blocks.find(b=>b.id==='latest').visible=false;
layout=homeLayout(reordered,fragments);assert(layout.indexOf('Events fragment')<layout.indexOf('Forums fragment'));assert(!layout.includes('Latest fragment'));assert(layout.includes('data-home-region="side"'));
reordered.home_blocks.forEach(b=>b.region='main');assert(!homeLayout(reordered,fragments).includes('class="home-layout columns"'));
// Theme forms expose the new controls and submit only the current page's settings.
const customization=await import(await linked('customization.js'));
globalThis.window={addEventListener(){}};
const themeCalls=[];
customization.configure({base:()=>'/community',api:async(path,method,body)=>{if(!method)return {theme:structuredClone(theme),defaults:structuredClone(theme),block_labels:{plugin_shoutbox_main:'Shout Box',plugin_celebrations_main:'Birthdays & Anniversaries'}};themeCalls.push([path,method,body]);return {id:88};},toast(){},render(){}});
const layoutEditor=await customization.page('/admin/appearance/layout');
assert(layoutEditor.includes('data-home-block-row="forums"'));assert(layoutEditor.includes('data-move-block="up"'));assert(layoutEditor.includes('home_region_welcome'));assert(layoutEditor.includes('home_visible_events'));
const backgroundEditor=await customization.page('/admin/appearance/backgrounds');assert(backgroundEditor.includes('name="upload_page_background_id"'));assert(backgroundEditor.includes('name="remove_header_background_id"'));
const mockRow=(id,region,visible)=>({dataset:{homeBlockRow:id},querySelector:selector=>selector==='select'?{value:region}:{checked:visible}});
assert.deepEqual(customization.readHomeBlocks({querySelectorAll:()=>[mockRow('events','main',true),mockRow('welcome','side',false)]}),[{id:'events',region:'main',visible:true},{id:'welcome',region:'side',visible:false}]);
const originalFormData=globalThis.FormData;globalThis.FormData=class {constructor(form){this.entries=form.values;}*[Symbol.iterator](){yield* this.entries;}};
const formError={},submitButton={};
const backgroundForm={dataset:{customForm:'theme',tab:'backgrounds'},values:[['page_background_id',''],['header_background_id','8']],elements:{upload_page_background_id:{files:[image],value:'art.png'},page_background_id:{value:''},header_background_id:{value:'8'}},querySelector:selector=>selector==='[data-error]'?formError:submitButton};
await memberEvents.submit({target:{closest:()=>backgroundForm},preventDefault(){}});
assert.equal(formError.textContent,'');assert.deepEqual(themeCalls[0],['/api/assets','POST',{name:'art.png',base64:'AID/'}]);
assert.deepEqual(themeCalls[1],['/api/admin/appearance','PATCH',{page_background_id:88,header_background_id:8}]);
globalThis.FormData=originalFormData;
// One active theme sheet lets removed images and newly shown blocks take effect immediately.
const savedStyle={},initialSheet={};document.querySelector=selector=>selector==='#theme-settings'?savedStyle:selector==='#community-theme'?initialSheet:null;document.documentElement={dataset:{}};globalThis.localStorage={getItem:()=>null};
customization.apply({...theme,default_mode:'light'});assert.equal(initialSheet.disabled,true);assert.equal(savedStyle.disabled,false);assert(savedStyle.textContent.includes('/community/api/assets/7'));
console.log('Admin UI: protected-account controls, sanction/reward form fields, HTML injection escaping, member editor field ownership and logo fallback passed.');
