<?php
require __DIR__ . '/lib.php';
if (isset($_GET['logout'])) { session_destroy(); session_name('PP_SESS'); session_start(); flash('Signed out.'); go('login.php'); }
if (!one("SELECT id FROM pp_users WHERE role='admin' AND password_hash<>''")) go('install.php');
if (user()) go('mine.php');

$mode = in_array($_GET['mode'] ?? '', ['register', 'forgot', 'reset'], true) ? $_GET['mode'] : 'login';
$err = '';
$val = fn($k) => h($_POST[$k] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $action = $_POST['action'] ?? 'login';
    $email = strtolower(trim($_POST['email'] ?? ''));

    /* ---------- sign in ---------- */
    if ($action === 'login') {
        $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
        $u = one('SELECT * FROM pp_users WHERE LOWER(email)=?', [$email]);
        if ($_SESSION['tries'] > 8) $err = 'Too many attempts. Please wait a few minutes and try again.';
        elseif (!$u || !$u['password_hash'] || !password_verify($_POST['password'] ?? '', $u['password_hash'])) $err = 'Email or password is not correct.';
        elseif (($u['approval'] ?? 'approved') === 'pending') $err = 'Your account request is waiting for approval by the admin. You will get an email once it is approved.';
        elseif (!$u['active']) $err = 'This account is disabled. Please contact the admin.';
        else {
            session_regenerate_id(true);
            $_SESSION['uid'] = $u['id']; $_SESSION['tries'] = 0;
            q('UPDATE pp_users SET last_login=? WHERE id=?', [now(), $u['id']]);
            go($u['must_change'] ? 'account.php' : 'mine.php');
        }
        $mode = 'login';
    }

    /* ---------- request an account ---------- */
    if ($action === 'register') {
        $mode = 'register';
        $name = trim($_POST['name'] ?? ''); $p1 = $_POST['p1'] ?? ''; $p2 = $_POST['p2'] ?? '';
        if (!$name || !filter_var($email, FILTER_VALIDATE_EMAIL)) $err = 'Please enter your name and a valid email.';
        elseif (strlen($p1) < 8) $err = 'Choose a password of at least 8 characters.';
        elseif ($p1 !== $p2) $err = 'The two passwords do not match.';
        elseif ($ex = one('SELECT approval FROM pp_users WHERE LOWER(email)=?', [$email]))
            $err = ($ex['approval'] ?? '') === 'pending' ? 'A request with this email is already waiting for approval.' : 'This email already has an account. Use “Forgot password” if you cannot sign in.';
        else {
            $row = ['name' => $name, 'email' => $email, 'school' => $_POST['school'] ?? '', 'designation' => trim($_POST['designation'] ?? ''), 'note' => trim($_POST['note'] ?? '')];
            q("INSERT INTO pp_users (name,email,role,school,designation,phone,password_hash,must_change,active,approval,note,created_at) VALUES (?,?,'member',?,?,?,?,0,1,'pending',?,?)",
              [$row['name'], $email, $row['school'], $row['designation'], trim($_POST['phone'] ?? ''), password_hash($p1, PASSWORD_DEFAULT), mb_substr($row['note'], 0, 300), now()]);
            mail_admin_new_request($row);
            flash('Thank you! Your request has been sent to the admin. You will get an email when it is approved, and then you can sign in.');
            go('login.php');
        }
    }

    /* ---------- forgot password: send a one-time code ---------- */
    if ($action === 'forgot') {
        $u = one("SELECT * FROM pp_users WHERE LOWER(email)=? AND active=1 AND approval='approved'", [$email]);
        $_SESSION['otp_req'] = ($_SESSION['otp_req'] ?? 0) + 1;
        if ($_SESSION['otp_req'] > 5) { $err = 'Too many requests. Please try again later.'; $mode = 'forgot'; }
        else {
            $sent = true;
            if ($u) {
                $code = (string) random_int(100000, 999999);
                q('UPDATE pp_users SET otp_hash=?, otp_expires=? WHERE id=?', [password_hash($code, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 900), $u['id']]);
                $sent = mail_otp($u, $code);
            }
            $_SESSION['reset_email'] = $email;
            if (!$sent) { $err = 'We could not send the email right now. Please ask the admin to reset your password from Admin → People.'; $mode = 'forgot'; }
            else { flash('If this email has an account, a 6-digit code has been sent to it. It is valid for 15 minutes.'); go('login.php?mode=reset'); }
        }
    }

    /* ---------- reset with the code ---------- */
    if ($action === 'reset') {
        $mode = 'reset';
        $_SESSION['otp_tries'] = ($_SESSION['otp_tries'] ?? 0) + 1;
        $u = one("SELECT * FROM pp_users WHERE LOWER(email)=? AND active=1 AND approval='approved'", [$email]);
        $p1 = $_POST['p1'] ?? ''; $p2 = $_POST['p2'] ?? '';
        if ($_SESSION['otp_tries'] > 6) $err = 'Too many wrong codes. Please request a new code.';
        elseif (!$u || !$u['otp_hash'] || strtotime($u['otp_expires'] ?? '') < time() || !password_verify(trim($_POST['code'] ?? ''), $u['otp_hash'])) $err = 'The code is wrong or has expired.';
        elseif (strlen($p1) < 8) $err = 'Choose a password of at least 8 characters.';
        elseif ($p1 !== $p2) $err = 'The two passwords do not match.';
        else {
            q("UPDATE pp_users SET password_hash=?, must_change=0, otp_hash='', otp_expires=NULL WHERE id=?", [password_hash($p1, PASSWORD_DEFAULT), $u['id']]);
            $_SESSION['otp_tries'] = 0; $_SESSION['otp_req'] = 0;
            flash('Password changed. Please sign in with your new password.');
            go('login.php');
        }
    }
}
page_head($mode === 'register' ? 'Request an account' : 'Sign in');
?>
<div class="auth">
  <section class="auth-side">
    <img class="wordmark" src="<?= h(WORDMARK_URL) ?>" alt="Ajeenkya D Y Patil University">
    <div class="pulse-mark"><svg viewBox="0 0 120 40"><polyline points="0,20 30,20 40,6 52,34 62,12 70,20 120,20" /></svg></div>
    <h1>Every project.<br>One heartbeat.</h1>
    <p>Project incharges sign in to post a short weekly update with photos. Everyone can see the progress, the person responsible, the deadline and the expected completion date on the open dashboard.</p>
    <ul class="ticks"><li>Weekly status in under a minute</li><li>Photos straight from your phone</li><li>Tasks with who is doing what</li></ul>
  </section>

  <section class="card auth-card">
    <?php if ($err): ?><div class="flash bad"><?= h($err) ?></div><?php endif; ?>

    <?php if ($mode === 'register'): ?>
      <h2>Request an account</h2><p class="muted">Fill in your details. The admin will approve your request, and you'll get an email.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="register">
        <label>Full name *<input name="name" required value="<?= $val('name') ?>" placeholder="Dr. / Prof. …"></label>
        <label>Official email *<input type="email" name="email" required value="<?= $val('email') ?>" placeholder="name@adypu.edu.in"></label>
        <div class="two">
          <label>School / office<select name="school"><?php foreach (SCHOOLS as $sc): ?><option <?= ($_POST['school'] ?? '') === $sc ? 'selected' : '' ?>><?= h($sc) ?></option><?php endforeach; ?></select></label>
          <label>Designation<input name="designation" value="<?= $val('designation') ?>"></label>
        </div>
        <label>Mobile (optional)<input name="phone" value="<?= $val('phone') ?>"></label>
        <label>Which project(s) do you handle? (optional)<input name="note" value="<?= $val('note') ?>" placeholder="e.g. AI lab setup"></label>
        <div class="two">
          <label>Choose a password *<input type="password" name="p1" required minlength="8"></label>
          <label>Repeat password *<input type="password" name="p2" required minlength="8"></label>
        </div>
        <button class="btn-red wide">Send request</button></form>
      <p class="small center">Already have an account? <a href="login.php">Sign in</a></p>

    <?php elseif ($mode === 'forgot'): ?>
      <h2>Forgot password?</h2><p class="muted">Enter your email. We'll send you a 6-digit one-time code.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="forgot">
        <label>Official email<input type="email" name="email" required autofocus value="<?= h($_POST['email'] ?? '') ?>"></label>
        <button class="btn-red wide">Send code</button></form>
      <p class="small center"><a href="login.php">← Back to sign in</a></p>

    <?php elseif ($mode === 'reset'): ?>
      <h2>Set a new password</h2><p class="muted">Enter the 6-digit code from your email and choose a new password.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="reset">
        <label>Official email<input type="email" name="email" required value="<?= h($_POST['email'] ?? ($_SESSION['reset_email'] ?? '')) ?>"></label>
        <label>6-digit code<input name="code" required inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="otp" autocomplete="one-time-code" autofocus></label>
        <div class="two">
          <label>New password<input type="password" name="p1" required minlength="8"></label>
          <label>Repeat password<input type="password" name="p2" required minlength="8"></label>
        </div>
        <button class="btn-red wide">Change password</button></form>
      <p class="small center">Didn't get it? <a href="login.php?mode=forgot">Send a new code</a></p>

    <?php else: ?>
      <h2>Sign in</h2><p class="muted">For project incharges and staff.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="login">
        <label>Official email<input type="email" name="email" required autofocus value="<?= h($_POST['email'] ?? '') ?>"></label>
        <label>Password <a class="small fp" href="login.php?mode=forgot">Forgot password?</a><input type="password" name="password" required></label>
        <button class="btn-red wide">Sign in</button></form>
      <div class="or"><span>New here?</span></div>
      <a class="btn-ghost wide" href="login.php?mode=register">Request an account</a>
      <p class="small muted center">Got a one-time password by email? Use it here to sign in, then set your own password.</p>
    <?php endif; ?>
  </section>
</div>
<?php page_foot();
