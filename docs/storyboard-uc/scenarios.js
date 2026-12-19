// How to reach each captured screen. role: account; run(page, go, H) opens the screen (may return a URL label for the frame).
const BASE = 'http://127.0.0.1:8080/';
const S = {};
const aa = (key, run) => { S[key] = { role: 'aa', run }; };
const asR = (role) => (key, run) => { S[key] = { role, run }; };
const hoa = asR('hoa'), hod = asR('hod4'), drv = asR('drv'), staff = asR('staff'), none = asR('none');

// ---- UC001 Manage Driver Account
aa('UC001-A', async (p, go, H) => { await go('admin/users.php?tab=all'); await p.locator('main select').first().selectOption({ label: 'Driver' }); await H.click('Search', 'button'); });
aa('UC001-B', (p, go) => go('admin/add_driver.php'));
aa('UC001-C', (p, go) => go('admin/view_user.php?id=11'));
aa('UC001-D', (p, go) => go('admin/edit_user.php?id=11'));
// ---- UC002 Manage Vehicle
aa('UC002-A', (p, go) => go('admin/vehicles.php'));
aa('UC002-B', (p, go) => go('admin/add_vehicle.php'));
aa('UC002-C', (p, go) => go('admin/view_vehicle.php?id=6'));
// ---- UC003 Assign Request Task (+ UC009 Recommend Driver)
const openDrawer = async (p, go) => { await go('admin/assign_driver.php'); await p.locator('[data-assign-drawer="8"]').click(); await p.waitForTimeout(1500); };
aa('UC003-A', (p, go) => go('admin/assign_driver.php'));
aa('UC003-B', openDrawer);
aa('UC003-C', async (p, go) => { await openDrawer(p, go); for (const sel of await p.locator('select').all()) { const n = await sel.getAttribute('name'); if (/outbound|return/i.test(n || '')) await sel.selectOption({ index: 1 }).catch(() => {}); } await p.waitForTimeout(500); });
aa('UC003-D', async (p, go, H) => { await go('admin/vehicle_requests.php'); await p.locator('main select').first().selectOption({ label: 'Driver Assigned' }).catch(() => {}); await H.click('Filter', 'button'); });
aa('UC009-A', openDrawer);
aa('UC009-B', async (p, go) => { await openDrawer(p, go); await p.evaluate(() => { const el = [...document.querySelectorAll('select')].find((s) => /outbound/i.test(s.name)); if (el) el.scrollIntoView({ block: 'start' }); }); await p.waitForTimeout(400); });
aa('UC009-C', async (p, go) => { await openDrawer(p, go); await p.evaluate(() => { const el = [...document.querySelectorAll('*')].find((n) => n.children.length === 0 && /Excluded|not available|removed/i.test(n.textContent)); if (el) el.scrollIntoView({ block: 'center' }); }); await p.waitForTimeout(400); });
// ---- UC004 Manage Internal Task / UC005 Assign Internal Task
aa('UC004-A', (p, go) => go('admin/internal_tasks.php'));
aa('UC004-B', async (p, go, H) => { await go('admin/internal_tasks.php'); await H.click('Add Task', 'button'); });
aa('UC004-C', (p, go) => go('admin/task.php?id=22'));
aa('UC004-D', (p, go) => go('admin/internal_tasks.php?edit=22'));
aa('UC005-A', (p, go) => go('admin/internal_tasks.php'));
aa('UC005-B', async (p, go) => { await go('admin/internal_tasks.php'); await p.locator('[data-assign-modal="21"]').click(); await p.waitForTimeout(1200); });
aa('UC005-C', (p, go) => go('admin/task.php?id=23'));
// ---- UC006 / UC007 Welfare Duty
aa('UC006-A', (p, go) => go('admin/welfare.php'));
aa('UC006-B', async (p, go) => { await go('admin/welfare.php'); await p.locator('[data-form-modal]').first().click(); await p.waitForTimeout(1200); });
aa('UC006-C', (p, go) => go('admin/welfare.php?week=2026-12-21'));
aa('UC007-A', (p, go) => go('admin/welfare.php?week=2026-12-21'));
aa('UC007-B', async (p, go) => { await go('admin/welfare.php?week=2026-12-21'); await p.locator('[data-wf-choose]').first().click().catch(() => {}); await p.waitForTimeout(900); });
aa('UC007-C', (p, go) => go('admin/welfare.php'));
// ---- UC008 Replace Driver
aa('UC008-A', (p, go) => go('admin/schedule.php?view=day&date=2026-12-20'));
aa('UC008-B', (p, go) => go('admin/replace_driver.php?task=11'));
aa('UC008-C', async (p, go) => { await go('admin/replace_driver.php?task=11'); await p.locator('[data-pick-driver]').first().click().catch(() => {}); await p.locator('textarea').first().fill('The driver has a medical appointment.').catch(() => {}); await p.waitForTimeout(400); });
aa('UC008-D', (p, go) => go('admin/assign_driver.php?tab=replace'));
// ---- UC010 View Driver Schedule
aa('UC010-A', (p, go) => go('admin/schedule.php?view=day&date=2026-12-20'));
aa('UC010-B', (p, go) => go('admin/schedule.php?view=week'));
aa('UC010-C', (p, go) => go('admin/task.php?id=13'));
// ---- UC011 / UC012 Report
aa('UC011-A', (p, go) => go('admin/reports.php'));
aa('UC011-B', async (p, go, H) => { await go('admin/reports.php'); await p.locator('main select').first().selectOption({ index: 1 }); await H.click('Show', 'button'); });
aa('UC011-C', async (p, go) => { await go('admin/reports.php'); await p.evaluate(() => window.scrollBy(0, 500)); await p.waitForTimeout(300); });
aa('UC012-A', (p, go) => go('admin/reports.php'));
aa('UC012-B', (p, go) => go('admin/reports.php?type=workload&month=2026-12'));
aa('UC012-C', async (p, go, H) => { await go('admin/reports.php'); await p.locator('main select').first().selectOption({ index: 1 }); await H.click('Show', 'button'); });




// ================= Batch 2 =================
const { execFileSync } = require('node:child_process');
const fs = require('node:fs');
const path = require('node:path');
const emailPage = (php) => {   // renders an EmailTemplate to a file and returns its file URL
  const f = path.join(require('node:os').tmpdir(), 'dsms-mail-' + Math.abs([...php].reduce((a, c) => (a * 31 + c.charCodeAt(0)) | 0, 7)) + '.html');
  const root = path.resolve(__dirname, '../..');
  const html = execFileSync('php', ['-r', 'require "config/database.php"; $m = ' + php + '; echo $m["html"];'], { cwd: root }).toString();
  fs.writeFileSync(f, html); return 'file://' + f;
};
const mail = (key, php, label) => { S[key] = { role: 'none', run: async (p) => { await p.goto(emailPage(php)); return label; } }; };
const regStep1 = async (p, go, H) => { await go('register.php'); await p.fill('#staff_no', '9001'); await p.fill('#email', 'new.staff@uis.edu.my'); };
const regStep2 = async (p, go, H) => { await regStep1(p, go, H); await H.click('Request Code', 'button'); };
const devCode = async (p) => ((await p.locator('body').innerText()).match(/code is (\d{6})/) || [])[1] || '123456';
const regStep3 = async (p, go, H) => { await regStep2(p, go, H); await p.fill('#code', await devCode(p)); await H.click('Submit', 'button'); };
none('UC013-A', regStep1);
none('UC013-B', regStep2);
none('UC013-C', regStep3);
none('UC013-D', (p, go) => go('login.php'));
none('UC014-A', regStep1);
mail('UC014-B', 'EmailTemplate::code("482913", "register your account", 15)', 'mail.uis.edu.my/inbox/dsms-verification-code');
none('UC014-C', regStep2);
const fpStep1 = async (p, go) => { await go('forgot_password.php'); await p.fill('#staff_no', 'stf001'); await p.fill('#email', 'norliza@uis.edu.my'); };
const fpStep2 = async (p, go, H) => { await fpStep1(p, go); await H.click('Request Code', 'button'); };
none('UC015-A', fpStep1);
none('UC015-B', fpStep2);
none('UC015-C', async (p, go, H) => { await fpStep2(p, go, H); await p.fill('#code', await devCode(p)); await H.click('Submit', 'button'); });
staff('UC016-A', (p, go) => go('staff/dashboard.php'));
staff('UC016-B', (p, go) => go('profile.php'));
staff('UC017-A', (p, go) => go('staff/my_requests.php'));
staff('UC017-B', (p, go) => go('staff/request.php?id=7'));
aa('UC017-C', (p, go) => go('admin/vehicle_requests.php'));
const st3 = asR('staff3'); const st1 = staff;
const newReq = async (p, go, H) => { await go('staff/request_vehicle.php'); await p.locator('button:has-text("I understand")').click().catch(() => {}); await p.waitForTimeout(400); };
st3('UC018-A', newReq);
st3('UC018-B', async (p, go, H) => { await newReq(p, go, H); const d = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10); await p.fill('#depart_date', d(10)); await p.fill('#depart_time', '09:00'); await p.fill('#return_date', d(10)); await p.fill('#return_time', '13:00'); await p.fill('#no_of_passengers', '3'); await H.click('Check Availability', 'button'); });
st3('UC018-C', async (p, go, H) => { await newReq(p, go, H); const d = (n) => new Date(Date.now() + n * 864e5).toISOString().slice(0, 10); await p.fill('#depart_date', d(10)); await p.fill('#depart_time', '09:00'); await p.fill('#return_date', d(10)); await p.fill('#return_time', '13:00'); await p.fill('#no_of_passengers', '3'); await H.click('Check Availability', 'button'); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(400); });
st3('UC018-D', (p, go) => go('staff/my_requests.php'));
st3('UC019-A', (p, go) => go('staff/my_requests.php'));
mail('UC019-B', 'EmailTemplate::notification("Azman", "A new vehicle request from Siti Aishah binti Mohd Yusof (Car, Thu, 24 Dec 2026) is waiting for your approval.", "supervisor/approvals.php")', 'mail.uis.edu.my/inbox/dsms-new-request-for-approval');
hod('UC019-C', (p, go) => go('supervisor/approvals.php'));
hod('UC020-A', (p, go) => go('supervisor/approvals.php'));
mail('UC020-B', 'EmailTemplate::reminder("Azman", "#9: Van, Sun, 27 Dec 2026, 9:00 am", 24, "http://localhost/supervisor/approvals.php", 9)', 'mail.uis.edu.my/inbox/dsms-reminder-request-9');
hod('UC020-C', (p, go) => go('supervisor/approvals.php'));
st3('UC021-A', (p, go) => go('staff/my_requests.php'));
st3('UC021-B', (p, go) => go('staff/request.php?id=9'));
st3('UC021-C', async (p, go, H) => { await go('staff/request.php?id=9'); await H.click('Cancel', 'button,a'); });
st1('UC021-D', (p, go) => go('staff/my_requests.php'));
const dr = drv;
dr('UC022-A', (p, go) => go('driver/tasks.php'));
dr('UC022-B', (p, go) => go('driver/schedule_change.php'));
dr('UC022-C', async (p, go) => { await go('driver/schedule_change.php'); await p.fill('#start_date', '2027-01-10').catch(() => {}); await p.fill('#end_date', '2027-01-11').catch(() => {}); await p.fill('#reason', 'Family event').catch(() => {}); });
dr('UC023-A', (p, go) => go('driver/dashboard.php'));
dr('UC023-B', (p, go) => go('driver/tasks.php'));
dr('UC023-C', (p, go) => go('driver/task.php?id=26'));
dr('UC024-A', (p, go) => go('driver/task.php?id=26'));
dr('UC024-B', (p, go) => go('driver/task.php?id=26&report=1#report'));
dr('UC024-C', (p, go) => go('driver/task.php?id=1'));
dr('UC037-A', (p, go) => go('driver/tasks.php?tab=completed'));
dr('UC037-B', (p, go) => go('driver/task.php?id=1'));
dr('UC037-C', async (p, go) => { await go('driver/task.php?id=1'); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(300); });
dr('UC038-A', (p, go) => go('driver/task.php?id=1'));
dr('UC038-B', (p, go) => go('driver/task.php?id=1&edit=1'));
dr('UC038-C', async (p, go) => { await go('driver/task.php?id=1&edit=1'); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(300); });
staff('UC035-A', (p, go) => go('profile.php'));
staff('UC035-B', (p, go) => go('profile.php?edit=1'));
staff('UC035-C', (p, go) => go('profile.php'));
staff('UC036-A', (p, go) => go('profile.php'));
staff('UC036-B', (p, go) => go('profile.php?password=1'));
staff('UC036-C', (p, go) => go('profile.php'));

// ================= Batch 3 =================
const st2 = asR('staff2');
const modal = (sel) => async (p, go, H) => { await go('supervisor/approvals.php'); await p.locator(sel).first().click(); await p.waitForTimeout(1500); };
hod('UC025-A', (p, go) => go('supervisor/approvals.php'));
hod('UC025-B', modal('[data-review-modal]'));
hod('UC025-C', async (p, go, H) => { await modal('[data-review-modal]')(p, go, H); await p.locator('[data-reason-button="Reject"]').first().click().catch(() => {}); await p.waitForTimeout(700); });
hod('UC025-D', (p, go) => go('supervisor/approvals.php?tab=history'));
hoa('UC026-A', (p, go) => go('admin/approvals.php'));
hoa('UC026-B', async (p, go) => { await go('admin/approvals.php'); await p.locator('main a, main button').filter({ hasText: /Review|Details|View/ }).first().click().catch(() => {}); await p.waitForTimeout(1200); });
hoa('UC026-C', async (p, go) => { await go('admin/approvals.php'); await p.locator('main a, main button').filter({ hasText: /Reject/ }).first().click().catch(() => {}); await p.waitForTimeout(900); });
hoa('UC026-D', (p, go) => go('admin/approvals.php?tab=requests'));
hoa('UC027-A', (p, go) => go('admin/schedule_changes.php'));
hoa('UC027-B', async (p, go) => { await go('admin/schedule_changes.php'); await p.locator('main a, main button').filter({ hasText: /Review|Approve/ }).first().click().catch(() => {}); await p.waitForTimeout(900); });
hoa('UC027-C', async (p, go) => { await go('admin/schedule_changes.php'); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(300); });
hod('UC028-A', modal('[data-review-modal]'));
hod('UC028-B', async (p, go, H) => { await modal('[data-review-modal]')(p, go, H); await p.locator('textarea').first().fill('Approved for the faculty programme. Please keep the trip within the planned hours.').catch(() => {}); await p.waitForTimeout(400); });
st2('UC028-C', (p, go) => go('staff/request.php?id=15'));
staff('UC029-A', (p, go) => go('staff/dashboard.php'));
staff('UC029-B', (p, go) => go('notifications.php'));
staff('UC029-C', async (p, go) => { await go('notifications.php'); await p.locator('main a[href*="request.php"]').first().click().catch(() => {}); await p.waitForLoadState('load'); });
staff('UC030-A', (p, go) => go('notifications.php'));
staff('UC030-B', async (p, go) => { await go('notifications.php'); await p.locator('main input[type=checkbox]').first().check().catch(() => {}); await p.waitForTimeout(300); });
staff('UC030-C', async (p, go) => { await go('notifications.php'); await p.locator('main input[type=checkbox]').first().check().catch(() => {}); await p.locator('main button').filter({ hasText: /Delete/ }).first().click().catch(() => {}); await p.waitForTimeout(700); });
aa('UC031-A', async (p, go, H) => { await go('admin/users.php?tab=all'); await p.locator('main select').first().selectOption({ label: 'Staff' }); await H.click('Search', 'button'); });
aa('UC031-B', (p, go) => go('admin/view_user.php?id=8'));
aa('UC032-A', (p, go) => go('admin/view_user.php?id=8'));
aa('UC032-B', (p, go) => go('admin/edit_user.php?id=8'));
aa('UC032-C', (p, go) => go('admin/users.php?tab=pending'));
aa('UC033-A', (p, go) => go('admin/users.php?tab=pending'));
aa('UC033-B', (p, go) => go('admin/view_user.php?id=23'));
aa('UC033-C', async (p, go) => { await go('admin/view_user.php?id=23'); await p.evaluate(() => window.scrollTo(0, document.body.scrollHeight)); await p.waitForTimeout(300); });
aa('UC034-A', (p, go) => go('admin/pickup_locations.php'));
aa('UC034-B', async (p, go, H) => { await go('admin/pickup_locations.php'); await H.click('Add Pickup Location', 'button'); });
aa('UC034-C', async (p, go, H) => { await go('admin/pickup_locations.php'); await H.click('Update', 'a'); });
aa('UC034-D', (p, go) => go('admin/pickup_locations.php'));

module.exports = S;
module.exports.BASE = BASE;
