<?php

declare(strict_types=1);

namespace App\Integration;

use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * A filter tree, toFilterTree(request.filter) in the browser, applied to a Laravel query builder. The tree's
 * shape is survey-core's filter-tree.schema.json, and its meaning is the list's own filter, as survey-core/query
 * renders it for a Node server:
 * - each condition is two-valued: a null field is never equal, greater or containing, and always "not" it;
 * - text compares trimmed and case-insensitively, and contains is a substring with % and _ taken literally;
 * - a value is coerced to its field's type ('10' is 10 for a number field).
 *
 * $fields is the allowlist, code and never request data: field name => [column, type], where type is "string",
 * "number", "date" (a "YYYY-MM-DD" text) or "boolean". Every value of the tree reaches SQL as a binding.
 */
final class FilterTree
{
    private const OPERATORS = ['equal' => 'scalar', 'notequal' => 'scalar', 'greater' => 'scalar', 'less' => 'scalar',
        'greaterorequal' => 'scalar', 'lessorequal' => 'scalar', 'contains' => 'scalar', 'notcontains' => 'scalar',
        'anyof' => 'list', 'noneof' => 'list', 'allof' => 'list', 'empty' => 'none', 'notempty' => 'none'];

    // #region sjs:records-query.filter
    /** The checked tree (FilterTree::isValid) as nested where()s. Values are bindings, never SQL text. */
    public static function apply(Builder $query, ?array $tree, array $fields): Builder
    {
        return $tree === null ? $query : $query->where(fn (Builder $q) => self::node($q, $tree, $fields));
    }

    private static function node(Builder $q, array $node, array $fields): void
    {
        match (array_key_first($node)) {
            'and' => array_map(fn (array $item) => $q->where(fn (Builder $q) => self::node($q, $item, $fields)), $node['and']),
            'or' => array_map(fn (array $item) => $q->orWhere(fn (Builder $q) => self::node($q, $item, $fields)), $node['or']),
            'not' => $q->whereNot(fn (Builder $q) => self::node($q, $node['not'], $fields)),
            'const' => $q->whereRaw($node['const'] ? '1 = 1' : '1 = 0'),
            default => self::condition($q, self::prepare($node, $fields)),   // 400 "Unknown field: …"
        };
    }

    /** One condition. A positive test needs a value; a negative one holds for null, as in the list's own filter. */
    private static function condition(Builder $q, array|bool $c): void
    {
        if (is_bool($c)) {                                                // the same answer for every record
            $q->whereRaw($c ? '1 = 1' : '1 = 0');

            return;
        }
        ['column' => $column, 'op' => $op, 'value' => $value] = $c;
        $is = fn (Closure $test) => $q->whereNotNull($column)->where($test);
        $isNot = fn (Closure $test) => $q->where(fn (Builder $q) => $q->whereNull($column)->orWhereNot($test));
        $equal = fn (Builder $q, $v) => $q->where(self::compared($q, $c), '=', self::comparedValue($c, $v));
        $in = fn (Builder $q) => $q->whereIn(self::compared($q, $c), array_map(fn ($v) => self::comparedValue($c, $v), $value));
        $like = fn (Builder $q, string $text) => $q->whereRaw(self::text($q, $c).' LIKE ? ESCAPE \'!\'', [self::likePattern($text)]);

        match ($op) {
            'equal' => $is(fn (Builder $q) => $equal($q, $value)),
            'notequal' => $isNot(fn (Builder $q) => $equal($q, $value)),
            'greater' => $is(fn (Builder $q) => $q->where($column, '>', $value)),
            'less' => $is(fn (Builder $q) => $q->where($column, '<', $value)),
            // >= is "equal (trimmed, by case) or greater": plain >= for a number or a date
            'greaterorequal' => $is(fn (Builder $q) => $equal($q, $value)->orWhere($column, '>', $value)),
            'lessorequal' => $is(fn (Builder $q) => $equal($q, $value)->orWhere($column, '<', $value)),
            'contains' => $is(fn (Builder $q) => $like($q, $value)),
            'notcontains' => $isNot(fn (Builder $q) => $like($q, $value)),
            'allof' => $is(fn (Builder $q) => array_map(fn (string $text) => $like($q, $text), $value)),   // every item is contained
            'anyof' => $is($in),
            'noneof' => $isNot($in),
            'empty' => $q->where(fn (Builder $q) => $q->whereNull($column)->when($c['type'] === 'string', fn ($q) => $q->orWhere($column, ''))),
            'notempty' => $q->whereNotNull($column)->when($c['type'] === 'string', fn ($q) => $q->where($column, '<>', '')),
        };
    }
    // #endregion

    /** True when $node has the shape filter-tree.schema.json describes, decoded as associative arrays. */
    public static function isValid(mixed $node): bool
    {
        if (! is_array($node) || $node === [] || array_is_list($node)) {
            return false;
        }
        $keys = array_keys($node);
        foreach (['and', 'or'] as $kind) {
            if (array_key_exists($kind, $node)) {
                return $keys === [$kind] && is_array($node[$kind]) && array_is_list($node[$kind]) && count($node[$kind]) >= 2
                    && collect($node[$kind])->every(fn ($item) => self::isValid($item));
            }
        }
        if (array_key_exists('not', $node)) {
            return $keys === ['not'] && self::isValid($node['not']);
        }
        if (array_key_exists('const', $node)) {
            return $keys === ['const'] && is_bool($node['const']);
        }
        if (array_diff($keys, ['field', 'op', 'value']) || ! is_string($node['field'] ?? null) || $node['field'] === ''
            || ! is_string($node['op'] ?? null) || ! isset(self::OPERATORS[$node['op']])) {
            return false;
        }

        return match (self::OPERATORS[$node['op']]) {
            'none' => ! array_key_exists('value', $node),
            'scalar' => array_key_exists('value', $node) && self::isScalar($node['value']),
            'list' => is_array($node['value'] ?? null) && array_is_list($node['value']) && $node['value'] !== []
                && collect($node['value'])->every(self::isScalar(...)),
        };
    }

    /**
     * The read request's sort, as the list sorts on its own: empty values last in both directions, and text by
     * its lower case. $field is the allowlist's [column, type].
     */
    public static function orderBy(Builder $query, array $field, string $direction): Builder
    {
        [$column, $type] = $field;
        $wrapped = $query->getGrammar()->wrap($column);
        $query->orderByRaw($type === 'string' ? "({$wrapped} IS NULL OR {$wrapped} = '')" : "{$wrapped} IS NULL");

        return $type === 'string'
            ? $query->orderByRaw("LOWER({$wrapped}) ".($direction === 'desc' ? 'DESC' : 'ASC'))
            : $query->orderBy($column, $direction === 'desc' ? 'desc' : 'asc');
    }

    /**
     * One condition after the field lookup and the coercion to the field's type: ['column', 'type', 'op', 'value'],
     * or true / false where the list answers the same for every value ("contains ''" is false), as survey-core/query
     * folds them. "= ''" is "empty", as toFilterTree writes it.
     */
    private static function prepare(array $node, array $fields): array|bool
    {
        [$column, $type] = $fields[$node['field']] ?? abort(400, 'Unknown field: '.$node['field']);
        $c = ['column' => $column, 'type' => $type, 'op' => $node['op'], 'value' => $node['value'] ?? null];
        $value = $c['value'];

        switch ($c['op']) {
            case 'empty':
            case 'notempty':
                return $c;
            case 'equal':
            case 'notequal':
                if ($value === '') {
                    return ['op' => $c['op'] === 'equal' ? 'empty' : 'notempty'] + $c;
                }
                break;
            case 'contains':
            case 'notcontains':
                // the list: contains of "" or a falsy value is false for every record, and so is notcontains ""
                if ($value === '' || ($c['op'] === 'contains' && self::isFalsy($value))) {
                    return false;
                }

                return ['value' => self::asText($value)] + $c;
            case 'allof':
                // on a text: every item is a substring; a falsy item matches nothing
                if (collect($value)->contains(self::isFalsy(...))) {
                    return false;
                }

                return ['value' => array_map(self::asText(...), $value)] + $c;
            case 'anyof':
            case 'noneof':
                return ['value' => array_map(fn ($item) => self::coerce($type, $item), $value)] + $c;
        }

        return ['value' => self::coerce($type, $value)] + $c;
    }

    /** A value of the tree as its field's type: the tree keeps what the expression typed ('10' is a text). */
    private static function coerce(string $type, mixed $value): mixed
    {
        $invalid = fn () => abort(400, 'The filter is not valid');

        return match ($type) {
            'number' => is_int($value) || is_float($value) ? $value
                : (is_string($value) && is_numeric(trim($value)) ? trim($value) + 0 : $invalid()),
            'boolean' => is_bool($value) ? $value
                : (is_string($value) && in_array(strtolower($value), ['true', 'false'], true) ? strtolower($value) === 'true' : $invalid()),
            'date' => is_string($value) && self::isDate($value) ? $value : $invalid(),
            default => self::asText($value),
        };
    }

    /** The column as the equality reads it: a text trimmed and in lower case. */
    private static function compared(Builder $q, array $c): Expression|string
    {
        return $c['type'] === 'string' ? new Expression('LOWER(TRIM('.$q->getGrammar()->wrap($c['column']).'))') : $c['column'];
    }

    private static function comparedValue(array $c, mixed $value): mixed
    {
        return $c['type'] === 'string' ? mb_strtolower(trim($value)) : $value;
    }

    /** The column as contains reads it: a number or a date as its text, in lower case. */
    private static function text(Builder $q, array $c): string
    {
        $column = $q->getGrammar()->wrap($c['column']);

        return $c['type'] === 'string' ? "LOWER({$column})" : "LOWER(CAST({$column} AS TEXT))";
    }

    /** '%<text>%' in lower case, with LIKE's own characters escaped by "!" (ESCAPE '!'). */
    private static function likePattern(string $text): string
    {
        return '%'.strtr(mb_strtolower($text), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /** A scalar as JavaScript's String() writes it, which is what the list compares a text with. */
    private static function asText(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_float($value) && floor($value) === $value && abs($value) < 1e15 => (string) (int) $value,
            is_float($value) => json_encode($value),
            default => (string) $value,
        };
    }

    /** JavaScript's falsy scalars: "", 0 and false. */
    private static function isFalsy(mixed $value): bool
    {
        return $value === '' || $value === 0 || $value === 0.0 || $value === false;
    }

    private static function isScalar(mixed $value): bool
    {
        return is_string($value) || is_bool($value) || is_int($value) || (is_float($value) && is_finite($value));
    }

    /** "YYYY-MM-DD" for a calendar date, or ISO 8601 with an offset for a moment, as toFilterTree writes dates. */
    private static function isDate(string $value): bool
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})(T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,3})?)?(Z|[+-]([01]\d|2[0-3]):[0-5]\d))?$/', $value, $m)) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }
}
