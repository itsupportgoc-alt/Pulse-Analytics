<?php

declare(strict_types=1);

namespace App\Analytics;

use DateTimeImmutable;

/**
 * Date range presets and boundaries (application timezone).
 */
final class DateRange
{
    public function __construct(
        public string $startDate,
        public string $endDate,
        public string $preset = 'custom',
        public string $label = ''
    ) {
        if ($this->label === '') {
            $this->label = $this->startDate === $this->endDate
                ? date('M j, Y', strtotime($this->startDate))
                : date('M j, Y', strtotime($this->startDate)) . ' – ' . date('M j, Y', strtotime($this->endDate));
        }
    }

    public function start(): string
    {
        return $this->startDate . ' 00:00:00';
    }

    public function endExclusive(): string
    {
        return (new DateTimeImmutable($this->endDate))->modify('+1 day')->format('Y-m-d 00:00:00');
    }

    public function days(): int
    {
        $diff = (new DateTimeImmutable($this->startDate))->diff(new DateTimeImmutable($this->endDate));
        return max(1, (int) $diff->days + 1);
    }

    /** Same length range immediately before this one, for comparisons. */
    public function previous(): self
    {
        $start = new DateTimeImmutable($this->startDate);
        $prevEnd = $start->modify('-1 day');
        $prevStart = $start->modify('-' . $this->days() . ' days');
        return new self($prevStart->format('Y-m-d'), $prevEnd->format('Y-m-d'), 'previous', 'Previous period');
    }

    /** @return list<string> every date in the range */
    public function dates(): array
    {
        $dates = [];
        $cursor = new DateTimeImmutable($this->startDate);
        $end = new DateTimeImmutable($this->endDate);
        while ($cursor <= $end) {
            $dates[] = $cursor->format('Y-m-d');
            $cursor = $cursor->modify('+1 day');
        }
        return $dates;
    }

    public static function fromRequest(array $source = []): self
    {
        $preset = (string) ($source['range'] ?? '7d');
        $from = isset($source['from']) ? (string) $source['from'] : null;
        $to = isset($source['to']) ? (string) $source['to'] : null;
        return self::make($preset, $from, $to);
    }

    public static function make(string $preset, ?string $from = null, ?string $to = null): self
    {
        $today = new DateTimeImmutable('today');
        $range = null;

        switch ($preset) {
            case 'today':
                $range = [$today, $today];
                break;
            case 'yesterday':
                $y = $today->modify('-1 day');
                $range = [$y, $y];
                break;
            case '7d':
                $range = [$today->modify('-6 days'), $today];
                break;
            case '30d':
                $range = [$today->modify('-29 days'), $today];
                break;
            case '90d':
                $range = [$today->modify('-89 days'), $today];
                break;
            case 'this_month':
                $range = [$today->modify('first day of this month'), $today];
                break;
            case 'last_month':
                $first = $today->modify('first day of previous month');
                $range = [$first, $first->modify('last day of this month')];
                break;
            case 'custom':
                if (is_valid_date($from) && is_valid_date($to)) {
                    $start = new DateTimeImmutable($from);
                    $end = new DateTimeImmutable($to);
                    if ($start > $end) {
                        [$start, $end] = [$end, $start];
                    }
                    if ((int) $start->diff($end)->days > 730) {
                        $start = $end->modify('-730 days');
                    }
                    $range = [$start, $end];
                    break;
                }
                // fall through to default when custom dates are invalid
            default:
                $preset = '7d';
                $range = [$today->modify('-6 days'), $today];
        }

        return new self($range[0]->format('Y-m-d'), $range[1]->format('Y-m-d'), $preset);
    }

    /** @return array{range:string,from:string,to:string} */
    public function queryParams(): array
    {
        return [
            'range' => $this->preset === 'previous' ? 'custom' : $this->preset,
            'from'  => $this->startDate,
            'to'    => $this->endDate,
        ];
    }
}
