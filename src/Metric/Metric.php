<?php

namespace Kabinet\Metric;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Kabinet\Backend;
use Kabinet\Options;
use Kabinet\Protocol;
use Kabinet\Table\ListQuery;
use Kabinet\Validation\ValidationError;
use LogicException;

/**
 * A number (or a few) over a resource's records, for a `metric` block of a page (`Block::metric`).
 * A resource lists its metrics (`Resource::metrics`); the panel serves each at `…/metrics/{name}`
 * and hands it the records the user may see (a query, `Ports\Queries`), so a metric can't count
 * outside the user's scope.
 *
 * Ranges are periods of N days in UTC: from the start of the day N−1 days ago until now.
 */
abstract class Metric
{
    private string $label;

    private ?int $refresh = null;

    private ?string $prefix = null;

    private ?string $suffix = null;

    /** @var array<int, string> days => label; the first is the default */
    protected array $ranges = [];

    /** The timestamp a range is taken on. */
    protected string $column = 'created_at';

    /** @var (Closure(object): bool)|null */
    private ?Closure $authorize = null;

    /** @var (Closure(ListQuery, object, ?int): array)|null */
    private ?Closure $using = null;

    protected function __construct(public readonly string $name)
    {
        $this->label = ucfirst($name);
    }

    /** What the metric says for `days` (null: it has no ranges), over `records`, the user's scope. */
    abstract protected function calculate(object $records, ?int $days): array;

    public function label(string $label): static
    {
        $this->label = $label;

        return $this;
    }

    /** Shown before each number of the card, with no space added, such as `->prefix('€')`. */
    public function prefix(string $prefix): static
    {
        $this->prefix = $prefix;

        return $this;
    }

    /** Shown after each number of the card, with no space added, such as `->suffix(' pcs')`. */
    public function suffix(string $suffix): static
    {
        $this->suffix = $suffix;

        return $this;
    }

    /** The client asks again every `seconds` while the page is open. */
    public function refresh(int $seconds): static
    {
        $this->refresh = $seconds;

        return $this;
    }

    /** @param  array<int, string>  $ranges  days => label, such as `[7 => '7 days', 30 => '30 days']` */
    public function ranges(array $ranges, string $column = 'created_at'): static
    {
        $this->ranges = $ranges;
        $this->column = $column;

        return $this;
    }

    /** Who may see the metric, on top of viewing its resource. Everyone by default. */
    public function authorize(Closure $authorize): static
    {
        $this->authorize = $authorize;

        return $this;
    }

    /**
     * The metric's answer for a resource whose source isn't a model (`Resource::source`), which has no
     * query to count: `using(ListQuery $query, object $user, ?int $days)` gets the list's checked
     * filters and search, the user and the range's days (null without ranges), and returns what the
     * metric's kind answers, such as `['value' => 42]` for a `ValueMetric`.
     *
     * @param  Closure(ListQuery, object, ?int): array  $using
     */
    public function using(Closure $using): static
    {
        $this->using = $using;

        return $this;
    }

    public function hasUsing(): bool
    {
        return $this->using !== null;
    }

    /** `data` for a custom source (`using`). */
    public function dataFor(ListQuery $query, object $user, mixed $range): array
    {
        $using = $this->using ?? throw new LogicException("Metric `{$this->name}`: a custom source's metric needs `using`.");

        return $using($query, $user, $this->days($range));
    }

    public function allows(object $user): bool
    {
        return $this->authorize === null || ($this->authorize)($user) === true;
    }

    /** A definition mistake fails the boot (`Kabinet::validate`). */
    public function validate(string $where): void {}

    /** The `metric` block as the protocol carries it. */
    public function schema(): array
    {
        return array_filter([
            'type' => 'metric',
            'name' => $this->name,
            'component' => Protocol::name($this),
            'label' => $this->label,
            'prefix' => $this->prefix,
            'suffix' => $this->suffix,
            'ranges' => $this->ranges === [] ? null : Options::schema($this->ranges),
            'refresh' => $this->refresh,
        ], fn ($value) => $value !== null);
    }

    /** The response for the `range` query parameter: absent is the first range, an unknown one a 422. */
    public function data(object $records, mixed $range): array
    {
        return $this->calculate($records, $this->days($range));
    }

    /** The days of the `range` asked for: null without ranges, the first when absent. */
    private function days(mixed $range): ?int
    {
        if ($this->ranges === []) {
            return null;
        }
        $range ??= (string) array_key_first($this->ranges);
        if (! in_array($range, Options::values($this->ranges), true)) {
            throw ValidationError::withMessages(['range' => 'Not one of the options.']);
        }

        return (int) $range;
    }

    /** The first moment of a range of `days`: the start of the day `days − 1` days ago, UTC. */
    protected static function start(int $days): DateTimeImmutable
    {
        return self::now()->setTime(0, 0)->modify('-'.($days - 1).' days');
    }

    protected static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }

    /** `records` of the range of `days`, until now; a copy, so one scope serves several periods. */
    protected function within(object $records, int $days): object
    {
        return $this->between($records, self::start($days), self::now(), untilIncluded: true);
    }

    /** A copy of `records` from `from` until `until`, which only `untilIncluded` includes. */
    protected function between(object $records, DateTimeImmutable $from, DateTimeImmutable $until, bool $untilIncluded = false): object
    {
        $queries = Backend::queries();
        $records = $queries->copy($records);
        $queries->where($records, $this->column, '>=', $from);
        $queries->where($records, $this->column, $untilIncluded ? '<=' : '<', $until);

        return $records;
    }

    /** An aggregate as JSON wants it: Postgres sends `sum` as a numeric string. */
    protected static function number(mixed $value): int|float
    {
        return is_string($value) ? $value + 0 : $value;
    }
}
