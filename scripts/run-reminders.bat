@echo off
rem run-reminders.bat: the file Windows Task Scheduler runs every 5 minutes (FR-13, FR-32).
rem It sends the event reminders, then the emails waiting in the queue, with XAMPP's PHP, and adds what
rem the scripts print to logs\reminders.log. %~dp0 means "the folder this .bat file is in".

if not exist "%~dp0logs" mkdir "%~dp0logs"
"C:\xampp\php\php.exe" "%~dp0send-reminders.php" >> "%~dp0logs\reminders.log" 2>&1
"C:\xampp\php\php.exe" "%~dp0send-emails.php" >> "%~dp0logs\reminders.log" 2>&1
exit /b %errorlevel%
