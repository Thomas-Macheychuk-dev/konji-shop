# Product-type orthosis subcategories (11 December 2026)

## Why

Old ortezka.pl categories with Search Console traffic named a product type ("Korektory postawy", "Buty typu Walker", "Temblaki" …). The 5 November reorganisation folded them into body-part groups, so their 301s landed on pages such as "Kręgosłup i tułów" (382 products) that hardly mention what people searched for.

See `migration-impact-20261211.md`, item 2: 322 of the 1,285 clicks landing on categories were affected.

## What changes

**`catalogue:seo-subcategories`** adds eight subcategories inside the body-part groups (`App\Support\Catalogue\OrthosisSubcategory`):

| Subcategory | Group | Old URL (clicks, 3 months) | Products on staging (by slug, 11 Dec) |
|---|---|---|---|
| `korektory-postawy` Korektory postawy | Kręgosłup i tułów | `/korektory-postawy-cat-237` (103) | 22 |
| `pasy-ciazowe` Pasy ciążowe i poporodowe | Kręgosłup i tułów | `/pasy-ciazowe-cat-233` (19) | 12 |
| `pasy-przepuklinowe` Pasy przepuklinowe | Kręgosłup i tułów | `/pasy-przepuklinowe-cat-185` (4) | 23 |
| `walkery` Walkery (buty typu walker) | Kostka i stopa | `/buty-typu-walker-cat-221` (34) | 46 |
| `ortezy-na-opadajaca-stope` Ortezy na opadającą stopę | Kostka i stopa | `/ortezy-na-opadajaca-stope-cat-223` (17) | 12 |
| `temblaki` Temblaki | Bark i ramię | `/temblaki-cat-219` (27) | about 37 |
| `ortezy-palcow` Ortezy palców | Nadgarstek i dłoń | `/ortezy-palca-cat-217` (16) | about 50 |
| `ortezy-kciuka` Ortezy kciuka | Nadgarstek i dłoń | `/ortezy-kciuka-cat-218` (16) | 41 |

How the command builds them:

- **Category rows:**
  - `walkery`, `pasy-ciazowe`, `pasy-przepuklinowe` and `temblaki` are archived supplier categories; the command reactivates and moves those rows.
  - The other four are new.
- **Products:**
  - A subcategory holds exactly the products of its group that its name rules place.
  - Stale links a reused row still had are removed.
  - Products keep their group link, so the groups list the same products as before.
- **Primary category:** a product whose primary category was the group gets the first matching subcategory as primary, so its breadcrumb names the product type. Primaries outside the orthosis groups are kept.
- **Rename:** `turbany-i-chusty` becomes "Turbany i chusty po chemioterapii". All seven of its products are chemotherapy turbans and scarves.

**Other code changes:**

- Copy for all nine pages is in `resources/content/category-copy.pl.php`. The copy only shows once the database name matches, so it appears after the command runs.
- The archived `korektory-wad-postawy` and `temblaki-na-reke` redirect to the new subcategories. Until those exist, they redirect to the group, as now.
- `catalogue:reorganise` no longer archives the new subcategories if it is run again.

**Legacy redirect map.** These now point to the new subcategories:

- old category URLs `-cat-237`, `-219`, `-221`, `-233`, `-185`, `-223`, `-217`, `-218`;
- old product URLs whose breadcrumb ran through those categories.

Three more changes:

- `/inhalatory-i-nebulizatory-cat-143` goes to `nebulizatory-i-inhalatory` instead of "Tlenoterapia".
- `/turbany-po-chemioterapii-cat-241` and `/chusty-po-chemioterapii-cat-242` go to the chemotherapy category instead of the 559 fashion turbans and the MISU scarves.
- Categories created after the 31 October snapshot are listed in `scripts/seo/legacy-category-map-20261101/added-categories.csv`.

The map keeps the same 14,946 rules and 9,933 ID rules; only targets changed, and the gate checksum is updated.

## Deploy

1. Merge and deploy as usual. Until step 3, run soon after:
   - the four new targets (`korektory-postawy`, `ortezy-na-opadajaca-stope`, `ortezy-palcow`, `ortezy-kciuka`) return 404 on staging;
   - the four reused ones still redirect to their group.

   `ortezka.pl` still points at the old shop, so only staging sees this.
2. Preview on the server and paste the output back for review:

   ```bash
   docker compose -f docker-compose.prod.yml exec app php artisan catalogue:seo-subcategories
   ```

   Check every `+ product=` line under each subcategory, and every `- product=` line (stale links on the four reused rows).
3. Apply:

   ```bash
   docker compose -f docker-compose.prod.yml exec app php artisan catalogue:seo-subcategories --write
   ```

   It prints `BACKUP=catalogue-repairs/seo-subcategories-….json`. To undo:

   ```bash
   docker compose -f docker-compose.prod.yml exec app php artisan catalogue:seo-subcategories --rollback=<that path>
   ```

4. Spot-check on staging:
   - `/categories/korektory-postawy` and `/categories/walkery` return 200 and list their products;
   - `/korektory-postawy-cat-237` returns 301 to `/categories/korektory-postawy`;
   - `/categories/korektory-wad-postawy` returns 301 to the same page.

The command is idempotent: run again, it reports `action=keep` and `add=0 remove=0`. Products imported later are not placed automatically; rerun it after a large orthosis import.
