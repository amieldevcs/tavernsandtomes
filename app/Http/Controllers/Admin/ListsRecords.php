<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * What every list in the panel has in common: search, sort and pages, all in the URL
 * (?search=&sort=&direction=&page=), so a list can be bookmarked and "back" works.
 */
trait ListsRecords
{
    private const PER_PAGE = 20;

    // A text from the URL. Anything else (?search[]=x) counts as empty instead of causing an error.
    protected function text(Request $request, string $key): string
    {
        $value = $request->query($key);

        return is_string($value) ? trim(mb_substr(str_replace("\0", '', $value), 0, 100)) : '';
    }

    /**
     * One of the allowed values, or '' for "all". Never put a value from the URL in a query unchecked.
     *
     * @param  list<string>  $allowed
     */
    protected function choice(Request $request, string $key, array $allowed): string
    {
        $value = $this->text($request, $key);

        return in_array($value, $allowed, true) ? $value : '';
    }

    // "Contains this text", whatever the case. % and _ are wildcards in SQL, so they are escaped.
    protected function like(string $search): string
    {
        return '%'.addcslashes($search, '%_\\').'%';
    }

    /**
     * @template T of Model
     *
     * @param  Builder<T>  $query
     * @param  list<string>  $sortable  columns that may be sorted on, the default first
     * @param  Closure(T): array<string, mixed>  $row  only what the page shows is sent to the browser
     * @param  array<string, string>  $filters  the values of the page's own filters
     * @return array{rows: mixed, filters: array<string, string>}
     */
    protected function listing(Request $request, Builder $query, array $sortable, string $direction, Closure $row, array $filters = []): array
    {
        $sort = $this->choice($request, 'sort', $sortable) ?: $sortable[0];
        $direction = $this->choice($request, 'direction', ['asc', 'desc']) ?: $direction;

        $rows = $query
            // Postgres puts empty values first when sorting down; they are never what you look for.
            ->orderByRaw($query->getGrammar()->wrap($sort).' '.$direction.' nulls last')
            // The key as tie breaker. Without it, rows with the same value can show up on two pages.
            ->orderBy($query->getModel()->getQualifiedKeyName(), 'desc')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through($row);

        return [
            'rows' => $rows,
            'filters' => ['search' => $this->text($request, 'search'), 'sort' => $sort, 'direction' => $direction, ...$filters],
        ];
    }
}
