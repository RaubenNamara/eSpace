<?php

declare(strict_types=1);

namespace eSpace\App\Services;

use InvalidArgumentException;

/**
 * Checks a simulation document from the Studio (frontend/src/simulation/types.ts) and returns a
 * clean copy: only the known fields, sizes and counts kept in bounds, formulas limited to the
 * characters of arithmetic, pictures only from this site. A simulation is data, never code - the
 * player draws it with its own components, and formulas are parsed (never eval'd) by the browser.
 */
class SimulationDoc
{
    public const MAX_BYTES = 400000;
    public const SUBJECTS = ['physics', 'mathematics', 'geography', 'economics', 'chemistry', 'biology', 'agriculture', 'ict', 'other'];

    private const NAME = '/^[A-Za-z_][A-Za-z0-9_]{0,39}$/';
    private const RESERVED = ['t', 'pi', 'PI', 'e', 'true', 'false', 'playing', 'and', 'or', 'not', 'x'];
    private const FORMULA = '/^[A-Za-z0-9_.+\-*\/^%()<>=!&|?:,\s]*$/';
    private const CONTROL_TYPES = ['slider', 'number', 'toggle', 'select', 'button'];
    private const CONTROL_ACTIONS = ['start', 'pause', 'toggle', 'reset', 'record', 'clear', 'set'];
    private const RULE_ACTIONS = ['set', 'pause', 'message', 'reset', 'record'];

    /** @return array<string, mixed> */
    public static function validate(mixed $doc): array
    {
        if (is_string($doc)) {
            $doc = json_decode($doc, true);
        }
        if (!is_array($doc)) {
            throw new InvalidArgumentException('The simulation could not be read.');
        }
        $raw = json_encode($doc);
        if ($raw === false || strlen($raw) > self::MAX_BYTES) {
            throw new InvalidArgumentException('The simulation is too large to save (keep it under 400 KB).');
        }

        $stage = is_array($doc['stage'] ?? null) ? $doc['stage'] : [];
        $settings = is_array($doc['settings'] ?? null) ? $doc['settings'] : [];
        $out = [
            'schema' => 1,
            'stage' => [
                'width' => self::num($stage['width'] ?? 800, 200, 2000),
                'height' => self::num($stage['height'] ?? 450, 150, 1500),
                'background' => self::color($stage['background'] ?? '#ffffff', '#ffffff'),
                'grid' => !empty($stage['grid']),
                'gridSize' => self::num($stage['gridSize'] ?? 25, 5, 200),
            ],
            'settings' => [
                'autoplay' => !empty($settings['autoplay']),
                'speed' => self::num($settings['speed'] ?? 1, 0.05, 5),
                'showTime' => ($settings['showTime'] ?? true) !== false,
                'showToolbar' => ($settings['showToolbar'] ?? true) !== false,
            ] + (
                // the slider that moves by itself while it plays: '' none, a variable's name, missing = automatic
                isset($settings['sweep']) && is_string($settings['sweep']) && preg_match('/^([A-Za-z_][A-Za-z0-9_]{0,39})?$/', $settings['sweep'])
                    ? ['sweep' => $settings['sweep']] : []
            ),
            'variables' => [],
            'derived' => [],
            'objects' => [],
            'controls' => [],
            'rules' => [],
        ];

        $names = [];
        foreach (self::list($doc['variables'] ?? [], 60, 'variables') as $v) {
            $name = self::name($v['name'] ?? '', 'variable');
            if (isset($names[$name])) {
                throw new InvalidArgumentException("Two values are both called \"{$name}\".");
            }
            $names[$name] = true;
            $min = self::num($v['min'] ?? 0, -1e9, 1e9);
            $max = self::num($v['max'] ?? 100, -1e9, 1e9);
            $out['variables'][] = [
                'name' => $name,
                'label' => self::text($v['label'] ?? '', 80),
                'value' => self::num($v['value'] ?? 0, -1e9, 1e9),
                'min' => $min,
                'max' => $max,
                'step' => self::num($v['step'] ?? 1, 0, 1e9),
                'unit' => self::text($v['unit'] ?? '', 20),
            ];
        }
        foreach (self::list($doc['derived'] ?? [], 60, 'calculated values') as $d) {
            $name = self::name($d['name'] ?? '', 'calculated value');
            if (isset($names[$name])) {
                throw new InvalidArgumentException("Two values are both called \"{$name}\".");
            }
            $names[$name] = true;
            $out['derived'][] = [
                'name' => $name,
                'label' => self::text($d['label'] ?? '', 80),
                'expr' => self::formula($d['expr'] ?? ''),
                'unit' => self::text($d['unit'] ?? '', 20),
                'decimals' => (int) self::num($d['decimals'] ?? 2, 0, 6),
            ];
        }

        $objNames = [];
        $ids = [];
        foreach (self::list($doc['objects'] ?? [], 400, 'objects') as $o) {
            $type = (string) ($o['type'] ?? '');
            if (!preg_match('/^[A-Za-z][A-Za-z0-9]{1,30}$/', $type)) {
                continue;
            }
            $id = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($o['id'] ?? '')) ?: bin2hex(random_bytes(6));
            $id = substr($id, 0, 40);
            if (isset($ids[$id])) {
                $id = substr($id, 0, 28) . bin2hex(random_bytes(6));
            }
            $ids[$id] = true;
            $name = self::name($o['name'] ?? '', 'object');
            if (isset($objNames[$name])) {
                throw new InvalidArgumentException("Two objects are both called \"{$name}\". Give each its own name.");
            }
            $objNames[$name] = true;
            $out['objects'][] = [
                'id' => $id,
                'type' => $type,
                'name' => $name,
                'x' => self::num($o['x'] ?? 0, -10000, 10000),
                'y' => self::num($o['y'] ?? 0, -10000, 10000),
                'w' => self::num($o['w'] ?? 100, 1, 5000),
                'h' => self::num($o['h'] ?? 100, 1, 5000),
                'rotation' => self::num($o['rotation'] ?? 0, -3600, 3600),
                'visible' => ($o['visible'] ?? true) !== false,
                'locked' => !empty($o['locked']),
                'draggable' => !empty($o['draggable']),
                'props' => self::props($o['props'] ?? []),
                'bind' => self::binds($o['bind'] ?? []),
            ];
        }

        foreach (self::list($doc['controls'] ?? [], 40, 'controls') as $c) {
            $type = in_array($c['type'] ?? '', self::CONTROL_TYPES, true) ? $c['type'] : 'slider';
            $action = in_array($c['action'] ?? '', self::CONTROL_ACTIONS, true) ? $c['action'] : 'set';
            $options = [];
            foreach (self::list($c['options'] ?? [], 20, 'choices') as $op) {
                $options[] = ['label' => self::text($op['label'] ?? '', 60), 'value' => self::num($op['value'] ?? 0, -1e9, 1e9)];
            }
            $var = (string) ($c['variable'] ?? '');
            $out['controls'][] = [
                'id' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($c['id'] ?? '')) ?: bin2hex(random_bytes(6)), 0, 40),
                'type' => $type,
                'label' => self::text($c['label'] ?? '', 80),
                'variable' => preg_match(self::NAME, $var) ? $var : '',
                'action' => $action,
                'value' => self::num($c['value'] ?? 0, -1e9, 1e9),
                'options' => $options,
            ];
        }

        foreach (self::list($doc['rules'] ?? [], 40, 'rules') as $r) {
            $var = (string) ($r['variable'] ?? '');
            $out['rules'][] = [
                'id' => substr(preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($r['id'] ?? '')) ?: bin2hex(random_bytes(6)), 0, 40),
                'when' => self::formula($r['when'] ?? ''),
                'action' => in_array($r['action'] ?? '', self::RULE_ACTIONS, true) ? $r['action'] : 'message',
                'variable' => preg_match(self::NAME, $var) ? $var : '',
                'expr' => self::formula($r['expr'] ?? ''),
                'message' => self::text($r['message'] ?? '', 300),
            ];
        }

        return $out;
    }

    /** A picture made in the browser for the shelves: a small PNG, JPEG or WebP data URL, or nothing */
    public static function thumbnail(mixed $value): ?string
    {
        $v = is_string($value) ? trim($value) : '';
        if ($v === '' || strlen($v) > 150000) {
            return null;
        }
        return preg_match('#^data:image/(png|jpeg|webp);base64,[A-Za-z0-9+/=]+$#', $v) ? $v : null;
    }

    /** the library / template group for a school subject (its code or name): PHY -> physics */
    public static function subjectKey(?string $code, ?string $name = null): string
    {
        $t = strtoupper(trim((string) $code) . ' ' . trim((string) $name));
        foreach ([
            'physics' => '/\bPHY/', 'mathematics' => '/MTC|MATH/', 'geography' => '/GEOG/', 'economics' => '/ECON|\bENT\b/',
            'chemistry' => '/CHEM/', 'biology' => '/\bBIO/', 'agriculture' => '/AGRIC/', 'ict' => '/\bICT\b|COMPUTER/',
        ] as $key => $re) {
            if (preg_match($re, $t)) {
                return $key;
            }
        }
        return 'other';
    }

    public static function subject(mixed $value): string
    {
        $v = strtolower(trim((string) $value));
        return in_array($v, self::SUBJECTS, true) ? $v : 'other';
    }

    // ---- pieces ----

    /** @return array<int, array<string, mixed>> */
    private static function list(mixed $value, int $max, string $what): array
    {
        if (!is_array($value)) {
            return [];
        }
        if (count($value) > $max) {
            throw new InvalidArgumentException("Too many {$what} (at most {$max}).");
        }
        return array_values(array_filter($value, 'is_array'));
    }

    private static function name(mixed $value, string $what): string
    {
        $v = trim((string) $value);
        if (!preg_match(self::NAME, $v)) {
            throw new InvalidArgumentException("\"{$v}\" can't be used as the name of a {$what}: use letters, digits and _ (starting with a letter), no spaces.");
        }
        if (in_array($v, self::RESERVED, true)) {
            throw new InvalidArgumentException("\"{$v}\" is kept for formulas; choose another name for the {$what}.");
        }
        return $v;
    }

    private static function num(mixed $value, float $min, float $max): float|int
    {
        $n = is_numeric($value) ? (float) $value : 0.0;
        if (!is_finite($n)) {
            $n = 0.0;
        }
        $n = max($min, min($max, $n));
        return floor($n) === $n && abs($n) < 1e15 ? (int) $n : $n;
    }

    private static function text(mixed $value, int $max): string
    {
        $v = is_scalar($value) ? (string) $value : '';
        $v = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $v) ?? '';
        return mb_substr($v, 0, $max);
    }

    private static function formula(mixed $value): string
    {
        $v = is_scalar($value) ? trim((string) $value) : '';
        if ($v === '') {
            return '';
        }
        if (mb_strlen($v) > 400) {
            throw new InvalidArgumentException('A formula is too long (at most 400 characters).');
        }
        if (!preg_match(self::FORMULA, $v)) {
            throw new InvalidArgumentException("The formula \"{$v}\" has characters a formula can't use.");
        }
        return $v;
    }

    private static function color(mixed $value, string $fallback): string
    {
        $v = trim((string) $value);
        return preg_match('/^#[0-9a-fA-F]{3,8}$/', $v) || preg_match('/^rgba?\([\d\s.,%]+\)$/', $v) ? $v : $fallback;
    }

    /** @return array<string, mixed> */
    private static function props(mixed $props): array
    {
        if (!is_array($props)) {
            return [];
        }
        if (count($props) > 80) {
            throw new InvalidArgumentException('An object has too many settings.');
        }
        $out = [];
        foreach ($props as $k => $v) {
            if (!is_string($k) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,30}$/', $k)) {
                continue;
            }
            if (is_bool($v)) {
                $out[$k] = $v;
            } elseif (is_int($v) || is_float($v)) {
                $out[$k] = is_finite((float) $v) ? $v : 0;
            } elseif (is_string($v)) {
                if ($k === 'src') {
                    // a picture: only one uploaded to this site
                    $out[$k] = preg_match('#^/[A-Za-z0-9_\-./%]+\.(png|jpe?g|gif|webp|svg)$#i', $v) && !str_contains($v, '..') ? $v : '';
                } else {
                    $out[$k] = self::text($v, 500);
                }
            }
        }
        return $out;
    }

    /** @return array<string, string> */
    private static function binds(mixed $binds): array
    {
        if (!is_array($binds)) {
            return [];
        }
        $out = [];
        foreach ($binds as $k => $v) {
            if (!is_string($k) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,30}$/', $k)) {
                continue;
            }
            $f = self::formula($v);
            if ($f !== '') {
                $out[$k] = $f;
            }
        }
        return $out;
    }
}
