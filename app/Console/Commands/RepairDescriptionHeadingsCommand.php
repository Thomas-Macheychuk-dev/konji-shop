<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RepairsProductDescriptions;
use App\Models\Product;
use App\Support\Catalogue\DescriptionHeadingRepair;
use Illuminate\Console\Command;

/**
 * Finds product descriptions whose body text is wrapped in headings (one <h2>
 * or <h3> per line of a pasted PDF, list items as headings) and turns that text
 * back into paragraphs and lists. See DescriptionHeadingRepair for the rules.
 * Works on the stored HTML of every product, whatever its source; only
 * products.description changes.
 */
final class RepairDescriptionHeadingsCommand extends Command
{
    use RepairsProductDescriptions;

    protected $signature = 'catalogue:repair-description-headings
        {--id=* : Only these product IDs.}
        {--source=* : Only products from these external sources (e.g. ortezka-old).}
        {--write : Save the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore descriptions from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back turning body text stored as headings back into paragraphs in product descriptions.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackDescriptionRepair((string) $this->option('rollback'));
        }

        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $sources = array_values(array_filter(array_map('strval', (array) $this->option('source'))));
        $changes = [];
        $notes = [];
        $scanned = 0;
        $bySource = [];
        $summary = ['HEADINGS_CONVERTED' => 0, 'LINES_JOINED' => 0, 'LISTS_MADE' => 0, 'EMPTY_REMOVED' => 0];

        Product::query()
            ->select(['id', 'name', 'status', 'external_source', 'description', 'short_description'])
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->when($sources !== [], fn ($query) => $query->whereIn('external_source', $sources))
            ->where('description', 'like', '%<h%')
            ->orderBy('id')
            ->chunkById(200, function ($products) use (&$changes, &$notes, &$scanned, &$bySource, &$summary): void {
                foreach ($products as $product) {
                    $scanned++;
                    $repair = DescriptionHeadingRepair::repair($product->description);

                    if ($repair['html'] === $product->description) {
                        continue;
                    }

                    $summary['HEADINGS_CONVERTED'] += $repair['converted'];
                    $summary['LINES_JOINED'] += $repair['merged'];
                    $summary['LISTS_MADE'] += $repair['lists'];
                    $summary['EMPTY_REMOVED'] += $repair['removed'];
                    $source = $product->external_source ?: '(none)';
                    $bySource[$source] = ($bySource[$source] ?? 0) + 1;

                    $changes[] = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'status' => $product->status?->value,
                        'old' => ['description' => $product->description, 'short_description' => $product->short_description],
                        'new' => ['description' => $repair['html'], 'short_description' => $product->short_description],
                    ];
                    $notes[$product->id] = [sprintf(
                        'source=%s headings=%d joined=%d lists=%d empty_removed=%d',
                        $source,
                        $repair['converted'],
                        $repair['merged'],
                        $repair['lists'],
                        $repair['removed'],
                    )];
                }
            });

        $this->line('=== DESCRIPTION HEADINGS ===');
        $this->line('SCANNED='.$scanned);
        $this->line('CHANGES='.count($changes));

        foreach ($summary as $key => $count) {
            $this->line($key.'='.$count);
        }

        arsort($bySource);

        foreach ($bySource as $source => $count) {
            $this->line(sprintf('SOURCE %s: %d', $source, $count));
        }

        foreach ($changes as $change) {
            $this->printDescriptionChange($change, $notes[$change['id']] ?? []);
        }

        return $this->finishDescriptionRepair($changes, 'description-headings');
    }
}
