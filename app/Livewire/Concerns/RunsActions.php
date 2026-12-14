<?php

namespace App\Livewire\Concerns;

use App\Accounting\Exceptions\AccountingException;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

trait RunsActions
{
    /**
     * Run a business action. A broken rule (validation, accounting, a lost race on a unique
     * index) becomes an error message on the page instead of a 500.
     */
    protected function attempt(Closure $action, string $errorKey): bool
    {
        try {
            $action();

            return true;
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError($field, $message);
                }
            }
        } catch (AccountingException $e) {
            $this->addError($errorKey, $e->getMessage());
        } catch (UniqueConstraintViolationException) {
            $this->addError($errorKey, 'Data sedang diproses pengguna lain. Muat ulang halaman lalu coba lagi.');
        }

        return false;
    }
}
