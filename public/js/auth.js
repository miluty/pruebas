async function login(){
  try{
    const email = document.getElementById('email').value.trim().toLowerCase();
    const password = document.getElementById('password').value;
    if (!email || !password) return showMsg('msg','Completa todos los campos', true);
    const res = await apiPost('auth/login', { email, password });
    showMsg('msg','Inicio correcto'); setTimeout(() => location.href='./index.html', 400);
  }catch(e){ showMsg('msg', e.error || 'No se pudo iniciar sesión', true); }
}
async function registerUser(){
  try{
    const name = document.getElementById('name').value.trim();
    const email = document.getElementById('email').value.trim().toLowerCase();
    const password = document.getElementById('password').value;
    if (!name || !email || !password) return showMsg('msg','Completa todos los campos', true);
    if (password.length < 8 || !/[A-Za-z]/.test(password) || !/[0-9]/.test(password)) {
      return showMsg('msg','La contraseña debe tener al menos 8 caracteres con letras y números', true);
    }
    await apiPost('auth/register', { name, email, password });
    showMsg('msg','Cuenta creada. Redirigiendo…'); setTimeout(() => location.href='./index.html', 500);
  }catch(e){ showMsg('msg', e.error || 'No se pudo registrar', true); }
}
