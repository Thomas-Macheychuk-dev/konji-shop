<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RepairsProductDescriptions;
use App\Models\Product;
use App\Services\Iconic\IconicProductImporter;
use App\Services\Iconic\IconicProductScraper;
use Illuminate\Console\Command;

/**
 * Before PR #296 the Iconic scraper saved the shop's footer menu ("O sklepie
 * O firmie Zamówienia Warunki dostawy…") as the description of products whose
 * description has no heading. Stored HTML cannot be cleaned into the real text,
 * so this re-reads only those products' pages with the fixed scraper and
 * replaces the main text. The importer's generated sections (parameters,
 * variants, product data) stay as stored. Only description and
 * short_description change.
 */
final class RepairIconicDescriptionsCommand extends Command
{
    use RepairsProductDescriptions;

    private const GENERATED_SECTION = '<section class="iconic-';

    private const SHOP_MENU_ITEMS = [
        'O sklepie', 'O firmie', 'Zamówienia', 'Warunki dostawy', 'Formy płatności',
        'Gwarancja i reklamacje', 'Zwroty', 'Kontakt', 'Regulamin', 'Pomoc konsultanta',
    ];

    protected $signature = 'iconic:repair-descriptions
        {--id=* : Only these product IDs.}
        {--write : Save the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore descriptions from a backup written by --write.}
        {--request-delay-ms=500 : Milliseconds to pause before each Iconic HTTP request.}';

    protected $description = 'Preview, apply or roll back replacing the Iconic footer menu stored as a product description with the real text from the product page.';

    public function handle(IconicProductScraper $scraper, IconicProductImporter $importer): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackDescriptionRepair((string) $this->option('rollback'));
        }

        $scraper->withRequestDelayMilliseconds(max(0, (int) $this->option('request-delay-ms')))->withTimeout(20);
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $changes = [];
        $notes = [];
        $failed = [];
        $scanned = 0;
        $shortRebuilt = 0;

        $products = Product::query()
            ->where('external_source', 'iconic')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->get();

        foreach ($products as $product) {
            $scanned++;
            [$main, $generated] = self::split($product->description);
            $mainIsMenu = self::looksLikeShopMenu($main);
            $shortIsMenu = self::looksLikeShopMenu($product->short_description);

            if (! $mainIsMenu && ! $shortIsMenu) {
                continue;
            }

            $url = self::productUrl((string) $product->external_id);
            $scraped = $scraper->scrape($url);
            $newMain = $importer->cleanImportedHtml($scraped['description_html'] ?? null);

            if ($newMain === null || self::looksLikeShopMenu($newMain)) {
                $reason = ($scraped['failed_urls'] ?? []) !== [] ? implode(', ', $scraped['failed_urls']) : 'no product text on the page';
                $failed[] = sprintf('FAILED product=%d "%s" %s — %s', $product->id, $product->name, $url, $reason);

                continue;
            }

            $description = $mainIsMenu
                ? implode("\n", array_values(array_filter([$newMain, ltrim($generated)], fn (string $part): bool => $part !== '')))
                : $product->description;
            $shortDescription = $shortIsMenu ? $importer->shortDescriptionHtml($scraped) : $product->short_description;
            $shortRebuilt += $shortIsMenu ? 1 : 0;

            $changes[] = [
                'id' => $product->id,
                'name' => $product->name,
                'status' => $product->status?->value,
                'old' => ['description' => $product->description, 'short_description' => $product->short_description],
                'new' => ['description' => $description, 'short_description' => $shortDescription],
            ];
            $notes[$product->id] = ['SOURCE: '.$url];
        }

        $this->line('=== ICONIC DESCRIPTIONS ===');
        $this->line('SCANNED='.$scanned);
        $this->line('SHOP_MENU_DESCRIPTIONS='.(count($changes) + count($failed)));
        $this->line('CHANGES='.count($changes));
        $this->line('SHORT_DESCRIPTIONS_REBUILT='.$shortRebuilt);
        $this->line('FAILED='.count($failed));

        foreach ($changes as $change) {
            $this->printDescriptionChange($change, $notes[$change['id']] ?? []);
        }

        foreach ($failed as $line) {
            $this->warn($line);
        }

        return $this->finishDescriptionRepair($changes, 'iconic-descriptions');
    }

    /** True for text that reads like the shop's footer / "O sklepie" menu. */
    public static function looksLikeShopMenu(?string $html): bool
    {
        if ($html === null) {
            return false;
        }

        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if ($text === '') {
            return false;
        }

        $hits = 0;

        foreach (self::SHOP_MENU_ITEMS as $item) {
            $hits += preg_match('/(?<!\p{L})'.preg_quote($item, '/').'(?!\p{L})/u', $text) === 1 ? 1 : 0;
        }

        return $hits >= 3;
    }

    public static function productUrl(string $externalId): string
    {
        return 'https://sklep.iconic.pl/produkty/'.rawurlencode($externalId).'.html';
    }

    /** @return array{0: string, 1: string} main text, generated sections */
    private static function split(?string $description): array
    {
        $description ??= '';
        $position = mb_strpos($description, self::GENERATED_SECTION);

        return $position === false
            ? [$description, '']
            : [mb_substr($description, 0, $position), mb_substr($description, $position)];
    }
}
