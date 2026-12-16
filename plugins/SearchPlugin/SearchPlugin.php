<?php

require_once __DIR__ . '/PdfIndexer.php';

class SearchPlugin extends AbstractPicoPlugin
{
    const API_VERSION = 3;
    protected $enabled = true;

    private $pdo;

    private function db(): PDO
    {
        if (!$this->pdo) {
            $this->pdo = new PDO(
                'mysql:host=localhost;dbname=cms;charset=utf8mb4',
                'root', '',
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                 PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
            );
        }
        return $this->pdo;
    }

    private function webRoot(): string
    {
        return rtrim(dirname($_SERVER['SCRIPT_FILENAME'] ?? ''), '/\\');
    }

    /* เปิด/ปิด PDF search:
       - config.yml pdf_search: false  → ปิดถาวร (ไม่แสดง toggle)
       - config.yml pdf_search: true   → แสดง toggle ให้ user เลือก
       - user กด toggle → ?pdf=1 ใน URL */
    private function pdfSearchEnabled(): bool
    {
        $config = $this->getPico()->getConfig('pdf_search');
        // ถ้า config ปิดถาวร → false เสมอ
        if ($config === false || $config === 'false' || $config === 0) return false;
        // ถ้า config เปิด → ดูว่า user toggle เปิดไว้ไหม (ต้องมี q ด้วย)
        return isset($_GET['pdf']) && $_GET['pdf'] === '1';
    }

    /* config เปิดฟีเจอร์นี้ไว้ไหม (สำหรับแสดง/ซ่อน toggle) */
    private function pdfSearchFeatureOn(): bool
    {
        $config = $this->getPico()->getConfig('pdf_search');
        return !($config === false || $config === 'false' || $config === 0);
    }

    public function onPluginsLoaded()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }

    public function onRequestUrl(&$url)
    {
        /* ── AJAX: re-index single project (admin only) ── */
        if ($url === 'search/reindex' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            if (!UserHelper::isAdmin()) { http_response_code(403); exit; }
            $slug = $_POST['slug'] ?? '';
            if ($slug) {
                $pdo  = $this->db();
                $stmt = $pdo->prepare("SELECT pdf_path FROM projects WHERE slug = ?");
                $stmt->execute([$slug]);
                $row  = $stmt->fetch();
                if ($row && $row['pdf_path']) {
                    $abs = str_replace('/', DIRECTORY_SEPARATOR,
                        $this->webRoot() . '/' . ltrim($row['pdf_path'], '/'));
                    PdfIndexer::index($pdo, $slug, $abs);
                    echo json_encode(['ok' => true]);
                } else {
                    echo json_encode(['ok' => false, 'msg' => 'ไม่พบไฟล์']);
                }
            }
            exit;
        }
    }

    public function onPageRendering(&$templateName, array &$twigVariables)
    {
        $uri       = $_SERVER['REQUEST_URI'] ?? '';
        $base      = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        $cleanPath = '/' . ltrim(str_replace($base, '', parse_url($uri, PHP_URL_PATH)), '/');

        // ทำงานเฉพาะหน้า /projects (list) เท่านั้น
        $isProjectsList = ($templateName === 'projects'
            || preg_match('~^/projects/?$~', $cleanPath));
        if (!$isProjectsList) return;

        $enabled = $this->pdfSearchEnabled();
        $twigVariables['pdf_search_enabled'] = $this->pdfSearchFeatureOn(); // แสดง toggle
        $twigVariables['pdf_search_active']  = $enabled;                    // กำลังค้นหา PDF อยู่
        $twigVariables['pdf_hits']           = [];

        if (!$enabled) return;

        $q = trim($_GET['q'] ?? '');
        if ($q === '') return;

        $pdo      = $this->db();
        $faculty  = trim($_GET['faculty']  ?? '');
        $major    = trim($_GET['major']    ?? '');
        $year     = trim($_GET['year']     ?? '');
        $semester = trim($_GET['semester'] ?? '');

        /* ── Lazy index PDF ที่ยังไม่ได้ index ── */
        try {
            $unindexed = $pdo->query("
                SELECT p.slug, p.pdf_path
                FROM projects p
                WHERE p.pdf_path IS NOT NULL AND p.pdf_path != ''
                  AND NOT EXISTS (
                      SELECT 1 FROM pdf_text_index i WHERE i.project_slug = p.slug
                  )
                LIMIT 5
            ")->fetchAll();

            foreach ($unindexed as $u) {
                $abs = str_replace('/', DIRECTORY_SEPARATOR,
                    $this->webRoot() . '/' . ltrim($u['pdf_path'], '/'));
                if (is_file($abs)) {
                    PdfIndexer::index($pdo, $u['slug'], $abs);
                }
            }
        } catch (Throwable $e) { /* index ล้มเหลวก็ไม่เป็นไร */ }

        /* ── PDF Search — JOIN projects เพื่อกรอง filter เดียวกัน ── */
        try {
            $pdfRows = $this->searchPdfIndex($pdo, $q, $faculty, $major, $year, $semester);
            $pdfRows = array_merge($pdfRows, $this->searchImageIndex($pdo, $q, $faculty, $major, $year, $semester));

            $grouped = [];
            foreach ($pdfRows as $row) {
                $sl = $row['project_slug'];
                if (!isset($grouped[$sl])) {
                    $pt = $pdo->prepare("SELECT title, slug FROM projects WHERE slug = ?");
                    $pt->execute([$sl]);
                    $proj = $pt->fetch();
                    $grouped[$sl] = [
                        'slug'  => $sl,
                        'title' => $proj['title'] ?? $sl,
                        'lines' => [],
                    ];
                }
                $grouped[$sl]['lines'][] = [
                    'page'   => $row['page_number'],
                    'line'   => $row['line_number'],
                    'text'   => self::highlight($row['line_text'], $q),
                    'is_ocr' => $row['is_ocr'],
                ];
            }

            $twigVariables['pdf_hits'] = array_values($grouped);

        } catch (Throwable $e) {
            $twigVariables['pdf_hits']        = [];
            $twigVariables['pdf_search_error'] = $e->getMessage();
        }
    }

    /* ── FULLTEXT + LIKE fallback พร้อม filter ── */
    private function searchPdfIndex(PDO $pdo, string $q,
        string $faculty, string $major, string $year, string $semester): array
    {
        $count = $pdo->query("SELECT COUNT(*) FROM pdf_text_index")->fetchColumn();
        if ($count == 0) return [];

        $filterSql    = '';
        $filterParams = [];
        if ($faculty  !== '') { $filterSql .= " AND p.faculty = ?";       $filterParams[] = $faculty;  }
        if ($major    !== '') { $filterSql .= " AND p.major = ?";         $filterParams[] = $major;    }
        if ($year     !== '') { $filterSql .= " AND p.academic_year = ?"; $filterParams[] = $year;     }
        if ($semester !== '') { $filterSql .= " AND p.semester = ?";      $filterParams[] = $semester; }

        // ลอง FULLTEXT ก่อน
        try {
            $stmt = $pdo->prepare("
                SELECT i.project_slug, i.page_number, i.line_number, i.line_text, i.is_ocr
                FROM pdf_text_index i
                JOIN projects p ON p.slug = i.project_slug
                WHERE MATCH(i.line_text) AGAINST (? IN BOOLEAN MODE)
                $filterSql
                ORDER BY i.project_slug, i.page_number, i.line_number
                LIMIT 200
            ");
            $stmt->execute(array_merge([$q . '*'], $filterParams));
            $rows = $stmt->fetchAll();
            if (count($rows) > 0) return $rows;
        } catch (Throwable $e) { /* FULLTEXT ล้มเหลว → LIKE */ }

        // LIKE fallback
        $stmt = $pdo->prepare("
            SELECT i.project_slug, i.page_number, i.line_number, i.line_text, i.is_ocr
            FROM pdf_text_index i
            JOIN projects p ON p.slug = i.project_slug
            WHERE i.line_text LIKE ?
            $filterSql
            ORDER BY i.project_slug, i.page_number, i.line_number
            LIMIT 200
        ");
        $stmt->execute(array_merge(['%' . $q . '%'], $filterParams));
        return $stmt->fetchAll();
    }

    private function searchImageIndex(PDO $pdo, string $q,
        string $faculty, string $major, string $year, string $semester): array
    {
        try {
            $filterSql = '';
            $params = [];
            if ($faculty !== '') { $filterSql .= ' AND p.faculty = ?'; $params[] = $faculty; }
            if ($major !== '') { $filterSql .= ' AND p.major = ?'; $params[] = $major; }
            if ($year !== '') { $filterSql .= ' AND p.academic_year = ?'; $params[] = $year; }
            if ($semester !== '') { $filterSql .= ' AND p.semester = ?'; $params[] = $semester; }
            $stmt = $pdo->prepare("SELECT i.project_slug, COALESCE(i.page_number, 1) page_number,
                    0 line_number, i.ocr_text line_text, 1 is_ocr
                FROM project_images i JOIN projects p ON p.slug = i.project_slug
                WHERE i.ocr_text IS NOT NULL AND i.ocr_text <> '' AND i.ocr_text LIKE ?
                $filterSql ORDER BY i.project_slug, i.page_number LIMIT 200");
            $stmt->execute(array_merge(['%' . $q . '%'], $params));
            return $stmt->fetchAll();
        } catch (Throwable $e) {
            return [];
        }
    }

    public static function highlight(string $text, string $q): string
    {
        if ($q === '') return htmlspecialchars($text);
        $safe  = htmlspecialchars($text);
        $safeQ = preg_quote(htmlspecialchars($q), '/');
        return preg_replace('/(' . $safeQ . ')/ui', '<mark>$1</mark>', $safe);
    }
}
