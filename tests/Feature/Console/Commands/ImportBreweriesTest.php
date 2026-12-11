<?php

use App\Console\Commands\ImportBreweries;
use App\Models\Brewery;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Http::preventStrayRequests();
});

test('stores a null postal code as NULL', function () {
    $brewery = Brewery::factory()->withoutPostalCode()->make(['country' => 'Bahamas']);

    Http::fake([ImportBreweries::SOURCE_URL => Http::response([$brewery->toArray()])]);

    $this->artisan('app:import-breweries')->assertSuccessful();

    $this->assertDatabaseHas('breweries', [
        'id' => $brewery->id,
        'postal_code' => null,
    ]);
});

test('stores postal codes as the exact source strings', function (string $postalCode) {
    $brewery = makeBrewery(['postal_code' => $postalCode]);

    Http::fake([ImportBreweries::SOURCE_URL => Http::response([$brewery->toArray()])]);

    $this->artisan('app:import-breweries')->assertSuccessful();

    $this->assertDatabaseHas('breweries', [
        'id' => $brewery->id,
        'postal_code' => $postalCode,
    ]);
})->with([
    'leading zero' => '01234',
    'zip+4 with leading zero' => '02134-1234',
    'alphanumeric' => 'V6B 1A1',
]);

test('returns null and string postal codes from the v1 API after import', function () {
    $withoutPostalCode = Brewery::factory()->withoutPostalCode()->make(['country' => 'Bahamas']);
    $withPostalCode = makeBrewery(['postal_code' => '01234']);

    Http::fake([ImportBreweries::SOURCE_URL => Http::response([
        $withoutPostalCode->toArray(),
        $withPostalCode->toArray(),
    ])]);

    $this->artisan('app:import-breweries')->assertSuccessful();

    $this->getJson("/v1/breweries/{$withoutPostalCode->id}")
        ->assertOk()
        ->assertJsonPath('postal_code', null);

    $this->getJson("/v1/breweries/{$withPostalCode->id}")
        ->assertOk()
        ->assertJsonPath('postal_code', '01234');
});

test('replaces existing breweries with the source data on re-import', function () {
    $existing = createBrewery(['postal_code' => '12345']);
    $removed = createBrewery();

    Http::fake([ImportBreweries::SOURCE_URL => Http::response([
        [...$existing->toArray(), 'postal_code' => null],
    ])]);

    $this->artisan('app:import-breweries')->assertSuccessful();

    $this->assertDatabaseHas('breweries', [
        'id' => $existing->id,
        'postal_code' => null,
    ]);
    $this->assertModelMissing($removed);
});

test('fails and keeps existing breweries when the source request fails', function () {
    $existing = createBrewery();

    Http::fake([ImportBreweries::SOURCE_URL => Http::response(status: 500)]);

    $this->artisan('app:import-breweries')->assertFailed();

    $this->assertModelExists($existing);
});
