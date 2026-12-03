<?php

declare(strict_types=1);

namespace App\Integration;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * The orders table as the Work with Records examples read and write it: a row as the client reads it, and the
 * checked values of a write. Plumbing: routes/examples/records-*.php show what the endpoints do.
 */
final class Orders
{
    /** The fields a client may write, and their types. "id" is the key: the server assigns it. */
    private const WRITABLE = ['customer' => 'string', 'country' => 'string', 'product' => 'string', 'quantity' => 'integer',
        'amount' => 'number', 'ordered_on' => 'date', 'status' => 'string', 'priority' => 'boolean'];

    private const TYPE_NAMES = ['string' => 'a text', 'integer' => 'a whole number', 'number' => 'a number',
        'date' => 'a date (YYYY-MM-DD)', 'boolean' => 'true or false'];

    /** A row as the client reads it: priority is stored as 0 or 1 and read as true or false. */
    public static function record(object $row): array
    {
        $record = (array) $row;
        $record['priority'] = (bool) $record['priority'];

        return $record;
    }

    /** Insert the values and return the stored record, with its id and what the database filled in. */
    public static function insert(array $values): array
    {
        $id = DB::table('orders')->insertGetId($values);

        return self::record(DB::table('orders')->find($id));
    }

    /**
     * The fields of a write, checked: 422 { error } for an unknown field or a value of the wrong type. An id in the
     * body is ignored on insert (the server assigns it) and refused on update (it can't change). An update needs
     * at least one field: the list sends the changed ones.
     */
    public static function values(Request $request, bool $update = false): array
    {
        $body = json_decode($request->getContent());
        abort_unless($body instanceof \stdClass, 422, 'Expected an order: a JSON object');

        $values = [];
        foreach (get_object_vars($body) as $field => $value) {
            if ($field === 'id') {
                abort_if($update, 422, "The id can't be changed");

                continue;
            }
            $type = self::WRITABLE[$field] ?? abort(422, "Unknown field: {$field}");
            if ($value !== null && ! self::isOfType($type, $value)) {
                abort(422, "{$field} must be ".self::TYPE_NAMES[$type].' or null');
            }
            $values[$field] = $type === 'boolean' ? (bool) $value : $value;   // a cleared check box is false
        }
        abort_if($update && $values === [], 422, 'Expected the changed fields');

        return $values;
    }

    private static function isOfType(string $type, mixed $value): bool
    {
        return match ($type) {
            'string' => is_string($value),
            'integer' => is_int($value),
            'number' => is_int($value) || is_float($value),
            'date' => is_string($value) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]),
            'boolean' => is_bool($value),
        };
    }
}
