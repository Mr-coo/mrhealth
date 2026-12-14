<?php

namespace App\Livewire\Master;

use App\Livewire\Concerns\LoadsPage;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    public function mount(): void
    {
        $this->form = $this->defaults();
    }

    public function updatedQ(): void
    {
        $this->resetPage();
    }

    public function create(): void
    {
        $this->resetErrorBag();
        $this->editingId = null;
        $this->form = $this->defaults();
        $this->showForm = true;
    }

    public function edit(int $id): void
    {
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
        $rules = [];
        foreach ($this->fieldRules($this->editingId) as $field => $rule) {
            $rules['form.'.$field] = $rule;
        }
        $messages = [];
        foreach ($this->fieldMessages() as $key => $text) {
            $messages['form.'.$key] = $text;
        }

        $data = $this->validate($rules, $messages)['form'];

        $this->editingId
            ? $this->model()::findOrFail($this->editingId)->update($data)
            : $this->model()::create($data);

        session()->flash('status', 'Data disimpan.');
        $this->cancel();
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
