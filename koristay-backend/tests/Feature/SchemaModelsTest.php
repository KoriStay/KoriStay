<?php

use App\Models\Amenity;
use App\Models\Booking;
use App\Models\BookingGuest;
use App\Models\CalendarEvent;
use App\Models\CalendarFeed;
use App\Models\ChannelConnection;
use App\Models\ChannelReservation;
use App\Models\CommissionRate;
use App\Models\Concern\BelongsToTenant;
use App\Models\HousekeepingStatus;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\PaymentWebhook;
use App\Models\PlatformFee;
use App\Models\Review;
use App\Models\ReviewReport;
use App\Models\Scopes\TenantScope;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\UnitOccupancy;
use App\Models\User;
use App\Models\WebsiteDomain;
use App\Support\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->other = Tenant::create(['name' => 'Villa B', 'slug' => 'villa-b']);
    app(TenantContext::class)->setTenant($this->other);
    $this->otherUnit = Unit::create(['name' => 'Unit B', 'slug' => 'unit-b', 'base_price' => 100000]);

    $this->tenant = Tenant::create(['name' => 'Villa A', 'slug' => 'villa-a']);
    app(TenantContext::class)->setTenant($this->tenant);
    $this->unit = Unit::create(['name' => 'Unit A', 'slug' => 'unit-a', 'base_price' => 100000]);
});

/** @return list<Model> */
function schemaModels(): array
{
    $classes = array_map(fn (string $file) => 'App\\Models\\'.basename($file, '.php'), glob(app_path('Models/*.php')));

    return array_map(fn (string $class) => new $class, $classes);
}

/** @template T of Model @param class-string<T> $class @return T */
function schemaRow(string $class, array $values): Model
{
    return tap(new $class, fn (Model $model) => $model->forceFill($values)->save());
}

function schemaBooking(Unit $unit, string $from = '2027-01-10', string $until = '2027-01-12'): Booking
{
    $booking = new Booking(['unit_id' => $unit->id, 'guest_name' => 'Tamu', 'guest_email' => 'tamu@example.com', 'check_in' => $from, 'check_out' => $until, 'guests' => 2]);
    $booking->total_price = 200000;
    $booking->save();

    return $booking;
}

function schemaPayment(Booking $booking): Payment
{
    return schemaRow(Payment::class, ['booking_id' => $booking->id, 'gateway' => 'test', 'amount' => 200000]);
}

function schemaFeed(Unit $unit): CalendarFeed
{
    return schemaRow(CalendarFeed::class, ['unit_id' => $unit->id, 'channel' => 'airbnb', 'url' => 'https://calendar.example.com/a.ics', 'token' => 'secret-token-'.$unit->id]);
}

it('scopes every model of a table with a workspace, and never lets a request choose the workspace', function () {
    foreach (schemaModels() as $model) {
        $columns = Schema::getColumnListing($model->getTable());
        expect($columns)->not->toBeEmpty($model::class)
            ->and(in_array(BelongsToTenant::class, class_uses_recursive($model), true))->toBe(in_array('tenant_id', $columns, true), $model::class)
            ->and($model->getFillable())->not->toContain('tenant_id');
        foreach (array_diff(array_keys($model->getCasts()), [$model->getKeyName()]) as $column) {
            expect($columns)->toContain($column);
        }
    }
});

it('follows every relation through columns that exist', function () {
    $count = 0;
    foreach (schemaModels() as $model) {
        foreach ((new ReflectionClass($model))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $type = $method->getReturnType();
            if (! $type instanceof ReflectionNamedType || ! is_subclass_of($type->getName(), Relation::class) || $method->getNumberOfParameters() > 0
                || ! str_starts_with($method->getDeclaringClass()->getName(), 'App\\') || $type->getName() === MorphTo::class) {
                continue;
            }
            $model->newQuery()->has($method->getName())->count();
            $count++;
        }
    }
    expect($count)->toBeGreaterThan(100);
});

it('accepts the same values in every enum and its database check', function () {
    $pgsql = DB::getDriverName() === 'pgsql';
    $checked = 0;
    foreach (schemaModels() as $model) {
        $table = $model->getTable();
        foreach ($model->getCasts() as $column => $cast) {
            if (! enum_exists($cast)) {
                continue;
            }
            $rule = $pgsql
                ? DB::table('pg_constraint')->where('conname', "{$table}_{$column}_check")->selectRaw('pg_get_constraintdef(oid) as rule')->value('rule')
                : (preg_match("/check \\(\"{$column}\" in \\(([^)]*)\\)\\)/", DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql'), $match) ? $match[1] : null);
            if ($rule === null) {
                // Columns from before the rule. SQLite cannot add a check to an existing table.
                expect($pgsql ? ['website_domains.failure'] : ['bookings.status', 'bookings.source', 'payments.status', 'tenants.plan', 'website_domains.failure'])->toContain("{$table}.{$column}");

                continue;
            }
            preg_match_all("/'([^']+)'/", $rule, $allowed);
            expect($allowed[1])->toEqualCanonicalizing(array_column($cast::cases(), 'value'), "{$table}.{$column}");
            $checked++;
        }
    }
    expect($checked)->toBeGreaterThan(20);
});

it('compares the workspace in every reference between tables of a workspace', function () {
    $loose = [];
    foreach (Schema::getTables(DB::getDriverName() === 'pgsql' ? 'public' : null) as ['name' => $table]) {
        if (! Schema::hasColumn($table, 'tenant_id')) {
            continue;
        }
        foreach (Schema::getForeignKeys($table) as $key) {
            if (! in_array('tenant_id', $key['columns'], true) && Schema::hasColumn($key['foreign_table'], 'tenant_id')) {
                $loose[] = $table.'.'.implode(',', $key['columns']);
            }
        }
    }
    // A standard amenity has no workspace to compare. The proof of a payment is older than this rule.
    expect($loose)->toEqualCanonicalizing(['payments.transfer_proof_id', 'property_amenities.amenity_id', 'unit_amenities.amenity_id']);
});

it('refuses rows that point into another workspace', function (Closure $write) {
    app(TenantContext::class)->setTenant($this->other);
    $theirs = ['unit' => $this->otherUnit, 'booking' => schemaBooking($this->otherUnit), 'feed' => schemaFeed($this->otherUnit)];
    $theirs['payment'] = schemaPayment($theirs['booking']);
    app(TenantContext::class)->setTenant($this->tenant);

    expect(fn () => $write($theirs, $this->unit))->toThrow(QueryException::class);
})->with([
    'calendar feed' => [fn (array $theirs) => schemaFeed($theirs['unit'])],
    'calendar event' => [fn (array $theirs) => schemaRow(CalendarEvent::class, ['calendar_feed_id' => $theirs['feed']->id, 'uid' => 'a', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-03'])],
    'platform fee' => [fn (array $theirs) => schemaRow(PlatformFee::class, ['payment_id' => $theirs['payment']->id, 'kind' => 'marketplace', 'rate' => 10, 'base_amount' => 100, 'amount' => 10])],
    'guest' => [fn (array $theirs) => schemaRow(BookingGuest::class, ['booking_id' => $theirs['booking']->id, 'name' => 'Tamu'])],
    'review' => [fn (array $theirs, Unit $ours) => schemaRow(Review::class, ['booking_id' => $theirs['booking']->id, 'unit_id' => $ours->id, 'token_hash' => 'a'])],
]);

it('encrypts passport numbers and calendar addresses and leaves them out of output', function () {
    $guest = schemaRow(BookingGuest::class, ['booking_id' => schemaBooking($this->unit)->id, 'name' => 'Tamu', 'passport_number' => 'X0000000', 'passport_path' => 'passports/a.jpg']);
    $feed = schemaFeed($this->unit);

    expect(DB::table('booking_guests')->value('passport_number'))->not->toContain('X0000000')
        ->and($guest->fresh()->passport_number)->toBe('X0000000')
        ->and($guest->fresh()->toArray())->not->toHaveKeys(['passport_number', 'passport_path'])
        ->and(DB::table('calendar_feeds')->value('url'))->not->toContain('example.com')
        ->and($feed->fresh()->url)->toBe('https://calendar.example.com/a.ics')
        ->and($feed->fresh()->toArray())->not->toHaveKeys(['url', 'token']);
});

it('shows the standard amenities of a unit, but lists only its own workspace by default', function () {
    // Platform rows are written without a workspace.
    app()->forgetInstance(TenantContext::class);
    $pool = Amenity::withoutGlobalScope(TenantScope::class)->where('key', 'private_pool')->sole();
    schemaRow(CommissionRate::class, ['percent' => 10, 'starts_at' => now(), 'created_by' => User::factory()->create()->id]);
    app(TenantContext::class)->setTenant($this->tenant);
    $own = schemaRow(Amenity::class, ['level' => 'unit', 'name_id' => 'Sepeda']);
    $this->unit->amenityList()->attach([$pool->id, $own->id], ['tenant_id' => $this->tenant->id]);

    expect($pool->tenant_id)->toBeNull()
        ->and($this->unit->amenityList()->pluck('name_id')->all())->toBe(['Kolam pribadi', 'Sepeda'])
        ->and(Amenity::pluck('name_id')->all())->toBe(['Sepeda'])
        ->and(CommissionRate::count())->toBe(0)
        ->and(CommissionRate::withoutGlobalScope(TenantScope::class)->sole()->percent)->toBe('10.00');
});

it('deletes the calendar and care of a unit with it, but keeps a booking with a review', function () {
    $feed = schemaFeed($this->unit);
    $event = schemaRow(CalendarEvent::class, ['calendar_feed_id' => $feed->id, 'uid' => 'a', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-03']);
    schemaRow(UnitOccupancy::class, ['unit_id' => $this->unit->id, 'kind' => 'external', 'calendar_event_id' => $event->id, 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-03']);
    schemaRow(HousekeepingStatus::class, ['unit_id' => $this->unit->id, 'status' => 'dirty']);
    $this->unit->delete();
    expect(CalendarFeed::count() + CalendarEvent::count() + UnitOccupancy::count() + HousekeepingStatus::count())->toBe(0);

    $unit = Unit::create(['name' => 'Unit C', 'slug' => 'unit-c', 'base_price' => 100000]);
    $booking = schemaBooking($unit);
    schemaRow(Review::class, ['booking_id' => $booking->id, 'unit_id' => $unit->id, 'token_hash' => 'a']);
    expect(fn () => $booking->delete())->toThrow(QueryException::class);
});

it('keeps one of each where a second would be a mistake', function (Closure $write) {
    $write($this->tenant, $this->unit, 1);

    expect(fn () => $write($this->tenant, $this->unit, 2))->toThrow(QueryException::class);
})->with([
    'running subscription' => [fn () => schemaRow(Subscription::class, ['plan' => 'starter', 'status' => 'active', 'starts_on' => '2027-01-01'])],
    'connection with a booking site' => [fn (Tenant $tenant, Unit $unit, int $turn) => schemaRow(CalendarFeed::class, ['unit_id' => $unit->id, 'channel' => 'agoda', 'token' => "t{$turn}"])],
    'primary domain' => [fn (Tenant $tenant, Unit $unit, int $turn) => schemaRow(WebsiteDomain::class, ['host' => "{$turn}.example.com", 'www' => $turn === 2, 'token' => 'a', 'status' => 'active', 'is_primary' => true])],
    'open report of a review' => [function (Tenant $tenant, Unit $unit) {
        $review = Review::first() ?? schemaRow(Review::class, ['booking_id' => schemaBooking($unit)->id, 'unit_id' => $unit->id, 'token_hash' => 'a']);
        schemaRow(ReviewReport::class, ['review_id' => $review->id, 'reason' => 'spam', 'reported_by' => User::factory()->create()->id]);
    }],
    'gateway notice' => [function () {
        $account = PaymentAccount::first() ?? schemaRow(PaymentAccount::class, ['provider' => 'test', 'external_id' => 'acc']);
        schemaRow(PaymentWebhook::class, ['account_id' => $account->id, 'external_id' => 'evt', 'payload' => ['a' => 1], 'received_at' => now()]);
    }],
    'reservation from a channel' => [function () {
        $connection = ChannelConnection::first() ?? schemaRow(ChannelConnection::class, ['provider' => 'test', 'external_id' => 'acc']);
        schemaRow(ChannelReservation::class, ['connection_id' => $connection->id, 'external_id' => 'res', 'channel' => 'agoda', 'payment_model' => 'ota_collect', 'payload' => []]);
    }],
]);

it('refuses amounts, dates and reviews that cannot be right', function (Closure $write) {
    expect(fn () => $write($this->unit))->toThrow(QueryException::class);
})->with([
    'refunds more than the fee' => [fn (Unit $unit) => schemaRow(PlatformFee::class, ['payment_id' => schemaPayment(schemaBooking($unit))->id, 'kind' => 'free_plan', 'rate' => 5, 'base_amount' => 100, 'amount' => 5, 'refunded_amount' => 6])],
    'commission above 100 percent' => [fn () => schemaRow(CommissionRate::class, ['percent' => 101, 'starts_at' => now(), 'created_by' => User::factory()->create()->id])],
    'event that ends as it starts' => [fn (Unit $unit) => schemaRow(CalendarEvent::class, ['calendar_feed_id' => schemaFeed($unit)->id, 'uid' => 'a', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-01'])],
    'handled event without a conflict' => [fn (Unit $unit) => schemaRow(CalendarEvent::class, ['calendar_feed_id' => schemaFeed($unit)->id, 'uid' => 'a', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-02', 'handled_at' => now()])],
    'closed night without its event' => [fn (Unit $unit) => schemaRow(UnitOccupancy::class, ['unit_id' => $unit->id, 'kind' => 'external', 'starts_on' => '2027-02-01', 'ends_on' => '2027-02-02'])],
    'six stars' => [fn (Unit $unit) => schemaRow(Review::class, ['booking_id' => schemaBooking($unit)->id, 'unit_id' => $unit->id, 'token_hash' => 'a', 'rating' => 6])],
    'sent without a rating' => [fn (Unit $unit) => schemaRow(Review::class, ['booking_id' => schemaBooking($unit)->id, 'unit_id' => $unit->id, 'token_hash' => 'a', 'submitted_at' => now()])],
    'own amenity with a key' => [fn () => schemaRow(Amenity::class, ['level' => 'unit', 'name_id' => 'Sepeda', 'key' => 'bicycle'])],
    'standard amenity without a key' => [fn () => DB::table('amenities')->insert(['ulid' => (string) Str::ulid(), 'level' => 'unit', 'name_id' => 'Sepeda'])],
])->skip(fn () => DB::getDriverName() !== 'pgsql', 'Only Postgres has these checks.');
