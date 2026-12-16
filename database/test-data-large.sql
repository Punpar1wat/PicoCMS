USE `cms`;

-- ล้างเฉพาะข้อมูลชุด demo-* ที่สคริปต์นี้สร้างไว้ เพื่อให้รันซ้ำได้
DELETE FROM project_images WHERE project_slug LIKE 'demo-%';
DELETE FROM pdf_text_index WHERE project_slug LIKE 'demo-%';
DELETE FROM project_views WHERE project_slug LIKE 'demo-%';
DELETE FROM project_reactions WHERE project_slug LIKE 'demo-%';
DELETE FROM reviews WHERE project_slug LIKE 'demo-%';
DELETE FROM projects WHERE slug LIKE 'demo-%';
DELETE FROM users WHERE student_id LIKE '650001%' OR student_id IN ('10000101','10000102','90000101');

INSERT INTO faculties (name) VALUES
 ('คณะวิทยาศาสตร์และเทคโนโลยี'),
 ('คณะวิศวกรรมศาสตร์'),
 ('คณะบริหารธุรกิจ'),
 ('คณะศิลปศาสตร์และสังคมศาสตร์')
ON DUPLICATE KEY UPDATE name=VALUES(name);

INSERT INTO majors (faculty_id,name)
SELECT id,'วิทยาการคอมพิวเตอร์' FROM faculties WHERE name='คณะวิทยาศาสตร์และเทคโนโลยี'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'เทคโนโลยีสารสนเทศ' FROM faculties WHERE name='คณะวิทยาศาสตร์และเทคโนโลยี'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'วิทยาการข้อมูล' FROM faculties WHERE name='คณะวิทยาศาสตร์และเทคโนโลยี'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'วิศวกรรมคอมพิวเตอร์' FROM faculties WHERE name='คณะวิศวกรรมศาสตร์'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'วิศวกรรมซอฟต์แวร์' FROM faculties WHERE name='คณะวิศวกรรมศาสตร์'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'บริหารธุรกิจดิจิทัล' FROM faculties WHERE name='คณะบริหารธุรกิจ'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'การตลาด' FROM faculties WHERE name='คณะบริหารธุรกิจ'
ON DUPLICATE KEY UPDATE name=VALUES(name);
INSERT INTO majors (faculty_id,name)
SELECT id,'ภาษาอังกฤษเพื่อการสื่อสาร' FROM faculties WHERE name='คณะศิลปศาสตร์และสังคมศาสตร์'
ON DUPLICATE KEY UPDATE name=VALUES(name);

-- นักศึกษา: รหัสผ่านทุกบัญชีคือ Test1234
INSERT INTO users(student_id,email,phone,stdname,surname,gender,password,role,created_at) VALUES
 ('65000101','demo.student01@test.local','0820000001','กิตติ','ใจดี','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000102','demo.student02@test.local','0820000002','ณัฐชา','แสงทอง','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000103','demo.student03@test.local','0820000003','ภาคภูมิ','พัฒนกิจ','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000104','demo.student04@test.local','0820000004','พิมพ์ชนก','มีสุข','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000105','demo.student05@test.local','0820000005','ธนกฤต','รุ่งเรือง','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000106','demo.student06@test.local','0820000006','ชลธิชา','คำแก้ว','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000107','demo.student07@test.local','0820000007','ศุภกร','อินทร์ทอง','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000108','demo.student08@test.local','0820000008','อรทัย','สมบูรณ์','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000109','demo.student09@test.local','0820000009','วรเมธ','แก้วคำ','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000110','demo.student10@test.local','0820000010','มนัสวี','ไชยวงศ์','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000111','demo.student11@test.local','0820000011','ธีรภัทร','บุญช่วย','male','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('65000112','demo.student12@test.local','0820000012','สุภัสสรา','นาคะ','female','$2y$10$9ficLEViIqRR0nd5Tk2QvejTC6Stfng0r7CWeWjAfh6khpnvIc5xe','student',NOW()),
 ('10000101','demo.teacher01@test.local','0820000101','อาจารย์','วิทยา','male','$2y$10$Od42EeqFx/yZExWQr1O9DeBOk9IY17/G0vn787J1yj0Jz8egOjcVC','teacher',NOW()),
 ('10000102','demo.teacher02@test.local','0820000102','อาจารย์','ปาริชาติ','female','$2y$10$Od42EeqFx/yZExWQr1O9DeBOk9IY17/G0vn787J1yj0Jz8egOjcVC','teacher',NOW()),
 ('90000101','demo.admin@test.local','0820000901','ผู้ดูแล','ทดสอบชุดใหญ่','other','$2y$10$w0fOlGwhvKH1oz65X683aOkD/RV0iPc5C95L1WfaglvGrVH2mwBEa','admin',NOW())
ON DUPLICATE KEY UPDATE email=VALUES(email),phone=VALUES(phone),stdname=VALUES(stdname),surname=VALUES(surname),password=VALUES(password),role=VALUES(role);

INSERT INTO projects(title,slug,description,advisor_name,faculty,major,academic_year,semester,owner_id,owner_name,members,tags,pdf_path,pdf_name,pdf_size,created_at) VALUES
 ('ระบบวิเคราะห์ความคิดเห็นจากรีวิวออนไลน์','demo-sentiment-ai','ระบบปัญญาประดิษฐ์สำหรับจำแนกความคิดเห็นภาษาไทยด้วยการประมวลผลภาษาธรรมชาติและ Machine Learning','อาจารย์ วิทยา','คณะวิทยาศาสตร์และเทคโนโลยี','วิทยาการข้อมูล','2568',1,'65000101','กิตติ ใจดี','["65000101","65000102","65000103"]','["AI","NLP","Machine Learning","Python"]','/uploads/projects/search-pdf-test.1773066036.pdf','sentiment-ai.pdf',0,NOW()),
 ('ระบบคลังเอกสารโครงงานอัจฉริยะ','demo-smart-repository','แพลตฟอร์มจัดเก็บผลงานนักศึกษาพร้อมการค้นหา Full Text, OCR และการจัดหมวดหมู่เอกสาร','อาจารย์ ปาริชาติ','คณะวิทยาศาสตร์และเทคโนโลยี','เทคโนโลยีสารสนเทศ','2568',2,'65000102','ณัฐชา แสงทอง','["65000102","65000104"]','["Repository","OCR","Search","MySQL"]','/uploads/projects/scanned-pdf-test.1773081850.pdf','smart-repository.pdf',0,NOW()),
 ('ระบบตรวจจับวัตถุในโรงงานด้วยกล้องวงจรปิด','demo-object-detection','ระบบ Computer Vision สำหรับตรวจจับอุปกรณ์ความปลอดภัยและบุคคลในพื้นที่ควบคุม','อาจารย์ วิทยา','คณะวิศวกรรมศาสตร์','วิศวกรรมคอมพิวเตอร์','2567',1,'65000103','ภาคภูมิ พัฒนกิจ','["65000103","65000105","65000106"]','["Computer Vision","IoT","YOLO","Safety"]','/uploads/projects/pdf-test-test-na.1768430637.pdf','object-detection.pdf',0,NOW()),
 ('เว็บแอปพลิเคชันจัดการร้านค้าออนไลน์','demo-ecommerce-web','ระบบบริหารสินค้า คำสั่งซื้อ สมาชิก และรายงานยอดขายสำหรับร้านค้าขนาดเล็ก','อาจารย์ ปาริชาติ','คณะวิศวกรรมศาสตร์','วิศวกรรมซอฟต์แวร์','2567',2,'65000104','พิมพ์ชนก มีสุข','["65000104","65000107"]','["Web","E-commerce","PHP","MySQL"]','/uploads/projects/search-pdf-test.1773066036.pdf','ecommerce-web.pdf',0,NOW()),
 ('ระบบแนะนำสินค้าเฉพาะบุคคล','demo-recommendation','ระบบแนะนำสินค้าจากประวัติการเข้าชม การกดถูกใจ และความสนใจของผู้ใช้งาน','อาจารย์ วิทยา','คณะวิทยาศาสตร์และเทคโนโลยี','วิทยาการคอมพิวเตอร์','2568',1,'65000105','ธนกฤต รุ่งเรือง','["65000105","65000108"]','["Recommendation","Data Mining","Personalization"]','/uploads/projects/scanned-pdf-test.1773081850.pdf','recommendation.pdf',0,NOW()),
 ('ระบบติดตามพลังงานในอาคารอัจฉริยะ','demo-smart-building','ระบบ IoT ตรวจวัดอุณหภูมิ ความชื้น และการใช้พลังงาน พร้อม Dashboard แบบเรียลไทม์','อาจารย์ ปาริชาติ','คณะวิศวกรรมศาสตร์','วิศวกรรมคอมพิวเตอร์','2567',1,'65000106','ชลธิชา คำแก้ว','["65000106","65000109","65000110"]','["IoT","Sensor","Dashboard","Smart Building"]','/uploads/projects/pdf-test-test-na.1768430637.pdf','smart-building.pdf',0,NOW()),
 ('ระบบวิเคราะห์การขายด้วย Dashboard','demo-sales-dashboard','ระบบสรุปยอดขายและพฤติกรรมลูกค้าด้วยกราฟและตัวชี้วัดทางธุรกิจ','อาจารย์ ปาริชาติ','คณะบริหารธุรกิจ','บริหารธุรกิจดิจิทัล','2568',1,'65000107','ศุภกร อินทร์ทอง','["65000107","65000111"]','["Business Intelligence","Dashboard","Sales","Analytics"]','/uploads/projects/search-pdf-test.1773066036.pdf','sales-dashboard.pdf',0,NOW()),
 ('แผนการตลาดดิจิทัลสำหรับธุรกิจชุมชน','demo-digital-marketing','การวิเคราะห์กลุ่มเป้าหมายและการวางแผนสื่อออนไลน์เพื่อเพิ่มยอดขายผลิตภัณฑ์ชุมชน','อาจารย์ ปาริชาติ','คณะบริหารธุรกิจ','การตลาด','2567',2,'65000108','อรทัย สมบูรณ์','["65000108","65000112"]','["Marketing","Social Media","Business","Community"]','/uploads/projects/scanned-pdf-test.1773081850.pdf','digital-marketing.pdf',0,NOW()),
 ('ระบบแปลเอกสารสองภาษาเพื่อการท่องเที่ยว','demo-document-translation','ระบบช่วยแปลและค้นหาคำศัพท์ภาษาไทย-อังกฤษจากเอกสารแนะนำสถานที่ท่องเที่ยว','อาจารย์ วิทยา','คณะศิลปศาสตร์และสังคมศาสตร์','ภาษาอังกฤษเพื่อการสื่อสาร','2568',2,'65000109','วรเมธ แก้วคำ','["65000109","65000110"]','["Translation","Language","Tourism","OCR"]','/uploads/projects/pdf-test-test-na.1768430637.pdf','document-translation.pdf',0,NOW()),
 ('ระบบวิเคราะห์ความพึงพอใจนักท่องเที่ยว','demo-tourism-survey','ระบบรวบรวมแบบสอบถามและวิเคราะห์ระดับความพึงพอใจของนักท่องเที่ยวจากความคิดเห็น','อาจารย์ ปาริชาติ','คณะศิลปศาสตร์และสังคมศาสตร์','ภาษาอังกฤษเพื่อการสื่อสาร','2567',1,'65000110','มนัสวี ไชยวงศ์','["65000110","65000112"]','["Survey","Tourism","Satisfaction","Report"]','/uploads/projects/search-pdf-test.1773066036.pdf','tourism-survey.pdf',0,NOW()),
 ('ระบบค้นหางานวิจัยแบบผสมผสาน','demo-hybrid-search','ระบบค้นหาคำสำคัญจากข้อความปกติ ข้อความ OCR และข้อมูลเมทาดาทาของเอกสาร','อาจารย์ วิทยา','คณะวิทยาศาสตร์และเทคโนโลยี','วิทยาการคอมพิวเตอร์','2568',1,'65000111','ธีรภัทร บุญช่วย','["65000111","65000102","65000105"]','["Hybrid Search","Full Text","OCR","PDF"]','/uploads/projects/scanned-pdf-test.1773081850.pdf','hybrid-search.pdf',0,NOW()),
 ('ระบบจัดการฐานข้อมูลคลินิก','demo-clinic-database','ระบบจัดเก็บประวัติผู้ป่วย นัดหมายแพทย์ และรายงานการเข้ารับบริการด้วยฐานข้อมูล MySQL','อาจารย์ ปาริชาติ','คณะวิศวกรรมศาสตร์','วิศวกรรมซอฟต์แวร์','2567',2,'65000112','สุภัสสรา นาคะ','["65000112","65000103"]','["Database","Clinic","MySQL","Security"]','/uploads/projects/pdf-test-test-na.1768430637.pdf','clinic-database.pdf',0,NOW())
ON DUPLICATE KEY UPDATE description=VALUES(description),faculty=VALUES(faculty),major=VALUES(major),academic_year=VALUES(academic_year),semester=VALUES(semester),owner_id=VALUES(owner_id),members=VALUES(members),tags=VALUES(tags),pdf_path=VALUES(pdf_path);

-- จำลองสถิติการใช้งานและรีวิวจากอาจารย์
INSERT IGNORE INTO project_views(project_slug,user_id,created_at)
SELECT p.slug,u.student_id,NOW() FROM projects p JOIN users u ON u.student_id IN ('65000101','65000102','65000103','65000104') WHERE p.slug LIKE 'demo-%';
INSERT IGNORE INTO project_reactions(project_slug,user_id,type,created_at)
SELECT p.slug,u.student_id,IF(MOD(p.id+CAST(RIGHT(u.student_id,2) AS UNSIGNED),3)=0,'dislike','like'),NOW()
FROM projects p JOIN users u ON u.student_id IN ('65000101','65000102','65000103','65000104','65000105') WHERE p.slug LIKE 'demo-%';
INSERT IGNORE INTO reviews(project_slug,teacher_id,rating,comment,created_at)
SELECT p.slug,'10000101',MOD(p.id,2)+4,'โครงงานมีการออกแบบและนำเสนอแนวคิดได้ชัดเจน เหมาะสำหรับใช้เป็นข้อมูลทดสอบระบบ',NOW()
FROM projects p WHERE p.slug LIKE 'demo-%';
INSERT IGNORE INTO reviews(project_slug,teacher_id,rating,comment,created_at)
SELECT p.slug,'10000102',MOD(p.id,3)+3,'ควรเพิ่มเติมรายละเอียดผลการทดสอบและการประเมินประสิทธิภาพในรุ่นถัดไป',NOW()
FROM projects p WHERE p.slug LIKE 'demo-%';

-- คัดลอกดัชนี PDF ที่มีอยู่แล้วให้โครงงานชุดใหญ่ใช้ทดสอบการค้นหาได้ทันที
INSERT INTO pdf_text_index(project_slug,page_number,line_number,line_text,is_ocr)
SELECT 'demo-smart-repository',page_number,line_number,line_text,is_ocr FROM pdf_text_index WHERE project_slug='test-ocr-project';
INSERT INTO pdf_text_index(project_slug,page_number,line_number,line_text,is_ocr)
SELECT 'demo-hybrid-search',page_number,line_number,line_text,is_ocr FROM pdf_text_index WHERE project_slug='test-ocr-project';
INSERT INTO pdf_text_index(project_slug,page_number,line_number,line_text,is_ocr)
SELECT p.slug,i.page_number,i.line_number,i.line_text,i.is_ocr FROM pdf_text_index i JOIN projects p ON p.slug IN ('demo-sentiment-ai','demo-ecommerce-web','demo-sales-dashboard','demo-tourism-survey') WHERE i.project_slug='test-repository-project';
INSERT INTO pdf_text_index(project_slug,page_number,line_number,line_text,is_ocr)
SELECT p.slug,i.page_number,i.line_number,i.line_text,i.is_ocr FROM pdf_text_index i JOIN projects p ON p.slug IN ('demo-object-detection','demo-smart-building','demo-recommendation','demo-digital-marketing','demo-document-translation','demo-clinic-database') WHERE i.project_slug='test-pdf-analysis-project';

-- ทำให้มีรายการภาพตัวอย่างสำหรับการทดสอบหน้า Viewer
INSERT INTO project_images(project_slug,image_path,image_name,page_number,ocr_text,caption)
SELECT 'demo-smart-repository',image_path,image_name,page_number,ocr_text,caption FROM project_images WHERE project_slug='test-ocr-project';
INSERT INTO project_images(project_slug,image_path,image_name,page_number,ocr_text,caption)
SELECT 'demo-hybrid-search',image_path,image_name,page_number,ocr_text,caption FROM project_images WHERE project_slug='test-ocr-project';
