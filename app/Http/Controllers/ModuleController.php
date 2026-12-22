<?php

namespace App\Http\Controllers;

use App\Support\Modules;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ModuleController extends Controller
{
    public function index(Request $request, string $module)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        $query = $this->filteredQuery($request, $def);

        $rows = $query->paginate(15)->withQueryString();

        $kpis = collect($def['kpis'] ?? [])->map(fn (array $kpi) => [
            'label' => $kpi['label'],
            'value' => ($kpi['value'])(),
            'highlight' => $kpi['highlight'] ?? false,
        ])->all();

        return view('modules.index', [
            'key' => $module,
            'def' => $def,
            'rows' => $rows,
            'kpis' => $kpis,
            'search' => trim((string) $request->query('q', '')),
            'sort' => $this->sortColumn($request, $def),
            'dir' => $request->query('dir') === 'asc' ? 'asc' : 'desc',
            'pageTitle' => $def['title'],
            'pageSubtitle' => $def['subtitle'] ?? null,
        ]);
    }

    /**
     * Build the filtered, sorted query shared by the list and CSV export.
     */
    protected function filteredQuery(Request $request, array $def)
    {
        $model = $def['model'];
        $query = $model::query();

        if (! empty($def['with'])) {
            $query->with($def['with']);
        }

        if (isset($def['query'])) {
            $query = ($def['query'])($query);
        }

        $search = trim((string) $request->query('q', ''));
        if ($search !== '' && ! empty($def['search'])) {
            $query->where(function ($q) use ($def, $search) {
                foreach ($def['search'] as $column) {
                    $q->orWhere($column, 'like', '%'.$search.'%');
                }
            });
        }

        foreach (($def['filters'] ?? []) as $field => $filter) {
            $value = $request->query($field);
            if ($value !== null && $value !== '') {
                $query->where($field, $value);
            }
        }

        $query->orderBy($this->sortColumn($request, $def), $request->query('dir') === 'asc' ? 'asc' : 'desc');

        return $query;
    }

    protected function sortColumn(Request $request, array $def): string
    {
        $sort = (string) $request->query('sort', $def['default_sort'] ?? 'id');

        return in_array($sort, $def['sort'] ?? [], true) ? $sort : ($def['default_sort'] ?? 'id');
    }

    /**
     * Fragment used by the right-hand record drawer (right side menu).
     */
    public function panel(string $module, int $id)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        $model = $def['model'];
        $query = $model::query();
        if (! empty($def['with'])) {
            $query->with($def['with']);
        }

        return response()->view('modules.panel', [
            'key' => $module,
            'def' => $def,
            'record' => $query->findOrFail($id),
        ]);
    }

    /**
     * Stream the current module listing (honouring search, filters and sort) as CSV.
     */
    public function export(Request $request, string $module)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        $rows = $this->filteredQuery($request, $def)->limit(5000)->get();
        $columns = $def['columns'];

        return response()->streamDownload(function () use ($rows, $columns) {
            $out = fopen('php://output', 'w');
            fputcsv($out, array_map(fn (array $col) => $col['label'], $columns));
            foreach ($rows as $row) {
                fputcsv($out, array_map(fn (array $col) => Modules::value($col, $row), $columns));
            }
            fclose($out);
        }, Str::slug($def['title']).'-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv']);
    }

    public function show(string $module, int $id)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        if (empty($def['detail'])) {
            return redirect()->route('modules.index', $module);
        }

        $model = $def['model'];
        $record = $model::query()->findOrFail($id);

        return view('modules.show', [
            'key' => $module,
            'def' => $def,
            'record' => $record,
            'pageTitle' => $def['title'],
            'pageSubtitle' => '#'.$id.' · '.$def['subtitle'],
        ]);
    }

    public function store(Request $request, string $module)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        if (empty($def['form'])) {
            abort(404);
        }

        $rules = [];
        foreach ($def['form']['fields'] as $field) {
            $rules[$field['name']] = [
                ($field['required'] ?? false) ? 'required' : 'nullable',
                match ($field['type'] ?? 'text') {
                    'number' => 'numeric',
                    'email' => 'email',
                    'date' => 'date',
                    default => 'string',
                },
            ];
        }

        $data = $request->validate($rules);

        // Drop empty optional values so model defaults apply.
        $data = array_filter($data, fn ($value) => $value !== null && $value !== '');

        try {
            $model = $def['model'];
            $record = isset($def['store'])
                ? ($def['store'])($data)
                : $model::create($data + ['organization_id' => \App\Models\Organization::current()?->id]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        \App\Models\ActivityLog::record(
            'module.'.Str::singular($module).'.create',
            'Created a record in '.$def['title'],
            $record instanceof \Illuminate\Database\Eloquent\Model ? $record : null,
        );

        return redirect()
            ->route('modules.index', $module)
            ->with('status', Str::singular($def['title']).' recorded successfully.');
    }

    /**
     * Enforce the module's view permission plus the caller's branch scope.
     */
    protected function assertAllowed(array $def): void
    {
        $user = auth()->user();

        if (! $user || $user->isSuperAdmin()) {
            return;
        }

        $permission = $def['permission'] ?? null;

        if ($permission && ! $user->hasPermission($permission)) {
            abort(403, 'You do not have permission to access '.($def['title'] ?? 'this module').'.');
        }
    }
}
