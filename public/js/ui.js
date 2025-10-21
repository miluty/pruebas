(async function initUI(){
  try {
    const me = await apiGet('me');
    const loginLink = document.getElementById('loginLink');
    const logoutLink = document.getElementById('logoutLink');
    if (loginLink) loginLink.classList.add('hidden');
    if (logoutLink) logoutLink.classList.remove('hidden');
    const adminLink = document.getElementById('adminLink');
    if (adminLink && me.user.role === 'admin') adminLink.classList.remove('hidden');
    const meBox = document.getElementById('meBox');
    if (meBox) {
      meBox.innerHTML = `<b>${me.user.name}</b> — Q ${Number(me.wallet.balance).toFixed(2)}<br><small>${me.user.email}</small>`;
    }
    const logout = document.getElementById('logoutLink');
    if (logout) logout.addEventListener('click', async (ev) => {
      ev.preventDefault();
      await apiPost('auth/logout', {});
      location.href = './index.html';
    });
  } catch (e) {}
  const theme = localStorage.getItem('theme') || 'ocean';
  setTheme(theme);
})();

function setTheme(name){
  localStorage.setItem('theme', name);
  const root = document.documentElement;
  if (name === 'ocean'){
    root.style.setProperty('--brand1', '#7c3aed');
    root.style.setProperty('--brand2', '#22d3ee');
    root.style.setProperty('--accent', '#10b981');
  } else if (name === 'sunset'){
    root.style.setProperty('--brand1', '#ec4899');
    root.style.setProperty('--brand2', '#f59e0b');
    root.style.setProperty('--accent', '#fb7185');
  } else if (name === 'emerald'){
    root.style.setProperty('--brand1', '#059669');
    root.style.setProperty('--brand2', '#34d399');
    root.style.setProperty('--accent', '#10b981');
  } else if (name === 'obsidian'){
    root.style.setProperty('--brand1', '#1f2937');
    root.style.setProperty('--brand2', '#475569');
    root.style.setProperty('--accent', '#64748b');
  }
}
