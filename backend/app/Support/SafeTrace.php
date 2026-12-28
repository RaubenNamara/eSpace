<?php

declare(strict_types=1);

namespace eSpace\App\Support;

/**
 * A stack trace for the error log without the functions' arguments. getTraceAsString() writes
 * every argument out - database passwords (Database::open('localhost', 3306, 'db', 'user',
 * 'password')), what people typed, tokens - into a log file that many people may read.
 * public/index.php also turns on zend.exception_ignore_args, so traces carry no arguments at all.
 */
final class SafeTrace
{
    public static function of(\Throwable $e): string
    {
        $lines = [];
        foreach ($e->getTrace() as $i => $f) {
            $where = isset($f['file']) ? $f['file'] . '(' . ($f['line'] ?? '?') . ')' : '[internal]';
            $call = ($f['class'] ?? '') . ($f['type'] ?? '') . ($f['function'] ?? '') . '()';
            $lines[] = "#{$i} {$where}: {$call}";
        }
        $lines[] = '#' . count($lines) . ' {main}';
        return implode("\n", $lines);
    }
}
