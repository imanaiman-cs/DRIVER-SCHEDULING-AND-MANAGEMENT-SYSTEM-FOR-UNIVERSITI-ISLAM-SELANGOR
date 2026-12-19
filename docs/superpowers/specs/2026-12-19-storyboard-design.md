# DSMS UX Storyboards for Chapter 4 (Findings and Results) - design

## Intent and why
The FYP report's Chapter 4 needs a set of UX storyboards that show, module by module, how each user moves through the
finished DSMS. The panel should see the flow of each use case at a glance. The visual language follows the reference
image the author supplied (numbered panels, wireframe screens, blue transition labels, a description and an
"Animation" line under each panel).

## Goals
- 10 storyboards, one per module, each 4-5 panels (table below), covering UC001-UC034 by module.
- Wireframe sketches in the reference style: grey outline, X boxes for images, line placeholders for text. Not screenshots.
- Each panel is traceable to a real screen and use case in the system (labels use the real page and button names).
- Output ready to paste into a Word report: one high-resolution PNG per storyboard, plus one combined PDF.
- An editable draw.io version of the same storyboards (author's request): one `.drawio` file with one page per storyboard, opened and edited in diagrams.net.
- Sources kept in the repo so labels can be corrected and the images re-exported.

## Non-goals
- No real screenshots, no live system capture.
- No clickable prototype, no changes to the PHP system.
- No Malay version (labels in English, my call: the report is technical; easy to translate later because text lives in one data file).

## Anti-goals
- Do not copy the reference's logo or branding (Interaction Design Foundation). The footer names UIS and DSMS only.
- A storyboard that shows screens or buttons the system does not have is a failure, even if it looks good.

## Constraints
- Work in the repo (PHP system, Node already present for Tailwind). Rendering uses the pre-installed Playwright/Chromium.
- Roles: Staff, Head of Department, Driver, Administrative Assistant, Head of Admin.

## Approaches considered
- A. Real screenshots in a composed layout: rejected by the author (wants wireframes).
- B. Wireframe sketches drawn as SVG/HTML, exported to PNG/PDF: **chosen**. Closest to the reference, editable text, reproducible.
- C. Composed by hand in Figma/Canva: slower, depends on outside connectors, no better for Word.

## Design
**Storyboards** (panels in brackets):
1. Register and sign in (UC013) - Staff [4]
2. New vehicle request (UC018) - Staff [5]
3. Department approval (UC025/028) - Head of Department [4]
4. Assign vehicle and driver with two-stage recommendation (UC003, UC009) - Administrative Assistant [5]
5. Assignment approval (UC026) - Head of Admin [4]
6. My Task and Task Report (UC023/024) - Driver [5]
7. Schedule change and Replace Driver (UC022/008/027) - Driver, AA, Head of Admin [5]
8. Internal task and Welfare Duty (UC004-007) - AA, Head of Admin [4]
9. User Account and Vehicle management (UC001/002/031-033) - AA [4]
10. Reports and notifications (UC011/012) - Head of Admin, all [4]

**Panel anatomy** (as in the reference): number and title above; wireframe screen; blue rounded label on the arrow
between panels naming the user action; below it a 2-4 line description and an "Animation" line (for example "Status badge
changes to Driver Assigned", "None").

**Frames:** browser-window frame for web roles; phone frame for the Driver storyboard (drivers use phones).
**Style:** dark-grey 3px outlines, white fill, light-grey X placeholders, one accent blue for transition labels, single
sans-serif font. Landscape A4-ratio canvas, exported at 2x.

**Build:** `docs/storyboard/storyboards.json` (all text), `docs/storyboard/template.html` (draws panels and wireframes from
the data), `docs/storyboard/render.js` (Playwright: one PNG per storyboard into `docs/storyboard/out/`, plus
`DSMS_Storyboards.pdf`), and `docs/storyboard/make_drawio.js` (builds `DSMS_Storyboards.drawio` from the same JSON: panels, wireframe shapes, blue transition labels and text as native, editable draw.io shapes). One data file feeds PNG, PDF and draw.io, so the three always match.

## Decisions made by me (author can overturn)
- draw.io: a single multi-page file (one page per storyboard) rather than 10 files;
- English labels; browser frame for web roles, phone frame for Driver; panel counts as in the table; folder `docs/storyboard/`.
- Wireframe contents follow the actual pages (names checked against the PHP pages before drawing).

## Left to the builder
Exact wireframe layout of each panel, wording of descriptions and animation lines, and the visual QA pass on the PNGs.
