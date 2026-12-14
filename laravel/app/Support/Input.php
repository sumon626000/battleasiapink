<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The frontends (and the Node API they were written against) speak camelCase;
 * our columns are snake_case. pick() returns column => value for every column
 * whose camelCase OR snake_case key is present in the request body.
 */
class Input
{
    /**
     * @param  array<int,string>  $columns  snake_case column names
     * @return array<string,mixed>
     */
    public static function pick(Request $request, array $columns): array
    {
        $out = [];
        foreach ($columns as $column) {
            $camel = Str::camel($column);
            if ($request->exists($camel)) {
                $out[$column] = $request->input($camel);
            } elseif ($request->exists($column)) {
                $out[$column] = $request->input($column);
            }
        }

        return $out;
    }

    /** Read one value by camelCase or snake_case key. */
    public static function get(Request $request, string $column, $default = null)
    {
        $camel = Str::camel($column);
        if ($request->exists($camel)) {
            return $request->input($camel);
        }

        return $request->input($column, $default);
    }

    public static function has(Request $request, string $column): bool
    {
        return $request->exists(Str::camel($column)) || $request->exists($column);
    }
}
