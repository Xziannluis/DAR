# DAR-RMS local record management system

DAR-RMS runs on XAMPP and stores accounts, outgoing and incoming records, route histories, and attachments
in a local MySQL/MariaDB database that you can view in phpMyAdmin.

## Requirements

- XAMPP with Apache and MySQL started
- PHP 8.1 or later with `pdo_mysql`

## Connect to XAMPP and phpMyAdmin

1. Start **Apache** and **MySQL** in the XAMPP Control Panel.
2. Open `http://localhost/phpmyadmin/`.
3. Create a database named `dar_rms` using the `utf8mb4_unicode_ci` collation.
4. The app creates its tables the first time it connects:
   `accounts`, outgoing record and image tables, and incoming record, image,
   route, and comment tables.
5. If your MySQL root account has a password, copy
   `database.config.example.php` to `database.config.php` and set the password
   there. The local config file is ignored by Git. The default XAMPP setup uses
   `root` with an empty password.
6. To copy the existing local SQLite data into the new database, run this once
   from PowerShell:

   ```powershell
   C:\xampp\php\php.exe C:\xampp\htdocs\DAR\scripts\migrate-sqlite-to-mysql.php
   ```

   It copies account password hashes, outgoing records, and image attachments
   without deleting the original `data\ledgerly.sqlite` backup. The migration
   stops if the MySQL tables already contain data, to avoid duplicates.
7. Open `http://localhost/DAR/`.

## Database tables

- `accounts` stores administrator, outgoing-user, and office-specific incoming accounts.
- `outgoing_records` stores outgoing correspondence details.
- `outgoing_images` stores image and PDF attachments as binary data.
- `incoming_records` stores incoming correspondence details and its current office.
- `incoming_images` stores incoming image and PDF attachments as binary data.
- `incoming_routes` stores each incoming document's route history and action-taken notes.
- `incoming_comments` stores comments posted by incoming-office accounts in the Routing Tracker.
- `office_messages` stores private, direct messages between office accounts.

All tables use InnoDB with foreign keys, so deleting an account or record also
removes its owned records or attachments. Incoming records start at Records Office and route through ORD to ARDA or ARDO.
Each routing office has its own account and can only route records currently
assigned to that office. The Records Office keeps a tracking table of all
incoming records after routing, including current office, route history, and
action-taken notes. The Routing Tracker is available to every incoming office
account and shows all documents across offices. Offices can comment on tracked
documents without changing their route or current office. The tracker shows the
latest From and To offices instead of the full route history. Every route records an
action-taken note. Incoming Routing Slip records can be printed individually
using a beige landscape form with document details and route actions. ARDA can
route to ARBDSP, a terminal destination without an
account, or to RCAO, where the final destination is selected from GSS,
Cashiering, Budget, Accounting, Personnel, Planning, RIO, or Records;
those final destinations do not have accounts. ARDO routes only to LTID or
LSD. Existing generic incoming accounts are migrated to Records Office.
Incoming and outgoing office accounts can open Chat from the sidebar and send
direct messages to another office account; conversations are one-to-one. New
messages trigger a sender-specific notification and unread badge, which clears
when the conversation is opened. Contacts are ordered by the most recent
conversation activity, with the latest office at the top.
The outgoing list displays record
cards and supports filtering by received month, searching names or record numbers,
updating or removing records, and printing individual record cards.

## Project layout

- `index.php` handles authentication and the shared page shell.
- `web.php` connects to MySQL and creates the application tables.
- `database.config.example.php` shows the local connection settings.
- `scripts/migrate-sqlite-to-mysql.php` copies the existing SQLite data once.
- `actions/outgoing.php` validates and saves outgoing records.
- `actions/incoming.php` validates incoming entries and enforces the routing sequence.
- `actions/chat.php` validates and saves private office messages.
- `pages/incoming.php` and its entry/list views provide incoming entry, office queues, and the shared routing tracker.
- `pages/admin.php` renders administrator account management.
- `pages/chat.php` renders the one-to-one office conversation view.
- `pages/outgoing.php` routes the outgoing dashboard, entry form, and record list.
- `pages/outgoing-dashboard.php` shows the signed-in user's total record count.
- `pages/outgoing-entry.php` and `pages/outgoing-list.php` render the sidebar views.
- `outgoing-image.php` serves image and PDF attachments to their authenticated owner.
- `assets/css/styles.css` contains the responsive interface and login background styling.
- `assets/js/script.js` contains the browser-side interface interactions.
- `assets/login-background.jpg` is the softly blurred login background photo.
- `assets/dar-rms-logo.png` is the DAR-RMS application logo.
