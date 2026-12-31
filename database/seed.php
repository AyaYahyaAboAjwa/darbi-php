<?php
// Sample content, added only when there is none. Replace it with the real curriculum.
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

function seed_subjects(): void
{
    $subjects = [
        ['Mathematics', 'Numbers, equations, geometry and statistics.', [
            'Algebra' => ['Numbers and operations', 'Linear equations', 'Fractions and ratios'],
            'Geometry and data' => ['Geometry', 'Statistics basics', 'Probability'],
        ]],
        ['Science', 'Living things, matter, forces and energy.', [
            'Life' => ['The cell', 'Ecosystems', 'The human body'],
            'Matter and energy' => ['Matter and its states', 'Forces and motion', 'Energy'],
        ]],
        ['Arabic', 'Grammar, spelling, rhetoric and writing.', [
            'النحو والإملاء' => ['الجملة الاسمية', 'الجملة الفعلية', 'كتابة الهمزة'],
            'البلاغة والتعبير' => ['التشبيه', 'القراءة والفهم', 'التعبير الكتابي'],
        ]],
        ['English', 'Grammar, vocabulary, reading and writing.', [
            'Grammar' => ['Present tenses', 'Past tenses', 'Articles'],
            'Reading and writing' => ['Reading comprehension', 'School vocabulary', 'Writing a paragraph'],
        ]],
    ];

    // The other lessons start empty.
    $texts = [
        'Linear equations' => [
            'A linear equation has a variable raised only to the first power. You solve it by undoing each operation on both sides.',
            "An equation says that two expressions are equal, like 2x + 4 = 10.\n\nSolve 2x + 4 = 10\nSubtract 4 from both sides: 2x = 6\nDivide both sides by 2: x = 3\nCheck: 2(3) + 4 = 10",
        ],
        'The cell' => [
            'The cell is the smallest unit of life. Every living thing is made of one or more cells.',
            "The cell membrane controls what enters and leaves.\nThe nucleus holds the genetic material.\nThe mitochondria release energy from food.\n\nPlant cells also have a cell wall and chloroplasts.",
        ],
        'الجملة الاسمية' => [
            'الجملة الاسمية هي الجملة التي تبدأ باسم، وتتكوّن من ركنين: المبتدأ والخبر.',
            "المبتدأ اسم مرفوع نبدأ به الجملة، والخبر هو ما يتمّم معناها.\n\nالعلمُ نورٌ\nالعلم: مبتدأ مرفوع\nنور: خبر مرفوع",
        ],
    ];

    transaction(function () use ($subjects, $texts) {
        foreach ($subjects as $i => [$name, $description, $units]) {
            // No branch: every sample subject is for both.
            query('INSERT INTO subjects (subject_name, description, position) VALUES (?, ?, ?)', [$name, $description, $i + 1]);
            $subjectId = db()->lastInsertId();
            $unitPosition = 0;
            $lessonPosition = 0;
            foreach ($units as $title => $lessons) {
                query('INSERT INTO units (subject_id, unit_title, position) VALUES (?, ?, ?)', [$subjectId, $title, ++$unitPosition]);
                $unitId = db()->lastInsertId();
                foreach ($lessons as $lesson) {
                    [$summary, $content] = $texts[$lesson] ?? [null, null];
                    query(
                        'INSERT INTO lessons (subject_id, unit_id, lesson_title, summary, content, position) VALUES (?, ?, ?, ?, ?, ?)',
                        [$subjectId, $unitId, $lesson, $summary, $content, ++$lessonPosition],
                    );
                }
            }
        }
    });
    echo 'Added ' . count($subjects) . " sample subjects.\n";
}

/** One quiz for each of three sample lessons. */
function seed_quizzes(): void
{
    // Lesson => [quiz title, questions], and each question is [topic, text, choices, correct letter, explanation].
    // Two choices, True and False, make a true-or-false question.
    $trueFalse = ['True', 'False'];
    $quizzes = [
        'Linear equations' => ['Linear equations quiz', [
            ['Solving equations', 'Solve: x + 5 = 9', ['x = 4', 'x = 14', 'x = 5', 'x = 45'], 'A', 'Subtract 5 from both sides: x = 4.'],
            ['Solving equations', 'Solve: 3x = 21', ['x = 18', 'x = 24', 'x = 7', 'x = 63'], 'C', 'Divide both sides by 3: x = 7.'],
            ['Equations with fractions', 'Solve: x / 4 = 3', ['x = 7', 'x = 12', 'x = 1', 'x = 0.75'], 'B', 'Multiply both sides by 4: x = 12.'],
            ['What an equation is', 'x² + 1 = 5 is a linear equation.', $trueFalse, 'B', 'The variable is squared, so the equation is quadratic.'],
        ]],
        'The cell' => ['The cell quiz', [
            ['Parts of the cell', 'Which part controls what enters and leaves the cell?', ['Nucleus', 'Cell membrane', 'Mitochondria', 'Cell wall'], 'B', null],
            ['Parts of the cell', 'Where is the genetic material of a plant or animal cell kept?', ['Mostly in the nucleus', 'In the cell wall', 'In the cell membrane', 'In the vacuole'], 'A', null],
            ['Plant and animal cells', 'Animal cells have a cell wall.', $trueFalse, 'B', 'Plant cells have a cell wall. Animal cells have only a membrane.'],
            ['Plant and animal cells', 'Which part is found in plant cells but not in animal cells?', ['Nucleus', 'Mitochondria', 'Chloroplast', 'Cell membrane'], 'C', 'Chloroplasts are where photosynthesis happens.'],
        ]],
        'الجملة الاسمية' => ['اختبار الجملة الاسمية', [
            ['المبتدأ والخبر', 'ما المبتدأ في جملة: العلمُ نورٌ؟', ['العلم', 'نور', 'الجملة كلها', 'لا يوجد مبتدأ'], 'A', 'المبتدأ هو الاسم الذي بدأت به الجملة.'],
            ['المبتدأ والخبر', 'ما الخبر في جملة: السماءُ صافيةٌ؟', ['السماء', 'صافية', 'لا يوجد خبر', 'الجملة كلها'], 'B', 'الخبر هو ما يتمّم معنى المبتدأ.'],
            ['علامات الإعراب', 'المبتدأ اسم مرفوع.', $trueFalse, 'A', null],
            ['أنواع الجمل', 'جملة "كتبَ الطالبُ الدرسَ" جملة اسمية.', $trueFalse, 'B', 'بدأت الجملة بفعل، فهي جملة فعلية.'],
        ]],
    ];
    $added = 0;
    foreach ($quizzes as $lessonTitle => [$title, $questions]) {
        $lesson = row('SELECT lesson_id, subject_id FROM lessons WHERE lesson_title = ?', [$lessonTitle]);
        if (!$lesson) {
            continue;
        }
        transaction(function () use ($lesson, $title, $questions) {
            query('INSERT INTO quizzes (subject_id, lesson_id, quiz_title, published) VALUES (?, ?, ?, 1)', [$lesson['subject_id'], $lesson['lesson_id'], $title]);
            query('INSERT INTO quiz_versions (quiz_id) VALUES (?)', [db()->lastInsertId()]);
            $versionId = db()->lastInsertId();
            foreach ($questions as $i => [$topic, $text, $choices, $correct, $explanation]) {
                query(
                    'INSERT INTO questions (subject_id, question_type, topic, question_text, option_a, option_b, option_c, option_d, correct_option, explanation) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
                    [$lesson['subject_id'], count($choices) === 2 ? 'true_false' : 'multiple_choice', $topic, $text, ...array_pad($choices, 4, null), $correct, $explanation],
                );
                query('INSERT INTO quiz_questions (version_id, question_id, position) VALUES (?, ?, ?)', [$versionId, db()->lastInsertId(), $i + 1]);
            }
        });
        $added++;
    }
    echo "Added $added sample quizzes.\n";
}

if ((int) value('SELECT COUNT(*) FROM subjects') === 0) {
    seed_subjects();
}
if ((int) value('SELECT (SELECT COUNT(*) FROM quizzes) + (SELECT COUNT(*) FROM questions)') === 0) {
    seed_quizzes();
}
