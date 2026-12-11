<?php
/* =============================================================
   ADYPU Project Pulse — configuration
   Edit these values, OR set the same names as environment variables (Render).
   ============================================================= */

// ---- Database (from your fast-page control panel → MySQL) ----
// Falls back to built-in temporary storage until real MySQL details are entered
$__h = getenv('DB_HOST') ?: ''; $__p = getenv('DB_PASS') ?: '';
define('DB_TEMP', getenv('DB_DRIVER') === 'sqlite' || (getenv('RENDER') && ($__h === '' || str_starts_with($__h, 'ENTER_') || $__p === '' || str_starts_with($__p, 'ENTER_'))));
define('DB_DRIVER', DB_TEMP ? 'sqlite' : (getenv('DB_DRIVER') ?: 'mysql'));          // 'mysql' on the server ('sqlite' only for local testing)
define('DB_HOST',   getenv('DB_HOST') ?: 'localhost');      // e.g. sql123.fast-page.org
define('DB_PORT',   getenv('DB_PORT') ?: '3306');
define('DB_SSL',    getenv('DB_SSL') ?: '0');            // '1' for cloud MySQL that requires SSL (Aiven, TiDB, etc.)
define('DB_NAME',   getenv('DB_NAME') ?: 'your_db_name');
define('DB_USER',   getenv('DB_USER') ?: 'your_db_user');
define('DB_PASS',   getenv('DB_PASS') ?: 'your_db_password');
define('DB_SQLITE', __DIR__ . '/data/pulse.sqlite');

// ---- Site ----
define('APP_NAME',      'ADYPU Project Pulse');
define('APP_URL',       rtrim(getenv('APP_URL') ?: 'https://adypu-daybook.fast-page.org/projects', '/'));  // no trailing slash
define('DAYBOOK_URL',   'https://adypu-daybook.fast-page.org/index.php');
define('LOGO_URL',      'assets/img/crest.png');   // ADYPU crest (header)
define('WORDMARK_URL',  'assets/img/logo.png');    // full ADYPU logo (sign-in page)
define('ADMIN_EMAIL',   getenv('ADMIN_EMAIL') ?: 'associatedeanacademic@adypu.edu.in');  // first admin; password set on install.php
define('TIMEZONE',      'Asia/Kolkata');

// ---- Email for login credentials & reminders ----
// 'smtp' (recommended: Gmail/Outlook with an app password) or 'mail' (PHP mail(), often blocked on free hosting)
define('MAIL_MODE',     getenv('MAIL_MODE') ?: 'smtp');
define('SMTP_HOST',     getenv('SMTP_HOST') ?: 'smtp.gmail.com');
define('SMTP_PORT',     (int)(getenv('SMTP_PORT') ?: 465));                    // 465 = SSL
define('SMTP_USER',     getenv('SMTP_USER') ?: 'your.account@gmail.com');
define('SMTP_PASS',     getenv('SMTP_PASS') ?: 'your-16-char-app-password');
define('MAIL_FROM',     getenv('MAIL_FROM') ?: SMTP_USER);
define('MAIL_FROM_NAME','ADYPU Project Pulse');

// ---- Rules ----
define('STALE_DAYS',    7);   // no update for this many days = "Quiet" flag
define('DUE_SOON_DAYS', 7);   // deadline within this many days = "Due soon"
