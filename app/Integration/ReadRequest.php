<?php

declare(strict_types=1);

namespace App\Integration;

use Illuminate\Http\Request;

/**
 * The validated read request for server-side pagination includes { skip, take, filter, sort }. The client sends
 * IDynamicDataReadRequest with filter = toFilterTree(request.filter). Anything else answers 400 { error }.
 * The checks are plumbing; routes/examples/records-query.php shows what the endpoint does with the result.
 */
final class ReadRequest
{
    public const MAX_TAKE = 100;

    /** @param list<array{0: string, 1: 'asc'|'desc'}> $sort [field, direction] pairs, the key last */
    private function __construct(
        public readonly int $skip,
        public readonly int $take,
        public readonly ?array $filter,
        public readonly array $sort,
    ) {}

    /**
     * $fields is the allowlist (field name => [column, type]). The sort ends with $key, unless the request already
     * sorts by it: records with equal values keep one order from page to page.
     */
    public static function from(Request $request, array $fields, string $key): self
    {
        $body = self::body($request, ['skip', 'take', 'filter', 'sort']);
        if (! is_array($body['sort']) || ! array_is_list($body['sort'])) {
            abort(400, 'Expected { skip, take, filter, sort }');
        }
        if (! is_int($body['skip']) || $body['skip'] < 0 || ! is_int($body['take']) || $body['take'] < 1 || $body['take'] > self::MAX_TAKE) {
            abort(400, 'skip must be 0 or more and take 1 to '.self::MAX_TAKE);
        }

        $sort = [];
        foreach ([...$body['sort'], ['field' => $key, 'direction' => 'asc']] as $item) {
            $direction = is_array($item) ? ($item['direction'] ?? 'asc') : null;
            if (! is_array($item) || array_diff(array_keys($item), ['field', 'direction']) || ! is_string($item['field'] ?? null)
                || ! in_array($direction, ['asc', 'desc'], true)) {
                abort(400, 'Expected { skip, take, filter, sort }');
            }
            if (! isset($fields[$item['field']])) {
                abort(400, 'Unknown field: '.$item['field']);
            }
            $sort[$item['field']] ??= [$item['field'], $direction];   // a field sorted twice keeps its first place
        }

        return new self($body['skip'], $body['take'], self::filter($body['filter']), array_values($sort));
    }

    /** The body of the optional count: { filter } → the checked tree, or null for no filter. */
    public static function filterFrom(Request $request): ?array
    {
        return self::filter(self::body($request, ['filter'])['filter']);
    }

    /** The JSON body as an associative array with exactly these keys. */
    private static function body(Request $request, array $keys): array
    {
        $body = json_decode($request->getContent(), true);
        $names = is_array($body) && ! array_is_list($body) ? array_keys($body) : [];
        sort($names);
        $expected = $keys;
        sort($expected);
        if ($names !== $expected) {
            abort(400, 'Expected { '.implode(', ', $keys).' }');
        }

        return $body;
    }

    private static function filter(mixed $tree): ?array
    {
        if ($tree !== null && ! FilterTree::isValid($tree)) {
            abort(400, 'The filter is not valid');
        }

        return $tree;
    }
}
