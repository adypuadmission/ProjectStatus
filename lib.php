<?php
/* ADYPU Project Pulse — shared library */
require_once __DIR__ . '/config.php';
date_default_timezone_set(TIMEZONE);
session_name('PP_SESS');
session_start();

/* ---------------- Database ---------------- */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    if (DB_DRIVER === 'sqlite') {
        if (!is_dir(dirname(DB_SQLITE))) mkdir(dirname(DB_SQLITE), 0775, true);
        $pdo = new PDO('sqlite:' . DB_SQLITE);
    } else {
        $opt = [];
        if (DB_SSL === '1' && defined('PDO::MYSQL_ATTR_SSL_CA')) {
            $opt[PDO::MYSQL_ATTR_SSL_CA] = is_file('/etc/ssl/certs/ca-certificates.crt') ? '/etc/ssl/certs/ca-certificates.crt' : '';
            $opt[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = false;
        }
        $pdo = new PDO('mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opt);
    }
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    ensure_schema($pdo);
    return $pdo;
}

function ensure_schema(PDO $pdo): void {
    $pk  = DB_DRIVER === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT AUTO_INCREMENT PRIMARY KEY';
    $eng = DB_DRIVER === 'sqlite' ? '' : ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';
    $big = DB_DRIVER === 'sqlite' ? 'TEXT' : 'MEDIUMTEXT';
    try { $pdo->query('SELECT 1 FROM pp_photos LIMIT 1'); } catch (Throwable $e) {
        $pdo->exec("CREATE TABLE pp_photos (id $pk, project_id INT NOT NULL, update_id INT, user_id INT, mime VARCHAR(30) DEFAULT 'image/jpeg',
            data $big, caption VARCHAR(200) DEFAULT '', created_at VARCHAR(19))$eng");
    }
    $fresh = false;
    try { $pdo->query('SELECT 1 FROM pp_users LIMIT 1'); } catch (Throwable $e) { $fresh = true; }
    if ($fresh) foreach (base_schema($pk, $eng) as $q) $pdo->exec($q);
    try { $pdo->query('SELECT 1 FROM pp_tasks LIMIT 1'); } catch (Throwable $e) {
        $pdo->exec("CREATE TABLE pp_tasks (id $pk, project_id INT NOT NULL, title VARCHAR(200) NOT NULL, assignee VARCHAR(120) DEFAULT '',
            due_date VARCHAR(10), expected_date VARCHAR(10), status VARCHAR(20) DEFAULT 'Not started', progress INT DEFAULT 0,
            note VARCHAR(300) DEFAULT '', sort INT DEFAULT 0, updated_at VARCHAR(19), updated_by INT)$eng");
    }
    try { $pdo->query('SELECT expected_date FROM pp_projects LIMIT 1'); } catch (Throwable $e) {
        $pdo->exec('ALTER TABLE pp_projects ADD COLUMN expected_date VARCHAR(10)');
    }
    try { $pdo->query('SELECT approval, otp_hash, otp_expires, note FROM pp_users LIMIT 1'); } catch (Throwable $e) {
        foreach (["approval VARCHAR(10) DEFAULT 'approved'", "otp_hash VARCHAR(255) DEFAULT ''", 'otp_expires VARCHAR(19)', "note VARCHAR(300) DEFAULT ''"] as $col)
            try { $pdo->exec("ALTER TABLE pp_users ADD COLUMN $col"); } catch (Throwable $e2) {}
    }
}
function base_schema(string $pk, string $eng): array {
    return [
        "CREATE TABLE pp_users (id $pk, name VARCHAR(120) NOT NULL, email VARCHAR(160) NOT NULL UNIQUE,
            role VARCHAR(10) NOT NULL DEFAULT 'member', school VARCHAR(80) DEFAULT '', designation VARCHAR(120) DEFAULT '',
            phone VARCHAR(30) DEFAULT '', password_hash VARCHAR(255) DEFAULT '', must_change INT DEFAULT 1,
            active INT DEFAULT 1, created_at VARCHAR(19), last_login VARCHAR(19))$eng",
        "CREATE TABLE pp_projects (id $pk, code VARCHAR(20), title VARCHAR(200) NOT NULL, description TEXT,
            school VARCHAR(80) DEFAULT '', category VARCHAR(60) DEFAULT '', priority VARCHAR(10) DEFAULT 'Medium',
            owner_id INT, start_date VARCHAR(10), deadline VARCHAR(10), budget VARCHAR(40) DEFAULT '',
            status VARCHAR(20) DEFAULT 'Not started', progress INT DEFAULT 0, created_by INT,
            created_at VARCHAR(19), updated_at VARCHAR(19), last_update_at VARCHAR(19), completed_at VARCHAR(19), expected_date VARCHAR(10))$eng",
        "CREATE TABLE pp_members (project_id INT NOT NULL, user_id INT NOT NULL, PRIMARY KEY (project_id, user_id))$eng",
        "CREATE TABLE pp_milestones (id $pk, project_id INT NOT NULL, title VARCHAR(200) NOT NULL, due_date VARCHAR(10),
            weight INT DEFAULT 1, done INT DEFAULT 0, done_at VARCHAR(19), sort INT DEFAULT 0)$eng",
        "CREATE TABLE pp_updates (id $pk, project_id INT NOT NULL, user_id INT, progress INT, status VARCHAR(20),
            confidence INT DEFAULT 3, note TEXT, blockers TEXT, next_steps TEXT, help_needed VARCHAR(200) DEFAULT '',
            link VARCHAR(300) DEFAULT '', created_at VARCHAR(19))$eng",
        "CREATE TABLE pp_nudges (id $pk, project_id INT NOT NULL, sent_by INT, kind VARCHAR(20), created_at VARCHAR(19))$eng",
    ];
}

function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function one(string $sql, array $p = []) { return q($sql, $p)->fetch(); }
function all(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }
function now(): string { return date('Y-m-d H:i:s'); }
function today(): string { return date('Y-m-d'); }

/* ---------------- Helpers ---------------- */
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function go(string $url) { header('Location: ' . $url); exit; }
function flash(?string $msg = null, string $type = 'ok') {
    if ($msg !== null) { $_SESSION['flash'][] = [$type, $msg]; return null; }
    $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f;
}
function csrf(): string { if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . csrf() . '">'; }
function check_csrf() { if (($_POST['csrf'] ?? '') !== csrf()) { http_response_code(400); exit('Session expired. Go back and try again.'); } }
function initials(string $n): string { $p = preg_split('/\s+/', trim(preg_replace('/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+/i', '', $n))); return strtoupper(substr($p[0] ?? '?', 0, 1) . substr($p[1] ?? '', 0, 1)); }
function fmt_date(?string $d): string { return $d ? date('d M Y', strtotime($d)) : '—'; }
function ago(?string $ts): string {
    if (!$ts) return 'never';
    $s = time() - strtotime($ts);
    if ($s < 3600) return max(1, intdiv($s, 60)) . ' min ago';
    if ($s < 86400) return intdiv($s, 3600) . ' h ago';
    $d = intdiv($s, 86400); return $d == 1 ? 'yesterday' : "$d days ago";
}
function gen_password(): string {
    $c = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789'; $p = '';
    for ($i = 0; $i < 10; $i++) $p .= $c[random_int(0, strlen($c) - 1)];
    return $p;
}

const SCHOOLS = ['School of Engineering','School of Management','School of Law','School of Design','School of Science',
    'School of Architecture','School of Hospitality','School of Liberal Arts','School of Film & Media','University Office'];
const STATUSES = ['Not started','On track','At risk','Blocked','On hold','Completed'];
const CATEGORIES = ['Academic','Research','Infrastructure','Accreditation','Admissions','Event','IT / Digital','Industry Connect','Student Development','Other'];

/* ---------------- Auth ---------------- */
function user() {
    static $u = false;
    if ($u === false) $u = !empty($_SESSION['uid']) ? one("SELECT * FROM pp_users WHERE id=? AND active=1 AND approval='approved'", [$_SESSION['uid']]) : null;
    return $u;
}
function require_login() {
    $u = user();
    if (!$u) go('login.php');
    if ($u['must_change'] && basename($_SERVER['SCRIPT_NAME']) !== 'account.php') { flash('Please set your own password to continue.', 'warn'); go('account.php'); }
    return $u;
}
function is_admin(): bool { return (user()['role'] ?? '') === 'admin'; }
function can_view_all(): bool { return in_array(user()['role'] ?? '', ['admin', 'viewer'], true); }
function can_update(array $p): bool {
    $u = user(); if (!$u) return false;
    if ($u['role'] === 'admin' || $p['owner_id'] == $u['id']) return true;
    return (bool) one('SELECT 1 FROM pp_members WHERE project_id=? AND user_id=?', [$p['id'], $u['id']]);
}

/* ---------------- Mail ---------------- */
$GLOBALS['mail_error'] = '';
function send_mail(string $to, string $subject, string $html): bool {
    $headers = "MIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\nFrom: " . MAIL_FROM_NAME . ' <' . MAIL_FROM . ">\r\n";
    if (MAIL_MODE === 'mail') {
        $ok = @mail($to, $subject, $html, $headers);
        if (!$ok) $GLOBALS['mail_error'] = 'PHP mail() is disabled on this host.';
        return $ok;
    }
    try { return smtp_send($to, $subject, $html); }
    catch (Throwable $e) { $GLOBALS['mail_error'] = $e->getMessage(); return false; }
}
function smtp_send(string $to, string $subject, string $html): bool {
    $ssl = SMTP_PORT == 465;
    $fp = @stream_socket_client(($ssl ? 'ssl://' : 'tcp://') . SMTP_HOST . ':' . SMTP_PORT, $en, $es, 15);
    if (!$fp) throw new Exception("SMTP connect failed: $es");
    $read = function () use ($fp) { $r = ''; while (($l = fgets($fp, 515)) !== false) { $r .= $l; if (isset($l[3]) && $l[3] === ' ') break; } return $r; };
    $cmd = function ($c, $expect) use ($fp, $read) {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $read();
        if ((int)substr($r, 0, 3) !== $expect) throw new Exception('SMTP error: ' . trim($r));
        return $r;
    };
    $cmd(null, 220);
    $cmd('EHLO ' . (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost'), 250);
    if (!$ssl) {
        $cmd('STARTTLS', 220);
        stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $cmd('EHLO ' . (parse_url(APP_URL, PHP_URL_HOST) ?: 'localhost'), 250);
    }
    $cmd('AUTH LOGIN', 334); $cmd(base64_encode(SMTP_USER), 334); $cmd(base64_encode(SMTP_PASS), 235);
    $cmd('MAIL FROM:<' . MAIL_FROM . '>', 250); $cmd("RCPT TO:<$to>", 250); $cmd('DATA', 354);
    $msg = 'Date: ' . date('r') . "\r\nTo: <$to>\r\nFrom: =?UTF-8?B?" . base64_encode(MAIL_FROM_NAME) . '?= <' . MAIL_FROM . ">\r\n"
         . 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nMIME-Version: 1.0\r\nContent-Type: text/html; charset=UTF-8\r\n"
         . "Content-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html));
    $cmd($msg . "\r\n.", 250);
    fwrite($fp, "QUIT\r\n"); fclose($fp);
    return true;
}
function mail_wrap(string $title, string $body): string {
    return '<div style="font-family:Segoe UI,Arial,sans-serif;background:#e9edf3;padding:24px"><div style="max-width:560px;margin:auto;background:#fff;border-radius:14px;overflow:hidden">'
        . '<div style="background:linear-gradient(90deg,#C21B27,#99151F);color:#fff;padding:18px 22px;font-size:18px;font-weight:600">' . h(APP_NAME) . '</div>'
        . '<div style="padding:22px;color:#0f172a;font-size:14px;line-height:1.6"><h2 style="margin:0 0 12px;font-size:17px">' . h($title) . '</h2>' . $body . '</div>'
        . '<div style="padding:12px 22px;color:#64748b;font-size:12px;border-top:1px solid #e2e8f0">Ajeenkya DY Patil University, Pune · automated message</div></div></div>';
}
function mail_credentials(array $u, string $pass): bool {
    $body = '<p>Dear ' . h($u['name']) . ',</p><p>You have been given access to the <b>ADYPU Project Pulse</b> dashboard to report the status of the projects assigned to you.</p>'
        . '<table style="background:#fef2f2;border-radius:10px;padding:12px 16px;margin:12px 0"><tr><td>Login link</td><td><b><a href="' . h(APP_URL) . '/login.php">' . h(APP_URL) . '/login.php</a></b></td></tr>'
        . '<tr><td>Email</td><td><b>' . h($u['email']) . '</b></td></tr><tr><td>One-time password</td><td><b style="font-family:monospace;font-size:15px">' . h($pass) . '</b></td></tr></table>'
        . '<p>This one-time password works only for your first sign-in. You will then set your own password. Please post a project update at least once a week.</p>';
    return send_mail($u['email'], 'Your login for ADYPU Project Pulse', mail_wrap('Your project status login', $body));
}
function mail_otp(array $u, string $code): bool {
    $body = '<p>Dear ' . h($u['name']) . ',</p><p>Use this one-time code to reset your ADYPU Project Pulse password:</p>'
        . '<p style="font:700 30px/1 monospace;letter-spacing:8px;background:#fef2f2;color:#99151F;padding:16px 20px;border-radius:12px;text-align:center">' . h($code) . '</p>'
        . '<p>The code is valid for 15 minutes. If you did not ask for this, you can ignore this email.</p>';
    return send_mail($u['email'], 'Password reset code: ' . $code, mail_wrap('Reset your password', $body));
}
function mail_approved(array $u): bool {
    $body = '<p>Dear ' . h($u['name']) . ',</p><p>Your account request for <b>ADYPU Project Pulse</b> has been <b style="color:#15803d">approved</b>. You can now sign in with your email and the password you chose.</p>'
        . '<p><a href="' . h(APP_URL) . '/login.php" style="background:#C21B27;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;display:inline-block">Sign in</a></p>';
    return send_mail($u['email'], 'Your ADYPU Project Pulse account is approved', mail_wrap('Account approved', $body));
}
function mail_admin_new_request(array $u): bool {
    $body = '<p>A new account request is waiting for your approval:</p><p style="background:#fef2f2;padding:12px 16px;border-radius:10px"><b>' . h($u['name']) . '</b><br>'
        . h($u['email']) . '<br>' . h($u['designation']) . ' · ' . h($u['school']) . ($u['note'] ? '<br><i>' . h($u['note']) . '</i>' : '') . '</p>'
        . '<p><a href="' . h(APP_URL) . '/admin.php?tab=people" style="background:#C21B27;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;display:inline-block">Review request</a></p>';
    return send_mail(ADMIN_EMAIL, 'New account request: ' . $u['name'], mail_wrap('New account request', $body));
}
function pending_count(): int { return (int)(one("SELECT COUNT(*) c FROM pp_users WHERE approval='pending'")['c'] ?? 0); }

/* ---------------- Project intelligence ---------------- */
/* Every project gets: time used %, schedule gap, velocity, forecast finish, slip days,
   staleness and a 0–100 health score with the reasons behind it. */
function analyse(array $p, ?array $history = null): array {
    $t = strtotime(today());
    $start = $p['start_date'] ? strtotime($p['start_date']) : strtotime(substr($p['created_at'] ?? today(), 0, 10));
    $dl = $p['deadline'] ? strtotime($p['deadline']) : null;
    $prog = (int)$p['progress'];
    $done = $p['status'] === 'Completed';
    $a = ['time_used' => null, 'gap' => null, 'days_left' => null, 'velocity' => null, 'forecast' => null,
          'slip' => null, 'stale' => false, 'overdue' => false, 'health' => 100, 'reasons' => [], 'signal' => 'healthy'];
    if ($dl) {
        $a['days_left'] = (int) round(($dl - $t) / 86400);
        $span = max(1, ($dl - $start) / 86400);
        $a['time_used'] = max(0, min(100, round(($t - $start) / 86400 / $span * 100)));
        $a['gap'] = $prog - $a['time_used'];
        $a['overdue'] = !$done && $a['days_left'] < 0;
    }
    // Velocity: progress points per day across the reported history (last 45 days), else since start.
    if ($history === null) $history = all('SELECT progress, created_at FROM pp_updates WHERE project_id=? ORDER BY created_at', [$p['id']]);
    $cut = $t - 45 * 86400; $pts = array_values(array_filter($history, fn($h) => strtotime($h['created_at']) >= $cut));
    if (count($pts) >= 2) {
        $d = max(1, (strtotime(end($pts)['created_at']) - strtotime($pts[0]['created_at'])) / 86400);
        $a['velocity'] = ((int)end($pts)['progress'] - (int)$pts[0]['progress']) / $d;
    } elseif ($prog > 0) {
        $a['velocity'] = $prog / max(1, ($t - $start) / 86400);
    }
    if (!$done && $a['velocity'] !== null && $a['velocity'] > 0.01) {
        $f = $t + (int) ceil((100 - $prog) / $a['velocity']) * 86400;
        $a['forecast'] = date('Y-m-d', $f);
        if ($dl) $a['slip'] = (int) round(($f - $dl) / 86400);
    }
    // Expected completion: the date the incharge gave, else the forecast from progress speed
    $a['expected'] = !empty($p['expected_date']) ? $p['expected_date'] : $a['forecast'];
    $a['exp_manual'] = !empty($p['expected_date']);
    $a['exp_slip'] = ($a['expected'] && $dl && !$done) ? (int) round((strtotime($a['expected']) - $dl) / 86400) : null;
    $last = $p['last_update_at'] ?: $p['created_at'];
    $a['stale'] = !$done && $last && (time() - strtotime($last)) > STALE_DAYS * 86400;

    if ($done) { $a['health'] = 100; $a['signal'] = 'done'; return $a; }
    $hscore = 100;
    if ($a['gap'] !== null && $a['gap'] < 0) { $pen = min(40, (int) round(-$a['gap'] * 0.8)); $hscore -= $pen; if ($pen >= 8) $a['reasons'][] = abs($a['gap']) . ' pts behind the clock'; }
    if ($a['overdue']) { $hscore -= 25; $a['reasons'][] = 'Overdue by ' . abs($a['days_left']) . ' d'; }
    elseif ($a['exp_slip'] !== null && $a['exp_slip'] > 3) { $hscore -= min(20, $a['exp_slip']); $a['reasons'][] = 'Expected ' . $a['exp_slip'] . ' d after deadline'; }
    if ($p['status'] === 'Blocked') { $hscore -= 20; $a['reasons'][] = 'Blocked'; }
    if ($p['status'] === 'At risk') { $hscore -= 10; $a['reasons'][] = 'Marked at risk'; }
    if ($a['stale']) { $hscore -= 15; $a['reasons'][] = 'No update for ' . STALE_DAYS . '+ d'; }
    if (!$a['overdue'] && $a['velocity'] !== null && $a['velocity'] <= 0.01 && $prog < 100 && $prog > 0) { $hscore -= 5; $a['reasons'][] = 'Stalled'; }
    $a['health'] = max(0, min(100, $hscore));
    $a['signal'] = $a['health'] >= 75 ? 'healthy' : ($a['health'] >= 50 ? 'watch' : 'critical');
    return $a;
}

const TASK_STATUSES = ['Not started', 'In progress', 'Blocked', 'Done'];
function task_class(string $s): string { return ['Not started' => 'st-idle', 'In progress' => 'st-ok', 'Blocked' => 'st-bad', 'Done' => 'st-done'][$s] ?? 'st-idle'; }
/* Project progress = average of its task progress (Done counts as 100). */
function sync_progress_from_tasks(int $pid): ?int {
    $t = all('SELECT progress, status FROM pp_tasks WHERE project_id=?', [$pid]);
    if (!$t) return null;
    return (int) round(array_sum(array_map(fn($x) => $x['status'] === 'Done' ? 100 : (int)$x['progress'], $t)) / count($t));
}
function task_counts(): array {   // project_id => [done, total]
    $o = [];
    foreach (all("SELECT project_id, COUNT(*) n, SUM(CASE WHEN status='Done' THEN 1 ELSE 0 END) d FROM pp_tasks GROUP BY project_id") as $r) $o[$r['project_id']] = [(int)$r['d'], (int)$r['n']];
    return $o;
}
function date_pair(array $p, array $a, bool $short = false): string {
    $f = $short ? 'd M' : 'd M Y';
    $dl = $p['deadline'] ? date($f, strtotime($p['deadline'])) : '—';
    if ($p['status'] === 'Completed') {
        $c = $p['completed_at'] ? date($f, strtotime($p['completed_at'])) : '✓';
        return '<span class="dp"><i>🎯 Deadline</i><b>' . $dl . '</b></span><span class="dp ok"><i>✅ Completed</i><b>' . $c . '</b></span>';
    }
    $exp = $a['expected'] ? date($f, strtotime($a['expected'])) : 'Not set';
    $cls = $a['exp_slip'] === null ? '' : ($a['exp_slip'] > 0 ? 'bad' : 'ok');
    $tip = $a['exp_slip'] === null ? '' : ($a['exp_slip'] > 0 ? $a['exp_slip'] . ' days after deadline' : 'on or before deadline');
    $src = $a['exp_manual'] ? 'given by incharge' : ($a['expected'] ? 'estimated from progress' : '');
    return '<span class="dp"><i>🎯 Deadline</i><b>' . $dl . '</b></span><span class="dp ' . $cls . '" title="' . h(trim("$src · $tip", ' ·')) . '"><i>🏁 Expected</i><b>' . $exp . '</b></span>';
}

/* Re-compute progress from weighted milestones (if any). */
function sync_progress_from_milestones(int $pid): ?int {
    $ms = all('SELECT weight, done FROM pp_milestones WHERE project_id=?', [$pid]);
    if (!$ms) return null;
    $tot = array_sum(array_map(fn($m) => max(1, (int)$m['weight']), $ms));
    $dn  = array_sum(array_map(fn($m) => $m['done'] ? max(1, (int)$m['weight']) : 0, $ms));
    return (int) round($dn / $tot * 100);
}

/* Photos arrive as resized JPEG data URLs from the browser (see pulse.js). */
function save_photos(int $pid, int $uid, ?int $updateId, array $urls, string $caption = ''): int {
    $n = 0;
    foreach (array_slice($urls, 0, 4) as $u) {
        if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=]+)$#', (string)$u, $m)) continue;
        if (strlen($m[2]) > 900000) continue;               // ~650 KB after decoding
        if (@getimagesizefromstring(base64_decode($m[2])) === false) continue;
        q('INSERT INTO pp_photos (project_id,update_id,user_id,mime,data,caption,created_at) VALUES (?,?,?,?,?,?,?)',
          [$pid, $updateId, $uid, $m[1], $m[2], mb_substr($caption, 0, 200), now()]);
        $n++;
    }
    return $n;
}
function cover_photos(): array {   // project_id => latest photo id
    $out = [];
    foreach (all('SELECT project_id, MAX(id) pid FROM pp_photos GROUP BY project_id') as $r) $out[$r['project_id']] = $r['pid'];
    return $out;
}

function status_class(string $s): string {
    return ['Not started' => 'st-idle', 'On track' => 'st-ok', 'At risk' => 'st-warn', 'Blocked' => 'st-bad', 'On hold' => 'st-hold', 'Completed' => 'st-done'][$s] ?? 'st-idle';
}

/* ---------------- Layout ---------------- */
function page_head(string $title, string $active = '') {
    $u = user();
    $nav = [['index.php', 'Dashboard', 'dash']];
    if ($u) $nav[] = ['mine.php', 'My projects', 'mine'];
    if (is_admin()) { $pc = pending_count(); $nav[] = ['admin.php' . ($pc ? '?tab=people' : ''), 'Admin' . ($pc ? ' <span class="badge">' . $pc . '</span>' : ''), 'admin']; }
    ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?= h($title) ?> · <?= h(APP_NAME) ?></title>
<meta name="description" content="Live status of every ADYPU project: progress, responsible person, deadline and photos.">
<link rel="icon" href="assets/img/crest.png">
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans:wght@400;500;600;700&family=IBM+Plex+Mono:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/pulse.css?v=9">
<script>try{if(localStorage.getItem('pp-theme')==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
</head><body>
<header class="top">
  <a class="brand" href="index.php"><span class="logo"><img src="<?= h(LOGO_URL) ?>" alt="ADYPU"></span><span>ADYPU Project Pulse</span></a>
  <nav class="mainnav"><?php foreach ($nav as [$href, $label, $key]): ?><a href="<?= $href ?>" class="<?= $active === $key ? 'on' : '' ?>"><?= $label ?></a><?php endforeach; ?></nav>
  <div class="top-right">
    <?php if (is_admin()): ?><a class="btn-white" href="admin.php?tab=project">+ New project</a><?php endif; ?>
    <button class="icon-btn" type="button" onclick="ppTheme()" title="Light / dark">◐</button>
    <?php if ($u): ?>
    <details class="me"><summary><span class="av"><?= h(initials($u['name'])) ?></span></summary>
      <div class="menu"><b><?= h($u['name']) ?></b><small><?= h($u['email']) ?> · <?= h($u['role']) ?></small>
        <a href="mine.php">My projects</a><a href="account.php">Change password</a><a href="<?= h(DAYBOOK_URL) ?>">ADYPU Daybook</a><a href="login.php?logout=1">Sign out</a></div></details>
    <?php else: ?><a class="btn-white" href="login.php">Project lead sign in</a><?php endif; ?>
  </div>
</header>
<main class="wrap">
<?php if (DB_TEMP && is_admin()): ?><div class="flash warn"><b>Temporary storage:</b> data is kept only until the server restarts. Add the MySQL details (DB_HOST, DB_NAME, DB_USER, DB_PASS) in Render → Environment to make it permanent.</div><?php endif; ?>
<?php foreach (flash() as [$t, $m]): ?><div class="flash <?= h($t) ?>"><?= $m ?></div><?php endforeach;
}
function page_foot() { ?>
</main>
<a class="compass" href="<?= h(DAYBOOK_URL) ?>"><span>⟵</span><span><small>Back to</small>ADYPU Daybook</span></a>
<script src="assets/pulse.js?v=6"></script></body></html><?php
}
