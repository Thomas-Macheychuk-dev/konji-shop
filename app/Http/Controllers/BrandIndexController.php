<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Storefront\Brands;
use Illuminate\Contracts\View\View;

/**
 * Every brand with a brand page in the index, alphabetically, grouped by first letter.
 */
final class BrandIndexController extends Controller
{
    public function __invoke(Brands $brands): View
    {
        $groups = [];

        foreach ($brands->indexed() as $brand) {
            $letter = mb_strtoupper(mb_substr($brand['name'], 0, 1));
            $groups[preg_match('/^\p{L}$/u', $letter) === 1 ? $letter : '0–9'][] = $brand;
        }

        $seoTitle = 'Marki i producenci';
        $seoDescription = 'Marki w sklepie medycznym Ortezka.pl: ortezy, kompresja, odzież medyczna, sprzęt rehabilitacyjny i peruki. Wybierz producenta i zobacz jego produkty.';

        return view('pages.brands.index', [
            'groups' => $groups,
            'brandCount' => array_sum(array_map('count', $groups)),
            'seoTitle' => $seoTitle,
            'seoDescription' => $seoDescription,
            'canonicalUrl' => route('brands.index'),
            'openGraphTitle' => $seoTitle,
            'openGraphDescription' => $seoDescription,
            'openGraphType' => 'website',
        ]);
    }
}
