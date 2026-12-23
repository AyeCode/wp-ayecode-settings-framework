(function(){"use strict";function Fe(e){e.config?.sections&&(e.sections=e.config.sections.map(t=>({...t})))}function ke(e){e.allFields=[];const t=(s,i,o=null)=>{Array.isArray(s)&&s.forEach(n=>{n&&(n.type==="group"&&n.fields?t(n.fields,i,o):n.id&&n.searchable!==!1&&e.allFields.push({type:"field",field:n,sectionId:i.id,sectionName:i.name,subsectionId:o?o.id:null,subsectionName:o?o.name:null,icon:i.icon}))})};e.sections.forEach(s=>{e.allFields.push({type:"section",id:s.id,name:s.name,icon:s.icon,searchable:s.searchable||[]}),t(s.fields,s),s.subsections?.forEach(i=>{e.allFields.push({type:"subsection",id:i.id,name:i.name,icon:s.icon,sectionId:s.id,sectionName:s.name,searchable:i.searchable||[]}),t(i.fields,s,i)})})}function I(e,t){if(!t.show_if)return!0;try{return G(e,t.show_if)}catch(s){return console.error(`Error evaluating show_if for "${t.id}":`,s),!0}}function G(e,t){const s=t.replace(/\[%(\w+)%\]/g,(i,o)=>{const n=e[o];return typeof n=="string"?`'${n.replace(/'/g,"\\'")}'`:typeof n=="boolean"||typeof n=="number"?n:"null"});return j(s)}function j(e){for(e=e.trim();e.includes("(");){const t=/\(([^()]+)\)/,s=e.match(t);if(!s)throw new Error("Mismatched parentheses");const i=s[1],o=j(i);e=e.replace(s[0],o?"true":"false")}if(e.includes("||")){const t=e.split("||");for(const s of t)if(j(s.trim()))return!0;return!1}if(e.includes("&&")){const t=e.split("&&");for(const s of t)if(!j(s.trim()))return!1;return!0}return Q(e)}function Q(e){if(!["==","!=",">","<",">=","<="].some(l=>e.includes(l))){let l;try{l=JSON.parse(e.toLowerCase())}catch{l=e.trim()!==""}return!!l}const t=e.match(/^(.*?)\s*(==|!=|>|<|>=|<=)\s*(.*)$/);if(!t)throw new Error(`Invalid comparison: "${e}"`);let[,s,i,o]=t;const n=l=>(l=l.trim(),l.startsWith("'")&&l.endsWith("'")||l.startsWith('"')&&l.endsWith('"')?l.slice(1,-1):!isNaN(l)&&l!==""?parseFloat(l):l==="true"?!0:l==="false"?!1:l==="null"?null:l),a=n(s),r=n(o);switch(i){case"==":return a==r;case"!=":return a!=r;case">":return a>r;case"<":return a<r;case">=":return a>=r;case"<=":return a<=r;default:throw new Error("op")}}function T(e){if(Array.isArray(e)){if(e.length===0)return;const t=e.map(T).filter(s=>s!==void 0);return t.length>0?t:void 0}if(typeof e=="object"&&e!==null){const t=Object.entries(e).reduce((s,[i,o])=>{const n=T(o);return n!==void 0&&(s[i]=n),s},{});return Object.keys(t).length===0?void 0:t}return e}function K(e){const t=e.activePageConfig;if(!t||["form_builder","custom_page","action_page","import_page","tool_page","extension_list_page"].includes(t.type))return!1;const i=t.fields,o=Array.isArray(i)?i:typeof i=="object"&&i!==null?Object.values(i):[];if(o.length===0)return!1;const n=a=>{const r=["title","group","alert","action_button"];return a.some(l=>{if(l.type==="group"&&l.fields){const c=Array.isArray(l.fields)?l.fields:Object.values(l.fields);return n(c)}return!r.includes(l.type)})};return n(o)}function xe(e){const t=e.activePageConfig;if(!t)return!1;if(t.type==="form_builder"){const s=t.id,i=e.settings[s]||[],o=e.originalSettings[s]||[],n=JSON.parse(JSON.stringify(i)).map(c=>(delete c.fields,c)),a=JSON.parse(JSON.stringify(o)).map(c=>(delete c.fields,c)),r=T(n),l=T(a);return JSON.stringify(r)!==JSON.stringify(l)}if(K(e)){const s=Array.isArray(t.fields)?t.fields:Object.values(t.fields||{}),i=o=>{for(const n of o)if(n.type==="group"&&n.fields){const a=Array.isArray(n.fields)?n.fields:Object.values(n.fields);if(i(a))return!0}else if(n.type==="accordion"&&n.fields){for(const a of Object.values(n.fields))if(a?.fields&&i(Object.values(a.fields)))return!0}else if(n.id){const a=e.settings[n.id],r=e.originalSettings[n.id];if(JSON.stringify(a)!==JSON.stringify(r))return!0}return!1};return i(s)}return!1}function Ae(e){if(!e.activePageConfig||!e.activePageConfig.fields)return!0;document.querySelectorAll(".asf-field-error").forEach(s=>s.classList.remove("asf-field-error"));const t=Array.isArray(e.activePageConfig.fields)?e.activePageConfig.fields:Object.values(e.activePageConfig.fields);for(const s of t)if(I(e.settings,s)&&s.extra_attributes?.required){const i=e.settings[s.id];if(i===""||i===null||i===void 0||Array.isArray(i)&&i.length===0){e.showNotification(`Error: The "${s.label||s.id}" field is required.`,"error");const o=document.getElementById(s.id);if(o){const n=o.closest(".row");n&&(n.classList.add("asf-field-error"),n.scrollIntoView({behavior:"smooth",block:"center"}),setTimeout(()=>n.classList.remove("asf-field-error"),3500))}return!1}}return!0}function Y(e,t){return e.sections.find(s=>s.type==="form_builder"&&s.id===t)}function Z(e,t){const s=e.templates.flatMap(i=>i.options);return t.map(i=>{const o=s.find(n=>n.id===i.template_id);return o&&(i.fields=o.fields,i._template_icon=o.icon),i})}async function Le(e){if(!Ae(e))return!1;e.isLoading=!0;try{const t=Object.fromEntries(Object.entries(e.settings).filter(([o])=>!Y(e,o))),i=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.action,nonce:window.ayecodeSettingsFramework.nonce,settings:JSON.stringify(t)})})).json();if(i.success){const o=i.data.settings;return Object.keys(e.settings).forEach(n=>{n in o||delete e.settings[n]}),Object.keys(o).forEach(n=>{const a=Y(e,n);e.settings[n]=a&&Array.isArray(o[n])?Z(a,o[n]):o[n]}),e.originalSettings=JSON.parse(JSON.stringify(e.settings)),e.originalImagePreviews=JSON.parse(JSON.stringify(e.imagePreviews)),e.showNotification(i.data?.message||e.strings.saved,"success"),!0}else return e.showNotification(i.data?.message||e.strings.error,"error"),!1}catch(t){return console.error("Save error:",t),e.showNotification(e.strings.error,"error"),!1}finally{e.isLoading=!1}}async function je(e){e.isLoading=!0;const t=e.activePageConfig.id,s=e.config.sections.find(a=>a.id===t),i=e.editingField?e.editingField._uid:null,o=JSON.parse(JSON.stringify(e.settings[t]));o.forEach(a=>delete a.fields);const n={[t]:o};try{const r=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.action,nonce:window.ayecodeSettingsFramework.nonce,settings:JSON.stringify(n),is_partial_save:!0})})).json();if(r.success){const l=r.data.settings[t],c=Z(s,l);if(e.settings[t]=c,e.originalSettings[t]=JSON.parse(JSON.stringify(c)),i&&i.toString().startsWith("new_")){const d=c.find(u=>u.template_id===e.editingField.template_id&&!e.originalSettings[t].some(f=>f._uid===u._uid));d&&(e.editingField=d)}return e.leftColumnView="field_list",e.editingField=window.__ASF_NULL_FIELD,e.showNotification(r.data?.message||e.strings.form_saved,"success"),!0}else return e.showNotification(r.data?.message||e.strings.error,"error"),!1}catch(a){return console.error("Save error:",a),e.showNotification(e.strings.error,"error"),!1}finally{e.isLoading=!1}}async function Te(e){e.isLoading=!0;try{const s=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:"reset_"+window.ayecodeSettingsFramework.action.replace("save_",""),nonce:window.ayecodeSettingsFramework.nonce})})).json();if(s.success){const i=s.data.settings;return Object.keys(e.settings).forEach(o=>{o in i||delete e.settings[o]}),Object.keys(i).forEach(o=>{e.settings[o]=i[o]}),e.originalSettings=JSON.parse(JSON.stringify(e.settings)),e.originalImagePreviews=JSON.parse(JSON.stringify(e.imagePreviews)),e.showNotification(s.data.message,"success"),!0}else return e.showNotification(s.data?.message||e.strings.error,"error"),!1}catch(t){return console.error("Reset failed:",t),e.showNotification(e.strings.error,"error"),!1}finally{e.isLoading=!1}}async function Pe(e,t=!0){const s=()=>{e.settings=JSON.parse(JSON.stringify(e.originalSettings)),e.imagePreviews=JSON.parse(JSON.stringify(e.originalImagePreviews))};t?await aui_confirm(e.strings.confirm_discard,"Discard","Cancel",!0,!0)&&s():s()}function X(e,t="settings"){let s="";if(window.asfFieldRenderer){const i="render"+e.type.charAt(0).toUpperCase()+e.type.slice(1)+"Field";typeof window.asfFieldRenderer[i]=="function"?s=window.asfFieldRenderer[i](e):typeof window.asfFieldRenderer.renderField=="function"?s=window.asfFieldRenderer.renderField(e):s=`<div class="alert alert-warning">Field renderer for type "${e.type}" not found.</div>`}else s=`<div class="alert alert-warning">Field renderer for type "${e.type}" not found.</div>`;return s=s.replace(/settings\.([a-zA-Z0-9_-]+)/g,"settings['$1']"),t!=="settings"&&(s=s.replace(/settings\[/g,`${t}[`)),s}async function F(e,t){if(e.loadedContentCache[t])return;const s=e.sections.find(i=>i.id===t);if(s?.ajax_content){e.isContentLoading=!0;try{const o=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.content_pane_ajax_action,nonce:window.ayecodeSettingsFramework.tool_nonce,content_action:s.ajax_content})})).json();e.loadedContentCache[t]=o.success?o.data.html:`<div class="alert alert-danger">Error: ${o.data?.message||"Could not load content."}</div>`}catch{e.loadedContentCache[t]='<div class="alert alert-danger">Request failed while loading content.</div>'}finally{e.isContentLoading=!1}}}function k(e){const t=te(e);t&&window.dispatchEvent(new CustomEvent("asf-section-changed",{detail:{sectionId:t.id,sectionType:t.type,activePageConfig:t}}))}function P(e){return e.sections.find(t=>t.id===e.currentSection)}function ee(e){const t=P(e);return t?.subsections?t.subsections.find(s=>s.id===e.currentSubsection):null}function te(e){return ee(e)||P(e)||null}function N(e){if(e.sections.length>0){e.currentSection=e.sections[0].id;const t=P(e);t?.subsections?.length>0&&(e.currentSubsection=t.subsections[0].id),t?.type==="custom_page"&&t.ajax_content&&F(e,e.currentSection)}x(e),k(e)}function se(e){const t=window.location.hash.substring(1);if(!t){N(e);return}const s=new URLSearchParams(t),i=s.get("section"),o=s.get("subsection"),n=s.get("field"),a=e.sections.find(r=>r.id===i);a?(e.currentSection=i,a?.type==="custom_page"&&a.ajax_content&&F(e,i),o&&a.subsections?.some(r=>r.id===o)?e.currentSubsection=o:e.currentSubsection=a.subsections?.length?a.subsections[0].id:"",k(e)):N(e),n&&e.highlightField(n)}function x(e,t=null){const s=new URLSearchParams;e.currentSection&&s.set("section",e.currentSection),e.currentSubsection&&s.set("subsection",e.currentSubsection),t&&s.set("field",t);const i=s.toString();history.replaceState(null,"",i?`#${i}`:window.location.pathname+window.location.search)}function Oe(e,t,s=""){e.changeView(()=>{e.currentSection=t;const i=e.sections.find(o=>o.id===t);e.currentSubsection=s||(i?.subsections?.length?i.subsections[0].id:""),e.searchModal?.hide?.(),x(e),k(e),i?.type==="custom_page"&&i.ajax_content&&F(e,t)})}function Ee(e,t){e.changeView(()=>{e.currentSection=t,e.sidebarOpen=!1;const s=e.sections.find(i=>i.id===t);e.currentSubsection=s?.subsections?.length?s.subsections[0].id:"",x(e),k(e),s?.type==="custom_page"&&s.ajax_content&&F(e,t)})}function Ie(e,t){e.currentSubsection!==t&&e.changeView(()=>{e.currentSubsection=t,x(e),k(e)})}function Ne(e){e.searchModalEl=document.getElementById("asf-search-modal"),e.searchModalEl&&(e.searchModal=new bootstrap.Modal(e.searchModalEl),e.searchModalEl.addEventListener("shown.bs.modal",()=>document.getElementById("asf-search-input")?.focus()),e.searchModalEl.addEventListener("hidden.bs.modal",()=>e.searchQuery=""))}function De(e){if(!e.searchQuery.trim())return[];const t=e.searchQuery.toLowerCase().trim(),i=e.allFields.filter(n=>{if(n.type==="field"){const a=n.field;return[a.label,a.description,n.sectionName,n.subsectionName,...a.searchable||[]].join(" ").toLowerCase().includes(t)}else if(n.type==="section"||n.type==="subsection")return[n.name,...n.searchable||[]].join(" ").toLowerCase().includes(t);return!1}).reduce((n,a)=>{if(a.type==="field"){const r=a.subsectionName||a.sectionName,l=a.subsectionName?`${a.sectionName} &raquo; ${a.subsectionName}`:a.sectionName;n[r]||(n[r]={groupTitle:l,sectionIcon:a.sectionIcon,results:[],sectionId:a.sectionId,subsectionId:a.subsectionId}),n[r].results.push(a)}else if(a.type==="section"){const r=a.name;n[r]||(n[r]={groupTitle:a.name,sectionIcon:a.icon,results:[],sectionId:a.id,subsectionId:null}),n[r].results.push(a)}else if(a.type==="subsection"){const r=`${a.sectionName} &raquo; ${a.name}`;n[r]||(n[r]={groupTitle:r,sectionIcon:a.icon,results:[],sectionId:a.sectionId,subsectionId:a.id}),n[r].results.push(a)}return n},{}),o=(e.customSearchLinks||[]).filter(n=>[n.title,n.description,...n.searchable||[]].join(" ").toLowerCase().includes(t));return o.length&&(i.helpful_links={groupTitle:"Helpful Links",sectionIcon:"fas fa-fw fa-external-link-alt",results:o,isCustomGroup:!0}),Object.values(i)}function Me(e,t){e.changeView(()=>{t.type==="field"?(e.currentSection=t.sectionId,e.currentSubsection=t.subsectionId||"",e.searchModal.hide(),e.updateUrlHash(t.field.id),e.$nextTick(()=>e.highlightField(t.field.id))):t.type==="section"?(e.currentSection=t.id,e.currentSubsection="",e.searchModal.hide(),e.updateUrlHash()):t.type==="subsection"&&(e.currentSection=t.sectionId,e.currentSubsection=t.id,e.searchModal.hide(),e.updateUrlHash())})}function Re(e,t){e.searchModal?.hide?.(),t.external?window.open(t.url,"_blank"):window.location.href=t.url}let A=null,D=null;const $=Symbol("unparseable"),Je=["success","message","progress","next_step","total","file","run_id","code","id"];class ie extends Error{constructor(t,s=!0){super(t),this.pin=s}}function Ue(e){return e||window.ayecodeSettingsFramework||window.ayecodeWizardFramework||{}}async function He(e){return A||(e.tools_rest_url?(D||(D=ne(e)),A=await D?"rest":"ajax",A):"ajax")}async function ne(e,t=!1){const s=e.tools_rest_url.replace(/\/$/,"");let i;try{i=await fetch(s,{method:"GET",credentials:"same-origin",headers:{"X-WP-Nonce":e.rest_nonce||""}})}catch(n){return console.warn("Tool REST route unreachable, using admin-ajax for this page:",n.message),!1}const o=await oe(i);return i.status===403&&o!==$&&o?.code==="rest_cookie_invalid_nonce"&&!t&&await re(e)?ne(e,!0):!i.ok||o===$||!Array.isArray(o)?(console.warn(`Tool REST route did not answer as expected (status ${i.status}), using admin-ajax for this page.`),!1):!0}async function oe(e){const t=await e.text();if(!t)return null;try{return JSON.parse(t)}catch{return $}}function ae(e,t,s){const n=[(e.strings||{}).tool_step_failed||"The server did not complete this step. It has not been retried, in case the work was already done."];return t.run_id&&n.push(`(run_id: ${t.run_id}, step: ${t.step})`),console.error(`Tool step failed on the REST route: ${s}`),{success:!1,data:{message:n.join(" "),code:"asf_tool_transport_failed",detail:s,run_id:t.run_id||"",failed_step:t.step,next_step:null,progress:0}}}async function re(e){const t=`${e.ajax_url}${e.ajax_url.indexOf("?")===-1?"?":"&"}action=rest-nonce`,s=await fetch(t,{credentials:"same-origin"});if(!s.ok)return"";const i=(await s.text()).trim();return i&&(e.rest_nonce=i),i}function ze(e,t){if(!t)return{body:JSON.stringify(e),headers:{"Content-Type":"application/json"}};const s=new FormData;return Object.entries(e).forEach(([i,o])=>{s.append(i,o!==null&&typeof o=="object"?JSON.stringify(o):o)}),Object.entries(t).forEach(([i,o])=>{o&&s.append(i,o)}),{body:s,headers:{}}}async function ce(e,t,s=!1){const{tool_action:i,step:o,run_id:n,input_data:a,files:r}=t,l=`${e.tools_rest_url}${encodeURIComponent(i)}/run`,c={step:o,run_id:n,args:a},{body:d,headers:u}=ze(c,r);let f;try{f=await fetch(l,{method:"POST",credentials:"same-origin",headers:{"X-WP-Nonce":e.rest_nonce||"",...u},body:d})}catch(p){return ae(e,t,p.message)}const h=await oe(f);if(f.status===404&&h!==$){const p=h?.code==="asf_tool_not_found";if(p||h?.code==="rest_no_route")throw new ie(p?`No REST tool named "${i}".`:"Tool REST route not found.",!p)}return f.status===403&&h!==$&&h?.code==="rest_cookie_invalid_nonce"&&!s&&await re(e)?ce(e,t,!0):h===$?ae(e,t,`response was not JSON (status ${f.status})`):f.ok?{success:h?.success!==!1,data:h||{}}:{success:!1,data:{...h?.data&&typeof h.data=="object"?h.data:{},message:h?.message||`Server responded with status: ${f.status}`,code:h?.code||"asf_tool_failed"}}}async function Ve(e,{tool_action:t,step:s,run_id:i,input_data:o,files:n}){const a={action:e.tool_ajax_action,nonce:e.tool_nonce,tool_action:t,step:s,input_data:JSON.stringify(o||{})};i&&(a.run_id=i);let r;if(n){const d=new FormData;Object.entries(a).forEach(([u,f])=>d.append(u,f)),Object.entries(n).forEach(([u,f])=>{f&&d.append(u,f)}),r={method:"POST",body:d}}else r={method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams(a)};const l=await fetch(e.ajax_url,{credentials:"same-origin",...r});if(!l.ok)throw new Error(`Server responded with status: ${l.status}`);const c=await l.json();return{success:!!c?.success,data:c?.data||{}}}async function M({tool_action:e,step:t=0,run_id:s="",input_data:i={},files:o=null,fw:n=null}){const a=Ue(n),r={tool_action:e,step:t,run_id:s,input_data:i,files:o};if(await He(a)==="rest")try{return await ce(a,r)}catch(l){if(!(l instanceof ie))throw l;l.pin&&(A="ajax"),console.warn("Falling back to admin-ajax for this tool request:",l.message)}return Ve(a,r)}async function L(e,t={},s=null,i={}){const o=i.fw||null,n={...t};let a=0,r="",l;for(;;){l=await M({tool_action:e,step:a,run_id:r,input_data:n,fw:o});const c=l.data||{};if(c.run_id&&(r=c.run_id),Object.keys(c).forEach(f=>{Je.includes(f)||(n[f]=c[f])}),typeof s=="function"&&s(l),!l.success)return l;const d=Number(c.progress)||0,u=c.next_step;if(u==null||d>=100)return l;a=Number(u),await new Promise(f=>setTimeout(f,20))}}function le(e){return e.frameworkGlobal||window.ayecodeSettingsFramework||{}}function qe(e,t){if(typeof e.getActionField=="function")return e.getActionField(t);const s=e.allFields?.find(i=>i.type==="field"&&i.field.id===t);return s?s.field:null}function de(e){return e.actionModel||e.settings}function ue(e,t){if(!(!t||t.type!=="action_button"))if(t.toggle_config){const s=t.has_dummy_data||!1;e.actionStates[t.id]={has_dummy_data:s,isLoading:!1,message:"",progress:0,success:null};const i=de(e);i&&(i[t.id]=s)}else e.actionStates[t.id]={isLoading:!1,message:"",progress:0,success:null}}function Be(e){const t=s=>{(s.type==="action_page"||s.type==="import_page"||s.type==="tool_page")&&We(e,s)};e.sections.forEach(s=>{t(s),s.subsections?.forEach(t)}),e.allFields.forEach(s=>{s.type==="field"&&ue(e,s.field)})}function We(e,t){const s=o=>{Array.isArray(o)&&o.forEach(n=>{n&&(n.id&&e.settings[n.id]===void 0&&n.default!==void 0?e.settings[n.id]=n.default:n.id&&e.settings[n.id]===void 0&&(e.settings[n.id]=""),n.type==="group"&&n.fields&&s(n.fields))})};s(t.fields);let i={isLoading:!1,message:"",progress:0,success:null,exportedFiles:[]};t.type==="import_page"&&(i={...i,uploadedFilename:"",uploadProgress:0,processingProgress:0,status:"idle",summary:{}}),e.actionStates[t.id]=i}function fe(e){return Object.values(e.actionStates).some(t=>t.isLoading)}async function Ge(e){const t=e.activePageConfig;if(!t||!t.ajax_action){console.error("Action page configuration not found.");return}const s=e.actionStates[t.id];s.isLoading=!0,s.message="Starting...",s.progress=0,s.processingProgress=0,s.success=null,s.exportedFiles=[],t.type==="import_page"&&(s.status="processing");const i={};if(t.fields?.forEach(a=>{a.id&&(i[a.id]=e.settings[a.id])}),t.type==="import_page"){const a=e.actionStates[t.id];a?.uploadedFilename&&(i.import_filename=a.uploadedFilename)}const o=le(e),n=a=>{const r=a.data||{};s.success=a.success,r.message&&(s.message=r.message);const l=r.progress||0;r.summary&&(s.summary=r.summary),t.type==="import_page"?s.processingProgress=l:s.progress=l,a.success&&r.file&&s.exportedFiles.push(r.file)};try{await L(t.ajax_action,i,n,{fw:o})}catch(a){s.success=!1,s.message="An error occurred. Please check the console and try again.",console.error("Page action failed:",a)}finally{s.isLoading=!1,t.type==="import_page"&&(s.status="complete")}}async function he(e,t){const s=qe(e,t);if(!s){console.error("Action button configuration not found for:",t);return}const i=e.actionStates[t];if(!i){console.error("Action button state not initialized for:",t);return}let o;if(s.toggle_config?o=i.has_dummy_data?s.toggle_config.remove.ajax_action:s.toggle_config.insert.ajax_action:o=s.ajax_action,!o){console.error("No ajax_action defined for:",t);return}if(o==="reset_settings"&&typeof e.resetSettings=="function"){i.isLoading=!0,i.message="",i.progress=0,i.success=null;const d=await e.resetSettings();i.isLoading=!1,i.success=d,i.message=d?"Settings reset successfully!":"Reset failed",d&&setTimeout(()=>{i.message="",i.success=null},8e3);return}i.isLoading=!0,i.message=e.strings.starting,i.progress=0,i.success=null;const n={},a=document.getElementById(t);let r=a?.closest?.("[data-asf-step]")||a?.closest?.(".card-body")||e.$refs?.["action_container_"+t]||null;r&&r.querySelectorAll("input, select, textarea").forEach(u=>{const f=u.getAttribute("data-id")||u.id;f&&(n[f]=u.type==="checkbox"?u.checked:u.value)});const l=le(e),c=d=>{const u=d.data||{};i.success=d.success,u.message&&(i.message=u.message),u.progress&&(i.progress=u.progress)};try{const d=await L(o,n,c,{fw:l});if(d.success&&s.toggle_config){i.has_dummy_data=!i.has_dummy_data;const u=de(e);u&&(u[t]=i.has_dummy_data)}d.success&&setTimeout(()=>{i.message="",i.success=null},8e3)}catch(d){i.success=!1,i.message=e.strings.something_went_wrong,console.error("Action failed:",d)}finally{i.isLoading=!1}}function Qe(e,t,s,i){const o=e.actionStates[s],n=t.dataTransfer?t.dataTransfer.files[0]:t.target.files[0];if(!n)return;const r=e.findPageConfigById(s,e.sections)?.accept_file_type;if(r){const d=n.name.split(".").pop().toLowerCase(),f={csv:"text/csv",json:"application/json"}[r];if(d!==r||f&&n.type!==f){o.status="error",o.success=!1,o.message=`Invalid file type. Please upload a .${r} file.`,t.target&&(t.target.value=null);return}}t.target&&(t.target.value=null),o.status="uploading",o.isLoading=!0,o.message="",o.success=null,o.uploadProgress=0;const l=new FormData;l.append("action",window.ayecodeSettingsFramework.file_upload_ajax_action),l.append("nonce",window.ayecodeSettingsFramework.tool_nonce),l.append("import_file",n);const c=new XMLHttpRequest;c.open("POST",window.ayecodeSettingsFramework.ajax_url,!0),c.upload.onprogress=d=>{d.lengthComputable&&(o.uploadProgress=Math.round(d.loaded*100/d.total))},c.onload=()=>{if(o.isLoading=!1,c.status>=200&&c.status<300){const d=JSON.parse(c.responseText);d.success?(o.status="selected",o.uploadedFilename=d.data.filename,o.message=d.data.message,e.settings[i]=d.data.filename):(o.status="error",o.success=!1,o.message=d.data.message||e.strings.file_upload_failed)}else o.status="error",o.success=!1,o.message=`Upload error: ${c.statusText}`},c.onerror=()=>{o.isLoading=!1,o.status="error",o.success=!1,o.message="A network error occurred during upload."},c.send(l)}async function Ke(e,t,s){const i=e.actionStates[t];if(!i?.uploadedFilename)return;const o=i.uploadedFilename;i.status="idle",i.uploadedFilename="",i.message="",i.success=null,e.settings[s]="";try{await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.file_delete_ajax_action,nonce:window.ayecodeSettingsFramework.tool_nonce,filename:o})})}catch(n){console.error("Error deleting temp file:",n)}}function y(e,t,s="info"){if(typeof window.aui_toast=="function")window.aui_toast("asf-settings-framework-"+s,s,t);else if(typeof window.aui_modal=="function"){const i=s==="error"?"Error":s==="success"?"Success":"Notice";window.aui_modal(i,t,"",!0,"text-center","","")}else alert(t)}function Ye(){const e=document.querySelector(".asf-save-bar");!e||typeof window.ResizeObserver!="function"||new ResizeObserver(()=>{document.documentElement.style.setProperty("--asf-save-bar-height",e.offsetHeight+"px")}).observe(e)}const ge="asf_theme";function R(e){e.theme=localStorage.getItem(ge)==="dark"?"dark":"light",e.$watch?.("theme",t=>localStorage.setItem(ge,t))}function Ze(e){e.theme=e.theme==="light"?"dark":"light"}function J(e){setTimeout(()=>{typeof window.aui_init=="function"&&window.aui_init(),it(e)},200)}function Xe(e,t){if(e.isChangingView)return;e.isChangingView=!0;const s=e.$refs.settingsPane,i=150;s&&(s.classList.remove("fade-in"),s.classList.add("fade-out")),setTimeout(()=>{t(),e.$nextTick(()=>{s&&(s.offsetWidth,s.classList.remove("fade-out"),s.classList.add("fade-in")),J(e),setTimeout(()=>{e.isChangingView=!1},i)})},i)}function et(e){window.addEventListener("beforeunload",t=>{(e.hasUnsavedChanges||e.isActionRunning)&&(t.preventDefault(),t.returnValue="A task is running or you have unsaved changes. Are you sure you want to leave?")}),document.addEventListener("keydown",t=>{(t.ctrlKey||t.metaKey)&&t.key==="k"&&(t.preventDefault(),e.searchModal?.show?.())},!0),window.addEventListener("hashchange",()=>e.handleUrlHash())}window.activeChoicesInstances=window.activeChoicesInstances||{},window.activeChoicesWatchers=window.activeChoicesWatchers||{};function tt(e,t){setTimeout(()=>{const s=e.$refs[t];if(!s||!s.classList.contains("aui-select2")&&!window.activeChoicesInstances[t])return;window.activeChoicesWatchers[t]&&window.activeChoicesWatchers[t](),window.activeChoicesInstances[t]&&window.activeChoicesInstances[t].destroy();const i=e.editingField&&e.editingField._uid?"editingField":"settings",o=e[i],n=window.aui_get_choices_config?.(s),a=new window.Choices(s,n);s.classList.remove("aui-select2"),window.activeChoicesInstances[t]=a,a.setChoiceByValue(String(o[t])),s.addEventListener("change",()=>{o[t]=a.getValue(!0)});const r=e.$watch(`${i}['${t}']`,l=>{if(!a.initialised)return;const c=a.getValue(!0);l!==c&&a.setChoiceByValue(String(l))});window.activeChoicesWatchers[t]=r},0)}function st(e,t){setTimeout(()=>{const s=e.$refs[t];if(!s)return;window.activeChoicesWatchers[t]&&window.activeChoicesWatchers[t](),window.activeChoicesInstances[t]&&window.activeChoicesInstances[t].destroy();const i=e.editingField&&e.editingField._uid?"editingField":"settings",o=e[i];Array.isArray(o[t])||(o[t]=[]);const n=window.aui_get_choices_config?.(s),a=new window.Choices(s,n);s.classList.remove("aui-select2"),window.activeChoicesInstances[t]=a,a.setChoiceByValue(o[t]),s.addEventListener("change",()=>{const l=a.getValue(!0),c=o[t];JSON.stringify(c)!==JSON.stringify(l)&&(c.length=0,l.forEach(d=>c.push(d)))});const r=e.$watch(`${i}['${t}']`,l=>{if(!a.initialised)return;const c=a.getValue(!0);JSON.stringify(l)!==JSON.stringify(c)&&a.setChoiceByValue(l)});window.activeChoicesWatchers[t]=r},0)}function it(e){document.querySelectorAll('input[data-aui-init="iconpicker"]').forEach(s=>{const i=()=>{const a=s.id;if(!a)return;const r=s.value;e.editingField&&e.editingField._uid?e.editingField[a]!==r&&(e.editingField[a]=r):e.settings[a]!==r&&(e.settings[a]=r)},o=()=>{s.dispatchEvent(new Event("change",{bubbles:!0})),i()};s.addEventListener("input",i),s.addEventListener("change",i),s.addEventListener("iconpickerSelected",o),s.addEventListener("iconpickerChange",o),s.addEventListener("change.bs.iconpicker",o),s.addEventListener("iconpicker-selected",o);const n=s.closest(".input-group")?.querySelector(".input-group-addon, .input-group-text");n&&n.addEventListener("click",()=>{setTimeout(o,0)})})}function nt(e,t){if(typeof window.wp>"u"||typeof window.wp.media>"u"){alert("WordPress media library not available.");return}const s=window.wp.media({title:"Select or Upload an Image",button:{text:"Use this image"},multiple:!1});s.on("select",()=>{const i=s.state().get("selection").first().toJSON();e.settings[t]=i.id;const o=i.sizes?.thumbnail?.url||i.sizes?.medium?.url||i.url;e.imagePreviews[t]=o}),s.open()}function ot(e,t){const s=e.originalSettings?.[t];e.settings[t]=s&&null,delete e.imagePreviews[t]}function at(e,t,s,i){if(typeof window.GeoDirectoryMapManager>"u"||typeof window.geodirMapData>"u"){console.error(`Cannot initialize GD Map for '${t}': GeoDirectory map scripts are not loaded on this page.`);const o=e.$refs[t+"_map_canvas"];o&&(o.innerHTML='<div class="alert alert-danger m-3">Error: GeoDirectory map scripts are not available.</div>');return}e.$nextTick(()=>{const o=e.$refs[t+"_map_canvas"];if(!o){console.error(`Map container not found for field '${t}'.`);return}const n=JSON.parse(JSON.stringify(window.geodirMapData));n.lat=e.settings[s]||n.default_lat,n.lng=e.settings[i]||n.default_lng,n.lat_lng_blank=!e.settings[s]&&!e.settings[i],n.prefix=`${t}_`;const a={onMarkerUpdate:r=>{e.settings[s]=parseFloat(r.lat).toFixed(6),e.settings[i]=parseFloat(r.lng).toFixed(6)}};window.GeoDirectoryMapManager.initMap(o.id,n,a)})}function rt(e,t){e.$nextTick(()=>{const s=document.getElementById(t);if(!s)return;const i=s.closest(".row, .py-4, .border-bottom");i&&(i.scrollIntoView({behavior:"smooth",block:"center"}),i.classList.add("highlight-setting"),setTimeout(()=>i.classList.remove("highlight-setting"),3500))})}function pe(e,t){for(const s of t){if(s.id===e)return s;if(s.subsections){const i=pe(e,s.subsections);if(i)return i}}return null}window.__ASF_NULL_FIELD=new Proxy({},{get:(e,t)=>t==="hasOwnProperty"?s=>Object.prototype.hasOwnProperty.call(e,s):"",has:()=>!0});function U(e){return e.reduce((t,s)=>(s.id&&(t[s.id]=s.default!==void 0?s.default:null),s.type==="group"&&s.fields&&Object.assign(t,U(s.fields)),s.type==="accordion"&&s.fields&&s.fields.forEach(i=>{i.fields&&Object.assign(t,U(i.fields))}),t),{})}function ct(){return{config:window.ayecodeSettingsFramework?.config||{},originalSettings:{},settings:{},strings:window.ayecodeSettingsFramework?.strings||{},imagePreviews:{},originalImagePreviews:{},currentSection:"",currentSubsection:"",searchQuery:"",isLoading:!1,sidebarOpen:!1,theme:"light",isChangingView:!1,searchModalEl:null,searchModal:null,allFields:[],customSearchLinks:[],sections:[],actionStates:{},isContentLoading:!1,loadedContentCache:{},accordionStates:{},leftColumnView:"field_list",editingField:null,sortIteration:0,activeSyncListeners:[],initialTargetValues:{},isValidating:!1,lastEditFieldCall:0,init(){R(this),this.editingField=window.__ASF_NULL_FIELD,this.customSearchLinks=window.ayecodeSettingsFramework?.custom_search_links||[],Fe(this),this.settings=window.ayecodeSettingsFramework?.settings||{},this.imagePreviews=window.ayecodeSettingsFramework?.image_previews||{},ke(this),this.sections.forEach(e=>{if(e.type==="form_builder"){Array.isArray(this.settings[e.id])||(this.settings[e.id]=[]);const t=e.templates.flatMap(s=>s.options);this.settings[e.id].forEach(s=>{const i=t.find(o=>o.id===s.template_id);i&&(s.fields=i.fields,s._template_icon=i.icon,i.fields.forEach(o=>{s[o.id]===void 0&&o.default!==void 0&&(s[o.id]=o.default),o.type==="toggle"&&s[o.id]===!0&&(s[o.id]=1)}))})}}),this.originalSettings=JSON.parse(JSON.stringify(this.settings)),this.originalImagePreviews=JSON.parse(JSON.stringify(this.imagePreviews)),Be(this),se(this),Ne(this),et(this),J(this),Ye(),this.$watch("leftColumnView",(e,t)=>{e==="field_list"&&t==="field_settings"&&this.clearSyncListeners()})},get activePageConfig(){return te(this)},get hasUnsavedChanges(){return xe(this)},get currentSectionData(){return P(this)},get currentSubsectionData(){return ee(this)},get isSettingsPage(){return K(this)},get isActionRunning(){return fe(this)},get groupedSearchResults(){return De(this)},get duplicateKeys(){const e=this.activePageConfig?.unique_key_property;if(!e)return[];const s=(this.settings[this.activePageConfig.id]||[]).reduce((i,o)=>{const n=o[e];return n&&(i[n]=(i[n]||0)+1),i},{});return Object.keys(s).filter(i=>s[i]>1)},get parentFields(){return(this.settings[this.activePageConfig?.id]||[]).filter(t=>!t._parent_id||t._parent_id==0)},childFields(e){return(this.settings[this.activePageConfig?.id]||[]).filter(s=>s._parent_id==e)},get otherFields(){return!this.activePageConfig||this.activePageConfig.type!=="form_builder"||!this.editingField?._uid?[]:(this.settings[this.activePageConfig.id]||[]).filter(t=>t._uid!==this.editingField._uid).map(t=>({label:t.label,value:t.key||t.htmlvar_name||t._uid,_uid:t._uid}))},confirmWithThreeButtons(){return new Promise(e=>{window.asfConfirmResolve=s=>{const i=document.querySelector(".aui-modal.show");if(i){const o=bootstrap.Modal.getInstance(i);o&&o.hide()}e(s)},aui_modal("",`
                    <h3 class='h4 py-3 text-center text-dark'>You have unsaved changes.</h3>
                    <p class='text-center text-muted'>What would you like to do?</p>
                    <div class='d-flex justify-content-center mt-4'>
                        <button class='btn btn-outline-secondary w-100 me-2' onclick='window.asfConfirmResolve("cancel")'>Cancel</button>
                        <button class='btn btn-danger w-100 me-2' onclick='window.asfConfirmResolve("discard")'>Discard</button>
                        <button class='btn btn-primary w-100' onclick='window.asfConfirmResolve("save")'>Save & Continue</button>
                    </div>
                `,"",!1,"","")})},async navigateTo(e){if(this.hasUnsavedChanges){const t=await this.confirmWithThreeButtons();t==="save"?(this.activePageConfig.type==="form_builder"?await this.saveForm():await this.saveSettings())?e():this.showNotification(this.strings.save_failed_navigation_cancelled,"error"):t==="discard"&&(this.discardChanges(!1),e())}else e()},toggleTheme(){Ze(this)},reinitializePlugins(){J(this)},changeView(e){Xe(this,e)},goToSearchResult(e){this.navigateTo(()=>Me(this,e))},goToSection(e,t=""){this.navigateTo(()=>{this.activePageConfig?.type==="form_builder"&&(this.editingField=window.__ASF_NULL_FIELD,this.leftColumnView="field_list"),Oe(this,e,t)})},goToCustomLink(e){this.navigateTo(()=>Re(this,e))},switchSection(e){this.navigateTo(()=>{this.activePageConfig?.type==="form_builder"&&(this.editingField=window.__ASF_NULL_FIELD,this.leftColumnView="field_list"),Ee(this,e)})},switchSubsection(e){this.navigateTo(()=>Ie(this,e))},highlightField(e){rt(this,e)},handleUrlHash(){se(this)},updateUrlHash(e=null){x(this,e)},setInitialSection(){N(this)},async saveSettings(){return await Le(this)},async resetSettings(){return await Te(this)},async discardChanges(e=!0){await Pe(this,e)},shouldShowField(e){const t=this.editingField&&this.editingField._uid?this.editingField:this.settings;return I(t,e)},evaluateCondition(e){return G(this,e)},evaluateSimpleComparison(e){return Q(e)},renderField(e,t="settings",s=null){return!e||typeof e!="object"||!e.type?"":(s||this.activePageConfig,X(e,t))},selectImage(e){nt(this,e)},removeImage(e){ot(this,e)},initGdMap(e,t,s){at(this,e,t,s)},initChoice(e){tt(this,e)},initChoices(e){st(this,e)},async executePageAction(){await Ge(this)},async executeAction(e){await he(this,e)},async handleActionClick(e,t,s){t&&!await aui_confirm(s||"Are you sure?","Confirm","Cancel",!0,!0)||await this.executeAction(e)},handleFileUpload(e,t,s){Qe(this,e,t,s)},async removeUploadedFile(e,t){await Ke(this,e,t)},async loadCustomPageContent(e){await F(this,e)},async saveForm(){if(this.leftColumnView==="field_settings"&&!this.validateEditingField())return!1;const e=this.activePageConfig.id;return(this.settings[e]||[]).forEach(s=>{const i=s._parent_id===null||s._parent_id===void 0?0:s._parent_id;s._parent_id=i,"tab_parent"in s&&(s.tab_parent=i),"tab_level"in s&&(s.tab_level=i?1:0)}),await je(this)},countFieldsByTemplateId(e){const t=this.settings[this.activePageConfig.id]||[],s=e.defaults&&e.defaults.field_type_key?e.defaults.field_type_key:e.base_id||e.id;return t.filter(i=>(i.field_type_key||i.template_id)===s).length},handleFieldClick(e){if(e.limit&&this.countFieldsByTemplateId(e)>=e.limit){window.aui_toast?.("asf-limit-reached","error",this.strings.field_single_use_limit);return}this.addField(e)},addField(e){let t=e,s=null;if(e.base_id){if(t=this.activePageConfig.templates.flatMap(a=>a.options).find(a=>a.id===e.base_id),!t){alert(this.strings.base_template_not_found.replace("%s",e.base_id));return}s=e.defaults||{}}const i=JSON.parse(JSON.stringify(U(t.fields)));if(i._uid="new_"+Date.now(),i.is_new=!0,i.template_id=t.id,i.fields=JSON.parse(JSON.stringify(t.fields)),i._template_icon=t.icon,i._parent_id=0,"tab_parent"in i&&(i.tab_parent=0),"tab_level"in i&&(i.tab_level=0),s)for(const n in s)Object.prototype.hasOwnProperty.call(i,n)&&(i[n]=JSON.parse(JSON.stringify(s[n])));const o=this.activePageConfig?.unique_key_property;if(o&&i[o]){const n=this.settings[this.activePageConfig.id]||[];let a=i[o],r=2;for(;n.some(l=>l[o]===a);)a=`${i[o]}${r}`,r++;i[o]=a}this.settings[this.activePageConfig.id].push(i),this._internalEditField(i)},slugify(e){return String(e).normalize("NFKD").replace(/[\u0300-\u036f]/g,"").trim().toLowerCase().replace(/[^a-z0-9 -]/g,"").replace(/\s+/g,"_").replace(/-+/g,"_")},findSchemaById(e,t){for(const s of e){if(s.id===t)return s;if(s.fields){const i=this.findSchemaById(s.fields,t);if(i)return i}}return null},validateEditingField(){if(this.isValidating)return!0;this.isValidating=!0;try{if(!this.editingField||!this.editingField.fields)return!0;const e=document.getElementById("asf-field-settings");e&&e.querySelectorAll(".asf-field-error").forEach(s=>s.classList.remove("asf-field-error"));const t=s=>{for(const i of s)if(this.shouldShowField(i)){if(i.extra_attributes?.required){const o=this.editingField[i.id];if(o===""||o===null||o===void 0)return this.showNotification(this.strings.field_required_error.replace("%s",i.label||i.id),"error"),this.$nextTick(()=>{const n=document.getElementById(i.id);if(n){const a=n.closest(".accordion-collapse");a&&!a.classList.contains("show")&&new bootstrap.Collapse(a).show();const r=n.closest(".row");r&&(r.classList.add("asf-field-error"),r.scrollIntoView({behavior:"smooth",block:"center"}),setTimeout(()=>{r.classList.remove("asf-field-error")},3500))}}),!1}if(i.fields&&Array.isArray(i.fields)&&!t(i.fields))return!1}return!0};return t(this.editingField.fields)}finally{this.isValidating=!1}},_internalEditField(e){const t=performance.now();if(!(t-this.lastEditFieldCall<100)&&(this.lastEditFieldCall=t,this.editingField?._uid!==e._uid)){if(this.editingField&&this.editingField._uid&&this.editingField._uid!==e._uid){if(this.clearSyncListeners(),!this.validateEditingField()){this.$nextTick(()=>this.setupWatchersForField(this.editingField));return}}else this.clearSyncListeners();this.editingField=window.__ASF_NULL_FIELD,this.leftColumnView="field_list",this.$nextTick(()=>{const s=this.getTemplateForField(e);s&&(e.fields=s.fields),document.querySelector(".tooltip")?.remove(),this.initialTargetValues={},this.editingField=e,this.leftColumnView="field_settings",this.$nextTick(()=>{this.reinitializePlugins()})})}},editField(e){this.activePageConfig.type==="form_builder"&&this.hasUnsavedChanges?this._internalEditField(e):this.navigateTo(()=>this._internalEditField(e))},handleFocusSync(e){if(!this.editingField||!this.editingField.fields)return;const t=this.editingField,s=this.findSchemaById(t.fields,e);if(!s||!s.syncs_with)return;const i=t[e];if(i&&String(i).trim()!==""||!s.syncs_with.every(a=>{const r=t[a.target];return!r||String(r).trim()===""}))return;const n=this.$watch(`editingField.${e}`,a=>{s.syncs_with.forEach(r=>{const l=r.transform==="slugify"?this.slugify(a):a;this.editingField[r.target]=l})});this.activeSyncListeners.push(n)},clearSyncListeners(){for(;this.activeSyncListeners.length>0;){const e=this.activeSyncListeners.pop();if(typeof e=="function")try{e()}catch(t){console.error("Error clearing watcher:",t)}}},closeEditingField(){this.validateEditingField()&&(this.clearSyncListeners(),this.leftColumnView="field_list",this.$nextTick(()=>{this.editingField=window.__ASF_NULL_FIELD}))},async deleteField(e){if(e._is_default){alert(this.strings.default_field_cannot_delete);return}if(!await aui_confirm("Are you sure you want to delete this field?","Delete Field","Cancel",!0))return;let s=this.settings[this.activePageConfig.id];const i=s.findIndex(o=>o._uid===e._uid);i>-1&&s.splice(i,1),this.settings[this.activePageConfig.id]=s.filter(o=>o._parent_id!==e._uid),this.editingField&&this.editingField._uid===e._uid&&(this.editingField=window.__ASF_NULL_FIELD,this.leftColumnView="field_list")},handleSort(e,t,s=null){const i=this.activePageConfig.id;let o=[...this.settings[i]];const n=o.find(d=>d._uid==e);if(!n)return;if(s){const d=o.find(h=>h._uid==s),u=this.getTemplateForField(d),f=this.getTemplateForField(n);if(u&&u.allowed_children){if(u.allowed_children[0]!=="*"&&(!f||!u.allowed_children.includes(f.id))){alert(`A "${f?.title}" field cannot be placed inside a "${u.title}".`),this.sortIteration++;return}}else if(!this.activePageConfig.nestable){alert(this.strings.nesting_not_enabled),this.sortIteration++;return}}if(s!==null&&o.some(d=>d._parent_id===n._uid)){alert(this.strings.items_with_children_cannot_nest),this.sortIteration++;return}const a=s===null?0:s;n._parent_id=a,"tab_parent"in n&&(n.tab_parent=a),"tab_level"in n&&(n.tab_level=a?1:0);const r=o.indexOf(n);o.splice(r,1);const l=o.filter(d=>(d._parent_id===null?0:d._parent_id)==a);let c;if(t>=l.length){const d=l.length>0?l[l.length-1]:null;if(d){const u=o.indexOf(d),f=o.findLastIndex?o.findLastIndex(h=>h._parent_id===d._uid):-1;c=f!==-1?f+1:u+1}else a?c=o.findIndex(u=>u._uid===a)+1:c=o.length}else{const d=l[t];c=o.indexOf(d)}o.splice(c,0,n),this.settings[i]=o,this.sortIteration++},addCondition(){this.editingField.conditions||(this.editingField.conditions=[]),this.editingField.conditions.push({action:"",field:"",condition:"",value:""})},removeCondition(e){this.editingField.conditions.splice(e,1)},getTemplateForField(e){if(!e||!e.template_id)return null;const t=this.activePageConfig;return t&&t.templates?t.templates.flatMap(i=>i.options).find(i=>i.id===e.template_id):null},findPageConfigById(e,t){return pe(e,t)},showNotification(e,t){y(this,e,t)}}}function lt(e){return{config:e,_lastLoadedSectionId:null,view:"list",items:[],editingItem:{},postCreateItem:{},isLoading:!0,isSaving:!1,isEditing:!1,modalInstance:null,searchQuery:"",sortColumn:"",sortDirection:"asc",currentStatus:"all",currentFilters:{},selectedItems:[],bulkAction:"",page:1,total:0,totalPages:1,get serverSide(){return this.config.table_config.server_side===!0},get hasActions(){return!!(this.config.modal_config||this.config.table_config.row_actions)},get filteredItems(){if(this.serverSide)return this.items;let t=this.items;if(this.searchQuery.trim()!==""){const s=this.searchQuery.toLowerCase().trim();t=this.items.filter(i=>Object.values(i).some(o=>String(o).toLowerCase().includes(s)))}return this.sortColumn&&t.sort((s,i)=>{let o=s[this.sortColumn],n=i[this.sortColumn];return typeof o=="number"&&typeof n=="number"?this.sortDirection==="asc"?o-n:n-o:this.sortDirection==="asc"?String(o).localeCompare(String(n)):String(n).localeCompare(String(o))}),t},init(){this.config.modal_config&&this.$refs.editModal&&(this.modalInstance=new bootstrap.Modal(this.$refs.editModal)),this.config.table_config.statuses&&this.config.table_config.statuses.status_key&&(this.config.table_config.statuses.default_status&&(this.currentStatus=this.config.table_config.statuses.default_status),this.config.table_config.statuses.counts||(this.config.table_config.statuses.counts={})),this.config.table_config.filters&&this.config.table_config.filters.forEach(t=>{this.currentFilters[t.id]=""}),this.load_items(),this.$refs.editModal&&this.$refs.editModal.addEventListener("hidden.bs.modal",()=>{this.editingItem={},this.isEditing=!1}),this.$watch("currentFilters",()=>{this.page=1,this.load_items()},{deep:!0}),this.$watch("searchQuery",()=>{this.serverSide&&(this.page=1,this.load_items())}),window.addEventListener("asf-section-changed",t=>{const s=t.detail.sectionId;if(t.detail.sectionType==="list_table"&&s!==this._lastLoadedSectionId){const o=t.detail.activePageConfig;o.table_config?.statuses&&!o.table_config.statuses.counts&&(o.table_config.statuses.counts={}),this.config=o,this._lastLoadedSectionId=s,this.load_items()}})},filter_by_status(t){this.currentStatus=t,this.page=1,this.load_items()},update_counts(t){t&&this.config.table_config.statuses&&(this.config.table_config.statuses.counts=t)},toggle_select_all(t){t.target.checked?this.selectedItems=this.filteredItems.map(s=>s.id):this.selectedItems=[]},async apply_bulk_action(){if(!this.bulkAction||this.selectedItems.length===0){y(this,"Please select an action and at least one item.","error");return}if(await window.aui_confirm(`You are about to perform the action "${this.config.table_config.bulk_actions[this.bulkAction]}" on ${this.selectedItems.length} items. Are you sure?`,"Confirm","Cancel",!0,!0)){const s=await this.do_ajax(this.config.table_config.ajax_action_bulk,{action:this.bulkAction,item_ids:this.selectedItems});s&&s.success&&(y(this,s.data?.message||"Action applied successfully!","success"),this.selectedItems=[],this.bulkAction="",this.load_items())}},sort_by(t){this.can_sort(t)&&(this.sortColumn===t?this.sortDirection=this.sortDirection==="asc"?"desc":"asc":(this.sortColumn=t,this.sortDirection="asc"),this.serverSide&&(this.page=1,this.load_items()))},can_sort(t){return!this.serverSide||this.config.table_config.columns[t]?.sortable===!0},go_to_page(t){t=Math.min(Math.max(1,parseInt(t,10)||1),this.totalPages),t!==this.page&&(this.page=t,this.selectedItems=[],this.load_items())},async do_ajax(t,s={}){this.isSaving=!0;try{const o=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.tool_ajax_action,nonce:window.ayecodeSettingsFramework.tool_nonce,tool_action:t,section_id:this.config.id,data:JSON.stringify(s),status:this.currentStatus,filters:JSON.stringify(this.currentFilters)})})).json();return o.success||y(this,o.data?.message||"An error occurred.","error"),o}catch{y(this,"A network error occurred during the request.","error")}finally{this.isSaving=!1}},async do_ajax_with_files(t,s={}){this.isSaving=!0;try{const i=new FormData;i.append("action",window.ayecodeSettingsFramework.tool_ajax_action),i.append("nonce",window.ayecodeSettingsFramework.tool_nonce),i.append("tool_action",t),i.append("section_id",this.config.id),i.append("status",this.currentStatus),i.append("filters",JSON.stringify(this.currentFilters));const o={};this.$refs.editModal.querySelectorAll('input[type="file"]').forEach(l=>{const c=l.id||l.name;l.files&&l.files[0]&&i.append(c,l.files[0])});for(const[l,c]of Object.entries(s)){const d=this.config.modal_config.fields.find(u=>u.id===l);(!d||d.type!=="file"&&d.type!=="image")&&(o[l]=c)}i.append("data",JSON.stringify(o));const r=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",body:i})).json();return r.success||y(this,r.data?.message||"An error occurred.","error"),r}catch{y(this,"A network error occurred during the request.","error")}finally{this.isSaving=!1}},async load_items(){this._lastLoadedSectionId&&this._lastLoadedSectionId!==this.config.id&&(this.items=[],this.searchQuery="",this.sortColumn="",this.sortDirection="asc",this.page=1,this.total=0,this.totalPages=1,this.currentStatus=this.config.table_config.statuses?.default_status||"all",this.currentFilters={},this.selectedItems=[],this.config.table_config.filters&&this.config.table_config.filters.forEach(s=>{this.currentFilters[s.id]=""})),this._lastLoadedSectionId=this.config.id,this.isLoading=!0,this.items=[];const t=await this.do_ajax(this.config.table_config.ajax_action_get,this.serverSide?{page:this.page,per_page:this.config.table_config.per_page||20,search:this.searchQuery.trim(),orderby:this.sortColumn,order:this.sortDirection}:{});t&&t.success&&(t.data&&t.data.counts&&this.update_counts(t.data.counts),t.data&&t.data.items!==void 0?this.items=t.data.items||[]:this.items=t.data||[],this.serverSide&&(this.total=parseInt(t.data?.total,10)||this.items.length,this.totalPages=Math.max(1,parseInt(t.data?.total_pages,10)||1))),this.isLoading=!1},open_modal(t=null){if(!this.modalInstance){console.error("[List Table] Cannot open modal: modalInstance is null");return}t?(this.isEditing=!0,this.editingItem=JSON.parse(JSON.stringify(t))):(this.isEditing=!1,this.editingItem={},this.config.modal_config.fields.forEach(s=>{s.default!==void 0?this.editingItem[s.id]=s.default:s.type==="select"&&s.options&&Object.keys(s.options).length>0&&(this.editingItem[s.id]=Object.keys(s.options)[0])})),this.modalInstance.show()},async save_item(){for(const o of this.config.modal_config.fields)if(this.should_show_field(o,this.editingItem)&&o.extra_attributes?.required){const n=this.editingItem[o.id];if(!n||String(n).trim()===""){y(this,`The "${o.label||o.id}" field is required.`,"error");return}}const t=this.isEditing?this.config.modal_config.ajax_action_update:this.config.modal_config.ajax_action_create,s=this.config.modal_config.fields.some(o=>o.type==="file"||o.type==="image");let i;s?i=await this.do_ajax_with_files(t,this.editingItem):i=await this.do_ajax(t,this.editingItem),i&&i.success&&(this.modalInstance.hide(),!this.isEditing&&this.config.post_create_view?(this.postCreateItem=i.data,this.change_view("post_create")):this.load_items())},async delete_item(t){if(await window.aui_confirm("Are you sure you want to delete this item? This cannot be undone.","Delete","Cancel",!0,!0)){const i=await this.do_ajax(this.config.modal_config.ajax_action_delete,{id:t});i&&i.success&&(y(this,i.data?.message||"Item deleted successfully.","success"),this.load_items())}},change_view(t){this.view=t,t==="list"&&this.load_items()},evaluate_row_action_condition(t,s){if(!t)return!0;if(typeof t=="string")try{return new Function("item",`return ${t}`)(s)}catch(i){return console.error("[List Table] Error evaluating row action condition:",i),!0}return typeof t=="function"?t(s):!0},async handle_row_action(t,s){const i=t.action;if(i==="edit"){this.open_modal(s);return}if(i==="delete"){this.delete_item(s.id);return}if(t.link||t.url){let o=t.link||t.url;if(typeof o=="function"&&(o=o(s)),o=o.replace(/\{\{(\w+)\}\}/g,(n,a)=>s[a]||""),t.confirm&&!await window.aui_confirm(t.confirm_message||`Are you sure you want to ${t.label.toLowerCase()}?`,t.label,"Cancel",!0,!0))return;t.target==="_blank"?window.open(o,"_blank"):window.location.href=o;return}if(t.ajax_action){if(t.confirm!==!1?await window.aui_confirm(t.confirm_message||`Are you sure you want to ${t.label.toLowerCase()}?`,t.label,"Cancel",!0,!0):!0){const n=await this.do_ajax(t.ajax_action,{id:s.id,item:s});n&&n.success&&(y(this,n.data?.message||`${t.label} completed successfully.`,"success"),this.load_items())}return}if(t.callback&&typeof t.callback=="function"){t.callback(s,this);return}console.warn("[List Table] Unknown action type:",i,t)},render_field(t,s){return X(t,s)},should_show_field(t,s){return I(s,t)}}}const dt="ayecode/v3/dashboard/dismissals";function me(){return window.AyeCode?.api?Promise.resolve(window.AyeCode.api):new Promise(e=>{const t=()=>e(window.AyeCode?.api||null);document.addEventListener("ayecode-api-ready",t,{once:!0}),window.addEventListener("load",t,{once:!0})})}function ut(e){const t={},s={},i={},o={};return e?.widgets?.forEach(n=>{i[n.id]=!!n.dismissed,n.periods?.length&&(o[n.id]=n.default_period||n.periods[0].value),(n.source||n.ajax_action)&&!n.dismissed&&(t[n.id]={},s[n.id]=!0)}),{config:e,widgetData:t,isLoading:s,dismissed:i,period:o,init(){this.config?.widgets?.forEach(n=>{n.dismissed||(n.source?this.load_widget(n):n.ajax_action&&this.fetch_widget_data(n.id,n.ajax_action,n.params||{}))})},get hasColumns(){return!!this.config?.widgets?.some(n=>n.column)},columnWidgets(n){return(this.config?.widgets||[]).filter(a=>(a.column||"main")===n)},async load_widget(n){this.isLoading[n.id]=!0;try{const a=await me();if(!a){this._set_widget_data(n.id,{error:this._string("widget_load_failed")});return}const r={...n.params||{}};this.period[n.id]&&(r.period=this.period[n.id]);const l=await a.get(n.source,r);this._set_widget_data(n.id,l&&typeof l=="object"?l:{})}catch{this._set_widget_data(n.id,{error:this._string("widget_load_failed")})}finally{this.isLoading[n.id]=!1}},setPeriod(n,a){this.period[n.id]!==a&&(this.period={...this.period,[n.id]:a},this.load_widget(n))},progress(n){const a=this.widgetData[n.id]?.items||[],r=a.filter(c=>c.done).length,l=a.length;return{done:r,total:l,percent:l?Math.round(r/l*100):0,label:this._string("checklist_progress").replace("%1$d",r).replace("%2$d",l)}},isLoaded(n){return!this.isLoading[n.id]},isComplete(n){return this.dismissed[n.id]?!0:!this.isLoaded(n)||this.widgetData[n.id]?.error?!1:(this.widgetData[n.id]?.items||[]).every(r=>r.done)},isVisible(n){if(this.dismissed[n.id])return!1;if(n.type==="checklist")return this.isLoaded(n)&&!this.isComplete(n);if(n.type==="news")return!this.isLoaded(n)||!!this.widgetData[n.id]?.items?.length;if(n.show_after){const a=(this.config?.widgets||[]).find(r=>r.id===n.show_after);if(a)return this.isComplete(a)}return!0},async dismiss(n){this.dismissed={...this.dismissed,[n.id]:!0};try{const a=await me();a&&await a.post(dt,{page:window?.ayecodeSettingsFramework?.page_slug||"",widget:n.id})}catch{}},toneClass(n){return{warning:"bg-warning-subtle text-warning-emphasis",danger:"bg-danger-subtle text-danger-emphasis",success:"bg-success-subtle text-success-emphasis",info:"bg-primary-subtle text-primary-emphasis"}[n]||"bg-secondary-subtle text-secondary-emphasis"},relativeTime(n){const a=Date.parse(n);if(Number.isNaN(a))return"";const r=Math.round((a-Date.now())/1e3),l=[["year",31536e3],["month",2592e3],["day",86400],["hour",3600],["minute",60]],c=new Intl.RelativeTimeFormat(document.documentElement.lang||void 0,{numeric:"auto"});for(const[d,u]of l)if(Math.abs(r)>=u)return c.format(Math.round(r/u),d);return c.format(0,"minute")},shortDate(n){const a=Date.parse(n);return Number.isNaN(a)?"":new Date(a).toLocaleDateString(document.documentElement.lang||void 0,{year:"numeric",month:"short",day:"numeric"})},async fetch_widget_data(n,a,r={}){try{const l=window?.ayecodeSettingsFramework?.ajax_url,c=window?.ayecodeSettingsFramework?.tool_ajax_action,d=window?.ayecodeSettingsFramework?.tool_nonce;if(!l||!c||!d){this._set_widget_data(n,{error:"Missing AJAX configuration."});return}const f=await(await fetch(l,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:c,nonce:d,tool_action:a,params:JSON.stringify(r)})})).json();f?.success?this._set_widget_data(n,f.data||{}):this._set_widget_data(n,{error:f?.data?.message||"Failed to load."})}catch{this._set_widget_data(n,{error:"A network error occurred."})}finally{this.isLoading[n]=!1}},_set_widget_data(n,a){this.widgetData={...this.widgetData,[n]:a}},_string(n){return window?.ayecodeSettingsFramework?.strings?.[n]||""}}}function ft(e){return{config:e,isLoading:!0,extensions:[],searchQuery:"",priceFilter:"all",itemActionInProgress:{},isConnecting:!1,connectModal:null,purchaseModal:null,init(){this.$refs.connectModal&&(this.connectModal=new bootstrap.Modal(this.$refs.connectModal)),this.$refs.purchaseModal&&(this.purchaseModal=new bootstrap.Modal(this.$refs.purchaseModal)),this.fetchExtensions()},update_config(t){t&&t.id!==this.config.id&&(this.config=t,this.fetchExtensions())},async connect_site(){this.isConnecting=!0,this.purchaseModal?.hide(),this.connectModal?.show();try{const t=await this.do_ajax("connect_site");if(t.success){if(t.data.already_connected){y(this,t.data.message,"success"),this.connectModal?.hide(),this.isConnecting=!1;return}const s=await this.do_ajax("get_connect_url");s.success&&s.data.redirect_url?window.location.href=s.data.redirect_url:this.connectModal?.hide()}else this.connectModal?.hide()}catch{this.connectModal?.hide()}finally{this.isConnecting=!1}},async fetchExtensions(){if(this.isLoading=!0,this.extensions=[],this.config.source==="static"){this.extensions=(this.config.static_items||[]).map(t=>({...t,type:t.type||this.config.api_config?.item_type||"plugin"})),this.isLoading=!1;return}try{const s=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams({action:window.ayecodeSettingsFramework.tool_ajax_action,nonce:window.ayecodeSettingsFramework.tool_nonce,tool_action:"get_extension_data",data:JSON.stringify(this.config.api_config||{})})})).json();s.success?this.extensions=(s.data.items||[]).map(i=>({...i,type:i.type||this.config.api_config?.item_type||"plugin"})):console.error(s.data?.message||"Failed to fetch extensions.")}catch(t){console.error("An error occurred while fetching extensions.",t)}finally{this.isLoading=!1}},get filteredItems(){let t=this.extensions;if(this.priceFilter!=="all"&&(t=t.filter(s=>{const i=s.info.price===0||s.info.price==="0.00";return this.priceFilter==="free"?i:!i})),this.searchQuery.trim()!==""){const s=this.searchQuery.toLowerCase().trim();t=t.filter(i=>i.info.title.toLowerCase().includes(s)||i.info.excerpt&&i.info.excerpt.toLowerCase().includes(s))}return t},get_price_text(t){if(t.info.price===0||t.info.price==="0.00")return"Free";let s=`$${parseFloat(t.info.price).toFixed(2)}`;return t.info.is_subscription&&(s+='<span class="text-sm font-normal text-gray-500"> / year</span>'),s},show_more_info(t){if(t.info.source==="wp.org"){const s=`/wp-admin/plugin-install.php?tab=plugin-information&plugin=${t.info.slug}&TB_iframe=true&width=772&height=551`;typeof aui_modal_iframe=="function"?aui_modal_iframe(t.info.title,s,"",!0,"aui-install-modal","modal-xl"):(console.error("aui_modal_iframe function not found."),window.open(s,"_blank"))}else typeof aui_modal_iframe=="function"?aui_modal_iframe(t.info.title,t.info.link,"",!0,"aui-install-modal","modal-xl"):(console.error("aui_modal_iframe function not found."),window.open(t.info.link,"_blank"))},handle_toggle(t,s){const i=s.target.checked;if(t.type==="theme"&&t.status==="active"&&!i){s.target.checked=!0,y(this,"To switch themes, please activate another one.","info");return}this.itemActionInProgress[t.info.slug]||(this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!0},i?t.status==="not_installed"?this.do_ajax("install_and_activate_item",t).then(o=>{o.success?(y(this,o.data?.message||`${t.info.title} installed & activated!`,"success"),t.type==="theme"?this.extensions=this.extensions.map(n=>n.info.slug===t.info.slug?{...n,status:"active"}:n.type==="theme"&&n.status==="active"?{...n,status:"installed"}:n):t.status="active"):(s.target.checked=!1,o.data?.guidance_needed&&this.show_purchase_modal(t)),this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!1}}):t.status==="installed"?this.do_ajax("activate_item",t).then(o=>{o.success?(y(this,o.data?.message||`${t.info.title} activated!`,"success"),t.type==="theme"?this.extensions=this.extensions.map(n=>n.info.slug===t.info.slug?{...n,status:"active"}:n.type==="theme"&&n.status==="active"?{...n,status:"installed"}:n):(t.status="active",y(this,o.data?.message||`${t.info.title} activated!`,"success"))):s.target.checked=!1,this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!1}}):this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!1}:t.type==="plugin"?this.do_ajax("deactivate_item",t).then(o=>{o.success?(t.status="installed",y(this,o.data?.message||`${t.info.title} deactivated.`,"success")):s.target.checked=!0,this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!1}}):this.itemActionInProgress={...this.itemActionInProgress,[t.info.slug]:!1})},show_purchase_modal(t){this.purchaseModal?.show()},async do_ajax(t,s){let i={action:window.ayecodeSettingsFramework.tool_ajax_action,nonce:window.ayecodeSettingsFramework.tool_nonce,tool_action:t,item_data:JSON.stringify(s)};try{const n=await(await fetch(window.ayecodeSettingsFramework.ajax_url,{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:new URLSearchParams(i)})).json();return!n.success&&!n.data?.guidance_needed&&y(this,n.data?.message||"An unexpected error occurred. Please try again.","error"),n}catch{return y(this,"A network error occurred. Please check your connection and try again.","error"),{success:!1,data:{message:"Network error."}}}}}}async function H(e,t){const s=e.config||{},i=new FormData;return i.append("action",s.tool_ajax_action||"asf_tool_action_"+s.page_slug),i.append("tool_action",t),i.append("nonce",s.tool_nonce||""),(await fetch(s.ajax_url||window.ajaxurl,{method:"POST",body:i})).json()}async function z(e,t=null){e.isConnecting=!0;try{const s=await H(e,"connect_site");if(!s.success)e.showNotification(s.data?.message||e.strings.connection_failed||"Connection failed","error");else if(s.data.already_connected)e.isConnected=!0,e.isMemberActive=!0,typeof t=="function"&&t(s.data);else if(s.data.redirect_url)window.location.href=s.data.redirect_url;else{const i=await H(e,"get_connect_url");i.success&&i.data.redirect_url?window.location.href=i.data.redirect_url:e.showNotification(i.data?.message||e.strings.connection_failed||"Connection failed","error")}}catch(s){console.error("Connect site error:",s),e.showNotification(e.strings.connection_failed||"Connection failed. Please try again.","error")}finally{e.isConnecting=!1}}async function ht(e,t=null){e.isRefreshing=!0;try{const s=await H(e,"refresh_membership_status");s.success?(e.isMemberActive=!!s.data.is_member_active,typeof t=="function"&&t(e.isMemberActive,s.data)):e.showNotification(s.data?.message||"Failed to refresh status","error")}catch(s){console.error("Refresh membership status error:",s),e.showNotification("Failed to refresh status. Please try again.","error")}finally{e.isRefreshing=!1}}function gt(e,t="info"){typeof window.aui_toast=="function"?window.aui_toast("asf-setup-notification",t,e):typeof window.aui_alert=="function"?window.aui_alert(e,t==="error"?"danger":t,5):console.warn(e)}const pt=["action_button","link_button","alert"],mt=/^(x-|:|@)/,wt=/'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"|`(?:[^`\\]|\\.)*`|(^|[^\w$.])settings\./g;function _t(e){return e.replace(wt,(t,s)=>s===void 0?t:s+"wizardData.")}function we(e){e.querySelectorAll("*").forEach(t=>{Array.from(t.attributes).forEach(s=>{mt.test(s.name)&&s.value.indexOf("settings.")!==-1&&(s.value=_t(s.value))}),t.content&&we(t.content)})}function yt(e){if(typeof e!="string"||e.indexOf("settings.")===-1)return e;const t=document.createElement("template");return t.innerHTML=e,we(t.content),t.innerHTML}function _e(e){return e?{config:e||{},steps:[],currentStepIndex:0,wizardData:{},isConnected:!1,isMemberActive:!1,isPaidUser:!1,isConnecting:!1,isRefreshing:!1,strings:{},wizardConfig:{},theme:"light",actionStates:{},stepStates:{},init(){R(this),this.steps=this.config.steps||[],this.strings=this.config.strings||{},this.wizardConfig=this.config.wizard_config||{},this.isConnected=this.config.is_connected||!1,this.isMemberActive=this.config.is_member_active||!1,this.isPaidUser=this.isConnected&&this.isMemberActive,this.wizardData.user_membership_status=this.isPaidUser?"paid":"free",this.wizardData.is_connected=this.isConnected,this.wizardData.is_member_active=this.isMemberActive,this.steps.forEach(t=>{t.fields&&Array.isArray(t.fields)&&t.fields.forEach(s=>{s.id&&(s.default!==void 0?this.wizardData[s.id]=s.default:s.type==="checkbox_group"||s.type==="checkbox_card_group"||s.type==="multiselect"?this.wizardData[s.id]=[]:s.type==="toggle"||s.type==="checkbox"?this.wizardData[s.id]=!1:s.type==="number"?this.wizardData[s.id]=0:this.wizardData[s.id]="")})}),this.steps.forEach(t=>{t.fields?.forEach(s=>ue(this,s))}),this.steps.forEach(t=>{t.ajax_action&&(this.stepStates[t.id]={isSaving:!1,message:""})})},get frameworkGlobal(){return window.ayecodeWizardFramework||this.config},get actionModel(){return this.wizardData},getActionField(t){for(const s of this.steps){const i=s.fields?.find(o=>o.id===t);if(i)return i}return null},get currentStep(){return this.steps[this.currentStepIndex]||null},get isActionRunning(){return fe(this)||this.isStepSaving},get isStepSaving(){return Object.values(this.stepStates).some(t=>t.isSaving)},nextStep(){if(this.isActionRunning||this.currentStepIndex>=this.steps.length-1)return;const t=this.currentStep;if(!t||!t.ajax_action){this.advanceStep();return}return this.applyStep(t).then(s=>{s&&this.currentStep===t&&this.advanceStep()})},advanceStep(){this.currentStepIndex<this.steps.length-1&&(this.currentStepIndex++,this.scrollToTop())},getStepInput(t){const s={};return(t.fields||[]).forEach(i=>{!i||!i.id||pt.includes(i.type)||(s[i.id]=this.wizardData[i.id])}),s},async applyStep(t){if(!t||!t.ajax_action)return!0;const s=this.stepStates[t.id];if(!s||s.isSaving)return!1;s.isSaving=!0,s.message="";try{const i=await L(t.ajax_action,this.getStepInput(t),null,{fw:this.frameworkGlobal});return i.success||(s.message=i.data?.message||this.strings.something_went_wrong||"Something went wrong. Please try again."),!!i.success}catch(i){return s.message=this.strings.something_went_wrong||"Something went wrong. Please try again.",console.error("Step action failed:",i),!1}finally{s.isSaving=!1}},prevStep(){if(!this.isActionRunning&&this.currentStepIndex>0){const t=this.currentStep&&this.stepStates[this.currentStep.id];t&&(t.message=""),this.currentStepIndex--,this.scrollToTop()}},goToStep(t){t>=0&&t<this.steps.length&&(this.currentStepIndex=t,this.scrollToTop())},scrollToTop(){const t=document.querySelector(".wizard-content");t&&(t.scrollTop=0)},toggleTheme(){this.theme=this.theme==="light"?"dark":"light"},continueFree(){this.isPaidUser=!1,this.nextStep()},async connectSite(){await z(this,t=>{this.isPaidUser=!0,this.wizardData.is_connected=!0,this.wizardData.is_member_active=!0,this.wizardData.user_membership_status="paid",this.showNotification(t.message||this.strings.already_connected||"Site is already connected!","success"),setTimeout(()=>this.nextStep(),1500)})},async refreshMembershipStatus(){await ht(this,(t,s)=>{this.isPaidUser=this.isConnected&&t,this.wizardData.user_membership_status=this.isPaidUser?"paid":"free",this.wizardData.is_member_active=t,this.showNotification(s.message||this.strings.membership_refreshed||"Status refreshed!","success"),t&&setTimeout(()=>this.nextStep(),1500)})},async completeWizard(){if(this.isActionRunning)return;const t=this.currentStep;if(t&&t.ajax_action&&!await this.applyStep(t))return;const s=this.steps.findIndex(i=>i.template==="complete"||i.id==="complete");s!==-1?this.goToStep(s):this.currentStepIndex=this.steps.length-1},goToDashboard(){const t=this.wizardConfig.dashboard_url||window.location.origin+"/wp-admin/";window.location.href=t},async executeAction(t){await he(this,t)},async handleActionClick(t,s,i){s&&!await aui_confirm(i||this.strings.are_you_sure||"Are you sure?",this.strings.confirm||"Confirm",this.strings.cancel||"Cancel",!0,!0)||await this.executeAction(t)},renderField(t){if(!t||!t.type)return'<div class="alert alert-warning">Invalid field configuration</div>';if(typeof window.asfFieldRenderer<"u"&&typeof window.asfFieldRenderer.renderField=="function")try{return yt(window.asfFieldRenderer.renderField(t,"wizardData"))}catch(s){return console.error("Error rendering field:",t.type,s),`<div class="alert alert-danger">Error rendering field: ${t.type}</div>`}return`<div class="alert alert-info">Renderer not available for field type: ${t.type}</div>`},shouldShowField(t){return t.show_if?typeof window.asfFieldRenderer<"u"&&typeof window.asfFieldRenderer.evaluateConditions=="function"?window.asfFieldRenderer.evaluateConditions(t.show_if,this.wizardData):(Array.isArray(t.show_if)?t.show_if:[t.show_if]).every(o=>{const n=this.wizardData[o.field],a=o.value;switch(o.comparison||"==="){case"===":return n===a;case"!==":return n!==a;case">":return n>a;case"<":return n<a;case">=":return n>=a;case"<=":return n<=a;case"includes":return Array.isArray(n)&&n.includes(a);case"!includes":return Array.isArray(n)&&!n.includes(a);default:return!0}}):!0},showNotification(t,s="info"){typeof window.aui_toast=="function"?window.aui_toast("wizard-notification",s,t):typeof window.aui_alert=="function"?window.aui_alert(t,s==="error"?"danger":s,5):alert(t)}}:(console.error("Setup Wizard: No framework config provided"),{})}const ye=4,bt=["and","the","for","with","our","your","all","best","find","local","list","listing","site","website","directory","guide","place"];function vt(e){return e.length>4&&e.endsWith("ies")?e.slice(0,-3)+"y":e.length>3&&e.endsWith("s")&&!e.endsWith("ss")?e.slice(0,-1):e}function $t(e){return 1+1/(1+e/5)}function St(e){const t=new Map;return be(e.keywords+" "+e.title).forEach(s=>{t.has(s)||t.set(s,$t(t.size))}),t}function be(e){return String(e||"").toLowerCase().split(/[^a-z0-9]+/).filter(t=>t.length>2).map(vt)}function ve(e){const t=e||{},s=t.wizard_config&&t.wizard_config.builder||{};let i=null,o=null,n=[];const a="asf_builder_draft_"+(t.page_slug||""),r=s.designs&&Array.isArray(s.designs.items)?s.designs.items:[],l=new Map(r.map(c=>[c.id,St(c)]));return{cfg:{heading:"",placeholder:"",hint:"",button:"",max_length:500,ideas:[],place:"",privacy_note:"",design:{},designs:{items:[]},tools:{},done_url:"",exit_url:"",can_undo:!1,connect:{},planning:{},...s},strings:t.strings||{},config:t,isConnected:!!(s.connect&&s.connect.connected),isMemberActive:!1,isConnecting:!1,needsConnect:!1,offer:null,view:"ask",description:"",place:"",locating:!1,useDesign:!!(s.design&&s.design.checked),error:"",notice:"",busy:!1,building:"",progress:0,doing:[],detail:"",stage:"planning",picked:null,showAllDesigns:!1,fromDesign:!1,planReported:!1,finished:!1,steps:[],currentStepIndex:0,theme:"light",init(){R(this),this.place=this.timezoneCity()||this.cfg.place||"";try{this.description=window.sessionStorage.getItem(a)||"",window.sessionStorage.removeItem(a)}catch{}},toggleTheme(){this.theme=this.theme==="light"?"dark":"light"},get canConnect(){return!!(this.cfg.connect&&this.cfg.connect.show)&&!this.isConnected},async connectSite(){this.isConnecting||(this.keepDraft(this.description),await z(this,()=>{this.needsConnect=!1,this.error=""}))},keepDraft(c){if(c)try{window.sessionStorage.setItem(a,c)}catch{}},showNotification(c,d="info"){d==="error"?this.error=c:gt(c,d)},get offerItems(){return this.offer&&this.offer.items||[]},get offerConnect(){return!!(this.offer&&this.offer.connect)},get offerMessage(){return this.offer&&this.offer.message||""},noteOffer(c){if(!c||!Array.isArray(c.items)||!c.items.length)return;const d=JSON.stringify(c);n.includes(d)||(n.push(d),this.offer=c,this.error="",this.view="offer",i=new Promise(u=>{o=u}))},offerSettled(){const c=i||Promise.resolve("");return i=null,c},dropOffer(){i=null,o=null,this.offer=null},async chooseOffer(c){if(!(!o||this.isConnecting)){if(c!=="connect"){this.view="building",o("without");return}this.keepDraft(this.building),await z(this,()=>{this.needsConnect=!1,this.error="",this.view="building",o("connect")})}},get inPlace(){return(this.strings.in_place||"in %s").replace("%s",this.place)},get placeholder(){return this.place?this.cfg.placeholder+" "+this.inPlace:this.cfg.placeholder},timezoneCity(){let c="";try{c=Intl.DateTimeFormat().resolvedOptions().timeZone||""}catch{return""}return!c.includes("/")||c.startsWith("Etc/")?"":c.slice(c.lastIndexOf("/")+1).replace(/_/g," ")},get canLocate(){return!!this.cfg.tools.locate&&!!navigator.geolocation&&window.isSecureContext},locateMe(){this.locating||!this.canLocate||(this.locating=!0,navigator.geolocation.getCurrentPosition(async c=>{try{const d=await M({tool_action:this.cfg.tools.locate,input_data:{latitude:Math.round(c.coords.latitude*100)/100,longitude:Math.round(c.coords.longitude*100)/100},fw:t});d.success&&d.data&&d.data.place&&(this.place=String(d.data.place))}catch{}this.locating=!1},()=>{this.locating=!1},{enableHighAccuracy:!1,timeout:1e4,maximumAge:36e5}))},useIdea(c){this.description=this.place?c+" "+this.inPlace:c,this.$nextTick(()=>{const d=this.$refs.description;d&&(d.focus(),d.setSelectionRange(d.value.length,d.value.length))})},get hasDesigns(){return r.length>0},get askedWords(){const c=(this.description||"").replace(/\b(?:in|near|around)\s+[^.;:!?]*$/i,"");return be(c).filter(d=>!bt.includes(d))},get rankedDesigns(){const c=this.askedWords;return r.map((d,u)=>{const f=l.get(d.id)||new Map,h=[...new Set(c)].reduce((p,C)=>p+(f.get(C)||0),0);return{...d,index:u,score:h,matched:h>0}}).sort((d,u)=>u.score-d.score||d.index-u.index)},get visibleDesigns(){const c=this.rankedDesigns;return this.showAllDesigns?c:c.slice(0,ye)},get hasMoreDesigns(){return r.length>ye},get noDesignMatch(){return this.askedWords.length>0&&!this.rankedDesigns.some(c=>c.matched)},get seeAllLabel(){return(this.strings.see_all_designs||"%d").replace("%d",r.length)},pickDesign(c){if(this.busy)return;const d=(this.description||"").match(/\b(?:in|near|around)\s+([^.;:!?]{2,60})$/i);d&&(this.place=d[1].trim()),this.error="",this.picked=c,this.$nextTick(()=>{this.$refs.designBuild&&this.$refs.designBuild.focus()})},closeDesign(){this.picked=null},buildDesign(){const c=this.picked;if(!c||this.busy)return;this.picked=null;const d=this.cfg.designs&&this.cfg.designs.arg||"design";return this.run({[d]:c.id,context:{location:this.place}},this.place?c.title+" "+this.inPlace:c.title,!0)},get planShare(){return this.fromDesign?10:Math.min(90,Math.max(10,Number(this.cfg.planning.share)||65))},step(c){c&&this.doing[this.doing.length-1]!==c&&this.doing.push(c)},restep(c){c&&(this.doing.length?this.doing[this.doing.length-1]=c:this.doing.push(c))},startPlanningClock(){const c=Math.max(5,Number(this.cfg.planning.seconds)||30),d=(this.cfg.planning.lines||[]).filter(Boolean),u=Date.now(),f=setInterval(()=>{if(this.planReported)return;const h=(Date.now()-u)/1e3;this.progress=Math.max(this.progress,Math.round(this.planShare*.97*(1-Math.exp(-h/(c/2))))),d.length&&this.restep(d[Math.min(d.length-1,Math.floor(h/(c/d.length)))])},400);return()=>clearInterval(f)},build(){const c=this.description.trim();if(!this.busy){if(c.length<3){this.error=this.strings.describe_first||"";return}return this.run({prompt:c,context:{location:this.place}},c,!1)}},async run(c,d,u){if(this.busy)return;this.busy=!0,this.fromDesign=u,this.error="",this.needsConnect=!1,this.notice="",this.building=d,this.progress=2,this.doing=[],this.detail="",this.stage="planning",this.planReported=!1,this.finished=!1,this.view="building",this.step((u?this.strings.getting_design:this.strings.planning)||""),this.dropOffer(),n=[];const f=u?()=>{}:this.startPlanningClock(),h=b=>!b.success||!b.data||!b.data.blueprint;let p=await this.requestPlan(c);if(!h(p)&&await this.offerSettled()==="connect"&&(p=await this.requestPlan(c),h(p)||await this.offerSettled()),f(),h(p)){this.dropOffer(),this.busy=!1,this.error=p.data&&p.data.message||this.strings.request_failed||"",this.needsConnect=this.canConnect&&(this.cfg.connect.codes||[]).includes(p.data&&p.data.code),this.view="ask";return}if(this.stage="building",this.restep(p.data.summary?(this.strings.planned||"%s").replace("%s",p.data.summary):this.strings.planning||""),this.cfg.can_undo){this.step(this.strings.replacing||"");const b=await this.undoAll();if(!b.success){this.busy=!1,this.error=b.data&&b.data.message||this.strings.request_failed||"";return}this.cfg.can_undo=!1}this.notice=p.data.notice||"",this.progress=this.planShare;const C=this.cfg.design||{},ns=!u&&C.show&&!this.useDesign?C.paths||[]:[];let v;try{v=await L(this.cfg.tools.apply,{blueprint:p.data.blueprint,options:{exclude:ns}},b=>{const W=b.data||{};this.step(W.message||""),this.detail=W.detail||"",this.progress=Math.max(this.progress,Math.min(99,this.planShare+Math.round((Number(W.progress)||0)*(100-this.planShare)/100)))},{fw:t})}catch{v={success:!1,data:{}}}if(this.busy=!1,!v.success){this.error=v.data&&v.data.message||this.strings.request_failed||"";return}this.finished=!0,this.detail="",this.progress=100,window.location.href=v.data&&v.data.done_url||this.cfg.done_url||this.cfg.exit_url},async requestPlan(c){const d=Date.now()+3e5;let u=c;for(;;){let f;try{f=await M({tool_action:this.cfg.tools.generate,input_data:u,fw:t})}catch{return{success:!1,data:{}}}const h=f.data||{};if(f.success&&this.noteOffer(h.offer),!f.success||!h.pending||!h.request_id||u.timed_out)return f;if((h.plan_progress!==void 0||h.plan_stage)&&(this.planReported=!0,this.progress=Math.max(this.progress,Math.round(this.planShare*Math.min(100,Number(h.plan_progress)||0)/100)),this.restep(h.plan_stage||"")),Date.now()>d){u={...c,timed_out:!0};continue}await new Promise(p=>setTimeout(p,Math.max(2,Number(h.poll_after)||2)*1e3)),u={...c,request_id:h.request_id}}},async undoAll(){try{return await L(this.cfg.tools.undo,{all:!0},null,{fw:t})}catch{return{success:!1,data:{}}}},async startOver(){if(this.busy)return;this.busy=!0,this.error="";const c=await this.undoAll();if(this.busy=!1,!c.success){this.error=c.data&&c.data.message||this.strings.request_failed||"";return}this.cfg.can_undo=!1}}}const V=new Map;let O=typeof window<"u"?window.asfFieldRenderer:void 0;function g(e,t){V.set(e,t)}function Ct(e,t="settings"){if(!e||!e.type)return'<div class="alert alert-warning">Invalid field configuration</div>';const s=V.get(e.type);if(typeof s=="function")try{return s(e,t)}catch(o){return console.error(`Renderer for type "${e.type}" threw:`,o),`<div class="alert alert-danger">Error rendering field type: ${e.type}</div>`}const i=window.__asfFieldRendererLegacy||O;return i&&typeof i.renderField=="function"?i.renderField(e,t):`<div class="alert alert-info">Unsupported field type: ${e.type}</div>`}const $e=e=>"render"+e.charAt(0).toUpperCase()+e.slice(1)+"Field";function m(e,t,s="settings"){const i=V.get(e);if(typeof i=="function")try{return i(t,s)}catch(n){console.error(`Renderer "${e}" error:`,n)}const o=window.__asfFieldRendererLegacy||O;return o&&typeof o[$e(e)]=="function"?o[$e(e)](t,s):o&&typeof o.renderField=="function"?o.renderField(t,s):`<div class="alert alert-info">Unsupported field type: ${e}</div>`}const Ft=(e,t)=>m("text",e,t),kt=(e,t)=>m("email",e,t),xt=(e,t)=>m("url",e,t),At=(e,t)=>m("alert",e,t),Lt=(e,t)=>m("password",e,t),jt=(e,t)=>m("google_api_key",e,t),Tt=(e,t)=>m("number",e,t),Pt=(e,t)=>m("textarea",e,t),Ot=(e,t)=>m("toggle",e,t),Et=(e,t)=>m("select",e,t),It=(e,t)=>m("color",e,t),Nt=(e,t)=>m("range",e,t),Dt=(e,t)=>m("checkbox",e,t),Mt=(e,t)=>m("radio",e,t),Rt=(e,t)=>m("radio_group",e,t),Jt=(e,t)=>m("radio_card_group",e,t),Ut=(e,t)=>m("multiselect",e,t),Ht=(e,t)=>m("checkbox_group",e,t),zt=(e,t)=>m("checkbox_card_group",e,t),Vt=(e,t)=>m("group",e,t),qt=(e,t)=>m("image",e,t),Bt=(e,t)=>m("hidden",e,t),Wt=(e,t)=>m("file",e,t),Gt=(e,t)=>m("slug",e,t),Qt=(e,t)=>m("font-awesome",e,t),Kt=(e,t)=>m("gd_map",e,t),Yt=(e,t)=>m("helper_tags",e,t),Zt=(e,t)=>m("action_button",e,t),Xt=(e,t)=>m("link_button",e,t),es=(e,t)=>m("custom_renderer",e,t);(function(){typeof window>"u"||(O&&(window.__asfFieldRendererLegacy=O),window.asfFieldRenderer={renderField:Ct,renderTextField:Ft,renderEmailField:kt,renderUrlField:xt,renderAlertField:At,renderPasswordField:Lt,renderGoogleApiKeyField:jt,renderNumberField:Tt,renderTextareaField:Pt,renderToggleField:Ot,renderSelectField:Et,renderColorField:It,renderRangeField:Nt,renderCheckboxField:Dt,renderRadioField:Mt,renderRadioGroupField:Rt,renderRadioCardGroupField:Jt,renderMultiselectField:Ut,renderCheckboxGroupField:Ht,renderCheckboxCardGroupField:zt,renderGroupField:Vt,renderImageField:qt,renderHiddenField:Bt,renderFileField:Wt,renderSlugField:Gt,renderIconField:Qt,renderGdMapField:Kt,renderHelperTagsField:Yt,renderActionButtonField:Zt,renderLinkButtonField:Xt,renderCustomField:es,__registerRenderer:g})})();function q(e){return String(e).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;")}function ts(e){return String(e).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;")}function Se(e){return String(e).replace(/"/g,"&quot;")}function S(e){let t=String(e??"");if(t.indexOf("&")!==-1&&typeof document<"u"){const s=document.createElement("textarea");s.innerHTML=t,t=s.value}return q(JSON.stringify(t))}function _(e){if(!e?.extra_attributes||typeof e.extra_attributes!="object")return"";const t=[];for(const[s,i]of Object.entries(e.extra_attributes)){const o=s.replace(/[^a-zA-Z0-9-]/g,"");o&&(i===!0?t.push(o):t.push(`${o}="${q(i)}"`))}return t.join(" ")}g("hidden",e=>{const t=_(e);return`<input type="hidden" id="${e.id}" name="${e.id}" x-model="settings.${e.id}" ${t}>`}),g("alert",e=>`
    <div class="alert alert-${e.alert_type||"info"} mb-0">
      ${e.label?`<h6 class="alert-heading">${e.label}</h6>`:""}
      ${e.description||""}
    </div>
  `);function w(e){return e?.custom_desc?`<div class="form-text mt-2">${e.custom_desc}</div>`:""}g("text",E),g("email",E),g("url",E),g("slug",E);function E(e,t="settings"){const s=e.class||"",i=_(e),o=Se(e.placeholder||"");let n="";if(e.active_placeholder&&e.placeholder){const u=S(e.placeholder);n=`
      @focus="if (!${t}.${e.id}) { ${t}.${e.id} = ${u}; }"
      @blur="if (${t}.${e.id} === ${u}) { ${t}.${e.id} = ''; }"
    `}let a="";e.type==="slug"&&(a=`@input="${t}['${e.id}'] = $event.target.value.toLowerCase().replace(/[^-a-z0-9]/g, '-').replace(/-+/g, '-')"`);const l=`<input type="${e.type==="slug"?"text":e.type||"text"}" class="form-control ${s}" id="${e.id}" name="${e.id}" x-model="${t}['${e.id}']" placeholder="${o}" ${i} ${n} ${a} @focus="handleFocusSync('${e.id}')">`,c=e.input_group_right?`<div class="input-group">${l}${e.input_group_right}</div>`:l,d=w(e);return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${c}
        ${d}
      </div>
    </div>
  `}g("password",e=>{const t=e.class||"",s=_(e),i=w(e),o=`<input type="password" autocomplete="new-password" class="form-control ${t}" id="${e.id}" name="${e.id}" x-model="settings.${e.id}" placeholder="${e.placeholder||""}" ${s}>`,n=e.input_group_right?`<div class="input-group">${o}${e.input_group_right}</div>`:o;return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${n}
        ${i}
      </div>
    </div>
  `}),g("number",e=>{const t=e.min!==void 0?`min="${e.min}"`:"",s=e.max!==void 0?`max="${e.max}"`:"",i=e.step!==void 0?`step="${e.step}"`:"",o=e.class||"",n=_(e),a=w(e),r=`<input type="number" class="form-control ${o}" id="${e.id}" name="${e.id}" x-model.number="settings.${e.id}" ${t} ${s} ${i} placeholder="${e.placeholder||""}" ${n}>`,l=e.input_group_right?`<div class="input-group">${r}${e.input_group_right}</div>`:r;return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${l}
        ${a}
      </div>
    </div>
  `}),g("textarea",e=>{const t=e.rows||5,s=e.class||"",i=_(e),o=Se(e.placeholder||""),n=w(e);let a="";if(e.active_placeholder&&e.placeholder){const r=S(e.placeholder);a=`
      @focus="if (!settings.${e.id}) { settings.${e.id} = ${r}; }"
      @blur="if (settings.${e.id} === ${r}) { settings.${e.id} = ''; }"
    `}return`
    <div class="row">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <textarea class="form-control ${s}" id="${e.id}" name="${e.id}" rows="${t}" x-model="settings.${e.id}" placeholder="${o}" ${i} ${a}></textarea>
        ${n}
      </div>
    </div>
  `}),g("toggle",(e,t="settings")=>{const s=_(e),i=w(e),n=`${`${t}.${e.id}`} = $event.target.checked ? 1 : 0;`;return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="form-check form-switch">
          <input 
            x-model="settings.${e.id}" 
            :checked="settings.${e.id} == '1' || settings.${e.id} === true"
            class="form-check-input" 
            type="checkbox" 
            role="switch" 
            id="${e.id}" 
            name="${e.id}"
            @change="${n}"
            ${s}
          >
        </div>
        ${i}
      </div>
    </div>
  `}),g("select",e=>{let t="";if(e.placeholder&&(t+='<option value=""></option>'),e.options)for(const[r,l]of Object.entries(e.options))if(typeof l=="object"&&l!==null){t+=`<optgroup label="${r}">`;for(const[c,d]of Object.entries(l))t+=`<option value="${c}">${d}</option>`;t+="</optgroup>"}else t+=`<option value="${r}">${l}</option>`;const s=e.placeholder?`data-placeholder="${e.placeholder}"`:"",i=e.class||"",o=_(e),n=w(e),a=e.class&&e.class.includes("aui-select2")?`x-ref="${e.id}" x-init="initChoice('${e.id}')"`:`x-model="settings.${e.id}"`;return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <select 
          class="form-select w-100 mw-100 ${i}" 
          id="${e.id}" 
          name="${e.id}"
          ${a}
          ${s}
          ${o}
        >${t}</select>
        ${n}
      </div>
    </div>
  `}),g("range",e=>{const t=e.min||0,s=e.max||100,i=e.step||1,o=_(e),n=w(e);return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="d-flex align-items-center">
          <input type="range" class="form-range" id="${e.id}" name="${e.id}" min="${t}" max="${s}" step="${i}" x-model.number="settings.${e.id}" ${o}>
          <span class="badge bg-secondary ms-3" x-text="settings.${e.id}"></span>
        </div>
        ${n}
      </div>
    </div>
  `}),g("checkbox",e=>{const t=_(e),s=w(e);return`
    <div class="row">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
      </div>
      <div class="col-md-8">
        <div class="form-check">
          <input 
            class="form-check-input" 
            type="checkbox" id="${e.id}" 
            name="${e.id}"
            x-model="settings.${e.id}" 
            :checked="settings.${e.id} == '1' || settings.${e.id} === true"
            ${t}
          >
          <label class="form-check-label" for="${e.id}">${e.description||""}</label>
        </div>
        ${s}
      </div>
    </div>
  `}),g("radio",e=>{let t="";const s=_(e);if(e.options)for(const[o,n]of Object.entries(e.options))t+=`
        <div class="form-check">
          <input class="form-check-input" type="radio" name="${e.id}" id="${e.id}_${o}" value="${o}" x-model="settings.${e.id}" ${s}>
          <label class="form-check-label" for="${e.id}_${o}">${n}</label>
        </div>
      `;const i=w(e);return`
    <div class="row">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${t}
        ${i}
      </div>
    </div>
  `}),g("radio_group",(e,t="settings")=>{let s="";const i=_(e),o=e.button_style||"outline-primary",n=e.button_size||"";if(e.options)for(const[r,l]of Object.entries(e.options))s+=`
                <input type="radio" class="btn-check" name="${e.id}" id="${e.id}_${r}" value="${r}" x-model="${t}['${e.id}']" ${i} autocomplete="off">
                <label class="btn btn-${o}" :class="{'active': ${t}['${e.id}'] === '${r}'}" for="${e.id}_${r}">${l}</label>
            `;const a=w(e);return`
    <div class="row align-items-center">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="btn-group ${n}" role="group" aria-label="${e.label||e.id}">
          ${s}
        </div>
        ${a}
      </div>
    </div>
  `}),g("radio_card_group",(e,t="settings")=>{const s=_(e);let i="";if(e.options)for(const[n,a]of Object.entries(e.options)){const r=typeof a=="object"&&a!==null,l=r?a.label:a,c=r?a.icon:null,d=r?a.icon_color:null,u=r?a.image:null,f=r?a.html:null,h=r?a.description:null;let p="";if(f)p=`<div class="card-img-top d-flex align-items-center justify-content-center p-3">${f}</div>`;else if(u)p=`<img src="${u}" class="card-img-top" alt="${l}" style="height: 120px; object-fit: cover;">`;else if(c){const C=d?`style="color: ${d};"`:"";p=`<div class="card-img-top d-flex align-items-center justify-content-center pt-3 pb-0 fs-3"><i class="${c}" ${C}></i></div>`}i+=`
                <div class="col">
                    <input
                        type="radio"
                        class="btn-check d-none"
                        id="${e.id}_${n}"
                        name="${e.id}"
                        value="${n}"
                        x-model="${t}['${e.id}']"
                        ${s}
                        autocomplete="off">
                    <label
                        class="card px-0 pb-3 mt-0 h-100 cursor-pointer border-2 asf-radio-card cursor-pointer hover-shadow"
                        for="${e.id}_${n}"
                        style="transition: all 0.2s ease;">
                        ${p}
                        <div class="card-body p-1 text-center">
                            <h6 class="card-title fw-bold mb-1">${l}</h6>
                            ${h?`<p class="card-text text-muted small mb-0">${h}</p>`:""}
                        </div>

                    </label>
                </div>
            `}const o=w(e);return`
    <div class="row mb-4">
      <div class="col-12">
        <label class="form-label fw-bold mb-2">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-3">${e.description}</p>`:""}
      </div>
      <div class="col-12">
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4x g-3">
          ${i}
        </div>
        ${o}
      </div>
    </div>
    <style>
      .asf-radio-card {
        transition: all 0.2s ease;
      }
      .btn-check:checked + .asf-radio-card {
        border-color: var(--bs-primary) !important;
        background-color: var(--bs-primary-bg-subtle);
      }
    </style>
  `}),g("multiselect",e=>{const t=e.placeholder?`data-placeholder="${e.placeholder}"`:"",s=e.class||"",i=_(e),o=w(e);let n="";if(e.options)for(const[a,r]of Object.entries(e.options))if(typeof r=="object"&&r!==null){n+=`<optgroup label="${a}">`;for(const[l,c]of Object.entries(r))n+=`<option value="${l}">${c}</option>`;n+="</optgroup>"}else n+=`<option value="${a}">${r}</option>`;return`
    <div class="row">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <select 
          class="form-select w-100 mw-100 ${s}" 
          id="${e.id}" 
          name="${e.id}"
          multiple 
          x-ref="${e.id}"
          x-init="initChoices('${e.id}')"
          ${t}
          ${i}
        >${n}</select>
        ${o}
      </div>
    </div>
  `}),g("checkbox_group",e=>{let t="";const s=_(e);if(e.options)for(const[o,n]of Object.entries(e.options))t+=`
        <div class="form-check">
          <input class="form-check-input" type="checkbox" value="${o}" id="${e.id}_${o}" name="${e.id}" x-model="settings.${e.id}" ${s}>
          <label class="form-check-label" for="${e.id}_${o}">${n}</label>
        </div>
      `;const i=w(e);return`
    <div class="row">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${t}
        ${i}
      </div>
    </div>
  `}),g("checkbox_card_group",e=>{const t=_(e);let s="";if(e.options)for(const[o,n]of Object.entries(e.options)){const a=typeof n=="object"&&n!==null,r=a?n.label:n,l=a?n.icon:null,c=a?n.icon_color:null,d=a?n.image:null,u=a?n.html:null,f=a?n.description:null;let h="";if(u)h=`<div class="card-img-top d-flex align-items-center justify-content-center p-3">${u}</div>`;else if(d)h=`<img src="${d}" class="card-img-top" alt="${r}" style="height: 120px; object-fit: cover;">`;else if(l){const p=c?`style="color: ${c};"`:"";h=`<div class="card-img-top d-flex align-items-center justify-content-center pt-3 pb-0 fs-3"><i class="${l}" ${p}></i></div>`}s+=`
                <div class="col">
                    <input
                        type="checkbox"
                        class="btn-check d-none"
                        id="${e.id}_${o}"
                        name="${e.id}"
                        value="${o}"
                        x-model="settings.${e.id}"
                        ${t}
                        autocomplete="off">
                    <label
                        class="card px-0 pb-3 mt-0 h-100 cursor-pointer border-2 asf-checkbox-card cursor-pointer hover-shadow "
                        for="${e.id}_${o}"
                        style="transition: all 0.2s ease;">
                        ${h}
                        <div class="card-body p-1 text-center">
                            <h6 class="card-title fw-bold mb-1">${r}</h6>
                            ${f?`<p class="card-text text-muted small mb-0">${f}</p>`:""}
                        </div>
                     
                    </label>
                </div>
            `}const i=w(e);return`
    <div class="row mb-4">
      <div class="col-12">
        <label class="form-label fw-bold mb-2">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-3">${e.description}</p>`:""}
      </div>
      <div class="col-12">
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-lg-4x g-3">
          ${s}
        </div>
        ${i}
      </div>
    </div>
    <style>
      .asf-checkbox-card {
        transition: all 0.2s ease;
      }   
      .btn-check:checked + .asf-checkbox-card {
        border-color: var(--bs-primary) !important;
        background-color: var(--bs-primary-bg-subtle);
      }
    </style>
  `}),g("group",e=>{let t="";return e.fields&&e.fields.forEach(s=>{const i=JSON.stringify(s).replace(/"/g,"&quot;");t+=`
        <div :class="${i}.type === 'hidden' ? '' : 'py-4'" 
             x-show="shouldShowField(${i})" 
             x-transition 
             x-cloak>
          ${window.asfFieldRenderer.renderField(s)}
        </div>
      `}),`
    <div class="card mb-4 w-100 mw-100 p-0">
      <div class="card-header bg-light-subtle">
        <h6 class="fw-bold mb-0">${e.label||""}</h6>
        ${e.description?`<p class="text-muted small mb-0 mt-1">${e.description}</p>`:""}
      </div>
      <div class="card-body">
        ${t}
      </div>
    </div>
  `}),g("accordion",e=>{if(!e.fields||!Array.isArray(e.fields))return'<div class="alert alert-warning">Accordion field requires a "fields" array.</div>';const t=`accordion-${e.id}`;let s=`<div class="accordion" id="${t}" x-data="{ isChoicesOpen: false }">`;return e.fields.forEach(i=>{if(!i.id||!i.fields||!Array.isArray(i.fields))return;const o=i.id,n=`heading-${o}`,a=`collapse-${o}`,r=e.default_open===o;s+=`
        <div class="accordion-item">
            <h2 class="accordion-header" id="${n}">
                <button
                    class="accordion-button ${r?"":"collapsed"}"
                    type="button"
                    :data-bs-toggle="isChoicesOpen ? '' : 'collapse'"
                    data-bs-target="#${a}"
                    aria-expanded="${r}"
                    aria-controls="${a}"
                >
                    ${i.label||"Panel"}
                </button>
            </h2>
            <div
                id="${a}"
                class="accordion-collapse collapse ${r?"show":""}"
                aria-labelledby="${n}"
                data-bs-parent="#${t}"
            >
                <div class="accordion-body" @mousedown.stop @click.stop @keydown.stop>
        `,i.fields.forEach(l=>{const c=JSON.stringify(l).replace(/"/g,"&quot;");s+=`
                <div :class="${c}.type === 'hidden' ? '' : 'py-4'" 
                     x-show="shouldShowField(${c})" 
                     x-transition 
                     x-cloak>
                    ${window.asfFieldRenderer.renderField(l)}
                </div>
            `}),s+=`
                </div>
            </div>
        </div>`}),s+="</div>",s}),g("image",e=>{const t=w(e),s='<i class="fa-solid fa-image fa-2x text-muted" x-cloak></i>';let i=`
            <template x-if="!settings.${e.id} || !imagePreviews['${e.id}']">
              ${s}
            </template>`;if(e.placeholder_image){const o=window.ayecodeSettingsFramework?.strings?.image_default||"Default";i=`
            <template x-if="!settings.${e.id}">
              <div class="w-100 h-100 d-flex justify-content-center align-items-center" x-cloak>
                <img src="${q(e.placeholder_image)}" class="mw-100 mh-100 object-fit-contain opacity-50" alt="">
                <span class="badge text-bg-secondary position-absolute bottom-0 start-50 translate-middle-x mb-1">${ts(o)}</span>
              </div>
            </template>
            <template x-if="settings.${e.id} && !imagePreviews['${e.id}']">
              ${s}
            </template>`}return`
    <div class="row">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="asf-image-uploader">
          <div class="asf-image-preview position-relative mb-2 border rounded d-flex justify-content-center align-items-center bg-body-tertiary" style="width: 150px; height: 150px;">
            <template x-if="settings.${e.id} && imagePreviews['${e.id}']">
              <img :src="imagePreviews['${e.id}']" style="max-width: 100%; max-height: 100%; object-fit: cover;" alt="Preview" x-cloak>
            </template>
            ${i}
          </div>
          <div>
            <button type="button" class="btn btn-sm btn-secondary" @click.prevent="selectImage('${e.id}')">
              <i class="fa-solid fa-pen-to-square me-1"></i> Select Image
            </button>
            <button type="button" class="btn btn-sm btn-danger ms-2" @click.prevent="removeImage('${e.id}')" x-show="settings.${e.id}" x-cloak>
              <i class="fa-solid fa-trash-can me-1"></i> Remove
            </button>
          </div>
        </div>
        ${t}
      </div>
    </div>
  `}),g("color",e=>{const t=_(e),s=w(e),i=e.default?`
    <button 
      type="button" 
      class="btn btn-outline-secondary ms-2" 
      title="Reset to default"
      x-cloak
      x-show="settings.${e.id} && settings.${e.id}.toLowerCase() !== '${e.default}'.toLowerCase()"
      @click="settings.${e.id} = '${e.default}'"
      data-bs-toggle="tooltip"
    >
      <i class="fa-solid fa-rotate-left"></i>
    </button>
  `:"";return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="d-flex align-items-center">
          <input type="color" class="form-control form-control-color me-2" id="${e.id}-color" x-model="settings.${e.id}">
          <input 
            type="text" 
            class="form-control" 
            id="${e.id}" 
            name="${e.id}"
            x-model="settings.${e.id}" 
            style="max-width: 120px;" 
            pattern="^#([0-9A-Fa-f]{6}|[0-9A-Fa-f]{3})$" 
            ${t}
          >
          ${i}
        </div>
        ${s}
      </div>
    </div>
  `}),g("font-awesome",e=>{const t=e.class||"",s=_(e),i=w(e),o=e.input_group_right||"";return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="input-group">
          <input data-aui-init="iconpicker" type="text" class="form-control ${t}" id="${e.id}" name="${e.id}" x-model="settings.${e.id}" placeholder="${e.placeholder||""}" ${s}>
          ${o}
          <span class="input-group-addon input-group-text top-0 end-0 c-pointer"><i class="fas fa-icons"></i></span>
        </div>
        ${i}
      </div>
    </div>
  `}),g("action_button",e=>{const t=w(e),s=`actionStates['${e.id}']`;if(e.toggle_config){const a=e.toggle_config.insert||{},r=e.toggle_config.remove||{};return`
      <div class="row align-items-center rounded" x-ref="action_container_${e.id}">
        <div class="col-md-4">
          <label class="form-label fw-bold mb-0">${e.label||""}</label>
          ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
        </div>
        <div class="col-md-8">
          <div class="d-flex align-items-center justify-content-end">
            <div class="me-3" x-show="${s}?.message" x-cloak>
              <span :class="${s}?.success ? 'text-success' : 'text-danger'" x-text="${s}?.message"></span>
            </div>
            <button type="button" 
                    id="${e.id}" 
                    class="btn"
                    :class="${s}?.has_dummy_data ? '${r.button_class||"btn-danger"}' : '${a.button_class||"btn-primary"}'"
                    @click="executeAction('${e.id}')" 
                    :disabled="${s}?.isLoading">
              <span x-show="${s}?.isLoading" class="spinner-border spinner-border-sm me-2" x-cloak></span>
              <span x-text="${s}?.isLoading ? strings.processing : (${s}?.has_dummy_data ? ${S(r.button_text)} : ${S(a.button_text)})"></span>
            </button>
          </div>
        </div>
        <div class="col-md-12">
          ${t}
          <div class="progress mt-2" style="height: 5px;" x-show="${s}?.progress > 0 && ${s}?.progress < 100" x-cloak>
            <div class="progress-bar" role="progressbar" :style="{ width: ${s}?.progress + '%' }"></div>
          </div>
        </div>
      </div>
    `}const i=e.button_class||"btn-secondary",n=e.confirm||!1?`handleActionClick('${e.id}', true, ${S(e.confirm_message||"")})`:`executeAction('${e.id}')`;return`
    <div class="row align-items-center rounded" x-ref="action_container_${e.id}">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <div class="d-flex align-items-center justify-content-end">
          <div class="me-3" x-show="${s}?.message" x-cloak>
            <span :class="${s}?.success ? 'text-success' : 'text-danger'" x-text="${s}?.message"></span>
          </div>
          <button type="button" id="${e.id}" class="btn ${i}" @click="${n}" :disabled="${s}?.isLoading">
            <span x-show="${s}?.isLoading" class="spinner-border spinner-border-sm me-2" x-cloak></span>
            <span x-text="${s}?.isLoading ? strings.processing : ${S(e.button_text||"Run")}"></span>
          </button>
        </div>
      </div>
      <div class="col-md-12">
        ${t}
        <div class="progress mt-2" style="height: 5px;" x-show="${s}?.progress > 0 && ${s}?.progress < 100" x-cloak>
          <div class="progress-bar" role="progressbar" :style="{ width: ${s}?.progress + '%' }"></div>
        </div>
      </div>
    </div>
  `}),g("link_button",e=>{const t=e.url||"#",s=e.button_text||"Click Here",i=e.button_class||"btn-secondary",o=e.target?`target="${e.target}"`:"",n=e.target==="_blank"?'rel="noopener noreferrer"':"",a=`<a href="${t}" class="btn ${i}" ${o} ${n}>${s}</a>`,r=w(e);return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8 d-flex align-items-center justify-content-end">
        ${a}
        ${r}
      </div>
    </div>
  `}),g("gd_map",e=>{if(!e.lat_field||!e.lng_field)return`<div class="alert alert-danger">Error: 'gd_map' field type requires 'lat_field' and 'lng_field' properties.</div>`;const t=`${e.id}_map_canvas`,s=_(e),i=w(e);return`
    <div x-init="initGdMap('${e.id}', '${e.lat_field}', '${e.lng_field}')">
      <div class="row">
        <div class="col-md-4">
          <label class="form-label fw-bold mb-0">${e.label||e.id}</label>
          ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
        </div>
        <div class="col-md-8">
          <div class="row g-3 mb-3">
            <div class="col">
              <label for="${e.lat_field}" class="form-label small">Latitude</label>
              <input type="text" class="form-control" id="${e.lat_field}" name="${e.lat_field}" x-model="settings.${e.lat_field}" ${s}>
            </div>
            <div class="col">
              <label for="${e.lng_field}" class="form-label small">Longitude</label>
              <input type="text" class="form-control" id="${e.lng_field}" name="${e.lng_field}" x-model="settings.${e.lng_field}" ${s}>
            </div>
          </div>
          <div id="${t}" x-ref="${e.id}_map_canvas" style="height: 350px; width: 100%;" class="border rounded bg-light"></div>
          ${i}
        </div>
      </div>
    </div>
  `}),g("helper_tags",e=>{if(!e.options||typeof e.options!="object")return'<div class="alert alert-warning">Helper tags field requires an "options" object.</div>';let t="";for(const[i,o]of Object.entries(e.options)){const n=String(o).replace(/&/g,"&amp;").replace(/</g,"&lt;").replace(/>/g,"&gt;").replace(/"/g,"&quot;").replace(/'/g,"&#39;"),a=String(i).replace(/'/g,"\\'");t+=`
      <div class="d-inline-flex align-items-center border rounded-pill px-2 py-1 me-2 mb-2 bg-light-subtle text-body fs-xs">
        <span 
          class="c-pointer" 
          @click="navigator.clipboard.writeText('${a}'); aui_toast('aui-settings-tag-copied','success',strings.copied_to_clipboard);"
          data-bs-toggle="tooltip"
          data-bs-placement="top"
          title="Click to copy"
        >${i}</span>
        <i 
          class="fa-solid fa-circle-question ms-2 text-muted c-pointer" 
          data-bs-toggle="tooltip" 
          data-bs-placement="top"
          title="${n}"
        ></i>
      </div>
    `}const s=e.custom_desc?`<div class="form-text mt-2">${e.custom_desc}</div>`:"";return`
    <div class="row">
      <div class="col-12">
        <label class="form-label fw-bold mb-2">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-0 mb-2">${e.description}</p>`:""}
        <div class="d-flex flex-wrap align-items-center">
          ${t}
        </div>
        ${s}
      </div>
    </div>
  `}),g("custom_renderer",e=>!e.renderer_function||typeof e.renderer_function!="string"?`<div class="alert alert-danger">Error: 'custom_renderer' field type requires a 'renderer_function' property specifying the function name.</div>`:typeof window[e.renderer_function]!="function"?`<div class="alert alert-danger">Error: The specified renderer function '${e.renderer_function}' was not found or is not a function.</div>`:window[e.renderer_function](e)),g("conditions",e=>{const t=e&&e.warning_key?String(e.warning_key):null,s=Array.isArray(e&&e.warning_fields)?e.warning_fields.slice(0):[],i=t&&/^[A-Za-z_$][A-Za-z0-9_$]*$/.test(t)?t:null,o=i&&s.length?s.map(a=>`editingField && editingField.${i}===${JSON.stringify(a)}`).join(" || "):"",n=o.replace(/"/g,"&quot;");return`
    <div>
        ${o?`
        <div class="alert alert-warning small" x-show="${n}">
            This is a mandatory field. If hidden when submitted, it will fail.
        </div>`:""}

        <template x-for="(condition, index) in editingField.conditions" :key="index">
            <div class="row g-2 mb-2 align-items-center">
                <div class="col">
                    <select class="form-select form-select-sm" x-model="condition.action">
                        <option value="">ACTION</option>
                        <option value="show">show</option>
                        <option value="hide">hide</option>
                    </select>
                </div>
                <div class="col-auto">if</div>
                <div class="col">
                    <select
                        class="form-select form-select-sm"
                        x-model="condition.field"
                        x-effect="$nextTick(()=>($el.value!==condition.field)&&($el.value=condition.field))"
                    >
                        <option value="">FIELD</option>
                        <template x-for="otherField in otherFields" :key="otherField._uid">
                            <option :value="otherField.value" x-text="otherField.label"></option>
                        </template>
                    </select>
                </div>
                <div class="col">
                    <select class="form-select form-select-sm" x-model="condition.condition">
                        <option value="">CONDITION</option>
                        <option value="empty">empty</option>
                        <option value="not empty">not empty</option>
                        <option value="equals to">equals to</option>
                        <option value="not equals">not equals</option>
                        <option value="greater than">greater than</option>
                        <option value="less than">less than</option>
                        <option value="contains">contains</option>
                    </select>
                </div>
                <div class="col">
                    <input type="text" class="form-control form-control-sm"
                        x-model="condition.value"
                        placeholder="VALUE"
                        :disabled="condition.condition === 'empty' || condition.condition === 'not empty'">
                </div>
                <div class="col-auto">
                    <button class="btn btn-sm btn-outline-danger" @click="removeCondition(index)">
                        <i class="fa-solid fa-trash-can"></i>
                    </button>
                </div>
            </div>
        </template>

        <button class="btn btn-sm btn-primary mt-2" @click="addCondition()">
            <i class="fa-solid fa-plus me-1"></i> Add Rule
        </button>
    </div>
    `}),g("file",e=>{const t=_(e),s=e.accept||"",i=w(e);return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        <input type="file" class="form-control p-2" id="${e.id}" name="${e.id}" accept="${s}" ${t}>
        ${i}
      </div>
    </div>
  `}),g("google_api_key",e=>{const t=e.class||"",s=_(e),i=w(e),o=`<input type="password" autocomplete="new-password" class="form-control ${t}" id="${e.id}" name="${e.id}" x-model="settings.${e.id}" @focus="$event.target.type = 'text'" @blur="$event.target.type = 'password'" placeholder="${e.placeholder||"••••••••••••••••••••••••••••"}" ${s}>`,n=e.input_group_right?`<div class="input-group">${o}${e.input_group_right}</div>`:o;return`
    <div class="row align-items-center rounded">
      <div class="col-md-4">
        <label for="${e.id}" class="form-label fw-bold mb-0">${e.label||e.id}</label>
        ${e.description?`<p class="form-text text-muted mt-1 mb-0">${e.description}</p>`:""}
      </div>
      <div class="col-md-8">
        ${n}
        ${i}
      </div>
    </div>
  `});function ss(e){let t="";for(const s in e){if(!e.hasOwnProperty(s))continue;const i=e[s];t+=`### ${i.title} ###

`;const o=typeof i.debug_data=="object"&&i.debug_data!==null||Array.isArray(i.debug_data)?i.debug_data:i.data;if(s==="active_plugins"&&Array.isArray(o)){let n=o.map(a=>{if(typeof a=="object"&&a!==null&&a.plugin){let r=`${a.name||"N/A"} (Version: ${a.version||"N/A"}`;return a.author_name&&(r+=`, Author: ${a.author_name}`),a.network_activated&&(r+=", Network Activated"),r+=")",r}return String(a)}).join(`
	`);t+=`Plugins: ${n?`
	${n}`:"None"}
`}else if(s==="theme"&&typeof o=="object"&&o!==null){for(const n in o)if(n!=="overrides"&&o.hasOwnProperty(n)){let a=o[n];if(typeof a=="boolean"&&(a=a?"Yes":"No"),n==="author_url"&&o.author_name||n==="parent_author_url"&&o.parent_author_name)continue;t+=`${B(n)}: ${String(a).replace(/<[^>]+>/g,"").trim()}
`}if(Array.isArray(o.overrides)){const n=o.overrides.map(a=>typeof a=="object"&&a!==null&&a.file?`${a.file} (Theme Version: ${a.version||"-"}, Core Version: ${a.core_version||"-"})`:String(a)).join(`
	`);t+=`Template Overrides: ${n?`
	${n}`:"None"}
`}}else if(s==="database"&&typeof o=="object"&&o!==null){for(const n in o)if(n!=="database_tables"&&o.hasOwnProperty(n)){let a=o[n];n==="database_size"&&typeof a=="object"&&a!==null&&(a=`Data: ${a.data||0}MB, Index: ${a.index||0}MB`),t+=`${B(n)}: ${String(a).replace(/<[^>]+>/g,"").trim()}
`}if(typeof o.database_tables=="object"&&o.database_tables!==null){const n=(r,l)=>{let c="";if(l&&Object.keys(l).length>0){c+=`
	${r}:
`;for(const d in l){const u=l[d];c+=`		${d}: ${typeof u=="object"&&u!==null?`Data: ${u.data||0}MB, Index: ${u.index||0}MB`:"Missing/Error"}
`}}return c};let a=n("Framework Tables",o.database_tables.framework);a+=n("Other Tables",o.database_tables.other),a&&(t+=`Database Tables: ${a}
`)}}else if(s==="post_types"&&Array.isArray(o)){let n=o.map(a=>`${a.type}: ${a.count}`).join(`
	`);t+=`Counts: ${n?`
	${n}`:"None"}
`}else if(typeof o=="object"&&o!==null)for(const n in o){if(!o.hasOwnProperty(n)||n.startsWith("---"))continue;let a=o[n];typeof a=="boolean"?a=a?"Yes":"No":Array.isArray(a)?a=a.join(", "):typeof a=="object"&&a!==null&&(a=JSON.stringify(a)),t+=`${B(n)}: ${String(a).replace(/<[^>]+>/g,"").trim()}
`}else t+=`Data: ${String(o).replace(/<[^>]+>/g,"").trim()}
`;t+=`
`}return t+=`### User Agent ###

`,t+=`User Agent: ${navigator.userAgent}
`,t.trim()}function B(e){return e.replace(/_/g," ").replace(/\b\w/g,t=>t.toUpperCase())}function Ce(e,t){t.classList.remove("visually-hidden"),t.style.position="fixed",t.style.opacity="0",t.style.pointerEvents="none",t.select(),t.setSelectionRange(0,99999);let s=!1;try{s=document.execCommand("copy")}catch(n){console.error("ASF Status Report: fallback execCommand copy failed",n)}t.classList.add("visually-hidden"),t.style.position="",t.style.opacity="",t.style.pointerEvents="",window.getSelection?window.getSelection().removeAllRanges():document.selection&&document.selection.empty();const i=e.innerHTML,o=e.className;s?(e.innerHTML='<i class="fa-solid fa-check me-2"></i> Copied!',e.className="btn btn-success btn-sm"):(e.innerHTML='<i class="fa-solid fa-xmark me-2"></i> Failed!',e.className="btn btn-danger btn-sm",alert("Automatic copy failed. Please manually select and copy the text from the status report area.")),setTimeout(()=>{e.innerHTML=i,e.className=o},2500)}function is(e){const t=document.getElementById("asf-status-report-data"),s=document.getElementById("asf-status-report-textarea");if(!t||!s){console.error("ASF Status Report: Missing data or textarea element."),alert("Copy failed: Could not find necessary elements.");return}let i;try{i=JSON.parse(t.textContent||"{}")}catch(n){console.error("ASF Status Report: Failed to parse status data.",n),alert("Copy failed: Could not read status data.");return}const o=ss(i);s.value=o,navigator.clipboard&&window.isSecureContext?navigator.clipboard.writeText(o).then(()=>{const n=e.innerHTML,a=e.className;e.innerHTML='<i class="fa-solid fa-check me-2"></i> Copied!',e.className="btn btn-success btn-sm",setTimeout(()=>{e.innerHTML=n,e.className=a},2500)}).catch(n=>{console.warn("ASF Status Report: Clipboard API copy failed, attempting fallback.",n),Ce(e,s)}):(console.warn("ASF Status Report: Using fallback copy method."),Ce(e,s))}typeof window<"u"&&(window.ayecodeSettingsApp=ct,window.setupWizardComponent=_e,window.setupBuilderComponent=ve,window.asfCopyStatusReport=is),document.addEventListener("DOMContentLoaded",function(){if(typeof window.Alpine>"u"){console.error("Alpine.js is required for AyeCode Settings Framework");return}}),document.addEventListener("alpine:init",()=>{Alpine.directive("sort")&&(window.Alpine.data("listTableComponent",lt),window.Alpine.data("dashboardComponent",ut),window.Alpine.data("extensionListComponent",ft),window.Alpine.data("setupWizardComponent",_e),window.Alpine.data("setupBuilderComponent",ve))})})();
