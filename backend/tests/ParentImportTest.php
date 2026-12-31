<?php

declare(strict_types=1);

use eSpace\App\Services\ParentImport;
use eSpace\App\Support\ParentContact;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Parents' numbers from the school's list: written for WhatsApp, and never matched to the wrong child */
final class ParentImportTest extends TestCase
{
    public static function numbers(): array
    {
        return [
            ['0772 123456', '256772123456'],
            ['772123456', '256772123456'],
            ['772123456.0', '256772123456'],
            ['+256 772-123-456', '256772123456'],
            ['+256 0772 123456', '256772123456'],
            ['00256772123456', '256772123456'],
            ['0772123456 / 0701999888', '256772123456'],
            ['077212 or 0701999888', '256701999888'],
            ['+254 722 000111', '254722000111'],
            ['254722000111', '254722000111'],
            ['+44 7911 123456', '447911123456'],
            ['077212345', null],
            ['2567721234', null],
            ['2.56772E+11', null],
            ['none', null],
            ['', null],
            [null, null],
        ];
    }

    #[DataProvider('numbers')]
    public function testNumbers(?string $raw, ?string $want): void
    {
        $this->assertSame($want, ParentContact::whatsapp($raw));
    }

    private const STUDENTS = [
        '26/00001' => ['id' => 1, 'name' => 'AMOS OKELLO', 'class_label' => 'S.1-A'],
        '26/00002' => ['id' => 2, 'name' => 'Grace Nabirye', 'class_label' => 'S.1-B'],
    ];

    private function one(array $row, array $links = []): array
    {
        return ParentImport::plan([$row], self::STUDENTS, $links)[0];
    }

    private function link(array $over = []): array
    {
        return $over + ['id' => 9, 'student_id' => 1, 'guardian_name' => 'Mary', 'relationship' => 'Mother', 'guardian_phone' => '0772123456', 'guardian_email' => null, 'revoked_at' => null];
    }

    public function testNewParent(): void
    {
        $r = $this->one(['admission_number' => ' 26/ 00001', 'student_name' => 'Okello Amos', 'phone' => '0772123456', 'email' => 'M@X.com']);
        $this->assertSame(['new', 1, '+256772123456', 'm@x.com'], [$r['status'], $r['student_id'], $r['phone'], $r['email']]);
    }

    public function testNeverTheWrongChild(): void
    {
        $r = $this->one(['admission_number' => '26/00001', 'student_name' => 'Grace Nabirye', 'phone' => '0772123456']);
        $this->assertSame('error', $r['status']);
        $this->assertStringContainsString('AMOS OKELLO', $r['note']);
        $this->assertSame('error', $this->one(['admission_number' => '26/00009', 'phone' => '0772123456'])['status']);
        $this->assertSame('error', $this->one(['student_name' => 'Amos Okello', 'phone' => '0772123456'])['status']);
        $this->assertSame('error', $this->one(['admission_number' => '26/00001'])['status']);
        $this->assertSame('error', $this->one(['admission_number' => ['x'], 'phone' => ['y']])['status']);
    }

    public function testKnownParent(): void
    {
        $links = [1 => [$this->link()]];
        $this->assertSame('same', $this->one(['admission_number' => '26/00001', 'phone' => '+256772123456'], $links)['status']);
        $r = $this->one(['admission_number' => '26/00001', 'phone' => '772123456', 'email' => 'mary@x.com'], $links);
        $this->assertSame(['update', 9], [$r['status'], $r['link_id']]);
        // same name, new number
        $this->assertSame('update', $this->one(['admission_number' => '26/00001', 'guardian_name' => 'MARY', 'phone' => '0701999888'], $links)['status']);
        // somebody else for the same child
        $this->assertSame('new', $this->one(['admission_number' => '26/00001', 'guardian_name' => 'John', 'phone' => '0701999888'], $links)['status']);
    }

    public function testATurnedOffParentStaysOff(): void
    {
        $links = [1 => [$this->link(['revoked_at' => '2026-01-01 00:00:00'])]];
        $this->assertSame('error', $this->one(['admission_number' => '26/00001', 'phone' => '0772123456'], $links)['status']);
    }

    public function testRepeatedRowsAndSiblings(): void
    {
        $plan = ParentImport::plan([
            ['admission_number' => '26/00001', 'phone' => '0772123456'],
            ['admission_number' => '26/00001', 'phone' => '256772123456'],
            ['admission_number' => '26/00002', 'phone' => '0772123456'],
        ], self::STUDENTS, []);
        $this->assertSame(['new', 'error', 'new'], array_column($plan, 'status'));
    }

    public function testABadNumberIsLeftOutWhenThereIsAnEmail(): void
    {
        $r = $this->one(['admission_number' => '26/00001', 'phone' => '0772', 'email' => 'a@b.com']);
        $this->assertSame(['new', null], [$r['status'], $r['phone']]);
        $this->assertStringContainsString('0772', $r['note']);
    }

    public function testLinksNameTheirSchool(): void
    {
        $home = \eSpace\App\Support\Tenant::homeCode();
        $this->assertSame('https://tusome.ug/parent/abc', ParentContact::url('https://tusome.ug/', 'abc', null));
        $this->assertSame('https://tusome.ug/parent/abc', ParentContact::url('https://tusome.ug', 'abc', $home));
        $this->assertSame('https://tusome.ug/parent/abc?school=kings', ParentContact::url('https://tusome.ug', 'abc', 'kings'));
    }
}
