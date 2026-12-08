<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * POST /api/orders/query returns the records survey-core's own list returns when it filters and sorts the same
 * orders itself: shared/seed/records-parity.json, written by shared/seed/records-parity.mjs.
 */
class RecordsQueryParityTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /**
     * The cases SQLite can't answer as the list does: [what differs, why]. Each still runs. "order": the same
     * records in another order. "records": other records. A case that starts to match fails, so it leaves this list.
     */
    private const DIFFERENCES = [
        'contains non-ASCII, lower case' => ['records', "SQLite's LOWER() changes ASCII letters only: 'Émile' keeps its 'É', so contains 'é' misses it. The list lowers with JavaScript's toLowerCase() and finds it."],
        'anyof and not anyof' => ['order', 'Sorted by customer: SQLite compares code points, so names that start with Á, Å, É or Ø sort after Z. The list sorts with localeCompare(), which puts them among A, E and O.'],
        'sort text with _ and -' => ['order', "SQLite sorts '-' (U+002D) before '_' (U+005F). The list's localeCompare() puts '_' first: 'USB_C hub' before 'USB-C cable'."],
        'sort non-ASCII names' => ['order', 'SQLite compares code points, so names that start with Á, Å, É or Ø sort after Z. The list sorts with localeCompare(), which puts them among A, E and O.'],
    ];

    public static function cases(): array
    {
        $fixture = json_decode((string) file_get_contents(__DIR__.'/../../shared/seed/records-parity.json'), true, flags: JSON_THROW_ON_ERROR);

        return collect($fixture['cases'])->mapWithKeys(fn (array $case) => [$case['name'] => [$case]])->all();
    }

    #[DataProvider('cases')]
    public function test_the_server_filters_and_sorts_as_the_list_does(array $case): void
    {
        $ids = [];
        $total = null;
        for ($skip = 0; $total === null || $skip < $total; $skip += 100) {
            $page = $this->postJson('/api/orders/query', ['skip' => $skip, 'take' => 100, 'filter' => $case['filter'], 'sort' => $case['sort']])
                ->assertOk()->json();
            $total = $page['total'];
            $ids = [...$ids, ...array_column($page['records'], 'id')];
        }

        if (isset(self::DIFFERENCES[$case['name']])) {
            [$kind, $why] = self::DIFFERENCES[$case['name']];
            $this->assertNotSame($case['ids'], $ids, "{$case['name']} matches the list now: remove it from DIFFERENCES");
            if ($kind === 'order') {
                $this->assertEqualsCanonicalizing($case['ids'], $ids, "{$case['name']}: the same records in another order");
            }
            $this->markTestIncomplete($why);
        }
        $this->assertSame(count($case['ids']), $total, "{$case['name']}: total");
        $this->assertSame($case['ids'], $ids, "{$case['name']}: {$case['expression']}");
    }
}
