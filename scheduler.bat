@echo off
cd /d "C:\laragon\www\cmms_backend" || exit /b 1

echo [%date% %time%] Scheduler started >> "storage\logs\scheduler.log"

"C:\laragon\bin\php\php-8.3.37-Win32-vs16-x64\php.exe" artisan schedule:run >> "storage\logs\scheduler.log" 2>&1

set "RESULT=%errorlevel%"

echo [%date% %time%] Scheduler finished with exit code %RESULT% >> "storage\logs\scheduler.log"

exit /b %RESULT%