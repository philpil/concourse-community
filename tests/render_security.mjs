import {readFile} from 'node:fs/promises';
let ui=await readFile(new URL('../public/ui.js',import.meta.url),'utf8');
const i18n=await readFile(new URL('../public/i18n.js',import.meta.url),'utf8');
ui=ui.replace("'./i18n.js'",JSON.stringify('data:text/javascript;base64,'+Buffer.from(i18n).toString('base64')));
const {markdown}=await import('data:text/javascript;base64,'+Buffer.from(ui).toString('base64'));
const values=JSON.parse(await new Promise(resolve=>{let text='';process.stdin.on('data',x=>text+=x);process.stdin.on('end',()=>resolve(text));}));
process.stdout.write(JSON.stringify(values.map(value=>markdown(value))));
