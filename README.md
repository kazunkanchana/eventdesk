# EventDesk

EventDesk is a web application for registering people for events and recording their attendance using QR codes. I am building it for my MIT4301 Independent Study.

## Built with

- PHP 8.2 on Apache (XAMPP)
- MySQL 8.4 Community Server
- Bootstrap 5 and html5-qrcode (in `assets/vendor`, so the site works without internet)

## Setting it up on a new computer

1. Install XAMPP (for Apache and PHP), MySQL 8.4 Community Server with MySQL Workbench, Composer and Git.
2. Clone the repository into the XAMPP web folder:

   ```
   git clone https://github.com/kazunkanchana/eventdesk.git C:\xampp\htdocs\eventdesk
   ```

3. In the project folder, run `composer install` to rebuild the `vendor` folder.
4. In MySQL Workbench, logged in as root, run the scripts in the `database` folder in this order:
   - `01_create_database.sql`
   - `02_create_app_user.sql`: copy `02_create_app_user.example.sql` to this name first and replace `CHANGE_ME` with a strong password
   - `03_schema.sql`
   - `04_seed.sql`: replace the `PASTE_..._HASH` placeholders with password hashes first (see below)
   - `05_email_verification.sql`
   - `06_admin_accounts.sql`
   - `07_event_changes.sql`
   - `08_login_attempts.sql`
   - `09_cancel_queue_log.sql`
5. Copy `config/config.example.php` to `config/config.php` and fill in the app account's password and the mail settings (a free Mailtrap sandbox works).
6. Start Apache in the XAMPP Control Panel and open http://localhost/eventdesk.
7. Make the first admin account. In the project folder, run:

   ```
   C:\xampp\php\php.exe scripts\create-admin.php
   ```
8. Emails about a cancelled or changed event are sent by the browser, straight after the organiser or admin presses the button. Reminders need Windows Task Scheduler, which also sends any email that is still waiting. Add a task in Windows Task Scheduler that runs `scripts\run-reminders.bat` every 5 minutes. Keep its setting "Do not start a new instance".

`config/config.php` and `database/02_create_app_user.sql` hold real passwords, so they are listed in `.gitignore` and are never committed.

## Making a password hash

```
php -r "echo password_hash('your-password', PASSWORD_DEFAULT);"
```

Use this for the two seed users.

## Roles

| Role | How the account starts | What it can do |
| --- | --- | --- |
| Participant | Signs up and confirms the email address | Register, cancel, show the QR code, download certificates |
| Organiser | Signs up, confirms the email address and is approved by the admin | Create events, submit them for approval, cancel them, check people in, complete events, issue certificates, export reports |
| Admin | Made with `scripts/create-admin.php` | Approve organisers and events, suspend accounts, see every event with its participants and attendance, see every account, send failed emails again |

Every user can change their name and password on the profile page, and reset a forgotten password by email.

## Sample data for a demonstration

```
C:\xampp\php\php.exe scripts\demo-data.php
C:\xampp\php\php.exe scripts\demo-data.php --remove
```

The first command adds one organiser, 60 participants and 13 events, with dates worked out from today. The second removes only this sample data.

## Tests

```
vendor\bin\phpunit
```
