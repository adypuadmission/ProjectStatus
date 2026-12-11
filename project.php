<?php
require __DIR__ . '/lib.php';
$u = require_login();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$p = one('SELECT p.*, o.name owner_name, o.email owner_email, o.phone owner_phone, o.designation owner_desg FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id WHERE p.id=?', [$id]);
if (!$p) { http_response_code(404); page_head('Not found'); echo '<div class="card narrow"><h2>Project not found</h2><a href="index.php">← Back</a></div>'; page_foot(); exit; }
$canEdit = can_update($p);
if (!can_view_all() && !$canEdit) go('mine.php');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $canEdit) {
    check_csrf();
    $act = $_POST['action'] ?? '';
    if ($act === 'update') {
        $status = in_array($_POST['status'] ?? '', STATUSES, true) ? $_POST['status'] : $p['status'];
        $auto = sync_progress_from_milestones($id);
        $prog = $auto ?? max(0, min(100, (int)($_POST['progress'] ?? $p['progress'])));
        if ($status === 'Completed') $prog = 100;
        if ($prog === 100 && $status !== 'Completed' && !empty($_POST['mark_done'])) $status = 'Completed';
        $note = trim($_POST['note'] ?? '');
        if ($note === '') { flash('Please write a short note on what was done.', 'bad'); go("project.php?id=$id#update"); }
        q('INSERT INTO pp_updates (project_id,user_id,progress,status,confidence,note,blockers,next_steps,help_needed,link,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?)',
          [$id, $u['id'], $prog, $status, max(1, min(5, (int)($_POST['confidence'] ?? 3))), $note, trim($_POST['blockers'] ?? ''), trim($_POST['next_steps'] ?? ''),
           trim($_POST['help_needed'] ?? ''), trim($_POST['link'] ?? ''), now()]);
        q('UPDATE pp_projects SET progress=?, status=?, updated_at=?, last_update_at=?, completed_at=? WHERE id=?',
          [$prog, $status, now(), now(), $status === 'Completed' ? ($p['completed_at'] ?: now()) : null, $id]);
        flash('Status update saved. Thank you!');
        go("project.php?id=$id");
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
$auto = $ms ? sync_progress_from_milestones($id) : null;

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
<p class="crumbs"><a href="<?= can_view_all() ? 'index.php' : 'mine.php' ?>">← All projects</a></p>
<section class="phead card">
  <div class="grow">
    <div class="eyebrow"><span class="code"><?= h($p['code']) ?></span> <?= h($p['school']) ?> · <?= h($p['category']) ?> · <span class="prio p-<?= strtolower($p['priority']) ?>"><?= h($p['priority']) ?> priority</span></div>
    <h1><?= h($p['title']) ?></h1>
    <?php if ($p['description']): ?><p class="muted"><?= nl2br(h($p['description'])) ?></p><?php endif; ?>
    <div class="facts">
      <div><small>Responsible</small><div class="who"><span class="av sm"><?= h(initials($p['owner_name'] ?? '?')) ?></span><div><b><?= h($p['owner_name'] ?? 'Unassigned') ?></b><small class="muted"><?= h($p['owner_desg']) ?></small></div></div></div>
      <div><small>Start</small><b><?= fmt_date($p['start_date']) ?></b></div>
      <div><small>Expected deadline</small><b><?= fmt_date($p['deadline']) ?></b></div>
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
  <div class="card ins"><small>Forecast finish</small><b class="<?= ($a['slip'] ?? 0) > 3 ? 'bad' : 'ok' ?>"><?= $p['status'] === 'Completed' ? 'Done' : ($a['forecast'] ? fmt_date($a['forecast']) : '—') ?></b>
    <em><?= $p['status'] === 'Completed' ? 'Completed ' . fmt_date(substr($p['completed_at'] ?? '', 0, 10) ?: null) : ($a['forecast'] ? ($a['slip'] > 3 ? $a['slip'] . ' days after the deadline' : 'On or before the deadline') . ' · ' . round($a['velocity'], 1) . ' pts/day' : 'Needs two or more updates') ?></em></div>
</section>

<section class="duo wide-left">
  <div class="card">
    <div class="card-head"><h3>Progress vs plan</h3><span class="muted small">dashed = ideal straight line to the deadline</span></div>
    <?= plan_chart($p, $hist) ?>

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
  </div>

  <div class="card">
    <?php if ($canEdit): ?>
    <div class="card-head" id="update"><h3>Post weekly update</h3><span class="muted small">takes about a minute</span></div>
    <form method="post" class="upd"><?= csrf_field() ?><input type="hidden" name="action" value="update"><input type="hidden" name="id" value="<?= $id ?>">
      <label>Status
        <div class="status-pick"><?php foreach (STATUSES as $s): ?><label class="pill-radio <?= status_class($s) ?>"><input type="radio" name="status" value="<?= $s ?>" <?= $p['status'] === $s ? 'checked' : '' ?>><span><?= $s ?></span></label><?php endforeach; ?></div></label>
      <label>Completion <b class="mono" id="pv"><?= $auto ?? (int)$p['progress'] ?>%</b>
        <input type="range" name="progress" min="0" max="100" step="5" value="<?= $auto ?? (int)$p['progress'] ?>" oninput="pv.textContent=this.value+'%'" <?= $ms ? 'disabled title="Calculated from milestones"' : '' ?>></label>
      <label>How confident are you of meeting the deadline?
        <div class="conf"><?php for ($c = 1; $c <= 5; $c++): ?><label><input type="radio" name="confidence" value="<?= $c ?>" <?= ($last['confidence'] ?? 3) == $c ? 'checked' : '' ?>><span><?= ['', '😟', '🙁', '😐', '🙂', '😄'][$c] ?></span></label><?php endfor; ?></div></label>
      <label>What was done since the last update? *<textarea name="note" rows="3" required placeholder="e.g. Lab equipment installed; vendor invoice cleared"></textarea></label>
      <label>Blockers / risks<textarea name="blockers" rows="2" placeholder="Anything stopping progress?"></textarea></label>
      <label>Next steps<textarea name="next_steps" rows="2"></textarea></label>
      <div class="two">
        <label>Help needed from<input name="help_needed" placeholder="e.g. Registrar, IT, Accounts"></label>
        <label>Evidence link<input type="url" name="link" placeholder="Drive / photo / report URL"></label>
      </div>
      <button class="btn-red wide">Save update</button>
    </form>
    <?php else: ?>
      <div class="card-head"><h3>Contact</h3></div>
      <p><b><?= h($p['owner_name']) ?></b><br><a href="mailto:<?= h($p['owner_email']) ?>"><?= h($p['owner_email']) ?></a><?= $p['owner_phone'] ? '<br>' . h($p['owner_phone']) : '' ?></p>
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
        <?php if ($hh['link']): ?><a class="chip" href="<?= h($hh['link']) ?>" target="_blank" rel="noopener">Evidence ↗</a><?php endif; ?>
      </li>
    <?php endforeach; if (!$hist): ?><li class="muted">No updates yet.</li><?php endif; ?>
  </ol>
</div>
<?php page_foot();
