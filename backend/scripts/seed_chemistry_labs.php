<?php
/**
 * Seeds Chemistry Virtual Lab practicals.
 *
 * S.3 scenario task: which detergent (A or B) removes the purple colour of potassium permanganate
 * ("dye water") using the least volume. Runs on the titration bench (render_component 'titration')
 * in its decolourising mode (flask1 reaction 'decolourise'): no indicator, the purple fades as the
 * detergent goes in. The student sets up every piece of apparatus from the tray and uses every
 * material: potassium permanganate poured into a beaker and pipetted from it, the burette rinsed with
 * distilled water and the detergent and filled through the funnel, the flask washed between trials.
 * Three trials with each detergent; each titre goes into the Results Table by itself.
 *
 * Safe to re-run: a template whose template_key exists is skipped. --refresh=<template_key> rewrites
 * one in place while no class has been given it.
 *
 * Usage: php backend/scripts/seed_chemistry_labs.php [--refresh=<template_key>]
 */

require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/Database.php';

$db = \eSpace\Config\Database::getInstance();

const CHEMISTRY_SUBJECT_ID = 10;
const CHEMISTRY_DEPARTMENT_ID = 10;

/**
 * One titration trial with one detergent, as done at the bench. Every step is one action and says
 * exactly what to click; the hint gives the reason. Wash the flask (not before the very first
 * trial), rinse the burette with water and then the detergent when changing detergent, fill it
 * through the funnel, remove the funnel, read, pipette from the beaker, run into the flask, titrate,
 * read.
 */
function detergentTrial(string $key, int $trial, bool $first = false): array
{
    $name = "Detergent $key";
    $label = "$name, trial $trial: ";
    $steps = [];
    if (!$first) {
        $steps[] = [$label . 'Click the wash bottle, then "Wash the conical flask".', 'flask1', 'pour', 'water', null, 'This empties the flask and washes it with distilled water, so every trial starts clean.'];
        $label = '';
    }
    if ($trial === 1) {
        $steps[] = [$label . 'Click the wash bottle, then "Rinse the burette".', 'burette1', 'pour', 'rinse_water', null, 'Distilled water washes out anything left in the burette.'];
        $steps[] = ["Click the $name bottle, then \"Rinse the burette with $name\".", 'burette1', 'pour', "rinse_$key", null, 'A little detergent removes the water left inside, so the detergent is not diluted.'];
        $label = '';
    }
    return array_merge($steps, [
        [$label . "Click the $name bottle, then \"" . ($trial === 1 ? 'Fill' : 'Refill') . ' the burette (through the funnel)".', 'burette1', 'pour', $key, null, 'The funnel sits in the top of the burette while you pour. Fill to just below the 0 mark with the tap closed.'],
        ['Click the burette, then "Remove funnel".', 'funnel1', 'move', 'bench', null, 'Always take the funnel out before reading: drops left in it would run in later and spoil your reading.'],
        ['Click the burette, then "Read Burette" and "Record". This is your INITIAL reading.', 'burette1', 'measure', null, null, 'Read at eye level, at the bottom of the curved surface of the liquid.'],
        ['Click the pipette, then "Fill from the beaker (25 cm³)".', 'pipette1', 'measure', '25', 0.5, 'The pipette filler draws exactly 25 cm³ of the purple solution. Never suck with your mouth.'],
        ['Click the pipette, then "Pour into Flask" and "Pour".', 'flask1', 'pour', '25', 0.5, 'The 25 cm³ of purple solution runs into the conical flask on the white tile.'],
        ["Click the burette and press \"Half\" to let $name run in while you swirl. The tap closes by itself when the purple turns pale: then press \"Add Drop\" one drop at a time (about 6 drops) until the purple just disappears.", 'flask1', 'pour', 'decolourised', null, 'The white tile helps you see the colour. Stop at the first drop that makes the flask colourless: that is the end point. Each drop is 0.05 cm³.'],
        ['Click the burette, then "Read Burette" and "Record". This is your FINAL reading.', 'burette1', 'measure', null, null, 'Volume used (titre) = final reading - initial reading. It goes into your Results Table by itself.'],
    ]);
}

/** Apparatus the student takes from the tray and sets up. */
function trayItem(string $key, string $type, string $label, array $props = []): array
{
    return ['key' => $key, 'object_type' => $type, 'position' => ['x' => 0, 'y' => 0, 'z' => 0], 'in_tray' => true, 'props' => array_merge(['label' => $label], $props)];
}

$templates = [
    [
        'template_key' => 'chemistry_detergent_decolourise_titration',
        'title' => 'Which Detergent Cleans Dye Water Better? (Titration)',
        'topic' => 'Volumetric analysis: titration',
        'difficulty' => 'beginner',
        'minutes' => 60, 'marks' => 30,
        'skills' => ['recording_observations', 'lab_safety', 'experimental_analysis'],
        'objective' => 'To find out which detergent (A or B) removes the purple colour from dye-like water using the smaller volume.',
        'introduction' => "The problem\nA group in town makes tie-dye clothes. They pour their coloured waste water into the drainage channels. The water nearby has changed colour and some children now have skin rashes. The group wants to know which detergent, A or B, cleans the coloured water better, so they use less of it and protect the water.\n\n"
            . "How we test it\nPurple potassium permanganate solution acts as the \"dye water\". You put the same amount, 25 cm³, in a flask each time. Then you add detergent from a burette, a little at a time, until the purple colour just disappears. The burette tells you how much detergent you used.\n\n"
            . "The key idea: the detergent that needs LESS volume to remove the purple colour is the MORE effective one.\n\n"
            . "What you will do\n1. Set up: take the apparatus from the tray and put it on the bench. The bottles of detergent A, detergent B, potassium permanganate and the wash bottle of distilled water are already on the bench.\n2. Pour some potassium permanganate into the beaker. You will pipette from it.\n3. Rinse the burette, fill it with detergent A through the funnel and do 3 trials.\n4. Rinse the burette, fill it with detergent B and do 3 trials.\n5. Work out the average volume for each detergent, compare them, and advise the group.\n\n"
            . "Tips\n- Volume used (titre) = final burette reading - initial burette reading.\n- Swirl the flask all the time. When the colour turns pale the tap closes: add the last few drops one at a time. The end point is when the purple JUST disappears.\n- Your results go into the Results Table by themselves after each final reading.",
        'apparatus' => 'Burette, conical flask, pipette (25 cm³) and pipette filler, clamp and stand, white tile, beaker, funnel.',
        'materials' => 'Detergent solutions A and B, potassium permanganate solution (purple), distilled water.',
        'safety' => 'Potassium permanganate stains skin and clothes: wear a lab coat and gloves. Glass can break: handle it with care and clamp the burette to the stand. Clean up any spill at once and tell the teacher. Never suck with your mouth: always use a pipette filler.',
        'scene' => [
            trayItem('stand1', 'retort_stand', 'Retort stand and clamp'),
            trayItem('burette1', 'burette', 'Burette', [
                'liquid' => 'Detergent', 'color' => '#38bdf8', 'capacity_ml' => 50, 'concordance_tolerance_ml' => 0.2,
                'solutions' => [
                    ['key' => 'A', 'label' => 'Detergent A', 'end_ml' => 16.4, 'color' => '#38bdf8'],
                    ['key' => 'B', 'label' => 'Detergent B', 'end_ml' => 23.8, 'color' => '#4ade80'],
                ],
            ]),
            trayItem('tile1', 'white_tile', 'White tile'),
            trayItem('flask1', 'conical_flask', 'Conical flask', [
                'reaction' => 'decolourise', 'liquid' => 'potassium permanganate solution', 'color' => '#7e22ce', 'capacity_ml' => 100, 'current_volume' => 0,
            ]),
            trayItem('beaker1', 'beaker', 'Beaker'),
            trayItem('funnel1', 'filter_funnel', 'Funnel'),
            trayItem('pipette1', 'pipette', 'Pipette and filler'),
        ],
        'steps' => array_merge(
            [
                ['Safety first: put on your lab coat, gloves and goggles. Potassium permanganate stains skin and clothes.', null, 'acknowledge', null, null, null],
                ['Set up: click "Retort stand and clamp" in the Apparatus Tray (top left).', 'stand1', 'move', 'stand1', null, 'It goes on the bench and holds the burette.'],
                ['Click "Burette" in the tray.', 'burette1', 'move', 'burette1', null, 'It is clamped to the stand with its tap closed.'],
                ['Click "White tile" in the tray.', 'tile1', 'move', 'tile1', null, 'It goes under the burette so the colour change is easy to see.'],
                ['Click "Conical flask" in the tray.', 'flask1', 'move', 'flask1', null, 'It stands on the white tile under the burette tap.'],
                ['Click "Beaker" in the tray.', 'beaker1', 'move', 'beaker1', null, 'The potassium permanganate goes in here, and you pipette from it.'],
                ['Click "Funnel" in the tray.', 'funnel1', 'move', 'funnel1', null, 'You fill the burette through it.'],
                ['Click "Pipette and filler" in the tray.', 'pipette1', 'move', 'pipette1', null, 'It measures exactly 25 cm³.'],
                ['Click the KMnO4 bottle, then "Pour into the beaker".', 'beaker1', 'pour', 'kmno4', null, 'Potassium permanganate (purple) is the "dye water".'],
            ],
            detergentTrial('A', 1, true), detergentTrial('A', 2), detergentTrial('A', 3),
            detergentTrial('B', 1), detergentTrial('B', 2), detergentTrial('B', 3),
        ),
        'questions' => [
            ['State the aim of this investigation.', 'short_answer', 'To determine which detergent (A or B) is more effective in reacting with dye-like water, using the least volume during titration.', 1, 'before_experiment'],
            ['State your hypothesis.', 'short_answer', 'The detergent that requires less volume to remove the purple colour from a fixed volume of dye-like water is more effective.', 1, 'before_experiment'],
            ['Identify the independent, dependent and controlled variables.', 'short_answer', 'Independent: type of detergent (A or B). Dependent: volume of detergent needed to decolourise the purple solution. Controlled: volume and concentration of potassium permanganate (25 cm³), titration technique, apparatus used, temperature.', 3, 'before_experiment'],
            ['Complete the results table: for each trial give the volume of detergent A and of detergent B used (cm³), with your observations.', 'observation', 'Trials 1-3 for A about 16.4 cm³ each, for B about 23.8 cm³ each (readings close to each other). Observation: purple colour fades and just disappears (colourless) at the end point.', 6, 'after_experiment'],
            ['Calculate the average volume used for each detergent. Show your working.', 'calculation', 'Average = (trial 1 + trial 2 + trial 3) / 3. Detergent A about 16.4 cm³; detergent B about 23.8 cm³.', 4, 'after_experiment'],
            ['Which detergent used the smaller average volume?', 'short_answer', 'Detergent A.', 1, 'after_experiment'],
            ['Which detergent would you recommend to the cooperative? Give a reason from your results.', 'short_answer', 'Detergent A: it removed the purple colour from the same volume of dye water using a smaller volume, so it is more effective (and cheaper to use).', 3, 'after_experiment'],
            ['Suggest a reason why one detergent performed better than the other.', 'short_answer', 'Detergent A is more concentrated / contains more of the active (reacting) substance per cm³, so less of it is needed to react with all the colour.', 2, 'after_experiment'],
            ['Suggest one environmental benefit of using less detergent in waste water treatment.', 'short_answer', 'Less detergent is released into drainage and water sources, so less water pollution (e.g. less foam, less harm to fish and plants, less skin irritation), and it costs less.', 2, 'after_experiment'],
            ['Give two risks in this experiment and how you reduced each one.', 'short_answer', 'Potassium permanganate stains skin/clothes: wore lab coat and gloves. Glassware can break: handled with care, clamped the burette. Spills: cleaned up at once and reported to the teacher.', 2, 'after_experiment'],
        ],
        'conclusion' => 'Write your conclusion: which detergent is more effective for treating the waste water, and how do your results show it?',
    ],
];

// ---- Insert / refresh ------------------------------------------------------------------------------
$exists = $db->prepare('SELECT id FROM virtual_lab_experiments WHERE template_key = ?');
$insExp = $db->prepare(
    "INSERT INTO virtual_lab_experiments
        (title, subject_id, topic, category, difficulty, render_mode, render_component, template_key, template_version,
         engine_version, estimated_duration_minutes, competency, practical_skills, objective, introduction, apparatus,
         materials, safety_precautions, scene_objects, conclusion_prompt, marks, is_template, status)
     VALUES (?, ?, ?, 'chemistry', ?, '2d', 'titration', ?, 1, 'titration-2d-v1', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, 'published')"
);
$insStep = $db->prepare(
    'INSERT INTO virtual_lab_steps (experiment_id, step_number, instruction, target_object_key, required_action, expected_value, tolerance, hint, is_safety_check)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
);
$insQ = $db->prepare(
    "INSERT INTO virtual_lab_questions (experiment_id, question_number, question_text, question_type, stage, requirement, expected_answer, marks)
     VALUES (?, ?, ?, ?, ?, 'notebook_only', ?, ?)"
);
$insDept = $db->prepare('INSERT INTO virtual_lab_experiment_departments (experiment_id, department_id) VALUES (?, ?)');
$skills = new \eSpace\App\Services\PracticalSkillService();

$refresh = [];
foreach ($argv as $arg) if (str_starts_with($arg, '--refresh=')) $refresh = array_filter(explode(',', substr($arg, 10)));

function writeChildren(int $id, array $t): void
{
    global $insStep, $insQ;
    foreach ($t['steps'] as $i => [$text, $target, $action, $expected, $tol, $hint]) {
        $insStep->execute([$id, $i + 1, $text, $target, $action, $expected, $tol, $hint, $action === 'acknowledge' ? 1 : 0]);
    }
    foreach ($t['questions'] as $i => [$text, $type, $answer, $marks, $stage]) {
        $insQ->execute([$id, $i + 1, $text, $type, $stage, $answer, $marks]);
    }
}

foreach ($templates as $t) {
    $exists->execute([$t['template_key']]);
    $existingId = (int) $exists->fetchColumn();
    $scene = json_encode($t['scene'], JSON_UNESCAPED_UNICODE);
    if ($existingId && in_array($t['template_key'], $refresh, true)) {
        $used = $db->prepare('SELECT COUNT(*) FROM virtual_lab_assignments WHERE experiment_id = ?');
        $used->execute([$existingId]);
        if ((int) $used->fetchColumn() > 0) { echo "NOT refreshed (already given to a class): {$t['title']}\n"; continue; }
        $db->beginTransaction();
        try {
            $db->prepare(
                "UPDATE virtual_lab_experiments SET title = ?, topic = ?, difficulty = ?, estimated_duration_minutes = ?, competency = ?, practical_skills = ?,
                   objective = ?, introduction = ?, apparatus = ?, materials = ?, safety_precautions = ?, scene_objects = ?, conclusion_prompt = ?, marks = ?,
                   updated_at = NOW() WHERE id = ?"
            )->execute([$t['title'], $t['topic'], $t['difficulty'], $t['minutes'], $t['objective'], json_encode($t['skills']), $t['objective'],
                $t['introduction'], $t['apparatus'], $t['materials'], $t['safety'], $scene, $t['conclusion'], $t['marks'], $existingId]);
            $db->prepare('DELETE ss FROM virtual_lab_step_skills ss JOIN virtual_lab_steps s ON s.id = ss.step_id WHERE s.experiment_id = ?')->execute([$existingId]);
            $db->prepare('DELETE FROM virtual_lab_steps WHERE experiment_id = ?')->execute([$existingId]);
            $db->prepare('DELETE FROM virtual_lab_questions WHERE experiment_id = ?')->execute([$existingId]);
            writeChildren($existingId, $t);
            $db->commit();
            $skills->syncStepSkills($existingId);
            echo "refreshed #$existingId: {$t['title']}\n";
        } catch (\Throwable $e) {
            $db->rollBack();
            echo "FAILED refresh {$t['title']}: {$e->getMessage()}\n";
        }
        continue;
    }
    if ($existingId) { echo "skip (exists): {$t['title']}\n"; continue; }

    $db->beginTransaction();
    try {
        $insExp->execute([
            $t['title'], CHEMISTRY_SUBJECT_ID, $t['topic'], $t['difficulty'], $t['template_key'], $t['minutes'], $t['objective'],
            json_encode($t['skills']), $t['objective'], $t['introduction'], $t['apparatus'], $t['materials'], $t['safety'], $scene,
            $t['conclusion'], $t['marks'],
        ]);
        $id = (int) $db->lastInsertId();
        writeChildren($id, $t);
        $insDept->execute([$id, CHEMISTRY_DEPARTMENT_ID]);
        $db->commit();
        $skills->syncStepSkills($id);
        echo "added #$id: {$t['title']} (" . count($t['steps']) . " steps, " . count($t['questions']) . " questions)\n";
    } catch (\Throwable $e) {
        $db->rollBack();
        echo "FAILED {$t['title']}: {$e->getMessage()}\n";
    }
}
