let lastCreatedServiceId = null;

async function createService(){
  const title = document.getElementById('sTitle').value.trim();
  const description = document.getElementById('sDesc').value.trim();
  const category = document.getElementById('sCat').value.trim();
  const location = document.getElementById('sLoc').value.trim();
  const price = parseFloat(document.getElementById('sPrice').value);
  if (!title || !description || !(price>0)) return showMsg('svcMsg','Completa título, descripción y precio > 0', true);
  try{
    const r = await apiPost('services', {title, description, category, location, price});
    lastCreatedServiceId = r.id;
    showMsg('svcMsg', 'Servicio publicado (ID '+r.id+'). Ahora puedes subir imágenes.');
    document.getElementById('sTitle').value='';
    document.getElementById('sDesc').value='';
    document.getElementById('sCat').value='';
    document.getElementById('sLoc').value='';
    document.getElementById('sPrice').value='';
    await loadServices();
  }catch(e){
    showMsg('svcMsg', e.error || 'No se pudo publicar', true);
  }
}

async function uploadImages(){
  try{
    if (!lastCreatedServiceId) return showMsg('svcMsg','Primero crea el servicio', true);
    const files = document.getElementById('sImg').files;
    if (!files.length) return showMsg('svcMsg','Elige una o más imágenes', true);
    for(const f of files){
      const fd = new FormData();
      fd.append('service_id', lastCreatedServiceId);
      fd.append('image', f);
      await apiFetch('services/upload_image', { method: 'POST', body: fd, headers: {} });
    }
    showMsg('svcMsg','Imágenes subidas');
    document.getElementById('sImg').value='';
  }catch(e){ showMsg('svcMsg', e.error || 'No se pudieron subir las imágenes', true); }
}

async function loadServices(){
  const q = document.getElementById('q').value.trim();
  const pmin = document.getElementById('pmin').value;
  const pmax = document.getElementById('pmax').value;
  const params = new URLSearchParams();
  if (q) params.append('qtext', q);
  if (pmin) params.append('pmin', pmin);
  if (pmax) params.append('pmax', pmax);
  const data = await apiGet('services' + (params.toString() ? '&' + params.toString() : ''));
  const grid = document.getElementById('services');
  grid.innerHTML = '';
  data.items.forEach(s => {
    const div = document.createElement('div');
    div.className = 'card fadeInUp';
    div.innerHTML = `
      <div class="chip">${s.category || 'General'}</div>
      <h3>${s.title}</h3>
      <p>${s.description.substring(0,160)}${s.description.length>160?'…':''}</p>
      <div class="two">
        <span class="price">Q ${Number(s.price).toFixed(2)}</span>
        <span class="stars">★ ${Number(s.rating_avg).toFixed(1)} (${s.rating_count})</span>
      </div>
      <div class="section">
        <a class="btn" href="./service.html?id=${s.id}">Ver</a>
        <span style="color:var(--muted)">por ${s.seller}</span>
      </div>
    `;
    grid.appendChild(div);
  });
}
loadServices();
