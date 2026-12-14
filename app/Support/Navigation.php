<?php

namespace App\Support;

use App\Models\User;

class Navigation
{
    public const ROLES = ['admin', 'pendaftaran', 'dokter', 'perawat', 'farmasi', 'kasir', 'akuntansi'];

    /**
     * Every sidebar item, defined once. An empty roles list means every role.
     * Later tasks add an item only when its route exists.
     *
     * @return array<int, array{label: string, route: string, roles: array<int, string>}>
     */
    public static function all(): array
    {
        return [
            ['label' => 'Dasbor', 'route' => 'dashboard', 'roles' => []],
            ['label' => 'Pasien', 'route' => 'patients.index', 'roles' => ['admin', 'pendaftaran', 'dokter', 'perawat']],
            ['label' => 'Pendaftaran', 'route' => 'registration.create', 'roles' => ['admin', 'pendaftaran']],
            ['label' => 'Antrean', 'route' => 'registration.queue', 'roles' => ['admin', 'pendaftaran', 'dokter', 'perawat']],
            ['label' => 'Pemeriksaan', 'route' => 'exam.worklist', 'roles' => ['admin', 'dokter', 'perawat']],
            ['label' => 'Farmasi', 'route' => 'pharmacy.queue', 'roles' => ['admin', 'farmasi']],
            ['label' => 'Kasir', 'route' => 'cashier.queue', 'roles' => ['admin', 'kasir']],
            // Kasir reaches the settlements through the cashier tab row; akuntansi needs its own entry.
            ['label' => 'Klaim BPJS', 'route' => 'cashier.bpjs-settlements', 'roles' => ['akuntansi']],
            ['label' => 'Akuntansi', 'route' => 'accounting.accounts', 'roles' => ['akuntansi']],
            ['label' => 'Integrasi', 'route' => 'integration.overview', 'roles' => ['admin']],
            ['label' => 'Data Master', 'route' => 'master.medicines', 'roles' => ['admin']],
        ];
    }

    /**
     * @return array<int, array{label: string, route: string, roles: array<int, string>}>
     */
    public static function itemsFor(User $user): array
    {
        $isAdmin = $user->hasRole('admin');

        return array_values(array_filter(
            self::all(),
            fn (array $item) => $isAdmin
                || $item['roles'] === []
                || $user->hasAnyRole($item['roles']),
        ));
    }
}
