<?php

declare(strict_types=1);

use eSpace\App\Support\ENoteImages;
use PHPUnit\Framework\TestCase;

/** A moving picture taken for a still one is shown as its first frame only, so it no longer plays. */
final class ENoteImagesTest extends TestCase
{
    private const LOOP = "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00";
    private const DELAY = "\x21\xF9\x04\x00\x0A\x00\x00\x00";

    private static function gif(int $frames, string $delay, string $loop): string
    {
        $frame = $delay . "\x2C\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02\x44\x01\x00";
        return "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xFF\xFF\xFF" . $loop . str_repeat($frame, $frames) . "\x3B";
    }

    /** @return array<string, array{string, bool}> */
    public static function pictures(): array
    {
        $webp = fn (int $flags): string => 'RIFF' . "\x20\x00\x00\x00" . 'WEBPVP8X' . "\x0A\x00\x00\x00" . chr($flags) . str_repeat("\x00", 9);
        $png = "\x89PNG\r\n\x1A\n\x00\x00\x00\x0DIHDR" . str_repeat("\x00", 17);
        return [
            'still gif' => [self::gif(1, self::DELAY, self::LOOP), false],
            'two frames, looping' => [self::gif(2, self::DELAY, self::LOOP), true],
            'two frames, no loop' => [self::gif(2, self::DELAY, ''), true],
            'two frames, no delay' => [self::gif(2, '', ''), true],
            'many frames' => [self::gif(9, self::DELAY, self::LOOP), true],
            'cut short' => [substr(self::gif(1, self::DELAY, self::LOOP), 0, 40), false],
            'still webp' => [$webp(0x10), false],
            'animated webp' => [$webp(0x12), true],
            'still png' => [$png . 'IDATacTL', false],
            'animated png' => [$png . 'acTL' . 'IDAT', true],
            'not a picture' => ['hello', false],
        ];
    }

    /** @dataProvider pictures */
    #[\PHPUnit\Framework\Attributes\DataProvider('pictures')]
    public function testKnowsWhichPicturesMove(string $bytes, bool $moves): void
    {
        $file = tempnam(sys_get_temp_dir(), 'pic');
        file_put_contents($file, $bytes);
        try {
            self::assertSame($moves, ENoteImages::isAnimated($file));
        } finally {
            unlink($file);
        }
    }
}
