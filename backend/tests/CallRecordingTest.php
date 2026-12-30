<?php

declare(strict_types=1);

use eSpace\App\Support\CallRecording;
use PHPUnit\Framework\TestCase;

final class CallRecordingTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/tusome-rec-' . bin2hex(random_bytes(6));
        mkdir($this->root);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/*/*') ?: [] as $f) {
            unlink($f);
        }
        foreach (glob($this->root . '/*') ?: [] as $d) {
            is_dir($d) ? rmdir($d) : unlink($d);
        }
        @unlink($this->root . '/.purged');
        rmdir($this->root);
    }

    public function testPartsComeBackWholeAndAreUnreadableOnDisk(): void
    {
        $r = new CallRecording('school_a', 'secret', $this->root);
        $this->assertNull($r->read(5));
        $this->assertTrue($r->append(5, 0, 'the first words '));
        $this->assertTrue($r->append(5, 1, 'and the rest'));
        $this->assertSame('the first words and the rest', $r->read(5));
        $this->assertStringNotContainsString('words', (string) file_get_contents($this->root . '/school_a/5.rec'));
        // another key, school or call opens nothing
        $this->assertNull((new CallRecording('school_a', 'other', $this->root))->read(5));
        $this->assertNull((new CallRecording('school_b', 'secret', $this->root))->read(5));
        copy($this->root . '/school_a/5.rec', $this->root . '/school_a/6.rec');
        $this->assertNull($r->read(6));
    }

    public function testDeletedAtOnce(): void
    {
        $r = new CallRecording('school_a', 'secret', $this->root);
        $r->append(1, 0, 'one');
        $r->append(2, 0, 'two');
        $this->assertTrue($r->delete(1));
        $this->assertNull($r->read(1));
        $this->assertSame('two', $r->read(2));
        $this->assertTrue($r->delete(1), 'none left counts as deleted');
    }

    public function testDeletedAfterThirtyDays(): void
    {
        $r = new CallRecording('school_a', 'secret', $this->root);
        $r->append(1, 0, 'old');
        $r->append(2, 0, 'new');
        touch($this->root . '/school_a/1.rec', time() - 30 * 86400 - 60);
        touch($this->root . '/school_a/2.rec', time() - 30 * 86400 + 600);
        $this->assertSame(1, CallRecording::purge(false, $this->root));
        $this->assertFalse($r->exists(1));
        $this->assertTrue($r->exists(2));
        // not again within the hour, unless told to
        touch($this->root . '/school_a/2.rec', time() - 40 * 86400);
        $this->assertSame(0, CallRecording::purge(false, $this->root));
        $this->assertSame(1, CallRecording::purge(true, $this->root));
    }
}
