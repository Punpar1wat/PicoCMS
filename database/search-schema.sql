USE `cms`;

CREATE TABLE IF NOT EXISTS `search_synonyms` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term` VARCHAR(255) NOT NULL,
  `related_terms` JSON NOT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_search_synonym_term` (`term`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO search_synonyms (term, related_terms) VALUES
('ocr', '["OCR","สแกนข้อความ","อ่านข้อความ","Tesseract"]'),
('ฐานข้อมูล', '["ฐานข้อมูล","Database","MySQL"]'),
('database', '["ฐานข้อมูล","Database","MySQL"]'),
('ai', '["AI","ปัญญาประดิษฐ์","Machine Learning"]'),
('ค้นหา', '["ค้นหา","Search","สืบค้น","Retrieval"]')
ON DUPLICATE KEY UPDATE related_terms=VALUES(related_terms);
