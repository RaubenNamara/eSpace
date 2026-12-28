<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/**
 * Every route in routes/api.php points at a controller method that exists. A route to a missing
 * method only fails when someone calls it, with "Something went wrong on the server".
 */
final class RoutesTest extends TestCase
{
    /** @return array<string, array{string, string}> */
    public static function routes(): array
    {
        $src = (string) file_get_contents(dirname(__DIR__) . '/routes/api.php');
        preg_match_all("/'(eSpace\\\\App\\\\[^'@]+)@(\\w+)'/", $src, $m, PREG_SET_ORDER);
        $out = [];
        foreach ($m as $x) {
            $out[$x[1] . '@' . $x[2]] = [$x[1], $x[2]];
        }
        return $out;
    }

    public function testThereAreRoutes(): void
    {
        $this->assertGreaterThan(100, count(self::routes()));
    }

    /** @dataProvider routes */
    public function testRouteMethodExists(string $class, string $method): void
    {
        $this->assertTrue(class_exists($class), "$class does not exist");
        $this->assertTrue(method_exists($class, $method), "$class has no $method()");
    }
}
