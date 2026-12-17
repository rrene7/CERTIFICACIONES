(() => {
  'use strict';
  function init() {
    const form=document.getElementById('hm-upload-form');
    if(!form || form.dataset.previewInitialized==='1')return;
    const input=document.getElementById('hm-file');
    const frame=document.getElementById('hm-preview');
    const empty=document.getElementById('hm-empty');
    const actions=document.getElementById('hm-preview-actions');
    const open=document.getElementById('hm-open');
    const status=document.getElementById('hm-preview-status');
    const hint=document.getElementById('hm-file-status');
    const clear=document.getElementById('hm-clear');
    const send=document.getElementById('hm-send');
    const reviewer=form.querySelector('select[name="revisor"]');
    const checked=form.querySelector('input[name="verificado"]');
    if(![input,frame,empty,actions,open,status,hint,clear,send,reviewer,checked].every(Boolean))return;
    form.dataset.previewInitialized='1';
    const stored=form.dataset.stored||'';
    let url='',valid=!!stored,seq=0;
    function show(src,label){
      frame.hidden=!src;empty.hidden=!!src;actions.hidden=!src;
      status.textContent=label;
      if(src){frame.src=src+'#view=FitH';open.href=src;}
      else{frame.removeAttribute('src');open.removeAttribute('href');}
    }
    function revoke(){if(url){URL.revokeObjectURL(url);url='';}}
    function sync(){send.disabled=!valid||!reviewer.value||!checked.checked;}
    function reset(message,error=false){
      ++seq;revoke();input.value='';valid=!!stored;checked.checked=false;
      clear.hidden=true;hint.textContent=message;hint.classList.toggle('text-danger',error);
      show(stored,stored?'PDF almacenado':'Sin documento seleccionado');sync();
    }
    function readText(blob){
      if(typeof blob.text==='function')return blob.text();
      return new Promise((resolve,reject)=>{
        const reader=new FileReader();reader.onload=()=>resolve(String(reader.result));reader.onerror=reject;reader.readAsText(blob);
      });
    }
    async function selected(){
      const ticket=++seq;valid=false;checked.checked=false;sync();revoke();
      const file=input.files&&input.files[0];
      if(!file){reset(stored?'PDF almacenado disponible.':'Seleccione el PDF original.');return;}
      hint.classList.remove('text-danger');hint.textContent='Validando PDF…';
      if(file.size<100||file.size>8*1024*1024){reset('El PDF debe tener entre 100 bytes y 8 MB.',true);return;}
      try{
        const head=await readText(file.slice(0,5));
        const tail=await readText(file.slice(Math.max(0,file.size-2048)));
        if(ticket!==seq)return;
        if(head!=='%PDF-'||!tail.includes('%%EOF')){reset('El archivo no tiene estructura PDF válida.',true);return;}
        url=URL.createObjectURL(new Blob([file],{type:'application/pdf'}));
        show(url,'PDF seleccionado · Sin guardar');
        valid=true;clear.hidden=false;
        hint.textContent=file.name+' · '+(file.size/1048576).toFixed(2)+' MB. Si el visor no aparece, use Cargar y guardar PDF para revisar.';
        sync();
      }catch(error){
        if(ticket!==seq)return;
        valid=false;clear.hidden=false;hint.textContent='Vista local no disponible. Use Cargar y guardar PDF para revisar.';hint.classList.add('text-danger');sync();
      }
    }
    input.addEventListener('change',selected);
    clear.addEventListener('click',()=>reset(stored?'PDF almacenado disponible.':'Seleccione otro PDF.'));
    reviewer.addEventListener('change',sync);
    checked.addEventListener('change',sync);
    form.addEventListener('submit',e=>{
      if(e.submitter&&e.submitter.value==='enviar'&&(!valid||!reviewer.value||!checked.checked)){e.preventDefault();sync();}
    });
    window.addEventListener('pagehide',revoke);
    if(input.files&&input.files.length)selected();else sync();
  }
  if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
