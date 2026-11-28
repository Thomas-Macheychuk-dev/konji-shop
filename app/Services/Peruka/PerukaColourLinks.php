<?php

declare(strict_types=1);

namespace App\Services\Peruka;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The colours of a peruka.pl wig model from its page; see PerukaProductScraper::colourLinks(), which the product
 * crawl uses too.
 */
final class PerukaColourLinks
{
    public function __construct(private readonly PerukaProductScraper $scraper) {}

    /**
     * @return array{label: string|null, siblings: array<string, string|null>}
     */
    public function parse(string $html, string $url): array
    {
        $links = $this->scraper->colourLinks(new Crawler($html, $url), $url);

        return ['label' => $links['colour_label'], 'siblings' => $links['colour_siblings']];
    }

    public function fetch(string $url): string
    {
        $response = Http::connectTimeout(5)
            ->timeout(15)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36',
                'Accept-Language' => 'pl-PL,pl;q=0.9,en;q=0.8',
            ])
            ->get($url);

        if (! $response->successful()) {
            throw new RuntimeException('HTTP '.$response->status());
        }

        return $response->body();
    }
}
