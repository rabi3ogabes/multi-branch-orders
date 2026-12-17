<?php

namespace App\Domain\Analytics\Reports\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/** Display names in the current language, looked up once per report. */
final class Names
{
    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function brands(array $ids): array
    {
        return self::localized('brands', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function branches(array $ids): array
    {
        return self::localized('branches', $ids);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public static function categories(array $ids): array
    {
        return self::localized('categories', $ids);
    }

    /** The label of a totals row. */
    public static function total(): string
    {
        $label = __('reports.total');

        return is_string($label) ? $label : 'Total';
    }

    /** A translated code (reports.{group}.{code}), or the code made readable. */
    public static function code(string $group, ?string $code): string
    {
        if ($code === null || $code === '') {
            return __('reports.'.$group.'.unspecified');
        }

        $key = 'reports.'.$group.'.'.$code;

        return Lang::has($key) ? __($key) : Str::headline($code);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private static function localized(string $table, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $column = app()->getLocale() === 'ar' ? 'name_ar' : 'name_en';

        return DB::table($table)->whereIn('id', $ids)->get(['id', 'name_en', 'name_ar'])
            ->mapWithKeys(fn (object $row) => [(int) $row->id => (string) ($row->{$column} ?: $row->name_en)])
            ->all();
    }
}
