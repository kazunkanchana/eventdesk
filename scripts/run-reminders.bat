@echo off
rem run-reminders.bat: the file Windows Task Scheduler runs every hour (FR-13).
rem It runs send-reminders.php with XAMPP's PHP and adds what the script prints to logs\reminders.log,
rem so each run can be checked afterwards. %~dp0 means "the folder this .bat file is in".

if not exist "%~dp0logs" mkdir "%~dp0logs"
"C:\xampp\php\php.exe" "%~dp0send-reminders.php" >> "%~dp0logs\reminders.log" 2>&1
exit /b %errorlevel%
