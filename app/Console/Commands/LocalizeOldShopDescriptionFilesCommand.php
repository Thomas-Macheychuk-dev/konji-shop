<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\RepairsProductDescriptions;
use App\Models\Product;
use App\Services\Images\RemoteImageImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Product descriptions copied from the old ortezka.pl shop still load their size tables, technical drawings and
 * logos from it (https://ortezka.pl/img/cms/..., https://www.ortezka.pl/dane/editor/images/...), and some link a
 * PDF manual or a spreadsheet form there. Once ortezka.pl serves the new shop those addresses stop working. This copies each file to the
 * public disk (CloudFront in production) and points the description's src/href at the copy.
 *
 * The preview downloads nothing. With --write a file that cannot be fetched keeps its old address and is reported.
 */
final class LocalizeOldShopDescriptionFilesCommand extends Command
{
    use RepairsProductDescriptions;

    public const DIRECTORY = 'products/ortezka-old/description';

    /** src/href pointing at a file of the old shop, http or https, with or without www. */
    private const PATTERN = '~\b(src|href)\s*=\s*(["\'])(https?://(?:www\.)?ortezka\.pl/(?:img|dane)/[^"\']+)\2~i';

    private const HOSTS = ['ortezka.pl', 'www.ortezka.pl'];

    /** Documents copied as they are, by extension, with the bytes their files start with (old Office files share one header). */
    private const DOCUMENTS = [
        'pdf' => '%PDF',
        'xls' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
        'doc' => "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1",
        'xlsx' => "PK\x03\x04",
        'docx' => "PK\x03\x04",
    ];

    private const USER_AGENT = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    protected $signature = 'catalogue:localize-oldshop-description-files
        {--id=* : Only these product IDs.}
        {--source=* : Only products from these external sources (e.g. ortezka-old).}
        {--delay-ms=1500 : Pause between downloads from the old shop, which blocks fast clients.}
        {--write : Copy the files and save the descriptions after writing a private backup. Otherwise preview only.}
        {--rollback= : Restore descriptions from a backup written by --write.}';

    protected $description = 'Copy images and PDFs that product descriptions still load from the old ortezka.pl shop to the shop\'s own storage, and relink them.';

    /** @var array<string, string|null> old address => new address, null when it could not be fetched */
    private array $copied = [];

    public function __construct(private readonly RemoteImageImporter $imageImporter)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        if (filled($this->option('rollback'))) {
            return $this->rollbackDescriptionRepair((string) $this->option('rollback'));
        }

        $write = (bool) $this->option('write');
        $ids = array_values(array_filter(array_map('intval', (array) $this->option('id'))));
        $sources = array_values(array_filter(array_map('strval', (array) $this->option('source'))));
        $changes = [];
        $notes = [];
        $products = 0;
        $links = [];

        Product::query()
            ->select(['id', 'name', 'status', 'external_source', 'description', 'short_description'])
            ->when($ids !== [], fn ($query) => $query->whereKey($ids))
            ->when($sources !== [], fn ($query) => $query->whereIn('external_source', $sources))
            ->where(fn ($query) => $query->where('description', 'like', '%ortezka.pl/%')->orWhere('short_description', 'like', '%ortezka.pl/%'))
            ->orderBy('id')
            ->chunkById(100, function ($chunk) use ($write, &$changes, &$notes, &$products, &$links): void {
                foreach ($chunk as $product) {
                    $found = [];
                    $new = [];

                    foreach (['description', 'short_description'] as $field) {
                        $html = (string) $product->{$field};
                        preg_match_all(self::PATTERN, $html, $matches);

                        foreach ($matches[3] as $address) {
                            $found[$address] = true;
                        }

                        $new[$field] = ! $write ? $product->{$field} : (preg_replace_callback(
                            self::PATTERN,
                            fn (array $match): string => ($copy = $this->copy($match[3])) === null
                                ? $match[0]
                                : $match[1].'='.$match[2].$copy.$match[2],
                            $html,
                        ) ?? $html);

                        if ($product->{$field} === null && $new[$field] === '') {
                            $new[$field] = null;
                        }
                    }

                    if ($found === []) {
                        continue;
                    }

                    $products++;
                    $links += $found;
                    $notes[$product->id] = array_map(
                        fn (string $address): string => ($write ? (($this->copied[$address] ?? null) === null ? 'FAILED ' : 'COPIED ') : 'FILE ').$address,
                        array_keys($found),
                    );

                    $change = [
                        'id' => $product->id,
                        'name' => $product->name,
                        'status' => $product->status?->value,
                        'old' => ['description' => $product->description, 'short_description' => $product->short_description],
                        'new' => $new,
                    ];

                    if (! $write || $change['old'] !== $change['new']) {
                        $changes[] = $change;
                    }
                }
            });

        $failed = array_keys(array_filter($this->copied, fn (?string $copy): bool => $copy === null));

        $this->line('=== OLD SHOP DESCRIPTION FILES ===');
        $this->line('PRODUCTS='.$products);
        $this->line('FILES='.count($links));

        if ($write) {
            $this->line('COPIED='.(count($this->copied) - count($failed)));
            $this->line('FAILED='.count($failed));
        }

        foreach ($changes as $change) {
            $this->line(sprintf('PRODUCT %d status=%s "%s"', $change['id'], $change['status'] ?? '-', $change['name']));

            foreach ($notes[$change['id']] ?? [] as $note) {
                $this->line('  '.$note);
            }
        }

        foreach ($failed as $address) {
            $this->warn('NOT_COPIED '.$address);
        }

        return $this->finishDescriptionRepair($changes, 'oldshop-description-files');
    }

    /** The new public address of an old-shop file, copying it on first use; null when it cannot be fetched. */
    private function copy(string $address): ?string
    {
        if (array_key_exists($address, $this->copied)) {
            return $this->copied[$address];
        }

        if ($this->copied !== []) {
            usleep(max(0, (int) $this->option('delay-ms')) * 1000);
        }

        // Stored HTML escapes & as &amp;; the old shop serves everything over https.
        $url = (string) preg_replace('~^http://~i', 'https://', html_entity_decode($address, ENT_QUOTES | ENT_HTML5));

        try {
            $extension = strtolower(pathinfo((string) parse_url($url, PHP_URL_PATH), PATHINFO_EXTENSION));
            $path = isset(self::DOCUMENTS[$extension])
                ? $this->copyDocument($url, $extension)
                : $this->imageImporter->import($url, self::DIRECTORY, 'public', self::HOSTS, requestOptions: [
                    'retry_attempts' => 3,
                    'retry_delay_ms' => 5000,
                    'headers' => ['User-Agent' => self::USER_AGENT],
                ])['path'];

            return $this->copied[$address] = Storage::disk('public')->url($path);
        } catch (Throwable $exception) {
            $this->warn('  '.$address.' — '.$exception->getMessage());

            return $this->copied[$address] = null;
        }
    }

    private function copyDocument(string $url, string $extension): string
    {
        $response = Http::timeout(30)->retry(3, 5000, throw: false)->withHeaders(['User-Agent' => self::USER_AGENT])->get($url);
        $contents = $response->body();

        if (! $response->successful() || ! str_starts_with($contents, self::DOCUMENTS[$extension]) || strlen($contents) > 20 * 1024 * 1024) {
            throw new RuntimeException('Not a .'.$extension.' file under 20 MB (HTTP '.$response->status().')');
        }

        $path = self::DIRECTORY.'/'.hash('sha256', $contents).'.'.$extension;

        if (! Storage::disk('public')->exists($path)) {
            Storage::disk('public')->put($path, $contents);
        }

        return $path;
    }
}
