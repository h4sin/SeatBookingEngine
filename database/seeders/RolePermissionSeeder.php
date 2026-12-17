<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Luôn xóa cache phân quyền trước khi seed
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $guard = 'web';

        // 1. Tạo toàn bộ Permissions từ Enum
        foreach (PermissionName::cases() as $permission) {
            Permission::findOrCreate($permission->value, $guard);
        }

        // 2. Tạo Roles và gán bộ quyền tương ứng
        $superAdmin = Role::findOrCreate(RoleName::ADMIN->value, $guard);
        $superAdmin->syncPermissions(PermissionName::values());

        $eventManager = Role::findOrCreate(RoleName::MANAGER->value, $guard);
        $eventManager->syncPermissions([
            PermissionName::DASHBOARD_VIEW->value,
            PermissionName::EVENTS_VIEW->value,
            PermissionName::EVENTS_CREATE->value,
            PermissionName::EVENTS_UPDATE->value,
            PermissionName::EVENTS_PUBLISH->value,
            PermissionName::SEATS_GENERATE->value,
            PermissionName::SEATS_BLOCK->value,
            PermissionName::ORDERS_VIEW_ALL->value,
        ]);

        $supportStaff = Role::findOrCreate(RoleName::STAFF->value, $guard);
        $supportStaff->syncPermissions([
            PermissionName::DASHBOARD_VIEW->value,
            PermissionName::EVENTS_VIEW->value,
            PermissionName::ORDERS_VIEW_ALL->value,
            PermissionName::ORDERS_RESOLVE_CONFLICT->value,
            PermissionName::WEBHOOK_LOGS_VIEW->value,
        ]);

        $customer = Role::findOrCreate(RoleName::CUSTOMER->value, $guard);
        $customer->syncPermissions([
            PermissionName::SEATS_HOLD->value,
            PermissionName::ORDERS_CREATE->value,
            PermissionName::TICKETS_VIEW_OWN->value,
        ]);

        // 3. Tạo sẵn tài khoản mẫu phục vụ test & demo CV
        $adminUser = User::firstOrCreate(
            ['email' => 'admin@seatbooking.test'],
            ['name' => 'Super Admin', 'password' => Hash::make('password')]
        );
        $adminUser->syncRoles([RoleName::ADMIN->value]);

        $customerUser = User::firstOrCreate(
            ['email' => 'customer@seatbooking.test'],
            ['name' => 'Demo Customer', 'password' => Hash::make('password')]
        );
        $customerUser->syncRoles([RoleName::CUSTOMER->value]);
    }
}
