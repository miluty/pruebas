const API_BASE = (function() {
  const here = window.location.pathname;
  if (here.includes('/public/')) return '../api/index.php';
  return './api/index.php';
})();

function showMsg(id, text, isError = false) {
  const el = document.getElementById(id);
  if (!el) return;
  el.classList.remove('hidden');
  el.className = 'alert ' + (isError ? 'error' : 'success');
  el.textContent = text;
  setTimeout(() => el.classList.add('hidden'), 3500);
}

async function ensureCsrf() {
  if (!localStorage.getItem('csrf')) {
    const r = await fetch(`${API_BASE}?q=csrf`);
    const data = await r.json();
    localStorage.setItem('csrf', data.csrf);
  }
}

async function apiFetch(pathWithQuery, options = {}) {
  await ensureCsrf();
  const headers = options.headers ? {...options.headers} : {};
  const method = (options.method || 'GET').toUpperCase();
  let body = options.body;
  if (method !== 'GET') {
    headers['X-CSRF-Token'] = localStorage.getItem('csrf') || '';
  }
  if (!(body instanceof FormData)) {
    headers['Content-Type'] = headers['Content-Type'] || 'application/json';
    body = method === 'GET' ? undefined : JSON.stringify(options.body || {});
  }
  const res = await fetch(`${API_BASE}?q=${encodeURIComponent(pathWithQuery)}`, {
    method, headers, body, credentials: 'same-origin'
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) throw data;
  return data;
}
function apiGet(path)  { return apiFetch(path, { method: 'GET' }); }
function apiPost(path, body) { return apiFetch(path, { method: 'POST', body }); }
function fiatToQ(fiat){ return Number(fiat) / 10000; }
function qToFiat(q){ return Number(q) * 10000; }
