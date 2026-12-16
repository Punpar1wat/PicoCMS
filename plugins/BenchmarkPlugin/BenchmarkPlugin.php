<?php

/**
 * BenchmarkPlugin — วัดประสิทธิภาพระบบค้นหา PDF
 *
 * วิธีใช้:
 *   เปิด URL: /benchmark              → รัน benchmark ทั้งหมด
 *             /benchmark?test=index   → ทดสอบเฉพาะ Indexing Speed
 *             /benchmark?test=search  → ทดสอบเฉพาะ Search Speed
 *             /benchmark?test=accuracy → ทดสอบเฉพาะ Accuracy
 *             /benchmark?test=compare → เปรียบเทียบ FULLTEXT vs LIKE
 *             /benchmark?test=concurrent&users=10 → Concurrent Users
 *
 * ผลลัพธ์จะแสดงบนหน้าเว็บ + บันทึกเป็น .txt ที่ /uploads/benchmark/
 *
 * ติดตั้ง: วางไว้ที่ plugins/BenchmarkPlugin/BenchmarkPlugin.php
 */

class BenchmarkPlugin extends AbstractPicoPlugin
{
    const API_VERSION = 3;
    protected $enabled = true;

    private PDO $pdo;
    private string $webRoot;
    private string $outputDir;
    private array  $log = [];

    /* ── DB ── */
    private function db(): PDO
    {
        if (!isset($this->pdo)) {
            $this->pdo = new PDO(
                'mysql:host=localhost;dbname=cms;charset=utf8mb4',
                'root', '',
                [PDO::ATTR_ERRMODE      => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        }
        return $this->pdo;
    }

    /* ── เตรียม path ── */
    private function init(): void
    {
        $this->webRoot  = rtrim(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''), '/\\');
        $this->outputDir = $this->webRoot . DIRECTORY_SEPARATOR
                         . 'uploads' . DIRECTORY_SEPARATOR . 'benchmark';
        if (!is_dir($this->outputDir)) {
            mkdir($this->outputDir, 0755, true);
        }
    }

    /* ── บันทึก log ── */
    private function write(string $line): void
    {
        $this->log[] = $line;
    }

    /* ── บันทึกไฟล์ .txt ── */
    private function saveReport(string $testName): string
    {
        $filename  = $testName . '_' . date('Ymd_His') . '.txt';
        $filepath  = $this->outputDir . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($filepath, implode("\n", $this->log));
        return $filename;
    }

    /* ════════════════════════════════════════
       Hook: ดักจับ URL /benchmark
    ════════════════════════════════════════ */
    public function onRequestUrl(&$url): void
    {
        if ($url !== 'benchmark') return;

        $this->init();

        // ── ตรวจสิทธิ์ admin เท่านั้น ──
        if (session_status() === PHP_SESSION_NONE) session_start();
        $role = $_SESSION['role'] ?? '';
        if ($role !== 'admin') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo "403 Forbidden — เฉพาะ Admin เท่านั้น";
            exit;
        }

        $test = $_GET['test'] ?? 'all';
        header('Content-Type: text/plain; charset=utf-8');

        $this->write("==========================================================");
        $this->write("  P-Klang PDF Search — Benchmark Report");
        $this->write("  วันที่: " . date('Y-m-d H:i:s'));
        $this->write("  การทดสอบ: " . strtoupper($test));
        $this->write("==========================================================");
        $this->write("");

        switch ($test) {
            case 'index':      $this->runIndexBenchmark();   break;
            case 'search':     $this->runSearchBenchmark();  break;
            case 'accuracy':   $this->runAccuracyTest();     break;
            case 'compare':    $this->runCompareTest();      break;
            case 'concurrent': $this->runConcurrentTest();   break;
            default:
                $this->runIndexBenchmark();
                $this->write("");
                $this->runSearchBenchmark();
                $this->write("");
                $this->runAccuracyTest();
                $this->write("");
                $this->runCompareTest();
        }

        // ── สรุป + บันทึกไฟล์ ──
        $this->write("");
        $this->write("==========================================================");
        $filename = $this->saveReport($test);
        $this->write("  บันทึกรายงานแล้ว: uploads/benchmark/" . $filename);
        $this->write("==========================================================");

        echo implode("\n", $this->log);
        exit;
    }

    /* ════════════════════════════════════════
       การทดลองที่ 1 — Indexing Speed
    ════════════════════════════════════════ */
    private function runIndexBenchmark(): void
    {
        $this->write("----------------------------------------------------------");
        $this->write("  การทดลองที่ 1: Indexing Speed");
        $this->write("----------------------------------------------------------");

        $pdo = $this->db();

        // โหลดรายการ PDF ทั้งหมดจาก DB
        $projects = $pdo->query("
            SELECT slug, pdf_path, title
            FROM projects
            WHERE pdf_path IS NOT NULL AND pdf_path != ''
            ORDER BY created_at DESC
        ")->fetchAll();

        if (empty($projects)) {
            $this->write("  [!] ไม่พบโปรเจกต์ที่มีไฟล์ PDF");
            return;
        }

        $this->write(sprintf("  พบ PDF ทั้งหมด: %d ไฟล์", count($projects)));
        $this->write("");
        $this->write(sprintf("  %-30s %-10s %-10s %-8s %s",
            "Slug", "ขนาด(KB)", "เวลา(s)", "ประเภท", "สถานะ"));
        $this->write(str_repeat("-", 80));

        $totalTime   = 0;
        $countText   = 0;
        $countOcr    = 0;
        $totalText   = 0.0;
        $totalOcr    = 0.0;
        $errors      = 0;

        // ล้าง index เดิมก่อน re-index ใหม่ (เฉพาะเพื่อวัดเวลา)
        // หมายเหตุ: จะ backup และ restore ทีหลัง
        $pdo->exec("CREATE TABLE IF NOT EXISTS pdf_text_index_backup LIKE pdf_text_index");
        $pdo->exec("INSERT IGNORE INTO pdf_text_index_backup SELECT * FROM pdf_text_index");

        require_once dirname(__DIR__) . '/projectmanager/SearchPlugin/PdfIndexer.php';

        foreach ($projects as $proj) {
            $absPath = str_replace('/', DIRECTORY_SEPARATOR,
                $this->webRoot . '/' . ltrim($proj['pdf_path'], '/'));

            if (!is_file($absPath)) {
                $this->write(sprintf("  %-30s %-10s %-10s %-8s %s",
                    substr($proj['slug'], 0, 30), '-', '-', '-', 'ไม่พบไฟล์'));
                $errors++;
                continue;
            }

            $sizeKb = round(filesize($absPath) / 1024, 1);

            // ลบ index เดิมของ slug นี้ก่อน เพื่อให้วัดเวลาใหม่ได้
            $pdo->prepare("DELETE FROM pdf_text_index WHERE project_slug = ?")
                ->execute([$proj['slug']]);

            $start = microtime(true);
            try {
                PdfIndexer::index($pdo, $proj['slug'], $absPath);
                $elapsed = round(microtime(true) - $start, 3);

                // ตรวจว่า OCR หรือ text
                $isOcr = (bool) $pdo->prepare(
                    "SELECT COUNT(*) FROM pdf_text_index WHERE project_slug = ? AND is_ocr = 1"
                )->execute([$proj['slug']]) &&
                $pdo->query("SELECT COUNT(*) FROM pdf_text_index
                             WHERE project_slug = '{$proj['slug']}' AND is_ocr = 1")
                    ->fetchColumn() > 0;

                $type = $isOcr ? 'OCR' : 'Text';

                $this->write(sprintf("  %-30s %-10s %-10s %-8s %s",
                    substr($proj['slug'], 0, 30),
                    $sizeKb, $elapsed, $type, 'สำเร็จ'));

                $totalTime += $elapsed;
                if ($isOcr) { $countOcr++;  $totalOcr  += $elapsed; }
                else        { $countText++; $totalText += $elapsed; }

            } catch (Throwable $e) {
                $elapsed = round(microtime(true) - $start, 3);
                $this->write(sprintf("  %-30s %-10s %-10s %-8s %s",
                    substr($proj['slug'], 0, 30),
                    $sizeKb, $elapsed, '-', 'ERROR: ' . $e->getMessage()));
                $errors++;
            }
        }

        $this->write(str_repeat("-", 80));
        $this->write("");
        $this->write("  [สรุป Indexing]");
        $this->write(sprintf("  ├─ ไฟล์ทั้งหมด     : %d", count($projects)));
        $this->write(sprintf("  ├─ Text PDF         : %d ไฟล์  เฉลี่ย %.3f วินาที/ไฟล์",
            $countText, $countText > 0 ? $totalText / $countText : 0));
        $this->write(sprintf("  ├─ OCR PDF          : %d ไฟล์  เฉลี่ย %.3f วินาที/ไฟล์",
            $countOcr, $countOcr > 0 ? $totalOcr / $countOcr : 0));
        $this->write(sprintf("  ├─ Error            : %d ไฟล์", $errors));
        $this->write(sprintf("  └─ เวลารวมทั้งหมด   : %.3f วินาที", $totalTime));

        // Restore index เดิม
        $pdo->exec("INSERT IGNORE INTO pdf_text_index SELECT * FROM pdf_text_index_backup");
        $pdo->exec("DROP TABLE IF EXISTS pdf_text_index_backup");
    }

    /* ════════════════════════════════════════
       การทดลองที่ 2 — Search Response Time
    ════════════════════════════════════════ */
    private function runSearchBenchmark(): void
    {
        $this->write("----------------------------------------------------------");
        $this->write("  การทดลองที่ 2: Search Response Time");
        $this->write("----------------------------------------------------------");

        $pdo = $this->db();

        // ตรวจว่ามี index อยู่ไหม
        $indexCount = $pdo->query("SELECT COUNT(*) FROM pdf_text_index")->fetchColumn();
        $this->write(sprintf("  จำนวน rows ใน pdf_text_index: %d", $indexCount));
        $this->write("");

        if ($indexCount == 0) {
            $this->write("  [!] ยังไม่มีข้อมูล index — รัน ?test=index ก่อน");
            return;
        }

        // ชุดคำค้นหาทดสอบ
        $queries = [
            'ระบบ', 'การพัฒนา', 'วิจัย', 'เทคโนโลยี', 'ผลการทดสอบ',
            'abstract', 'introduction', 'result', 'system', 'university',
        ];

        $rounds = 3; // ทำซ้ำ 3 รอบแล้วเฉลี่ย

        $this->write(sprintf("  %-20s %-12s %-12s %-12s %-10s %-8s",
            "คำค้นหา", "รอบ1(ms)", "รอบ2(ms)", "รอบ3(ms)", "เฉลี่ย(ms)", "ผลลัพธ์"));
        $this->write(str_repeat("-", 80));

        $grandTotal = 0.0;
        $grandCount = 0;

        foreach ($queries as $q) {
            $times = [];
            $resultCount = 0;

            for ($r = 1; $r <= $rounds; $r++) {
                $start = microtime(true);

                // FULLTEXT search
                try {
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) FROM pdf_text_index
                        WHERE MATCH(line_text) AGAINST (? IN BOOLEAN MODE)
                    ");
                    $stmt->execute([$q . '*']);
                    $resultCount = (int)$stmt->fetchColumn();
                } catch (Throwable $e) {
                    // LIKE fallback
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) FROM pdf_text_index WHERE line_text LIKE ?
                    ");
                    $stmt->execute(['%' . $q . '%']);
                    $resultCount = (int)$stmt->fetchColumn();
                }

                $times[] = round((microtime(true) - $start) * 1000, 2); // ms
            }

            $avg = round(array_sum($times) / count($times), 2);
            $grandTotal += $avg;
            $grandCount++;

            $this->write(sprintf("  %-20s %-12s %-12s %-12s %-10s %d rows",
                $q, $times[0], $times[1], $times[2], $avg, $resultCount));
        }

        $this->write(str_repeat("-", 80));
        $this->write("");
        $this->write("  [สรุป Search Speed]");
        $this->write(sprintf("  ├─ จำนวนคำค้นหาทดสอบ : %d คำ", count($queries)));
        $this->write(sprintf("  ├─ เวลาเฉลี่ยรวม      : %.2f ms", $grandTotal / max(1, $grandCount)));
        $this->write(sprintf("  └─ เกณฑ์ผ่าน          : < 2000 ms %s",
            ($grandTotal / max(1, $grandCount)) < 2000 ? '✓ ผ่าน' : '✗ ไม่ผ่าน'));
    }

    /* ════════════════════════════════════════
       การทดลองที่ 3 — Accuracy (Precision/Recall)
    ════════════════════════════════════════ */
    private function runAccuracyTest(): void
    {
        $this->write("----------------------------------------------------------");
        $this->write("  การทดลองที่ 3: Search Accuracy (Precision & Recall)");
        $this->write("----------------------------------------------------------");
        $this->write("  หมายเหตุ: ต้องกำหนด ground_truth ด้านล่างให้ตรงกับ PDF จริง");
        $this->write("");

        $pdo = $this->db();

        /*
         * ground_truth = [คำค้นหา => [slug ที่ควรพบ, ...]]
         * แก้ไขส่วนนี้ให้ตรงกับโปรเจกต์จริงในระบบ
         */
        $groundTruth = [
            // 'คำค้นหา' => ['slug1', 'slug2'],
            // ตัวอย่าง:
            // 'ระบบ' => ['pdf-search-test', 'gat'],
        ];

        // ถ้าไม่ได้กำหนด ground_truth → auto สร้างจาก DB
        if (empty($groundTruth)) {
            $this->write("  [!] ยังไม่ได้กำหนด ground_truth");
            $this->write("  กำลัง auto-generate จากข้อมูลใน pdf_text_index...");
            $this->write("");

            // ดึงคำที่ปรากฏบ่อยที่สุดเพื่อทำ ground truth อัตโนมัติ
            $rows = $pdo->query("
                SELECT project_slug,
                       SUBSTRING_INDEX(TRIM(line_text), ' ', 1) AS word,
                       COUNT(*) as cnt
                FROM pdf_text_index
                WHERE LENGTH(TRIM(line_text)) > 3
                GROUP BY project_slug, word
                ORDER BY cnt DESC
                LIMIT 20
            ")->fetchAll();

            foreach ($rows as $r) {
                $w = trim($r['word']);
                if (mb_strlen($w) < 2) continue;
                if (!isset($groundTruth[$w])) $groundTruth[$w] = [];
                if (!in_array($r['project_slug'], $groundTruth[$w])) {
                    $groundTruth[$w][] = $r['project_slug'];
                }
            }
        }

        if (empty($groundTruth)) {
            $this->write("  [!] ไม่มีข้อมูลใน pdf_text_index สำหรับ auto-generate");
            return;
        }

        $this->write(sprintf("  %-20s %-10s %-10s %-10s %-10s",
            "คำค้นหา", "TP", "FP", "Precision", "Recall"));
        $this->write(str_repeat("-", 70));

        $sumPrecision = 0.0;
        $sumRecall    = 0.0;
        $count        = 0;

        foreach ($groundTruth as $q => $expectedSlugs) {
            // ค้นหาจริง
            try {
                $stmt = $pdo->prepare("
                    SELECT DISTINCT project_slug FROM pdf_text_index
                    WHERE MATCH(line_text) AGAINST (? IN BOOLEAN MODE)
                ");
                $stmt->execute([$q . '*']);
            } catch (Throwable $e) {
                $stmt = $pdo->prepare("
                    SELECT DISTINCT project_slug FROM pdf_text_index
                    WHERE line_text LIKE ?
                ");
                $stmt->execute(['%' . $q . '%']);
            }
            $foundSlugs = array_column($stmt->fetchAll(), 'project_slug');

            $tp = count(array_intersect($foundSlugs, $expectedSlugs));
            $fp = count(array_diff($foundSlugs, $expectedSlugs));
            $fn = count(array_diff($expectedSlugs, $foundSlugs));

            $precision = ($tp + $fp) > 0 ? round($tp / ($tp + $fp) * 100, 1) : 0;
            $recall    = ($tp + $fn) > 0 ? round($tp / ($tp + $fn) * 100, 1) : 0;

            $this->write(sprintf("  %-20s %-10d %-10d %-10s %-10s",
                $q, $tp, $fp, $precision . '%', $recall . '%'));

            $sumPrecision += $precision;
            $sumRecall    += $recall;
            $count++;
        }

        $avgP = $count > 0 ? round($sumPrecision / $count, 1) : 0;
        $avgR = $count > 0 ? round($sumRecall    / $count, 1) : 0;

        $this->write(str_repeat("-", 70));
        $this->write("");
        $this->write("  [สรุป Accuracy]");
        $this->write(sprintf("  ├─ Precision เฉลี่ย  : %.1f%%  %s",
            $avgP, $avgP >= 80 ? '✓ ผ่านเกณฑ์ (≥80%)' : '✗ ต่ำกว่าเกณฑ์ (≥80%)'));
        $this->write(sprintf("  └─ Recall เฉลี่ย     : %.1f%%  %s",
            $avgR, $avgR >= 70 ? '✓ ผ่านเกณฑ์ (≥70%)' : '✗ ต่ำกว่าเกณฑ์ (≥70%)'));
    }

    /* ════════════════════════════════════════
       การทดลองที่ 4 — FULLTEXT vs LIKE
    ════════════════════════════════════════ */
    private function runCompareTest(): void
    {
        $this->write("----------------------------------------------------------");
        $this->write("  การทดลองที่ 4: FULLTEXT vs LIKE Fallback");
        $this->write("----------------------------------------------------------");

        $pdo = $this->db();

        $indexCount = $pdo->query("SELECT COUNT(*) FROM pdf_text_index")->fetchColumn();
        if ($indexCount == 0) {
            $this->write("  [!] ยังไม่มีข้อมูล index");
            return;
        }

        $queries = ['ระบบ', 'การพัฒนา', 'เทคโนโลยี', 'result', 'system'];

        $this->write(sprintf("  %-20s %-15s %-12s %-15s %-12s",
            "คำค้นหา", "FULLTEXT(ms)", "FT-rows", "LIKE(ms)", "LIKE-rows"));
        $this->write(str_repeat("-", 80));

        $totalFt   = 0.0;
        $totalLike = 0.0;

        foreach ($queries as $q) {
            // FULLTEXT
            $start = microtime(true);
            try {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM pdf_text_index
                    WHERE MATCH(line_text) AGAINST (? IN BOOLEAN MODE)
                ");
                $stmt->execute([$q . '*']);
                $ftRows = (int)$stmt->fetchColumn();
                $ftOk   = true;
            } catch (Throwable $e) {
                $ftRows = 0;
                $ftOk   = false;
            }
            $ftTime = round((microtime(true) - $start) * 1000, 2);

            // LIKE
            $start = microtime(true);
            $stmt  = $pdo->prepare("
                SELECT COUNT(*) FROM pdf_text_index WHERE line_text LIKE ?
            ");
            $stmt->execute(['%' . $q . '%']);
            $likeRows = (int)$stmt->fetchColumn();
            $likeTime = round((microtime(true) - $start) * 1000, 2);

            $this->write(sprintf("  %-20s %-15s %-12s %-15s %-12s",
                $q,
                $ftOk ? $ftTime : 'N/A (error)',
                $ftOk ? $ftRows : '-',
                $likeTime,
                $likeRows
            ));

            if ($ftOk) $totalFt += $ftTime;
            $totalLike += $likeTime;
        }

        $this->write(str_repeat("-", 80));
        $this->write("");
        $this->write("  [สรุปการเปรียบเทียบ]");
        $this->write(sprintf("  ├─ FULLTEXT เฉลี่ย  : %.2f ms", $totalFt   / count($queries)));
        $this->write(sprintf("  ├─ LIKE เฉลี่ย      : %.2f ms", $totalLike / count($queries)));
        $faster = ($totalFt < $totalLike) ? 'FULLTEXT' : 'LIKE';
        $diff   = round(abs($totalFt - $totalLike) / count($queries), 2);
        $this->write(sprintf("  └─ %s เร็วกว่า %.2f ms ต่อคำค้นหา", $faster, $diff));
    }

    /* ════════════════════════════════════════
       การทดลองที่ 5 — Concurrent Users (จำลอง)
    ════════════════════════════════════════ */
    private function runConcurrentTest(): void
    {
        $users = max(1, (int)($_GET['users'] ?? 10));

        $this->write("----------------------------------------------------------");
        $this->write(sprintf("  การทดลองที่ 5: Concurrent Users (จำลอง %d users)", $users));
        $this->write("----------------------------------------------------------");
        $this->write("  หมายเหตุ: PHP single-threaded จำลองด้วยการวน loop");
        $this->write("  สำหรับ concurrent จริง ควรใช้ Apache JMeter หรือ k6");
        $this->write("");

        $pdo     = $this->db();
        $queries = ['ระบบ', 'การพัฒนา', 'result', 'system', 'เทคโนโลยี'];
        $times   = [];

        $this->write(sprintf("  %-8s %-20s %-12s", "User", "คำค้นหา", "เวลา(ms)"));
        $this->write(str_repeat("-", 45));

        for ($u = 1; $u <= $users; $u++) {
            $q     = $queries[($u - 1) % count($queries)];
            $start = microtime(true);

            try {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM pdf_text_index
                    WHERE MATCH(line_text) AGAINST (? IN BOOLEAN MODE)
                ");
                $stmt->execute([$q . '*']);
                $stmt->fetchColumn();
            } catch (Throwable $e) {
                $stmt = $pdo->prepare("
                    SELECT COUNT(*) FROM pdf_text_index WHERE line_text LIKE ?
                ");
                $stmt->execute(['%' . $q . '%']);
                $stmt->fetchColumn();
            }

            $elapsed = round((microtime(true) - $start) * 1000, 2);
            $times[] = $elapsed;

            $this->write(sprintf("  %-8d %-20s %-12s ms", $u, $q, $elapsed));
        }

        $avg = round(array_sum($times) / count($times), 2);
        $max = round(max($times), 2);
        $min = round(min($times), 2);

        $this->write(str_repeat("-", 45));
        $this->write("");
        $this->write("  [สรุป Concurrent]");
        $this->write(sprintf("  ├─ จำนวน users (จำลอง) : %d", $users));
        $this->write(sprintf("  ├─ เวลาเฉลี่ย           : %.2f ms", $avg));
        $this->write(sprintf("  ├─ เวลาสูงสุด           : %.2f ms", $max));
        $this->write(sprintf("  ├─ เวลาต่ำสุด           : %.2f ms", $min));
        $this->write(sprintf("  └─ เกณฑ์ผ่าน            : < 5000 ms %s",
            $avg < 5000 ? '✓ ผ่าน' : '✗ ไม่ผ่าน'));
    }
}