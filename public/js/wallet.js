async function refreshBalance(){
  const me = await apiGet('me');
  document.getElementById('balance').textContent = Number(me.wallet.balance).toFixed(2);
}
async function loadMovs(){
  const data = await apiGet('wallet/history');
  const host = document.getElementById('movs');
  host.innerHTML = '';
  if (!data.items.length) { host.innerHTML = '<p class="sub">Sin movimientos.</p>'; return; }
  data.items.forEach(m => {
    const d = document.createElement('div');
    d.className = 'card';
    d.innerHTML = `<b>${m.type}</b> — Q ${Number(m.amount).toFixed(2)}<br><small class="sub">${m.description||''}</small><br><small>${new Date(m.created_at).toLocaleString()}</small>`;
    host.appendChild(d);
  });
}
async function topupFiat(){
  const fiat = parseFloat(document.getElementById('topupFiat').value);
  if (!(fiat >= 10000)) return showMsg('wmsg','Ingresa un monto en $ (mín 10.000)', true);
  try {
    await apiPost('wallet/topup', { fiat_amount: fiat });
    showMsg('wmsg', 'Recarga aplicada');
    document.getElementById('topupFiat').value='';
    refreshBalance(); loadMovs();
  } catch(e) { showMsg('wmsg', e.error || 'No se pudo recargar', true); }
}
async function transfer(){
  const email = document.getElementById('toEmail').value.trim().toLowerCase();
  const q = parseFloat(document.getElementById('qAmount').value);
  if (!email || !(q>0)) return showMsg('wmsg', 'Datos inválidos', true);
  try{
    await apiPost('wallet/transfer', { to_email: email, q_amount: q });
    showMsg('wmsg', 'Transferencia enviada');
    document.getElementById('toEmail').value=''; document.getElementById('qAmount').value='';
    refreshBalance(); loadMovs();
  }catch(e){ showMsg('wmsg', e.error || 'No se pudo transferir', true); }
}
async function withdraw(){
  const fiat = parseFloat(document.getElementById('wdFiat').value);
  if (!(fiat >= 10000)) return showMsg('wmsg','Ingresa monto en $ válido', true);
  try {
    await apiPost('wallet/withdraw', { fiat_amount: fiat });
    showMsg('wmsg', 'Solicitud de retiro registrada (simulada)');
    document.getElementById('wdFiat').value='';
    refreshBalance(); loadMovs();
  } catch(e) { showMsg('wmsg', e.error || 'No se pudo retirar', true); }
}
refreshBalance();
loadMovs();
