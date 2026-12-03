<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\BaggageItem;
use App\Models\Flight;
use App\Models\Passenger;
use App\Models\ScreeningGate;
use App\Models\ScreeningLog;
use App\Services\PassengerService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class OperationalPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_authenticated_users_can_view_baggage_items(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('baggage-items.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('baggage-items/index')
                ->has('baggageItems')
                ->has('passengers')
                ->has('flights'));
    }

    public function test_authenticated_users_can_view_screening_logs(): void
    {
        $passenger = Passenger::create([
            'passenger_passport' => 'P-SCREEN-123',
            'passenger_name' => 'Screening Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP-SCREEN']);
        $baggage = BaggageItem::create([
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => 'BAG-SCREEN',
            'bag_weight_kg' => 12,
        ]);

        $this->actingAs(User::factory()->create())
            ->get(route('screening-logs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('screening-logs/index')
                ->has('screeningLogs')
                ->where('screeningLogs.data', [])
                ->has('baggageItems', 1)
                ->where('baggageItems.0.id', $baggage->id)
                ->where('baggageItems.0.passenger.passenger_name', 'Screening Passenger')
                ->missing('baggageItems.0.passenger.passenger_passport')
                ->has('screeningGates'));
    }

    public function test_authenticated_users_can_manage_reference_records_needed_for_screening(): void
    {
        $this->actingAs(User::factory()->create());
        $passenger = Passenger::create([
            'passenger_passport' => 'P-REF-123',
            'passenger_name' => 'Reference Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP-REF']);
        $baggage = BaggageItem::create([
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => 'BAG-REF',
            'bag_weight_kg' => 12,
        ]);
        $gate = ScreeningGate::create(['gate_code' => 'GATE-REF']);
        ScreeningLog::create([
            'baggage_item_id' => $baggage->id,
            'screening_gate_id' => $gate->id,
            'screener_officer' => 'Officer',
            'screening_result' => 'Passed',
            'clearance_status' => 'Pending',
        ]);

        $this->get(route('passengers.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('passengers/index')
                ->where('records.0.id', $passenger->id)
                ->where('records.0.passenger_passport', 'P-REF-123')
                ->where('records.0.baggage_items_count', 1));
        $this->get(route('flights.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('flights/index')
                ->where('records.0.id', $flight->id)
                ->where('records.0.flight_code', 'AP-REF')
                ->where('records.0.baggage_items_count', 1));
        $this->get(route('screening-gates.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('screening-gates/index')
                ->where('records.0.id', $gate->id)
                ->where('records.0.gate_code', 'GATE-REF')
                ->where('records.0.screening_logs_count', 1));
    }

    public function test_baggage_items_use_requests_services_and_models_for_create_and_update(): void
    {
        $this->actingAs(User::factory()->create());
        $passenger = Passenger::create([
            'passenger_passport' => 'P-123',
            'passenger_name' => 'Test Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP123']);

        $this->post(route('baggage-items.store'), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => ' 00123 ',
            'bag_weight_kg' => 32.01,
        ])->assertRedirect(route('baggage-items.index'));

        $baggage = BaggageItem::where('bag_tag_number', '00123')->firstOrFail();
        $this->assertTrue($baggage->heavy_cargo);
        $this->assertFalse(Schema::hasColumn('baggage_items', 'heavy_cargo'));

        $this->put(route('baggage-items.update', $baggage), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => '00456',
            'bag_weight_kg' => 32,
        ])->assertRedirect(route('baggage-items.index'));

        $this->assertDatabaseHas('baggage_items', [
            'id' => $baggage->id,
            'bag_tag_number' => '00456',
        ]);
        $this->assertFalse($baggage->fresh()->heavy_cargo);

        $this->put(route('baggage-items.update', $baggage), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => '45A6',
            'bag_weight_kg' => 32,
        ])->assertSessionHasErrors('bag_tag_number');

        $this->get(route('baggage-items.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('baggageItems.0.bag_tag_number', '00456')
                ->where('baggageItems.0.passenger.passenger_name', 'Test Passenger')
                ->where('baggageItems.0.flight.flight_code', 'AP123')
                ->missing('baggageItems.0.screening_logs'));
    }

    public function test_passenger_and_screening_gate_requests_accept_valid_string_codes(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('passengers.store'), [
            'passenger_passport' => '987654321012',
            'passenger_name' => 'Test Passenger',
        ])->assertRedirect(route('passengers.index'));

        $passenger = Passenger::where('passenger_passport', '987654321012')->firstOrFail();

        $this->put(route('passengers.update', $passenger), [
            'passenger_passport' => '987654321012',
            'passenger_name' => 'Updated Passenger',
        ])->assertRedirect(route('passengers.index'));

        $this->post(route('screening-gates.store'), [
            'gate_code' => 'GATE-A1',
        ])->assertRedirect(route('screening-gates.index'));

        $gate = ScreeningGate::where('gate_code', 'GATE-A1')->firstOrFail();

        $this->put(route('screening-gates.update', $gate), [
            'gate_code' => 'GATE-A1',
        ])->assertRedirect(route('screening-gates.index'));

        $this->assertDatabaseHas('passengers', [
            'id' => $passenger->id,
            'passenger_name' => 'Updated Passenger',
        ]);
        $this->assertDatabaseHas('screening_gates', [
            'id' => $gate->id,
            'gate_code' => 'GATE-A1',
        ]);
    }

    public function test_flight_codes_combine_airline_code_and_flight_number(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post(route('flights.store'), [
            'flight_code' => 'pr 102',
        ])->assertRedirect(route('flights.index'));

        $flight = Flight::where('flight_code', 'PR 102')->firstOrFail();

        $this->post(route('flights.store'), [
            'flight_code' => 'PR 102',
        ])->assertSessionHasErrors('flight_code');

        $this->post(route('flights.store'), [
            'flight_code' => 'PR102',
        ])->assertSessionHasErrors('flight_code');

        $this->put(route('flights.update', $flight), [
            'flight_code' => '5j 321',
        ])->assertRedirect(route('flights.index'));

        $this->assertDatabaseHas('flights', [
            'id' => $flight->id,
            'flight_code' => '5J 321',
        ]);

        $legacyFlight = Flight::create(['flight_code' => '01']);

        $this->put(route('flights.update', $legacyFlight), [
            'flight_code' => '01',
        ])->assertRedirect(route('flights.index'));
    }

    public function test_delete_actions_remove_records_and_their_dependents(): void
    {
        $this->actingAs(User::factory()->create());

        [$passenger, $flight, $gate, $baggage, $log] = $this->createOperationalRecords('LOG');
        $this->delete(route('screening-logs.destroy', $log))
            ->assertRedirect(route('screening-logs.index'));
        $this->assertDatabaseMissing('screening_logs', ['id' => $log->id]);

        [$passenger, $flight, $gate, $baggage, $log] = $this->createOperationalRecords('BAG');
        $this->delete(route('baggage-items.destroy', $baggage))
            ->assertRedirect(route('baggage-items.index'));
        $this->assertDatabaseMissing('baggage_items', ['id' => $baggage->id]);
        $this->assertDatabaseMissing('screening_logs', ['id' => $log->id]);
        $this->assertDatabaseHas('passengers', ['id' => $passenger->id]);
        $this->assertDatabaseHas('flights', ['id' => $flight->id]);

        [$passenger, $flight, $gate, $baggage, $log] = $this->createOperationalRecords('PASSENGER');
        $this->delete(route('passengers.destroy', $passenger))
            ->assertRedirect(route('passengers.index'));
        $this->assertDatabaseMissing('baggage_items', ['id' => $baggage->id]);
        $this->assertDatabaseMissing('screening_logs', ['id' => $log->id]);

        [$passenger, $flight, $gate, $baggage, $log] = $this->createOperationalRecords('FLIGHT');
        $this->delete(route('flights.destroy', $flight))
            ->assertRedirect(route('flights.index'));
        $this->assertDatabaseMissing('baggage_items', ['id' => $baggage->id]);
        $this->assertDatabaseMissing('screening_logs', ['id' => $log->id]);

        [$passenger, $flight, $gate, $baggage, $log] = $this->createOperationalRecords('GATE');
        $this->delete(route('screening-gates.destroy', $gate))
            ->assertRedirect(route('screening-gates.index'));
        $this->assertDatabaseMissing('screening_logs', ['id' => $log->id]);
        $this->assertDatabaseHas('baggage_items', ['id' => $baggage->id]);
    }

    private function createOperationalRecords(string $suffix): array
    {
        $passenger = Passenger::create([
            'passenger_passport' => 'P-'.$suffix,
            'passenger_name' => 'Delete Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP-'.$suffix]);
        $gate = ScreeningGate::create(['gate_code' => 'GATE-'.$suffix]);
        $baggage = BaggageItem::create([
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => 'BAG-'.$suffix,
            'bag_weight_kg' => 10,
        ]);
        $log = ScreeningLog::create([
            'baggage_item_id' => $baggage->id,
            'screening_gate_id' => $gate->id,
            'screener_officer' => 'Officer',
            'screening_result' => 'Passed',
            'clearance_status' => 'Pending',
        ]);

        return [$passenger, $flight, $gate, $baggage, $log];
    }

    public function test_baggage_tags_are_normalized_before_duplicate_validation(): void
    {
        $this->actingAs(User::factory()->create());
        $passenger = Passenger::create([
            'passenger_passport' => 'P-789',
            'passenger_name' => 'Tag Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP789']);
        BaggageItem::create([
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => '00123',
            'bag_weight_kg' => 12,
        ]);

        $this->post(route('baggage-items.store'), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => ' 00123 ',
            'bag_weight_kg' => 12,
        ])->assertSessionHasErrors('bag_tag_number');

        $this->post(route('baggage-items.store'), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => '12-3',
            'bag_weight_kg' => 12,
        ])->assertSessionHasErrors('bag_tag_number');

        $this->post(route('baggage-items.store'), [
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => ['123'],
            'bag_weight_kg' => 12,
        ])->assertSessionHasErrors('bag_tag_number');
    }

    public function test_passenger_service_stores_passport_numbers_in_uppercase(): void
    {
        $passenger = app(PassengerService::class)->create([
            'passenger_passport' => ' p-lower ',
            'passenger_name' => 'Existing Passenger',
        ]);

        $this->assertSame('P-LOWER', $passenger->passenger_passport);
    }

    public function test_screening_requests_and_service_enforce_failed_clearance_rules(): void
    {
        $this->actingAs(User::factory()->create());
        $passenger = Passenger::create([
            'passenger_passport' => 'P-456',
            'passenger_name' => 'Screening Passenger',
        ]);
        $flight = Flight::create(['flight_code' => 'AP456']);
        $baggage = BaggageItem::create([
            'passenger_id' => $passenger->id,
            'flight_id' => $flight->id,
            'bag_tag_number' => 'BAG-789',
            'bag_weight_kg' => 12,
        ]);
        $gate = ScreeningGate::create(['gate_code' => 'GATE-1']);
        $data = [
            'baggage_item_id' => $baggage->id,
            'screening_gate_id' => $gate->id,
            'screener_officer' => ' Officer A ',
            'screening_result' => 'Failed',
            'clearance_status' => 'Cleared',
        ];

        $this->post(route('screening-logs.store'), $data)
            ->assertSessionHasErrors('flagged_reason');

        $this->post(route('screening-logs.store'), [
            ...$data,
            'flagged_reason' => 'Prohibited item found',
        ])->assertRedirect(route('screening-logs.index'));

        $log = ScreeningLog::firstOrFail();
        $this->assertSame('Officer A', $log->screener_officer);
        $this->assertSame('Held', $log->clearance_status);

        $this->put(route('screening-logs.update', $log), [
            ...$data,
            'flagged_reason' => '',
        ])->assertSessionHasErrors('flagged_reason');

        $this->put(route('screening-logs.update', $log), [
            ...$data,
            'screening_result' => 'Passed',
            'flagged_reason' => '',
            'clearance_status' => 'Pending',
        ])->assertRedirect(route('screening-logs.index'));

        $this->assertDatabaseHas('screening_logs', [
            'id' => $log->id,
            'screening_result' => 'Passed',
            'flagged_reason' => null,
            'clearance_status' => 'Pending',
        ]);
    }
}
