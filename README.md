# Quetzales ULTIMATE — Railway + Neon (PostgreSQL)

**Listo para producción con Railway (Docker) y base de datos en Neon**. Incluye UI profesional (temas y animaciones), servicios con galería, mensajería, **escrow**, billetera (recarga/transferencia/retiro simulados), calificaciones, notificaciones, **admin + analytics** y exportación CSV.

## 1) Variables de entorno
Usa `DATABASE_URL` (estilo Neon):
```
postgresql://USER:PASSWORD@HOST/DB?sslmode=require
```
Ejemplo (no pegar credenciales reales en el repo):
```
DATABASE_URL=postgresql://...@ep-xxx.us-east-1.aws.neon.tech/neondb?sslmode=require
RATE_FIAT_PER_Q=10000
COOKIE_SECURE=1    # En producción
```

## 2) Deploy en Railway
1. Conecta tu repo (GitHub) a Railway.
2. Railway detectará el `Dockerfile` (Apache/PHP 8.2 en **8080**).
3. En **Settings → Variables**, añade:
   - `DATABASE_URL` (tu cadena de Neon)
   - `RATE_FIAT_PER_Q=10000`
   - `COOKIE_SECURE=1`
4. Deploy → abrir `/api/index.php?q=install` para crear tablas y datos demo.
5. Frontend: `/public/index.html`

## 3) Local con Docker
```
docker compose up --build
```
- App: `http://localhost:8080/public/index.html`
- Instalar BD: `http://localhost:8080/api/index.php?q=install`

## 4) Endpoints extra
- `GET api/index.php?q=health` → healthcheck del contenedor (incluye driver)
- `GET api/index.php?q=reports/wallet_csv` → exporta CSV de movimientos

## 5) Notas técnicas
- El backend soporta **PostgreSQL (Neon)** y **MySQL** (local). Detecta `DATABASE_URL` o las variables `DB_*`.
- En PostgreSQL se usa `INSERT ... RETURNING id`. En MySQL, `lastInsertId()`.
- Cambios de estado de **escrow** actualizan `updated_at=NOW()`.

## 6) Seguridad
- CSRF en todos los POST y sesiones configuradas para HTTPS en prod.
- `uploads/` con `.htaccess` para deshabilitar ejecución.
- **No subas** tu `DATABASE_URL` real al repo público. Usa Railway → Variables.

¡Listo! 🚀
