<?php
require __DIR__ . '/lib.php';
$u = user();
if ($u && $u['must_change']) go('account.php');
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = one('SELECT p.*, o.name owner_name, o.email owner_email, o.phone owner_phone, o.designation owner_desg FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id WHERE p.id=?', [$id]);
if (!$p) { http_response_code(404); page_head('Not found'); echo '<div class="card narrow"><h2>Project not found</h2><a href="index.php">← Back</a></div>'; page_foot(); exit; }
$canEdit = $u ? can_update($p) : false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'update') {
        $status = in_array($_POST['status'] ?? '', STATUSES, true) ? $_POST['status'] : $p['status'];
        $auto = sync_progress_from_tasks($id) ?? sync_progress_from_milestones($id);
        $prog = $auto ?? max(0, min(100, (int)($_POST['progress'] ?? $p['progress'])));
        if ($status === 'Completed') $prog = 100;
        if ($prog === 100 && $status !== 'Completed' && !empty($_POST['mark_done'])) $status = 'Completed';
        $note = trim($_POST['note'] ?? '');
        $photos = array_filter((array)($_POST['photos'] ?? []));
        if ($note === '' && !$photos) { flash('Please write one line on what was done, or add a photo.', 'bad'); go("project.php?id=$id#update"); }
        if ($note === '') $note = 'Photo update';
        q('INSERT INTO pp_updates (project_id,user_id,progress,status,confidence,note,blockers,next_steps,help_needed,link,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$id, $u['id'], $prog, $status, max(1, min(5, (int)($_POST['confidence'] ?? 3))), $note, trim($_POST['blockers'] ?? ''), trim($_POST['next_steps'] ?? ''),
           trim($_POST['help_needed'] ?? ''), trim($_POST['link'] ?? ''), now()]);
        $upId = (int) db()->lastInsertId();
        $nPh = $photos ? save_photos($id, (int)$u['id'], $upId, $photos, trim($_POST['caption'] ?? '')) : 0;
        $expd = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['expected_date'] ?? '') ? $_POST['expected_date'] : $p['expected_date'];
        q('UPDATE pp_projects SET progress=?, status=?, updated_at=?, last_update_at=?, completed_at=?, expected_date=? WHERE id=?',
          [$prog, $status, now(), now(), $status === 'Completed' ? ($p['completed_at'] ?: now()) : null, $expd, $id]);
        flash('Status update saved' . ($nPh ? " with $nPh photo" . ($nPh > 1 ? 's' : '') : '') . '. Thank you!');
        go("project.php?id=$id");
    }
    $dt = fn($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)$v) ? $v : null;
    if ($act === 'add_task' || $act === 'save_task') {
        $title = trim($_POST['title'] ?? '');
        $tst = in_array($_POST['status'] ?? '', TASK_STATUSES, true) ? $_POST['status'] : 'Not started';
        $tp = $tst === 'Done' ? 100 : max(0, min(100, (int)($_POST['progress'] ?? 0)));
        $row = [$title, trim($_POST['assignee'] ?? ''), $dt($_POST['due_date'] ?? ''), $dt($_POST['expected_date'] ?? ''), $tst, $tp, trim($_POST['note'] ?? ''), now(), $u['id']];
        if ($title !== '') {
            if ($act === 'add_task') q('INSERT INTO pp_tasks (title,assignee,due_date,expected_date,status,progress,note,updated_at,updated_by,project_id,sort) VALUES (?,?,?,?,?,?,?,?,?,?,99)', [...$row, $id]);
            else q('UPDATE pp_tasks SET title=?,assignee=?,due_date=?,expected_date=?,status=?,progress=?,note=?,updated_at=?,updated_by=? WHERE id=? AND project_id=?', [...$row, (int)$_POST['tid'], $id]);
            $np = sync_progress_from_tasks($id);
            q('UPDATE pp_projects SET progress=?, updated_at=?, last_update_at=? WHERE id=?', [$np, now(), now(), $id]);
            flash('Task saved. Project is now ' . $np . '% complete.');
        }
        go("project.php?id=$id#tasks");
    }
    if ($act === 'delete_task') {
        q('DELETE FROM pp_tasks WHERE id=? AND project_id=?', [(int)$_POST['tid'], $id]);
        $np = sync_progress_from_tasks($id); if ($np !== null) q('UPDATE pp_projects SET progress=? WHERE id=?', [$np, $id]);
        go("project.php?id=$id#tasks");
    }
    if ($act === 'toggle_ms') {
        $m = one('SELECT * FROM pp_milestones WHERE id=? AND project_id=?', [(int)$_POST['mid'], $id]);
        if ($m) {
            q('UPDATE pp_milestones SET done=?, done_at=? WHERE id=?', [$m['done'] ? 0 : 1, $m['done'] ? null : now(), $m['id']]);
            $np = sync_progress_from_milestones($id);
            q('UPDATE pp_projects SET progress=?, updated_at=? WHERE id=?', [$np, now(), $id]);
            flash('Milestone ' . ($m['done'] ? 'reopened' : 'ticked') . ". Progress is now $np%. Post an update below to log it on the timeline.");
        }
        go("project.php?id=$id#milestones");
    }
    if ($act === 'add_ms') {
        $t = trim($_POST['title'] ?? '');
        if ($t !== '') q('INSERT INTO pp_milestones (project_id,title,due_date,weight,sort) VALUES (?,?,?,?,?)', [$id, $t, $_POST['due'] ?: null, max(1, (int)($_POST['weight'] ?? 1)), 99]);
        $np = sync_progress_from_milestones($id); q('UPDATE pp_projects SET progress=? WHERE id=?', [$np, $id]);
        go("project.php?id=$id#milestones");
    }
}

$hist = all('SELECT up.*, us.name uname FROM pp_updates up LEFT JOIN pp_users us ON us.id=up.user_id WHERE project_id=? ORDER BY created_at', [$id]);
$a = analyse($p, $hist);
$ms = all('SELECT * FROM pp_milestones WHERE project_id=? ORDER BY sort, due_date, id', [$id]);
$team = all('SELECT us.name, us.email, us.designation FROM pp_members m JOIN pp_users us ON us.id=m.user_id WHERE m.project_id=?', [$id]);
$last = $hist ? end($hist) : null;
$photos = all('SELECT id, update_id, caption, created_at FROM pp_photos WHERE project_id=? ORDER BY id DESC', [$id]);
$photosByUpdate = [];
foreach ($photos as $ph) if ($ph['update_id']) $photosByUpdate[$ph['update_id']][] = $ph;
$tasks = all('SELECT * FROM pp_tasks WHERE project_id=? ORDER BY sort, due_date, id', [$id]);
$auto = $tasks ? sync_progress_from_tasks($id) : ($ms ? sync_progress_from_milestones($id) : null);
$names = array_column(all('SELECT name FROM pp_users WHERE active=1 ORDER BY name'), 'name');

/* progress-vs-plan chart */
function plan_chart(array $p, array $hist): string {
    $W = 560; $H = 170; $L = 34; $B = 22; $T = 10; $R = 10;
    $s = strtotime($p['start_date'] ?: substr($p['created_at'], 0, 10));
    $e = $p['deadline'] ? strtotime($p['deadline']) : strtotime('+30 day');
    $last = $hist ? strtotime(end($hist)['created_at']) : time();
    $x1 = max($e, time(), $last) + 3 * 86400; $sp = max(1, $x1 - $s);
    $X = fn($t) => round($L + ($t - $s) / $sp * ($W - $L - $R), 1);
    $Y = fn($v) => round($T + (100 - $v) / 100 * ($H - $T - $B), 1);
    $o = '<svg viewBox="0 0 ' . $W . ' ' . $H . '" class="plan">';
    foreach ([0, 50, 100] as $g) $o .= '<line x1="' . $L . '" x2="' . ($W - $R) . '" y1="' . $Y($g) . '" y2="' . $Y($g) . '" class="gl"/><text x="' . ($L - 6) . '" y="' . ($Y($g) + 4) . '" text-anchor="end">' . $g . '%</text>';
    $o .= '<line class="ideal" x1="' . $X($s) . '" y1="' . $Y(0) . '" x2="' . $X($e) . '" y2="' . $Y(100) . '"/>';
    $o .= '<line class="today" x1="' . $X(time()) . '" x2="' . $X(time()) . '" y1="' . $T . '" y2="' . ($H - $B) . '"/><text class="tl" x="' . $X(time()) . '" y="' . ($H - 6) . '" text-anchor="middle">today</text>';
    if ($p['deadline']) $o .= '<text class="tl" x="' . $X($e) . '" y="' . ($H - 6) . '" text-anchor="middle">deadline</text>';
    $pts = [$X($s) . ',' . $Y(0)];
    foreach ($hist as $h) $pts[] = $X(strtotime($h['created_at'])) . ',' . $Y((int)$h['progress']);
    if (count($pts) > 1) {
        $o .= '<polyline class="actual" points="' . implode(' ', $pts) . '"/>';
        foreach (array_slice($pts, 1) as $pt) { [$cx, $cy] = explode(',', $pt); $o .= '<circle cx="' . $cx . '" cy="' . $cy . '" r="3.2"/>'; }
    }
    return $o . '</svg>';
}

page_head($p['title']);
?>
<p class="crumbs"><a href="index.php">← All projects</a></p>
<section class="phead card">
  <div class="grow">
    <div class="eyebrow"><span class="code"><?= h($p['code']) ?></span> <?= h($p['school']) ?> · <?= h($p['category']) ?> · <span class="prio p-<?= strtolower($p['priority']) ?>"><?= h($p['priority']) ?> priority</span></div>
    <h1><?= h($p['title']) ?></h1>
    <?php if ($p['description']): ?><p class="muted"><?= nl2br(h($p['description'])) ?></p><?php endif; ?>
    <div class="facts">
      <div><small>Responsible</small><div class="who"><span class="av sm"><?= h(initials($p['owner_name'] ?? '?')) ?></span><div><b><?= h($p['owner_name'] ?? 'Unassigned') ?></b><small class="muted"><?= h($p['owner_desg']) ?></small></div></div></div>
      <div><small>Start</small><b><?= fmt_date($p['start_date']) ?></b></div>
      <div><small>🎯 Deadline</small><b><?= fmt_date($p['deadline']) ?></b></div>
      <div><small>🏁 Expected completion</small><b class="<?= ($a['exp_slip'] ?? 0) > 0 ? 'bad' : '' ?>"><?= $p['status'] === 'Completed' ? 'Completed ' . fmt_date(substr($p['completed_at'] ?? '', 0, 10) ?: null) : ($a['expected'] ? fmt_date($a['expected']) . ($a['exp_manual'] ? '' : ' <small class="muted">(estimated)</small>') : 'Not given yet') ?></b></div>
      <?php if ($p['budget']): ?><div><small>Budget</small><b><?= h($p['budget']) ?></b></div><?php endif; ?>
      <?php if ($team): ?><div><small>Team</small><b><?= h(implode(', ', array_column($team, 'name'))) ?></b></div><?php endif; ?>
    </div>
  </div>
  <div class="pstat">
    <div class="ring big" style="--v:<?= (int)$p['progress'] ?>" data-sig="<?= ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'ok'][$a['signal']] ?>"><b><?= (int)$p['progress'] ?>%</b><small>complete</small></div>
    <span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span>
    <?php if (is_admin()): ?><a class="btn-mini" href="admin.php?tab=project&edit=<?= $id ?>">Edit project</a><?php endif; ?>
  </div>
</section>

<section class="insight-grid">
  <div class="card ins"><small>Health score</small><b class="<?= ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'ok'][$a['signal']] ?>"><?= $a['health'] ?><span>/100</span></b><em><?= $a['reasons'] ? h(implode(' · ', $a['reasons'])) : 'No issues found' ?></em></div>
  <div class="card ins"><small>Time used vs work done</small><b><?= $a['time_used'] ?? '—' ?>%<span> vs <?= (int)$p['progress'] ?>%</span></b><em><?= $a['gap'] === null ? 'Set a deadline to compare' : ($a['gap'] >= 0 ? 'Ahead of the clock by ' . $a['gap'] . ' pts' : 'Behind the clock by ' . abs($a['gap']) . ' pts') ?></em></div>
  <div class="card ins"><small>Days to deadline</small><b class="<?= $a['overdue'] ? 'bad' : '' ?>"><?= $a['days_left'] === null ? '—' : ($a['overdue'] ? abs($a['days_left']) . '<span> d overdue</span>' : $a['days_left'] . '<span> d</span>') ?></b><em><?= fmt_date($p['deadline']) ?></em></div>
  <div class="card ins"><small>Forecast from progress speed</small><b class="<?= ($a['slip'] ?? 0) > 3 ? 'bad' : 'ok' ?>"><?= $p['status'] === 'Completed' ? 'Done' : ($a['forecast'] ? fmt_date($a['forecast']) : '—') ?></b>
    <em><?= $p['status'] === 'Completed' ? 'Completed ' . fmt_date(substr($p['completed_at'] ?? '', 0, 10) ?: null) : ($a['forecast'] ? ($a['slip'] > 3 ? $a['slip'] . ' days after the deadline' : 'On or before the deadline') . ' · ' . round($a['velocity'], 1) . ' pts/day' : 'Needs two or more updates') ?></em></div>
</section>

<?php if ($photos): ?>
<div class="sec-head"><h3>📸 Status photos</h3><span class="muted small"><?= count($photos) ?> photo<?= count($photos) > 1 ? 's' : '' ?> · tap to enlarge</span></div>
<section class="wall">
  <?php foreach ($photos as $ph): ?>
    <a class="shot" href="photo.php?id=<?= $ph['id'] ?>" data-lightbox data-cap="<?= h(($ph['caption'] ?: $p['title']) . ' · ' . date('d M Y', strtotime($ph['created_at']))) ?>">
      <img src="photo.php?id=<?= $ph['id'] ?>" alt="" loading="lazy"><span><b><?= h($ph['caption'] ?: 'Status photo') ?></b><small><?= date('d M Y', strtotime($ph['created_at'])) ?></small></span></a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<div class="sec-head" id="tasks"><h3>✔ Tasks &amp; who is doing them</h3><span class="muted small"><?php $dn = count(array_filter($tasks, fn($t) => $t['status'] === 'Done')); ?><?= $dn ?> of <?= count($tasks) ?> done<?= $tasks ? ' · project % is the average of task progress' : '' ?></span></div>
<div class="card table-card">
  <table class="grid tasks">
    <thead><tr><th>Task</th><th>Assigned to</th><th>Status</th><th>Progress</th><th>🎯 Due date</th><th>🏁 Expected completion</th><?php if ($canEdit): ?><th></th><?php endif; ?></tr></thead>
    <tbody>
    <?php foreach ($tasks as $t): $late = $t['status'] !== 'Done' && $t['due_date'] && $t['due_date'] < today(); $tlate = $t['status'] !== 'Done' && $t['expected_date'] && $t['due_date'] && $t['expected_date'] > $t['due_date']; ?>
      <tr class="<?= $t['status'] === 'Done' ? 'tdone' : '' ?>">
        <td><b><?= h($t['title']) ?></b><?= $t['note'] ? '<small class="muted">' . h($t['note']) . '</small>' : '' ?></td>
        <td><div class="who"><span class="av sm"><?= h(initials($t['assignee'] ?: '?')) ?></span><?= h($t['assignee'] ?: 'Unassigned') ?></div></td>
        <td><span class="pill <?= task_class($t['status']) ?>"><?= h($t['status']) ?></span></td>
        <td><div class="prog"><span class="bar"><i style="width:<?= $t['status'] === 'Done' ? 100 : (int)$t['progress'] ?>%"></i></span><b class="mono"><?= $t['status'] === 'Done' ? 100 : (int)$t['progress'] ?>%</b></div></td>
        <td class="dl <?= $late ? 'bad' : '' ?>"><?= fmt_date($t['due_date']) ?><?= $late ? '<small class="bad">overdue</small>' : '' ?></td>
        <td class="dl"><?= $t['status'] === 'Done' ? '<span class="chip ok">Done</span>' : fmt_date($t['expected_date']) . ($tlate ? '<small class="bad">after due date</small>' : '') ?></td>
        <?php if ($canEdit): ?><td><button type="button" class="btn-mini" onclick="this.closest('tr').nextElementSibling.hidden^=1">Edit</button></td><?php endif; ?>
      </tr>
      <?php if ($canEdit): ?>
      <tr class="edit-row" hidden><td colspan="7">
        <form method="post" class="task-form"><?= csrf_field() ?><input type="hidden" name="action" value="save_task"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tid" value="<?= $t['id'] ?>">
          <label>Task<input name="title" required value="<?= h($t['title']) ?>"></label>
          <label>Assigned to<input name="assignee" list="people" value="<?= h($t['assignee']) ?>"></label>
          <label>Status<select name="status"><?php foreach (TASK_STATUSES as $ts): ?><option <?= $t['status'] === $ts ? 'selected' : '' ?>><?= $ts ?></option><?php endforeach; ?></select></label>
          <label>Progress %<input type="number" name="progress" min="0" max="100" step="5" value="<?= (int)$t['progress'] ?>"></label>
          <label>Due date<input type="date" name="due_date" value="<?= h($t['due_date']) ?>"></label>
          <label>Expected completion<input type="date" name="expected_date" value="<?= h($t['expected_date']) ?>"></label>
          <label class="wide2">Note<input name="note" value="<?= h($t['note']) ?>" placeholder="Short remark (optional)"></label>
          <div class="row-end"><button class="btn-red">Save task</button></div>
        </form>
        <form method="post" onsubmit="return confirm('Delete this task?')" class="del"><?= csrf_field() ?><input type="hidden" name="action" value="delete_task"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="tid" value="<?= $t['id'] ?>"><button class="btn-mini danger">Delete task</button></form>
      </td></tr>
      <?php endif; ?>
    <?php endforeach; if (!$tasks): ?><tr><td colspan="7" class="empty">No tasks yet.<?= $canEdit ? ' Add the first one below.' : '' ?></td></tr><?php endif; ?>
    </tbody>
  </table>
  <?php if ($canEdit): ?>
  <form method="post" class="task-form add"><?= csrf_field() ?><input type="hidden" name="action" value="add_task"><input type="hidden" name="id" value="<?= $id ?>">
    <label>New task<input name="title" required placeholder="e.g. Install projectors"></label>
    <label>Assigned to<input name="assignee" list="people" placeholder="Name"></label>
    <label>Status<select name="status"><?php foreach (TASK_STATUSES as $ts): ?><option><?= $ts ?></option><?php endforeach; ?></select></label>
    <label>Progress %<input type="number" name="progress" min="0" max="100" step="5" value="0"></label>
    <label>Due date<input type="date" name="due_date"></label>
    <label>Expected completion<input type="date" name="expected_date"></label>
    <div class="row-end"><button class="btn-red">+ Add task</button></div>
  </form>
  <datalist id="people"><?php foreach ($names as $n): ?><option value="<?= h($n) ?>"><?php endforeach; ?></datalist>
  <?php endif; ?>
</div>

<section class="duo wide-left">
  <div class="card">
    <div class="card-head"><h3>Progress vs plan</h3><span class="muted small">dashed = ideal straight line to the deadline</span></div>
    <?= plan_chart($p, $hist) ?>

    <?php if ($ms): ?>
    <h3 id="milestones" class="mt">Milestones <?= $ms ? '<span class="muted small">· progress is calculated from these</span>' : '' ?></h3>
    <ul class="ms">
      <?php foreach ($ms as $m): $late = !$m['done'] && $m['due_date'] && $m['due_date'] < today(); ?>
        <li class="<?= $m['done'] ? 'done' : '' ?> <?= $late ? 'late' : '' ?>">
          <?php if ($canEdit): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle_ms"><input type="hidden" name="id" value="<?= $id ?>"><input type="hidden" name="mid" value="<?= $m['id'] ?>"><button class="tick" title="Mark done / reopen"><?= $m['done'] ? '✓' : '' ?></button></form>
          <?php else: ?><span class="tick"><?= $m['done'] ? '✓' : '' ?></span><?php endif; ?>
          <span class="grow"><?= h($m['title']) ?><?= $m['weight'] > 1 ? ' <small class="muted">×' . $m['weight'] . '</small>' : '' ?></span>
          <small class="<?= $late ? 'bad' : 'muted' ?>"><?= $m['done'] ? 'done ' . fmt_date(substr($m['done_at'], 0, 10)) : ($m['due_date'] ? 'due ' . fmt_date($m['due_date']) : '') ?></small>
        </li>
      <?php endforeach; if (!$ms): ?><li class="muted small">No milestones yet — progress is entered by hand in each update.</li><?php endif; ?>
    </ul>
    <?php if ($canEdit): ?>
    <form method="post" class="inline-add"><?= csrf_field() ?><input type="hidden" name="action" value="add_ms"><input type="hidden" name="id" value="<?= $id ?>">
      <input name="title" placeholder="Add a milestone…" required><input type="date" name="due" title="Due date"><input type="number" name="weight" value="1" min="1" max="10" title="Weight" class="w-num"><button class="btn-mini">Add</button></form>
    <?php endif; ?>
    <?php endif; ?>
  </div>

  <div class="card">
    <?php if ($canEdit): ?>
    <div class="card-head" id="update"><h3>Post this week’s update</h3><span class="muted small">3 quick steps</span></div>
    <form method="post" class="upd" id="updForm"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= $id ?>">
      <div class="step"><span class="num">1</span><div class="grow"><b>How is it going?</b>
        <div class="status-pick"><?php foreach (['On track' => '🟢', 'At risk' => '🟠', 'Blocked' => '🔴', 'On hold' => '⏸', 'Not started' => '⚪', 'Completed' => '✅'] as $s => $ic): ?><label class="pill-radio <?= status_class($s) ?>"><input type="radio" name="status" value="<?= $s ?>" <?= $p['status'] === $s ? 'checked' : '' ?>><span><?= $ic ?> <?= $s ?></span></label><?php endforeach; ?></div></div></div>
      <div class="step"><span class="num">2</span><div class="grow"><b>How much is done, and when will it finish? <span class="mono big-pct" id="pv"><?= $auto ?? (int)$p['progress'] ?>%</span></b>
        <input type="range" name="progress" min="0" max="100" step="5" value="<?= $auto ?? (int)$p['progress'] ?>" oninput="pv.textContent=this.value+'%'" <?= ($tasks || $ms) ? 'disabled' : '' ?>>
        <?php if ($tasks): ?><small class="muted">Calculated from the tasks above. Update a task to change it.</small><?php elseif ($ms): ?><small class="muted">Calculated from the milestones.</small><?php endif; ?>
        <label class="exp-in">🏁 When do you expect to complete it?<input type="date" name="expected_date" value="<?= h($p['expected_date'] ?? '') ?>"></label></div></div>
      <div class="step"><span class="num">3</span><div class="grow"><b>What was done? Add a photo if you have one</b>
        <textarea name="note" rows="2" placeholder="One or two lines, e.g. Lab furniture installed, wiring 60% done"></textarea>
        <label class="photo-drop"><input type="file" accept="image/*" multiple data-photos><span>📷 <b>Add photos</b> <small>Camera or gallery, up to 4. Resized automatically.</small></span></label>
        <div class="previews" data-previews></div>
        <input name="caption" placeholder="Photo caption (optional)" class="caption-in" hidden>
      </div></div>
      <details class="more"><summary>More details (optional)</summary>
        <label>Any blocker?<textarea name="blockers" rows="2" placeholder="Anything stopping progress"></textarea></label>
        <label>Next step<input name="next_steps"></label>
        <div class="two"><label>Help needed from<input name="help_needed" placeholder="e.g. Accounts, IT"></label>
          <label>Document link<input type="url" name="link" placeholder="Drive / report URL"></label></div>
        <label>Confidence of meeting the deadline
          <div class="conf"><?php for ($c = 1; $c <= 5; $c++): ?><label><input type="radio" name="confidence" value="<?= $c ?>" <?= ($last['confidence'] ?? 3) == $c ? 'checked' : '' ?>><span><?= ['', '😟', '🙁', '😐', '🙂', '😄'][$c] ?></span></label><?php endfor; ?></div></label>
      </details>
      <button class="btn-red wide">Save update</button>
    </form>
    <?php else: ?>
      <div class="card-head"><h3>Contact</h3></div>
      <div class="who big"><span class="av"><?= h(initials($p['owner_name'] ?? '?')) ?></span><div><b><?= h($p['owner_name'] ?? 'Unassigned') ?></b><small class="muted"><?= h($p['owner_desg']) ?> · <?= h($p['school']) ?></small></div></div>
      <?php if ($u): ?><p><a href="mailto:<?= h($p['owner_email']) ?>"><?= h($p['owner_email']) ?></a><?= $p['owner_phone'] ? '<br>' . h($p['owner_phone']) : '' ?></p><?php endif; ?>
      <?php if ($last): ?><h4 class="mini-h">Latest update · <?= ago($last['created_at']) ?></h4><p><?= nl2br(h($last['note'])) ?></p><?php if ($last['next_steps']): ?><p class="small"><b>Next:</b> <?= h($last['next_steps']) ?></p><?php endif; ?><?php endif; ?>
      <?php if (!$u): ?><p class="small muted">Are you the project lead? <a href="login.php">Sign in</a> to post an update.</p><?php endif; ?>
    <?php endif; ?>
  </div>
</section>

<div class="sec-head"><h3>Update timeline</h3><span class="muted small"><?= count($hist) ?> updates</span></div>
<div class="card">
  <ol class="timeline">
    <?php foreach (array_reverse($hist) as $hh): ?>
      <li>
        <span class="tl-dot <?= status_class($hh['status']) ?>"></span>
        <div class="tl-head"><b><?= h($hh['uname']) ?></b> <span class="pill <?= status_class($hh['status']) ?>"><?= h($hh['status']) ?></span> <span class="mono"><?= (int)$hh['progress'] ?>%</span>
          <span class="muted small">· <?= date('d M Y, h:i A', strtotime($hh['created_at'])) ?> · confidence <?= ['', '😟', '🙁', '😐', '🙂', '😄'][(int)$hh['confidence']] ?></span></div>
        <p><?= nl2br(h($hh['note'])) ?></p>
        <?php if ($hh['blockers']): ?><p class="blk"><b>Blocker:</b> <?= nl2br(h($hh['blockers'])) ?></p><?php endif; ?>
        <?php if ($hh['next_steps']): ?><p class="small"><b>Next:</b> <?= nl2br(h($hh['next_steps'])) ?></p><?php endif; ?>
        <?php if ($hh['help_needed']): ?><span class="chip warn">Help needed: <?= h($hh['help_needed']) ?></span><?php endif; ?>
        <?php if ($hh['link']): ?><a class="chip" href="<?= h($hh['link']) ?>" target="_blank" rel="noopener">Document ↗</a><?php endif; ?>
        <?php if (!empty($photosByUpdate[$hh['id']])): ?><div class="tl-photos"><?php foreach ($photosByUpdate[$hh['id']] as $ph): ?><a href="photo.php?id=<?= $ph['id'] ?>" data-lightbox data-cap="<?= h($ph['caption'] ?: $p['title']) ?>"><img src="photo.php?id=<?= $ph['id'] ?>" alt="" loading="lazy"></a><?php endforeach; ?></div><?php endif; ?>
      </li>
    <?php endforeach; if (!$hist): ?><li class="muted">No updates yet.</li><?php endif; ?>
  </ol>
</div>
<?php page_foot();
