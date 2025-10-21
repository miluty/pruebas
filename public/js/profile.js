async function loadProfile(){
  try {
    const me = await apiGet('me');
    const p = me.profile || {};
    const box = document.getElementById('profileBox');
    const avatar = p.avatar_path ? p.avatar_path : './img/avatar.svg';
    box.innerHTML = `
      <div style="display:flex; gap:14px; align-items:center">
        <img src="${avatar}" alt="avatar" style="width:64px; height:64px; border-radius:14px; border:1px solid rgba(148,163,184,.2)">
        <div>
          <b>${me.user.name}</b><br>
          <small class="sub">${me.user.email}</small><br>
          <small>Rating: ★ ${Number(p.rating_avg||0).toFixed(2)} (${p.rating_count||0})</small>
        </div>
      </div>
    `;
    document.getElementById('bio').value = p.bio || '';
    document.getElementById('skills').value = p.skills || '';
    document.getElementById('location').value = p.location || '';
  } catch (e) {
    location.href = './login.html';
  }
}
loadProfile();

document.getElementById('avatarForm').addEventListener('submit', async (ev) => {
  ev.preventDefault();
  try {
    const inp = document.getElementById('avatar');
    if (!inp.files || !inp.files.length) return showMsg('pmsg','Selecciona una imagen', true);
    const fd = new FormData();
    fd.append('avatar', inp.files[0]);
    await apiFetch('me/avatar', { method: 'POST', body: fd, headers: {} });
    showMsg('pmsg', 'Avatar actualizado');
    loadProfile();
  } catch(e) {
    showMsg('pmsg', e.error || 'No se pudo subir el avatar', true);
  }
});

async function saveProfile(){
  try{
    const bio = document.getElementById('bio').value;
    const skills = document.getElementById('skills').value;
    const location = document.getElementById('location').value;
    await apiPost('me/profile', {bio, skills, location});
    showMsg('pmsg', 'Perfil actualizado');
  }catch(e){
    showMsg('pmsg', e.error || 'No se pudo guardar', true);
  }
}
