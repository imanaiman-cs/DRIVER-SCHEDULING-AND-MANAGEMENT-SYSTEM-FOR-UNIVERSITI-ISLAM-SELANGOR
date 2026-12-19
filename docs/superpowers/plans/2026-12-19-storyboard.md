# DSMS UX Storyboards Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Produce 10 wireframe UX storyboards of DSMS (PNG each, one combined PDF, one multi-page editable `.drawio`) for FYP Chapter 4.

**Architecture:** One data file (`storyboards.json`) describes every panel with a small vocabulary of wireframe components. `lib/shapes.js` turns data into neutral drawing primitives (rect, line, text, xbox, arrow). `lib/svg.js` and `lib/drawio.js` turn the same primitives into SVG and draw.io XML, so PNG, PDF and draw.io always match. `build.js` writes everything to `docs/storyboard/out/`.

**Tech Stack:** Node (built-in `node:test`, no new dependencies), pre-installed Playwright/Chromium for PNG and PDF.

**Spec:** `docs/superpowers/specs/2026-12-19-storyboard-design.md`

## Global Constraints

- Wireframe style, not screenshots: dark-grey (#333) 3px outlines, white fill, light-grey X boxes for images, line placeholders for text, accent blue `#0A9BDC` only for transition labels, one sans-serif font.
- Canvas 1920x1380 px, landscape, exported at 2x (deviceScaleFactor 2). 5 panels of 270 px with 100 px gaps; 4 panels use the same size, centred.
- Browser-window frame for web roles; phone frame only for the Driver storyboard (#6).
- Labels in English. Footer text: "Universiti Islam Selangor - Driver Scheduling and Management System". No third-party logo or branding.
- Every panel names the real page it represents (`page`, a repo-relative path) and the use case (`uc`).
- No new npm dependencies; do not touch the PHP system.
- Commits authored as the repository's configured user; no co-author or tool trailers.

## Review Focus

- A label longer than its box must wrap, not overflow the panel.
- A 4-panel storyboard must be centred, not left-aligned with empty space.
- `&`, `<`, `>` and `"` in any text must be escaped in SVG and in draw.io XML (file must still parse).
- An unknown component name or a missing `page` file must fail the build with the storyboard and panel number in the message.
- The `.drawio` file must have exactly 10 pages and open without repair (well-formed `mxfile` XML).
- The PDF has exactly 10 pages, one per storyboard.

---

## File Structure

- `docs/storyboard/storyboards.json` - all text and panel definitions
- `docs/storyboard/lib/shapes.js` - components and layout to primitives
- `docs/storyboard/lib/svg.js` - primitives to SVG string
- `docs/storyboard/lib/drawio.js` - primitives to draw.io XML
- `docs/storyboard/build.js` - validation, PNG, PDF, draw.io output
- `docs/storyboard/test/storyboard.test.js` - all tests (`node --test docs/storyboard/test`)
- `docs/storyboard/README.md` - how to edit and rebuild
- `.gitignore` - do not ignore `docs/storyboard/out/` (outputs are committed)

### Task 1: Data validator and data file

**Files:**
- Create: `docs/storyboard/storyboards.json`, `docs/storyboard/lib/validate.js`
- Test: `docs/storyboard/test/storyboard.test.js`

**Interfaces:**
- Produces: `validate(data, repoRoot) -> string[]` (list of error messages, empty when valid), exported from `lib/validate.js`. JSON shape:
  `{ "storyboards": [ { "id": 1, "title": string, "role": string, "frame": "browser"|"phone", "panels": [ { "title": string, "page": string, "uc": string, "screen": Component[], "action": string, "desc": string, "animation": string } ] } ] }`
  `Component` is `{ "c": name, ...props }` with names: `nav`, `title`, `form{fields:string[]}`, `button{text}`, `table{cols:string[],rows:number}`, `list{rows:number}`, `card{text}`, `image`, `badge{text}`, `tabs{items:string[]}`, `calendar`, `chart`, `banner{text}`, `ranked{names:string[]}`, `textarea`, `upload{text}`. `action` is the blue label on the arrow to the next panel (empty on the last panel).

- [ ] **Step 1: Write failing tests** in `storyboard.test.js`: `validate` returns `[]` for the real `storyboards.json`; it reports "storyboard 3 panel 2: unknown component 'foo'" for a bad name; reports a missing `page` file; reports a storyboard with fewer than 4 or more than 5 panels; reports `frame: "phone"` anywhere except storyboard 6; asserts the real file has 10 storyboards with panel counts `[4,5,4,5,4,5,5,4,4,4]`.
- [ ] **Step 2: Run** `node --test docs/storyboard/test` - Expected: FAIL (module/file missing).
- [ ] **Step 3: Implement `validate(data, repoRoot)`** in `lib/validate.js`, then write `storyboards.json` with the 10 storyboards below. Before writing a panel, open its `page` in the PHP repo and use the real field, button, column and status names found there (do not invent labels). `action` is the real button/link text.

| # | Title (role) | Panels: page |
|---|---|---|
| 1 | Register and sign in (Staff, UC013) | register.php enter staff ID and UIS email; register.php enter verification code; register.php set password, department, role; login.php then staff/dashboard.php |
| 2 | New vehicle request (Staff, UC018) | staff/dashboard.php; staff/request_vehicle.php trip details; staff/request_vehicle.php passengers, driver option, supporting document; staff/my_requests.php status Pending; staff/request.php status history |
| 3 | Department approval (HoD, UC025/028) | supervisor/dashboard.php; supervisor/approvals.php list; supervisor/approvals.php review and decision with reason; staff/request.php status Approved by HoD and notification |
| 4 | Assign vehicle and driver (AA, UC003/009) | admin/vehicle_requests.php waiting list; admin/assign_driver.php choose vehicle; same page, Stage 1 filtered and Stage 2 ranked drivers; same page, pick outbound and return driver; admin/vehicle_requests.php status Driver Assigned |
| 5 | Assignment approval (Head of Admin, UC026) | admin/approvals.php tabs; admin/approvals.php review assignment; admin/approvals.php approve or reject with reason; driver/dashboard.php driver notified |
| 6 | My Task and Task Report (Driver, UC023/024, phone) | driver/dashboard.php; driver/tasks.php; driver/task.php; driver/task.php task report; driver/tasks.php completed |
| 7 | Schedule change and Replace Driver (UC022/027/008) | driver/schedule_change.php; admin/schedule_changes.php approve; admin/vehicle_requests.php tasks back to Waiting for Driver; admin/replace_driver.php; admin/approvals.php approve replacement |
| 8 | Internal task and Welfare Duty (UC004-007) | admin/internal_tasks.php create; admin/internal_tasks.php assign driver; admin/welfare.php week schedule; admin/approvals.php approve |
| 9 | User and vehicle management (AA, UC001/002/031-033) | admin/users.php; admin/add_driver.php; admin/vehicles.php; admin/edit_vehicle.php status |
| 10 | Reports and notifications (UC011/012) | admin/reports.php filters; admin/reports.php results; notifications.php; admin/schedule.php driver schedule |

- [ ] **Step 4: Run** the tests - Expected: PASS.
- [ ] **Step 5: Commit** `git add docs/storyboard && git commit -m "Add storyboard data and validator"`.

### Task 2: Wireframe shapes and layout

**Files:**
- Create: `docs/storyboard/lib/shapes.js`
- Test: `docs/storyboard/test/storyboard.test.js`

**Interfaces:**
- Consumes: JSON shape from Task 1.
- Produces: `layoutStoryboard(sb) -> { width: 1920, height: 1380, shapes: Shape[] }`. `Shape` is one of `{t:'rect',x,y,w,h,r,fill,stroke,sw}`, `{t:'line',x1,y1,x2,y2,stroke,sw}`, `{t:'text',x,y,w,text,size,weight,anchor,fill}` (text already wrapped: one shape per line), `{t:'xbox',x,y,w,h}`, `{t:'arrow',points:[[x,y],...],stroke,sw}`, `{t:'label',x,y,w,h,text}` (blue rounded transition label). Also `wrap(text, maxChars) -> string[]`.

- [ ] **Step 1: Write failing tests:** `wrap` never returns a line longer than `maxChars` except for a single unbreakable word; every shape lies inside 0..1920 x 0..1380; for 4 panels the first panel's x equals the mirror of the last panel's right edge (centred); `layoutStoryboard` throws "storyboard N panel M: unknown component" on a bad component; for a 5-panel storyboard there are 4 `label` shapes and for 4-panel there are 3; a 90-character description produces more than one text shape and none extends beyond its panel width.
- [ ] **Step 2: Run** - Expected: FAIL.
- [ ] **Step 3: Implement** `shapes.js`: title block top-left (storyboard number, title, role), panels at y=300 (270x420 frame, browser frame has a 3-dot bar and address line, phone frame has rounded corners and notch), numbered heading above each panel, description under it (wrap at 24 chars), bold "Animation" + text below that, blue labels centred on the gap with an `arrow` from left panel to right panel, footer text bottom-left. One function per component name, drawing inside the frame's content box.
- [ ] **Step 4: Run** - Expected: PASS.
- [ ] **Step 5: Commit** `git commit -m "Add wireframe layout engine"`.

### Task 3: SVG, PNG and PDF output

**Files:**
- Create: `docs/storyboard/lib/svg.js`, `docs/storyboard/build.js`
- Test: `docs/storyboard/test/storyboard.test.js`

**Interfaces:**
- Consumes: `layoutStoryboard` (Task 2), `validate` (Task 1).
- Produces: `toSvg(layout) -> string`; `build.js` CLI `node docs/storyboard/build.js` writes `out/storyboard-01-<slug>.svg|png` ... `-10-`, and `out/DSMS_Storyboards.pdf`; exits non-zero printing every validation error before drawing anything.

- [ ] **Step 1: Write failing tests:** `toSvg` output parses as XML (use `node:util` or a regex-free check by loading it in Playwright's `page.setContent` and reading `document.querySelector('parsererror')` is null); text containing `A & B <x> "q"` appears escaped; svg root has `viewBox="0 0 1920 1380"`.
- [ ] **Step 2: Run** - Expected: FAIL.
- [ ] **Step 3: Implement** `svg.js` (escape text, system sans-serif font stack) and `build.js` (Playwright: for each storyboard `page.setContent` the SVG, screenshot PNG at deviceScaleFactor 2; PDF from one HTML page with 10 `page-break-after` sections sized 1920x1380px).
- [ ] **Step 4: Run** `node docs/storyboard/build.js` - Expected: 10 PNG files non-empty, PDF exists; `node --test docs/storyboard/test` PASS. Add a test asserting the PDF contains 10 occurrences of `/Type /Page` (excluding `/Pages`).
- [ ] **Step 5: Commit** `git commit -m "Render storyboards to SVG, PNG and PDF"`.

### Task 4: draw.io output

**Files:**
- Create: `docs/storyboard/lib/drawio.js`
- Modify: `docs/storyboard/build.js`
- Test: `docs/storyboard/test/storyboard.test.js`

**Interfaces:**
- Consumes: `layoutStoryboard`.
- Produces: `toDrawio(layouts: Layout[], names: string[]) -> string` (an `<mxfile>` with one `<diagram name=...>` per storyboard, uncompressed XML). Mapping: rect to rounded rectangle cell; line to edge with no arrow; text to text cell (`whiteSpace=wrap`); xbox to a rectangle plus two diagonal lines; label to blue rounded cell with white text; arrow to edge with endArrow. `build.js` writes `out/DSMS_Storyboards.drawio`.

- [ ] **Step 1: Write failing tests:** output parses as XML; has exactly 10 `<diagram` elements named after the storyboard titles; every `<mxCell>` id is unique within its diagram; text `A & B <x> "q"` round-trips escaped; each diagram contains as many text cells as the layout has `text` and `label` shapes.
- [ ] **Step 2: Run** - Expected: FAIL.
- [ ] **Step 3: Implement** `toDrawio` and call it from `build.js`.
- [ ] **Step 4: Run** the tests - Expected: PASS. Then open the generated `.drawio` structure sanity check: first page contains the title text of storyboard 1.
- [ ] **Step 5: Commit** `git commit -m "Add editable draw.io export"`.

### Task 5: Visual QA, README and handover

**Files:**
- Create: `docs/storyboard/README.md`
- Modify: `docs/storyboard/storyboards.json` (only wording or layout fixes found in QA)

- [ ] **Step 1:** View all 10 PNGs. For each, check: no text clipped or overlapping, arrows reach the next panel, blue labels readable, panel titles match the page they name, footer present. Fix the data or `shapes.js` for every defect and rebuild; add a regression test for any layout bug fixed in `shapes.js`.
- [ ] **Step 2:** Write `README.md`: how to edit `storyboards.json`, component vocabulary, `node docs/storyboard/build.js`, how to open the `.drawio`, how to paste PNGs into Word.
- [ ] **Step 3: Run** the full test command `node --test docs/storyboard/test` and `node docs/storyboard/build.js` - Expected: all PASS, 10 PNG + PDF + drawio regenerated with no diff afterwards.
- [ ] **Step 4: Commit** `git commit -m "Add storyboard README and QA fixes"`. Do not push until the author asks.
