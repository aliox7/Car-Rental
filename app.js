const API='api.php?action=';
let offices=[], cars=[], currentUser=null, lastReportRows=[];
const $=id=>document.getElementById(id);
const val=id=>$(id)?.value?.trim()||'';
async function api(action, payload=null){
  const options=payload===null?{credentials:'same-origin'}:{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(payload),credentials:'same-origin'};
  const response=await fetch(API+encodeURIComponent(action),options);
  let result; try{result=await response.json()}catch(e){throw new Error('The server did not return JSON. Check PHP errors and the endpoint URL.')}
  if(!response.ok||result.success===false)throw new Error(result.message||'Request failed.');
  return result;
}
function showNotice(id,message,type='success'){const el=$(id);if(!el)return;el.textContent=message;el.className='notice show '+type;setTimeout(()=>el.classList.remove('show'),5500)}
function showView(name){
 document.querySelectorAll('.view').forEach(v=>v.classList.remove('active'));
 $('view-'+name).classList.add('active');
 document.querySelectorAll('.nav-btn[data-view]').forEach(b=>b.classList.toggle('active',b.dataset.view===name));
 const titles={dashboard:['WELCOME TO VELORA','Find your next ride.'],fleet:['THE VELORA FLEET','Explore cars'],reservations:['YOUR BOOKINGS','My reservations'], 'fleet-admin':['FLEET OPERATIONS','Fleet management'],reports:['INSIGHTS & OPERATIONS','Management reports'],account:['YOUR VELORA ACCOUNT','Sign in or create an account']};
 $('crumb').textContent=titles[name][0];$('pageTitle').textContent=titles[name][1];
 if(name==='fleet')loadCars('fleetCars');if(name==='reservations')loadReservations();if(name==='fleet-admin')loadAdminCars();
 window.scrollTo({top:0,behavior:'smooth'});
}
document.querySelectorAll('.nav-btn[data-view]').forEach(b=>b.addEventListener('click',()=>showView(b.dataset.view)));
function authTab(tab){$('loginForm').classList.toggle('hidden',tab!=='login');$('registerForm').classList.toggle('hidden',tab!=='register');$('tabLogin').classList.toggle('active',tab==='login');$('tabRegister').classList.toggle('active',tab==='register');$('authNotice').classList.remove('show')}
function statusTag(s){return `<span class="status status-${String(s).replaceAll(' ','_')}">${String(s).replaceAll('_',' ')}</span>`}
function carCard(c){const available=c.status==='active';return `<article class="car-card"><div class="car-visual">🚙</div><div class="car-info"><h3 class="car-title">${esc(c.brand)} ${esc(c.model_name)}</h3><div class="car-sub">${esc(c.year)} · ${esc(c.color||'—')} · ${esc(c.plate_id)}</div><div class="tags"><span class="tag">${esc(c.body_type)}</span><span class="tag">${esc(c.transmission)}</span><span class="tag">${esc(c.fuel_type)}</span><span class="tag">${esc(c.seats)} seats</span><span class="tag">${esc(c.city)}</span></div><div class="price-row"><div class="price">${money(c.daily_rate)} <small>/ day</small></div><button class="btn ${available?'btn-primary':'btn-outline'}" ${available?'':'disabled'} onclick="openBooking(${Number(c.car_id)})">${available?'Reserve':'Unavailable'}</button></div></div></article>`}
function esc(x){return String(x??'').replace(/[&<>"']/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]))}
function money(x){return Number(x||0).toLocaleString('en-EG',{maximumFractionDigits:2})+' EGP'}
async function init(){
 try{
  const [o,m,c]=await Promise.all([api('offices'),api('models'),api('cars')]);offices=o.data||[];cars=c.data||[];
  $('statCars').textContent=cars.length;$('statAvailable').textContent=cars.filter(x=>x.status==='active').length;$('statOffices').textContent=offices.length;$('statModels').textContent=m.data.length;
  fillOfficeOptions();renderCars('featuredCars',cars.slice(0,3));renderCars('fleetCars',cars);loadAdminCars();
 }catch(e){$('featuredCars').innerHTML=`<div class="empty"><b>Could not load the fleet</b>${esc(e.message)}</div>`}
 try{const r=await api('me');currentUser=r.customer;setUser()}catch(e){}
}
function fillOfficeOptions(){
 const opts=offices.map(o=>`<option value="${o.office_id}">${esc(o.name)} · ${esc(o.city)}</option>`).join('');
 $('homeCity').innerHTML='<option value="">All locations</option>'+[...new Set(offices.map(o=>o.city))].map(c=>`<option>${esc(c)}</option>`).join('');
 $('fCity').innerHTML='<option value="">All cities</option>'+[...new Set(offices.map(o=>o.city))].map(c=>`<option>${esc(c)}</option>`).join('');
 $('addOffice').innerHTML=opts;
}
function renderCars(target,rows){$(target).innerHTML=rows.length?rows.map(carCard).join(''):'<div class="empty"><b>No cars found</b>Try changing your search filters.</div>'}
async function loadCars(target='fleetCars'){
 const p={brand:val('fBrand'),model_name:val('fModel'),city:val('fCity'),body_type:val('fBody'),transmission:val('fTransmission'),fuel_type:val('fFuel'),seats:val('fSeats'),status:val('fStatus'),min_rate:val('fMinRate'),max_rate:val('fMaxRate'),start_date:val('fStart'),end_date:val('fEnd')};
 Object.keys(p).forEach(k=>{if(p[k]==='')delete p[k]});
 try{const r=await api('cars',p);cars=r.data||[];renderCars(target,cars);$('carCount').textContent=`${cars.length} vehicle(s) found`; }catch(e){$(target).innerHTML=`<div class="empty">${esc(e.message)}</div>`}
}
function clearCarFilters(){['fBrand','fModel','fCity','fBody','fTransmission','fFuel','fSeats','fStatus','fMinRate','fMaxRate','fStart','fEnd'].forEach(id=>$(id).value='');loadCars()}
function homeSearch(){showView('fleet');$('fCity').value=val('homeCity');$('fBody').value=val('homeBody');$('fTransmission').value=val('homeTransmission');loadCars()}
function openBooking(carId){
 if(!currentUser){showView('account');showNotice('authNotice','Please sign in or create an account before making a reservation.','error');return}
 const car=cars.find(x=>Number(x.car_id)===Number(carId));if(!car){alert('Vehicle details are unavailable.');return}
 const pickupOptions=offices.map(o=>`<option value="${o.office_id}" ${Number(o.office_id)===Number(car.office_id)?'selected':''}>${esc(o.name)}</option>`).join('');
 const overlay=document.createElement('div');overlay.id='bookingOverlay';overlay.style='position:fixed;inset:0;background:#102b32a8;z-index:20;display:grid;place-items:center;padding:18px';
 overlay.innerHTML=`<div style="background:#fff;border-radius:18px;padding:25px;width:min(500px,100%);max-height:90vh;overflow:auto"><div style="display:flex;justify-content:space-between;align-items:center"><h3 style="font:800 19px Manrope;margin:0">Reserve ${esc(car.brand)} ${esc(car.model_name)}</h3><button class="btn btn-outline" onclick="$('bookingOverlay').remove()">✕</button></div><p class="muted" style="font-size:12px">${esc(car.plate_id)} · ${money(car.daily_rate)} per day</p><form id="bookingForm" class="stack"><div class="field"><label>Pickup office</label><select name="pickup_office_id" required>${pickupOptions}</select></div><div class="field"><label>Return office</label><select name="return_office_id" required>${pickupOptions}</select></div><div class="form-grid"><div class="field"><label>Start date</label><input name="start_date" type="date" min="${new Date().toISOString().slice(0,10)}" required></div><div class="field"><label>End date</label><input name="end_date" type="date" min="${new Date().toISOString().slice(0,10)}" required></div></div><div class="notice" id="bookingNotice"></div><button class="btn btn-primary">Confirm reservation</button></form></div>`;
 document.body.appendChild(overlay);
 $('bookingForm').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));d.car_id=carId;try{const r=await api('create_reservation',d);showNotice('bookingNotice',`Reservation #${r.reservation_id} created. Estimated total: ${money(r.total_amount)}.`);setTimeout(()=>{overlay.remove();showView('reservations')},1300)}catch(err){showNotice('bookingNotice',err.message,'error')}};
}
async function loadReservations(){
 if(!currentUser){$('myReservations').innerHTML='<tr><td colspan="7" class="muted">Sign in to view your reservations.</td></tr>';return}
 try{const r=await api('my_reservations');$('myReservations').innerHTML=r.data.length?r.data.map(x=>`<tr><td>#${x.reservation_id}</td><td>${esc(x.brand)} ${esc(x.model_name)}<br><span class="muted">${esc(x.plate_id)}</span></td><td>${esc(x.start_date)}<br>to ${esc(x.end_date)}</td><td>${esc(x.pickup_office)}<br>→ ${esc(x.return_office)}</td><td>${money(x.total_amount)}</td><td>${statusTag(x.status)}</td><td>${x.status==='reserved'?`<button class="btn btn-soft" onclick="reservationAction('pickup',${x.reservation_id})">Pickup</button> <button class="btn btn-danger" onclick="reservationAction('cancel_reservation',${x.reservation_id})">Cancel</button>`:''}${x.status==='picked_up'?`<button class="btn btn-soft" onclick="reservationAction('return_car',${x.reservation_id})">Return</button>`:''}<button class="btn btn-outline" onclick="paymentFor(${x.reservation_id},${Number(x.total_amount)})">Pay</button></td></tr>`).join(''):'<tr><td colspan="7" class="muted">No reservations yet. Explore the fleet to book your first car.</td></tr>'}catch(e){$('myReservations').innerHTML=`<tr><td colspan="7">${esc(e.message)}</td></tr>`}
}
async function reservationAction(action,id){if(!confirm('Are you sure you want to continue?'))return;try{await api(action,{reservation_id:id});await loadReservations();await init()}catch(e){alert(e.message)}}
async function paymentFor(id,amount){const method=prompt('Payment method: cash, card, or online','card');if(!method)return;try{const r=await api('add_payment',{reservation_id:id,amount,method:method.toLowerCase()});alert(r.message);loadReservations()}catch(e){alert(e.message)}}
async function loadAdminCars(){
 try{const r=await api('cars');cars=r.data||[];$('statusCar').innerHTML=cars.map(c=>`<option value="${c.car_id}">${esc(c.plate_id)} · ${esc(c.brand)} ${esc(c.model_name)} (${c.status})</option>`).join('');$('adminCars').innerHTML=cars.map(c=>`<tr><td>${esc(c.plate_id)}</td><td>${esc(c.brand)} ${esc(c.model_name)}</td><td>${esc(c.city)}</td><td>${statusTag(c.status)}</td></tr>`).join('')||'<tr><td colspan="4">No cars.</td></tr>'}catch(e){}
}
$('addCarForm').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));try{await api('add_car',d);e.target.reset();showNotice('addCarNotice','Vehicle registered successfully.');await init()}catch(err){showNotice('addCarNotice',err.message,'error')}};
$('statusForm').onsubmit=async e=>{e.preventDefault();const d=Object.fromEntries(new FormData(e.target));try{await api('update_car_status',d);showNotice('statusNotice','Vehicle status updated.');await init()}catch(err){showNotice('statusNotice',err.message,'error')}};
$('loginForm').onsubmit=async e=>{e.preventDefault();try{const r=await api('login',Object.fromEntries(new FormData(e.target)));currentUser=r.customer;setUser();showNotice('authNotice','Signed in successfully.');setTimeout(()=>showView('dashboard'),700)}catch(err){showNotice('authNotice',err.message,'error')}};
$('registerForm').onsubmit=async e=>{e.preventDefault();try{await api('register',Object.fromEntries(new FormData(e.target)));showNotice('authNotice','Account created. You can now sign in.');e.target.reset();authTab('login')}catch(err){showNotice('authNotice',err.message,'error')}};
function setUser(){if(currentUser){$('userPill').classList.remove('hidden');$('headerSignIn').classList.add('hidden');$('logoutBtn').classList.remove('hidden');$('userName').textContent=currentUser.first_name+' '+currentUser.last_name;$('avatar').textContent=(currentUser.first_name||'U')[0].toUpperCase()}else{$('userPill').classList.add('hidden');$('headerSignIn').classList.remove('hidden');$('logoutBtn').classList.add('hidden')}}
$('logoutBtn').onclick=async()=>{try{await api('logout');currentUser=null;setUser();showView('dashboard')}catch(e){alert(e.message)}};
async function runReport(action,p,target){
 if(Object.values(p).some(v=>!v)){alert('Please complete the required report fields.');return}
 try{const r=await api(action,p);lastReportRows=r.data||[];$('reportOutput').classList.remove('hidden');$('reportTitle').textContent=({report_reservations_period:'Reservations by period',report_car_status_date:'Car status on selected date',report_customer_reservations:'Customer reservations',report_daily_payments:'Daily payments'})[action];$('reportMeta').textContent=`${lastReportRows.length} row(s) returned`;$('reportTable').innerHTML=tableFromRows(lastReportRows);$('reportOutput').scrollIntoView({behavior:'smooth',block:'start'})}catch(e){alert(e.message)}
}
function tableFromRows(rows){if(!rows.length)return '<div class="empty">No records found for the selected criteria.</div>';const keys=Object.keys(rows[0]);return `<table class="data-table"><thead><tr>${keys.map(k=>`<th>${esc(k.replaceAll('_',' '))}</th>`).join('')}</tr></thead><tbody>${rows.map(row=>`<tr>${keys.map(k=>`<td>${esc(row[k]??'—')}</td>`).join('')}</tr>`).join('')}</tbody></table>`}
function exportTable(){if(!lastReportRows.length)return;const keys=Object.keys(lastReportRows[0]);const csv=[keys.join(','),...lastReportRows.map(r=>keys.map(k=>'"'+String(r[k]??'').replaceAll('"','""')+'"').join(','))].join('\n');const a=document.createElement('a');a.href=URL.createObjectURL(new Blob([csv],{type:'text/csv;charset=utf-8'}));a.download='velora-report.csv';a.click();URL.revokeObjectURL(a.href)}
init();
