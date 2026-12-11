<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class ImportBreweries extends Command
{
    /**
     * The source URL of the Open Brewery DB dataset.
     */
    public const string SOURCE_URL = 'https://raw.githubusercontent.com/openbrewerydb/openbrewerydb/refs/heads/master/breweries.json';

    /**
     * The number of breweries inserted per query. Each row binds 14 parameters,
     * so this must stay below SQLite's 32,766 bound parameter limit (2,340 rows).
     */
    protected const int CHUNK_SIZE = 1000;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:import-breweries';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Import breweries from the Open Brewery DB API GitHub repository.';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $this->info('Starting brewery import...');

        $this->newLine();

        try {
            $breweries = $this->fetchBreweries();
        } catch (RequestException $exception) {
            $this->error("Failed to download breweries: {$exception->getMessage()}");

            return self::FAILURE;
        }

        $chunks = $breweries->chunk(self::CHUNK_SIZE);

        $bar = $this->output->createProgressBar($chunks->count());

        DB::transaction(function () use ($chunks, $bar): void {
            DB::table('breweries')->truncate();

            $chunks->each(function (Collection $chunk) use ($bar): void {
                DB::table('breweries')->insertOrIgnore(
                    $chunk->map(fn (array $brewery): array => $this->toRow($brewery))->values()->all(),
                );

                $bar->advance();
            });
        });

        $bar->finish();

        $this->newLine();

        $this->info('Completed importing breweries!');

        return self::SUCCESS;
    }

    /**
     * Download the breweries from the source dataset.
     *
     * @return Collection<int, array<string, mixed>>
     *
     * @throws RequestException
     */
    protected function fetchBreweries(): Collection
    {
        return Http::get(self::SOURCE_URL)
            ->throw()
            ->collect();
    }

    /**
     * Map a source brewery to a database row, passing values through unchanged so
     * null fields (e.g. postal codes in countries without them) stay null.
     *
     * @param  array<string, mixed>  $brewery
     * @return array{id: string, name: string, brewery_type: string, address_1: ?string, address_2: ?string, address_3: ?string, city: string, state_province: string, country: string, postal_code: ?string, website_url: ?string, phone: ?string, latitude: float|string|null, longitude: float|string|null}
     */
    protected function toRow(array $brewery): array
    {
        return [
            'id' => $brewery['id'],
            'name' => $brewery['name'],
            'brewery_type' => $brewery['brewery_type'],
            'address_1' => $brewery['address_1'],
            'address_2' => $brewery['address_2'],
            'address_3' => $brewery['address_3'],
            'city' => $brewery['city'],
            'state_province' => $brewery['state_province'],
            'country' => $brewery['country'],
            'postal_code' => $brewery['postal_code'],
            'website_url' => $brewery['website_url'],
            'phone' => $brewery['phone'],
            'latitude' => $brewery['latitude'],
            'longitude' => $brewery['longitude'],
        ];
    }
}
