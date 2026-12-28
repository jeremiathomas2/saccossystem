<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Organization;
use App\Support\Modules;
use Illuminate\Database\Eloquent\Model;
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
                if (isset($filter['apply']) && is_callable($filter['apply'])) {
                    ($filter['apply'])($query, $value);
                } else {
                    $query->where($field, $value);
                }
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
        $query = $model::query();
        if (! empty($def['with'])) {
            $query->with($def['with']);
        }
        $record = $query->findOrFail($id);

        return view($def['detail_view'] ?? 'modules.show', [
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

        $data = $request->validate($this->formRules($def));

        // Drop empty optional values so model defaults apply.
        $data = array_filter($data, fn ($value) => $value !== null && $value !== '');

        try {
            $model = $def['model'];
            $record = isset($def['store'])
                ? ($def['store'])($data)
                : $model::create($data + ['organization_id' => Organization::current()?->id]);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        ActivityLog::record(
            'module.'.Str::singular($module).'.create',
            'Created a record in '.$def['title'],
            $record instanceof Model ? $record : null,
        );

        return redirect()
            ->route('modules.index', $module)
            ->with('status', Str::singular($def['title']).' recorded successfully.');
    }

    /**
     * Full-page edit form for modules that opt in via 'editable'.
     */
    public function edit(string $module, int $id)
    {
        $def = Modules::get($module);
        abort_if($def === null || empty($def['form']) || empty($def['editable']), 404, 'This module does not support editing.');
        $this->assertAllowed($def);
        $this->assertManageAllowed($def, 'editable');

        $model = $def['model'];
        $query = $model::query();
        if (! empty($def['with'])) {
            $query->with($def['with']);
        }
        $record = $query->findOrFail($id);

        return view('modules.edit', [
            'key' => $module,
            'def' => $def,
            'record' => $record,
            'pageTitle' => 'Edit · '.Modules::reference($def['columns'][0], $record),
            'pageSubtitle' => $def['title'],
        ]);
    }

    public function update(Request $request, string $module, int $id)
    {
        $def = Modules::get($module);
        abort_if($def === null || empty($def['form']) || empty($def['editable']), 404, 'This module does not support editing.');
        $this->assertAllowed($def);
        $this->assertManageAllowed($def, 'editable');

        $model = $def['model'];
        $record = $model::query()->findOrFail($id);

        $data = $request->validate($this->formRules($def));
        $data = array_filter($data, fn ($value) => $value !== null && $value !== '');
        $data = array_diff_key($data, array_flip($def['update_exclude'] ?? []));

        try {
            if (isset($def['update'])) {
                ($def['update'])($record, $data);
            } else {
                $record->fill(collect($data)->only($record->getFillable())->all())->save();
            }
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        ActivityLog::record(
            'module.'.Str::singular($module).'.update',
            'Updated a record in '.$def['title'],
            $record instanceof Model ? $record : null,
        );

        return redirect()
            ->route('modules.index', $module)
            ->with('status', 'Record updated successfully.');
    }

    public function destroy(string $module, int $id)
    {
        $def = Modules::get($module);
        abort_if($def === null || empty($def['deletable']), 404, 'This module does not support deletion.');
        $this->assertAllowed($def);
        $this->assertManageAllowed($def, 'deletable');

        $model = $def['model'];
        $record = $model::query()->findOrFail($id);

        try {
            if (isset($def['destroy'])) {
                ($def['destroy'])($record);
            } else {
                $record->delete();
            }
        } catch (\Throwable $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        ActivityLog::record(
            'module.'.Str::singular($module).'.delete',
            'Deleted a record in '.$def['title'],
        );

        return redirect()
            ->route('modules.index', $module)
            ->with('status', 'Record deleted.');
    }

    /**
     * Run a named lifecycle action declared in the module's 'actions' map
     * (e.g. approve a loan, post a repayment, close a teller session).
     */
    public function action(Request $request, string $module, int $id, string $action)
    {
        $def = Modules::get($module);
        abort_if($def === null, 404, 'Unknown module.');
        $this->assertAllowed($def);

        $spec = $def['actions'][$action] ?? null;
        abort_if($spec === null, 404, 'Unknown action.');

        $permission = $spec['permission'] ?? null;
        $user = auth()->user();
        if ($permission && $user && ! $user->isSuperAdmin() && ! $user->hasPermission($permission)) {
            abort(403, 'You do not have permission to '.($spec['label'] ?? 'run this action').' on '.($def['title'] ?? 'this module').'.');
        }

        $model = $def['model'];
        $record = $model::query()->findOrFail($id);

        if (isset($spec['visible']) && is_callable($spec['visible']) && ! $spec['visible']($record)) {
            abort(404, 'This action is not available for this record.');
        }

        $data = [];
        if (! empty($spec['fields'])) {
            $data = $request->validate($this->rulesForFields($spec['fields']));
            $data = array_filter($data, fn ($value) => $value !== null && $value !== '');
        }

        try {
            ($spec['call'])($record, $data, $user);
        } catch (\Throwable $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        ActivityLog::record(
            'module.'.Str::singular($module).'.action.'.$action,
            ($spec['label'] ?? 'Action').' on a record in '.$def['title'],
            $record instanceof Model ? $record : null,
        );

        return redirect()
            ->route('modules.index', $module)
            ->with('status', $spec['success'] ?? 'Action completed.');
    }

    /**
     * Validation rules derived from a module's declared form fields.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function formRules(array $def): array
    {
        return $this->rulesForFields($def['form']['fields']);
    }

    /**
     * @param  array<int, array<string, mixed>>  $fields
     * @return array<string, array<int, mixed>>
     */
    protected function rulesForFields(array $fields): array
    {
        $rules = [];
        foreach ($fields as $field) {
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

        return $rules;
    }

    /**
     * Enforce the manage permission declared by 'editable'/'deletable'.
     * A `true` value falls back to the module's view permission.
     */
    protected function assertManageAllowed(array $def, string $flag): void
    {
        $required = $def[$flag];
        if ($required === true) {
            $required = $def['permission'] ?? null;
        }

        $user = auth()->user();

        if ($required && $user && ! $user->isSuperAdmin() && ! $user->hasPermission($required)) {
            abort(403, 'You do not have permission to '.($flag === 'deletable' ? 'delete' : 'edit').' records in '.($def['title'] ?? 'this module').'.');
        }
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
