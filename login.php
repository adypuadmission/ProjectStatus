<?php
require __DIR__ . '/lib.php';
if (isset($_GET['logout'])) { session_destroy(); session_name('PP_SESS'); session_start(); flash('Signed out.'); go('login.php'); }
if (!one('SELECT id FROM pp_users WHERE role=\'admin\' AND password_hash<>\'\'')) go('install.php');
if (user()) go('index.php');

$err = ''; $mode = $_GET['mode'] ?? 'login';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $email = strtolower(trim($_POST['email'] ?? ''));
    $u = one('SELECT * FROM pp_users WHERE LOWER(email)=? AND active=1', [$email]);
    if (($_POST['action'] ?? '') === 'forgot') {
        if ($u) {
            $pass = gen_password();
            q('UPDATE pp_users SET password_hash=?, must_change=1 WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $u['id']]);
            mail_credentials($u, $pass);
        }
        flash('If that email has an account, a new temporary password has been sent to it.');
        go('login.php');
    }
    $_SESSION['tries'] = ($_SESSION['tries'] ?? 0) + 1;
    if ($_SESSION['tries'] > 8) { $err = 'Too many attempts. Close the browser and try again later.'; }
    elseif ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
        session_regenerate_id(true);
        $_SESSION['uid'] = $u['id']; $_SESSION['tries'] = 0;
        q('UPDATE pp_users SET last_login=? WHERE id=?', [now(), $u['id']]);
        go($u['must_change'] ? 'account.php' : ($u['role'] === 'member' ? 'mine.php' : 'index.php'));
    } else { $err = 'Email or password is not correct.'; }
}
page_head('Sign in');
?>
<div class="auth">
  <section class="auth-side">
    <img class="wordmark" src="<?= h(WORDMARK_URL) ?>" alt="Ajeenkya D Y Patil University">
    <div class="pulse-mark"><svg viewBox="0 0 120 40"><polyline points="0,20 30,20 40,6 52,34 62,12 70,20 120,20" /></svg></div>
    <h1>Every project.<br>One heartbeat.</h1>
    <p>Project leads sign in with the login emailed to them and post a short weekly update. The university dashboard shows progress, responsible person, deadline and a forecast of whether each project will finish on time.</p>
    <ul class="ticks"><li>Weekly status in under a minute</li><li>Deadline forecast from real progress</li><li>Health score with the reasons behind it</li></ul>
  </section>
  <section class="card auth-card">
    <?php if ($mode === 'forgot'): ?>
      <h2>Reset password</h2><p class="muted">We'll email a new temporary password.</p>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="forgot">
        <label>Official email<input type="email" name="email" required autofocus></label>
        <button class="btn-red wide">Send new password</button></form>
      <p class="small"><a href="login.php">← Back to sign in</a></p>
    <?php else: ?>
      <h2>Sign in</h2><p class="muted">Use the email and password sent to your mailbox.</p>
      <?php if ($err): ?><div class="flash bad"><?= h($err) ?></div><?php endif; ?>
      <form method="post"><?= csrf_field() ?>
        <label>Official email<input type="email" name="email" required autofocus value="<?= h($_POST['email'] ?? '') ?>"></label>
        <label>Password<input type="password" name="password" required></label>
        <button class="btn-red wide">Sign in</button></form>
      <p class="small"><a href="login.php?mode=forgot">Forgot password?</a></p>
    <?php endif; ?>
  </section>
</div>
<?php page_foot();
