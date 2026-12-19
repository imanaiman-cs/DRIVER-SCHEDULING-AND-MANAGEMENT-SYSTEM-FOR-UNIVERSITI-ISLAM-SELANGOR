# Use-case storyboards (FYP Chapter 4)

One wireframe storyboard per use case (UC001-UC038, 122 screens). Each screen is the real page,
rendered with Playwright and converted to grey wireframe shapes inside a browser frame.

Outputs in `out/`: one PNG/SVG per use case, `DSMS_Use_Case_Storyboards.pdf` (38 pages) and
`DSMS_Use_Case_Storyboards.drawio` (38 pages, editable in diagrams.net).

Rebuild:

1. Load `database.sql` into MySQL and run `DSMS_ENV=development php -S 127.0.0.1:8080 -t .`
   (point `config/local.php` at the DB). Reload the SQL before each capture run; captures approve/submit things.
2. `node docs/storyboard-uc/capture.js [UCxxx ...]` writes `captures/*.json` (scenarios in `scenarios.js`).
3. `node docs/storyboard-uc/build.js [UCxxx ...]` writes `out/` (use cases in `usecases.json`).
