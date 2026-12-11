<?php
require __DIR__ . '/lib.php';
require_once __DIR__ . '/demo.php';
$u = require_login();
if (!is_admin()) go('index.php');
$tab = $_GET['tab'] ?? 'projects';

/* create a user and email credentials; returns [id, message] */
function create_person(string $name, string $email, string $role, string $school, string $desg): array {
    $email = strtolower(trim($email));
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return [0, 'Invalid email: ' . h($email)];
    if ($ex = one('SELECT id FROM pp_users WHERE LOWER(email)=?', [$email])) return [$ex['id'], h($email) . ' already has a login.'];
    $pass = gen_password();
    q('INSERT INTO pp_users (name,email,role,school,designation,password_hash,must_change,created_at) VALUES (?,?,?,?,?,?,1,?)',
      [trim($name), $email, in_array($role, ['admin', 'viewer', 'member'], true) ? $role : 'member', $school, trim($desg), password_hash($pass, PASSWORD_DEFAULT), now()]);
    $id = (int) db()->lastInsertId();
    $ok = mail_credentials(['name' => $name, 'email' => $email], $pass);
    return [$id, $ok ? 'Login emailed to ' . h($email) . '.'
        : 'Account created for ' . h($email) . ' but the email could not be sent (' . h($GLOBALS['mail_error']) . '). Share manually: password <code class="copy">' . h($pass) . '</code>'];
}
function nudge(int $pid, string $kind = 'reminder'): bool {
    $p = one('SELECT p.*, o.name owner_name, o.email owner_email FROM pp_projects p JOIN pp_users o ON o.id=p.owner_id WHERE p.id=?', [$pid]);
    if (!$p) return false;
    $a = analyse($p);
    $body = '<p>Dear ' . h($p['owner_name']) . ',</p><p>This is a gentle reminder to post a status update for:</p>'
        . '<p style="background:#fef2f2;border-left:4px solid #C21B27;padding:10px 14px;border-radius:6px"><b>' . h($p['title']) . '</b><br>'
        . 'Completion: ' . (int)$p['progress'] . '% · Status: ' . h($p['status']) . '<br>Deadline: ' . fmt_date($p['deadline'])
        . ($a['days_left'] !== null ? ' (' . ($a['days_left'] < 0 ? abs($a['days_left']) . ' days overdue' : $a['days_left'] . ' days left') . ')' : '')
        . '<br>Last update: ' . ago($p['last_update_at']) . '</p>'
        . '<p><a href="' . h(APP_URL) . '/project.php?id=' . $pid . '#update" style="background:#C21B27;color:#fff;padding:10px 18px;border-radius:999px;text-decoration:none;display:inline-block">Post update</a></p>';
    $ok = send_mail($p['owner_email'], 'Status update needed: ' . $p['title'], mail_wrap('Project status reminder', $body));
    if ($ok) q('INSERT INTO pp_nudges (project_id,sent_by,kind,created_at) VALUES (?,?,?,?)', [$pid, user()['id'], $kind, now()]);
    return $ok;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'add_person') {
        [, $msg] = create_person($_POST['name'] ?? '', $_POST['email'] ?? '', $_POST['role'] ?? 'member', $_POST['school'] ?? '', $_POST['designation'] ?? '');
        flash($msg, str_contains($msg, 'could not') ? 'warn' : 'ok'); go('admin.php?tab=people');
    }
    if ($act === 'bulk_people') {
        $n = 0; $msgs = [];
        foreach (preg_split('/\r?\n/', $_POST['lines'] ?? '') as $line) {
            $c = array_map('trim', str_getcsv($line)); if (count($c) < 2 || !$c[1]) continue;
            [$id, $m] = create_person($c[0], $c[1], 'member', $c[2] ?? '', $c[3] ?? ''); $msgs[] = $m; $n++;
        }
        flash("$n people processed:<br>" . implode('<br>', $msgs)); go('admin.php?tab=people');
    }
    if ($act === 'resend') {
        $p = one('SELECT * FROM pp_users WHERE id=?', [(int)$_POST['uid']]);
        if ($p) {
            $pass = gen_password();
            q('UPDATE pp_users SET password_hash=?, must_change=1 WHERE id=?', [password_hash($pass, PASSWORD_DEFAULT), $p['id']]);
            mail_credentials($p, $pass) ? flash('New one-time password emailed to ' . h($p['email']) . '.')
                : flash('Password reset, but email failed (' . h($GLOBALS['mail_error']) . '). Share manually: <code class="copy">' . h($pass) . '</code>', 'warn');
        }
        go('admin.php?tab=people');
    }
    if ($act === 'approve') {
        $p = one("SELECT * FROM pp_users WHERE id=? AND approval='pending'", [(int)$_POST['uid']]);
        if ($p) {
            $role = in_array($_POST['role'] ?? '', ['member', 'viewer', 'admin'], true) ? $_POST['role'] : 'member';
            q("UPDATE pp_users SET approval='approved', active=1, role=? WHERE id=?", [$role, $p['id']]);
            mail_approved($p) ? flash(h($p['name']) . ' approved and informed by email.') : flash(h($p['name']) . ' approved. (Email could not be sent; please let them know they can sign in.)', 'warn');
        }
        go('admin.php?tab=people');
    }
    if ($act === 'reject') {
        q("DELETE FROM pp_users WHERE id=? AND approval='pending'", [(int)$_POST['uid']]);
        flash('Request rejected.'); go('admin.php?tab=people');
    }
    if ($act === 'role') { if ((int)$_POST['uid'] !== (int)$u['id']) q('UPDATE pp_users SET role=? WHERE id=?', [in_array($_POST['role'], ['admin', 'viewer', 'member'], true) ? $_POST['role'] : 'member', (int)$_POST['uid']]); go('admin.php?tab=people'); }
    if ($act === 'toggle_active') { if ((int)$_POST['uid'] !== (int)$u['id']) q('UPDATE pp_users SET active=1-active WHERE id=?', [(int)$_POST['uid']]); go('admin.php?tab=people'); }

    if ($act === 'save_project') {
        $pid = (int)($_POST['pid'] ?? 0);
        $owner = (int)($_POST['owner_id'] ?? 0);
        $note = '';
        if (!$owner && trim($_POST['new_owner_email'] ?? '')) {
            [$owner, $note] = create_person($_POST['new_owner_name'] ?: $_POST['new_owner_email'], $_POST['new_owner_email'], 'member', $_POST['school'] ?? '', $_POST['new_owner_desg'] ?? '');
        }
        $data = [trim($_POST['title']), trim($_POST['description'] ?? ''), $_POST['school'] ?? '', $_POST['category'] ?? '', $_POST['priority'] ?? 'Medium',
                 $owner ?: null, $_POST['start_date'] ?: today(), $_POST['deadline'] ?: null, trim($_POST['budget'] ?? ''), ($_POST['expected_date'] ?? '') ?: null];
        if ($pid) {
            q('UPDATE pp_projects SET title=?, description=?, school=?, category=?, priority=?, owner_id=?, start_date=?, deadline=?, budget=?, expected_date=?, updated_at=? WHERE id=?', [...$data, now(), $pid]);
        } else {
            $n = (int)(one('SELECT COUNT(*) c FROM pp_projects')['c'] ?? 0) + 1;
            $code = 'PRJ-' . date('y') . '-' . str_pad((string)$n, 3, '0', STR_PAD_LEFT);
            q('INSERT INTO pp_projects (title,description,school,category,priority,owner_id,start_date,deadline,budget,expected_date,code,status,progress,created_by,created_at,updated_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,0,?,?,?)',
              [...$data, $code, 'Not started', $u['id'], now(), now()]);
            $pid = (int) db()->lastInsertId();
        }
        q('DELETE FROM pp_members WHERE project_id=?', [$pid]);
        foreach ((array)($_POST['members'] ?? []) as $mid) if ((int)$mid && (int)$mid !== $owner) q('INSERT INTO pp_members (project_id,user_id) VALUES (?,?)', [$pid, (int)$mid]);
        foreach (preg_split('/\r?\n/', $_POST['tasks'] ?? '') as $i => $line) {
            $c = array_map('trim', explode('|', $line)); if ($c[0] === '') continue;
            $due = isset($c[2]) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $c[2]) ? $c[2] : null;
            q('INSERT INTO pp_tasks (project_id,title,assignee,due_date,expected_date,status,progress,sort,updated_at,updated_by) VALUES (?,?,?,?,?,?,0,?,?,?)',
              [$pid, $c[0], $c[1] ?? '', $due, $due, 'Not started', $i, now(), $u['id']]);
        }
        if (($np = sync_progress_from_tasks($pid)) !== null) q('UPDATE pp_projects SET progress=? WHERE id=?', [$np, $pid]);
        flash('Project saved. ' . $note);
        go('project.php?id=' . $pid);
    }
    if ($act === 'delete_project') {
        $pid = (int)$_POST['pid'];
        foreach (['pp_members', 'pp_milestones', 'pp_updates', 'pp_nudges', 'pp_photos'] as $t) q("DELETE FROM $t WHERE project_id=?", [$pid]);
        q('DELETE FROM pp_projects WHERE id=?', [$pid]);
        flash('Project deleted.'); go('admin.php');
    }
    if ($act === 'nudge') {
        nudge((int)$_POST['pid']) ? flash('Reminder emailed.') : flash('Reminder could not be sent: ' . h($GLOBALS['mail_error']), 'warn');
        go($_SERVER['HTTP_REFERER'] ?? 'index.php');
    }
    if ($act === 'remove_demo') { $n = remove_demo(); flash("Demo data removed ($n sample projects)."); go('admin.php'); }
    if ($act === 'nudge_quiet') {
        $sent = 0;
        foreach (all("SELECT * FROM pp_projects WHERE status<>'Completed' AND owner_id IS NOT NULL") as $p) if (analyse($p)['stale'] && nudge((int)$p['id'], 'bulk')) $sent++;
        flash("$sent reminder(s) emailed to responsible persons with no update in " . STALE_DAYS . '+ days.'); go('admin.php');
    }
}

$people = all("SELECT u.*, (SELECT COUNT(*) FROM pp_projects p WHERE p.owner_id=u.id) n FROM pp_users u WHERE COALESCE(u.approval,'approved')='approved' ORDER BY u.active DESC, u.name");
$pending = all("SELECT * FROM pp_users WHERE approval='pending' ORDER BY created_at");
$edit = isset($_GET['edit']) ? one('SELECT * FROM pp_projects WHERE id=?', [(int)$_GET['edit']]) : null;
$editMembers = $edit ? array_column(all('SELECT user_id FROM pp_members WHERE project_id=?', [$edit['id']]), 'user_id') : [];
page_head('Admin', 'admin');
?>
<div class="tabs">
  <a href="?tab=projects" class="<?= $tab === 'projects' ? 'on' : '' ?>">Projects</a>
  <a href="?tab=project" class="<?= $tab === 'project' ? 'on' : '' ?>"><?= $edit ? 'Edit project' : '+ New project' ?></a>
  <a href="?tab=people" class="<?= $tab === 'people' ? 'on' : '' ?>">People &amp; logins<?= $pending ? ' <span class="badge">' . count($pending) . '</span>' : '' ?></a>
</div>

<?php if ($tab === 'projects'): $list = all('SELECT p.*, o.name owner_name, (SELECT MAX(created_at) FROM pp_nudges n WHERE n.project_id=p.id) last_nudge FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id ORDER BY p.created_at DESC'); ?>
<div class="card table-card">
  <div class="card-head"><h3>All projects</h3>
    <div class="row-end">
    <?php if (one("SELECT id FROM pp_projects WHERE code LIKE 'DEMO-%'")): ?><form method="post" onsubmit="return confirm('Remove all sample (demo) projects and people? Your own data is not touched.')"><?= csrf_field() ?><input type="hidden" name="action" value="remove_demo"><button class="btn-ghost">🧹 Remove demo data</button></form><?php endif; ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="nudge_quiet"><button class="btn-ghost" onclick="return confirm('Email a reminder to everyone whose project has had no update for <?= STALE_DAYS ?>+ days?')">✉ Remind all quiet projects</button></form></div></div>
  <table class="grid">
    <thead><tr><th>Code</th><th>Project</th><th>Responsible</th><th>Deadline</th><th>Status</th><th>Last reminder</th><th></th></tr></thead>
    <tbody><?php foreach ($list as $p): ?>
      <tr><td class="code"><?= h($p['code']) ?></td><td><a href="project.php?id=<?= $p['id'] ?>"><b><?= h($p['title']) ?></b></a><small class="muted"><?= h($p['school']) ?></small></td>
        <td><?= h($p['owner_name'] ?? '—') ?></td><td><?= fmt_date($p['deadline']) ?></td><td><span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span></td>
        <td class="small muted"><?= $p['last_nudge'] ? ago($p['last_nudge']) : '—' ?></td>
        <td class="actions"><a class="btn-mini" href="?tab=project&edit=<?= $p['id'] ?>">Edit</a>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="nudge"><input type="hidden" name="pid" value="<?= $p['id'] ?>"><button class="btn-mini">Nudge</button></form>
          <form method="post" onsubmit="return confirm('Delete this project and all its updates? This cannot be undone.')"><?= csrf_field() ?><input type="hidden" name="action" value="delete_project"><input type="hidden" name="pid" value="<?= $p['id'] ?>"><button class="btn-mini danger">Delete</button></form></td></tr>
    <?php endforeach; if (!$list): ?><tr><td colspan="7" class="empty">No projects yet. <a href="?tab=project">Create the first one →</a></td></tr><?php endif; ?></tbody>
  </table>
</div>

<?php elseif ($tab === 'project'): ?>
<form method="post" class="card form-grid"><?= csrf_field() ?><input type="hidden" name="action" value="save_project"><input type="hidden" name="pid" value="<?= (int)($edit['id'] ?? 0) ?>">
  <h3 class="span2"><?= $edit ? 'Edit ' . h($edit['code']) : 'New project' ?></h3>
  <label class="span2">Project title *<input name="title" required value="<?= h($edit['title'] ?? '') ?>"></label>
  <label class="span2">Description / objective<textarea name="description" rows="3"><?= h($edit['description'] ?? '') ?></textarea></label>
  <label>School / office<select name="school"><?php foreach (SCHOOLS as $s): ?><option <?= ($edit['school'] ?? '') === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select></label>
  <label>Category<select name="category"><?php foreach (CATEGORIES as $s): ?><option <?= ($edit['category'] ?? '') === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select></label>
  <label>Priority<select name="priority"><?php foreach (['High', 'Medium', 'Low'] as $s): ?><option <?= ($edit['priority'] ?? 'Medium') === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></label>
  <label>Budget (optional)<input name="budget" placeholder="₹" value="<?= h($edit['budget'] ?? '') ?>"></label>
  <label>Start date<input type="date" name="start_date" value="<?= h($edit['start_date'] ?? today()) ?>"></label>
  <label>🎯 Deadline *<input type="date" name="deadline" required value="<?= h($edit['deadline'] ?? '') ?>"></label>
  <label>🏁 Expected completion<input type="date" name="expected_date" value="<?= h($edit['expected_date'] ?? '') ?>"></label>
  <fieldset class="span2"><legend>Responsible person</legend>
    <label>Choose existing<select name="owner_id" id="ownerSel"><option value="0">— New person (login will be emailed) —</option>
      <?php foreach ($people as $pp): if (!$pp['active']) continue; ?><option value="<?= $pp['id'] ?>" <?= ($edit['owner_id'] ?? -1) == $pp['id'] ? 'selected' : '' ?>><?= h($pp['name']) ?> · <?= h($pp['email']) ?></option><?php endforeach; ?></select></label>
    <div class="three" id="newOwner">
      <label>Name<input name="new_owner_name" placeholder="Dr. …"></label>
      <label>Official email<input type="email" name="new_owner_email" placeholder="name@adypu.edu.in"></label>
      <label>Designation<input name="new_owner_desg" placeholder="Assistant Professor"></label>
    </div></fieldset>
  <label class="span2">Team members (can also post updates)
    <select name="members[]" multiple size="5"><?php foreach ($people as $pp): if (!$pp['active']) continue; ?><option value="<?= $pp['id'] ?>" <?= in_array($pp['id'], $editMembers) ? 'selected' : '' ?>><?= h($pp['name']) ?></option><?php endforeach; ?></select>
    <small class="muted">Hold Ctrl / Cmd to pick several.</small></label>
  <label class="span2"><?= $edit ? 'Add more tasks' : 'Tasks (optional)' ?> — one per line: <code>Task | Assigned to | Due date YYYY-MM-DD</code>
    <textarea name="tasks" rows="4" placeholder="Finalise requirements | Dr. Priya Shah | 2027-01-10&#10;Issue work order | Mrs. Kavita Rao | 2027-01-25&#10;Installation & handover | Mr. Sagar More | 2027-02-28"></textarea>
    <small class="muted">The incharge can add and update tasks later on the project page. Project % = average of task progress.</small></label>
  <div class="span2 row-end"><a class="btn-ghost" href="admin.php">Cancel</a><button class="btn-red">Save project</button></div>
</form>

<?php else: ?>
<?php if ($pending): ?>
<div class="card pending-card">
  <div class="card-head"><h3>🔔 Account requests waiting for approval</h3><span class="muted small"><?= count($pending) ?> pending</span></div>
  <?php foreach ($pending as $pp): ?>
    <div class="req">
      <span class="av"><?= h(initials($pp['name'])) ?></span>
      <div class="grow"><b><?= h($pp['name']) ?></b> <small class="muted"><?= h($pp['email']) ?> · <?= h($pp['designation']) ?> · <?= h($pp['school']) ?><?= $pp['phone'] ? ' · ' . h($pp['phone']) : '' ?></small>
        <?php if ($pp['note']): ?><small>“<?= h($pp['note']) ?>”</small><?php endif; ?><small class="muted">Requested <?= ago($pp['created_at']) ?></small></div>
      <form method="post" class="req-act"><?= csrf_field() ?><input type="hidden" name="action" value="approve"><input type="hidden" name="uid" value="<?= $pp['id'] ?>">
        <select name="role"><option value="member">Member: updates own projects</option><option value="viewer">Viewer: sees all</option><option value="admin">Admin</option></select>
        <button class="btn-red">✓ Approve</button></form>
      <form method="post" onsubmit="return confirm('Reject this request?')"><?= csrf_field() ?><input type="hidden" name="action" value="reject"><input type="hidden" name="uid" value="<?= $pp['id'] ?>"><button class="btn-mini danger">Reject</button></form>
    </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<section class="duo">
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="add_person">
    <h3>Add a person</h3><p class="muted small">They get an email with their login and a <b>one-time password</b>. At first sign-in they set their own password. People can also request an account themselves from the sign-in page.</p>
    <label>Name<input name="name" required></label>
    <label>Official email<input type="email" name="email" required></label>
    <div class="two"><label>School<select name="school"><?php foreach (SCHOOLS as $s): ?><option><?= h($s) ?></option><?php endforeach; ?></select></label>
      <label>Role<select name="role"><option value="member">Member — updates own projects</option><option value="viewer">Viewer — sees all (Deans, VC)</option><option value="admin">Admin — manages everything</option></select></label></div>
    <label>Designation<input name="designation"></label>
    <button class="btn-red wide">Create &amp; email login</button>
  </form>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="bulk_people">
    <h3>Bulk add</h3><p class="muted small">Paste one person per line: <code>Name, email, School, Designation</code> (e.g. from Excel saved as CSV).</p>
    <textarea name="lines" rows="9" placeholder="Dr. Priya Shah, priya.shah@adypu.edu.in, School of Engineering, Associate Professor"></textarea>
    <button class="btn-ghost wide">Create all &amp; email logins</button>
  </form>
</section>
<div class="card table-card">
  <table class="grid">
    <thead><tr><th>Name</th><th>Email</th><th>School</th><th>Role</th><th>Projects</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody><?php foreach ($people as $pp): ?>
      <tr class="<?= $pp['active'] ? '' : 'off' ?>"><td><div class="who"><span class="av sm"><?= h(initials($pp['name'])) ?></span><div><?= h($pp['name']) ?><small class="muted"><?= h($pp['designation']) ?></small></div></div></td>
        <td><?= h($pp['email']) ?></td><td class="small"><?= h($pp['school']) ?></td>
        <td><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="uid" value="<?= $pp['id'] ?>">
          <select name="role" onchange="this.form.submit()" <?= $pp['id'] == $u['id'] ? 'disabled' : '' ?>><?php foreach (['member', 'viewer', 'admin'] as $r): ?><option <?= $pp['role'] === $r ? 'selected' : '' ?>><?= $r ?></option><?php endforeach; ?></select></form></td>
        <td class="mono"><?= (int)$pp['n'] ?></td>
        <td class="small muted"><?= $pp['last_login'] ? ago($pp['last_login']) : ($pp['must_change'] ? 'not yet' : '—') ?></td>
        <td class="actions"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="resend"><input type="hidden" name="uid" value="<?= $pp['id'] ?>"><button class="btn-mini" title="Email a new one-time password">Send new password</button></form>
          <?php if ($pp['id'] != $u['id']): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_active"><input type="hidden" name="uid" value="<?= $pp['id'] ?>"><button class="btn-mini"><?= $pp['active'] ? 'Disable' : 'Enable' ?></button></form><?php endif; ?></td></tr>
    <?php endforeach; ?></tbody>
  </table>
</div>
<?php endif; ?>
<?php page_foot();
