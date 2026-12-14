<?php

namespace App\Livewire\Master;

use App\Livewire\Concerns\LoadsPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Shared list + inline create/edit behaviour for the small master tables.
 * Subclasses declare the model, search columns, form defaults and rules.
 */
#[Layout('components.layouts.app')]
abstract class CrudComponent extends Component
{
    use LoadsPage;
    use WithPagination;

    public string $q = '';

    /** Id being edited, null when creating, ignored while the form is closed. */
    public ?int $editingId = null;

    public bool $showForm = false;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @return class-string<Model> */
    abstract protected function model(): string;

    /** @return array<int, string> */
    abstract protected function searchColumns(): array;

    /** @return array<string, mixed> */
    abstract protected function defaults(): array;

    /** Rules keyed by field name (without the "form." prefix). */
    abstract protected function fieldRules(?int $ignoreId): array;

    /** @return array<string, string> */
    abstract protected function fieldMessages(): array;

    abstract protected function viewName(): string;

    protected function extend(Builder $query): Builder
    {
        return $query->orderBy('name');
    }

    protected function extraViewData(): array
    {
        return [];
    }

    /** Route middleware only guards the first GET; Livewire update calls need their own check. */
    protected function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(): void
    {
        $this->authorizeAdmin();
        $this->form = $this->defaults();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->authorizeAdmin();
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = $this->defaults();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
        $this->authorizeAdmin();
        $this->resetErrorBag();
        $record = $this->model()::findOrFail($id);
        $this->editingId = $id;
        $this->form = array_merge($this->defaults(), array_intersect_key($record->attributesToArray(), $this->defaults()));
        $this->showForm = true;
    }

    public function cancel(): void
    {
        $this->resetErrorBag();
        $this->showForm = false;
        $this->editingId = null;
    }

    public function save(): void
    {
        $this->authorizeAdmin();

        $rules = [];
        foreach ($this->fieldRules($this->editingId) as $field => $rule) {
            $rules['form.'.$field] = $rule;
        }
        $messages = [];
        foreach ($this->fieldMessages() as $key => $text) {
            $messages['form.'.$key] = $text;
        }

        $data = $this->validate($rules, $messages)['form'];

        try {
            $this->editingId
                ? $this->model()::findOrFail($this->editingId)->update($data)
                : $this->model()::create($data);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent save won the unique index after validation passed.
            $field = collect(array_keys($this->defaults()))
                ->first(fn ($f) => str_contains($this->constraintText($e), $f));
            $key = $field ? 'form.'.$field : 'form';
            $this->addError($key, $this->fieldMessages()[$field.'.unique'] ?? 'Data bentrok dengan data yang baru disimpan pengguna lain. Muat ulang lalu coba lagi.');

            return;
        }

        session()->flash('status', 'Data disimpan.');
        $this->cancel();
    }

    /** Driver text naming the violated index; getMessage() also holds the SQL, which names every column. */
    private function constraintText(UniqueConstraintViolationException $e): string
    {
        return (string) ($e->errorInfo[2] ?? '');
    }

    public function render()
    {
        [$rows, $error] = $this->loadPage(function () {
            $term = trim($this->q);
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

            return $this->extend($this->model()::query())
                ->when($term !== '', function ($query) use ($like) {
                    $query->where(function ($w) use ($like) {
                        foreach ($this->searchColumns() as $column) {
                            $w->orWhere($column, 'like', $like);
                        }
                    });
                })
                ->paginate(15);
        });

        return view($this->viewName(), ['rows' => $rows, 'error' => $error] + $this->extraViewData());
    }
}
