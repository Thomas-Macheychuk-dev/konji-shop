<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Product;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Cleans descriptions saved by the old Wojdak importer (sklep.wojdak.pl, before
 * the extractor fix): the "Opis" tab label stored as the description heading or
 * as the whole short description, and size-table links to sklep.wojdak.pl, which
 * no longer serves files. Those links move to the size tables on wojdak.pl
 * ("Do pobrania" page, 29 November 2026); a link that matches neither table is
 * removed. Only description and short_description change; seo_description and
 * status stay as they are.
 */
final class RepairWojdakDescriptionsCommand extends Command
{
    public const CLOTHING_SIZE_TABLE_URL = 'https://wojdak.pl/storage/files/wojdak-do-pobrania-plik-08-2ffc5e2652e8.pdf';

    public const FOOTWEAR_SIZE_TABLE_URL = 'https://wojdak.pl/storage/files/wojdak-do-pobrania-plik-09-101d611e56e3.pdf';

    private const TAB_LABEL = '(?:Opis(?:\s+produktu)?)';

    protected $signature = 'wojdak:repair-descriptions
        {--id=* : Only these product IDs.}
        {--write : Save the changes after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore descriptions from a backup written by --write.}';

    protected $description = 'Preview, apply or roll back removing Wojdak tab labels and dead sklep.wojdak.pl size-table links from product descriptions.';

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollback((string) $this->option('rollback'));
        }

        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $changes = [];
        $scanned = 0;
        $deadLinksLeft = [];

        Product::query()
            ->where('external_source', 'wojdak')
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->orderBy('id')
            ->chunkById(200, function ($products) use (&$changes, &$scanned, &$deadLinksLeft): void {
                foreach ($products as $product) {
                    $scanned++;
                    $description = self::repairDescription($product->description);
                    $shortDescription = self::repairShortDescription(
                        $product->short_description,
                        self::leadingTabLabel($product->description),
                    );

                    if (str_contains((string) $description, 'sklep.wojdak.pl')) {
                        $deadLinksLeft[] = $product->id;
                    }

                    if ($description === $product->description && $shortDescription === $product->short_description) {
                        continue;
                    }

                    $changes[] = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'status' => $product->status?->value,
                        'old' => ['description' => $product->description, 'short_description' => $product->short_description],
                        'new' => ['description' => $description, 'short_description' => $shortDescription],
                    ];
                }
            });

        $this->line('=== WOJDAK DESCRIPTIONS ===');
        $this->line('SCANNED='.$scanned);
        $this->line('CHANGES='.count($changes));
        $this->line('CLOTHING_SIZE_TABLE='.self::CLOTHING_SIZE_TABLE_URL);
        $this->line('FOOTWEAR_SIZE_TABLE='.self::FOOTWEAR_SIZE_TABLE_URL);

        foreach (self::summary($changes) as $key => $count) {
            $this->line($key.'='.$count);
        }

        foreach ($changes as $change) {
            $this->line(sprintf('CHANGE product=%d status=%s "%s"', $change['id'], $change['status'] ?? '-', $change['name']));

            foreach (['description', 'short_description'] as $field) {
                if ($change['old'][$field] === $change['new'][$field]) {
                    continue;
                }

                $this->line(sprintf('  %s OLD: %s', $field, self::preview($change['old'][$field])));
                $this->line(sprintf('  %s NEW: %s', $field, self::preview($change['new'][$field])));
            }
        }

        if ($deadLinksLeft !== []) {
            $this->warn('OTHER_SKLEP_WOJDAK_LINKS_LEFT='.implode(',', $deadLinksLeft));
        }

        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($changes === []) {
            return self::SUCCESS;
        }

        $backupPath = 'catalogue-repairs/wojdak-descriptions-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        Storage::disk('local')->put($backupPath, json_encode([
            'command' => $this->getName(),
            'created_at' => now()->toIso8601String(),
            'changes' => $changes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->info('BACKUP='.$backupPath);
        $this->info('WRITTEN='.$this->apply($changes, 'old', 'new'));

        return self::SUCCESS;
    }

    public static function repairDescription(?string $html): ?string
    {
        if ($html === null) {
            return null;
        }

        $repaired = $html;

        // "<h2>Opis</h2>" at the start is the tab label, not a heading of the text.
        do {
            $before = $repaired;
            $repaired = preg_replace('#^\s*<h[1-6]\b[^>]*>\s*'.self::TAB_LABEL.'\s*</h[1-6]>\s*#iu', '', $repaired) ?? $repaired;
        } while ($repaired !== $before);

        $repaired = preg_replace_callback(
            '#(?:<h[1-6]\b[^>]*>\s*Tabela\s+rozmiar\p{L}*\s*</h[1-6]>\s*)?<p>\s*<a\b[^>]*href="(?<url>https?://sklep\.wojdak\.pl/[^"]*)"[^>]*>\s*Zobacz\s+tabel\p{L}*\s+rozmiarow\p{L}*[^<]*</a>\s*</p>#iu',
            function (array $match): string {
                $url = self::currentSizeTableUrl($match['url']);

                return $url === null ? '' : str_replace($match['url'], $url, $match[0]);
            },
            $repaired
        ) ?? $repaired;

        $repaired = trim($repaired);

        if ($repaired === $html) {
            return $html;
        }

        return trim(strip_tags($repaired)) === '' ? null : $repaired;
    }

    /**
     * The old importer built the short description from the description text,
     * heading included, so "<h2>Opis</h2><p>bluza chirurgiczna…" gave the short
     * description "Opis bluza chirurgiczna…". Pass the description's leading tab
     * label to drop it from the start of the short description too.
     */
    public static function repairShortDescription(?string $value, ?string $descriptionTabLabel = null): ?string
    {
        if ($value === null) {
            return null;
        }

        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');

        if (preg_match('/^(?:'.self::TAB_LABEL.'\s*)*$/iu', $text) === 1) {
            return null;
        }

        if ($descriptionTabLabel === null) {
            return $value;
        }

        $label = preg_replace('/\s+/u', '\s+', preg_quote($descriptionTabLabel, '/')) ?? preg_quote($descriptionTabLabel, '/');

        return preg_replace('/^(\s*(?:<p\b[^>]*>)?\s*)'.$label.'\s+(?=\S)/u', '$1', $value, 1) ?? $value;
    }

    /** "Opis" when the description starts with the "<h2>Opis</h2>" tab label. */
    public static function leadingTabLabel(?string $html): ?string
    {
        if ($html === null || preg_match('#^\s*<h[1-6]\b[^>]*>\s*(?<label>'.self::TAB_LABEL.')\s*</h[1-6]>#iu', $html, $match) !== 1) {
            return null;
        }

        return $match['label'];
    }

    /**
     * Counts for reviewing the preview without reading every line.
     *
     * @param  list<array<string, mixed>>  $changes
     * @return array<string, int>
     */
    private static function summary(array $changes): array
    {
        $summary = [
            'TAB_LABEL_HEADINGS_REMOVED' => 0,
            'SIZE_TABLE_LINKS_TO_CLOTHING' => 0,
            'SIZE_TABLE_LINKS_TO_FOOTWEAR' => 0,
            'SIZE_TABLE_LINKS_REMOVED' => 0,
            'DESCRIPTIONS_EMPTIED' => 0,
            'SHORT_DESCRIPTIONS_CLEARED' => 0,
            'SHORT_DESCRIPTIONS_LABEL_TRIMMED' => 0,
        ];

        foreach ($changes as $change) {
            $old = (string) $change['old']['description'];
            $new = (string) $change['new']['description'];
            $deadBefore = substr_count($old, 'sklep.wojdak.pl');
            $clothing = substr_count($new, self::CLOTHING_SIZE_TABLE_URL) - substr_count($old, self::CLOTHING_SIZE_TABLE_URL);
            $footwear = substr_count($new, self::FOOTWEAR_SIZE_TABLE_URL) - substr_count($old, self::FOOTWEAR_SIZE_TABLE_URL);

            $summary['TAB_LABEL_HEADINGS_REMOVED'] += self::leadingTabLabel($old) !== null ? 1 : 0;
            $summary['SIZE_TABLE_LINKS_TO_CLOTHING'] += $clothing;
            $summary['SIZE_TABLE_LINKS_TO_FOOTWEAR'] += $footwear;
            $summary['SIZE_TABLE_LINKS_REMOVED'] += max(0, $deadBefore - substr_count($new, 'sklep.wojdak.pl') - $clothing - $footwear);
            $summary['DESCRIPTIONS_EMPTIED'] += $change['old']['description'] !== null && $change['new']['description'] === null ? 1 : 0;

            if ($change['old']['short_description'] !== $change['new']['short_description']) {
                $summary[$change['new']['short_description'] === null ? 'SHORT_DESCRIPTIONS_CLEARED' : 'SHORT_DESCRIPTIONS_LABEL_TRIMMED']++;
            }
        }

        return $summary;
    }

    private static function currentSizeTableUrl(string $oldUrl): ?string
    {
        $file = mb_strtolower(rawurldecode((string) parse_url($oldUrl, PHP_URL_PATH)));

        return match (true) {
            str_contains($file, 'obuw') => self::FOOTWEAR_SIZE_TABLE_URL,
            str_contains($file, 'odziez') || str_contains($file, 'odzież') => self::CLOTHING_SIZE_TABLE_URL,
            default => null,
        };
    }

    private static function preview(?string $value): string
    {
        if ($value === null) {
            return '(empty)';
        }

        return mb_strimwidth(preg_replace('/\s+/u', ' ', $value) ?? $value, 0, 300, '…');
    }

    /** @param  list<array<string, mixed>>  $changes */
    private function apply(array $changes, string $from, string $to): int
    {
        $written = 0;

        foreach ($changes as $change) {
            $product = Product::query()->find($change['id']);

            if ($product === null
                || $product->description !== $change[$from]['description']
                || $product->short_description !== $change[$from]['short_description']) {
                $this->warn('SKIPPED_CHANGED_SINCE product='.$change['id']);

                continue;
            }

            // Saved through the model so storefront cache invalidation observers run.
            $product->description = $change[$to]['description'];
            $product->short_description = $change[$to]['short_description'];
            $product->save();
            $written++;
        }

        return $written;
    }

    private function rollback(string $backupPath): int
    {
        if (! Storage::disk('local')->exists($backupPath)) {
            $this->error('BACKUP_NOT_FOUND='.$backupPath);

            return self::FAILURE;
        }

        $backup = json_decode(Storage::disk('local')->get($backupPath), true, flags: JSON_THROW_ON_ERROR);
        $this->info('RESTORED='.$this->apply($backup['changes'], 'new', 'old').' OF '.count($backup['changes']));

        return self::SUCCESS;
    }
}
