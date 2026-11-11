'use strict';
const {chromium}=require('@playwright/test');
const path=require('node:path');
(async()=>{const browser=await chromium.launch({headless:true}); try {const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));await page.route('**/*',route=>route.abort());
await page.setContent('<div id="editor"></div><div id="dialog" class="modal"><div class="modal-dialog"><div class="modal-content"></div></div></div><input id="toggle" type="checkbox"><ul id="sortable"><li>one</li><li>two</li></ul>');
for(const file of ['assets/third-party/admin/jquery.min.js','assets/third-party/admin/moment.min.js','assets/js/admin/bootstrap.js','assets/third-party/admin/sweetalert.min.js','assets/third-party/admin/bootstrap-toggle.min.js','assets/third-party/admin/summernote.min.js','assets/third-party/admin/jquery-ui.min.js']) await page.addScriptTag({path:path.resolve(file)});
const status=await page.evaluate(()=>{ $('#editor').summernote({height:100}); $('#editor').summernote('code','<p>offline editor</p>'); $('#sortable').sortable(); $('#toggle').bootstrapToggle(); $('#dialog').modal({show:true}); return {version:$.fn.jquery, moment:moment('2026-01-01').isValid(), sweetalert:typeof swal==='function', summernote:$('#editor').summernote('code').includes('offline editor'), sortable:!!$('#sortable').sortable('instance'), toggle:!!$('#toggle').data('bs.toggle'), modal:$('#dialog').hasClass('in')}; });
for(const [key,value] of Object.entries(status)) if(!value) throw Error(`Admin dependency unavailable: ${key}`); if(errors.length)throw Error(errors.join('\n')); console.log('Admin libraries initialize with network blocked:',status.version);
}finally{await browser.close()}})().catch(e=>{console.error(e);process.exit(1)});
