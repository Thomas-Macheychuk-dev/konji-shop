<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Models\Product;
use Illuminate\Support\Facades\Storage;

/**
 * Preview, write-with-backup and rollback for commands that change only
 * products.description / products.short_description.
 *
 * A change is ['id', 'name', 'status', 'old' => [field => value], 'new' => [field => value]].
 */
trait RepairsProductDescriptions
{
    /** @var list<string> */
    private array $repairedFields = ['description', 'short_description'];

    /**
     * @param  array<string, mixed>  $change
     * @param  list<string>  $notes
     */
    private function printDescriptionChange(array $change, array $notes = []): void
    {
        $this->line(sprintf('CHANGE product=%d status=%s "%s"', $change['id'], $change['status'] ?? '-', $change['name']));

        foreach ($notes as $note) {
            $this->line('  '.$note);
        }

        foreach ($this->repairedFields as $field) {
            if ($change['old'][$field] === $change['new'][$field]) {
                continue;
            }

            $this->line(sprintf('  %s OLD: %s', $field, self::descriptionPreview($change['old'][$field])));
            $this->line(sprintf('  %s NEW: %s', $field, self::descriptionPreview($change['new'][$field])));
        }
    }

    /**
     * Read-only unless --write; with --write a backup is saved before anything changes.
     *
     * @param  list<array<string, mixed>>  $changes
     */
    private function finishDescriptionRepair(array $changes, string $backupName): int
    {
        if (! $this->option('write')) {
            $this->line('MODE=READ_ONLY');

            return self::SUCCESS;
        }

        if ($changes === []) {
            return self::SUCCESS;
        }

        $backupPath = 'catalogue-repairs/'.$backupName.'-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(4)).'.json';
        Storage::disk('local')->put($backupPath, json_encode([
            'command' => $this->getName(),
            'created_at' => now()->toIso8601String(),
            'changes' => $changes,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

        $this->info('BACKUP='.$backupPath);
        $this->info('WRITTEN='.$this->applyDescriptionChanges($changes, 'old', 'new'));

        return self::SUCCESS;
    }

    private function rollbackDescriptionRepair(string $backupPath): int
    {
        if (! Storage::disk('local')->exists($backupPath)) {
            $this->error('BACKUP_NOT_FOUND='.$backupPath);

            return self::FAILURE;
        }

        $backup = json_decode(Storage::disk('local')->get($backupPath), true, flags: JSON_THROW_ON_ERROR);
        $this->info('RESTORED='.$this->applyDescriptionChanges($backup['changes'], 'new', 'old').' OF '.count($backup['changes']));

        return self::SUCCESS;
    }

    /** @param  list<array<string, mixed>>  $changes */
    private function applyDescriptionChanges(array $changes, string $from, string $to): int
    {
        $written = 0;

        foreach ($changes as $change) {
            $product = Product::query()->find($change['id']);

            if ($product === null || collect($this->repairedFields)->contains(fn (string $field): bool => $product->{$field} !== $change[$from][$field])) {
                $this->warn('SKIPPED_CHANGED_SINCE product='.$change['id']);

                continue;
            }

            // Saved through the model so storefront cache invalidation observers run.
            foreach ($this->repairedFields as $field) {
                $product->{$field} = $change[$to][$field];
            }

            $product->save();
            $written++;
        }

        return $written;
    }

    private static function descriptionPreview(?string $value, int $width = 300): string
    {
        if ($value === null) {
            return '(empty)';
        }

        return mb_strimwidth(preg_replace('/\s+/u', ' ', $value) ?? $value, 0, $width, '…');
    }
}
