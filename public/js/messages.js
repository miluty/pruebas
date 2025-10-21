let currentConv = null;

async function loadConvs(){
  try{
    const data = await apiGet('conversations');
    const host = document.getElementById('convList');
    host.innerHTML = '';
    if (!data.items.length) {
      host.innerHTML = '<p class="sub">No tienes conversaciones aún.</p>';
      return;
    }
    data.items.forEach(c => {
      const d = document.createElement('div');
      d.className = 'card';
      d.innerHTML = `<b>${c.title}</b><br><small>${c.buyer} ↔ ${c.seller}</small><br>
                     <button class="btn secondary" onclick="openConv(${c.id})">Abrir</button>`;
      host.appendChild(d);
    });
    const params = new URLSearchParams(location.search);
    const premade = params.get('conv_id');
    if (premade) openConv(Number(premade));
  }catch(e){
    location.href='./login.html';
  }
}
async function openConv(id){
  currentConv = id;
  const data = await apiGet('messages/' + id);
  const host = document.getElementById('msgList');
  host.innerHTML='';
  data.items.forEach(m => {
    const d = document.createElement('div');
    d.className = 'card';
    d.style.background = 'rgba(255,255,255,.04)';
    d.innerHTML = `<b>${m.sender_name}</b><br><div>${m.body}</div><small class="sub">${new Date(m.created_at).toLocaleString()}</small>`;
    host.appendChild(d);
  });
  host.scrollTop = host.scrollHeight;
}
async function sendMsg(){
  const body = document.getElementById('msgInput').value.trim();
  if (!currentConv || !body) return;
  try{
    await apiPost('messages/send', {conv_id: currentConv, body});
    document.getElementById('msgInput').value='';
    openConv(currentConv);
  }catch(e){
    showMsg('mmsg', e.error || 'No se pudo enviar', true);
  }
}
loadConvs();
