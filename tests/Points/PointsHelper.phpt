<?php

use App\Exceptions\InvalidApiArgumentException;
use App\Helpers\Points;
use Tester\Assert;

$container = require_once __DIR__ . "/../bootstrap.php";

/**
 * @testCase
 */
class TestPointsHelper extends Tester\TestCase
{
    public function testNormalizeKeepsWholeNumbersInts()
    {
        Assert::same(12, Points::normalize("12.00"));
        Assert::same(0, Points::normalize("0.00"));
        Assert::same(-3, Points::normalize(-3.0));
        Assert::same(18.75, Points::normalize("18.75"));
        Assert::null(Points::normalize(null));
    }

    public function testSumDoesNotDrift()
    {
        Assert::same(0.3, Points::sum([0.1, 0.2]));
        Assert::same(19, Points::sum([18.75, 0.25]));
        Assert::same(5, Points::sum([null, 5]));
    }

    public function testToColumn()
    {
        Assert::same("18.75", Points::toColumn(18.75));
        Assert::same("12.00", Points::toColumn(12));
        Assert::null(Points::toColumn(null));
    }

    public function testFormat()
    {
        Assert::same("18,75", Points::format(18.75, "cs"));
        Assert::same("18.75", Points::format(18.75, "en"));
        Assert::same("12", Points::format("12.00", "cs"));
    }

    public function testParse()
    {
        Assert::same(4, Points::parse("p", 4));
        Assert::same(4, Points::parse("p", "4"));
        Assert::same(0.25, Points::parse("p", "0.25"));
        Assert::same(18.75, Points::parse("p", "18,75"));
        Assert::same(-0.5, Points::parse("p", -0.5));
        Assert::exception(fn() => Points::parse("p", "0.125"), InvalidApiArgumentException::class);
        Assert::exception(fn() => Points::parse("p", "abc"), InvalidApiArgumentException::class);
        Assert::exception(fn() => Points::parse("p", 1e9), InvalidApiArgumentException::class);
    }
}

(new TestPointsHelper())->run();
