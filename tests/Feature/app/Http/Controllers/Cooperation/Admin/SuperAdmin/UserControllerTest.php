<?php

namespace Tests\Feature\app\Http\Controllers\Cooperation\Admin\SuperAdmin;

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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

#[Seed]
#[Seeder(DatabaseSeeder::class)]
final class UserControllerTest extends TestCase
{
    use RefreshDatabase;


    private Cooperation $ownCooperation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        $this->ownCooperation = $this->actAsSuperAdmin();
    }

    public function test_search_with_every_field_from_the_form_filters_on_the_filled_ones(): void
    {
        $match = $this->userWithBuilding('Zoekbaar', 'Persoon', 'Zoekstad', '9999ZZ');
        $other = $this->userWithBuilding('Ander', 'Mens', 'Elders', '1111AA');

        $response = $this->search([
            'user' => ['first_name' => 'Zoekbaar', 'last_name' => '', 'role_id' => ''],
            'account' => ['email' => ''],
            'building' => ['postal_code' => '', 'city' => ''],
        ]);

        $response->assertOk();
        $response->assertSee($match->account->email);
        $response->assertDontSee($other->account->email);
    }

    public function test_search_with_only_some_fields_in_the_url_does_not_crash(): void
    {
        $match = $this->userWithBuilding('Zoekbaar', 'Persoon', 'Zoekstad', '9999ZZ');
        $other = $this->userWithBuilding('Ander', 'Mens', 'Elders', '1111AA');

        $response = $this->search(['building' => ['city' => 'Zoekstad']]);

        $response->assertOk();
        $response->assertSee($match->account->email);
        $response->assertDontSee($other->account->email);

        $response = $this->search(['user' => ['last_name' => 'Persoon']]);

        $response->assertOk();
        $response->assertSee($match->account->email);
        $response->assertDontSee($other->account->email);
    }

    public function test_search_with_malformed_fields_shows_no_users(): void
    {
        $user = $this->userWithBuilding('Zoekbaar', 'Persoon', 'Zoekstad', '9999ZZ');

        foreach ([
            ['user' => 'Zoekbaar'],
            ['user' => ['first_name' => ['Zoekbaar']]],
            ['user' => ['unknown' => 'Zoekbaar']],
        ] as $query) {
            $response = $this->search($query);

            $response->assertOk();
            $response->assertDontSee($user->account->email);
        }
    }

    private function search(array $query): TestResponse
    {
        return $this->get(route('cooperation.admin.super-admin.users.index', [
            'cooperation' => $this->ownCooperation,
            ...$query,
        ]));
    }

    private function userWithBuilding(string $firstName, string $lastName, string $city, string $postalCode): User
    {
        $user = User::factory()->asResident()->create([
            'account_id' => Account::factory()->create()->id,
            'cooperation_id' => Cooperation::factory()->create()->id,
            'first_name' => $firstName,
            'last_name' => $lastName,
        ]);
        Building::factory()->create([
            'user_id' => $user->id,
            'city' => $city,
            'postal_code' => $postalCode,
        ]);

        return $user;
    }

    private function actAsSuperAdmin(): Cooperation
    {
        $cooperation = Cooperation::factory()->create();
        $account = Account::factory()->create();
        $user = User::factory()->create([
            'account_id' => $account->id,
            'cooperation_id' => $cooperation->id,
        ]);
        $user->assignRole(RoleHelper::ROLE_SUPER_ADMIN);
        $building = Building::factory()->create(['user_id' => $user->id]);

        $this->actingAs($account);
        HoomdossierSession::setHoomdossierSessions(
            $building,
            InputSource::master(),
            InputSource::master(),
            Role::findByName(RoleHelper::ROLE_SUPER_ADMIN),
        );
        HoomdossierSession::setCooperation($cooperation);

        return $cooperation;
    }
}
