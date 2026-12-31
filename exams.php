<?php
// UC-08: the past ministerial exams of the student's branch.
require __DIR__ . '/app/bootstrap.php';
require __DIR__ . '/app/subjects.php';

$user = require_role('student');
$exams = rows(
    "SELECT r.*, s.subject_name FROM resources r JOIN subjects s ON s.subject_id = r.subject_id
     WHERE r.kind = 'past_exam' AND (s.branch IS NULL OR s.branch = ?)
     ORDER BY s.position, s.subject_id, r.exam_year DESC, r.resource_title",
    [$user['branch']],
);
$subjects = [];
foreach ($exams as $exam) {
    $subjects[$exam['subject_id']][] = $exam;
}

page_start('Past exams', 'exams.php');
echo '<h1 class="page-title">Past ministerial exams <span class="pill">' . BRANCHES[$user['branch']] . ' branch</span></h1>';
if (!$subjects) {
    echo '<p class="card muted">No past exams have been added for your branch yet.</p>';
}
echo '<div class="stack">';
foreach ($subjects as $exams) {
    echo '<section class="card"><h2><bdi>' . e($exams[0]['subject_name']) . '</bdi></h2>';
    resource_list($exams);
    echo '</section>';
}
echo '</div>';
page_end();
