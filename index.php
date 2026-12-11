<?php
require __DIR__ . '/lib.php';
$u = user();
if ($u && $u['must_change']) go('account.php');
require_once __DIR__ . '/demo.php';
seed_demo_if_fresh();
$view = in_array($_GET['view'] ?? '', ['table', 'people', 'runway', 'board'], true) ? $_GET['view'] : 'cards';

/* ---------- filters ---------- */
$f = ['school' => $_GET['school'] ?? '', 'status' => $_GET['status'] ?? '', 'owner' => $_GET['owner'] ?? '',
      'signal' => $_GET['signal'] ?? '', 'q' => trim($_GET['q'] ?? ''), 'scope' => $_GET['scope'] ?? 'active'];
$where = []; $args = [];
if ($f['school'])  { $where[] = 'p.school=?'; $args[] = $f['school']; }
if ($f['status'])  { $where[] = 'p.status=?'; $args[] = $f['status']; }
if ($f['owner'])   { $where[] = 'p.owner_id=?'; $args[] = (int)$f['owner']; }
if ($f['q'])       { $where[] = '(p.title LIKE ? OR p.code LIKE ? OR o.name LIKE ? OR p.category LIKE ?)'; array_push($args, ...array_fill(0, 4, '%' . $f['q'] . '%')); }
if ($f['scope'] === 'active') $where[] = "p.status<>'Completed'";
if ($f['scope'] === 'done')   $where[] = "p.status='Completed'";
$sql = 'SELECT p.*, o.name owner_name, o.email owner_email, o.designation owner_desg FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id'
     . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY (p.deadline IS NULL), p.deadline';
$projects = all($sql, $args);

/* history for velocity, one query */
$hist = [];
if ($projects) {
    $ids = implode(',', array_map('intval', array_column($projects, 'id')));
    foreach (all("SELECT project_id, progress, created_at FROM pp_updates WHERE project_id IN ($ids) ORDER BY created_at") as $r) $hist[$r['project_id']][] = $r;
}
foreach ($projects as &$p) { $p['a'] = analyse($p, $hist[$p['id']] ?? []); $p['hist'] = $hist[$p['id']] ?? []; } unset($p);
if ($f['signal']) $projects = array_values(array_filter($projects, fn($p) => $p['a']['signal'] === $f['signal'] || ($f['signal'] === 'overdue' && $p['a']['overdue']) || ($f['signal'] === 'stale' && $p['a']['stale'])));

/* ---------- portfolio numbers (all visible projects, ignoring scope filter) ---------- */
$allVisible = all('SELECT p.*, o.name owner_name FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id');
$allHist = [];
foreach (all('SELECT project_id, progress, created_at FROM pp_updates ORDER BY created_at') as $r) $allHist[$r['project_id']][] = $r;
$k = ['total' => 0, 'done' => 0, 'ontrack' => 0, 'risk' => 0, 'overdue' => 0, 'stale' => 0, 'prog' => 0, 'health' => 0, 'active' => 0, 'due7' => 0];
$bySchool = [];
foreach ($allVisible as &$p) {
    $p['a'] = analyse($p, $allHist[$p['id']] ?? []); $a = $p['a'];
    $k['total']++;
    $s = $p['school'] ?: 'Unassigned';
    $bySchool[$s] = $bySchool[$s] ?? ['n' => 0, 'prog' => 0, 'risk' => 0, 'done' => 0];
    $bySchool[$s]['n']++; $bySchool[$s]['prog'] += $p['progress'];
    if ($p['status'] === 'Completed') { $k['done']++; $bySchool[$s]['done']++; continue; }
    $k['active']++; $k['prog'] += $p['progress']; $k['health'] += $a['health'];
    if ($p['status'] === 'On track') $k['ontrack']++;
    if (in_array($p['status'], ['At risk', 'Blocked'], true) || $a['signal'] === 'critical') { $k['risk']++; $bySchool[$s]['risk']++; }
    if ($a['overdue']) $k['overdue']++;
    if ($a['stale']) $k['stale']++;
    if ($a['days_left'] !== null && $a['days_left'] >= 0 && $a['days_left'] <= DUE_SOON_DAYS) $k['due7']++;
}
unset($p);
$avgProg = $k['active'] ? round($k['prog'] / $k['active']) : 0;
$pulse   = $k['active'] ? round($k['health'] / $k['active']) : 100;
$pulseWord = $pulse >= 75 ? 'Healthy' : ($pulse >= 50 ? 'Needs watching' : 'Critical');

$attention = array_filter($allVisible, fn($p) => $p['status'] !== 'Completed' && ($p['a']['signal'] !== 'healthy' || $p['a']['stale']));
usort($attention, fn($x, $y) => $x['a']['health'] <=> $y['a']['health']);
$attention = array_slice($attention, 0, 6);

$owners = all("SELECT DISTINCT o.id, o.name FROM pp_projects p JOIN pp_users o ON o.id=p.owner_id ORDER BY o.name");
$covers = cover_photos();
$tc = task_counts();
$wall = all('SELECT ph.id, ph.caption, ph.created_at, p.id pid, p.title, us.name uname FROM pp_photos ph JOIN pp_projects p ON p.id=ph.project_id LEFT JOIN pp_users us ON us.id=ph.user_id ORDER BY ph.id DESC LIMIT 10');
$activity = all('SELECT up.*, p.title, p.code, us.name uname FROM pp_updates up JOIN pp_projects p ON p.id=up.project_id LEFT JOIN pp_users us ON us.id=up.user_id'
              . ' ORDER BY up.created_at DESC LIMIT 8');

function qs(array $over): string { $g = array_merge($_GET, $over); return '?' . http_build_query(array_filter($g, fn($v) => $v !== '' && $v !== null)); }
function sparkline(array $hist, int $w = 72, int $hgt = 22): string {
    if (count($hist) < 2) return '<span class="muted small">—</span>';
    $n = count($hist); $pts = [];
    foreach ($hist as $i => $r) $pts[] = round($i / ($n - 1) * $w, 1) . ',' . round($hgt - (int)$r['progress'] / 100 * ($hgt - 2) - 1, 1);
    return '<svg class="spark" viewBox="0 0 ' . $w . ' ' . $hgt . '" width="' . $w . '" height="' . $hgt . '"><polyline points="' . implode(' ', $pts) . '"/></svg>';
}
function deadline_cell(array $p): string {
    $a = $p['a']; if (!$p['deadline']) return '<span class="muted">No deadline</span>';
    $txt = fmt_date($p['deadline']);
    if ($p['status'] === 'Completed') return $txt . '<small class="ok">Completed ' . fmt_date(substr($p['completed_at'] ?? '', 0, 10) ?: null) . '</small>';
    $d = $a['days_left'];
    $cls = $d < 0 ? 'bad' : ($d <= DUE_SOON_DAYS ? 'warn' : 'muted');
    $lbl = $d < 0 ? abs($d) . ' d overdue' : ($d == 0 ? 'Due today' : "$d d left");
    return $txt . '<small class="' . $cls . '">' . $lbl . '</small>';
}
function forecast_cell(array $p): string {
    $a = $p['a'];
    if ($p['status'] === 'Completed') return '<span class="chip ok">Delivered</span>';
    if (!$a['expected']) return '<span class="muted small">Not given yet</span>';
    $src = $a['exp_manual'] ? '' : ' <small class="muted">(estimated)</small>';
    if ($a['exp_slip'] === null) return fmt_date($a['expected']) . $src;
    if ($a['exp_slip'] > 0) return fmt_date($a['expected']) . '<small class="bad">' . $a['exp_slip'] . ' d after deadline</small>';
    return fmt_date($a['expected']) . '<small class="ok">' . ($a['exp_slip'] < 0 ? abs($a['exp_slip']) . ' d before deadline' : 'On deadline') . '</small>';
}
function health_dot(array $a): string {
    $c = ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'done'][$a['signal']];
    $tip = $a['reasons'] ? implode(' · ', $a['reasons']) : ($a['signal'] === 'done' ? 'Completed' : 'No issues found');
    return '<span class="health ' . $c . '" title="' . h($tip) . '"><i style="--v:' . $a['health'] . '"></i>' . $a['health'] . '</span>';
}

page_head('Project status', 'dash');
?>
<!-- ======= toolbar ======= -->
<form class="toolbar" method="get">
  <div class="seg views">
    <?php foreach (['cards' => '▦ Cards', 'people' => '👥 Who does what', 'table' => '☰ Table', 'runway' => '⇢ Timeline', 'board' => '▥ Board'] as $vk => $vl): ?>
      <a href="<?= qs(['view' => $vk === 'cards' ? '' : $vk]) ?>" class="<?= $view === $vk ? 'on' : '' ?>"><?= $vl ?></a>
    <?php endforeach; ?>
  </div>
  <?php if ($view !== 'cards'): ?><input type="hidden" name="view" value="<?= h($view) ?>"><?php endif; ?>
  <div class="seg">
    <?php foreach (['active' => 'Active', 'all' => 'All', 'done' => 'Completed'] as $sk => $sl): ?>
      <a href="<?= qs(['scope' => $sk]) ?>" class="<?= $f['scope'] === $sk ? 'on' : '' ?>"><?= $sl ?></a>
    <?php endforeach; ?>
  </div>
  <input class="search" type="search" name="q" placeholder="Search project, code, person…" value="<?= h($f['q']) ?>">
  <select name="school" onchange="this.form.submit()"><option value="">All schools</option><?php foreach (SCHOOLS as $s): ?><option <?= $f['school'] === $s ? 'selected' : '' ?>><?= h($s) ?></option><?php endforeach; ?></select>
  <select name="owner" onchange="this.form.submit()"><option value="">Anyone responsible</option><?php foreach ($owners as $o): ?><option value="<?= $o['id'] ?>" <?= $f['owner'] == $o['id'] ? 'selected' : '' ?>><?= h($o['name']) ?></option><?php endforeach; ?></select>
  <select name="status" onchange="this.form.submit()"><option value="">Any status</option><?php foreach (STATUSES as $s): ?><option <?= $f['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
  <input type="hidden" name="scope" value="<?= h($f['scope']) ?>">
  <div class="spacer"></div>
  <button type="button" class="btn-ghost" onclick="window.print()">⎙ Report / PDF</button>
  <?php if ($u): ?><a class="btn-ghost" href="export.php">⇩ Excel (CSV)</a><?php endif; ?>
</form>

<?php if ($view === 'cards'): ?>
<!-- ======= pulse hero ======= -->
<section class="hero">
  <div class="card pulse-card">
    <div class="ring" style="--v:<?= $pulse ?>" data-sig="<?= $pulse >= 75 ? 'ok' : ($pulse >= 50 ? 'warn' : 'bad') ?>"><b><?= $pulse ?></b><small>pulse</small></div>
    <div>
      <div class="eyebrow">PORTFOLIO PULSE · <?= strtoupper(date('d M Y')) ?></div>
      <h2><?= $pulseWord ?></h2>
      <p class="muted"><?= $k['active'] ?> active projects at <b><?= $avgProg ?>%</b> average completion.
        <?php if ($attention): ?><b class="bad"><?= count($attention) ?></b> need attention<?php else: ?>Nothing needs attention right now<?php endif; ?>,
        <b><?= $k['due7'] ?></b> due in the next <?= DUE_SOON_DAYS ?> days.</p>
      <svg class="ecg" viewBox="0 0 300 30" preserveAspectRatio="none"><polyline points="0,15 90,15 100,4 112,27 122,8 130,15 210,15 218,9 226,21 232,15 300,15"/></svg>
    </div>
  </div>
  <div class="kpis">
    <a class="kpi" href="<?= qs(['scope' => 'all', 'status' => '', 'signal' => '']) ?>"><span>Total projects</span><b><?= $k['total'] ?></b><small><?= $k['active'] ?> active</small></a>
    <a class="kpi ok" href="<?= qs(['scope' => 'done']) ?>"><span>Completed</span><b><?= $k['done'] ?></b><small><?= $k['total'] ? round($k['done'] / $k['total'] * 100) : 0 ?>% of all</small></a>
    <a class="kpi" href="<?= qs(['status' => 'On track']) ?>"><span>On track</span><b><?= $k['ontrack'] ?></b><small>self-reported</small></a>
    <a class="kpi warn" href="<?= qs(['signal' => 'critical']) ?>"><span>At risk / blocked</span><b><?= $k['risk'] ?></b><small>incl. low health</small></a>
    <a class="kpi bad" href="<?= qs(['signal' => 'overdue']) ?>"><span>Overdue</span><b><?= $k['overdue'] ?></b><small>past deadline</small></a>
    <a class="kpi" href="<?= qs(['signal' => 'stale']) ?>"><span>Quiet</span><b><?= $k['stale'] ?></b><small>no update <?= STALE_DAYS ?>+ d</small></a>
  </div>
</section>

<?php if ($bySchool): ?>
<div class="sec-head"><h3>Schools</h3><span class="muted small"><?= count($bySchool) ?> with projects</span></div>
<section class="schools">
  <?php ksort($bySchool); foreach ($bySchool as $s => $b): $ap = round($b['prog'] / max(1, $b['n'])); ?>
  <a class="card school <?= $f['school'] === $s ? 'sel' : '' ?>" href="<?= qs(['school' => $f['school'] === $s ? '' : $s]) ?>">
    <b><?= h($s) ?></b>
    <span class="mono"><?= $b['n'] ?> project<?= $b['n'] > 1 ? 's' : '' ?> · <?= $ap ?>%</span>
    <span class="bar"><i style="width:<?= $ap ?>%"></i></span>
    <small><?= $b['done'] ?> done<?= $b['risk'] ? ' · <em class="bad">' . $b['risk'] . ' at risk</em>' : '' ?></small>
  </a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<?php if ($wall): ?>
<div class="sec-head"><h3>📸 Latest from the field</h3><span class="muted small">photos posted with status updates</span></div>
<section class="wall">
  <?php foreach ($wall as $w): ?>
    <a class="shot" href="photo.php?id=<?= $w['id'] ?>" data-lightbox data-cap="<?= h($w['title'] . ($w['caption'] ? ' — ' . $w['caption'] : '') . ' · ' . ($w['uname'] ?? '') . ' · ' . ago($w['created_at'])) ?>">
      <img src="photo.php?id=<?= $w['id'] ?>" alt="<?= h($w['title']) ?>" loading="lazy">
      <span><b><?= h($w['title']) ?></b><small><?= ago($w['created_at']) ?></small></span>
    </a>
  <?php endforeach; ?>
</section>
<?php endif; ?>

<div class="sec-head"><h3>All projects</h3><span class="muted small"><?= count($projects) ?> shown · tap a card for full details</span></div>
<section class="pgrid">
  <?php foreach ($projects as $p): $a = $p['a']; $sig = ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'done'][$a['signal']]; ?>
  <a class="card pcard" href="project.php?id=<?= $p['id'] ?>">
    <div class="cover <?= isset($covers[$p['id']]) ? 'has-photo' : '' ?>" data-school="<?= h(mb_substr(preg_replace('/^School of /', '', $p['school'] ?: 'ADYPU'), 0, 1)) ?>">
      <?php if (isset($covers[$p['id']])): ?><img src="photo.php?id=<?= $covers[$p['id']] ?>" alt="" loading="lazy"><?php endif; ?>
      <span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span>
      <span class="ringlet" style="--v:<?= (int)$p['progress'] ?>" data-sig="<?= $sig ?>"><b><?= (int)$p['progress'] ?><i>%</i></b></span>
    </div>
    <div class="pc-body">
      <small class="muted"><?= h($p['school']) ?> · <?= h($p['category']) ?></small>
      <h4><?= h($p['title']) ?></h4>
      <span class="bar"><i style="width:<?= (int)$p['progress'] ?>%"></i><?php if ($a['time_used'] !== null && $p['status'] !== 'Completed'): ?><em style="left:<?= $a['time_used'] ?>%"></em><?php endif; ?></span>
      <div class="pc-meta">
        <span class="who"><span class="av sm"><?= h(initials($p['owner_name'] ?? '?')) ?></span><span><small class="muted">Incharge</small><?= h($p['owner_name'] ?? 'Unassigned') ?></span></span>
        <?php if (isset($tc[$p['id']])): ?><span class="due" title="Tasks done / total">✔ <?= $tc[$p['id']][0] ?>/<?= $tc[$p['id']][1] ?> tasks</span><?php endif; ?>
      </div>
      <div class="dates"><?= date_pair($p, $a) ?></div>
      <div class="pc-foot"><span><?php if ($p['status'] !== 'Completed' && $a['days_left'] !== null): ?><b class="<?= $a['overdue'] ? 'bad' : ($a['days_left'] <= DUE_SOON_DAYS ? 'warn' : '') ?>"><?= $a['overdue'] ? '⚠ ' . abs($a['days_left']) . ' days overdue' : '⏳ ' . $a['days_left'] . ' days left' ?></b><?php endif; ?></span><span class="<?= $a['stale'] ? 'bad' : '' ?>">Updated <?= ago($p['last_update_at']) ?></span></div>
    </div>
  </a>
  <?php endforeach; if (!$projects): ?><div class="card empty" style="grid-column:1/-1">No projects to show yet.<?= is_admin() ? ' <a href="admin.php?tab=project">Add the first project →</a>' : '' ?></div><?php endif; ?>
</section>
<p class="hint small muted">The ring shows % complete. The thin dark mark on each bar shows how much of the time to the deadline has passed.</p>

<?php elseif ($view === 'table'): ?>
<section class="duo">
  <div class="card">
    <div class="card-head"><h3>Needs attention</h3><span class="muted small">lowest health first</span></div>
    <?php if (!$attention): ?><p class="empty">All active projects look healthy. ✓</p><?php endif; ?>
    <?php foreach ($attention as $p): ?>
      <div class="att">
        <?= health_dot($p['a']) ?>
        <div class="grow"><a href="project.php?id=<?= $p['id'] ?>"><b><?= h($p['title']) ?></b></a>
          <small class="muted"><?= h($p['owner_name'] ?? '—') ?> · <?= h($p['school']) ?></small>
          <div class="chips"><?php foreach ($p['a']['reasons'] ?: ['Low health'] as $r): ?><span class="chip warn"><?= h($r) ?></span><?php endforeach; ?></div></div>
        <?php if (is_admin()): ?><form method="post" action="admin.php"><?= csrf_field() ?><input type="hidden" name="action" value="nudge"><input type="hidden" name="pid" value="<?= $p['id'] ?>"><button class="btn-mini" title="Email a reminder to the responsible person">Nudge ✉</button></form><?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <div class="card">
    <div class="card-head"><h3>Deadline radar</h3><span class="muted small">next 30 days</span></div>
    <div class="radar">
      <?php for ($i = 0; $i < 30; $i++): $d = date('Y-m-d', strtotime("+$i day")); $due = array_filter($allVisible, fn($p) => $p['deadline'] === $d && $p['status'] !== 'Completed'); $dow = date('N', strtotime($d)); ?>
        <div class="day <?= $dow >= 6 ? 'we' : '' ?> <?= $due ? 'has' : '' ?>" title="<?= fmt_date($d) ?><?= $due ? ': ' . h(implode(', ', array_column($due, 'title'))) : '' ?>">
          <small><?= date('d', strtotime($d)) ?></small>
          <?php foreach (array_slice($due, 0, 3) as $p): ?><i class="<?= ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad'][$p['a']['signal']] ?? 'ok' ?>"></i><?php endforeach; ?>
        </div>
      <?php endfor; ?>
    </div>
    <div class="legend small"><span><i class="ok"></i>healthy</span><span><i class="warn"></i>watch</span><span><i class="bad"></i>critical</span></div>
    <h4 class="mini-h">Latest updates</h4>
    <ul class="feed">
      <?php foreach ($activity as $ac): ?>
        <li><span class="av sm"><?= h(initials($ac['uname'] ?? '?')) ?></span><div><a href="project.php?id=<?= $ac['project_id'] ?>"><?= h($ac['title']) ?></a>
          <small class="muted"><?= h($ac['uname']) ?> → <?= (int)$ac['progress'] ?>% · <?= h($ac['status']) ?> · <?= ago($ac['created_at']) ?></small></div></li>
      <?php endforeach; if (!$activity): ?><li class="muted small">No updates posted yet.</li><?php endif; ?>
    </ul>
  </div>
</section>

<!-- ======= main table ======= -->
<div class="sec-head"><h3>All project status</h3><span class="muted small"><?= count($projects) ?> shown</span></div>
<div class="card table-card">
<table class="grid">
  <thead><tr><th>Project</th><th>Responsible</th><th>Progress</th><th>Status</th><th>Deadline</th><th>Expected completion</th><th>Health</th><th>Last update</th></tr></thead>
  <tbody>
  <?php foreach ($projects as $p): $a = $p['a']; ?>
    <tr onclick="location='project.php?id=<?= $p['id'] ?>'">
      <td><span class="code"><?= h($p['code']) ?></span><b class="ptitle"><?= h($p['title']) ?></b><small class="muted"><?= h($p['school']) ?> · <?= h($p['category']) ?> · <span class="prio p-<?= strtolower($p['priority']) ?>"><?= h($p['priority']) ?></span></small></td>
      <td><div class="who"><span class="av sm"><?= h(initials($p['owner_name'] ?? '?')) ?></span><div><?= h($p['owner_name'] ?? 'Unassigned') ?><small class="muted"><?= h($p['owner_desg'] ?? '') ?></small></div></div></td>
      <td><div class="prog"><span class="bar"><i style="width:<?= (int)$p['progress'] ?>%"></i><?php if ($a['time_used'] !== null && $p['status'] !== 'Completed'): ?><em style="left:<?= $a['time_used'] ?>%" title="Time used: <?= $a['time_used'] ?>%"></em><?php endif; ?></span><b class="mono"><?= (int)$p['progress'] ?>%</b></div>
        <?= sparkline($p['hist']) ?></td>
      <td><span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span></td>
      <td class="dl"><?= deadline_cell($p) ?></td>
      <td class="dl"><?= forecast_cell($p) ?></td>
      <td><?= health_dot($a) ?></td>
      <td class="small <?= $a['stale'] ? 'bad' : 'muted' ?>"><?= ago($p['last_update_at']) ?></td>
    </tr>
  <?php endforeach; if (!$projects): ?><tr><td colspan="8" class="empty">No projects match. <?= is_admin() ? '<a href="admin.php?tab=project">Add the first project →</a>' : '' ?></td></tr><?php endif; ?>
  </tbody>
</table>
<p class="hint small muted">Bar = completion · thin marker = share of time used. Health 0–100 combines schedule gap, deadline forecast, status and how recent the last update is (hover for reasons).</p>
</div>

<?php elseif ($view === 'people'): ?>
<?php
$tasks = all('SELECT t.*, p.title ptitle, p.id pid, p.deadline pdeadline, p.status pstatus FROM pp_tasks t JOIN pp_projects p ON p.id=t.project_id ORDER BY t.assignee, t.due_date');
$who = [];
foreach ($projects as $p) { $n = $p['owner_name'] ?: 'Unassigned'; $who[$n]['projects'][] = $p; $who[$n]['desg'] = $p['owner_desg'] ?? ''; }
$visible = array_flip(array_column($projects, 'id'));
$udesg = array_column(all('SELECT name, designation FROM pp_users'), 'designation', 'name');
foreach ($tasks as $t) { if (!isset($visible[$t['pid']])) continue; $n = $t['assignee'] ?: 'Unassigned'; $who[$n]['tasks'][] = $t; }
uksort($who, fn($x, $y) => strcmp(preg_replace('/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+/i', '', $x), preg_replace('/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+/i', '', $y)));
?>
<div class="sec-head"><h3>👥 Who is responsible for what</h3><span class="muted small"><?= count($who) ?> people · <?= count($tasks) ?> tasks</span></div>
<section class="people">
  <?php foreach ($who as $name => $w): $pr = $w['projects'] ?? []; $ts = $w['tasks'] ?? [];
    $open = count(array_filter($ts, fn($t) => $t['status'] !== 'Done')); $late = count(array_filter($ts, fn($t) => $t['status'] !== 'Done' && $t['due_date'] && $t['due_date'] < today())); ?>
  <div class="card person">
    <div class="ph"><span class="av"><?= h(initials($name)) ?></span><div class="grow"><b><?= h($name) ?></b><small class="muted"><?= h(($w['desg'] ?? '') ?: ($udesg[$name] ?? '')) ?></small></div>
      <div class="ph-stats"><span><b><?= count($pr) ?></b>incharge</span><span><b><?= $open ?></b>open tasks</span><?php if ($late): ?><span class="bad"><b><?= $late ?></b>late</span><?php endif; ?></div></div>
    <?php foreach ($pr as $p): $a = $p['a']; ?>
      <a class="resp proj" href="project.php?id=<?= $p['id'] ?>"><span class="tag">Project incharge</span><span class="grow"><b><?= h($p['title']) ?></b>
        <span class="bar"><i style="width:<?= (int)$p['progress'] ?>%"></i></span></span>
        <span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span><span class="dates sm"><?= date_pair($p, $a, true) ?></span></a>
    <?php endforeach; ?>
    <?php foreach ($ts as $t): $tl = $t['status'] !== 'Done' && $t['due_date'] && $t['due_date'] < today(); $te = $t['expected_date'] && $t['due_date'] && $t['expected_date'] > $t['due_date']; ?>
      <a class="resp" href="project.php?id=<?= $t['pid'] ?>#tasks"><span class="tag t">Task</span><span class="grow"><b><?= h($t['title']) ?></b><small class="muted">in <?= h($t['ptitle']) ?></small></span>
        <span class="pill <?= task_class($t['status']) ?>"><?= h($t['status']) ?><?= $t['status'] === 'In progress' ? ' ' . (int)$t['progress'] . '%' : '' ?></span>
        <span class="dates sm"><span class="dp <?= $tl ? 'bad' : '' ?>"><i>🎯 Due</i><b><?= $t['due_date'] ? date('d M', strtotime($t['due_date'])) : '—' ?></b></span>
          <span class="dp <?= $t['status'] === 'Done' ? 'ok' : ($te ? 'bad' : '') ?>"><i><?= $t['status'] === 'Done' ? '✅ Done' : '🏁 Expected' ?></i><b><?= $t['expected_date'] ? date('d M', strtotime($t['expected_date'])) : '—' ?></b></span></span></a>
    <?php endforeach; ?>
  </div>
  <?php endforeach; if (!$who): ?><div class="card empty">No projects yet.</div><?php endif; ?>
</section>

<?php elseif ($view === 'runway'): ?>
<?php
$rows = array_values(array_filter($projects, fn($p) => $p['deadline']));
$min = $max = strtotime(today());
foreach ($rows as $p) {
    $s = strtotime($p['start_date'] ?: substr($p['created_at'], 0, 10)); $e = strtotime($p['deadline']);
    $min = min($min, $s); $max = max($max, $e, $p['a']['expected'] ? strtotime($p['a']['expected']) : $e);
}
$min -= 5 * 86400; $max += 10 * 86400; $span = max(1, $max - $min);
$pct = fn($ts) => round(($ts - $min) / $span * 100, 2);
?>
<div class="card runway">
  <div class="card-head"><h3>Runway</h3><span class="muted small">bar = start → deadline · fill = % done · 🎯 deadline · ◆ expected completion (red = late) · red line = today</span></div>
  <div class="rw-scale"><div class="rw-label"></div><div class="rw-track">
    <?php for ($m = strtotime(date('Y-m-01', $min)); $m <= $max; $m = strtotime('+1 month', $m)): if ($m < $min) continue; ?>
      <span style="left:<?= $pct($m) ?>%"><?= date('M y', $m) ?></span>
    <?php endfor; ?></div></div>
  <?php foreach ($rows as $p): $a = $p['a']; $s = strtotime($p['start_date'] ?: substr($p['created_at'], 0, 10)); $e = strtotime($p['deadline']); ?>
    <div class="rw-row">
      <div class="rw-label"><a href="project.php?id=<?= $p['id'] ?>"><b><?= h($p['title']) ?></b></a><small class="muted"><?= h($p['owner_name'] ?? '—') ?></small></div>
      <div class="rw-track">
        <span class="rw-today" style="left:<?= $pct(strtotime(today())) ?>%"></span>
        <div class="rw-bar <?= ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'done'][$a['signal']] ?>" style="left:<?= $pct($s) ?>%;width:<?= max(0.8, $pct($e) - $pct($s)) ?>%" title="<?= fmt_date(date('Y-m-d', $s)) ?> → <?= fmt_date($p['deadline']) ?>">
          <i style="width:<?= (int)$p['progress'] ?>%"></i><b><?= (int)$p['progress'] ?>%</b></div>
        <span class="rw-dl" style="left:<?= $pct($e) ?>%" title="Deadline <?= fmt_date($p['deadline']) ?>">🎯</span>
        <?php if ($a['expected'] && $p['status'] !== 'Completed'): ?><span class="rw-fc <?= ($a['exp_slip'] ?? 0) > 0 ? 'bad' : 'ok' ?>" style="left:<?= $pct(strtotime($a['expected'])) ?>%" title="Expected completion <?= fmt_date($a['expected']) ?>">◆</span><?php endif; ?>
      </div>
    </div>
  <?php endforeach; if (!$rows): ?><p class="empty">No projects with deadlines to plot.</p><?php endif; ?>
</div>

<?php else: /* board */ ?>
<div class="board">
  <?php foreach (STATUSES as $st): $col = array_filter($projects, fn($p) => $p['status'] === $st); if ($st === 'Completed' && $f['scope'] === 'active') continue; ?>
  <div class="col"><div class="col-head"><span class="pill <?= status_class($st) ?>"><?= $st ?></span><b><?= count($col) ?></b></div>
    <?php foreach ($col as $p): $a = $p['a']; ?>
      <a class="card bcard" href="project.php?id=<?= $p['id'] ?>">
        <div class="bc-top"><span class="code"><?= h($p['code']) ?></span><?= health_dot($a) ?></div>
        <b><?= h($p['title']) ?></b>
        <span class="bar"><i style="width:<?= (int)$p['progress'] ?>%"></i></span>
        <div class="bc-foot"><span class="who"><span class="av sm"><?= h(initials($p['owner_name'] ?? '?')) ?></span><?= h(explode(' ', preg_replace('/^(Dr|Prof|Mr|Mrs|Ms)\.?\s+/i', '', $p['owner_name'] ?? '—'))[0]) ?></span>
          <span class="dl"><?= $p['deadline'] ? strip_tags(deadline_cell($p), '<small>') : '' ?></span></div>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php page_foot();
