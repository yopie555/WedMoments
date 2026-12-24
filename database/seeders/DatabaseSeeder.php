<?php

namespace Database\Seeders;

use App\Enums\EventStatus;
use App\Enums\PlanCode;
use App\Enums\TenantRole;
use App\Models\User;
use App\Services\EventService;
use App\Services\TenantProvisioningService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database with baseline platform roles and a demo event.
     */
    public function run(): void
    {
        User::query()->firstOrCreate(
            ['email' => 'admin@wedmoments.test'],
            [
                'name' => 'Platform Super Admin',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_super_admin' => true,
                'status' => 'active',
            ],
        );

        $owner = User::query()->firstOrCreate(
            ['email' => 'owner@wedmoments.test'],
            [
                'name' => 'Ayu & Dimas Studio',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_super_admin' => false,
                'status' => 'active',
            ],
        );

        $staff = User::query()->firstOrCreate(
            ['email' => 'staff@wedmoments.test'],
            [
                'name' => 'Event Moderator Staff',
                'password' => 'password',
                'email_verified_at' => now(),
                'is_super_admin' => false,
                'status' => 'active',
            ],
        );

        if ($owner->ownedTenants()->doesntExist()) {
            $tenant = app(TenantProvisioningService::class)->createForOwner(
                owner: $owner,
                name: 'Lumina Wedding Moments',
                plan: PlanCode::Premium,
                timezone: 'Asia/Jakarta',
            );

            $tenant->members()->syncWithoutDetaching([
                $staff->getKey() => [
                    'role' => TenantRole::EventStaff->value,
                    'permissions' => ['moderate_photos', 'manage_gallery'],
                    'joined_at' => now(),
                ],
            ]);

            app(EventService::class)->create(
                tenant: $tenant,
                actor: $owner,
                data: [
                    'title' => 'Ayu & Dimas Wedding',
                    'slug' => 'ayu-dimas-wedding',
                    'subtitle' => 'Celebrating Love in Jakarta',
                    'venue_name' => 'Glasshouse Jakarta',
                    'event_date' => now()->addWeeks(2)->toDateString(),
                    'timezone' => 'Asia/Jakarta',
                    'status' => EventStatus::Active->value,
                ],
            );
        }
    }
}
