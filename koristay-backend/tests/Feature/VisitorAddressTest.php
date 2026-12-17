<?php

use App\Models\Tenant;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->travelTo('2026-12-01 03:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'villa-pagi']);
    $this->unit = Unit::factory()->for($this->tenant)->create(['max_guests' => 4]);
    Route::middleware('api')->get('/api/test-address', fn () => ['ip' => request()->ip(), 'host' => request()->getHost()]);
});

function bookAs(?string $forwarded, string $server = '127.0.0.1', string $tenant = 'villa-pagi'): TestResponse
{
    static $day = 0;
    $day++;

    return test()->withServerVariables(['REMOTE_ADDR' => $server])->postJson('/api/public/bookings', [
        'unit_id' => Unit::withoutGlobalScopes()->whereHas('tenant', fn ($query) => $query->where('slug', $tenant))->value('id'),
        'check_in' => now()->addDays($day)->toDateString(), 'check_out' => now()->addDays($day + 1)->toDateString(),
        'guests' => 1, 'guest_name' => 'Tamu', 'guest_email' => "tamu{$day}@example.com", 'guest_phone' => '+6281234567890',
    ], array_filter(['X-Tenant' => $tenant, 'X-Forwarded-For' => $forwarded]));
}

it('believes only the listed servers about the visitor address', function (string $server, string $forwarded, string $expected) {
    $this->withServerVariables(['REMOTE_ADDR' => $server])
        ->getJson('/api/test-address', ['X-Forwarded-For' => $forwarded, 'X-Forwarded-Host' => 'evil.example'])
        ->assertOk()->assertJsonPath('ip', $expected)->assertJsonPath('host', 'localhost');
})->with([
    'from the Nuxt server' => ['127.0.0.1', '203.0.113.7', '203.0.113.7'],
    'visitor wrote an entry before the proxy' => ['127.0.0.1', '1.2.3.4, 203.0.113.7', '203.0.113.7'],
    'sent straight to the API' => ['198.51.100.9', '203.0.113.7', '198.51.100.9'],
]);

it('limits bookings per visitor in one workspace', function () {
    foreach (range(1, 5) as $ignored) {
        bookAs('203.0.113.7')->assertCreated();
    }

    bookAs('203.0.113.7')->assertTooManyRequests();
    bookAs('203.0.113.8')->assertCreated();

    $other = Tenant::factory()->create(['slug' => 'villa-lain']);
    Unit::factory()->for($other)->create();
    bookAs('203.0.113.7', tenant: 'villa-lain')->assertCreated();

    $this->travel(61)->minutes();
    bookAs('203.0.113.7')->assertCreated();
});

it('cannot be bypassed with invented addresses or one IPv6 network', function () {
    foreach (range(1, 5) as $index) {
        bookAs("203.0.113.{$index}", '198.51.100.9')->assertCreated();
        bookAs("2001:db8:1:2::{$index}")->assertCreated();
    }

    bookAs('203.0.113.99', '198.51.100.9')->assertTooManyRequests();
    bookAs('2001:db8:1:2:ffff::1')->assertTooManyRequests();
    bookAs('2001:db8:1:3::1')->assertCreated();
});

it('gives every visitor of a villa site their own request quota', function () {
    foreach (range(1, 60) as $ignored) {
        $this->getJson('/api/public/units', ['X-Tenant' => 'villa-pagi', 'X-Forwarded-For' => '203.0.113.7'])->assertOk();
    }

    $this->getJson('/api/public/units', ['X-Tenant' => 'villa-pagi', 'X-Forwarded-For' => '203.0.113.7'])->assertTooManyRequests();
    $this->getJson('/api/public/units', ['X-Tenant' => 'villa-pagi', 'X-Forwarded-For' => '203.0.113.8'])->assertOk();
});
