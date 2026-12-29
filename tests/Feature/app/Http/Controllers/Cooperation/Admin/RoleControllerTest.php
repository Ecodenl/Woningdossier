<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Admin;

use Illuminate\Foundation\Testing\Attributes\Seeder;
use Illuminate\Foundation\Testing\Attributes\Seed;
use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Models\Account;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\InputSource;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class RoleControllerTest extends TestCase
{
    use RefreshDatabase;


    public static function rolesThatCannotAssignCooperationAdminProvider(): array
    {
        return [
            [RoleHelper::ROLE_COORDINATOR],
            [RoleHelper::ROLE_COACH],
        ];
    }

    public static function rolesThatCanAssignCooperationAdminProvider(): array
    {
        return [
            [RoleHelper::ROLE_COOPERATION_ADMIN],
            [RoleHelper::ROLE_SUPER_ADMIN],
        ];
    }

    #[DataProvider('rolesThatCannotAssignCooperationAdminProvider')]
    public function test_cooperation_admin_role_cannot_be_assigned_by(string $roleName): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole($roleName, $cooperation);
        $resident = $this->createResident($cooperation);

        $this->post(route('cooperation.admin.roles.assign-role', compact('cooperation')), [
            'user_id' => $resident->id,
            'role_id' => Role::findByName(RoleHelper::ROLE_COOPERATION_ADMIN)->id,
        ])->assertForbidden();

        $this->assertFalse($resident->fresh()->hasRole(RoleHelper::ROLE_COOPERATION_ADMIN));
    }

    #[DataProvider('rolesThatCanAssignCooperationAdminProvider')]
    public function test_cooperation_admin_role_can_be_assigned_by(string $roleName): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole($roleName, $cooperation);
        $resident = $this->createResident($cooperation);

        $this->post(route('cooperation.admin.roles.assign-role', compact('cooperation')), [
            'user_id' => $resident->id,
            'role_id' => Role::findByName(RoleHelper::ROLE_COOPERATION_ADMIN)->id,
        ])->assertRedirect();

        $this->assertTrue($resident->fresh()->hasRole(RoleHelper::ROLE_COOPERATION_ADMIN));
    }

    public function test_super_admin_can_assign_cooperation_admin_role_in_other_cooperation(): void
    {
        $cooperation = Cooperation::factory()->create();
        $otherCooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_SUPER_ADMIN, $cooperation);
        $resident = $this->createResident($otherCooperation);

        $this->post(route('cooperation.admin.roles.assign-role', compact('cooperation')), [
            'user_id' => $resident->id,
            'role_id' => Role::findByName(RoleHelper::ROLE_COOPERATION_ADMIN)->id,
        ])->assertRedirect();

        $this->assertTrue(
            User::withoutGlobalScopes()->find($resident->id)->hasRole(RoleHelper::ROLE_COOPERATION_ADMIN)
        );
    }

    public function test_coordinator_can_still_assign_coach_role(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COORDINATOR, $cooperation);
        $resident = $this->createResident($cooperation);

        $this->post(route('cooperation.admin.roles.assign-role', compact('cooperation')), [
            'user_id' => $resident->id,
            'role_id' => Role::findByName(RoleHelper::ROLE_COACH)->id,
        ])->assertRedirect();

        $this->assertTrue($resident->fresh()->hasRole(RoleHelper::ROLE_COACH));
    }

    private function createResident(Cooperation $cooperation): User
    {
        $resident = User::factory()->asResident()->create([
            'cooperation_id' => $cooperation->id,
            'account_id' => Account::factory()->create()->id,
        ]);
        Building::factory()->create(['user_id' => $resident->id]);

        return $resident;
    }

    private function actingAsRole(string $roleName, Cooperation $cooperation): User
    {
        $account = Account::factory()->create();
        $user = User::factory()->create([
            'cooperation_id' => $cooperation->id,
            'account_id' => $account->id,
        ]);
        $user->assignRole($roleName);
        $building = Building::factory()->create(['user_id' => $user->id]);

        $role = Role::findByName($roleName);
        // Same fallback as the SuccessFullLoginListener uses for roles without an input source (e.g. super-admin).
        $inputSource = $role->inputSource ?? InputSource::resident();

        $this->actingAs($account);
        HoomdossierSession::setHoomdossierSessions($building, $inputSource, $inputSource, $role);
        HoomdossierSession::setCooperation($cooperation);

        return $user;
    }
}
