<?php
/* Demo data: loaded automatically on a brand-new database so the dashboard is never empty.
   Demo people have no password (they cannot sign in). Admin → "Remove demo data" deletes it all. */

const DEMO_DOMAIN = '@demo.adypu.edu.in';

function demo_enabled(): bool { return (getenv('DEMO_DATA') ?: '1') === '1'; }

function seed_demo_if_fresh(): void {
    if (!demo_enabled()) return;
    if ((int)(one('SELECT COUNT(*) c FROM pp_users')['c'] ?? 0) > 0) return;   // only on a fresh database
    $d  = fn(int $n) => date('Y-m-d', strtotime("$n day"));
    $ts = fn(int $n, int $h = 11) => date('Y-m-d H:i:s', strtotime("$n day") - (date('G') - $h) * 3600);

    $people = [
        'priya'  => ['Dr. Priya Shah', 'School of Engineering', 'Associate Professor'],
        'rahul'  => ['Prof. Rahul Deshmukh', 'School of Management', 'Assistant Professor'],
        'sneha'  => ['Dr. Sneha Kulkarni', 'School of Design', 'Head of Department'],
        'amit'   => ['Prof. Amit Joshi', 'School of Science', 'Assistant Professor'],
        'neha'   => ['Dr. Neha Patil', 'School of Law', 'Professor'],
        'kavita' => ['Mrs. Kavita Rao', 'University Office', 'Deputy Registrar'],
        'sagar'  => ['Mr. Sagar More', 'University Office', 'IT Manager'],
    ];
    $uid = [];
    foreach ($people as $k => [$n, $sch, $des]) {
        q('INSERT INTO pp_users (name,email,role,school,designation,password_hash,must_change,active,created_at) VALUES (?,?,?,?,?,?,0,1,?)',
          [$n, $k . DEMO_DOMAIN, 'member', $sch, $des, '', now()]);
        $uid[$k] = (int) db()->lastInsertId();
    }

    // [code, title, school, category, priority, incharge, start, deadline, expected, status, photo, description, tasks[], updates[]]
    // task: [title, assignee, due, expected, status, progress]   update: [days ago, progress, status, note, blocker]
    $P = [
        ['DEMO-01', 'AI & IoT Centre of Excellence lab', 'School of Engineering', 'Infrastructure', 'High', 'priya', -45, 20, 35, 'At risk', 'lab',
         'Set up a 40-seat AI & IoT lab with GPU workstations, sensor kits and a project display wall.',
         [['Finalise lab layout & BOQ', 'Dr. Priya Shah', -30, -30, 'Done', 100], ['Purchase order for 40 workstations', 'Mrs. Kavita Rao', -15, -12, 'Done', 100],
          ['Electrical & network cabling', 'Mr. Sagar More', 5, 12, 'In progress', 60], ['Install GPU workstations & IoT kits', 'Mr. Sagar More', 12, 25, 'Not started', 0],
          ['Inauguration & first workshop', 'Dr. Priya Shah', 20, 35, 'Not started', 0]],
         [[-40, 10, 'On track', 'Layout approved by the Dean.', ''], [-25, 35, 'On track', 'Purchase order released to vendor.', ''],
          [-4, 52, 'At risk', 'Cabling 60% done; workstations delivery delayed by vendor.', 'Vendor delivery delayed about two weeks']]],
        ['DEMO-02', 'NAAC SSR Criterion 3 data compilation', 'School of Engineering', 'Accreditation', 'High', 'priya', -60, 25, 22, 'On track', 'files',
         'Collect and verify Research, Innovations & Extension data (Criterion 3) for the SSR.',
         [['Collect publications data 2021-26', 'Prof. Amit Joshi', -20, -18, 'Done', 100], ['Funded projects & patents evidence', 'Dr. Neha Patil', 0, 3, 'In progress', 80],
          ['Extension activities photos & reports', 'Dr. Sneha Kulkarni', 10, 10, 'In progress', 50], ['Final verification by IQAC', 'Dr. Priya Shah', 22, 22, 'Not started', 0]],
         [[-50, 15, 'On track', 'Data templates shared with all schools.', ''], [-20, 45, 'On track', 'Publications data received from 7 of 9 schools.', ''],
          [-2, 66, 'On track', 'Patents and funded projects evidence mostly collected.', '']]],
        ['DEMO-03', 'Industry MoU drive: 10 new partners', 'School of Management', 'Industry Connect', 'Medium', 'rahul', -30, 45, 40, 'On track', 'meeting',
         'Sign MoUs with 10 companies for internships, guest lectures and live projects.',
         [['Shortlist 25 target companies', 'Prof. Rahul Deshmukh', -20, -20, 'Done', 100], ['Meetings with HR heads', 'Prof. Rahul Deshmukh', 20, 20, 'In progress', 50],
          ['Legal vetting of MoU draft', 'Dr. Neha Patil', 25, 22, 'In progress', 70], ['Signing ceremony', 'Mrs. Kavita Rao', 45, 40, 'Not started', 0]],
         [[-25, 10, 'On track', 'Shortlist of 25 companies ready.', ''], [-3, 45, 'On track', '4 MoUs signed, 6 in discussion.', '']]],
        ['DEMO-04', 'Design Week 2027 exhibition', 'School of Design', 'Event', 'Medium', 'sneha', -20, 6, 14, 'Blocked', 'event',
         'Annual student design exhibition with industry jury and public open house.',
         [['Venue & date confirmation', 'Mrs. Kavita Rao', -5, 8, 'Blocked', 40], ['Student project selection', 'Dr. Sneha Kulkarni', 0, 0, 'Done', 100],
          ['Jury invitations', 'Dr. Sneha Kulkarni', 3, 5, 'In progress', 60], ['Posters & social media', 'Mr. Sagar More', 4, 6, 'Not started', 0]],
         [[-15, 25, 'On track', 'Project shortlist done.', ''], [-6, 40, 'Blocked', 'Waiting for auditorium approval.', 'Auditorium booking pending with Registrar office']]],
        ['DEMO-05', 'Research seed grant: 5 proposals', 'School of Science', 'Research', 'High', 'amit', -70, -4, 8, 'At risk', 'classroom',
         'Prepare and submit five seed-grant proposals to DST/SERB and industry.',
         [['Idea shortlisting', 'Prof. Amit Joshi', -55, -55, 'Done', 100], ['Draft 5 proposals', 'Prof. Amit Joshi', -20, -10, 'Done', 100],
          ['Internal review', 'Dr. Priya Shah', -8, 2, 'In progress', 60], ['Submit on funding portals', 'Prof. Amit Joshi', -4, 8, 'Not started', 0]],
         [[-60, 10, 'On track', 'Five ideas shortlisted.', ''], [-30, 40, 'On track', 'Drafts in progress.', ''], [-9, 70, 'At risk', 'Internal review taking longer than planned.', 'Two reviewers unavailable this week']]],
        ['DEMO-06', 'Moot court hall upgrade', 'School of Law', 'Infrastructure', 'Low', 'neha', -90, -20, null, 'Completed', 'hall',
         'Renovate the moot court hall with new benches, audio system and recording.',
         [['Civil work', 'Mrs. Kavita Rao', -50, -50, 'Done', 100], ['Audio & recording setup', 'Mr. Sagar More', -30, -28, 'Done', 100], ['Handover', 'Dr. Neha Patil', -20, -25, 'Done', 100]],
         [[-70, 30, 'On track', 'Civil work started.', ''], [-45, 70, 'On track', 'Civil work complete; audio being installed.', ''], [-25, 100, 'Completed', 'Hall handed over and first moot held.', '']]],
        ['DEMO-07', 'Online LMS migration', 'University Office', 'IT / Digital', 'High', 'sagar', -15, 60, 55, 'On track', null,
         'Move all courses from Moodle to ADYPU Online with single sign-on.',
         [['Course export from Moodle', 'Mr. Sagar More', 5, 5, 'In progress', 40], ['Faculty training (9 schools)', 'Dr. Priya Shah', 30, 30, 'Not started', 0],
          ['Student SSO go-live', 'Mr. Sagar More', 60, 55, 'Not started', 0]],
         [[-12, 5, 'On track', 'Migration plan approved.', ''], [-3, 15, 'On track', 'Export scripts tested on 20 courses.', '']]],
        ['DEMO-08', 'Student startup bootcamp', 'School of Management', 'Student Development', 'Medium', 'rahul', -5, 30, null, 'Not started', null,
         'Three-day bootcamp with mentors from the Pune startup ecosystem.',
         [['Mentor confirmations', 'Prof. Rahul Deshmukh', 15, null, 'Not started', 0], ['Registrations', 'Mr. Sagar More', 20, null, 'Not started', 0]], []],
    ];
    foreach ($P as [$code, $title, $sch, $cat, $prio, $own, $st, $dl, $exp, $status, $photo, $desc, $tasks, $ups]) {
        $lastUp = $ups ? end($ups) : null;
        q('INSERT INTO pp_projects (code,title,description,school,category,priority,owner_id,start_date,deadline,expected_date,status,progress,created_by,created_at,updated_at,last_update_at,completed_at)
           VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
          [$code, $title, $desc, $sch, $cat, $prio, $uid[$own], $d($st), $d($dl), $exp === null ? null : $d($exp), $status, $lastUp ? $lastUp[1] : 0,
           $uid[$own], $ts($st), now(), $lastUp ? $ts($lastUp[0]) : null, $status === 'Completed' ? $ts($lastUp[0]) : null]);
        $pid = (int) db()->lastInsertId();
        foreach ($tasks as $i => [$tt, $who, $due, $te, $tst, $tp])
            q('INSERT INTO pp_tasks (project_id,title,assignee,due_date,expected_date,status,progress,sort,updated_at,updated_by) VALUES (?,?,?,?,?,?,?,?,?,?)',
              [$pid, $tt, $who, $d($due), $te === null ? null : $d($te), $tst, $tp, $i, now(), $uid[$own]]);
        $upId = null;
        foreach ($ups as [$ago, $pg, $ust, $note, $blk]) {
            q('INSERT INTO pp_updates (project_id,user_id,progress,status,confidence,note,blockers,next_steps,created_at) VALUES (?,?,?,?,?,?,?,?,?)',
              [$pid, $uid[$own], $pg, $ust, $ust === 'At risk' || $ust === 'Blocked' ? 2 : 4, $note, $blk, '', $ts($ago)]);
            $upId = (int) db()->lastInsertId();
        }
        if ($photo && is_file($f = __DIR__ . "/assets/demo/$photo.jpg"))
            q('INSERT INTO pp_photos (project_id,update_id,user_id,mime,data,caption,created_at) VALUES (?,?,?,?,?,?,?)',
              [$pid, $upId, $uid[$own], 'image/jpeg', base64_encode(file_get_contents($f)), 'Site photo', $lastUp ? $ts($lastUp[0]) : now()]);
    }
}

function remove_demo(): int {
    $ids = array_map('intval', array_column(all("SELECT id FROM pp_projects WHERE code LIKE 'DEMO-%'"), 'id'));
    foreach ($ids as $pid) foreach (['pp_members', 'pp_milestones', 'pp_updates', 'pp_nudges', 'pp_photos', 'pp_tasks'] as $t) q("DELETE FROM $t WHERE project_id=?", [$pid]);
    q("DELETE FROM pp_projects WHERE code LIKE 'DEMO-%'");
    q('DELETE FROM pp_users WHERE email LIKE ?', ['%' . DEMO_DOMAIN]);
    return count($ids);
}
