<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RepairsProductDescriptions;
use App\Models\Product;
use App\Support\RehaFund\RehaFundSupplierText;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Cleans descriptions saved by the RehaFund importer before PR #296: the
 * "Opis towaru" tab heading, the supplier's address block ("Producent: Reha Fund
 * … Staniewicka 14", "Podmiot prowadzący reklamę …"), and short descriptions
 * taken from the shop's meta, which repeats that block or is only
 * "REHA FUND Sp. z o.o.". Works on the stored HTML; nothing is fetched. The
 * importer's generated sections (parameters, variants, product data, medical
 * notice) stay. Only description and short_description change.
 */
final class RepairRehaFundDescriptionsCommand extends Command
{
    use RepairsProductDescriptions;

    private const GENERATED_SECTION = '<section class="rehafund-';

    protected $signature = 'rehafund:repair-descriptions
        {--id=* : Only these product IDs.}
        {--write : Save the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore descriptions from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back removing the RehaFund address block and tab heading from RehaFund product descriptions.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackDescriptionRepair((string) $this->option('rollback'));
        }

        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $changes = [];
        $notes = [];
        $scanned = 0;
        $summary = [
            'TAB_LABEL_HEADINGS_REMOVED' => 0,
            'SUPPLIER_BLOCKS_REMOVED' => 0,
            'ONLY_GENERATED_SECTIONS_LEFT' => 0,
            'SHORT_DESCRIPTIONS_CLEANED' => 0,
            'SHORT_DESCRIPTIONS_FROM_DESCRIPTION' => 0,
            'SHORT_DESCRIPTIONS_CLEARED' => 0,
        ];

        Product::query()
            ->where('external_source', 'rehafund')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->chunkById(200, function ($products) use (&$changes, &$notes, &$scanned, &$summary): void {
                foreach ($products as $product) {
                    $scanned++;
                    $repair = self::repairDescription($product->description);
                    $shortDescription = self::repairShortDescription($product->short_description, $repair['description']);

                    if ($repair['description'] === $product->description && $shortDescription === $product->short_description) {
                        continue;
                    }

                    $summary['TAB_LABEL_HEADINGS_REMOVED'] += $repair['heading_removed'] ? 1 : 0;
                    $summary['SUPPLIER_BLOCKS_REMOVED'] += $repair['removed'] !== [] ? 1 : 0;
                    $summary['ONLY_GENERATED_SECTIONS_LEFT'] += $repair['main_emptied'] ? 1 : 0;

                    if ($shortDescription !== $product->short_description) {
                        $summary[match (true) {
                            $shortDescription === null => 'SHORT_DESCRIPTIONS_CLEARED',
                            self::shortDescriptionText((string) $product->short_description) === '' => 'SHORT_DESCRIPTIONS_FROM_DESCRIPTION',
                            default => 'SHORT_DESCRIPTIONS_CLEANED',
                        }]++;
                    }

                    $changes[] = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'status' => $product->status?->value,
                        'old' => ['description' => $product->description, 'short_description' => $product->short_description],
                        'new' => ['description' => $repair['description'], 'short_description' => $shortDescription],
                    ];
                    $notes[$product->id] = array_map(
                        fn (string $text): string => 'REMOVED: '.mb_strimwidth($text, 0, 160, '…'),
                        $repair['removed']
                    );
                }
            });

        $this->line('=== REHAFUND DESCRIPTIONS ===');
        $this->line('SCANNED='.$scanned);
        $this->line('CHANGES='.count($changes));

        foreach ($summary as $key => $count) {
            $this->line($key.'='.$count);
        }

        foreach ($changes as $change) {
            $this->printDescriptionChange($change, $notes[$change['id']] ?? []);
        }

        return $this->finishDescriptionRepair($changes, 'rehafund-descriptions');
    }

    /**
     * @return array{description: ?string, removed: list<string>, heading_removed: bool, main_emptied: bool}
     */
    public static function repairDescription(?string $html): array
    {
        $result = ['description' => $html, 'removed' => [], 'heading_removed' => false, 'main_emptied' => false];

        if ($html === null) {
            return $result;
        }

        $split = mb_strpos($html, self::GENERATED_SECTION);
        $main = $split === false ? $html : mb_substr($html, 0, $split);
        $generated = $split === false ? '' : mb_substr($html, $split);

        $withoutHeading = RehaFundSupplierText::withoutTabLabelHeading(trim($main));
        $cleaned = trim(RehaFundSupplierText::withoutSupplierContactParagraphs($withoutHeading));

        preg_match_all('#<p\b[^>]*>((?:(?!</p>).)*)</p>#isu', $withoutHeading, $paragraphs);

        foreach ($paragraphs[1] as $paragraph) {
            $text = RehaFundSupplierText::plainText($paragraph);

            if (RehaFundSupplierText::isSupplierContactText($text)) {
                $result['removed'][] = $text;
            }
        }

        if ($cleaned === trim($main)) {
            return $result;
        }

        $result['heading_removed'] = $withoutHeading !== trim($main);
        $mainHasText = RehaFundSupplierText::plainText($cleaned) !== '';
        $result['main_emptied'] = ! $mainHasText && RehaFundSupplierText::plainText($main) !== '' && trim($generated) !== '';

        $parts = array_values(array_filter([$mainHasText ? $cleaned : '', trim($generated)], fn (string $part): bool => $part !== ''));
        $result['description'] = $parts === [] ? null : implode(' ', $parts);

        return $result;
    }

    /**
     * The importer took the short description from the shop's meta first, so it
     * often holds the address block or just "REHA FUND Sp. z o.o.". Keep the
     * product text in front of the block; if none is left, use the first
     * paragraph of the repaired description.
     */
    public static function repairShortDescription(?string $html, ?string $repairedDescription): ?string
    {
        if ($html === null) {
            return null;
        }

        $text = RehaFundSupplierText::plainText($html);
        $cleaned = self::shortDescriptionText($html);

        if ($cleaned === $text) {
            return $html;
        }

        if ($cleaned !== '') {
            return '<p>'.e(Str::limit($cleaned, 500, '')).'</p>';
        }

        $fromDescription = self::firstParagraph($repairedDescription);

        return $fromDescription === null ? null : '<p>'.e(Str::limit($fromDescription, 500, '')).'</p>';
    }

    private static function firstParagraph(?string $description): ?string
    {
        if ($description === null) {
            return null;
        }

        $split = mb_strpos($description, self::GENERATED_SECTION);
        $main = $split === false ? $description : mb_substr($description, 0, $split);

        preg_match_all('#<p\b[^>]*>((?:(?!</p>).)*)</p>#isu', $main, $paragraphs);

        foreach ($paragraphs[1] as $paragraph) {
            $text = RehaFundSupplierText::plainText($paragraph);

            if ($text !== '') {
                return $text;
            }
        }

        $text = RehaFundSupplierText::plainText($main);

        return $text === '' ? null : $text;
    }

    /** Product text left in a stored short description once the supplier block and tab label are gone. */
    private static function shortDescriptionText(string $html): string
    {
        $cleaned = RehaFundSupplierText::withoutSupplierBoilerplate(RehaFundSupplierText::plainText($html));

        return trim(preg_replace('/^Opis\s+towaru\b\s*/iu', '', $cleaned) ?? $cleaned);
    }
}
