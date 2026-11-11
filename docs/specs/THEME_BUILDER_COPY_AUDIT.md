# Theme Builder copy audit (Phase 0.2)

Generated from source on 9 November 2026. Counts are case-insensitive whole-word matches in the builder files. They include code and comments, so they are a rough signal. What matters is the visible text an owner reads.

| Term | themes-builder.php | editor-app.js | friendly-inspector.js | i18n-en.js | Total |
|---|---|---|---|---|---|
| class | 610 | 55 | 337 | 0 | 1002 |
| component | 1 | 332 | 214 | 0 | 547 |
| section | 46 | 235 | 100 | 8 | 389 |
| HTML | 11 | 66 | 65 | 0 | 142 |
| node | 1 | 111 | 29 | 0 | 141 |
| draft | 20 | 76 | 2 | 2 | 100 |
| slug | 12 | 73 | 8 | 0 | 93 |
| JSON | 1 | 89 | 2 | 0 | 92 |
| px | 4 | 38 | 37 | 0 | 79 |
| CSRF | 3 | 51 | 0 | 0 | 54 |
| checksum | 0 | 52 | 0 | 0 | 52 |
| payload | 0 | 51 | 0 | 0 | 51 |
| CSS | 7 | 43 | 0 | 0 | 50 |
| publish | 10 | 35 | 0 | 3 | 48 |
| layer | 2 | 27 | 6 | 0 | 35 |
| token | 1 | 28 | 0 | 0 | 29 |
| selector | 0 | 26 | 0 | 0 | 26 |
| inspector | 3 | 10 | 7 | 1 | 21 |
| revert | 1 | 13 | 0 | 2 | 16 |
| schema | 0 | 12 | 0 | 0 | 12 |
| DOM | 0 | 8 | 3 | 0 | 11 |
| hex | 0 | 4 | 5 | 0 | 9 |
| endpoint | 0 | 3 | 0 | 0 | 3 |
| migration | 0 | 2 | 0 | 0 | 2 |
| trait | 1 | 1 | 0 | 0 | 2 |
| rollback | 0 | 1 | 0 | 0 | 1 |

## What to do with each term

- **section / area:** Simple mode should say Area. Keep the word section in code. The v2 rail already says Add and Look.
- **component / node / selector / trait / layer / inspector:** never visible in Simple. Keep them only in Pro tools, or reword as Item or Part.
- **CSS / HTML / px / hex / JSON / schema / payload / endpoint / DOM / class:** must not appear in Simple. Move to Pro tools or to More options.
- **checksum / CSRF / token / migration / slug / rollback:** error and internal terms. Replace with plain sentences (see plainByCode in editor-app.js).
- **draft / publish / revert:** use Private changes, Publish and Discard my changes. v2 already does this in the top bar, banner and Studio Home.

## Next steps

1. Replace visible strings in the template and i18n-en.js with the plain words above.
2. Keep the terms in code comments and identifiers unchanged.
3. Re-run this audit after each phase. The count of visible developer terms in Simple mode should fall to zero.
