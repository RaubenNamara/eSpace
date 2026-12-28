<?php

declare(strict_types=1);

namespace eSpace\Tests;

use eSpace\App\Support\RequestOrigin;
use PHPUnit\Framework\TestCase;

/** The cross-site request guard (Support\RequestOrigin, run by public/index.php) */
final class RequestOriginTest extends TestCase
{
    private function ok(string $method, ?string $origin, ?string $referer = null, bool $local = false): bool
    {
        return RequestOrigin::allowed($method, $origin, $referer, 'tusome.ug', ['https://tusome.ug', 'http://localhost:3000'], $local);
    }

    public function testReadingIsNeverStopped(): void
    {
        $this->assertTrue($this->ok('GET', 'https://evil.example'));
        $this->assertTrue($this->ok('OPTIONS', 'https://evil.example'));
    }

    public function testTusomesOwnPagesMayChangeThings(): void
    {
        $this->assertTrue($this->ok('POST', 'https://tusome.ug'));
        $this->assertTrue($this->ok('DELETE', null, 'https://tusome.ug/teacher/assignments'));
        $this->assertTrue($this->ok('PUT', 'http://localhost:3000'));
    }

    public function testOtherSitesAndSubdomainsAreStopped(): void
    {
        $this->assertFalse($this->ok('POST', 'https://evil.example'));
        $this->assertFalse($this->ok('POST', 'https://ai.tusome.ug'));
        $this->assertFalse($this->ok('PATCH', 'https://tusome.ug.evil.example'));
        $this->assertFalse($this->ok('POST', null, 'https://evil.example/page'));
        $this->assertFalse($this->ok('POST', 'null'));
        $this->assertFalse($this->ok('POST', 'http://localhost:5173'));
    }

    public function testNoOriginIsAScriptNotAPage(): void
    {
        $this->assertTrue($this->ok('POST', null));
        $this->assertTrue($this->ok('POST', ''));
    }

    public function testLocalhostOnlyWhenDeveloping(): void
    {
        $this->assertTrue($this->ok('POST', 'http://localhost:5173', null, true));
        $this->assertTrue($this->ok('POST', 'http://127.0.0.1:5190', null, true));
        $this->assertFalse($this->ok('POST', 'http://localhost.evil.example', null, true));
    }
}
