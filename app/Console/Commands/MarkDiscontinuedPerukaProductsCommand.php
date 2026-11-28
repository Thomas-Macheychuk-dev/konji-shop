<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Peruka\PerukaProductScraper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Finds peruka.pl products the shop still sells but peruka.pl no longer does, and marks them out of stock (or
 * draft) after a preview.
 *
 * A product is a candidate when a full product-data crawl (peruka:crawl-product-data) did not reach its page.
 * Missing from the category lists is not proof, so each candidate's page is opened: gone (404/410, or a
 * redirect elsewhere) confirms it; a page that still answers is left alone. A crawl that reached far fewer pages
 * than the shop has products is refused: it stopped early, and would make everything look discontinued.
 */
final class MarkDiscontinuedPerukaProductsCommand extends Command
{
    private const BACKUP_PREFIX = 'catalogue-repairs/peruka-discontinued-';

    /** A crawl must reach at least this share of the shop's peruka.pl products. */
    private const MIN_COVERAGE = 0.8;

    protected $signature = 'peruka:discontinued
        {--data= : A peruka:crawl-product-data file under storage/app (required unless --rollback).}
        {--as=out-of-stock : What a discontinued product becomes: out-of-stock (stays visible) or draft (hidden).}
        {--delay-ms=500 : Pause between peruka.pl requests.}
        {--samples=30 : How many products to list.}
        {--write : Apply the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore products from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back marking peruka.pl products that peruka.pl no longer sells.';

    public function __construct(private readonly PerukaProductScraper $scraper)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'));
        }

        $as = (string) $this->option('as');

        if (! in_array($as, ['out-of-stock', 'draft'], true)) {
            $this->error('AS must be out-of-stock or draft');

            return self::FAILURE;
        }

        $crawl = $this->loadCrawl((string) $this->option('data'));

        if ($crawl === null) {
            return self::FAILURE;
        }

        $products = Product::query()
            ->where('external_source', 'peruka')
            ->with(['variants' => fn ($query) => $query->where('is_default', true)])
            ->orderBy('id')
            ->get(['id', 'slug', 'status', 'external_parent_sku']);

        $known = $products->filter(fn (Product $product): bool => $this->url($product) !== null);
        $coverage = $known->isEmpty() ? 1.0 : count($crawl['reached']) / $known->count();

        $this->line('=== PERUKA DISCONTINUED ===');

        if ($coverage < self::MIN_COVERAGE) {
            $this->error(sprintf('CRAWL_INCOMPLETE reached=%d shop=%d: the crawl reached too few pages to tell what is gone.', count($crawl['reached']), $known->count()));

            return self::FAILURE;
        }

        $candidates = $known->reject(fn (Product $product): bool => isset($crawl['reached'][$this->url($product)]) || isset($crawl['failed'][$this->url($product)]));
        $changes = [];
        $alive = [];
        $unconfirmed = [];
        $alreadyMarked = 0;

        foreach ($candidates as $product) {
            if ($this->isMarked($product, $as)) {
                $alreadyMarked++;

                continue;
            }

            $verdict = $this->check((string) $this->url($product));

            match ($verdict['state']) {
                'gone' => $changes[] = $this->change($product, $as, $verdict['reason']),
                'alive' => $alive[] = $product->slug,
                default => $unconfirmed[] = $product->slug.' ('.$verdict['reason'].')',
            };
        }

        $this->line(sprintf(
            'SHOP=%d REACHED=%d CANDIDATES=%d ALREADY_MARKED=%d GONE=%d STILL_ON_PERUKA=%d UNCONFIRMED=%d AS=%s',
            $known->count(),
            count($crawl['reached']),
            $candidates->count(),
            $alreadyMarked,
            count($changes),
            count($alive),
            count($unconfirmed),
            $as,
        ));

        $samples = max(0, (int) $this->option('samples'));

        foreach (array_slice($changes, 0, $samples) as $change) {
            $this->line(sprintf('GONE product=%d %s (%s)', $change['id'], $change['slug'], $change['reason']));
        }

        foreach (array_slice($alive, 0, $samples) as $slug) {
            $this->line('STILL_ON_PERUKA '.$slug);
        }

        foreach (array_slice($unconfirmed, 0, $samples) as $line) {
            $this->line('UNCONFIRMED '.$line);
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($changes === []) {
            return self::SUCCESS;
        }

        $backup = self::BACKUP_PREFIX.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        Storage::disk('local')->put($backup, json_encode([
            'command' => $this->getName(),
            'created_at' => now()->toIso8601String(),
            'changes' => $changes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        $this->info('BACKUP='.$backup);
        $this->info('MARKED='.$this->apply($changes, 'old', 'new'));

        return self::SUCCESS;
    }

    /**
     * Pages the crawl reached (normalised URLs) and pages it failed to fetch, which say nothing either way.
     *
     * @return array{reached: array<string, true>, failed: array<string, true>}|null
     */
    private function loadCrawl(string $path): ?array
    {
        $file = str_starts_with($path, '/') ? $path : storage_path('app/'.ltrim($path, '/'));

        if ($path === '' || ! is_file($file)) {
            $this->error('DATA_NOT_FOUND='.$path);

            return null;
        }

        $data = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $reached = [];

        foreach ($data['products'] ?? [] as $product) {
            foreach ([$product['canonical_url'] ?? null, $product['source_url'] ?? null] as $url) {
                if (is_string($url) && ($url = $this->scraper->normalizeProductUrl($url)) !== null) {
                    $reached[$url] = true;
                }
            }
        }

        $failed = [];

        foreach (array_keys((array) ($data['failed_urls'] ?? [])) as $url) {
            if (($url = $this->scraper->normalizeProductUrl((string) $url)) !== null) {
                $failed[$url] = true;
            }
        }

        // Colour pages skipped as duplicates of an already scraped product were reached too.
        foreach ((array) ($data['scraped_product_urls'] ?? []) as $url) {
            if (is_string($url) && ($url = $this->scraper->normalizeProductUrl($url)) !== null && ! isset($failed[$url])) {
                $reached[$url] = true;
            }
        }

        return ['reached' => $reached, 'failed' => $failed];
    }

    private function url(Product $product): ?string
    {
        return $this->scraper->normalizeProductUrl((string) $product->external_parent_sku);
    }

    private function isMarked(Product $product, string $as): bool
    {
        return $as === 'draft'
            ? $product->status !== ProductStatus::ACTIVE
            : $product->variants->first()?->stock_status === StockStatus::OUT_OF_STOCK;
    }

    /**
     * @return array{state: 'gone'|'alive'|'unknown', reason: string}
     */
    private function check(string $url): array
    {
        $delay = max(0, (int) $this->option('delay-ms'));

        if ($delay > 0) {
            usleep($delay * 1000);
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(15)
                ->withOptions(['allow_redirects' => false])
                ->withHeaders(['User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36'])
                ->get($url);
        } catch (Throwable $exception) {
            return ['state' => 'unknown', 'reason' => $exception->getMessage()];
        }

        $status = $response->status();

        if (in_array($status, [404, 410], true)) {
            return ['state' => 'gone', 'reason' => 'HTTP '.$status];
        }

        if ($response->redirect()) {
            $target = $this->scraper->normalizeProductUrl((string) $response->header('Location'), $url);

            // A redirect to the same product (another spelling of its address) is not a removal.
            return $target === $url
                ? ['state' => 'alive', 'reason' => 'redirect to itself']
                : ['state' => 'gone', 'reason' => 'redirect to '.($response->header('Location') ?: '?')];
        }

        return $response->successful()
            ? ['state' => 'alive', 'reason' => 'HTTP '.$status]
            : ['state' => 'unknown', 'reason' => 'HTTP '.$status];
    }

    /**
     * @return array<string, mixed>
     */
    private function change(Product $product, string $as, string $reason): array
    {
        $variant = $product->variants->first();

        return [
            'id' => $product->id,
            'slug' => $product->slug,
            'reason' => $reason,
            'variant_id' => $variant?->id,
            'old' => ['status' => $product->status->value, 'stock_status' => $variant?->stock_status?->value],
            'new' => [
                'status' => $as === 'draft' ? ProductStatus::DRAFT->value : $product->status->value,
                'stock_status' => $as === 'out-of-stock' ? StockStatus::OUT_OF_STOCK->value : $variant?->stock_status?->value,
            ],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $changes
     */
    private function apply(array $changes, string $from, string $to): int
    {
        $written = 0;

        foreach ($changes as $change) {
            $product = Product::query()->find($change['id']);
            $variant = $change['variant_id'] !== null ? ProductVariant::query()->find($change['variant_id']) : null;

            if ($product === null
                || $product->status->value !== $change[$from]['status']
                || $variant?->stock_status?->value !== $change[$from]['stock_status']) {
                $this->warn('SKIPPED_CHANGED_SINCE product='.$change['id']);

                continue;
            }

            // Saved through the models so storefront cache invalidation observers run.
            DB::transaction(function () use ($product, $variant, $change, $to): void {
                $product->status = ProductStatus::from($change[$to]['status']);
                $product->save();

                if ($variant !== null && $change[$to]['stock_status'] !== null) {
                    $variant->stock_status = StockStatus::from($change[$to]['stock_status']);
                    $variant->save();
                }
            });

            $written++;
        }

        return $written;
    }

    private function rollback(string $path): int
    {
        if (! str_starts_with($path, self::BACKUP_PREFIX) || ! Storage::disk('local')->exists($path)) {
            $this->error('BACKUP_NOT_FOUND='.$path);

            return self::FAILURE;
        }

        $backup = json_decode(Storage::disk('local')->get($path), true, flags: JSON_THROW_ON_ERROR);
        $restored = $this->apply($backup['changes'], 'new', 'old');
        Storage::disk('local')->move($path, $path.'.rolled-back');

        $this->info(sprintf('RESTORED=%d OF %d', $restored, count($backup['changes'])));

        return self::SUCCESS;
    }
}
