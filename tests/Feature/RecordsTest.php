<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Work with Records: GET /api/orders, POST /api/orders/query and /count, and the writes of records-edit. */
class RecordsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const READ = ['skip' => 0, 'take' => 10, 'filter' => null, 'sort' => []];

    private static function seeded(): array
    {
        return json_decode((string) file_get_contents(base_path('shared/seed/orders.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    /** A JSON request whose empty body is {}, as the list sends it for a new row: postJson() would send []. */
    private function write(string $method, string $url, array $body, array $headers = []): TestResponse
    {
        $server = $this->transformHeadersToServerVars([...$headers, 'Content-Type' => 'application/json', 'Accept' => 'application/json']);

        return $this->call($method, $url, [], [], [], $server, $body === [] ? '{}' : json_encode($body));
    }

    // records-load

    public function test_get_returns_every_order_in_key_order_as_seeded(): void
    {
        $orders = $this->getJson('/api/orders')->assertOk()->json();

        $this->assertCount(240, $orders);
        $this->assertSame(self::seeded(), $orders);   // the same values and types: priority is true or false, amount a number
    }

    // records-query

    public function test_query_returns_one_page_and_the_total(): void
    {
        $response = $this->postJson('/api/orders/query', ['skip' => 10, 'take' => 10, 'filter' => null, 'sort' => []])->assertOk();

        $this->assertSame(240, $response->json('total'));
        $this->assertSame(range(11, 20), array_column($response->json('records'), 'id'));
        $this->assertSame(self::seeded()[10], $response->json('records.0'));
    }

    public function test_query_filters_with_a_tree_and_sorts_with_the_key_last(): void
    {
        $filter = ['and' => [
            ['field' => 'country', 'op' => 'equal', 'value' => 'germany'],
            ['field' => 'priority', 'op' => 'equal', 'value' => true],
        ]];
        $response = $this->postJson('/api/orders/query', [...self::READ, 'take' => 100, 'filter' => $filter, 'sort' => [['field' => 'amount', 'direction' => 'desc']]])->assertOk();

        $expected = collect(self::seeded())->where('country', 'Germany')->where('priority', true)
            ->sortBy([['amount', 'desc'], ['id', 'asc']])->pluck('id')->values()->all();
        $this->assertNotEmpty($expected);
        $this->assertSame($expected, array_column($response->json('records'), 'id'));
        $this->assertSame(count($expected), $response->json('total'));
    }

    public function test_a_quote_in_a_value_is_a_value(): void
    {
        $filter = ['field' => 'customer', 'op' => 'contains', 'value' => "O'Brien"];
        $response = $this->postJson('/api/orders/query', [...self::READ, 'take' => 100, 'filter' => $filter])->assertOk();

        $expected = collect(self::seeded())->where('customer', "Liam O'Brien")->count();
        $this->assertGreaterThan(0, $expected);
        $this->assertSame($expected, $response->json('total'));
        $this->assertSame(['Liam O\'Brien'], array_values(array_unique(array_column($response->json('records'), 'customer'))));
    }

    public function test_count_returns_the_total_a_filter_matches(): void
    {
        $filter = ['field' => 'status', 'op' => 'empty'];
        $expected = collect(self::seeded())->whereNull('status')->count();

        $this->postJson('/api/orders/count', ['filter' => $filter])->assertOk()->assertExactJson(['total' => $expected]);
        $this->postJson('/api/orders/count', ['filter' => null])->assertOk()->assertExactJson(['total' => 240]);
    }

    public static function badReads(): array
    {
        $shape = 'Expected { skip, take, filter, sort }';
        $range = 'skip must be 0 or more and take 1 to 100';
        $filter = 'The filter is not valid';

        return [
            'not an object' => [[1, 2], $shape],
            'a missing key' => [['skip' => 0, 'take' => 10, 'filter' => null], $shape],
            'an extra key' => [[...self::READ, 'search' => 'x'], $shape],
            'sort is not a list' => [[...self::READ, 'sort' => 'amount'], $shape],
            'a sort item without a field' => [[...self::READ, 'sort' => [['direction' => 'asc']]], $shape],
            'a sort direction' => [[...self::READ, 'sort' => [['field' => 'amount', 'direction' => 'up']]], $shape],
            'skip below 0' => [[...self::READ, 'skip' => -1], $range],
            'take 0' => [[...self::READ, 'take' => 0], $range],
            'take over 100' => [[...self::READ, 'take' => 101], $range],
            'take as text' => [[...self::READ, 'take' => '10'], $range],
            'an unknown operator' => [[...self::READ, 'filter' => ['field' => 'amount', 'op' => 'like', 'value' => 1]], $filter],
            'expression text' => [[...self::READ, 'filter' => '{amount} > 1'], $filter],
            'a value of the wrong type' => [[...self::READ, 'filter' => ['field' => 'amount', 'op' => 'greater', 'value' => 'a lot']], $filter],
            'an unknown filter field' => [[...self::READ, 'filter' => ['field' => 'secret', 'op' => 'equal', 'value' => 1]], 'Unknown field: secret'],
            'an unknown sort field' => [[...self::READ, 'sort' => [['field' => 'secret']]], 'Unknown field: secret'],
        ];
    }

    #[DataProvider('badReads')]
    public function test_query_refuses_a_body_it_does_not_expect(array $body, string $error): void
    {
        $this->postJson('/api/orders/query', $body)->assertStatus(400)->assertExactJson(['error' => $error]);
    }

    public function test_count_refuses_a_body_it_does_not_expect(): void
    {
        $this->postJson('/api/orders/count', [...self::READ])->assertStatus(400)->assertExactJson(['error' => 'Expected { filter }']);
        $this->postJson('/api/orders/count', ['filter' => ['field' => 'secret', 'op' => 'empty']])->assertStatus(400)->assertExactJson(['error' => 'Unknown field: secret']);
        $this->postJson('/api/orders/count', ['filter' => ['nope' => []]])->assertStatus(400)->assertExactJson(['error' => 'The filter is not valid']);
    }

    // records-edit

    public function test_insert_then_update_round_trip(): void
    {
        $stored = $this->postJson('/api/orders', ['id' => 7, 'customer' => 'Zoë Laurent', 'amount' => 12.5])->assertStatus(201)->json();

        $this->assertSame(241, $stored['id']);   // the id in the body is ignored: the database assigns it
        $this->assertSame(['id' => 241, 'customer' => 'Zoë Laurent', 'country' => null, 'product' => null, 'quantity' => null,
            'amount' => 12.5, 'ordered_on' => now()->toDateString(), 'status' => 'new', 'priority' => false], $stored);

        $this->patchJson('/api/orders/241', ['quantity' => 3, 'priority' => true])->assertNoContent();

        $read = collect($this->getJson('/api/orders')->json())->firstWhere('id', 241);
        $this->assertSame([...$stored, 'quantity' => 3, 'priority' => true], $read);
        $this->assertSame(self::seeded()[6], collect($this->getJson('/api/orders')->json())->firstWhere('id', 7));   // order 7 didn't change
    }

    public function test_update_changes_only_the_fields_it_receives(): void
    {
        $this->patchJson('/api/orders/1', ['status' => null])->assertNoContent();

        $this->assertSame([...self::seeded()[0], 'status' => null], collect($this->getJson('/api/orders')->json())->firstWhere('id', 1));
    }

    public function test_delete_removes_one_order(): void
    {
        $this->deleteJson('/api/orders/5')->assertNoContent();

        $this->assertSame(239, DB::table('orders')->count());
        $this->assertFalse(DB::table('orders')->where('id', 5)->exists());
    }

    public function test_an_unknown_order_is_404(): void
    {
        $this->patchJson('/api/orders/999', ['quantity' => 1])->assertNotFound()->assertExactJson(['error' => 'Unknown order']);
        $this->deleteJson('/api/orders/999')->assertNotFound()->assertExactJson(['error' => 'Unknown order']);
        $this->deleteJson('/api/orders/abc')->assertNotFound()->assertExactJson(['error' => 'Unknown order']);
    }

    public static function badWrites(): array
    {
        return [
            'insert: not an object' => ['POST', '/api/orders', [1, 2], 'Expected an order: a JSON object'],
            'insert: an unknown field' => ['POST', '/api/orders', ['discount' => 5], 'Unknown field: discount'],
            'insert: a number as text' => ['POST', '/api/orders', ['quantity' => '3'], 'quantity must be a whole number or null'],
            'insert: a fraction for a whole number' => ['POST', '/api/orders', ['quantity' => 1.5], 'quantity must be a whole number or null'],
            'insert: a text as a number' => ['POST', '/api/orders', ['amount' => 'ten'], 'amount must be a number or null'],
            'insert: a date' => ['POST', '/api/orders', ['ordered_on' => '02.12.2026'], 'ordered_on must be a date (YYYY-MM-DD) or null'],
            'insert: a boolean' => ['POST', '/api/orders', ['priority' => 'yes'], 'priority must be true or false or null'],
            'insert: a text' => ['POST', '/api/orders', ['customer' => ['first' => 'Ann']], 'customer must be a text or null'],
            'update: an id in the body' => ['PATCH', '/api/orders/1', ['id' => 2, 'quantity' => 1], "The id can't be changed"],
            'update: no fields' => ['PATCH', '/api/orders/1', [], 'Expected the changed fields'],
            'update: an unknown field' => ['PATCH', '/api/orders/1', ['discount' => 5], 'Unknown field: discount'],
            'update: a wrong type' => ['PATCH', '/api/orders/1', ['amount' => '12'], 'amount must be a number or null'],
        ];
    }

    #[DataProvider('badWrites')]
    public function test_a_write_with_an_unknown_field_or_a_wrong_type_is_422(string $method, string $url, array $body, string $error): void
    {
        $this->write($method, $url, $body)->assertStatus(422)->assertExactJson(['error' => $error]);
        $this->assertSame(self::seeded(), $this->getJson('/api/orders')->json());   // nothing changed
    }

    // Demo only

    public function test_the_demo_fails_a_write_on_request_and_never_a_read(): void
    {
        $fail = ['X-Demo-Fail' => '1'];
        $this->patchJson('/api/orders/1', ['quantity' => 1], $fail)->assertStatus(503)->assertExactJson(['error' => 'The demo failed this write on purpose']);
        $this->write('POST', '/api/orders', [], $fail)->assertStatus(503);
        $this->deleteJson('/api/orders/1', [], $fail)->assertStatus(503);
        $this->getJson('/api/orders', $fail)->assertOk();
        $this->postJson('/api/orders/query', self::READ, $fail)->assertOk();
        $this->assertSame(self::seeded(), $this->getJson('/api/orders')->json());
    }

    public function test_start_over_restores_the_seeded_orders(): void
    {
        $this->patchJson('/api/orders/1', ['quantity' => 99])->assertNoContent();
        $this->deleteJson('/api/orders/2')->assertNoContent();
        $this->write('POST', '/api/orders', [])->assertCreated();

        $this->post('/demo/orders/reset')->assertNoContent();

        $this->assertSame(self::seeded(), $this->getJson('/api/orders')->json());
        $this->assertSame(242, $this->write('POST', '/api/orders', [])->json('id'));   // AUTOINCREMENT: an id is never used twice, even after a reset
    }
}
