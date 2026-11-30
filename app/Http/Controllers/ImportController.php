<?php

namespace App\Http\Controllers;

use App\Models\ImportBatch;
use App\Services\Importer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/** Bulk import wizard: upload → map columns → preview (dry-run) → commit → optional rollback. */
class ImportController extends Controller
{
    public function index(Request $request)
    {
        $types = Importer::allowedTypes($request->user());

        return view('imports.index', [
            'types' => $types,
            'batches' => ImportBatch::with('user:id,name')->whereIn('type', array_keys($types))->latest()->paginate(20),
        ]);
    }

    public function template(Request $request, string $type)
    {
        $this->allow($request, $type);

        return response(Importer::template($type), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$type.'-template.csv"',
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:'.implode(',', array_keys(Importer::types())),
            'file' => 'required|file|max:5120|mimes:csv,txt,xlsx',
        ]);
        $this->allow($request, $data['type']);
        try {
            $parsed = Importer::read($data['file']);
        } catch (RuntimeException $e) {
            return back()->withErrors(['file' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::warning('import.read_failed', ['error' => class_basename($e)]);

            return back()->withErrors(['file' => 'That file could not be read. Save it as CSV (UTF-8) or Excel (.xlsx) and try again.']);
        }
        $batch = ImportBatch::create([
            'type' => $data['type'], 'user_id' => $request->user()->id,
            'filename' => mb_substr(basename($data['file']->getClientOriginalName()), 0, 200),
            'payload' => $parsed, 'row_count' => count($parsed['rows']),
            'mapping' => Importer::guessMapping($data['type'], $parsed['headers']),
        ]);

        return redirect()->route('imports.show', $batch);
    }

    /** Step 2 (mapping) or step 3 (preview), depending on the batch status. */
    public function show(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        $def = Importer::types()[$batch->type];
        $preview = $batch->status === 'mapped' ? Importer::preview($batch) : null;
        $rows = $preview ? collect($preview['rows']) : collect();
        if ($request->query('show') === 'errors') {
            $rows = $rows->filter(fn ($r) => $r['errors'])->values();
        }

        return view('imports.show', [
            'batch' => $batch, 'def' => $def,
            'headers' => $batch->payload['headers'] ?? [],
            'sample' => array_slice($batch->payload['rows'] ?? [], 0, 3),
            'preview' => $preview,
            'rows' => $rows->forPage(max(1, (int) $request->query('page', 1)), 50),
            'pages' => (int) ceil(max(1, $rows->count()) / 50),
        ]);
    }

    public function map(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        abort_unless(in_array($batch->status, ['uploaded', 'mapped'], true), 409, 'This import was already saved.');
        $fields = Importer::types()[$batch->type]['fields'];
        $max = count($batch->payload['headers']) - 1;
        $data = $request->validate(['map' => 'array', 'map.*' => 'nullable|integer|min:0|max:'.$max]);
        $mapping = array_filter(array_intersect_key($data['map'] ?? [], $fields), fn ($v) => $v !== null && $v !== '');
        $batch->update(['mapping' => array_map('intval', $mapping), 'status' => 'mapped']);
        $batch->update(['error_count' => Importer::preview($batch)['errors']]);

        return redirect()->route('imports.show', $batch);
    }

    public function remap(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        abort_unless($batch->status === 'mapped', 409);
        $batch->update(['status' => 'uploaded']);

        return redirect()->route('imports.show', $batch);
    }

    public function commit(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        abort_unless($batch->status === 'mapped', 409, 'Map the columns and check the preview first.');
        $n = Importer::commit($batch);
        Log::info('import.committed', ['batch' => $batch->id, 'type' => $batch->type, 'created' => $n]);

        return redirect()->route('imports.index')->with('ok', "$n record(s) imported.".($batch->error_count ? " {$batch->error_count} row(s) with problems were skipped." : ''));
    }

    public function rollback(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        abort_unless($batch->status === 'committed', 409, 'Only saved imports can be undone.');
        $r = Importer::rollback($batch);
        Log::info('import.rolled_back', ['batch' => $batch->id] + $r);

        return back()->with('ok', "Import undone: {$r['deleted']} record(s) removed.".($r['kept'] ? " {$r['kept']} kept because they are already in use (enrolled, linked to an account or class)." : ''));
    }

    public function destroy(Request $request, ImportBatch $batch)
    {
        $this->allow($request, $batch->type);
        abort_unless(in_array($batch->status, ['uploaded', 'mapped'], true), 409, 'Saved imports are undone, not discarded.');
        $batch->delete();

        return redirect()->route('imports.index')->with('ok', 'Upload discarded.');
    }

    private function allow(Request $request, string $type): void
    {
        abort_unless(array_key_exists($type, Importer::allowedTypes($request->user())), 403);
    }
}
