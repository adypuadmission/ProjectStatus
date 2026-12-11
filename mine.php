<?php
require __DIR__ . '/lib.php';
$u = require_login();
$rows = all('SELECT p.*, o.name owner_name FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id
             WHERE p.owner_id=? OR p.id IN (SELECT project_id FROM pp_members WHERE user_id=?) ORDER BY (p.status=\'Completed\'), p.deadline', [$u['id'], $u['id']]);
foreach ($rows as &$p) $p['a'] = analyse($p); unset($p);
$due = array_filter($rows, fn($p) => $p['status'] !== 'Completed' && ($p['a']['stale'] || !$p['last_update_at']));
page_head('My projects', 'mine');
?>
<section class="welcome card">
  <div><div class="eyebrow">NAMASKAR</div><h2><?= h($u['name']) ?></h2>
    <p class="muted">You are responsible for <b><?= count($rows) ?></b> project<?= count($rows) == 1 ? '' : 's' ?>.
    <?= $due ? '<b class="bad">' . count($due) . ' need' . (count($due) == 1 ? 's' : '') . ' an update</b> this week.' : 'All your updates are current. ✓' ?></p></div>
  <svg class="ecg" viewBox="0 0 300 30" preserveAspectRatio="none"><polyline points="0,15 90,15 100,4 112,27 122,8 130,15 210,15 218,9 226,21 232,15 300,15"/></svg>
</section>
<section class="mine">
  <?php foreach ($rows as $p): $a = $p['a']; $needs = $p['status'] !== 'Completed' && ($a['stale'] || !$p['last_update_at']); ?>
  <div class="card mcard <?= $needs ? 'needs' : '' ?>">
    <div class="bc-top"><span class="code"><?= h($p['code']) ?></span><span class="pill <?= status_class($p['status']) ?>"><?= h($p['status']) ?></span></div>
    <h3><a href="project.php?id=<?= $p['id'] ?>"><?= h($p['title']) ?></a></h3>
    <div class="prog"><span class="bar"><i style="width:<?= (int)$p['progress'] ?>%"></i></span><b class="mono"><?= (int)$p['progress'] ?>%</b></div>
    <div class="facts sm">
      <div><small>Deadline</small><b><?= fmt_date($p['deadline']) ?></b></div>
      <div><small><?= ($a['days_left'] ?? 0) < 0 ? 'Overdue' : 'Days left' ?></small><b class="<?= $a['overdue'] ? 'bad' : '' ?>"><?= $a['days_left'] === null ? '—' : abs($a['days_left']) ?></b></div>
      <div><small>Health</small><b class="<?= ['healthy' => 'ok', 'watch' => 'warn', 'critical' => 'bad', 'done' => 'ok'][$a['signal']] ?>"><?= $a['health'] ?></b></div>
      <div><small>Last update</small><b><?= ago($p['last_update_at']) ?></b></div>
    </div>
    <?php if ($p['status'] !== 'Completed'): ?><a class="<?= $needs ? 'btn-red' : 'btn-ghost' ?> wide" href="project.php?id=<?= $p['id'] ?>#update"><?= $needs ? 'Post this week’s update →' : 'Post an update' ?></a><?php endif; ?>
  </div>
  <?php endforeach; if (!$rows): ?><div class="card empty">No projects are assigned to you yet.</div><?php endif; ?>
</section>
<?php page_foot();
