<?php

namespace App\Http\Controllers;

use App\Models\ArchiveRun;
use App\Models\AuditLog;
use App\Models\SchoolYear;
use App\Services\DbHealthService;
use App\Support\School;
use Illuminate\Http\Request;

/** Admin: Database health snapshot and reversible archiving of closed school years. */
class DbHealthController extends Controller
{
    public function index(DbHealthService $health)
    {
        $rows = $health->latest();

        return view('admin.db-health', [
            'rows' => $rows,
            'checkedAt' => $rows->first()?->checked_at,
            'tier' => School::tier(),
            'years' => $health->archivableYears()->map(fn ($y) => ['year' => $y, 'count' => $health->countFor($y)]),
            'suggest' => $health->shouldSuggest(),
            'runs' => ArchiveRun::with('schoolYear', 'user')->latest('id')->paginate(School::perPage()),
        ]);
    }

    public function check(DbHealthService $health)
    {
        $n = $health->snapshot();

        return back()->with('ok', "Checked {$n} tables.");
    }

    public function archive(Request $request, SchoolYear $schoolYear, DbHealthService $health)
    {
        $request->validate(['confirm' => ['required', 'in:'.$schoolYear->name]], ['confirm.in' => 'Type the school year name exactly to confirm.']);
        try {
            $run = $health->archive($schoolYear, $request->user()->id);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        }
        AuditLog::record('archive', $schoolYear, [], $run->counts, 'School year archived');

        return back()->with('ok', 'Archived '.number_format(array_sum($run->counts))." rows from {$schoolYear->name}.");
    }

    public function restore(ArchiveRun $run, DbHealthService $health)
    {
        try {
            $health->restore($run);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Could not restore this archive. Some linked records may have been deleted since.');
        }
        AuditLog::record('restore', $run, [], [], 'Archive restored');

        return back()->with('ok', 'Archived rows restored.');
    }
}
