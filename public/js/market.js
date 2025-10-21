async function search() {
  const q = document.getElementById('q').value.trim();
  const cat = document.getElementById('cat').value.trim();
  await loadServices({qtext:q, category:cat});
}

async function loadServices(params = {}) {
  const url = new URLSearchParams(params).toString();
  const data = await apiGet('services' + (url ? '&' + url : ''));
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
