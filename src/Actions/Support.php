<?php

namespace LaraDumps\LaraDumpsCore\Actions;

class Support
{
    public static function isJson(mixed $value): bool
    {
        if (!is_string($value)) {
            return false;
        }

        return is_array(json_decode($value, true));
    }

    /** @api */
    public static function cut(string $str, string $start, string $end): string
    {
        if ($start === '' || $end === '') {
            return '';
        }

        $arr = explode($start, $str);

        if (isset($arr[1])) {
            $arr = explode($end, $arr[1]);

            return '<pre ' . $arr[0] . '</pre>';
        }

        return '';
    }
}
