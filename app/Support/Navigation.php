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
     * @return array<int, array{label: string, route: string, match: array<int, string>, roles: array<int, string>}>
     */
    public static function all(): array
    {
        return [
            ['label' => 'Dasbor', 'route' => 'dashboard', 'match' => ['dashboard'], 'roles' => []],
            ['label' => 'Pasien', 'route' => 'patients.index', 'match' => ['patients.*'], 'roles' => ['admin', 'pendaftaran', 'dokter', 'perawat']],
            ['label' => 'Pendaftaran', 'route' => 'registration.create', 'match' => ['registration.create'], 'roles' => ['admin', 'pendaftaran']],
            ['label' => 'Antrean', 'route' => 'registration.queue', 'match' => ['registration.queue'], 'roles' => ['admin', 'pendaftaran', 'dokter', 'perawat']],
            ['label' => 'Pemeriksaan', 'route' => 'exam.worklist', 'match' => ['exam.*'], 'roles' => ['admin', 'dokter', 'perawat']],
            ['label' => 'Farmasi', 'route' => 'pharmacy.queue', 'match' => ['pharmacy.*'], 'roles' => ['admin', 'farmasi']],
            ['label' => 'Kasir', 'route' => 'cashier.queue', 'match' => ['cashier.*'], 'roles' => ['admin', 'kasir']],
            // Kasir reaches the settlements through the cashier tab row; akuntansi needs its own entry.
            ['label' => 'Klaim BPJS', 'route' => 'cashier.bpjs-settlements', 'match' => ['cashier.bpjs-settlements'], 'roles' => ['akuntansi']],
            ['label' => 'Akuntansi', 'route' => 'accounting.accounts', 'match' => ['accounting.*'], 'roles' => ['akuntansi']],
            ['label' => 'Integrasi', 'route' => 'integration.overview', 'match' => ['integration.*'], 'roles' => ['admin']],
            ['label' => 'Data Master', 'route' => 'master.medicines', 'match' => ['master.*'], 'roles' => ['admin']],
        ];
    }

    /**
     * Route of the item to highlight for the current request. An item matches its own
     * sub-routes ('master.*'); when two items match, the one with an exact pattern wins
     * (Klaim BPJS inside the cashier.* group).
     *
     * @param  array<int, array{label: string, route: string, match: array<int, string>, roles: array<int, string>}>  $items
     */
    public static function activeRoute(array $items): ?string
    {
        $matches = array_values(array_filter($items, fn (array $item) => request()->routeIs(...$item['match'])));

        foreach ($matches as $item) {
            if (! str_contains(implode('', $item['match']), '*')) {
                return $item['route'];
            }
        }

        return $matches[0]['route'] ?? null;
    }

    /**
     * @return array<int, array{label: string, route: string, match: array<int, string>, roles: array<int, string>}>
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
