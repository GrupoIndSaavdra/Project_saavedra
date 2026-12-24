# Guía Operativa: Backups Automatizados (XAMPP/MySQL) y Bot de Telegram

Esta guía cubre la configuración en el **servidor local Windows (Planta Tecámac)** para:
1. Ejecutar respaldos semanales blindados de MySQL cada **domingo a las 08:00** (sin chocar con `saavedra:sync` ni bloquear operadores).
2. Operar y monitorear el servidor desde **Telegram** (`/status`, `/disco`, `/bd`, `/sync`, `/backup`, `/backups`) sin abrir puertos en el router.

---

## 1. Crear el Bot en Telegram (2 minutos)

1. Abre Telegram y busca **`@BotFather`** (verificado con palomita azul).
2. Envía `/newbot`.
3. Elige un nombre visible (ej. `Saavedra Servidor Planta`) y un usuario terminado en `bot` (ej. `saavedra_planta_ops_bot`).
4. `@BotFather` te entregará un **HTTP API Token** parecido a:
   `7123456789:AAHxxxxxxxxxxxxxxxxxxxxxxxxxxxxx`
5. Guárdalo en un lugar seguro (nunca lo subas a Git).

---

## 2. Configurar `.env` en el Servidor Local

Agrega o verifica estas variables en el `.env` del servidor local:

```env
# Respaldos automatizados
SYNC_BACKUP_PATH="C:/Respaldos_Saavedra"
# Opcional: segunda carpeta en otro disco, USB o nube (dejar vacío si no se usa)
SYNC_BACKUP_SECONDARY_PATH=
SYNC_BACKUP_RETENTION_DAYS=60
SYNC_BACKUP_MIN_KEEP=8
BACKUP_SCHEDULE_DAY=sunday
BACKUP_SCHEDULE_TIME=08:00
BACKUP_SYNC_WAIT_SECONDS=90
MYSQLDUMP_BINARY_PATH=C:/xampp/mysql/bin/mysqldump.exe

# Bot de Telegram
TELEGRAM_BOT_ENABLED=true
TELEGRAM_BOT_TOKEN=PEGA_AQUI_TU_TOKEN_DE_BOTFATHER
TELEGRAM_ALLOWED_CHAT_IDS=
TELEGRAM_NOTIFY_CHAT_ID=
TELEGRAM_POLL_TIMEOUT=30
TELEGRAM_SSL_VERIFY=false
```

Luego limpia caché de configuración:
```powershell
php artisan config:clear
```

---

## 3. Obtener tu `Chat ID` y Activar la Whitelist de Seguridad

1. En una terminal dentro del servidor, inicia temporalmente el bot:
   ```powershell
   php artisan telegram:bot
   ```
2. Desde tu celular, abre el chat con tu nuevo bot y envía `/whoami` (o `/start`).
3. Mientras `TELEGRAM_ALLOWED_CHAT_IDS` esté vacío, el bot entra en **Modo Configuración Inicial** y solo responde a `/whoami` con tu número de `Chat ID` (por ejemplo `123456789`).
4. Detén el bot con `Ctrl + C` y pega ese ID en `.env` (puedes poner varios separados por coma si hay más administradores):
   ```env
   TELEGRAM_ALLOWED_CHAT_IDS=123456789
   TELEGRAM_NOTIFY_CHAT_ID=123456789
   ```
5. Ejecuta `php artisan config:clear`. A partir de ese momento, **cualquier persona fuera de esa lista será ignorada automáticamente** y su intento quedará registrado en `storage/logs/telegram_bot-*.log`.

---

## 4. Instalar como Tareas Permanentes de Windows (Sin Necesidad de Iniciar Sesión)

Abre **PowerShell como Administrador** en la carpeta del proyecto (`Project_saavedra`) y ejecuta ambos scripts una sola vez:

```powershell
# 1. Programador maestro (saavedra:sync cada 5 min + backup dominical 08:00)
powershell -ExecutionPolicy Bypass -File .\tools\setup_scheduler.ps1 -RunAsSystem -NoGui

# 2. Bot de Telegram (arranca solo al encender Windows y se auto-recupera si falla)
powershell -ExecutionPolicy Bypass -File .\tools\setup_telegram_bot.ps1 -RunAsSystem -StartNow -NoGui
```

> **Por qué `-RunAsSystem` es importante:** Si Windows se reinicia de madrugada y queda en la pantalla de inicio de sesión, las tareas registradas bajo `NT AUTHORITY\SYSTEM` **siguen arrancando y funcionando automáticamente** sin que nadie inicie sesión.

---

## 5. Comandos Disponibles en Telegram

| Comando | Descripción |
|---|---|
| `/menu` o `/start` | Muestra botones táctiles rápidos para todas las funciones. |
| `/status` | Resumen rápido: Disco + MySQL/Apache + Sync cPanel + Último Backup. |
| `/disco` | Espacio usado/libre en todas las unidades + peso de respaldos y `DOCUMENTACION_GIS`. |
| `/bd` | Estado de `mysqld.exe` y `httpd.exe`, latencia, uptime, conexiones, peso total y Top 5 tablas. |
| `/sync` | Último ciclo de sincronización Local ↔ cPanel (`PULL`/`PUSH`), ping en vivo y conflictos recientes. |
| `/backup` | Ejecuta un respaldo completo inmediato (`.sql.gz`) coordinado con `saavedra:sync`. |
| `/backups` | Lista los últimos 10 respaldos guardados y su tamaño. |

---

## 6. Cómo Restaurar un Respaldo `.sql.gz` en Emergencia (XAMPP)

Los respaldos se guardan comprimidos en `C:\Respaldos_Saavedra\backup_saavedra_<bd>_<fecha>.sql.gz`.

### Paso A: Descomprimir el `.sql.gz` con PHP (sin instalar 7-Zip)
```powershell
C:\xampp\php\php.exe -r "$in=gzopen('C:/Respaldos_Saavedra/NOMBRE_ARCHIVO.sql.gz','rb'); $out=fopen('C:/Respaldos_Saavedra/restaurar.sql','wb'); while(!gzeof($in)){fwrite($out,gzread($in,524288));} gzclose($in); fclose($out);"
```

### Paso B: Importar a MySQL de XAMPP (se recomienda probar primero en una BD temporal)
```powershell
# Opcion segura: restaurar en BD de pruebas primero
C:\xampp\mysql\bin\mysql.exe -u root -e "CREATE DATABASE IF NOT EXISTS gis_prueba CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
cmd /c "C:\xampp\mysql\bin\mysql.exe -u root gis_prueba < C:\Respaldos_Saavedra\restaurar.sql"
```
> Si MySQL tiene contraseña en root, agrega `-p` después de `-u root` (te la pedirá interactivamente).
> Una vez validado, elimina `C:\Respaldos_Saavedra\restaurar.sql` para no desperdiciar disco.
