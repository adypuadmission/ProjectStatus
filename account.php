<?php
require __DIR__ . '/lib.php';
$u = user(); if (!$u) go('login.php');
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $cur = $_POST['cur'] ?? ''; $p1 = $_POST['p1'] ?? ''; $p2 = $_POST['p2'] ?? '';
    if (!password_verify($cur, $u['password_hash'])) $err = 'Current password is not correct.';
    elseif (strlen($p1) < 8) $err = 'Use at least 8 characters.';
    elseif ($p1 !== $p2) $err = 'The two new passwords do not match.';
    else {
        q('UPDATE pp_users SET password_hash=?, must_change=0, phone=? WHERE id=?', [password_hash($p1, PASSWORD_DEFAULT), trim($_POST['phone'] ?? $u['phone']), $u['id']]);
        flash('Password updated.');
        go($u['role'] === 'member' ? 'mine.php' : 'index.php');
    }
}
page_head('My account');
?>
<div class="card narrow">
  <h2><?= $u['must_change'] ? 'Welcome! Set your own password' : 'Change password' ?></h2>
  <p class="muted"><?= h($u['name']) ?> · <?= h($u['email']) ?></p>
  <?php if ($err): ?><div class="flash bad"><?= h($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label><?= $u['must_change'] ? 'One-time password (from your email)' : 'Current password' ?><input type="password" name="cur" required></label>
    <label>New password<input type="password" name="p1" required minlength="8"></label>
    <label>Repeat new password<input type="password" name="p2" required minlength="8"></label>
    <label>Mobile (optional)<input name="phone" value="<?= h($u['phone']) ?>"></label>
    <button class="btn-red wide">Save</button>
  </form>
</div>
<?php page_foot();
