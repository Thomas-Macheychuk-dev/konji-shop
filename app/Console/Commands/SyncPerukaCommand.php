<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * One peruka.pl update in order: crawl the shop, import products (prices, stock, new wigs), link each model's
 * colours, assign the filters and mark products peruka.pl no longer sells.
 *
 * A run without --write previews every step: it crawls peruka.pl into a product-data file (DATA=) and the
 * filter lists, and lists what each step would change. A --write run applies a previewed crawl: it needs that
 * file as --data, so it never imports a crawl nobody looked at. Every step keeps its own backup and rollback.
 */
final class SyncPerukaCommand extends Command
{
    private const FILTER_CRAWL = 'catalogue-repairs/wig-filters-crawl.json';

    protected $signature = 'peruka:sync
        {--data= : A product-data crawl from a preview run (DATA=). Required with --write; a preview without it crawls peruka.pl.}
        {--status=active : Status of newly imported products.}
        {--discontinued-as=out-of-stock : out-of-stock or draft, for products peruka.pl no longer sells.}
        {--skip-filters : Leave the filters out (their crawl takes several minutes).}
        {--delay-ms=500 : Pause between peruka.pl requests.}
        {--write : Apply a previewed crawl. Otherwise preview only.}';

    protected $description = 'Preview or apply a full peruka.pl update: import, colours, filters, discontinued products.';

    public function handle(): int
    {
        $write = (bool) $this->option('write');
        $data = trim((string) $this->option('data'));
        $delay = (string) max(0, (int) $this->option('delay-ms'));

        if ($write && $data === '') {
            $this->error('--write needs --data: run peruka:sync without --write first and pass its DATA= file.');

            return self::FAILURE;
        }

        if ($data === '') {
            $data = 'scrapers/peruka/sync-'.gmdate('Ymd-His').'.json';
            $this->step('Crawling peruka.pl');

            if ($this->call('peruka:crawl-product-data', ['--save' => $data, '--request-delay-ms' => $delay]) !== self::SUCCESS) {
                return self::FAILURE;
            }
        } elseif (! is_file(str_starts_with($data, '/') ? $data : storage_path('app/'.ltrim($data, '/')))) {
            $this->error('DATA_NOT_FOUND='.$data);

            return self::FAILURE;
        }

        $this->line('DATA='.$data);

        $this->step('Products');
        $import = ['--data' => $data, '--status' => (string) $this->option('status')];

        if ($this->call('peruka:import', $write ? $import : $import + ['--dry-run' => true]) !== self::SUCCESS) {
            // Failed products are listed above; the other steps still run for the products that came in.
            $this->warn('Some products failed to import.');
        }

        $this->step('Colours');
        $this->call('peruka:link-colours', ['--product-data' => $data, '--write' => $write]);

        if (! $this->option('skip-filters')) {
            $this->step('Filters');

            if ($write && ! Storage::disk('local')->exists(self::FILTER_CRAWL)) {
                $this->warn('No filter crawl from a preview ('.self::FILTER_CRAWL.'); filters skipped.');
            } else {
                $this->call('wigs:filters', $write
                    ? ['--from' => self::FILTER_CRAWL, '--write' => true]
                    : ['--delay-ms' => $delay, '--samples' => '10']);
            }
        }

        $this->step('Discontinued');
        $this->call('peruka:discontinued', [
            '--data' => $data,
            '--as' => (string) $this->option('discontinued-as'),
            '--delay-ms' => $delay,
            '--write' => $write,
        ]);

        $this->newLine();
        $this->line($write ? 'MODE=WRITE' : 'MODE=READ_ONLY — apply with: php artisan peruka:sync --data='.$data.' --write');

        return self::SUCCESS;
    }

    private function step(string $title): void
    {
        $this->newLine();
        $this->info('### '.$title);
    }
}
