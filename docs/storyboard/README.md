# DSMS UX storyboards (Chapter 4)

Ten wireframe storyboards of the system, one per module, in the style of a UX storyboard: numbered panels, blue
labels for the user action between panels, a description and an "Animation" line under each panel.

## Output (`out/`)
| File | Use |
|---|---|
| `storyboard-NN-<name>.png` | 3840x2760 px image for each storyboard. Paste into Word (Insert > Pictures), landscape page, width 100%. |
| `DSMS_Storyboards.pdf` | All 10 storyboards, one per page. |
| `DSMS_Storyboards.drawio` | Editable. Open at diagrams.net (File > Open from > Device) or in draw.io Desktop. One page per storyboard. |
| `storyboard-NN-<name>.svg` | Vector version of each storyboard. |

## Change the text or a panel
1. Edit `storyboards.json`. Each panel has `title`, `page` (real file in this repo), `uc`, `screen` (wireframe parts),
   `action` (blue label to the next panel, empty on the last panel), `desc` and `animation`.
2. Wireframe parts for `screen`: `nav`, `title`, `form {fields}`, `button {text}`, `table {cols, rows}`, `list {rows}`,
   `card {text}`, `image`, `badge {text}`, `tabs {items}`, `calendar`, `chart`, `banner {text}`, `ranked {names}`,
   `textarea`, `upload {text}`.
3. Rebuild: `node docs/storyboard/build.js`  (needs Node and the pre-installed Playwright/Chromium).
4. Test: `node --test docs/storyboard/test/*.test.js`

The build stops with the storyboard and panel number if a page file is missing, a part name is unknown, a panel has too
much content for its frame, or a storyboard does not have 4 or 5 panels.

PNG, PDF and draw.io are all built from the same data, so they always match.
