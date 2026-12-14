<?php

namespace App\Livewire\Integration;

use App\Enums\IntegrationService;
use App\Livewire\Concerns\LoadsPage;
use App\Models\IntegrationLog;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('components.layouts.app')]
#[Title('Log API')]
class Logs extends Component
{
    use LoadsPage;
    use WithPagination;

    public string $service = '';

    public bool $onlyFailed = false;

    public ?int $selectedId = null;

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasRole('admin'), 403);
    }

    public function mount(): void
    {
        $this->authorizeAdmin();
    }

    public function updatedService(): void
    {
        $this->resetPage();
    }

    public function updatedOnlyFailed(): void
    {
        $this->resetPage();
    }

    public function show(int $id): void
    {
        $this->authorizeAdmin();
        $this->selectedId = $id;
    }

    public function close(): void
    {
        $this->selectedId = null;
    }

    /** Pretty-print JSON; anything that is not JSON is shown as it is. */
    private function pretty(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (! is_array($decoded)) {
                return $value;
            }
            $value = $decoded;
        }

        return (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function render()
    {
        [$logs, $error] = $this->loadPage(fn () => IntegrationLog::query()
            ->when(IntegrationService::tryFrom($this->service), fn ($q, $service) => $q->where('service', $service))
            ->when($this->onlyFailed, fn ($q) => $q->where('ok', false))
            ->latest('id')
            ->paginate(20));

        $selected = null;
        if ($this->selectedId !== null) {
            $log = IntegrationLog::find($this->selectedId);
            if ($log) {
                $selected = ['log' => $log, 'request' => $this->pretty($log->request), 'response' => $log->response === null ? null : $this->pretty($log->response)];
            }
        }

        return view('livewire.integration.logs', ['logs' => $logs, 'error' => $error, 'selected' => $selected, 'services' => IntegrationService::cases()]);
    }
}
