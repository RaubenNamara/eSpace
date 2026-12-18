<?php
/**
 * Seeds Chemistry Virtual Lab practicals.
 *
 * S.5 volumetric analysis: relative atomic mass of M in MHSO4 (FA1, made from 3.40 g of Q in 250 cm³)
 * by titration against FA2 (0.1 M NaOH) with methyl orange, on the same guided bench in its indicator
 * mode (flask1 reaction 'indicator', 20 cm³ pipette). The weighing and making up are given as data.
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
 * S.4 dye stains (545/2, Mar/Apr 2026): chemical Q from two suppliers, BA1 vs BA2, decolourising a
 * fixed 25 cm³ of dye on the same bench (burette1 titrant_word "chemical Q").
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

/**
 * One titration of FA1 (the metal hydrogen sulphate, MHSO4) against FA2 (0.1 M sodium hydroxide)
 * with methyl orange: wash the flask (not before the first), rinse the burette with water and then
 * FA2 (first trial only), fill through the funnel, remove the funnel, read, pipette 20 cm³ of FA1
 * from the beaker into the flask, add methyl orange, titrate until it just turns yellow, read.
 */
function fa1Trial(int $trial): array
{
    $label = "Titration $trial: ";
    $steps = [];
    if ($trial > 1) {
        $steps[] = [$label . 'Click the wash bottle, then "Wash the conical flask".', 'flask1', 'pour', 'water', null, 'This empties the flask and washes it with distilled water, so every titration starts clean.'];
        $label = '';
    } else {
        $steps[] = [$label . 'Click the wash bottle, then "Rinse the burette".', 'burette1', 'pour', 'rinse_water', null, 'Distilled water washes out anything left in the burette.'];
        $steps[] = ['Click the FA2 bottle, then "Rinse the burette with FA2".', 'burette1', 'pour', 'rinse_FA2', null, 'A little FA2 removes the water left inside, so FA2 is not diluted.'];
        $label = '';
    }
    return array_merge($steps, [
        [$label . 'Click the FA2 bottle, then "' . ($trial === 1 ? 'Fill' : 'Refill') . ' the burette (through the funnel)".', 'burette1', 'pour', 'FA2', null, 'The funnel sits in the top of the burette while you pour. Fill to just below the 0 mark with the tap closed.'],
        ['Click the burette, then "Remove funnel".', 'funnel1', 'move', 'bench', null, 'Always take the funnel out before reading: drops left in it would run in later and spoil your reading.'],
        ['Click the burette, then "Read Burette" and "Record". This is your INITIAL reading.', 'burette1', 'measure', null, null, 'Read at eye level, at the bottom of the curved surface (meniscus) of the liquid.'],
        ['Click the pipette, then "Fill from the beaker (20 cm³)".', 'pipette1', 'measure', '20', 0.5, 'The pipette filler draws exactly 20.0 cm³ of FA1. Never suck with your mouth.'],
        ['Click the pipette, then "Pour into Flask".', 'flask1', 'pour', '20', 0.5, 'The 20.0 cm³ of FA1 runs into the conical flask on the white tile.'],
        ['Click the methyl orange dropper bottle beside the flask to add 2-3 drops.', 'flask1', 'pour', 'indicator', null, 'Methyl orange is red in the acidic FA1.'],
        ['Click the burette and press "Half" to let FA2 run in while you swirl. The tap closes by itself when the colour starts to change: then press "Add Drop" one drop at a time until the solution just turns yellow.', 'flask1', 'pour', 'end_point', null, 'The white tile helps you see the colour. Stop at the first drop that turns the solution yellow: that is the end point. Each drop is 0.05 cm³.'],
        ['Click the burette, then "Read Burette" and "Record". This is your FINAL reading.', 'burette1', 'measure', null, null, 'Volume of FA2 used = final reading - initial reading. It goes into your Results Table by itself.'],
    ]);
}

/**
 * One trial of the dye practical (545/2 Mar/Apr 2026, SMACON chemistry): chemical Q from one supplier
 * (BA1 or BA2) run from the burette into 25.0 cm³ of the dye until it just turns colourless. Same
 * bench actions as detergentTrial(), worded for the dye and the suppliers.
 */
function dyeTrial(string $key, string $supplier, int $trial, bool $first = false): array
{
    $label = "$key, trial $trial: ";
    $steps = [];
    if (!$first) {
        $steps[] = [$label . 'Click the wash bottle, then "Wash the conical flask".', 'flask1', 'pour', 'water', null, 'This empties the flask and washes it with distilled water, so every trial starts with a clean flask.'];
        $label = '';
    }
    if ($trial === 1) {
        $steps[] = [$label . 'Click the wash bottle, then "Rinse the burette".', 'burette1', 'pour', 'rinse_water', null, 'Distilled water washes out anything left in the burette' . ($first ? '.' : ' from the last chemical.')];
        $steps[] = ["Click the $key bottle ($supplier), then \"Rinse the burette with $key\".", 'burette1', 'pour', "rinse_$key", null, "A little $key removes the water left inside, so $key is not diluted."];
        $label = '';
    }
    return array_merge($steps, [
        [$label . "Click the $key bottle, then \"" . ($trial === 1 ? 'Fill' : 'Refill') . ' the burette (through the funnel)".', 'burette1', 'pour', $key, null, 'Use the funnel so the chemical does not splash on your skin. Fill to just below the 0.00 cm³ mark with the tap closed.'],
        ['Click the burette, then "Remove funnel".', 'funnel1', 'move', 'bench', null, 'Always take the funnel out before reading: drops left in it would run in later and spoil your reading.'],
        ['Click the burette, then "Read Burette" and "Record". This is your INITIAL burette reading.', 'burette1', 'measure', null, null, 'Read at eye level, at the bottom of the curved surface (meniscus) of the liquid.'],
        ['Click the pipette, then "Fill from the beaker (25 cm³)".', 'pipette1', 'measure', '25', 0.5, 'The pipette filler draws exactly 25.0 cm³ of the dye. Never suck with your mouth.'],
        ['Click the pipette, then "Pour into Flask" and "Pour".', 'flask1', 'pour', '25', 0.5, 'The 25.0 cm³ of dye runs into the conical flask standing on the white tile.'],
        ["Click the burette and press \"Half\" to let $key run in while you swirl the flask gently. The tap closes by itself when the dye turns pale: then press \"Add Drop\" one drop at a time until the dye just turns colourless.", 'flask1', 'pour', 'decolourised', null, 'Swirl gently so the dye does not splash. The white tile helps you see the colour. Stop at the first drop that makes the flask colourless: that is the end point. Each drop is 0.05 cm³.'],
        ['Click the burette, then "Read Burette" and "Record". This is your FINAL burette reading.', 'burette1', 'measure', null, null, "Volume of $key used = final reading - initial reading. It goes into your Results Table by itself."],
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
    [
        'template_key' => 'chemistry_s5_mhso4_relative_atomic_mass',
        'title' => 'S.5 Volumetric Analysis: Relative Atomic Mass of M in MHSO₄',
        'topic' => 'Volumetric analysis: acid-base titration',
        'difficulty' => 'intermediate',
        'minutes' => 75, 'marks' => 40,
        'skills' => ['recording_observations', 'lab_safety', 'experimental_analysis'],
        'objective' => 'To determine the relative atomic mass of the metal, M, in the metal hydrogen sulphate, MHSO₄.',
        'introduction' => "You are provided with\n- Substance Q: crystals of a metal hydrogen sulphate, MHSO₄.\n- FA2: 0.1 M sodium hydroxide solution.\n\n"
            . "You are required to determine the relative atomic mass of the metal, M, in the metal hydrogen sulphate.\n\n"
            . "Procedure\na) 3.4 g of Q was weighed accurately and dissolved in about 100 cm³ of water in a beaker. The weighing gave:\n   Mass of weighing bottle + Q = 13.10 g\n   Mass of weighing bottle = 9.70 g\n   Mass of Q used = 3.40 g\n"
            . "b) The solution was transferred into a 250 cm³ volumetric flask and made up to the mark with water. This is solution FA1, in the bottle on the bench.\n"
            . "c) In the lab: pipette 20.0 cm³ of FA1 into a conical flask, add 2-3 drops of methyl orange indicator and titrate with FA2 from the burette until the solution just turns yellow.\n"
            . "d) Repeat the titration until you obtain consistent results. Each titration goes into your Results Table by itself.\n\n"
            . "Tips\n- Volume of FA2 used = final burette reading - initial burette reading.\n- Swirl the flask all the time. When the colour starts to change the tap closes: add the last drops one at a time. The end point is the first drop that turns the solution yellow.\n- Use two titres that agree within 0.20 cm³ to work out the average.",
        'apparatus' => 'Burette (50 cm³), pipette (20 cm³) and pipette filler, conical flask, clamp and stand, white tile, beaker, funnel. (Balance, weighing bottle and 250 cm³ volumetric flask used to make FA1.)',
        'materials' => 'Substance Q (metal hydrogen sulphate, MHSO₄) made up as FA1, FA2 (0.1 M sodium hydroxide), methyl orange indicator, distilled water.',
        'safety' => 'Sodium hydroxide is corrosive and the hydrogen sulphate is acidic: wear a lab coat, gloves and goggles. Glass can break: handle it with care and clamp the burette to the stand. Clean up any spill at once and tell the teacher. Never suck with your mouth: always use a pipette filler.',
        'scene' => [
            trayItem('stand1', 'retort_stand', 'Retort stand and clamp'),
            trayItem('burette1', 'burette', 'Burette', [
                'liquid' => 'FA2 (sodium hydroxide)', 'color' => '#7dd3fc', 'capacity_ml' => 50, 'concordance_tolerance_ml' => 0.2,
                // end_ml is per 25 cm³ of FA1: 25.06 gives 20.05 cm³ for the 20 cm³ pipette (0.1 M FA1)
                'solutions' => [['key' => 'FA2', 'label' => 'FA2', 'end_ml' => 25.06, 'color' => '#7dd3fc']],
            ]),
            trayItem('tile1', 'white_tile', 'White tile'),
            trayItem('flask1', 'conical_flask', 'Conical flask', [
                'reaction' => 'indicator', 'liquid' => 'FA1', 'color' => '#eff6ff', 'capacity_ml' => 100, 'current_volume' => 0,
                'analyte_name' => 'FA1', 'bottle_key' => 'fa1', 'bottle_label' => 'FA1',
                'bottle_title' => 'FA1 (metal hydrogen sulphate solution)',
                'bottle_info' => 'FA1: 3.40 g of Q (MHSO₄) made up to 250 cm³ of solution. Pour some into the beaker and pipette from it.',
                'indicator' => ['label' => 'Methyl orange', 'start_color' => '#ef4444', 'pale_color' => '#f97316', 'end_color' => '#facc15', 'start_name' => 'red', 'pale_name' => 'orange', 'end_name' => 'yellow'],
            ]),
            trayItem('beaker1', 'beaker', 'Beaker'),
            trayItem('funnel1', 'filter_funnel', 'Funnel'),
            trayItem('pipette1', 'pipette', 'Pipette (20 cm³) and filler', ['capacity_ml' => 20]),
        ],
        'steps' => array_merge(
            [
                ['Safety first: put on your lab coat, gloves and goggles. Sodium hydroxide is corrosive.', null, 'acknowledge', null, null, null],
                ['Set up: click "Retort stand and clamp" in the Apparatus Tray (top left).', 'stand1', 'move', 'stand1', null, 'It goes on the bench and holds the burette.'],
                ['Click "Burette" in the tray.', 'burette1', 'move', 'burette1', null, 'It is clamped to the stand with its tap closed.'],
                ['Click "White tile" in the tray.', 'tile1', 'move', 'tile1', null, 'It goes under the burette so the colour change is easy to see.'],
                ['Click "Conical flask" in the tray.', 'flask1', 'move', 'flask1', null, 'It stands on the white tile under the burette tap.'],
                ['Click "Beaker" in the tray.', 'beaker1', 'move', 'beaker1', null, 'FA1 goes in here, and you pipette from it.'],
                ['Click "Funnel" in the tray.', 'funnel1', 'move', 'funnel1', null, 'You fill the burette through it.'],
                ['Click "Pipette (20 cm³) and filler" in the tray.', 'pipette1', 'move', 'pipette1', null, 'It measures exactly 20.0 cm³.'],
                ['Click the FA1 bottle, then "Pour into the beaker".', 'beaker1', 'pour', 'fa1', null, 'FA1 is the solution of Q (3.40 g made up to 250 cm³).'],
            ],
            fa1Trial(1), fa1Trial(2), fa1Trial(3),
        ),
        'questions' => [
            ['What colour is methyl orange in FA1, and what colour shows the end point?', 'short_answer', 'Red (pink) in the acidic FA1; the end point is when the solution just turns yellow.', 2, 'before_experiment'],
            ['Record the results of the weighing: mass of weighing bottle + Q, mass of weighing bottle, and mass of Q used (g).', 'observation', 'Mass of weighing bottle + Q = 13.10 g; mass of weighing bottle = 9.70 g; mass of Q used = 13.10 - 9.70 = 3.40 g.', 3, 'after_experiment'],
            ['Complete the results table: volume of pipette used, and for each titration the final burette reading, initial burette reading and volume of FA2 used (cm³).', 'observation', 'Volume of pipette = 20.0 cm³. Three titrations, each volume = final - initial, about 20.0-20.1 cm³ (e.g. 20.30, 20.10, 20.00 cm³), readings to 2 decimal places.', 4, 'after_experiment'],
            ['State the values used to calculate the average volume of FA2, and calculate the average volume of FA2 used.', 'calculation', 'Two (or more) titres agreeing within 0.20 cm³, e.g. 20.10 and 20.00 cm³. Average = (20.10 + 20.00) / 2 = 20.05 cm³.', 2, 'after_experiment'],
            ['Write the balanced equation for the reaction between the metal hydrogen sulphate and sodium hydroxide.', 'short_answer', '2MHSO₄(aq) + 2NaOH(aq) → M₂SO₄(aq) + Na₂SO₄(aq) + 2H₂O(l)', 2, 'after_experiment'],
            ['Calculate the number of moles of sodium hydroxide in the average volume of FA2.', 'calculation', '1000 cm³ of FA2 contain 0.1 mol, so 20.05 cm³ contain (0.1 × 20.05) / 1000 = 2.005 × 10⁻³ mol.', 2, 'after_experiment'],
            ['Calculate the number of moles of metal hydrogen sulphate that reacted with FA2.', 'calculation', 'Mole ratio MHSO₄ : NaOH = 2 : 2 = 1 : 1, so moles of MHSO₄ = 2.005 × 10⁻³ mol.', 2, 'after_experiment'],
            ['Calculate the molarity of the metal hydrogen sulphate, MHSO₄, in FA1.', 'calculation', '20 cm³ of FA1 contain 2.005 × 10⁻³ mol, so 1000 cm³ contain (2.005 × 10⁻³ × 1000) / 20 = 0.1 mol. Molarity = 0.1 M (0.1 mol per litre).', 2, 'after_experiment'],
            ['Calculate the concentration of MHSO₄ in FA1 in grams per litre.', 'calculation', '250 cm³ contain 3.4 g, so 1000 cm³ contain (3.4 × 1000) / 250 = 13.60 g. Concentration = 13.60 g per litre.', 2, 'after_experiment'],
            ['Calculate the molar mass of MHSO₄ and hence the relative atomic mass of the metal, M. (H = 1, S = 32, O = 16)', 'calculation', '0.1 mol contains 13.6 g, so 1 mol contains 13.6 / 0.1 = 136 g: molar mass of MHSO₄ = 136. M + 1 + 32 + (16 × 4) = M + 97 = 136, so M = 39.', 4, 'after_experiment'],
        ],
        'conclusion' => 'Write your conclusion: what is the relative atomic mass of the metal M, and how did your titration results lead to it?',
    ],
    [
        // From Mr Omoding's marking guide, Chemistry Paper 2 (practical) 545/2, Mar./April 2026,
        // SMACON chemistry department: removing dye stains, chemical Q from two suppliers.
        'template_key' => 'chemistry_dye_stain_suppliers_ba1_ba2',
        'title' => 'Removing Dye Stains: Which Supplier\'s Chemical Q Is Best? (BA1 vs BA2)',
        'topic' => 'Volumetric analysis: titration',
        'difficulty' => 'beginner',
        'minutes' => 60, 'marks' => 30,
        'skills' => ['recording_observations', 'lab_safety', 'experimental_analysis'],
        'objective' => 'To determine which chemical, BA1 (QC suppliers) or BA2 (BK suppliers), uses the smaller volume to decolourise a fixed volume of a dye, so as to advise the workers which supplier to buy from to remove dye stains effectively.',
        'introduction' => "The problem\nWorkers in a local tie and dye company wash their clothes with substance C after work, but it leaves dye stains on their clothes. They came to the school for technical advice. The chemistry teacher advised them to add a liquid chemical Q to the water when washing.\n\n"
            . "Chemical Q is sold by two suppliers: QC suppliers and BK suppliers. The best supplier is the one whose chemical is needed in the SMALLER volume to remove the dye.\n\n"
            . "The laboratory manual says dyes are removed by adding a liquid chemical in drops to a fixed volume of the dye:\n   dye + chemical Q → colourless solution\n\n"
            . "You are provided with\n- Dye solution\n- BA1: a sample of chemical Q from QC suppliers\n- BA2: a sample of chemical Q from BK suppliers\n\n"
            . "Procedure\na) Clamp a clean burette vertically on the retort stand.\nb) Rinse the burette, then fill it with BA1 through a funnel. Remove the funnel and read the burette (initial reading).\nc) Measure 25.0 cm³ of the dye solution with the pipette and run it into a clean conical flask.\nd) Put the flask on the white tile under the burette. Add BA1 drop by drop while swirling until the dye just turns colourless.\ne) Stop, read the burette (final reading) and record it in the table for BA1.\nf) Repeat steps (c) to (e) two more times to get consistent results.\ng) Wash the burette, then repeat steps (a) to (f) using BA2.\n\n"
            . "Tips\n- Volume used = final burette reading - initial burette reading.\n- Swirl gently all the time. When the dye turns pale the tap closes: add the last drops one at a time. The end point is the first drop that makes the dye colourless.\n- Your readings go into the Results Table by themselves after each final reading.",
        'apparatus' => 'Burette (50 cm³), retort stand and clamp, conical flask, pipette (25 cm³) and pipette filler (or a measuring cylinder), white tile, beaker, filter funnel.',
        'materials' => 'Dye solution, BA1 (chemical Q from QC suppliers), BA2 (chemical Q from BK suppliers), distilled water.',
        'safety' => 'The dye stains clothes: wear a long laboratory coat and swirl the flask gently so it does not splash. BA1 and BA2 may irritate the skin: wear disposable gloves and fill the burette through a filter funnel. Broken glass cuts: work on a flat bench that is not crowded, clamp the burette and wear closed shoes. Never suck with your mouth: use the pipette filler.',
        'scene' => [
            trayItem('stand1', 'retort_stand', 'Retort stand and clamp'),
            trayItem('burette1', 'burette', 'Burette', [
                'liquid' => 'Chemical Q', 'titrant_word' => 'chemical Q', 'color' => '#38bdf8', 'capacity_ml' => 50, 'concordance_tolerance_ml' => 0.2,
                // end_ml per 25 cm³ of dye: the marking guide's averages, BA1 13.10 and BA2 7.10 cm³
                'solutions' => [
                    ['key' => 'BA1', 'label' => 'BA1', 'end_ml' => 13.1, 'color' => '#38bdf8'],
                    ['key' => 'BA2', 'label' => 'BA2', 'end_ml' => 7.1, 'color' => '#4ade80'],
                ],
            ]),
            trayItem('tile1', 'white_tile', 'White tile'),
            trayItem('flask1', 'conical_flask', 'Conical flask', [
                'reaction' => 'decolourise', 'liquid' => 'dye solution', 'color' => '#7e22ce', 'capacity_ml' => 100, 'current_volume' => 0,
                'analyte_name' => 'dye solution', 'bottle_key' => 'dye', 'bottle_label' => 'Dye',
                'bottle_title' => 'Dye solution',
                'bottle_info' => 'Dye solution (purple): pour some into the beaker and pipette 25.0 cm³ from it for each trial.',
            ]),
            trayItem('beaker1', 'beaker', 'Beaker'),
            trayItem('funnel1', 'filter_funnel', 'Filter funnel'),
            trayItem('pipette1', 'pipette', 'Pipette (25 cm³) and filler'),
        ],
        'steps' => array_merge(
            [
                ['Safety first: put on a long laboratory coat, disposable gloves and closed shoes. The dye stains clothes and BA1/BA2 can irritate the skin.', null, 'acknowledge', null, null, null],
                ['Set up: click "Retort stand and clamp" in the Apparatus Tray (top left).', 'stand1', 'move', 'stand1', null, 'It goes on a flat bench and holds the burette.'],
                ['Click "Burette" in the tray.', 'burette1', 'move', 'burette1', null, 'It is clamped vertically to the stand with its tap closed.'],
                ['Click "White tile" in the tray.', 'tile1', 'move', 'tile1', null, 'It goes under the burette so the colour change is easy to see.'],
                ['Click "Conical flask" in the tray.', 'flask1', 'move', 'flask1', null, 'It stands on the white tile under the burette tap.'],
                ['Click "Beaker" in the tray.', 'beaker1', 'move', 'beaker1', null, 'The dye goes in here, and you pipette from it.'],
                ['Click "Filter funnel" in the tray.', 'funnel1', 'move', 'funnel1', null, 'You fill the burette through it, so the chemical does not splash.'],
                ['Click "Pipette (25 cm³) and filler" in the tray.', 'pipette1', 'move', 'pipette1', null, 'It measures exactly 25.0 cm³ of the dye.'],
                ['Click the Dye bottle, then "Pour into the beaker".', 'beaker1', 'pour', 'dye', null, 'This is the dye solution whose colour you will remove.'],
            ],
            dyeTrial('BA1', 'QC suppliers', 1, true), dyeTrial('BA1', 'QC suppliers', 2), dyeTrial('BA1', 'QC suppliers', 3),
            dyeTrial('BA2', 'BK suppliers', 1), dyeTrial('BA2', 'BK suppliers', 2), dyeTrial('BA2', 'BK suppliers', 3),
        ),
        'questions' => [
            ['State the aim of the experiment.', 'short_answer', 'To determine the chemical between BA1 and BA2 that uses a smaller volume to decolourise a fixed volume of the dye, so it can be used by the workers to remove the dye stains. Or: to determine the best supplier (QC or BK) whose chemical uses a small volume to decolourise the dye, to advise the workers.', 2, 'before_experiment'],
            ['State your hypothesis.', 'short_answer', 'Any one: chemical BA1 uses a smaller volume than BA2 to decolourise a fixed volume of the dye; or chemical BA2 uses a smaller volume to decolourise the dye; or supplier BK is the best supplier, as its chemical uses a smaller volume to decolourise a fixed volume of the dye than supplier QC.', 2, 'before_experiment'],
            ['Identify the independent, dependent and controlled variables.', 'short_answer', 'Independent: the chemical sample, BA1 or BA2. Dependent: the volume of BA1 or BA2 used to turn the dye colourless. Controlled: the volume of the dye used (25.0 cm³), the temperature of the solutions, the concentration of the dye solution.', 3, 'before_experiment'],
            ['List the apparatus and materials you used.', 'short_answer', 'Burette, retort stand and clamp, conical flask, pipette (or measuring cylinder), white tile, beaker, filter funnel; dye solution, BA1, BA2, distilled water.', 2, 'before_experiment'],
            ['Give two risks in this experiment and how each one is reduced (mitigated).', 'short_answer', 'Dye staining clothes when it splashes during measuring, transfer and swirling: wear a long laboratory coat and swirl gently. Skin irritation by BA1/BA2 when filling the burette: fill through a filter funnel and wear disposable gloves. Cuts from broken glass (flask/beaker): work on a flat bench without congestion and wear closed shoes.', 4, 'before_experiment'],
            ['Write the procedure you followed, in order.', 'procedure', 'Clamp a clean burette vertically on the stand; fill it with BA1 (adjust to 0.00 cm³ / read it); measure 25.0 cm³ of the dye into a clean conical flask; put the flask under the burette and add BA1 drop by drop while swirling until the dye turns colourless; read and record the final reading in the BA1 table; repeat two more times for consistent results; wash the burette and repeat using BA2.', 4, 'before_experiment'],
            ['Record your results: a table for BA1 and a table for BA2, each with the final burette reading, initial burette reading and volume used (cm³) for experiments 1, 2 and 3. State the volume of dye used.', 'observation', 'Volume of dye used = 25.0 cm³. BA1 about 13.10, 13.20, 13.00 cm³; BA2 about 7.10, 7.00, 7.20 cm³; each volume = final - initial, readings to 2 decimal places.', 6, 'after_experiment'],
            ['Analyse your results: calculate the average volume of BA1 and of BA2 used. Show your working.', 'calculation', 'Average BA1 = (13.10 + 13.20 + 13.00) / 3 = 39.30 / 3 = 13.10 cm³. Average BA2 = (7.10 + 7.00 + 7.20) / 3 = 21.30 / 3 = 7.10 cm³. BA2 used 7.10 cm³, smaller than the 13.10 cm³ of BA1.', 3, 'after_experiment'],
            ['Make a conclusion and advise the workers on the best supplier to buy from, based on your results.', 'short_answer', 'Chemical BA2 from BK suppliers used a smaller volume than BA1 from QC suppliers to decolourise the dye, so BA2 is the best chemical for removing the stains. I advise the workers to buy chemical Q from BK suppliers, because a smaller volume of it removes the dye.', 4, 'after_experiment'],
        ],
        'conclusion' => 'Write your conclusion: which chemical, BA1 or BA2, removed the dye using the smaller volume, and which supplier should the workers buy from?',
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
