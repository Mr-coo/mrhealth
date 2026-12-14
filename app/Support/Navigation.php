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
