# RoyalPanel - Quick Start Guide

## ✅ Current Setup Status

**Everything is configured and running!**

- ✅ **MySQL Database**: Running (the database named by `DB_NAME` in `.env`)
- ✅ **PHP Web Server**: Running on port 8080
- ✅ **Cron Jobs**: All 13 cron jobs running automatically
- ✅ **Port 8080**: Active and listening

---

## 🚀 Quick Commands

### Start RoyalPanel
Double-click: **`START_ROYALPANEL.bat`**

This will:
1. Kill any old PHP processes
2. Start MySQL (via XAMPP)
3. Test database connection
4. Start PHP web server on port 8080
5. Start all cron jobs

### Stop RoyalPanel
Double-click: **`STOP_ROYALPANEL.bat`**

This will:
1. Stop PHP web server
2. Stop cron manager
3. Leave MySQL running (Windows service)

### Check Status
Run in PowerShell:
```powershell
.\status_royalpanel.ps1
```

---

## 🌐 Access Your Application

| Service | URL |
|---------|-----|
| **Main Site** | http://127.0.0.1:8080 |
| **Admin Panel** | http://127.0.0.1:8080/admin |
| **Cron Dashboard** | http://127.0.0.1:8080/core/module/client/cron/cron_manager.php |

---

## ⚙️ Cron Jobs Running

All cron jobs are running automatically with the following intervals:

| Job | Interval | Status |
|-----|----------|--------|
| API Orders | Every 1 min | ✅ Running |
| Site Orders | Every 1 min | ✅ Running |
| Dripfeed | Every 1 min | ✅ Running |
| Local Auto Orders | Every 2 min | ✅ Running |
| Check Subs Status | Every 5 min | ✅ Running |
| Site Subscriptions | Every 5 min | ✅ Running |
| API Subscriptions | Every 5 min | ✅ Running |
| Refill | Every 5 min | ✅ Running |
| Cancel Orders | Every 5 min | ✅ Running |
| Balance Alert | Every 10 min | ✅ Running |
| Providers | Every 30 min | ✅ Running |
| Sync | Every 30 min | ✅ Running |
| Currency Update | Every 1 hour | ✅ Running |

---

## 📁 Scripts Overview

| File | Purpose |
|------|---------|
| `START_ROYALPANEL.bat` | One-click start (double-click) |
| `STOP_ROYALPANEL.bat` | One-click stop (double-click) |
| `start_royalpanel.ps1` | Main startup script (PowerShell) |
| `stop_royalpanel.ps1` | Main stop script (PowerShell) |
| `status_royalpanel.ps1` | Check current status |
| `SETUP_CRONS.bat` | Install cron as Windows service (auto-start on login) |

---

## 🔧 Configuration

### Database Connection
- **Host**: localhost
- **Database**: the value of `DB_NAME` in `.env`
- **User**: root
- **Password**: (empty)

Config file: `int/config.php`

### PHP Server
- **Port**: 8080
- **Binary**: any PHP 8.2+ `php.exe` (set `ROYALPANEL_PHP` to its path if it is not found automatically)
- **Version**: PHP 8.2 or newer (8.3 tested). PHP 8.0 and 8.1 are refused by the launcher and by `index.php`

### Cron Logs
- **Location**: `cron_manager.log`
- **State**: `.cron_manager_state.json`

---

## 🛠️ Troubleshooting

### Port 8080 Already in Use
The startup script will automatically detect and kill the conflicting process.

### MySQL Not Starting
1. Open XAMPP Control Panel
2. Click "Start" next to MySQL
3. Run `START_ROYALPANEL.bat` again

### Cron Jobs Not Running
Check the cron manager window for errors, or view logs:
```powershell
Get-Content cron_manager.log -Tail 50
```

### Database Connection Failed
1. Ensure MySQL is running
2. Check credentials in `int/config.php`
3. Verify database exists: `SHOW DATABASES;`

---

## 📝 Notes

- The PHP web server runs in a separate window (don't close it)
- Cron manager runs in another window (don't close it)
- To stop everything, close both windows or run `STOP_ROYALPANEL.bat`
- MySQL remains running after stopping (it's a Windows service)

---

## 🎯 Auto-Start on Login (Optional)

To make cron jobs start automatically when you log in:

1. Run: `SETUP_CRONS.bat`
2. Choose option 2 (Install as Windows Service)
3. This creates a scheduled task that runs on login

Note: The web server still needs to be started manually.

---

**Last Updated**: 2026-05-20
**Status**: ✅ All systems operational
