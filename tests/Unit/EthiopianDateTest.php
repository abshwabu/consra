<?php

use App\Support\Date\EthiopianDate;
use Carbon\CarbonImmutable;

it('converts gregorian dates to ethiopian calendar accurately', function () {
    // September 11, 2024 Gregorian = Meskerem 1, 2017 EC
    $gregorian = CarbonImmutable::create(2024, 9, 11);
    $ethiopian = EthiopianDate::fromGregorian($gregorian);

    expect($ethiopian->year)->toBe(2017)
        ->and($ethiopian->month)->toBe(1)
        ->and($ethiopian->day)->toBe(1)
        ->and($ethiopian->format('human'))->toBe('Meskerem 1, 2017')
        ->and($ethiopian->toGregorian()->toDateString())->toBe('2024-09-11');
});

it('handles ethiopian leap year pagume 6', function () {
    // Ethiopian 2015 is a leap year (2015 % 4 === 3), Pagume 6 = Sept 11, 2023
    $et = new EthiopianDate(2015, 13, 6);

    expect($et->isLeapYear())->toBeTrue()
        ->and($et->toGregorian()->toDateString())->toBe('2023-09-11');
});

it('provides dual gregorian and ethiopian display', function () {
    $date = CarbonImmutable::create(2026, 7, 8);
    $dual = EthiopianDate::dualDisplay($date);

    expect($dual)->toHaveKeys(['gregorian', 'ethiopian', 'ethiopian_human', 'ethiopian_amharic'])
        ->and($dual['gregorian'])->toBe('2026-07-08')
        ->and($dual['ethiopian'])->toStartWith('2018-11-');
});
