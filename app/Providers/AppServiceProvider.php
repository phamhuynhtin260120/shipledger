<?php

namespace App\Providers;

use App\Carriers\CarrierGateway;
use App\Carriers\GhnGateway;
use App\Enums\Role;
use App\Models\Shop;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CarrierGateway::class, GhnGateway::class);
    }

    public function boot(): void
    {
        $this->defineShopPermissions();
    }

    /** Bảng quyền: việc nào thì vai trò nào được làm. */
    private function defineShopPermissions(): void
    {
        $permissions = [
            'handle-cases' => [Role::Owner, Role::Staff],
            'record-payouts' => [Role::Owner, Role::Staff],
            'confirm-returns' => [Role::Owner, Role::Staff, Role::Warehouse],
            'accept-loss' => [Role::Owner],
            'view-report' => [Role::Owner],
            'manage-shop' => [Role::Owner],
        ];

        foreach ($permissions as $permission => $roles) {
            Gate::define(
                $permission,
                fn (User $user, Shop $shop): bool => in_array($user->roleIn($shop), $roles, true),
            );
        }
    }
}
