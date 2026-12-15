# Replacing ortezka.pl with the new shop: SEO impact (11 December 2026)

Compares the live PrestaShop shop at `ortezka.pl` with the new shop at `staging.ortezka.pl`, and checks what Google will see once `ortezka.pl` points at the new server.

## Bottom line

The technical side of the move is well prepared. Expect the usual dip of 1–3 weeks while Google recrawls, then recovery for most pages. The domain stays the same, the old URLs redirect in one hop to pages that return 200, and the new server answers as `ortezka.pl` with no `noindex`.

The traffic at risk is **content, not redirects**:

1. **Products the new shop doesn't sell: now resolved.**
   - The 10–11 Dec exports showed 1,573 of the 5,671 clicks (27.7%) going to old product pages whose product was missing; those visitors landed on a category instead.
   - Rechecked later on 11 Dec, after #315 and #317: **140 of those 142 URLs (1,557 clicks) now redirect to a product page.** Only 2 URLs (16 clicks, 0.3%) still land on a category.
   - See "Missing products: recheck" below.
2. **Specific old categories redirect into broader, differently named ones.** For example, "Chusty i turbany po chemioterapii" and "Korektory postawy" lose the search phrase from the title, H1 and description of the page that replaces them.
3. **The homepage changes its topic.** It drops "Sprzęt i artykuły medyczne", "wypożyczalnia", "Poznań" and "Meta-Med" from its title and most of its text.
4. **The category tree is now 1,108 indexable categories (live: about 230).** These include supplier-named duplicates (`seni24-…`, `sanipur-…`, `balkoniki-2`), which split signals between near-identical pages.

Product pages themselves are better on the new shop: richer structured data, meta descriptions and more text.

## What to change, in order

| # | Change | Why | Traffic it covers |
|---|---|---|---|
| 1 | ~~Add the missing products that had traffic.~~ Done in #315 / #317. What's left: the 2 URLs below, and a price for the Timago wheelchair table, so its page gets Product markup. | Product → category redirects lose the ranking (soft 404). | 16 clicks left of the original 1,573 |
| 2 | For old categories with traffic whose target is broader, create a matching category or rename the target so it keeps the phrase. **In progress:** `catalogue:seo-subcategories` adds 8 orthosis subcategories and renames the chemotherapy category, with the old URLs repointed (`seo-subcategories-20261211.md`). Brand pages: `/marki` and `/marki/{brand}` added; 20 old `/brand/` URLs now go to their brand page (`brand-pages.csv`), and brands the shop no longer sells keep their category. Made-to-measure insoles: the service is still offered (400 zł a pair), so `/wkladki-ortopedyczne-na-wymiar` is an editable service page and the old `/content/17-wkladki-ortopedyczne-indywidualne` URL now goes there (38). | The new page has to be relevant to the query the old page ranked for, or the ranking resets. | 1,285 clicks land on categories (rechecked); 438 of them are addressed by this change (236 subcategories, 192 chemotherapy, 10 nebulisers) |
| 3 | Bring the homepage title and intro back towards the old topics: medical equipment and supplies, rental (wypożyczalnia), Poznań, and the Meta-Med name if the shop still uses it. **Done in the homepage PR:** new title, description and H1, plus a "Sklep medyczny w Poznaniu" section linking to the rental, NFZ, mobility and incontinence pages. The Meta-Med name is left out: the shop no longer uses it. | The old homepage ranks for those terms; the new one is about orthoses and medical clothing. | Homepage: 862 clicks (two `/` rows: 506 + 356) |
| 4 | Clean up the category tree: merge or noindex numbered and supplier-prefixed duplicates (`balkoniki`, `balkoniki-2`, `balkoniki-i-podporki`, `balkoniki-i-chodziki-rehabilitacyjne`; 340 `seni24-…`, 53 `sanipur-…`, 34 `corradomed-…`). Keep supplier taxonomies internal. | Near-duplicate categories compete with each other and dilute internal links. | Indirect; affects every category ranking. **In progress:** the Seni24 importer no longer copies moved categories, and `catalogue:fold-duplicate-categories` folds the 139 numbered Seni24 copies, same-name `-N` siblings and supplier "Nowości" categories into the category they repeat. Done in #325 (162 categories folded on 12 Dec). `catalogue:map-supplier-categories` then moves the Sanipur, Corradomed and Seni24 departments into the shop tree as reviewed in `resources/catalogue/supplier-mapping` (new "Dom i dziecko" department for home and baby textiles, "Meble medyczne" for medical furniture) and archives them with redirects. |
| 5 | **Done 14 Dec, see "Search queries".** Get a Search Console **Queries** export for the homepage and top categories before the switch. | Needed to confirm 2 and 3 against real queries, not page names. | Decision support |

Items 1–3 can be done before or after the switch; doing them before avoids losing the rankings first and having to win them back. Item 4 can follow the switch.

## Evidence

### Redirects and technical setup: carries over well

- **Search Console, top 500 old URLs** (3 months of clicks, checked against staging on 10–11 Dec, files in this folder):

  | Old URL lands on | URLs | Clicks | Share of 5,671 |
  |---|---|---|---|
  | Category | 212 | 1,792 | 31.6% |
  | Category, because the product is missing | 142 | 1,573 | 27.7% |
  | Product | 139 | 1,305 | 23.0% |
  | Page (home, CMS pages) | 6 | 997 | 17.6% |
  | Not found | 1 | 4 | 0.1% |

  497 of 500 redirect in one hop, 2 are `/` (no redirect needed), 1 returns 404.

- **Random 300 of the 11,077 URLs in the old sitemap**, requested on staging without following redirects:
  - 237 return 301: 217 to a category, 18 to a product, 2 to pages.
  - All 67 distinct targets return 200, so every redirect is one hop.
  - 63 return 404. **61 of these already return 404 on the live shop today**, so nothing is lost.
  - Two are real gaps:
    - `/akupres-sauna-id-13452` returns 200 on live.
    - `/eldan-bluza-medyczna-meska-pawel-krotki-rekaw-id-3995` returns 301 on live to another slug of the same product.
- **Old URL variants:** these are handled, each redirecting in one hop:
  - `http://` and `www` → `https://ortezka.pl/`.
  - Any slug ending in `-id-13037` → the product.
  - `/index.php?id_product=…` → the product.
  - Paged old categories (`?page=2`) → the category.
  - `/brand/179-clinic-dress` → `/categories/odziez-medyczna`.
- **The new server answering as `ortezka.pl`** (requested directly at the origin, before DNS):
  - Homepage returns 200, with no `X-Robots-Tag`.
  - Canonical is `https://ortezka.pl`, and the product canonical is `https://ortezka.pl/products/…`.
  - `robots.txt` lists `Sitemap: https://ortezka.pl/sitemap.xml`.
  - The sitemap has 16,886 URLs, with 0 mentions of `staging`.
  - Staging itself sends `X-Robots-Tag: noindex, nofollow, noarchive`, which is correct and does not leak to the apex.
- **Certificate:** the `ortezka.pl` certificate on the new origin is valid until 10 Feb 2027. The runbook's "expires 12 Dec 2026" note is out of date.
- **The old shop's sitemap is stale:**
  - The sitemap index has `lastmod` 2022-03-18, and URL `lastmod` values range from 2020 to 2022.
  - About 20% of sampled URLs (61 of 300) are already 404 on live.
  - Replacing it with the new sitemap is an improvement in itself.

### Old category and brand URLs: where they land (rechecked 11 Dec)

Of the 212 top-500 rows that landed on a category, 121 old product URLs now go to a product. The remaining 91 URLs (1,285 clicks) land on 54 categories, all returning 200. Grouped by what is lost:

| Group | Clicks | Examples (old → new) | Fix |
|---|---|---|---|
| Right products, wrong name | 217 | "Chusty i turbany po chemioterapii" (156) → "Turbany i chusty"; "Chusty / Turbany po chemioterapii" → "Chusty" / "Turbany"; "Peruki po chemioterapii" (25) → "Peruki i akcesoria" | Rename or retitle the target so it says "po chemioterapii" |
| Product-type category folded into a body-part group on 5 Nov (`catalogue:reorganise`) | 322 | Korektory postawy (103), Legginsy (42), Buty typu walker (34), Temblaki (27), Pasy ciążowe (19), Ortezy na opadającą stopę (17), Ortezy palca / kciuka / głowy (16 each) | Bring back product-type subcategories under the body-part groups (e.g. Kręgosłup i tułów › Korektory postawy), filled by name rules |
| Brand pages (`/brand/N-name`) | 268 | Clinic Dress (54), Wojdak (29), Sporlastic (19), Dr Med (15), Fior & Gentz (15) | **Done for brands still sold:** 20 of the 53 old brand URLs go to `/marki/{brand}` (at least 3 products each on staging). The rest stay on a category: Sigvaris and Pani Teresa already have their own category, Sporlastic, Dickies and 9 others have 1–2 products, and 22 brands (Clinic Dress, Dr Med, HeartSoul…) are not sold any more |
| A better category already exists | 10 | Inhalatory i nebulizatory → "Tlenoterapia"; `nebulizatory-i-inhalatory` exists | Change the redirect decision |
| Lost service page | 38 | `/content/17-wkladki-ortopedyczne-indywidualne` → "Wkładki ortopedyczne" (shop category) | **Done:** the service is still offered; `/wkladki-ortopedyczne-na-wymiar` (editable in "Edytor stron") replaces the category redirect |
| Already a close match | the rest | Wózki inwalidzkie, Łóżka rehabilitacyjne, Schodołazy, Ortezy kolana → Kolano… | None |

The product-type categories existed in the 1 Nov redirect decisions (`korektory-wad-postawy`, `walkery`, `temblaki-na-reke`, `pasy-ciazowe`, `pasy-przepuklinowe`, `ortezy-dloni` …). `archived-category-targets.csv` then sent them to the body-part groups after the 5 Nov reorganisation. On staging they now 301 to `kregoslup-i-tulow`, `kostka-i-stopa` and `bark-i-ramie`. "Kręgosłup i tułów" has 382 products, and "korektor" appears 4 times on that page (196 on the old category).

### Missing products: recheck (11 Dec, after #315 and #317)

The table above is from the exports. Every old URL was then requested again on staging.

- **The 142 top-500 rows that landed on a category:**
  - 140 (1,557 clicks) now 301 to a product.
  - 2 (16 clicks) still go to a category:
    - `/kapcie-damskie-ania-befado-219d479-id-13577` → `/categories/obuwie`;
    - `/bokserki-meskie-ze-wstawkami-na-staw-biodrowy-id-8144` → `/categories/odziez-medyczna`.

    The staging sitemap has no matching Befado Ania slipper or hip-protector boxers.
- **All 230 URLs in `gsc-missing-products-20261210.csv` / `-20261211.csv`:**
  - 228 now 301 to a product.
  - The other 2 are the same two category redirects.
- **The 238 distinct product targets:**
  - All return 200, with no `noindex` and a self-referencing canonical.
  - 237 have Product structured data and a price; the 228 from the lists are all `InStock`.
  - The one without markup is `/products/stolik-do-wozka-inwalidzkiego` (8 clicks). It is a Timago item showing "Cena niedostępna", and pages without a price carry no Product markup by design.
  - For the 228 from the lists, every price is within 0.4–2.5× the old shop's price. The pages had 305–867 words of text in the HTML, median 477.

### Page by page (most-clicked pages, one of each kind)

| | Live ortezka.pl | New shop |
|---|---|---|
| **Homepage** title | Sprzęt i artykuły medyczne, wypożyczalnia rehabilitacyjna, pieluchomajtki - Poznań - Sklep medyczny Meta-Med | Ortezy, stabilizatory i odzież medyczna - Ortezka.pl |
| Homepage H1 | Internetowy sklep medyczny Ortezka.pl | Komfort i stabilizacja na każdy dzień |
| Homepage mentions: Meta-Med / Poznań / wypożyczal… | 6 / 14 / 10 | 0 / 2 / 3 |
| Homepage canonical | none | present, self |
| **Category** (156 clicks) | `/chusty-i-turbany-po-chemioterapii-cat-240`, title "Chusty i turbany po chemioterapii – …", 24 product links on page 1, plus a page 2 | `/categories/turbany-i-chusty`, title "Turbany i chusty - Ortezka.pl", 7 products; "chemioterapii" appears only inside product links. `/categories/turbany` and `/categories/chusty` also exist |
| **Category** (103 clicks) | `/korektory-postawy-cat-237`, title "Korektory Postawy - Pajączki - Prostotrzymacze - …", "korektor" 196× in the HTML | `/categories/kregoslup-i-tulow` (382 products), title "Kręgosłup i tułów - Ortezka.pl", "korektor" 4×; description is a generic template ("Przeglądaj kategorię … Sprawdź produkty …") |
| **Product** (100 clicks) | title "Bawełniany rękaw ochronny pod ortezę AM-RB - ortezka.pl", no meta description, Product + Offer | title "Rękaw ochronny pod ortezę AM-RB \| Reh4Mat - Ortezka.pl", meta description, Product + Offer + MerchantReturnPolicy + Breadcrumb, more text |
| Server response (single request, not field data) | 0.11–0.20 s, behind LiteSpeed and Cloudflare | 0.26–0.49 s |
| Homepage HTML size | 372 KB | 156 KB |

### Category tree

- Old sitemap: 240 non-product URLs (homepage, 9 CMS pages and about 230 categories).
- New sitemap: 1,108 categories. Every one has active products; the sitemap controller only lists categories with products (`app/Http/Controllers/SitemapController.php:143`).
  - 151 end in a number (`balkoniki-2`, `krzesla-transportowe-5`, `nosze-ewakuacyjne-3`).
  - 285 slugs are over 60 characters.
  - The first word of the slug: `seni24` 340, `zaopatrzenie` 57, `sanipur` 53, `corradomed` 34.

How much these pages overlap in products is not checked here. That they will compete for the same searches is an inference from the names; confirm it in Search Console ("Duplicate, Google chose different canonical") after the switch.

### Search queries (14 Dec)

Read in Search Console for the homepage (www and apex) and 12 old pages, 30 Sep - 12 Dec 2026. Google hides rare queries, so the listed clicks are fewer than each page's total.

| Old page | What people search (impressions) | Change |
|---|---|---|
| `/` (www and apex) | "sklep medyczny poznań" (3,290), "sklep ortopedyczny poznań" (1,426), "... jeżyce" (399) | Homepage text now says "medyczny i ortopedyczny" and "Jeżyce" |
| `/korektory-postawy-cat-237` | "pajączek na plecy" (13,431) | Title, meta and intro |
| `/chusty-i-turbany-po-chemioterapii-cat-240` | "chustki na głowę po chemioterapii" (590), "chusty onkologiczne" | Title, meta and intro. "Czapki po chemioterapii" (277) left out: no caps in the category |
| `/obuwie-ortopedyczne-cat-174` | "buty z twardą podeszwą" (509) | Title, meta and intro |
| `/peruki-po-chemioterapii-cat-249` | "peruki poznań" (674) | Title, meta and intro. Wigs are sold online only, so the text says that instead of naming a Poznań wig shop |
| `/schodolazy-cat-180` | All three listed queries with clicks are about renting | Redirects to the rental page; the category links there too |

Legginsy, temblaki, wózki inwalidzkie, walkery, wypożyczalnia and wkładki na wymiar already use the searched words. Clinic Dress is searched by brand name and is no longer sold.

## What to expect and watch

There will be no Change of Address, because the domain is unchanged; the redirects carry the signals. Week by week in Search Console:

- **Performance → Pages:** compare clicks to the same weeks before the switch (roughly 4,700 clicks per 5 weeks before).
  - A dip in weeks 1–2 is normal.
  - A page group that keeps falling after week 4 points to a content gap (items 1–3), not a technical one.
- **Pages → Soft 404:** old products that redirect to a category can show up here. From the top 500 only 2 are left; longer-tail ones will appear too. Every product you add or remap removes one.
- **Pages → Not found (404):** should grow only with URLs that were already 404.
- **Pages → Duplicate, Google chose different canonical:** watch for the numbered and supplier categories.
- **Enhancements → Product snippets / Merchant listings:** should fill with `/products/…` URLs. The new markup is richer than the old.
- **Crawl stats:** about 11,000 old and 16,900 new URLs will be crawled within weeks. Watch response time and 5xx errors, since the new origin answered slower than the cached live shop in this check.

The cutover steps themselves are in `docs/SEO_PRODUCTION_CUTOVER_RUNBOOK.md` and `docs/seo/search-console-launch.md`.

## Scope and method

- **Fetched:** both `robots.txt` files, both sitemaps, and 10 HTML pages (home, two categories and one product on each site; home and product on the new origin as `ortezka.pl`).
- **Status-only checks:** 300 old URLs on staging, their 67 targets, and the 63 that returned 404, on the live shop.
- **Search Console figures** are taken from the exports already in this folder (top 500 old pages by clicks over 3 months). Query-level data was added on 14 Dec (see "Search queries").
- **Not checked:**
  - real-user speed (PageSpeed Insights field data after the switch);
  - JavaScript rendering;
  - Google's chosen canonicals;
  - backlinks to old URLs outside the top 500 (Search Console → Links → Top linked pages).
- **Homepage clicks, settled 14 Dec:** the www address is found mostly through local shop queries, the apex address mostly through the brand "ortezka".
