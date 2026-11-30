<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\School;
use App\Support\Trash;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;

/** Trash: restore or permanently delete soft-deleted records; "Undo" right after a delete. */
class TrashController extends Controller
{
    public function index(Request $request)
    {
        $types = Trash::typesFor($request->user());
        abort_if($types === [], 403);
        $type = in_array($request->query('type'), $types, true) ? $request->query('type') : null;

        $rows = collect();
        foreach ($type ? [$type] : $types as $t) {
            $class = Trash::TYPES[$t][0];
            $rows = $rows->concat($class::onlyTrashed()->latest('deleted_at')->limit(500)->get()
                ->map(fn (Model $m) => ['type' => $t, 'model' => $m]));
        }
        $rows = $rows->sortByDesc(fn ($r) => $r['model']->deleted_at)->values();
        $per = School::perPage();
        $page = LengthAwarePaginator::resolveCurrentPage();
        $paged = new LengthAwarePaginator($rows->forPage($page, $per)->values(), $rows->count(), $per, $page, ['path' => $request->url(), 'query' => $request->query()]);

        $userIds = $paged->getCollection()->map(fn ($r) => $r['model']->deleted_by)->filter()->unique();
        $users = User::whereIn('id', $userIds)->pluck('name', 'id');

        return view('admin.trash', ['rows' => $paged, 'types' => $types, 'type' => $type, 'users' => $users, 'days' => Trash::retentionDays()]);
    }

    private function find(Request $request, string $type, int $id): Model
    {
        abort_unless(in_array($type, Trash::typesFor($request->user()), true), 403);

        return Trash::TYPES[$type][0]::onlyTrashed()->findOrFail($id);
    }

    public function restore(Request $request, string $type, int $id)
    {
        $m = $this->find($request, $type, $id);
        Trash::restore($m);

        return back()->with('ok', Trash::TYPES[$type][1].' restored.');
    }

    public function destroy(Request $request, string $type, int $id)
    {
        $m = $this->find($request, $type, $id);
        if (! Trash::forceDelete($m)) {
            return back()->with('error', 'This record is still needed by other records, so it can only be restored.');
        }

        return back()->with('ok', Trash::TYPES[$type][1].' deleted for good.');
    }

    /** Undo a delete just made. Allowed for the person who deleted it, or anyone who can open that part of the Trash. */
    public function undo(Request $request)
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(Trash::TYPES))],
            'ids' => 'required|array|min:1|max:500',
            'ids.*' => 'integer|min:1',
        ]);
        $canAll = in_array($data['type'], Trash::typesFor($request->user()), true);
        $rows = Trash::TYPES[$data['type']][0]::onlyTrashed()->whereIn('id', $data['ids'])
            ->when(! $canAll, fn ($q) => $q->where('deleted_by', $request->user()->id))->get();
        abort_if($rows->isEmpty(), 404);
        foreach ($rows as $m) {
            Trash::restore($m);
        }

        return back()->with('ok', $rows->count() === 1 ? 'Restored.' : $rows->count().' items restored.');
    }
}
