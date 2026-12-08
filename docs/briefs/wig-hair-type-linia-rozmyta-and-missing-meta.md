# Brief: wig filter gaps and products without a usable meta description

Two independent tasks in the konji-shop Laravel repo. Each ends in its own PR. Do task A first; it is smaller.

## Working rules (from the owner, follow exactly)

- **Run git through WSL**: `wsl.exe -d ubuntu -- bash -lc "cd ~/PhpstormProjects/konji-shop && …"`. The Windows UNC path gives "dubious ownership".
- **Pushing**: use the `Thomas-Macheychuk-dev` token over HTTPS. Don't switch the active gh account.
  ```
  export GH_TOKEN=$(gh auth token --user Thomas-Macheychuk-dev) && GIT_TERMINAL_PROMPT=0 git -c credential.helper= -c 'credential.helper=!gh auth git-credential' push https://github.com/Thomas-Macheychuk-dev/konji-shop.git <branch>
  ```
- **PRs**: `gh pr create --repo Thomas-Macheychuk-dev/konji-shop --body-file <file>`. Write commit messages and PR bodies to files first; `$` and backticks get mangled inside `bash -lc "…"`.
- **Tests**: `php8.5 vendor/bin/pest …`. PHP 8.6 breaks HTTP tests. Tests are SQLite-only; don't try to run them on MySQL.
- **Formatting**: run `php8.5 vendor/bin/pint <files>` before committing.
- **Git Bash `sed -i`** on the `//wsl.localhost/...` path leaves `.msys*` temp files. Check `git status --short` before staging.
- **Server access**: you have none. The owner runs every server command and pastes the output. On the server it is always `docker compose -f docker-compose.prod.yml exec app php artisan …`; plain `docker compose` hits a stray dev stack.
- **Preview before write**: every data change gets a read-only preview first. The owner pastes it, you review it, and only then does `--write` run. Data-changing commands write a backup and support `--rollback=`.
- **CI**: GitHub billing is locked, so CI doesn't run. The owner merges with "Merge without CI"; don't wait for checks.
- **Staging**: Konji runs at https://staging.ortezka.pl. Production `ortezka.pl` is still the old shop.

## Task A: better wig hair types, and the "Linia rozmyta" filter

Context: `wigs:filters` (`app/Console/Commands/AssignWigFiltersCommand.php`) gives peruka.pl / twojaperuka.pl products their filter attributes. The definitions live in `app/Services/Wigs/WigFilterAttributes.php`. Tests are in `tests/Feature/Wigs/WigFiltersTest.php`. Read the class docblocks first; they explain the data flow.

### A1. Hair type from the product name is too generic

- `WigFilterAttributes::hairTypeFromName()` maps every natural or remy name to `Włosy naturalne`.
- peruka.pl's own filter has `Włosy naturalne słowiańskie`, `Włosy naturalne europejskie` and `Włosy naturalne azjatyckie`.
- In the last run, 85 products got the generic value, many with "słowiańsk…" in the name (e.g. `dop-200-55-wlos-slowianski-30-8-12`).

Change it to return, in this order:
1. `Włosy mieszane` for "mieszan"
2. `Włosy syntetyczne termoodporne` for "termoodporn"
3. `Włosy syntetyczne` for "syntety"
4. `Włosy naturalne słowiańskie` for "słowiańsk" / "slowiansk"
5. `Włosy naturalne europejskie` for "europejsk"
6. `Włosy naturalne azjatyckie` for "azjatyck"
7. `Włosy naturalne` for other natural/remy names

Extend the `tells the hair type from a wig name` dataset.

Leave the twojaperuka.pl subcategory mapping (`Włosy naturalne`) as it is; its subcategory doesn't say the origin.

### A2. Add peruka.pl's "Linia rozmyta" filter

peruka.pl filter id 15 ("Linia rozmyta", a soft lace hairline) has one value, `84 = Tak`, on the `peruki` and `toppery` categories. It is deliberately skipped today:
- see the `PERUKA_FILTERS` docblock in `WigFilterAttributes`;
- the test asserts `UNKNOWN_FILTER peruki 15` and that the crawler reads filter 15 but doesn't fetch it.

Do this:
- Add an attribute constant, e.g. `LACE_LINE = 'linia-rozmyta'`, to `ATTRIBUTES`. Use name `Linia rozmyta` and a position after Baza, e.g. 45. Map `15 => self::LACE_LINE` in `PERUKA_FILTERS`. It describes the model, so don't add it to `PER_COLOUR`.
- Update the docblocks and the tests:
  - `UNKNOWN_FILTER peruki 15` must go;
  - the crawler test expectation for filter 15 changes;
  - a test product with filter 15 must get `linia-rozmyta = Tak`.
- The sidebar (`resources/views/components/storefront/listing-filters.blade.php`) renders any attribute with a `filter_position` automatically. A one-value filter shows as a single checkbox, which is fine.

### Server steps after the PR is merged and deployed (owner runs them)

1. Run a fresh preview: `wigs:filters --samples=30`. It must re-crawl because filter 15 was never fetched, and it takes several minutes.
2. Review the output:
   - `Linia rozmyta: Tak=…` appears, and its count is plausible: hundreds, not thousands;
   - the hair type split now shows the specific natural types;
   - `FAILED=0`;
   - no `UNKNOWN_FILTER` for 15.
3. Then `wigs:filters --from=catalogue-repairs/wig-filters-crawl.json --write`.
4. Check on staging: `/categories/peruki-damskie` shows the "Linia rozmyta" filter in the sidebar, and ticking it narrows the list.

## Task B: products whose meta description can't be rebuilt

Context: `seo:product-meta-descriptions` (`app/Console/Commands/RebuildProductMetaDescriptionsCommand.php`, logic in `app/Support/Seo/ProductMetaDescription.php`) rebuilds weak meta descriptions from the product description. It needs at least `MIN_LENGTH` = 70 characters of usable sentences. The last production run reported:

```
WEAK_META=240 REBUILT_META=64 NO_USABLE_DESCRIPTION=176
  NO_SOURCE wojdak=37 ortezka-old=37 sanipur=35 rehafund=27 iconic=17 corradomed=9 peruka=5 antar=4 eldan=2 vermeiren=1
```

These 176 active products keep a weak or empty meta description.

### B1. Find out why, per source (no code yet)

1. Ask the owner to run this and paste the output: `seo:product-meta-descriptions --samples=0 --show-unusable=8`. It prints, per source, the product, its current meta (`OLD:`) and its description text (`TEXT(n):`).
2. Sort the products into reasons, for example:
   - no description at all;
   - description only headings, tables or bullet fragments, which `units()` drops;
   - text under 70 characters;
   - promo or boilerplate that `ShopPromoText` / `removeSupplierPhrases()` strips;
   - something the parser gets wrong.
3. Write the findings as a short table in the PR description or in chat. Then propose an approach and get the owner's yes before building it.

### B2. Likely approach (confirm with the owner after B1)

**Parser misses:** where usable text exists but the parser misses it (e.g. a description written as a list or table of features), fix `ProductMetaDescription` so it uses that text. Keep the existing tests green.

**No text at all:** add a fallback in `ProductMetaDescription::build()` that composes a factual meta description from structured data. Keep it under the existing length limits. The data:
- product name;
- brand (`App\Services\Products\ProductBrandAttribute` / the `producent` attribute);
- primary category name;
- a few key attributes such as size range, material or compression class.

The fallback should:
- read as Polish prose, e.g. `{Name} marki {Brand} – {category}. {Key facts}. Sprawdź dostępne rozmiary i warianty.`;
- avoid made-up claims and ALL CAPS;
- trigger only when no description text qualifies.

It needs access to the product's relations, so the command must eager-load them. Check `chunkById` stays efficient.

**Optional, owner's call:** for `wojdak`, `sanipur` and `rehafund`, check whether their importers or scrapers (under `app/Services/<Supplier>/`) dropped a description the supplier page has. If so, report it as a separate follow-up instead of fixing it here.

### Server steps after the PR is merged and deployed

1. Preview: `seo:product-meta-descriptions --samples=30 --show-unusable=3`. Review `REBUILT_META`, check that `NO_USABLE_DESCRIPTION` drops, and read the sample `NEW:` texts for quality and grammar.
2. Then `--write`. It prints a `BACKUP=` path for `--rollback=`.
3. Spot-check a few products on staging: view the source and check `<meta name="description">`.

## Done when

- **Task A:** merged, the filters rewritten on the server, and the "Linia rozmyta" filter visible and working on staging.
- **Task B:** the findings agreed with the owner, the fix merged, the meta descriptions rebuilt on the server, and `NO_USABLE_DESCRIPTION` clearly lower, with the remaining products explained.
