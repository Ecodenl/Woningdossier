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
use App\Models\Scan;
use App\Models\ToolQuestion;
use App\Models\User;
use App\Services\CooperationScanService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\MocksLvbag;
use Tests\TestCase;

/**
 * "Gebruiker toevoegen" asks contract type and monument as the registration page does, in a
 * cooperation with SmartTwin. Decision 2026-10-16-smarttwin-registratie-huur-koop-monument (G4b).
 * Also covers which roles the current role may assign.
 */
#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class UserControllerTest extends TestCase
{
    use WithFaker,
        RefreshDatabase,
        MocksLvbag;


    private array $address = [
        'postal_code' => '3255MC',
        'number' => '13',
        'extension' => '',
        'street' => 'Boezemweg',
        'city' => 'Oudetonge',
    ];

    private array $formData;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        Mail::fake();

        $this->formData = [
            'accounts' => ['email' => $this->faker->email()],
            'users' => ['first_name' => 'Demo', 'last_name' => 'Example', 'phone_number' => null],
            'address' => $this->address,
            'roles' => [Role::findByName(RoleHelper::ROLE_RESIDENT)->id],
            'scans' => ['type' => array_key_first(CooperationScanService::translationMap())],
        ];
        $this->mockLvbagClientAdresUitgebreid($this->address)->createLvbagMock();
    }

    public function test_create_page_asks_contract_type_and_monument_with_smart_twin(): void
    {
        $cooperation = $this->smartTwinCooperation();
        $this->actAsCooperationAdmin($cooperation);

        $this->get(route('cooperation.admin.users.create', compact('cooperation')))
            ->assertOk()
            ->assertSee('name="tool_questions[building-contract-type]"', false)
            ->assertSee('name="tool_questions[monument]"', false);
    }

    public function test_create_page_does_not_ask_them_without_smart_twin(): void
    {
        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $this->actAsCooperationAdmin($cooperation);

        $this->get(route('cooperation.admin.users.create', compact('cooperation')))
            ->assertOk()
            ->assertDontSee('tool_questions[building-contract-type]', false)
            ->assertDontSee('tool_questions[monument]', false);
    }

    public function test_store_requires_them_with_smart_twin(): void
    {
        $cooperation = $this->smartTwinCooperation();
        $this->actAsCooperationAdmin($cooperation);

        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasErrors(['tool_questions.building-contract-type', 'tool_questions.monument']);

        $this->formData['tool_questions'] = ['building-contract-type' => 'owned', 'monument' => '4'];
        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasErrors(['tool_questions.building-contract-type', 'tool_questions.monument']);

        $this->assertDatabaseMissing('accounts', ['email' => $this->formData['accounts']['email']]);
    }

    public function test_store_saves_them_for_the_input_source_of_each_role_and_master(): void
    {
        $cooperation = $this->smartTwinCooperation();
        $this->actAsCooperationAdmin($cooperation);
        $this->formData['roles'][] = Role::findByName(RoleHelper::ROLE_COACH)->id;
        $this->formData['tool_questions'] = ['building-contract-type' => 'rented', 'monument' => '2'];

        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $building = Account::where('email', $this->formData['accounts']['email'])->first()
            ->users()->forAllCooperations()->first()->building;
        $contractType = ToolQuestion::findByShort('building-contract-type');

        foreach ([InputSource::resident(), InputSource::coach(), InputSource::master()] as $inputSource) {
            $this->assertDatabaseHas('tool_question_answers', [
                'building_id' => $building->id,
                'input_source_id' => $inputSource->id,
                'tool_question_id' => $contractType->id,
                'answer' => 'rented',
            ]);
            $this->assertDatabaseHas('building_features', [
                'building_id' => $building->id,
                'input_source_id' => $inputSource->id,
                'monument' => 2,
            ]);
        }
    }

    public function test_store_does_not_require_them_without_smart_twin(): void
    {
        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $this->actAsCooperationAdmin($cooperation);

        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertDatabaseHas('accounts', ['email' => $this->formData['accounts']['email']]);
    }

    /**
     * The super admin adds users to the cooperation they manage, which decides, not their own.
     */
    public function test_super_admin_follows_the_cooperation_to_manage(): void
    {
        $cooperationToManage = $this->smartTwinCooperation();
        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $this->actAs($cooperation, RoleHelper::ROLE_SUPER_ADMIN, InputSource::master());
        $parameters = compact('cooperation', 'cooperationToManage');

        $this->get(route('cooperation.admin.super-admin.cooperations.cooperation-to-manage.users.create', $parameters))
            ->assertOk()
            ->assertSee('name="tool_questions[building-contract-type]"', false)
            ->assertSee('name="tool_questions[monument]"', false);

        $this->post(route('cooperation.admin.super-admin.cooperations.cooperation-to-manage.users.store', $parameters), $this->formData)
            ->assertSessionHasErrors(['tool_questions.building-contract-type', 'tool_questions.monument']);
    }

    public function test_store_refuses_an_account_of_another_cooperation(): void
    {
        $otherCooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $existing = $this->actAsCooperationAdmin($otherCooperation);

        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $this->actAsCooperationAdmin($cooperation);
        $this->formData['accounts']['email'] = $existing->account->email;

        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasErrors([
                'accounts.email' => __('validation.custom-rules.account-email.other-cooperation'),
            ]);

        $this->assertFalse($existing->account->fresh()->isAssociatedWith($cooperation));
        Mail::assertNothingSent();
    }

    public function test_store_refuses_an_account_of_the_same_cooperation(): void
    {
        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $admin = $this->actAsCooperationAdmin($cooperation);
        $this->formData['accounts']['email'] = $admin->account->email;

        $this->post(route('cooperation.admin.users.store', compact('cooperation')), $this->formData)
            ->assertSessionHasErrors([
                'accounts.email' => __('validation.custom-rules.account-email.own-cooperation'),
            ]);

        $this->assertCount(1, $admin->account->users()->forAllCooperations()->get());
    }

    /**
     * An existing e-mail address is an error (red) and stops the form; an existing address only a warning.
     */
    public function test_create_page_shows_existing_email_as_error_and_existing_address_as_warning(): void
    {
        $cooperation = Cooperation::factory()->create(['smarttwin_enabled' => false])->fresh();
        $this->actAsCooperationAdmin($cooperation);

        $this->get(route('cooperation.admin.users.create', compact('cooperation')))
            ->assertOk()
            ->assertSee('<p class="text-red w-full text-left mb-2" x-show="alreadyMember" x-cloak>', false)
            ->assertSee('<p class="text-red w-full text-left mb-2" x-show="noBuilding" x-cloak>', false)
            ->assertSee('<p class="text-red w-full text-left mb-2" x-show="emailExists" x-cloak>', false)
            ->assertSee(__('cooperation/admin/users.create.form.already-member'))
            ->assertSee(__('cooperation/admin/users.create.form.e-mail-exists'))
            ->assertSee('x-bind:disabled="submitted || alreadyMember || noBuilding || emailExists"', false)
            ->assertSee('alert alert-warning', false)
            ->assertDontSee('alert alert-info', false);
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
            $this->roleFormData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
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
            $this->roleFormData($email, [RoleHelper::ROLE_RESIDENT, RoleHelper::ROLE_COOPERATION_ADMIN])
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
            $this->roleFormData($email, [$roleName])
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
            $this->roleFormData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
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
            $this->roleFormData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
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
            $this->roleFormData($email, [RoleHelper::ROLE_COOPERATION_ADMIN])
        )->assertSessionHasNoErrors()
            ->assertRedirectToRoute(
                'cooperation.admin.super-admin.cooperations.cooperation-to-manage.users.index',
                compact('cooperation', 'cooperationToManage')
            );

        $this->assertUserHasRole($email, $cooperationToManage, RoleHelper::ROLE_COOPERATION_ADMIN);
    }

    private function smartTwinCooperation(): Cooperation
    {
        config()->set('hoomdossier.services.smarttwin.enabled', true);

        return Cooperation::factory()->create(['smarttwin_enabled' => true])->fresh();
    }

    private function actAsCooperationAdmin(Cooperation $cooperation): User
    {
        return $this->actAs(
            $cooperation,
            RoleHelper::ROLE_COOPERATION_ADMIN,
            InputSource::findByShort(InputSource::COOPERATION_SHORT),
        );
    }

    private function roleFormData(string $email, array $roleNames): array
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
        $role = Role::findByName($roleName);

        // Same fallback as the SuccessFullLoginListener uses for roles without an input source (e.g. super-admin).
        return $this->actAs($cooperation, $roleName, $role->inputSource ?? InputSource::resident());
    }

    private function actAs(Cooperation $cooperation, string $roleName, InputSource $inputSource): User
    {
        $user = User::factory()->create([
            'account_id' => Account::factory()->create()->id,
            'cooperation_id' => $cooperation->id,
        ]);
        $user->assignRole($roleName);
        Building::factory()->create(['user_id' => $user->id]);
        $user->refresh();

        $this->actingAs($user->account);
        HoomdossierSession::setHoomdossierSessions(
            $user->building,
            $inputSource,
            $inputSource,
            Role::findByName($roleName),
        );
        HoomdossierSession::setCooperation($cooperation);

        return $user;
    }
}
