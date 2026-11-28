# Guía de Instalación Paso a Paso — Sistema QR IUTECP

Esta guía deja el proyecto funcionando desde cero con **DDEV** (PHP 8.4 + Nginx + MariaDB 11.8 + Adminer).  
No hace falta instalar XAMPP, Apache ni PHP manualmente.

---

## 1. Windows 10 / 11 (Directo en Windows, sin usar terminal Linux / WSL)

Todo se hace directo desde **PowerShell** (o Git Bash) y tu carpeta normal de Windows. Se configura una sola vez:

1. **Instalar Git y Docker Desktop:**
   * Instala [Git for Windows](https://git-scm.com/download/win) *(si no lo tienes aún)*.
   * Descarga e instala [Docker Desktop](https://www.docker.com/products/docker-desktop/). Ábrelo una vez instalado y espera a que diga **Engine running** *(cada vez que trabajes con el proyecto, Docker Desktop debe estar abierto)*.

2. **Instalar DDEV:**  
   Entra a https://ddev.com/download/ y en la sección **WSL2 and Traditional Windows** descarga **Windows Installer (amd64) - Recommended** (`ddev_windows_amd64_installer.*.exe`, o `arm64` si tu PC es ARM).  
   Ejecútalo como cualquier programa normal de Windows y sigue el asistente hasta finalizar *(si te da a elegir entre WSL2 y Traditional Windows, selecciona **Traditional Windows**)*.

3. **Activar certificados locales para HTTPS (cámara QR):**  
   **Cierra esa PowerShell, abre una nueva** y ejecuta una sola vez:
   ```powershell
   mkcert -install
   ```
   *(Si sale una ventana de Windows preguntando si confías en el certificado, dale **Sí**).*

Sigue directo a la **Sección 3**.

---

## 2. Linux (Ubuntu / Debian, Fedora o Arch)

Solo necesitas **Docker** y **DDEV**. Se configura una sola vez:

### Paso 2.1 — Instalar Docker

* **Ubuntu / Debian / Fedora:**
  ```bash
  curl -fsSL https://get.docker.com | sudo sh
  ```
* **Arch Linux:**
  ```bash
  sudo pacman -S --needed docker docker-compose docker-buildx git curl
  ```

Luego ejecuta esto en **cualquiera de las 3 distros** para iniciar Docker y evitar usar `sudo`:
```bash
sudo systemctl enable --now docker
sudo usermod -aG docker "$USER"
```
**Importante:** cierra tu sesión de usuario (o reinicia) y vuelve a entrar antes de seguir.

### Paso 2.2 — Instalar DDEV (el mismo comando en todas)

```bash
curl -fsSL https://ddev.com/install.sh | bash
```
*(En Arch Linux también puedes usar `yay -S ddev-bin` si prefieres).*

---

## 3. Descargar y Arrancar el Proyecto (Igual en Windows y Linux)

1. Abre tu terminal (**PowerShell** o **Git Bash** en Windows, o tu terminal en Linux), ve a donde guardas tus proyectos (por ejemplo `C:\proyectos` en Windows o `~/proyectos` en Linux) y clona la rama `dev`:
   ```bash
   git clone -b dev https://github.com/fernandorodriguezrada/qr_iutecp.git
   cd qr_iutecp
   ```
2. Levanta los contenedores (la primera vez tarda unos minutos descargando PHP 8.4, MariaDB 11.8 y Nginx):
   ```bash
   ddev start
   ```
3. **Crea las tablas de la base de datos** *(obligatorio, MariaDB arranca vacía)*:
   ```bash
   ddev exec php bin/migrate.php
   ```
4. **Carga los datos de prueba** *(carreras, materias y usuarios del 5.º cuatrimestre)*:
   ```bash
   ddev exec php bin/seed.php
   ```

---

## 4. Entrar al Sistema

* **Web (HTTPS recomendado para cámara QR y PWA):** https://qr-iutecp.ddev.site
* **Web (HTTP alternativo):** http://localhost:8080
* **Adminer (ver tablas de la BD):** https://qr-iutecp.ddev.site:9101

**Contraseña de prueba para todos:** `12344321`  
* **Admin:** usuario `admin`
* **Estudiante:** cédula `31853086`
* **Profesor:** cédula `11486263` *(ver más docentes en [README.md](README.md))*

---

## 5. Uso Diario

Cada vez que te sientes a trabajar o probar cambios nuevos *(en Windows con Docker Desktop abierto)*:
```bash
git pull origin dev
ddev start
ddev exec php bin/migrate.php
```
Cuando termines y quieras liberar memoria RAM:
```bash
ddev stop
```

---

## 6. Si algo falla (Solución rápida)

* **`permission denied` con `docker` o `ddev start` (Linux):** te faltó cerrar sesión tras `usermod -aG docker "$USER"`. Cierra sesión y vuelve a entrar.
* **Error de tablas que no existen:** faltó correr `ddev exec php bin/migrate.php`.
* **Docker no conecta (Windows):** abre **Docker Desktop** y espera a que termine de iniciar antes de correr `ddev start`.
* **No se reconoce `ddev` o `mkcert` recién instalado (Windows):** cierra la PowerShell vieja y abre una nueva para que cargue el `PATH`.
* **Puerto `80`, `443` o `8080` ocupado:** detén XAMPP/Apache/Nginx local o corre `ddev poweroff && ddev start`.
* **Aviso de certificado HTTPS en el navegador:** ejecuta `mkcert -install` y reinicia el navegador *(en Linux con Firefox, instala antes `libnss3-tools` en Ubuntu, `nss-tools` en Fedora o `nss` en Arch)*.

---

## 7. Alternativa en Windows sin DDEV (usando XAMPP)

Si tu PC en Windows no soporta Docker Desktop / DDEV y ya tienes **XAMPP**, puedes levantar el proyecto usando **el MySQL y el PHP de XAMPP** sin editar VirtualHosts ni `.htaccess` *(en XAMPP, el `.htaccess` de `public/` fuerza HTTPS y rompe rutas relativas si lo metes directo en `htdocs`)*.

### Paso 7.1 — Saber dónde está instalado XAMPP
Si no recuerdas en qué disco/carpeta quedó XAMPP:
* **Forma visual rápida:** abre el **Panel de Control de XAMPP** y haz clic en el botón **Explorer** *(lado derecho)*; se abrirá directamente la carpeta raíz de XAMPP (por ejemplo `C:\xampp` o `D:\xampp`).
* **O en PowerShell:**
  ```powershell
  Test-Path C:\xampp; Test-Path D:\xampp
  ```
  Si dice `False` en ambos o XAMPP está abierto, busca la ruta exacta con:
  ```powershell
  (Get-Process xampp-control -ErrorAction SilentlyContinue).Path
  ```

### Paso 7.2 — Prender MySQL y crear la base de datos
1. En el **Panel de Control de XAMPP**, dale **Start** únicamente a **MySQL** *(Apache no hace falta encenderlo)*.
2. Abre **PowerShell** y entra a la carpeta donde clonaste el proyecto *(si tiene espacios, entre comillas)*:
   ```powershell
   cd "RUTA\A\TU\CARPETA\qr_iutecp"
   ```
3. Crea la base de datos vacía y un usuario local con contraseña *(en PowerShell, una variable vacía `""` se borra y PHP usaría `'db'` por defecto)*:
   ```powershell
   C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS qr_iutecp; CREATE USER IF NOT EXISTS 'db'@'127.0.0.1' IDENTIFIED BY 'db'; CREATE USER IF NOT EXISTS 'db'@'localhost' IDENTIFIED BY 'db'; GRANT ALL PRIVILEGES ON qr_iutecp.* TO 'db'@'127.0.0.1'; GRANT ALL PRIVILEGES ON qr_iutecp.* TO 'db'@'localhost'; FLUSH PRIVILEGES;"
   ```

### Paso 7.3 — Crear tablas, cargar datos y levantar el servidor
En esa misma **PowerShell**, ejecuta:
```powershell
$env:DB_HOST = "127.0.0.1"
$env:DB_NAME = "qr_iutecp"
$env:DB_USER = "db"
$env:DB_PASS = "db"

C:\xampp\php\php.exe bin/migrate.php
C:\xampp\php\php.exe bin/seed.php
C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public
```
*(Deja esa ventana abierta sin hacer clic adentro mientras uses el sistema; si se pausa accidentalmente, presiona `Enter`).*

Luego abre en tu navegador **`http://127.0.0.1:8080`** *(funcionan las mismas credenciales de prueba de la Sección 4)*.

### Notas para XAMPP
* **Cada vez que vuelvas a abrir PowerShell** para trabajar con XAMPP, recuerda primero iniciar **MySQL** en XAMPP, volver a pegar las 4 líneas `$env:DB_*`, correr `C:\xampp\php\php.exe bin/migrate.php` si hiciste `git pull`, y levantar `C:\xampp\php\php.exe -S 127.0.0.1:8080 -t public`.
* **Si al generar QR en vista Profesor sale `Call to undefined function imagecreate`:** abre `C:\xampp\php\php.ini` (o desde el panel de XAMPP → **Config** de Apache → `PHP (php.ini)`), busca `;extension=gd`, quítale el `;` inicial para que quede `extension=gd`, guarda y reinicia `php.exe -S 127.0.0.1:8080 -t public`.
