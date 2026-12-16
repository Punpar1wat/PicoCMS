USE `cms`;

INSERT INTO faculties (name) VALUES
  ('คณะวิทยาศาสตร์และเทคโนโลยี'),
  ('คณะวิศวกรรมศาสตร์')
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO majors (faculty_id, name)
SELECT f.id, 'วิทยาการคอมพิวเตอร์' FROM faculties f WHERE f.name = 'คณะวิทยาศาสตร์และเทคโนโลยี'
ON DUPLICATE KEY UPDATE name = VALUES(name);
INSERT INTO majors (faculty_id, name)
SELECT f.id, 'เทคโนโลยีสารสนเทศ' FROM faculties f WHERE f.name = 'คณะวิทยาศาสตร์และเทคโนโลยี'
ON DUPLICATE KEY UPDATE name = VALUES(name);
INSERT INTO majors (faculty_id, name)
SELECT f.id, 'วิศวกรรมคอมพิวเตอร์' FROM faculties f WHERE f.name = 'คณะวิศวกรรมศาสตร์'
ON DUPLICATE KEY UPDATE name = VALUES(name);

INSERT INTO users
  (student_id, email, phone, stdname, surname, gender, password, role, created_at)
VALUES
  ('65000001', 'student1@test.local', '0810000001', 'ทดสอบ', 'นักศึกษาหนึ่ง', 'other', '$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe', 'student', NOW()),
  ('65000002', 'student2@test.local', '0810000002', 'ทดสอบ', 'นักศึกษาสอง', 'other', '$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe', 'student', NOW()),
  ('10000001', 'teacher@test.local', '0810000003', 'อาจารย์', 'ผู้ทดสอบ', 'other', '$2y$10$Od42EeqFx/yZExWQr1O9DeBOk9IY17/G0vn787J1yj0Jz8egOjcVC', 'teacher', NOW()),
  ('90000001', 'admin@test.local', '0810000004', 'ผู้ดูแล', 'ระบบทดสอบ', 'other', '$2y$10$w0fOlGwhvKH1oz65X683aOkD/RV0iPc5C95L1WfaglvGrVH2mwBEa', 'admin', NOW())
ON DUPLICATE KEY UPDATE
  email=VALUES(email), phone=VALUES(phone), stdname=VALUES(stdname), surname=VALUES(surname),
  password=VALUES(password), role=VALUES(role);

INSERT INTO projects
  (title, slug, description, advisor_name, faculty, major, academic_year, semester,
   owner_id, owner_name, members, tags, pdf_path, pdf_name, pdf_size, created_at)
VALUES
  ('ระบบค้นหาเอกสารโครงงานด้วย OCR', 'test-ocr-project',
   'โครงงานทดสอบการค้นหาข้อความจาก PDF และเอกสารภาพสแกนด้วย OCR',
   'อาจารย์ ผู้ทดสอบ', 'คณะวิทยาศาสตร์และเทคโนโลยี', 'วิทยาการคอมพิวเตอร์', '2568', 1,
   '65000001', 'ทดสอบ นักศึกษาหนึ่ง', '["65000001","65000002"]', '["OCR","PDF","Search"]',
   '/uploads/projects/scanned-pdf-test.1773081850.pdf', 'scanned-pdf-test.pdf', 0, NOW()),
  ('ระบบคลังผลงานนักศึกษา', 'test-repository-project',
   'โครงงานทดสอบโมดูล Project Repository และการจัดเก็บผลงานแบบ Portfolio',
   'อาจารย์ ผู้ทดสอบ', 'คณะวิทยาศาสตร์และเทคโนโลยี', 'เทคโนโลยีสารสนเทศ', '2568', 2,
   '65000002', 'ทดสอบ นักศึกษาสอง', '["65000002"]', '["Repository","Portfolio","Web"]',
   '/uploads/projects/search-pdf-test.1773066036.pdf', 'search-pdf-test.pdf', 0, NOW()),
  ('ระบบวิเคราะห์เอกสาร PDF', 'test-pdf-analysis-project',
   'โครงงานทดสอบการดึงข้อความ เลขหน้า และการค้นหาแบบ Full Text',
   'อาจารย์ ผู้ทดสอบ', 'คณะวิศวกรรมศาสตร์', 'วิศวกรรมคอมพิวเตอร์', '2567', 1,
   '65000001', 'ทดสอบ นักศึกษาหนึ่ง', '["65000001"]', '["PDF","Database","MySQL"]',
   '/uploads/projects/pdf-test-test-na.1768430637.pdf', 'pdf-test-test-na.pdf', 0, NOW())
ON DUPLICATE KEY UPDATE
  description=VALUES(description), advisor_name=VALUES(advisor_name), faculty=VALUES(faculty),
  major=VALUES(major), academic_year=VALUES(academic_year), semester=VALUES(semester),
  owner_id=VALUES(owner_id), owner_name=VALUES(owner_name), members=VALUES(members), tags=VALUES(tags),
  pdf_path=VALUES(pdf_path), pdf_name=VALUES(pdf_name);
