/* CargoTrace front-end: talks to the Laravel REST API (/api) with a Sanctum bearer token. */
const STAT=['CREATED','BOOKED','PICKED_UP','IN_TRANSIT','DELIVERED'];
const EXT=['CUSTOMS_HOLD','WEATHER_DELAY','PORT_CONGESTION','DAMAGED','MISROUTED','DOCUMENTATION_ISSUE'];
const LC={ON_TIME:'#1f7a4d',LOW:'#c9a100',MEDIUM:'#d9680f',HIGH:'#c4263a'};
let ME=null,AFTER=null,RID=0,F={sort:'created_at',dir:'desc',page:1},EP=1,AP=1;
const $=s=>document.querySelector(s);
const tok=()=>localStorage.getItem('ct_token');
const esc=s=>String(s??'').replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const fmt=t=>t?new Date(t).toLocaleString('en-GB',{day:'2-digit',month:'short',hour:'2-digit',minute:'2-digit'}):'–';
const loc=t=>{const d=new Date(t-new Date(t).getTimezoneOffset()*6e4);return d.toISOString().slice(0,16)};
const iso=v=>v?new Date(v).toISOString():v;
const pill=(t,c)=>`<span class="pill ${c||t}">${esc(String(t).replace(/_/g,' '))}</span>`;
const fmtMoney=n=>Number(n||0).toLocaleString('en-US',{maximumFractionDigits:2});
const clean=o=>Object.fromEntries(Object.entries(o).filter(([,v])=>v!==''&&v!=null));
const toast=m=>{const t=$('#toast');t.textContent=m;t.style.display='block';clearTimeout(toast.h);toast.h=setTimeout(()=>t.style.display='none',2600)};
const opt=(L,sel,all)=>(all?`<option value="">${all}</option>`:'')+L.map(x=>`<option value="${x.id}" ${x.id==sel?'selected':''}>${esc(x.name)}</option>`).join('');

async function api(m,u,b){
 const h={Accept:'application/json'};if(b)h['Content-Type']='application/json';if(tok())h.Authorization='Bearer '+tok();
 let r;try{r=await fetch('/api'+u,{method:m,headers:h,body:b?JSON.stringify(b):undefined})}catch(e){return{status:0,json:{message:'Cannot reach the server.'}}}
 let j={};try{j=await r.json()}catch(e){}
 if(r.status===401&&u!=='/login'){localStorage.removeItem('ct_token');ME=null;if(!api.b){api.b=1;setTimeout(()=>{api.b=0;route()},0)}}
 return{status:r.status,json:j};
}

function dlg(title,fields,fn){
 const d=document.createElement('dialog');
 const inp=f=>f.t==='select'?`<select name="${f.n}">${f.o.map(o=>`<option value="${esc(o[0])}" ${o[0]==f.v?'selected':''}>${esc(o[1])}</option>`).join('')}</select>`:f.t==='area'?`<textarea name="${f.n}" rows="2"></textarea>`:`<input name="${f.n}" type="${f.t||'text'}" value="${esc(f.v??'')}" ${f.t==='number'?'step="any"':''}>`;
 d.innerHTML=`<h3>${title}</h3><form>${fields.map(f=>`<label>${f.l}${inp(f)}<small data-e="${f.n}"></small></label>`).join('')}<p class="er"></p><div class="row r"><button type="button" class="b2" data-x>Cancel</button><button class="b1">Save</button></div></form>`;
 document.body.appendChild(d);d.showModal();
 d.querySelector('[data-x]').onclick=()=>{d.close();d.remove()};
 d.querySelector('form').onsubmit=async ev=>{
  ev.preventDefault();const btn=d.querySelector('.b1');btn.disabled=true;
  const r=await fn(clean(Object.fromEntries(new FormData(ev.target))));btn.disabled=false;
  d.querySelectorAll('[data-e]').forEach(x=>x.textContent='');d.querySelector('.er').textContent='';
  if(r.status===422){const E=r.json.errors||{};Object.keys(E).forEach(k=>{const el=d.querySelector(`[data-e="${k}"]`);if(el)el.textContent=E[k][0];else d.querySelector('.er').textContent=E[k][0]});return}
  if(r.status>=400||r.status===0){d.querySelector('.er').textContent=r.json.message||'Request failed.';return}
  d.close();d.remove();toast('Saved');route();
 };
}

function arcPath(a,b){
 const len=Math.hypot(b[1]-a[1],b[0]-a[0])||1;
 let px=-(b[0]-a[0])/len,py=(b[1]-a[1])/len;
 const mid=(a[0]+b[0])/2;
 if(mid!==0&&py*mid<0){px=-px;py=-py}
 else if(mid===0&&px<0){px=-px;py=-py}
 const bow=Math.min(16,Math.max(1.5,len*.12));
 const cLat=(a[0]+b[0])/2+py*bow,cLng=(a[1]+b[1])/2+px*bow,out=[];
 for(let i=0;i<=48;i++){const t=i/48,u=1-t;out.push([u*u*a[0]+2*u*t*cLat+t*t*b[0],u*u*a[1]+2*u*t*cLng+t*t*b[1]])}
 return out;
}

function initMap(id,pts,line,planned){
 if(typeof L==='undefined'){$('#'+id).innerHTML='<p class="note">Leaflet could not be loaded. Check your internet connection.</p>';return}
 const m=L.map(id).setView([10,100],2);
 L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:18,attribution:'© OpenStreetMap contributors'}).addTo(m);
 const b=[],sel=[];
 const clear=()=>{sel.forEach(x=>m.removeLayer(x));sel.length=0};
 const draw=(seg,opt)=>L.polyline(seg,Object.assign({interactive:false,lineCap:'round',lineJoin:'round'},opt)).addTo(m);
 pts.forEach(p=>{
  const mk=L.circleMarker([p.lat,p.lng],{radius:p.r||6,color:'#fff',weight:1.5,fillColor:p.c,fillOpacity:.95}).addTo(m).bindPopup(p.tip);
  b.push([p.lat,p.lng]);
  if(p.route){
   const seg=[];
   for(let i=1;i<p.route.length;i++)seg.push(...arcPath(p.route[i-1],p.route[i]));
   seg.forEach(q=>b.push(q));
   draw(seg,{color:'#0b6e7f',dashArray:'3 7',weight:1.4,opacity:.4});
   mk.on('click',()=>{clear();
    const r=p.route,tr=arcPath(r[0],r[1]),fu=arcPath(r[1],r[r.length-1]);
    if(r[0][0]!==r[1][0]||r[0][1]!==r[1][1]){
     sel.push(draw(tr,{color:'#fff',weight:5.5,opacity:.9}));
     sel.push(draw(tr,{color:'#0b6e7f',weight:2.5,opacity:.95}));
    }
    sel.push(draw(fu,{color:'#0b6e7f',weight:2.5,dashArray:'0.1 8',opacity:.7}));
    sel.push(L.circleMarker(r[0],{radius:5,color:'#1f7a4d',weight:2,fillColor:'#fff',fillOpacity:1}).addTo(m));
    const e=r[r.length-1];
    if(e[0]!==r[0][0]||e[1]!==r[0][1])sel.push(L.circleMarker(e,{radius:5,color:'#12232e',weight:2,fillColor:'#fff',fillOpacity:1}).addTo(m));
   });
  }
 });
 if(line&&line.length>1){
  let seg=[];
  for(let i=1;i<line.length;i++)seg=seg.concat(arcPath(line[i-1],line[i]));
  draw(seg,{color:'#fff',weight:6.5,opacity:.9});
  draw(seg,{color:'#0b6e7f',weight:3.2,opacity:.95});
 }
 if(planned&&planned.length===2)draw(arcPath(planned[0],planned[1]),{color:'#0b6e7f',weight:3,dashArray:'0.1 9',opacity:.65});
 if(b.length)m.fitBounds(b,{padding:[30,30],maxZoom:6});
 m.on('click',clear);
 setTimeout(()=>m.invalidateSize(),60);
}

/* ---------- Views ---------- */
function vLogin(msg){return`<div class="login"><div class="card"><h1>Cargo<span style="color:var(--ac)">Trace</span></h1><p class="sub">Global shipment visibility and tracking platform.</p>
<form id="lf"><label>Email<input name="email" value="admin@cargotrace.test" autocomplete="username"></label><label>Password<input name="password" type="password" value="password" autocomplete="current-password"></label><p class="er">${esc(msg||'')}</p><button class="b1" style="width:100%">Sign in</button></form>
<p class="sub" style="margin-top:16px">Demo accounts (password: <b>password</b>)</p><div class="row">
<button class="b2 sm" data-a="demo" data-e="admin@cargotrace.test">Administrator</button><button class="b2 sm" data-a="demo" data-e="ops@cargotrace.test">Operator</button><button class="b2 sm" data-a="demo" data-e="andi@customer.test">Customer</button></div></div></div>`}

async function vDash(){
 const r=await api('GET','/dashboard');if(r.status!==200)return err(r);
 const d=r.json.data,bs=d.by_status||{},mx=Math.max(1,...STAT.map(s=>bs[s]||0)),cm=Math.max(1,...d.by_carrier.map(c=>c.total));
 const et=d.exceptions_by_type||{},em=Math.max(1,...Object.values(et),1);
 AFTER=()=>{
  if(typeof Chart==='undefined')return;
  const c1=$('#ch-status'),c2=$('#ch-carrier');
  if(c1)new Chart(c1,{type:'doughnut',data:{labels:STAT.map(s=>s.replace('_',' ')),datasets:[{data:STAT.map(s=>bs[s]||0),backgroundColor:['#64748b','#0b6e7f','#2b7a78','#1f7a4d','#12232e']}]},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{position:'right'}}}});
  if(c2)new Chart(c2,{type:'bar',data:{labels:d.by_carrier.map(c=>c.name),datasets:[{label:'On schedule',data:d.by_carrier.map(c=>c.total-c.delayed),backgroundColor:'#0b6e7f'},{label:'Delayed',data:d.by_carrier.map(c=>c.delayed),backgroundColor:'#d9680f'}]},options:{responsive:true,maintainAspectRatio:false,scales:{x:{stacked:true},y:{stacked:true,beginAtZero:true,ticks:{precision:0}}}}});
 };
 return`<h1>Dashboard</h1><p class="sub">${ME.role==='customer'?'Your shipments':'All shipments'}, calculated live from the database.</p>
<div class="grid k6" style="margin-bottom:16px">${[['Total shipments',d.total_shipments],['In transit',d.in_transit],['Delivered',d.delivered],['Delayed',d.delayed],['Open exceptions',d.open_exceptions],['Delay rate',d.delay_rate_percent+'%'],['Exception rate',d.exception_rate_percent+'%'],['On-time delivery rate',d.on_time_delivery_percent+'%'],['Avg delay (h)',d.avg_delay_hours],['Avg exception resolution (h)',d.avg_exception_resolution_hours],['Cargo value ('+d.base_currency+')',fmtMoney(d.cargo_value_base)]].map(k=>`<div class="kpi${k[0].startsWith('On-time')?' hl':''}"><small>${k[0]}</small><div>${k[1]}</div></div>`).join('')}</div>
<div class="grid c2"><div class="card"><h2>Shipments by status</h2><div style="height:210px;position:relative"><canvas id="ch-status"></canvas></div></div>
<div class="card"><h2>Shipments by carrier</h2><div style="height:210px;position:relative"><canvas id="ch-carrier"></canvas></div></div>
<div class="card"><h2>Exceptions by type</h2>${EXT.map(t=>`<div class="bar"><span>${t.replace(/_/g,' ')}</span><i><s style="width:${100*(et[t]||0)/em}%"></s></i><b>${et[t]||0}</b></div>`).join('')}<small style="color:var(--mut)">Open and resolved exceptions by type</small></div>
<div class="card"><h2>Cargo value by currency</h2>${(d.value_by_currency||[]).map(v=>`<p>${esc(v.currency)} ${fmtMoney(v.original_total)} <small style="color:var(--mut)">≈ ${fmtMoney(v.base_total)} ${esc(d.base_currency)} · ${v.shipments} shipment(s)</small></p>`).join('')||'<p>No cargo values recorded.</p>'}<small style="color:var(--mut)">Each shipment is converted once, with the rate stored when it was created.</small></div></div>`}

async function vShips(){
 const q=new URLSearchParams();Object.entries(F).forEach(([k,v])=>{if(v!==''&&v!=null)q.set(k,v)});
 const[r,c,l]=await Promise.all([api('GET','/shipments?'+q),api('GET','/carriers'),api('GET','/locations')]);
 if(r.status!==200)return err(r);
 const P=r.json,rows=P.data||[],ops=ME.role!=='customer',C=c.json.data||[],Lc=l.json.data||[];
 const th=(k,t)=>`<th data-a="sort" data-k="${k}">${t}${F.sort===k?(F.dir==='asc'?' ▲':' ▼'):''}</th>`;
 return`<div class="row between"><div><h1>Shipments</h1><p class="sub">${P.total} result(s). Search, filters, sorting and pagination run on the server.</p></div>${ops?'<button class="b1" data-a="newship">New shipment</button>':''}</div>
<div class="filters"><input data-f="q" placeholder="Search number or cargo" value="${esc(F.q||'')}"><select data-f="status"><option value="">Any status</option>${STAT.map(s=>`<option ${F.status===s?'selected':''}>${s}</option>`).join('')}</select>
<select data-f="carrier_id">${opt(C,F.carrier_id,'Any carrier')}</select><select data-f="origin_id">${opt(Lc,F.origin_id,'Any origin')}</select><select data-f="destination_id">${opt(Lc,F.destination_id,'Any destination')}</select>
<select data-f="delay"><option value="">Delay: any</option><option value="delayed" ${F.delay==='delayed'?'selected':''}>Delayed</option><option value="on_time" ${F.delay==='on_time'?'selected':''}>On schedule</option></select>
<input type="date" data-f="date_from" value="${F.date_from||''}" title="Expected arrival from"><input type="date" data-f="date_to" value="${F.date_to||''}" title="Expected arrival to"></div>
<div class="card tw" style="padding:0"><table><thead><tr>${th('shipment_number','Shipment')}<th>Route</th><th>Carrier</th>${ops?'<th>Customer</th>':''}${th('status','Status')}${th('expected_arrival','Expected')}${th('estimated_arrival','ETA')}<th>Delay</th></tr></thead><tbody>
${rows.map(s=>`<tr><td><a href="#shipment-${s.id}">${esc(s.shipment_number)}</a></td><td>${esc(s.origin.name)} → ${esc(s.destination.name)}</td><td>${esc(s.carrier.name)}</td>${ops?`<td>${esc(s.customer?.name)}</td>`:''}<td>${pill(s.status)}</td><td>${fmt(s.expected_arrival)}</td><td>${fmt(s.estimated_arrival)}</td><td>${pill(s.delay.level)}</td></tr>`).join('')||'<tr><td colspan="8">No shipments match these filters. Clear a filter to see more.</td></tr>'}</tbody></table></div>
<div class="pg"><button class="b2 sm" data-a="page" data-n="${P.current_page-1}" ${P.current_page<2?'disabled':''}>Previous</button>Page ${P.current_page} of ${P.last_page}<button class="b2 sm" data-a="page" data-n="${P.current_page+1}" ${P.current_page>=P.last_page?'disabled':''}>Next</button><button class="b2 sm" data-a="clear">Clear filters</button></div>`}

async function vShip(id){
 const r=await api('GET','/shipments/'+id);
 if(r.status!==200)return`<h1>${r.status===403?'Not allowed':'Not found'}</h1><p class="sub">${esc(r.json.message||'')} <a href="#shipments">Back to shipments</a></p>`;
 const s=r.json.data,E=s.events||[],X=s.exceptions||[],ops=ME.role!=='customer',done=s.status==='DELIVERED',si=STAT.indexOf(s.status),d=s.delay;
 AFTER=()=>{
  let ref=s.origin.longitude;const un=l=>{while(l-ref>180)l-=360;while(l-ref<-180)l+=360;ref=l;return l};
  const pts=[{lat:s.origin.latitude,lng:un(s.origin.longitude),c:'#1f7a4d',r:8,tip:'Origin: '+esc(s.origin.name)}];
  const path=[[s.origin.latitude,pts[0].lng]];
  E.filter(e=>e.latitude!=null).forEach(e=>{const lng=un(e.longitude);pts.push({lat:e.latitude,lng,c:e.is_exception?'#c4263a':'#0b6e7f',r:4,tip:`<b>${esc(e.event_type)}</b><br>${fmt(e.occurred_at)}<br>${esc(e.location?.name||e.description||'')}`});if(!e.is_exception)path.push([e.latitude,lng])});
  const last=pts[pts.length-1];
  if(pts.length>1)pts.push({lat:last.lat,lng:last.lng,c:LC[d.level]||'#0b6e7f',r:10,tip:`<b>Current position</b><br>${esc(s.status)}`});
  const dl=un(s.destination.longitude);pts.push({lat:s.destination.latitude,lng:dl,c:'#12232e',r:8,tip:'Destination: '+esc(s.destination.name)});
  const dest=[s.destination.latitude,dl];
  if(done)path.push(dest);
  initMap('map',pts,path,done?null:[path[path.length-1],dest]);
  api('GET',`/shipments/${id}/weather`).then(w=>{const el=$('#wx');if(!el)return;el.textContent=w.status===200&&w.json.data?`${w.json.data.temperature_c} °C, wind ${w.json.data.windspeed_kmh} km/h at ${w.json.data.location}`:(w.json.message||'Weather is not available right now.')+' Shipment data is still accurate.'});
 };
 return`<a href="#shipments">← All shipments</a><div class="row between" style="margin-top:6px"><div><h1>${esc(s.shipment_number)} ${pill(s.status)} ${pill(d.level)}</h1><p class="sub">${esc(s.origin.name)} → ${esc(s.destination.name)} · ${esc(s.carrier.name)} · ${esc(s.customer?.name)}</p></div>
<div class="row">${ops&&!done?`<button class="b1 sm" data-a="addev" data-id="${s.id}" data-st="${s.status}">Add tracking event</button><button class="b2 sm" data-a="exc" data-id="${s.id}">Report exception</button><button class="b2 sm" data-a="eta" data-id="${s.id}" data-eta="${s.estimated_arrival}">Update ETA</button>`:''}${ME.role==='admin'?`<button class="b2 sm danger" data-a="del" data-id="${s.id}">Delete</button>`:''}</div></div>
<div class="steps">${STAT.map((t,i)=>`<span class="${i<si||done?'done':i===si?'cur':''}">${t.replace('_',' ')}</span>`).join('')}</div>
<div class="grid c2"><div class="card"><h2>Details</h2><p>Cargo: <b>${esc(s.cargo_type)}</b> · ${Number(s.weight_kg).toLocaleString()} kg · ${s.volume_m3} m³<br>${s.cargo_value!=null?`Cargo value: <b>${fmtMoney(s.cargo_value)} ${esc(s.currency)}</b> ≈ ${fmtMoney(s.base_value)} ${esc(s.base_currency)} <small style="color:var(--mut)">(rate ${s.exchange_rate} on ${fmt(s.rate_at)})</small><br>`:''}Expected departure: ${fmt(s.expected_departure)}<br>Expected arrival: ${fmt(s.expected_arrival)}<br>${done?'Actual arrival':'Estimated arrival'}: <b>${fmt(s.estimated_arrival)}</b></p>
${(s.items||[]).length?`<p>Items: ${s.items.map(i=>`${esc(i.description)} × ${i.quantity}`).join(', ')}</p>`:''}
<h2>Delay analysis</h2><p>${pill(d.level)} ${esc(d.reason)}</p><h2>Destination weather</h2><div id="wx">Loading…</div><p class="note">Weather is context only. It is not evidence of a predicted delay.</p></div>
<div class="card"><h2>Route map</h2><div id="map" class="mapbox"></div></div></div>
<div class="grid c2"><div class="card"><h2>Tracking timeline</h2><ul class="tl">${[...E].reverse().map(e=>`<li class="${e.is_exception?'ex':''}"><b>${esc(e.event_type.replace('_',' '))}</b> ${e.is_exception?pill('EXCEPTION'):''}<br>${esc(e.description||'')}<br><small>${fmt(e.occurred_at)}${e.location?' · '+esc(e.location.name):''}${e.latitude!=null?` (${(+e.latitude).toFixed(2)}, ${(+e.longitude).toFixed(2)})`:''}</small></li>`).join('')}</ul></div>
<div class="card"><h2>Exceptions</h2>${X.map(x=>`<p>${pill(x.status)} ${pill(x.severity)} <b>${x.type.replace(/_/g,' ')}</b><br><small style="color:var(--mut)">${esc(x.description||'')} · detected ${fmt(x.detected_at)}${x.resolved_at?' · resolved '+fmt(x.resolved_at):''}</small>${ops&&x.status!=='RESOLVED'?`<br>${x.status==='OPEN'?`<button class="b2 sm" data-a="exs" data-id="${x.id}" data-s="INVESTIGATING">Investigate</button> `:''}<button class="b2 sm" data-a="exs" data-id="${x.id}" data-s="RESOLVED">Resolve</button>`:''}</p>`).join('')||'<p>No exceptions on this shipment.</p>'}</div></div>`}

async function vMap(){
 const r=await api('GET','/shipments?per_page=100');if(r.status!==200)return err(r);
 const A=(r.json.data||[]).filter(s=>s.status!=='DELIVERED'&&s.latest_event&&s.latest_event.latitude!=null);
 AFTER=()=>initMap('map',A.map(s=>{
  let ref=s.origin.longitude;const un=l=>{while(l-ref>180)l-=360;while(l-ref<-180)l+=360;ref=l;return l};
  const o=[s.origin.latitude,un(s.origin.longitude)];
  const c=[s.latest_event.latitude,un(s.latest_event.longitude)];
  const d=[s.destination.latitude,un(s.destination.longitude)];
  return {lat:c[0],lng:c[1],c:LC[s.delay.level]||'#0b6e7f',r:8,route:[o,c,d],tip:`<b><a href="#shipment-${s.id}">${esc(s.shipment_number)}</a></b><br>${esc(s.status)} · ${esc(s.delay.level)}<br>${fmt(s.latest_event.occurred_at)}<br>${esc(s.latest_event.description||'')}`};
 }));
 return`<h1>Live map</h1><p class="sub">Latest known position of every active shipment. Colour shows delay level. ${A.length} shipment(s) on the map. Click a dot to highlight its route to the destination.</p>
<div class="mapwrap"><div id="map" class="mapbox" style="height:520px"></div>
<div class="maplegend"><b>Delay level</b><span><i class="lgdot" style="background:#1f7a4d"></i>On time</span><span><i class="lgdot" style="background:#c9a100"></i>Low</span><span><i class="lgdot" style="background:#d9680f"></i>Medium</span><span><i class="lgdot" style="background:#c4263a"></i>High</span></div></div>`}

async function vEx(){
 const r=await api('GET','/exceptions?page='+EP);if(r.status!==200)return err(r);
 const P=r.json,ops=ME.role!=='customer';
 return`<h1>Exceptions</h1><p class="sub">Customs holds, damage, misrouting and other disruptions.</p><div class="card tw" style="padding:0"><table><thead><tr><th>Shipment</th><th>Type</th><th>Severity</th><th>Status</th><th>Detected</th><th>Resolved</th>${ops?'<th></th>':''}</tr></thead><tbody>${(P.data||[]).map(x=>`<tr><td><a href="#shipment-${x.shipment_id}">${esc(x.shipment?.shipment_number)}</a></td><td>${x.type.replace(/_/g,' ')}</td><td>${pill(x.severity)}</td><td>${pill(x.status)}</td><td>${fmt(x.detected_at)}</td><td>${fmt(x.resolved_at)}</td>${ops?`<td>${x.status==='OPEN'?`<button class="b2 sm" data-a="exs" data-id="${x.id}" data-s="INVESTIGATING">Investigate</button> `:''}${x.status!=='RESOLVED'?`<button class="b2 sm" data-a="exs" data-id="${x.id}" data-s="RESOLVED">Resolve</button>`:''}</td>`:''}</tr>`).join('')||'<tr><td colspan="7">No exceptions to show.</td></tr>'}</tbody></table></div>
<div class="pg"><button class="b2 sm" data-a="expage" data-n="${P.current_page-1}" ${P.current_page<2?'disabled':''}>Previous</button>Page ${P.current_page} of ${P.last_page}<button class="b2 sm" data-a="expage" data-n="${P.current_page+1}" ${P.current_page>=P.last_page?'disabled':''}>Next</button></div>`}

async function vAlerts(){
 const r=await api('GET','/notifications');const L=r.json.data||[];
 const html=`<h1>Notifications</h1><p class="sub">In-app notifications about your shipments.</p><div class="card">${L.map(n=>`<p style="${n.read_at?'opacity:.65':''}">${n.read_at?'':pill('NEW','LOW')} ${n.shipment_id?`<a href="#shipment-${n.shipment_id}">${esc(n.message)}</a>`:esc(n.message)}<br><small style="color:var(--mut)">${fmt(n.created_at)}</small></p>`).join('')||'<p>You are all caught up.</p>'}</div>`;
 api('PATCH','/notifications/read');return html}

async function vMaster(){
 const[c,l]=await Promise.all([api('GET','/carriers'),api('GET','/locations')]);const adm=ME.role==='admin';
 return`<h1>Master data</h1><p class="sub">Carriers and locations. Only administrators can add them.</p>
<div class="grid c2"><div class="card"><div class="row between"><h2>Carriers</h2>${adm?'<button class="b2 sm" data-a="addcar">Add carrier</button>':''}</div>${(c.json.data||[]).map(x=>`<p>${esc(x.name)} ${pill(x.code,'LOW')}</p>`).join('')}</div>
<div class="card"><div class="row between"><h2>Locations</h2>${adm?'<button class="b2 sm" data-a="addloc">Add location</button>':''}</div>${(l.json.data||[]).map(x=>`<p>${esc(x.name)}, ${esc(x.country)} <small style="color:var(--mut)">${x.latitude}, ${x.longitude}</small></p>`).join('')}</div></div>`}

async function vAudit(){
 const r=await api('GET','/audit-logs?page='+AP);if(r.status!==200)return err(r);const P=r.json;
 return`<h1>Audit log</h1><p class="sub">Who did what, and when.</p><div class="card tw" style="padding:0"><table><thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Entity</th><th>Detail</th></tr></thead><tbody>${(P.data||[]).map(a=>`<tr><td>${fmt(a.created_at)}</td><td>${esc(a.user?.name||'system')}</td><td>${esc(a.action)}</td><td>${esc(a.entity_type)}#${a.entity_id}</td><td>${esc(a.details||'')}</td></tr>`).join('')||'<tr><td colspan="5">No entries yet.</td></tr>'}</tbody></table></div>
<div class="pg"><button class="b2 sm" data-a="aupage" data-n="${P.current_page-1}" ${P.current_page<2?'disabled':''}>Previous</button>Page ${P.current_page} of ${P.last_page}<button class="b2 sm" data-a="aupage" data-n="${P.current_page+1}" ${P.current_page>=P.last_page?'disabled':''}>Next</button></div>`}

async function vUsers(){
 const r=await api('GET','/users');if(r.status!==200)return err(r);const L=r.json.data||[];
 return`<div class="row between"><div><h1>Users</h1><p class="sub">Manage user accounts and roles. Only administrators can access this page.</p></div><button class="b1" data-a="addusr">Add user</button></div>
<div class="card tw" style="padding:0"><table><thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Created</th><th></th></tr></thead><tbody>${L.map(u=>`<tr><td>${esc(u.name)}</td><td>${esc(u.email)}</td><td>${pill(u.role.toUpperCase(),u.role==='admin'?'HIGH':u.role==='operator'?'MEDIUM':'LOW')}</td><td>${fmt(u.created_at)}</td><td><button class="b2 sm" data-a="edusr" data-id="${u.id}" data-r="${esc(u.role)}" data-n="${esc(u.name)}">Edit</button> ${u.id!==ME.id?`<button class="b2 sm danger" data-a="delusr" data-id="${u.id}">Delete</button>`:''}</td></tr>`).join('')}</tbody></table></div>`}

const err=r=>`<h1>${r.status===403?'Not allowed':'Something went wrong'}</h1><p class="sub">${esc(r.json.message||'Request failed.')} ${r.status===422?'Check the filter values.':''}</p>`;

function shell(body,pg,unread){
 const N=[['dashboard','Dashboard'],['shipments','Shipments'],['map','Live map'],['exceptions','Exceptions'],['alerts','Notifications'+(unread?` (${unread})`:'')],['master','Master data'],...(ME.role==='admin'?[['users','Users'],['audit','Audit log']]:[])];
 return`<div class="shell"><nav class="side"><b>Cargo<i>Trace</i></b>${N.map(n=>`<a href="#${n[0]}" class="${pg===n[0]?'on':''}">${n[1]}</a>`).join('')}<div class="me">${esc(ME.name)}<br>${ME.role}<br><a href="#" data-a="logout" style="color:#5fd0e2;display:inline">Sign out</a></div></nav><main>${body}</main></div>`}

async function route(){
 const id=++RID,app=$('#app');AFTER=null;
 if(!ME){
  if(!tok()){app.innerHTML=vLogin();return}
  const r=await api('GET','/user');if(r.status!==200){localStorage.removeItem('ct_token');app.innerHTML=vLogin();return}
  ME=r.json.data;
 }
 const h=location.hash.slice(1)||'dashboard',[pg,pid]=h.split('-');
 const V={dashboard:vDash,shipments:vShips,map:vMap,exceptions:vEx,alerts:vAlerts,master:vMaster,users:vUsers,audit:vAudit};
 const[body,n]=await Promise.all([pg==='shipment'?vShip(+pid):(V[pg]||vDash)(),api('GET','/notifications')]);
 if(id!==RID||!ME)return;
 app.innerHTML=shell(body,pg==='shipment'?'shipments':(V[pg]?pg:'dashboard'),(n.json.data||[]).filter(x=>!x.read_at).length);
 if(AFTER)AFTER();
}

/* ---------- Events ---------- */
document.addEventListener('submit',async e=>{
 if(e.target.id!=='lf')return;e.preventDefault();
 const r=await api('POST','/login',Object.fromEntries(new FormData(e.target)));
 if(r.status===200){localStorage.setItem('ct_token',r.json.token);ME=r.json.user;location.hash='dashboard';route()}
 else $('#app').innerHTML=vLogin(r.json.errors?.email?.[0]||r.json.message||'Login failed.');
});
document.addEventListener('change',e=>{const f=e.target.dataset.f;if(f){F[f]=e.target.value;F.page=1;route()}});
document.addEventListener('click',async e=>{
 const t=e.target.closest('[data-a]');if(!t||t.tagName==='SELECT')return;const a=t.dataset.a,id=t.dataset.id;
 if(a==='demo'){const r=await api('POST','/login',{email:t.dataset.e,password:'password'});if(r.status===200){localStorage.setItem('ct_token',r.json.token);ME=r.json.user;location.hash='dashboard';route()}else toast(r.json.message||'Login failed')}
 else if(a==='logout'){e.preventDefault();await api('POST','/logout');localStorage.removeItem('ct_token');ME=null;location.hash='';route()}
 else if(a==='sort'){const k=t.dataset.k;F.dir=F.sort===k&&F.dir==='desc'?'asc':'desc';F.sort=k;route()}
 else if(a==='page'){F.page=+t.dataset.n;route()}
 else if(a==='expage'){EP=+t.dataset.n;route()}
 else if(a==='aupage'){AP=+t.dataset.n;route()}
 else if(a==='clear'){F={sort:'created_at',dir:'desc',page:1};route()}
 else if(a==='newship'){
  const[cu,ca,lo,cur]=await Promise.all([api('GET','/customers'),api('GET','/carriers'),api('GET','/locations'),api('GET','/currencies')]);const O=x=>(x.json.data||[]).map(i=>[i.id,i.name]);
  dlg('New shipment',[{n:'customer_id',l:'Customer',t:'select',o:O(cu)},{n:'carrier_id',l:'Carrier',t:'select',o:O(ca)},{n:'origin_id',l:'Origin',t:'select',o:O(lo)},{n:'destination_id',l:'Destination',t:'select',o:O(lo),v:(lo.json.data[1]||{}).id},{n:'cargo_type',l:'Cargo type'},{n:'weight_kg',l:'Weight (kg)',t:'number'},{n:'volume_m3',l:'Volume (m³)',t:'number'},{n:'cargo_value',l:'Cargo value (optional)',t:'number'},{n:'currency',l:'Currency (needed with a value)',t:'select',o:[['','–'],...(cur.json.currencies||[]).map(c=>[c,c])],v:''},{n:'item_description',l:'First item (optional)'},{n:'item_quantity',l:'Item quantity',t:'number',v:1},{n:'expected_departure',l:'Expected departure',t:'datetime-local',v:loc(Date.now()+864e5)},{n:'expected_arrival',l:'Expected arrival',t:'datetime-local',v:loc(Date.now()+15*864e5)}],b=>{
   const body={...b,expected_departure:iso(b.expected_departure),expected_arrival:iso(b.expected_arrival)};
   if(b.item_description)body.items=[{description:b.item_description,quantity:+b.item_quantity||1,weight_kg:+b.weight_kg||0}];
   delete body.item_description;delete body.item_quantity;return api('POST','/shipments',body)});
 }
 else if(a==='addev'){
  const lo=await api('GET','/locations'),nx=STAT[STAT.indexOf(t.dataset.st)+1];
  dlg('Add tracking event',[{n:'event_type',l:'Event type',t:'select',o:[...(nx?[[nx,nx+' (next status)']]:[]),['UPDATE','UPDATE (position only)']]},{n:'occurred_at',l:'Time (leave empty for now)',t:'datetime-local'},{n:'location_id',l:'Location',t:'select',o:[['','– none (use coordinates) –'],...(lo.json.data||[]).map(i=>[i.id,i.name])]},{n:'latitude',l:'Latitude (if no location)',t:'number'},{n:'longitude',l:'Longitude (if no location)',t:'number'},{n:'estimated_arrival',l:'New ETA (optional)',t:'datetime-local'},{n:'description',l:'Description'}],
   b=>api('POST',`/shipments/${id}/tracking`,{...b,occurred_at:b.occurred_at?iso(b.occurred_at):new Date().toISOString(),...(b.estimated_arrival?{estimated_arrival:iso(b.estimated_arrival)}:{})}));
 }
 else if(a==='exc')dlg('Report exception',[{n:'type',l:'Type',t:'select',o:EXT.map(x=>[x,x.replace(/_/g,' ')])},{n:'severity',l:'Severity',t:'select',o:['LOW','MEDIUM','HIGH'].map(x=>[x,x])},{n:'description',l:'Description',t:'area'}],b=>api('POST',`/shipments/${id}/exceptions`,b));
 else if(a==='eta')dlg('Update estimated arrival',[{n:'estimated_arrival',l:'Estimated arrival',t:'datetime-local',v:loc(new Date(t.dataset.eta))}],b=>api('PATCH','/shipments/'+id,{estimated_arrival:iso(b.estimated_arrival)}));
 else if(a==='exs'){const r=await api('PATCH','/exceptions/'+id,{status:t.dataset.s});toast(r.status===200?'Exception updated':(r.json.errors?.status?.[0]||r.json.message));route()}
 else if(a==='del'){if(confirm('Delete this shipment and its history?')){const r=await api('DELETE','/shipments/'+id);toast(r.status===204?'Shipment deleted':r.json.message);location.hash='shipments';route()}}
 else if(a==='addcar')dlg('Add carrier',[{n:'name',l:'Name'},{n:'code',l:'Code'}],b=>api('POST','/carriers',b));
 else if(a==='addloc'){
  dlg('Add location',[{n:'name',l:'Name'},{n:'country',l:'Country code (2 letters)'},{n:'latitude',l:'Latitude',t:'number'},{n:'longitude',l:'Longitude',t:'number'}],b=>api('POST','/locations',b));
  const d=document.querySelector('dialog:last-of-type'),nl=d?.querySelector('input[name="name"]')?.parentElement;
  if(nl){
   const gb=document.createElement('button');gb.type='button';gb.className='b2 sm';gb.textContent='Lookup coordinates (Geocoding API)';gb.style.marginTop='6px';
   gb.onclick=async()=>{
    const q=d.querySelector('input[name="name"]').value.trim();if(q.length<2){toast('Enter location name first');return}
    gb.disabled=true;gb.textContent='Looking up…';
    const r=await api('GET','/geocode?q='+encodeURIComponent(q));gb.disabled=false;gb.textContent='Lookup coordinates (Geocoding API)';
    if(r.status===200&&r.json.data?.length){const p=r.json.data[0];d.querySelector('input[name="country"]').value=p.country_code||'';d.querySelector('input[name="latitude"]').value=p.latitude??'';d.querySelector('input[name="longitude"]').value=p.longitude??'';toast(`Found: ${p.name}, ${p.country_code}`)}
    else toast(r.json.message||'Location not found');
   };
   nl.appendChild(gb);
  }
 }
 else if(a==='addusr')dlg('Add user',[{n:'name',l:'Name'},{n:'email',l:'Email',t:'email'},{n:'password',l:'Password (min 8 chars)',t:'password'},{n:'role',l:'Role',t:'select',o:[['customer','Customer'],['operator','Operator'],['admin','Administrator']]}],b=>api('POST','/users',b));
 else if(a==='edusr')dlg('Edit user',[{n:'name',l:'Name',v:t.dataset.n},{n:'role',l:'Role',t:'select',v:t.dataset.r,o:[['customer','Customer'],['operator','Operator'],['admin','Administrator']]}],b=>api('PATCH','/users/'+id,b));
 else if(a==='delusr'){if(confirm('Delete this user?')){const r=await api('DELETE','/users/'+id);toast(r.status===204?'User deleted':r.json.message);route()}}
});
window.addEventListener('hashchange',route);route();
