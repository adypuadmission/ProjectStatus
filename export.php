<?php
require __DIR__ . '/lib.php';
$u = require_login();
$rows = can_view_all()
    ? all('SELECT p.*, o.name owner_name, o.email owner_email FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id ORDER BY p.school, p.deadline')
    : all('SELECT p.*, o.name owner_name, o.email owner_email FROM pp_projects p LEFT JOIN pp_users o ON o.id=p.owner_id WHERE p.owner_id=? OR p.id IN (SELECT project_id FROM pp_members WHERE user_id=?)', [$u['id'], $u['id']]);
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="ADYPU_Project_Status_' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // Excel-friendly UTF-8
fputcsv($out, ['Code', 'Project', 'School', 'Category', 'Priority', 'Responsible', 'Email', 'Start', 'Deadline', 'Status', 'Completion %',
               'Days left', 'Expected completion', 'Time used %', 'Forecast finish', 'Forecast slip (days)', 'Health', 'Health reasons', 'Last update', 'Latest note', 'Latest blocker']);
foreach ($rows as $p) {
    $a = analyse($p);
    $last = one('SELECT note, blockers FROM pp_updates WHERE project_id=? ORDER BY created_at DESC LIMIT 1', [$p['id']]);
    fputcsv($out, [$p['code'], $p['title'], $p['school'], $p['category'], $p['priority'], $p['owner_name'], $p['owner_email'], $p['start_date'], $p['deadline'],
        $p['status'], $p['progress'], $a['days_left'], $a['expected'], $a['time_used'], $a['forecast'], $a['slip'], $a['health'], implode('; ', $a['reasons']),
        $p['last_update_at'], $last['note'] ?? '', $last['blockers'] ?? '']);
}
fclose($out);
