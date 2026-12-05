<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Admin;

use App\Helpers\HoomdossierSession;
use App\Helpers\RoleHelper;
use App\Models\Account;
use App\Models\Building;
use App\Models\Cooperation;
use App\Models\InputSource;
use App\Models\Role;
use App\Models\Scan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\MocksLvbag;
use Tests\TestCase;

final class UserControllerTest extends TestCase
{
    use WithFaker,
        MocksLvbag,
        RefreshDatabase;

    public $seed = true;
    public $seeder = DatabaseSeeder::class;

    private array $address = [
        'postal_code' => '3255MC',
        'number' => '13',
        'extension' => '',
        'street' => 'Boezemweg',
        'city' => 'Oudetonge',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Mail::fake();
        $this->mockLvbagClientAdresUitgebreid($this->address)->createLvbagMock();
    }

    public static function manageableByCoordinatorProvider(): array
    {
        return [
            [RoleHelper::ROLE_RESIDENT],
            [RoleHelper::ROLE_COACH],
            [RoleHelper::ROLE_COORDINATOR],
        ];
    }

    public function test_create_form_does_not_offer_cooperation_admin_role_to_coordinator(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COORDINATOR, $cooperation);

        $cooperationAdminRole = Role::findByName(RoleHelper::ROLE_COOPERATION_ADMIN);
        $coachRole = Role::findByName(RoleHelper::ROLE_COACH);

        $this->get(route('cooperation.admin.users.create', compact('cooperation')))
            ->assertOk()
            ->assertSee('<option value="' . $coachRole->id . '"', false)
            ->assertDontSee('<option value="' . $cooperationAdminRole->id . '"', false);
    }

    public function test_create_form_offers_cooperation_admin_role_to_cooperation_admin(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COOPERATION_ADMIN, $cooperation);

        $cooperationAdminRole = Role::findByName(RoleHelper::ROLE_COOPERATION_ADMIN);

        $this->get(route('cooperation.admin.users.create', compact('cooperation')))
            ->assertOk()
            ->assertSee('<option value="' . $cooperationAdminRole->id . '"', false);
    }

    public function test_coordinator_cannot_create_cooperation_admin(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COORDINATOR, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.users.store', compact('cooperation')),
            $this->formData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertSessionHasErrors('roles.0');

        $this->assertDatabaseMissing('accounts', ['email' => $email]);
    }

    public function test_coordinator_cannot_sneak_cooperation_admin_in_between_allowed_roles(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COORDINATOR, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.users.store', compact('cooperation')),
            $this->formData($email, [RoleHelper::ROLE_RESIDENT, RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertSessionHasErrors('roles.1');

        $this->assertDatabaseMissing('accounts', ['email' => $email]);
    }

    #[DataProvider('manageableByCoordinatorProvider')]
    public function test_coordinator_can_create_user_with_manageable_role(string $roleName): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COORDINATOR, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.users.store', compact('cooperation')),
            $this->formData($email, [$roleName])
        )->assertSessionHasNoErrors()
            ->assertRedirectToRoute('cooperation.admin.users.index', compact('cooperation'));

        $this->assertUserHasRole($email, $cooperation, $roleName);
    }

    public function test_coach_cannot_create_cooperation_admin(): void
    {
        // A coach is not allowed on the user create routes at all; the current-role middleware sends them back.
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COACH, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.users.store', compact('cooperation')),
            $this->formData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertRedirect(url(RoleHelper::getUrlByRoleName(RoleHelper::ROLE_COACH)))
            ->assertSessionHas('warning');

        $this->assertDatabaseMissing('accounts', ['email' => $email]);
    }

    public function test_cooperation_admin_can_create_cooperation_admin(): void
    {
        $cooperation = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_COOPERATION_ADMIN, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.users.store', compact('cooperation')),
            $this->formData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertSessionHasNoErrors()
            ->assertRedirectToRoute('cooperation.admin.users.index', compact('cooperation'));

        $this->assertUserHasRole($email, $cooperation, RoleHelper::ROLE_COOPERATION_ADMIN);
    }

    public function test_super_admin_can_create_cooperation_admin(): void
    {
        $cooperation = Cooperation::factory()->create();
        $cooperationToManage = Cooperation::factory()->create();
        $this->actingAsRole(RoleHelper::ROLE_SUPER_ADMIN, $cooperation);

        $email = $this->faker->unique()->safeEmail();

        $this->post(
            route('cooperation.admin.super-admin.cooperations.cooperation-to-manage.users.store', compact('cooperation', 'cooperationToManage')),
            $this->formData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertSessionHasNoErrors()
            ->assertRedirectToRoute(
                'cooperation.admin.super-admin.cooperations.cooperation-to-manage.users.index',
                compact('cooperation', 'cooperationToManage')
            );

        $this->assertUserHasRole($email, $cooperationToManage, RoleHelper::ROLE_COOPERATION_ADMIN);
    }

    private function formData(string $email, array $roleNames): array
    {
        return [
            'accounts' => ['email' => $email],
            'users' => [
                'first_name' => 'Demo',
                'last_name' => 'Example',
            ],
            'address' => $this->address,
            'roles' => array_map(fn (string $name) => Role::findByName($name)->id, $roleNames),
            'scans' => ['type' => Scan::QUICK],
        ];
    }

    private function assertUserHasRole(string $email, Cooperation $cooperation, string $roleName): void
    {
        $account = Account::where('email', $email)->firstOrFail();
        $user = User::withoutGlobalScopes()
            ->where('account_id', $account->id)
            ->where('cooperation_id', $cooperation->id)
            ->firstOrFail();

        $this->assertTrue($user->hasRole($roleName));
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
