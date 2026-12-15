<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Representative;
use App\Models\Student;
use App\Models\User;
use App\Services\RepresentativeMerger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #641: resolver a mano los representantes repetidos dudosos. */
class RepresentativeReviewTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->campus = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $this->master = User::factory()->create(['role' => 'admin', 'campus_id' => $this->campus->id, 'is_master' => true]);
    }

    private function representative(string $child, array $attributes = []): Representative
    {
        $student = Student::create(['campus_id' => $this->campus->id, 'first_name' => $child, 'last_name' => 'Gil', 'status' => 'active']);
        $representative = Representative::create($attributes + ['campus_id' => $this->campus->id, 'first_name' => 'Marta', 'last_name' => 'Gil', 'email' => 'marta@test.com', 'document_id' => 'V-11.222.333']);
        $representative->students()->attach($student->id);

        return $representative;
    }

    private function parentAccount(): User
    {
        return User::factory()->create(['role' => User::ROLE_REPRESENTATIVE, 'status' => 'active']);
    }

    /** @return array{0: Representative, 1: Representative, 2: User, 3: User} */
    private function twoAccountsGroup(): array
    {
        $accountA = $this->parentAccount();
        $accountB = $this->parentAccount();

        return [
            $this->representative('Ana', ['user_id' => $accountA->id]),
            $this->representative('Luis', ['user_id' => $accountB->id, 'phone' => '0414']),
            $accountA,
            $accountB,
        ];
    }

    public function test_page_is_master_only_and_shows_each_group_side_by_side(): void
    {
        [$a, $b] = $this->twoAccountsGroup();
        AuditLog::create(['user_id' => $a->user_id, 'action' => 'auth.login', 'payload' => []]);

        $admin = User::factory()->create(['role' => 'admin', 'campus_id' => $this->campus->id, 'is_master' => false]);
        $this->actingAs($admin)->get(route('data-health.representatives'))->assertForbidden();

        $this->actingAs($this->master)->get(route('data-health.index'))
            ->assertOk()->assertSee(route('data-health.representatives'));
        $this->actingAs($this->master)->get(route('data-health.representatives'))
            ->assertOk()
            ->assertSee('Tienen cuentas de usuario distintas')
            ->assertSee('Ficha '.$a->id)
            ->assertSee('Ficha '.$b->id)
            ->assertSee('Ana Gil')
            ->assertSee('Luis Gil')
            ->assertSee('Último acceso')
            ->assertSee('Nunca entró');
    }

    public function test_merge_keeps_the_chosen_record_and_deactivates_the_leftover_account(): void
    {
        [$a, $b, $accountA, $accountB] = $this->twoAccountsGroup();
        $key = RepresentativeMerger::keyOf([$a->id, $b->id]);

        $this->actingAs($this->master)->post(route('data-health.representatives.merge'), [
            'key' => $key, 'survivor_id' => $b->id, 'ids' => [$a->id, $b->id],
        ])->assertRedirect(route('data-health.representatives'))->assertSessionHasNoErrors();

        $this->assertNull($a->fresh());
        $survivor = $b->fresh();
        $this->assertSame(2, $survivor->students()->count());
        $this->assertSame($accountB->id, $survivor->user_id);
        $this->assertSame('inactive', $accountA->fresh()->status);
        $this->assertSame('active', $accountB->fresh()->status);
        $audit = AuditLog::query()->where('action', 'representatives.merged')->sole();
        $this->assertSame($this->master->id, $audit->user_id);
        $this->assertSame('data-health.representatives', $audit->payload['via']);
        $this->assertSame([$accountA->id], $audit->payload['deactivated_users']);
        $this->assertSame([], (new RepresentativeMerger)->plan()['review']);
    }

    public function test_merge_rejects_records_outside_the_group_or_a_single_record(): void
    {
        [$a, $b] = $this->twoAccountsGroup();
        $stranger = $this->representative('Eva', ['first_name' => 'Pedro', 'last_name' => 'Rojas', 'email' => 'pedro@test.com', 'document_id' => '99999999']);
        $key = RepresentativeMerger::keyOf([$a->id, $b->id]);

        $this->actingAs($this->master)->post(route('data-health.representatives.merge'), [
            'key' => $key, 'survivor_id' => $a->id, 'ids' => [$a->id, $stranger->id],
        ])->assertSessionHasErrors('ids');
        $this->actingAs($this->master)->post(route('data-health.representatives.merge'), [
            'key' => $key, 'survivor_id' => $a->id, 'ids' => [$a->id],
        ])->assertSessionHasErrors('ids');
        $this->actingAs($this->master)->post(route('data-health.representatives.merge'), [
            'key' => '1-2-3', 'survivor_id' => $a->id, 'ids' => [$a->id, $b->id],
        ])->assertSessionHasErrors('key');

        $this->assertSame(3, Representative::query()->count());
    }

    public function test_merge_does_not_deactivate_accounts_with_other_roles(): void
    {
        $staff = User::factory()->create(['role' => 'admin', 'campus_id' => $this->campus->id, 'status' => 'active']);
        $a = $this->representative('Ana', ['user_id' => $this->parentAccount()->id]);
        $b = $this->representative('Luis', ['user_id' => $staff->id]);

        $this->actingAs($this->master)->post(route('data-health.representatives.merge'), [
            'key' => RepresentativeMerger::keyOf([$a->id, $b->id]), 'survivor_id' => $a->id, 'ids' => [$a->id, $b->id],
        ])->assertSessionHasNoErrors();

        $this->assertNull($b->fresh());
        $this->assertSame('active', $staff->fresh()->status);
    }

    public function test_dismissed_group_stops_appearing_and_nothing_is_merged(): void
    {
        $a = $this->representative('Ana');
        $b = $this->representative('Eva', ['first_name' => 'Jose', 'last_name' => 'Rojas', 'email' => null]);
        $review = (new RepresentativeMerger)->plan()['review'];
        $this->assertCount(1, $review);
        $this->assertSame('Misma cédula con nombres distintos', $review[0]['reason']);

        $this->actingAs($this->master)->post(route('data-health.representatives.dismiss'), ['key' => $review[0]['key']])
            ->assertRedirect(route('data-health.representatives'));

        $this->assertSame([], (new RepresentativeMerger)->plan()['review']);
        $this->assertNotNull($a->fresh());
        $this->assertNotNull($b->fresh());
        $this->assertSame(1, AuditLog::query()->where('action', 'representatives.not_duplicate')->count());
        $this->actingAs($this->master)->get(route('data-health.representatives'))->assertOk()->assertSee('No hay representantes por revisar.');
    }
}
