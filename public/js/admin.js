async function loadMetrics(){
  try{
    const data = await apiGet('admin/metrics');
    const m = data.metrics;
    const host = document.getElementById('metrics');
    host.innerHTML = `
      <div class="grid">
        <div class="card"><b>Usuarios</b><div style="font-size:22px">${m.users}</div></div>
        <div class="card"><b>Servicios</b><div style="font-size:22px">${m.services}</div></div>
        <div class="card"><b>Escrows en hold</b><div style="font-size:22px">${m.escrows_hold}</div></div>
        <div class="card"><b>Escrows liberados</b><div style="font-size:22px">${m.escrows_released}</div></div>
        <div class="card"><b>Volumen Q</b><div style="font-size:22px">Q ${Number(m.volume_q).toFixed(2)}</div></div>
      </div>`;
    const ctx = document.getElementById('chart');
    const labels = m.top_categories.map(r => r.category || 'General');
    const dataSet = m.top_categories.map(r => r.cnt);
    new Chart(ctx, { type:'bar', data:{ labels, datasets:[{ label:'Servicios por categoría', data:dataSet }] }, options:{ plugins:{legend:{display:false}}, scales:{ y:{ beginAtZero:true } } } });
  }catch(e){
    document.getElementById('metrics').innerHTML = `<div class="alert error">No autorizado. Debes ser admin.</div>`;
  }
}
async function loadDisputes(){
  try {
    const data = await apiGet('admin/disputes');
    const host = document.getElementById('disputes');
    host.innerHTML = '';
    if (!data.items.length) { host.innerHTML = '<p class="sub">Sin disputas abiertas.</p>'; return; }
    data.items.forEach(d => {
      const el = document.createElement('div');
      el.className = 'card';
      el.innerHTML = `
        <b>Disputa #${d.id}</b> — Escrow #${d.escrow_id}<br>
        <small class="sub">Motivo: ${d.reason}</small><br>
        <div class="two">
          <button class="btn ok" onclick="resolve(${d.id}, 'release')">Liberar</button>
          <button class="btn danger" onclick="resolve(${d.id}, 'refund')">Reembolsar</button>
          <button class="btn secondary" onclick="resolve(${d.id}, 'dismiss')">Descartar</button>
        </div>`;
      host.appendChild(el);
    });
  } catch(e) {
    document.getElementById('disputes').innerHTML = `<div class="alert error">No autorizado.</div>`;
  }
}
async function resolve(dispute_id, action){
  try{ await apiPost('admin/resolve_dispute', {dispute_id, action}); loadDisputes(); }catch(e){ alert(e.error || 'No se pudo resolver'); }
}
loadMetrics();
loadDisputes();
