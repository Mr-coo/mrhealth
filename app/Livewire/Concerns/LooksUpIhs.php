<?php

namespace App\Livewire\Concerns;

use App\Integrations\SatuSehat\Exceptions\SatuSehatException;
use Illuminate\Http\Client\ConnectionException;

/** "Cari IHS" button: runs an IhsLookup search and keeps the message shown under the IHS field. */
trait LooksUpIhs
{
    public ?string $ihsStatus = null;

    public ?string $ihsError = null;

    /** @param  callable(): ?string  $search */
    protected function searchIhs(callable $search): ?string
    {
        $this->resetIhsMessages();

        try {
            $ihs = $search();
        } catch (ConnectionException) {
            $this->ihsError = 'SatuSehat tidak dapat dihubungi. Coba lagi nanti.';

            return null;
        } catch (SatuSehatException $e) {
            $this->ihsError = $e->getMessage();

            return null;
        }

        if ($ihs === null) {
            $this->ihsError = 'NIK belum terdaftar di SatuSehat.';

            return null;
        }

        $this->ihsStatus = 'Nomor IHS ditemukan. Klik Simpan untuk menyimpan perubahan.';

        return $ihs;
    }

    protected function resetIhsMessages(): void
    {
        $this->ihsStatus = null;
        $this->ihsError = null;
    }
}
