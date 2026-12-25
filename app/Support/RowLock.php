<?php

namespace App\Support;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class RowLock
{
    public const SAVED = 'money_saved';

    public static function transaction(Closure $work): mixed
    {
        return DB::transaction(function () use ($work) {
            DB::afterCommit(fn () => request()->attributes->set(self::SAVED, true));

            return $work();
        }, 5);
    }

    public static function take(?Model ...$rows): ?Model
    {
        $rows = array_values(array_filter($rows));
        foreach ($rows as $row) {
            $key = $row->getKeyName();
            DB::table($row->getTable())->where($key, $row->getKey())->update([$key => DB::raw(DB::getQueryGrammar()->wrap($key))]);
        }
        foreach ($rows as $row) {
            $row->setRawAttributes($row->newQueryWithoutScopes()->whereKey($row->getKey())->lockForUpdate()->firstOrFail()->getAttributes(), true);
        }
        foreach ($rows as $row) {
            $row->load(array_diff(array_keys($row->getRelations()), ['pivot']));
        }

        return $rows ? end($rows) : null;
    }
}
