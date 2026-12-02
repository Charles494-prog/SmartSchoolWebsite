<?php

namespace App\Http\Controllers;

use App\Crud\Resources;
use App\Models\AuditLog;
use App\Support\School;
use App\Support\Trash;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CrudController extends Controller
{
    private function resource(string $slug): array
    {
        $r = Resources::get($slug);
        abort_unless($r, 404);
        abort_unless(empty($r['module']) || School::module($r['module']), 404);
        abort_unless(empty($r['division']) || School::offers($r['division']), 404);
        abort_unless(auth()->user()->hasRole(...$r['roles']), 403);

        return $r;
    }

    public function index(Request $request, string $resource)
    {
        $r = $this->resource($resource);
        $q = $r['model']::query()->with($r['with'] ?? []);
        if ($s = trim((string) $request->query('q'))) {
            $q->where(function ($w) use ($r, $s) {
                foreach ($r['search'] ?? [] as $col) {
                    $w->orWhere($col, 'like', "%$s%");
                }
            });
        }
        foreach ($r['filters'] ?? [] as $col => $f) {
            if ($request->filled($col)) {
                $q->where($col, $request->query($col));
            }
        }
        [$col, $dir] = $r['order'] ?? ['id', 'desc'];
        $rows = $q->orderBy($col, $dir)->paginate(School::perPage())->withQueryString();
        if (! empty($r['sensitive'])) {
            // RA 10173: health and guidance records are sensitive personal information; log every look.
            AuditLog::record('sensitive_list', null, [], ['resource' => $resource, 'page' => $rows->currentPage()], 'Viewed the '.strtolower($r['title']).' list');
        }

        return view('crud.index', ['r' => $r, 'slug' => $resource, 'rows' => $rows]);
    }

    public function create(string $resource)
    {
        return view('crud.form', ['r' => $this->resource($resource), 'slug' => $resource, 'model' => null]);
    }

    public function edit(string $resource, int $id)
    {
        $r = $this->resource($resource);
        $model = $r['model']::findOrFail($id);
        if (! empty($r['sensitive'])) {
            AuditLog::record('sensitive_view', $model, [], [], 'Opened a '.$r['singular'].' record');
        }

        return view('crud.form', ['r' => $r, 'slug' => $resource, 'model' => $model]);
    }

    public function store(Request $request, string $resource)
    {
        return $this->save($request, $resource, null);
    }

    public function update(Request $request, string $resource, int $id)
    {
        $r = $this->resource($resource);

        return $this->save($request, $resource, $r['model']::findOrFail($id));
    }

    private function save(Request $request, string $slug, $model)
    {
        $r = $this->resource($slug);
        $rules = [];
        $r['fields'] = array_values(array_filter($r['fields'], fn ($f) => ! ($model && ($f['locked'] ?? false))));
        foreach ($r['fields'] as $f) {
            $rule = $f['rules'] ?? 'nullable';
            $rules[$f['name']] = is_callable($rule) && ! is_string($rule) ? $rule($model) : $rule;
        }
        $data = $request->validate($rules);
        foreach ($r['fields'] as $f) {
            if (($f['type'] ?? '') === 'checkbox') {
                $data[$f['name']] = $request->boolean($f['name']);
            }
        }
        if (isset($r['validate']) && ($errs = $r['validate']($data))) {
            throw ValidationException::withMessages($errs);
        }
        if (isset($r['saving'])) {
            $data = $r['saving']($data, $model);
        }
        $model ??= new $r['model'];
        $model->fill(Arr::only($data, array_keys($data)));
        $model->save();
        $extra = isset($r['after_save']) ? $r['after_save']($model) : null;

        return redirect()->route('crud.index', $slug)->with('ok', __('crud.flash_saved', ['thing' => ucfirst($r['singular'])]).(is_string($extra) ? ' '.$extra : ''));
    }

    /** Delete several selected rows at once. Rows still in use, or protected, are skipped and reported. */
    public function bulkDestroy(Request $request, string $resource)
    {
        $r = $this->resource($resource);
        $ids = $request->validate(['ids' => 'required|array|min:1|max:500', 'ids.*' => 'integer|min:1'], ['ids.required' => __('crud.flash_select_rows')])['ids'];
        $deleted = 0;
        $skipped = 0;
        $trashed = [];
        $type = Trash::typeFor($r['model']);
        foreach ($r['model']::whereIn('id', array_unique($ids))->get() as $m) {
            if (isset($r['can_delete']) && ! $r['can_delete']($m)) {
                $skipped++;

                continue;
            }
            if ($type) {
                if (Trash::inUse($m)) {
                    $skipped++;

                    continue;
                }
                Trash::moveToTrash($m, $request->user()->id);
                $trashed[] = $m->id;
                $deleted++;

                continue;
            }
            try {
                DB::transaction(fn () => $m->delete());
                $deleted++;
            } catch (QueryException) {
                $skipped++;
            }
        }
        $msg = __($type ? 'crud.flash_bulk_trashed' : 'crud.flash_bulk_deleted', ['count' => $deleted, 'things' => Str::plural($r['singular'], $deleted)]);
        if ($skipped) {
            $msg .= ' '.trans_choice('crud.flash_bulk_skipped', $skipped, ['count' => $skipped]);
        }

        $back = redirect()->route('crud.index', $resource)->with($deleted ? 'ok' : 'error', $msg);

        return $trashed ? $back->with('undo', ['type' => $type, 'ids' => $trashed]) : $back;
    }

    public function destroy(Request $request, string $resource, int $id)
    {
        $r = $this->resource($resource);
        $m = $r['model']::findOrFail($id);
        if (isset($r['can_delete']) && ! $r['can_delete']($m)) {
            return back()->with('error', __('crud.flash_cannot_delete'));
        }
        if ($type = Trash::typeFor($m)) {
            if (Trash::inUse($m)) {
                return back()->with('error', __('crud.flash_in_use', ['thing' => $r['singular']]));
            }
            Trash::moveToTrash($m, $request->user()->id);

            return redirect()->route('crud.index', $resource)->with('ok', __('crud.flash_trashed', ['thing' => ucfirst($r['singular'])]))
                ->with('undo', ['type' => $type, 'ids' => [$m->id]]);
        }
        try {
            $m->delete();
        } catch (QueryException) {
            return back()->with('error', __('crud.flash_in_use', ['thing' => $r['singular']]));
        }

        return redirect()->route('crud.index', $resource)->with('ok', __('crud.flash_deleted', ['thing' => ucfirst($r['singular'])]));
    }
}
