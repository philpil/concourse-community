import {h} from './ui.js';
const loaded=new Map();
/** Only server-discovered plugin IDs can select a same-origin, flat JavaScript module. */
export async function loadPlugins(descriptors,context){
  const wanted=new Set((descriptors||[]).map(item=>item.id));for(const [id,module]of loaded)if(!wanted.has(id))module.deactivate?.();
  const active=[];for(const descriptor of descriptors||[]){if(!/^[a-z][a-z0-9-]{0,31}$/.test(descriptor.id))continue;
    try{let module=loaded.get(descriptor.id);if(!module){module=await import(context.base()+'/plugin-'+descriptor.id+'.js');module.configure?.(context);loaded.set(descriptor.id,module);}active.push({descriptor,module});}catch(error){console.error('Plugin could not be loaded:',descriptor.id);}
  }return active;
}
export function pluginBlocks(active,context){
  const fragments={};for(const {descriptor,module}of active)for(const block of descriptor.blocks||[]){const id='plugin_'+descriptor.id+'_'+block.key;try{fragments[id]=module.renderBlock(block.key,descriptor.settings,context);}catch{fragments[id]=`<div class="card card-body">${h(block.label)}: unavailable</div>`;}}return fragments;
}
export function afterPluginsRender(active){for(const {descriptor,module}of active)try{Promise.resolve(module.afterRender?.(descriptor.settings)).catch(()=>console.error('Plugin render failed:',descriptor.id));}catch{console.error('Plugin render failed:',descriptor.id);}}

/** Named shell slots are optional; existing plugins need not implement them. */
export function pluginSlot(active,name){return active.map(({descriptor,module})=>{try{return module.renderSlot?.(name,descriptor.settings)||'';}catch{return '';}}).join('');}
