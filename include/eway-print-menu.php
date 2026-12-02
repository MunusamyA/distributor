<?php // Server-side PHP include. Emits inline JS only; no new external JS/CSS file. ?>
<script>
(function(){'use strict';
let menu=null,anchor=null,selected='';
function close(){if(menu){menu.hidden=true;menu.style.display='none';}if(anchor)anchor.setAttribute('aria-expanded','false');anchor=null;}
window.ewayPrintMenu=function(ref,button){
 if(!ref)return;
 if(!menu){menu=document.createElement('div');menu.setAttribute('role','menu');menu.setAttribute('aria-label','E-Way Bill print formats');
 menu.style.cssText='position:fixed;z-index:2147483000;width:207px;max-width:calc(100vw - 12px);padding:6px;background:var(--ui-surface,#fff);color:var(--ui-text,#202939);border:1px solid var(--ui-border,#dae1eb);border-radius:9px;box-shadow:0 14px 32px #17203330;';
 menu.innerHTML='<strong style="display:block;padding:7px 9px;border-bottom:1px solid #dce3ec">Print Format</strong>'+[
 ['A4','L','A4 - Landscape'],['A4','P','A4 - Portrait'],['A5','L','A5 - Landscape'],['A5','P','A5 - Portrait']].map(row=>'<button type="button" data-paper="'+row[0]+'" data-orientation="'+row[1]+'" style="display:block;width:100%;text-align:left;padding:9px;border:0;border-radius:5px;background:transparent;color:inherit;cursor:pointer">'+row[2]+'</button>').join('');
 document.body.appendChild(menu);
 menu.addEventListener('click',e=>{const b=e.target.closest('[data-paper]');if(!b)return;
  const token=String(window.App?.getToken?.()||'');if(!token){close();alert('Login expired. Please sign in again.');return;}
  const form=document.createElement('form');form.method='POST';form.action='sales-print.php';form.target='_blank';
  const vals={auth_token:token,ref:selected,print_type:'eway',paper_size:b.dataset.paper,paper_orientation:b.dataset.orientation};
  Object.entries(vals).forEach(([k,v])=>{const input=document.createElement('input');input.type='hidden';input.name=k;input.value=v;form.appendChild(input);});
  document.body.appendChild(form);try{form.submit();}finally{form.remove();close();}
 });
 document.addEventListener('pointerdown',e=>{if(menu&&!menu.hidden&&!menu.contains(e.target)&&!e.target.closest('[data-eway-print]'))close();},true);
 document.addEventListener('keydown',e=>{if(e.key==='Escape')close();});
 window.addEventListener('scroll',close,true);window.addEventListener('resize',close);
 }
 if(menu.hidden===false && anchor===button){close();return;}
 selected=ref;anchor=button||null;menu.hidden=false;menu.style.display='block';
 if(anchor){anchor.setAttribute('aria-expanded','true');const rect=anchor.getBoundingClientRect();menu.style.left=Math.max(6,Math.min(innerWidth-215,rect.left-130))+'px';menu.style.top=Math.min(innerHeight-204,rect.bottom+5)+'px';}
 else{menu.style.left='calc(50% - 104px)';menu.style.top='100px';}
};
})();
</script>
