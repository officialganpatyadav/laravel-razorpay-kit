@echo off
setlocal
cd /d "%~dp0"
for %%T in (php composer npm) do (
  where %%T >nul 2>nul || (echo %%T is not installed or not in PATH. Install it and try again. & pause & exit /b 1)
)
if not exist public\build\manifest.json (
  call composer run setup || (echo Setup failed. Read the message above. & pause & exit /b 1)
)
php artisan migrate --force || (echo Database update failed. Read the message above. & pause & exit /b 1)
where code >nul 2>nul && call code . .env
start "" cmd /c "timeout /t 3 >nul & start http://localhost:8000"
php artisan serve --port=8000
pause
