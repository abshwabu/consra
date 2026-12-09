<?php

namespace App\Support\Date;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Ethiopian (Ge'ez) <-> Gregorian calendar converter using Julian Day Number (JDN) arithmetic.
 *
 * Ethiopian epoch: JDN 1724220.5 (August 29, 8 CE Julian).
 * Each year has 12 months of 30 days + Pagume (5 days, or 6 days when year % 4 == 3).
 */
readonly class EthiopianDate
{
    private const ETHIOPIAN_EPOCH_JDN = 1723856;

    private const MONTHS_EN = [
        1 => 'Meskerem',
        2 => 'Tikimt',
        3 => 'Hidar',
        4 => 'Tahsas',
        5 => 'Tir',
        6 => 'Yekatit',
        7 => 'Megabit',
        8 => 'Miazia',
        9 => 'Ginbot',
        10 => 'Sene',
        11 => 'Hamle',
        12 => 'Nehase',
        13 => 'Pagume',
    ];

    private const MONTHS_AM = [
        1 => 'መስከረም',
        2 => 'ጥቅምት',
        3 => 'ኅዳር',
        4 => 'ታኅሣሥ',
        5 => 'ጥር',
        6 => 'የካቲት',
        7 => 'መጋቢት',
        8 => 'ሚያዝያ',
        9 => 'ግንቦት',
        10 => 'ሰኔ',
        11 => 'ሐምሌ',
        12 => 'ነሐሴ',
        13 => 'ጳጉሜን',
    ];

    public function __construct(
        public int $year,
        public int $month,
        public int $day,
    ) {
        if ($month < 1 || $month > 13) {
            throw new InvalidArgumentException("Invalid Ethiopian month: {$month}");
        }

        $maxDays = $month === 13 ? ($this->isLeapYear() ? 6 : 5) : 30;
        if ($day < 1 || $day > $maxDays) {
            throw new InvalidArgumentException("Invalid Ethiopian day {$day} for {$year}-{$month}");
        }
    }

    public function isLeapYear(): bool
    {
        return ($this->year % 4) === 3;
    }

    public static function fromGregorian(DateTimeInterface $date): self
    {
        $jdn = self::gregorianToJdn((int) $date->format('Y'), (int) $date->format('n'), (int) $date->format('j'));

        return self::fromJdn($jdn);
    }

    public function toGregorian(): CarbonImmutable
    {
        $jdn = $this->toJdn();
        [$year, $month, $day] = self::jdnToGregorian($jdn);

        return CarbonImmutable::createFromDate($year, $month, $day)->startOfDay();
    }

    public function monthName(bool $amharic = false): string
    {
        return $amharic ? self::MONTHS_AM[$this->month] : self::MONTHS_EN[$this->month];
    }

    public function format(string $format = 'Y-m-d', bool $amharic = false): string
    {
        return match ($format) {
            'Y-m-d' => sprintf('%04d-%02d-%02d', $this->year, $this->month, $this->day),
            'd/m/Y' => sprintf('%02d/%02d/%04d', $this->day, $this->month, $this->year),
            'human' => sprintf('%s %d, %d', $this->monthName($amharic), $this->day, $this->year),
            default => str_replace(
                ['Y', 'm', 'd', 'M'],
                [
                    sprintf('%04d', $this->year),
                    sprintf('%02d', $this->month),
                    sprintf('%02d', $this->day),
                    $this->monthName($amharic),
                ],
                $format
            ),
        };
    }

    /**
     * Return both Gregorian and Ethiopian representations for UI/API responses.
     *
     * @return array{gregorian: string, ethiopian: string, ethiopian_human: string, ethiopian_amharic: string}
     */
    public static function dualDisplay(DateTimeInterface $date): array
    {
        $et = self::fromGregorian($date);

        return [
            'gregorian' => $date->format('Y-m-d'),
            'ethiopian' => $et->format('Y-m-d'),
            'ethiopian_human' => $et->format('human'),
            'ethiopian_amharic' => $et->format('human', amharic: true),
        ];
    }

    public function toJdn(): int
    {
        return (self::ETHIOPIAN_EPOCH_JDN + 365)
            + 365 * ($this->year - 1)
            + intdiv($this->year, 4)
            + 30 * $this->month
            + $this->day
            - 31;
    }

    public static function fromJdn(int $jdn): self
    {
        $r = ($jdn - self::ETHIOPIAN_EPOCH_JDN) % 1461;
        if ($r < 0) {
            $r += 1461;
        }
        $n = ($r % 365) + 365 * intdiv($r, 1460);

        $year = 4 * intdiv($jdn - self::ETHIOPIAN_EPOCH_JDN, 1461)
            + intdiv($r, 365)
            - intdiv($r, 1460);
        $month = intdiv($n, 30) + 1;
        $day = ($n % 30) + 1;

        return new self($year, $month, $day);
    }

    private static function gregorianToJdn(int $year, int $month, int $day): int
    {
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;

        return $day
            + intdiv(153 * $m + 2, 5)
            + 365 * $y
            + intdiv($y, 4)
            - intdiv($y, 100)
            + intdiv($y, 400)
            - 32045;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private static function jdnToGregorian(int $jdn): array
    {
        $a = $jdn + 32044;
        $b = intdiv(4 * $a + 3, 146097);
        $c = $a - intdiv(146097 * $b, 4);
        $d = intdiv(4 * $c + 3, 1461);
        $e = $c - intdiv(1461 * $d, 4);
        $m = intdiv(5 * $e + 2, 153);

        $day = $e - intdiv(153 * $m + 2, 5) + 1;
        $month = $m + 3 - 12 * intdiv($m, 10);
        $year = 100 * $b + $d - 4800 + intdiv($m, 10);

        return [$year, $month, $day];
    }
}
