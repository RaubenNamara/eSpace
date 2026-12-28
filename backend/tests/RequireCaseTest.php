<?php

declare(strict_types=1);

namespace eSpace\Tests;

use PHPUnit\Framework\TestCase;

/**
 * Every require of one of our own files names it with the right capitals. Windows finds
 * config/config.php when the file is Config.php; the Linux server does not - on 28 Dec 2026 live
 * loaded a stale lowercase config.php instead and every sign-in failed.
 */
final class RequireCaseTest extends TestCase
{
    public function testRequiredFilesMatchTheirRealNames(): void
    {
        $root = dirname(__DIR__);
        $wrong = [];
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            $path = $file->getPathname();
            if ($file->getExtension() !== 'php' || preg_match('#[\\\\/](vendor|storage|node_modules)[\\\\/]#', $path)) {
                continue;
            }
            $code = (string) file_get_contents($path);
            if (!preg_match_all("#(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*'([^']+\.php)'#", $code, $m)) {
                continue;
            }
            foreach ($m[1] as $rel) {
                $target = dirname($path) . '/' . ltrim($rel, '/');
                $dir = realpath(dirname($target));
                if ($dir === false) {
                    continue; // a path built for the server's layout
                }
                if (!in_array(basename($target), scandir($dir) ?: [], true)) {
                    $wrong[] = substr($path, strlen($root) + 1) . ': ' . $rel;
                }
            }
        }
        $this->assertSame([], $wrong, 'These requires use the wrong capitals and break on Linux');
    }
}
