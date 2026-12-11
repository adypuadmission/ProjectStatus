<?php
/* One-time setup: creates the tables and the first admin password. Locks itself afterwards. */
require __DIR__ . '/lib.php';
if (one('SELECT id FROM pp_users WHERE role=\'admin\' AND password_hash<>\'\'')) { flash('Setup is already complete. Please sign in.'); go('login.php'); }
$err = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $name = trim($_POST['name'] ?? ''); $p1 = $_POST['p1'] ?? ''; $p2 = $_POST['p2'] ?? '';
    if (strlen($p1) < 8) $err = 'Use at least 8 characters.';
    elseif ($p1 !== $p2) $err = 'The two passwords do not match.';
    else {
        $hash = password_hash($p1, PASSWORD_DEFAULT);
        if ($u = one('SELECT id FROM pp_users WHERE LOWER(email)=?', [strtolower(ADMIN_EMAIL)]))
            q('UPDATE pp_users SET name=?, role=\'admin\', password_hash=?, must_change=0 WHERE id=?', [$name, $hash, $u['id']]);
        else
            q('INSERT INTO pp_users (name,email,role,school,designation,password_hash,must_change,created_at) VALUES (?,?,?,?,?,?,0,?)',
              [$name, ADMIN_EMAIL, 'admin', 'University Office', 'Administrator', $hash, now()]);
        flash('Setup complete. Sign in with ' . h(ADMIN_EMAIL) . '.');
        go('login.php');
    }
}
page_head('Setup');
?>
<div class="card narrow">
  <h2>Set up Project Pulse</h2>
  <p class="muted">Tables were created in your database. Set the administrator password for <b><?= h(ADMIN_EMAIL) ?></b> (change the address in <code>config.php</code> first if needed).</p>
  <?php if ($err): ?><div class="flash bad"><?= h($err) ?></div><?php endif; ?>
  <form method="post"><?= csrf_field() ?>
    <label>Your name<input name="name" required value="Dr. Atul Kathole"></label>
    <label>Password<input type="password" name="p1" required minlength="8"></label>
    <label>Repeat password<input type="password" name="p2" required minlength="8"></label>
    <button class="btn-red wide">Finish setup</button>
  </form>
</div>
<?php page_foot();
