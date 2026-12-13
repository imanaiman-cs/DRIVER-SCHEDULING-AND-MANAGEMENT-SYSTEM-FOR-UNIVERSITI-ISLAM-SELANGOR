-- Populates the full Universiti Islam Selangor (UIS) organisation directory (45 offices, faculties,
-- divisions, centres and institutes based on https://www.uis.edu.my/direktori) while keeping IDs 1..7
-- intact for existing accounts, requests and tests.
-- Safe to run multiple times:   mysql -uroot dsms_db < database/migrations/2026-12-13-uis-departments.sql

-- Executive / TNC offices and CIO office (top-level under Office of the Vice-Chancellor, ID 1)
INSERT IGNORE INTO department (department_id, department_name, parent_department_id, status) VALUES
 (8,  'Office of the Deputy Vice-Chancellor (Academic & Internationalisation)', 1, 'Active'),
 (9,  'Office of the Deputy Vice-Chancellor (Student Affairs & Alumni)', 1, 'Active'),
 (10, 'Office of the Deputy Vice-Chancellor (Research, Community & Industry Network)', 1, 'Active'),
 (11, 'Office of the Chief Information Officer (CIO)', 1, 'Active');

-- Align existing demo faculty/division IDs 3, 4, 6 to their real TNC parents (IDs preserved)
UPDATE department SET parent_department_id = 8 WHERE department_id = 3 AND parent_department_id = 1;
UPDATE department SET parent_department_id = 9 WHERE department_id = 4 AND parent_department_id = 1;
UPDATE department SET department_name = 'Faculty of Creative Multimedia and Computing (FMKK)', parent_department_id = 8
 WHERE department_id = 6 AND department_name = 'Faculty of Science and Technology';

-- Divisions under Office of the Vice-Chancellor (1)
INSERT IGNORE INTO department (department_id, department_name, parent_department_id, status) VALUES
 (12, 'Corporate Communications Division', 1, 'Active'),
 (13, 'Business Development Division', 1, 'Active'),
 (14, 'Strategic Planning and Quality Division', 1, 'Active'),
 (15, 'Internal Audit Division', 1, 'Active'),
-- Faculties & academic centres under TNC (Academic & Internationalisation) (8)
 (16, 'Faculty of Islamic Civilisation Studies (FPPI)', 8, 'Active'),
 (17, 'Faculty of Shariah and Law (FSU)', 8, 'Active'),
 (18, 'Faculty of Economics, Accountancy and Management (FEPP)', 8, 'Active'),
 (19, 'Faculty of Social Sciences (FSS)', 8, 'Active'),
 (20, 'Centre for Postgraduate Studies (PPS)', 8, 'Active'),
 (21, 'Matriculation Centre', 8, 'Active'),
 (22, 'Centre for Learning', 8, 'Active'),
 (23, 'Centre for International Relations', 8, 'Active'),
-- Divisions & centres under TNC (Student Affairs & Alumni) (9)
 (24, 'Student Residential Management Division', 9, 'Active'),
 (25, 'Alumni Division', 9, 'Active'),
 (26, 'Sports Centre', 9, 'Active'),
 (27, 'Al-Azhar Mosque', 9, 'Active'),
-- Centres & institutes under TNC (Research, Community & Industry Network) (10)
 (28, 'Research Management and Innovation Centre (RMIC)', 10, 'Active'),
 (29, 'UIS Press', 10, 'Active'),
 (30, 'TVET Education Centre', 10, 'Active'),
 (31, 'International Research Centre of Islamic Economics and Finance (IAEIS)', 10, 'Active'),
 (32, 'Institute of Hadith and Aqidah Studies (INHAD)', 10, 'Active'),
 (33, 'ICESCO Educational Centre in Malaysia', 10, 'Active'),
 (34, 'Centre for Islamic Technology Innovation', 10, 'Active'),
 (35, 'Halal Centre of Excellence', 10, 'Active'),
 (36, 'Centre for Orang Asli Ethnic Studies', 10, 'Active'),
-- Divisions under Registrar Office (2)
 (37, 'Human Resource Management Division', 2, 'Active'),
 (38, 'Academic Management Division (BPA)', 2, 'Active'),
 (39, 'Secretariat and Governance Division', 2, 'Active'),
 (40, 'Marketing Division', 2, 'Active'),
 (41, 'Security Division', 2, 'Active'),
 (42, 'Development and Facility Management Division', 2, 'Active'),
 (43, 'Legal Governance Division (BTUP)', 2, 'Active'),
-- Divisions under Bursary (7) and Office of the CIO (11)
 (44, 'Centralised Payment and Operations Division', 7, 'Active'),
 (45, 'Information Resource Management Division (Imam Al-Syafi''i Library)', 11, 'Active');
