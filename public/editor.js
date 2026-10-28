import {t as tr,html as templateHTML,msg,htmlText} from './i18n.js';
import { h,markdown } from './ui.js';

/** Visual editor with Markdown storage. Raw pasted HTML is never submitted to the server. */
export function enhanceEditors(root=document) {
  for(const textarea of root.querySelectorAll('textarea[name=body]')){
    if(textarea.dataset.enhanced||textarea.closest('[data-no-editor]'))continue;textarea.dataset.enhanced='1';
    const toolbar=document.createElement('div');toolbar.className='format-toolbar rich-toolbar';toolbar.innerHTML=templateHTML`<button type="button" data-mode="visual">Visual</button><button type="button" data-mode="source">Markdown</button><span class="right"></span>${[['strong',tr('Bold')],['em',tr('Italic')],['blockquote',tr('Quote')],['code',tr('Code')],['ul',tr('List')],['a',tr('Link')]].map(([tag,label])=>templateHTML`<button type="button" data-tag="${tag}">${label}</button>`).join('')}`;
    const editable=document.createElement('div');editable.className='visual-editor prose';editable.contentEditable='true';editable.role='textbox';editable.setAttribute('aria-label',tr('Visual message editor'));editable.setAttribute('aria-multiline','true');editable.innerHTML=markdown(textarea.value);textarea.before(toolbar,editable);textarea.hidden=true;
    const required=textarea.required;textarea.required=false;let syncing=false;
    const sync=()=>{syncing=true;textarea.value=toMarkdown(editable);textarea.dispatchEvent(new Event('input',{bubbles:true}));syncing=false;};
    editable.addEventListener('input',sync);editable.addEventListener('paste',event=>{event.preventDefault();const text=event.clipboardData.getData('text/plain');insertText(text);sync();});
    toolbar.addEventListener('mousedown',event=>event.preventDefault());toolbar.addEventListener('click',event=>{
      const button=event.target.closest('button');if(!button)return;
      if(button.dataset.mode){const source=button.dataset.mode==='source';if(source)sync();else editable.innerHTML=markdown(textarea.value);textarea.hidden=!source;textarea.required=source&&required;editable.hidden=source;return;}
      editable.focus();const selection=window.getSelection();if(!selection.rangeCount)return;const range=selection.getRangeAt(0);if(!editable.contains(range.commonAncestorContainer))return;
      const tag=button.dataset.tag;const node=document.createElement(tag);if(tag==='a'){const url=window.prompt(tr('Link URL (http or https):'));if(!url||!/^https?:\/\/[^\s]+$/i.test(url))return;node.setAttribute('href',url);node.setAttribute('rel','noopener noreferrer');}
      if(tag==='ul'){const li=document.createElement('li');li.append(range.extractContents());if(!li.textContent)li.textContent=tr('List item');node.append(li);}else{node.append(range.extractContents());if(!node.textContent)node.textContent=tag==='a'?tr('Link text'):'text';}
      range.insertNode(node);range.selectNodeContents(node);selection.removeAllRanges();selection.addRange(range);sync();
    });
    textarea.addEventListener('input',()=>{if(!syncing)editable.innerHTML=markdown(textarea.value);});
    textarea.form?.addEventListener('submit',()=>{if(!editable.hidden)sync();},true);
  }
}
function insertText(text){const selection=window.getSelection();if(!selection.rangeCount)return;const range=selection.getRangeAt(0);range.deleteContents();const node=document.createTextNode(text);range.insertNode(node);range.setStartAfter(node);range.collapse(true);selection.removeAllRanges();selection.addRange(range);}
function toMarkdown(root){
  const visit=node=>{if(node.nodeType===Node.TEXT_NODE)return node.textContent;if(node.nodeType!==Node.ELEMENT_NODE)return '';const text=[...node.childNodes].map(visit).join('');switch(node.tagName){case tr('STRONG'):case 'B':return `**${text}**`;case tr('EM'):case 'I':return `*${text}*`;case tr('CODE'):return '`'+text+'`';case tr('PRE'):return '\n```\n'+node.textContent+'\n```\n';case 'A':{const url=node.getAttribute('href')||'';return /^https?:\/\/[^\s()]+$/i.test(url)?`[${text}](${url})`:text;}case tr('BR'):return '\n';case tr('LI'):return `- ${text.trim()}\n`;case tr('BLOCKQUOTE'):return '\n'+text.trim().split('\n').map(line=>'> '+line).join('\n')+'\n';case 'H1':case 'H2':case 'H3':return '\n## '+text.trim()+'\n';case tr('DIV'):case 'P':return text+'\n\n';default:return text;}};
  return [...root.childNodes].map(visit).join('').replace(/\n{3,}/g,'\n\n').trim();
}
