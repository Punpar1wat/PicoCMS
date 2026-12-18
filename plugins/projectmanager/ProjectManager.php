<?php
require_once __DIR__ . '/UserHelper.php';
require_once __DIR__ . '/AdminPassive.php';
require_once dirname(__DIR__) . '/SearchPlugin/EmbeddingService.php';
require_once dirname(__DIR__) . '/SearchPlugin/SearchEngine.php';

/*==== นาย ธีรภัทร์ เบ้ากองทอง และ นาย ปริวัฒน์ ชัยน้อย ร่วมกันสร้าง ==== */
class ProjectManager extends AbstractPicoPlugin
{
    const API_VERSION = 3;
    protected $enabled = true;
    
    /* ================= Helpers ================= */

    private function basePath(): string
    {
        $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        return ($scriptDir === '/' ? '' : $scriptDir);
    }

    private function redirect(string $path = '/'): void
    {
        header('Location: ' . $this->basePath() . $path);
        exit;
    }

    private function projectsDir(): string
    {
        $dir = dirname(__DIR__, 2) . '/storage/projects/';

        if (!is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        return $dir;
    }

        
    private $pdo;
    protected $db;
    private function usersFile(): string
    {
        return __DIR__ . '/../UserManager/data/users.json';
    }

    /** โฟลเดอร์เก็บไฟล์ PDF (public) */
    private function uploadsDir(): string
    {
        // โฟลเดอร์ /uploads/projects อยู่ที่เว็บ (ข้างๆ content, themes, plugins)
        return dirname(__DIR__, 2) . '/uploads/projects/';
    }

    private function previewTool(string $name, string $legacy): string
    {
        $paths = [$legacy];
        $paths = array_merge($paths, glob(
            'C:/Users/*/AppData/Local/Microsoft/WinGet/Packages/' .
            'oschwartz10612.Poppler_Microsoft.Winget.Source_8wekyb3d8bbwe/' .
            'poppler-*/Library/bin/' . $name
        ) ?: []);
        foreach ($paths as $path) if (is_file($path)) return '"' . str_replace('"', '', $path) . '"';
        return '"' . $legacy . '"';
    }

    /** Save user-supplied portfolio images and make them available to the viewer. */
    private function saveProjectImages(string $slug): void
    {
        if (empty($_FILES['images']) || !is_array($_FILES['images']['name'] ?? null)) return;
        $root = dirname(__DIR__, 2);
        $dir  = $root . '/uploads/project-images/';
        if (!is_dir($dir)) mkdir($dir, 0777, true);
        $insert = $this->pdo->prepare("INSERT INTO project_images
            (project_slug, image_path, image_name, page_number, ocr_text, caption)
            VALUES (?, ?, ?, NULL, '', ?)");
        foreach ($_FILES['images']['name'] as $i => $original) {
            if (($_FILES['images']['error'][$i] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) continue;
            $tmp = $_FILES['images']['tmp_name'][$i] ?? '';
            $size = (int)($_FILES['images']['size'][$i] ?? 0);
            if (!$tmp || $size > 10 * 1024 * 1024) continue;
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = finfo_file($finfo, $tmp);
            finfo_close($finfo);
            $exts = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($exts[$mime])) continue;
            $name = $slug . '_cover_' . uniqid() . '.' . $exts[$mime];
            if (!move_uploaded_file($tmp, $dir . $name)) continue;
            $insert->execute([$slug, '/uploads/project-images/' . $name, (string)$original, trim(pathinfo((string)$original, PATHINFO_FILENAME))]);
        }
    }

    private function themeTplExists(string $tpl): bool
    {
        $theme = $this->getPico()->getConfig('theme') ?? 'mytheme';
        $tplPath = dirname(__DIR__, 2) . "/themes/$theme/$tpl.twig";
        return is_file($tplPath);
    }

    private function slugify(string $s): string
    {
        $s = trim($s);
        $slug = preg_replace('~[^a-zA-Z0-9]+~', '-', iconv('UTF-8','ASCII//TRANSLIT//IGNORE',$s));
        $slug = strtolower(trim($slug, '-'));
        return $slug !== '' ? $slug : ('p-' . time());
    }

    private function loadUsers(): array
    {
        $file = $this->usersFile();
        if (!is_file($file)) return [];
        $arr = json_decode(file_get_contents($file), true);
        return is_array($arr) ? $arr : [];
    }

    private function mapUserById(): array

    
    {
        $map = [];
        foreach ($this->loadUsers() as $u) {
            $map[$u['student_id']] = trim(($u['stdname'] ?? '') . ' ' . ($u['surname'] ?? ''));
        }
        return $map;
    }

    /* =============== Lifecycle (POST routes) =============== */

    public function onPluginsLoaded()
    {
        
        if (session_status() === PHP_SESSION_NONE) session_start();
        $dsn = "mysql:host=127.0.0.1;port=3306;dbname=cms;charset=utf8mb4";
        $user = "root";
        $pass = "";

        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->initDb();
    }

        private function initDb()
        {
            if ($this->db) return;

            $host = 'localhost';
            $db   = 'cms';        // 👈 ชื่อ DB / Database
            $user = 'root';
            $pass = '';
            $charset = 'utf8mb4';

            $dsn = "mysql:host=$host;dbname=$db;charset=$charset";

            $this->db = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        }

        /** ดึงรายชื่อคณะจาก DB สำหรับ create/edit form */
        private function getFacultyList(): array
        {
            try {
                $stmt = $this->pdo->query("SELECT id, name FROM faculties ORDER BY id");
                return $stmt->fetchAll(PDO::FETCH_ASSOC);
            } catch (Throwable $e) {
                return [];
            }
        }

            private function handleReview()
            {
                if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
                    return;
                }

                if (!isset($_SESSION['student_id'])) {
                    die('กรุณาเข้าสู่ระบบ');
                }

                if ($_SESSION['role'] !== 'teacher') {
                    die('เฉพาะอาจารย์เท่านั้น');
                }

                $slug = $_POST['slug'];
                $rating = (int) $_POST['rating'];
                $comment = $_POST['comment'];
                $teacher = $_SESSION['student_id'];

                $stmt = $this->pdo->prepare("
                    INSERT INTO reviews (project_slug, teacher_id, rating, comment)
                    VALUES (?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        rating = VALUES(rating),
                        comment = VALUES(comment)
                ");

                $stmt->execute([$slug, $teacher, $rating, $comment]);

                $this->redirect('/projects/' . $slug);
            }


    public function onRequestUrl(&$url){

        if (preg_match('#^ocr-boxes/([a-zA-Z0-9-]+)/([0-9]+)$#', trim((string)$url, '/'), $ocrMatch)) {
            $slug = $ocrMatch[1];
            $page = max(1, (int)$ocrMatch[2]);
            $query = trim((string)($_GET['q'] ?? ''));
            $stmt = $this->pdo->prepare('SELECT pdf_path FROM projects WHERE slug = ?');
            $stmt->execute([$slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $root = dirname(__DIR__, 2);
            $pdf = $row && !empty($row['pdf_path']) ? realpath($root . str_replace('/', DIRECTORY_SEPARATOR, $row['pdf_path'])) : false;
            if (!$pdf || !is_file($pdf) || $query === '') { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['boxes'=>[]]); exit; }

            $tmp = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'pico_ocr_box_' . uniqid();
            $pngBase = $tmp . '_page';
            $poppler = $this->previewTool('pdftoppm.exe', 'C:\\poppler\\Library\\bin\\pdftoppm.exe');
            shell_exec($poppler . ' -png -f ' . $page . ' -l ' . $page . ' -r 300 -singlefile "' . str_replace('"', '', $pdf) . '" "' . $pngBase . '" 2>NUL');
            $png = $pngBase . '.png';
            $boxes = [];
            if (is_file($png)) {
                $tesseract = '"C:\\Program Files\\Tesseract-OCR\\tesseract.exe"';
                $tessdata = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tessdata';
                $tessArg = is_file($tessdata . DIRECTORY_SEPARATOR . 'tha.traineddata') ? ' --tessdata-dir "' . str_replace('"', '', $tessdata) . '"' : '';
                // Tesseract ต้องรับ --tessdata-dir ก่อนชื่อไฟล์ config (tsv)
                $tsv = shell_exec($tesseract . ' "' . str_replace('"', '', $png) . '" stdout -l tha+eng --oem 1 --psm 6' . $tessArg . ' tsv 2>NUL') ?? '';
                if (trim($tsv) === '' && is_file($tessdata . DIRECTORY_SEPARATOR . 'tha.traineddata')) {
                    $tsv = shell_exec($tesseract . ' "' . str_replace('"', '', $png) . '" stdout -l tha --oem 1 --psm 11' . $tessArg . ' tsv 2>NUL') ?? '';
                }
                $size = @getimagesize($png);
                $width = (int)($size[0] ?? 1); $height = (int)($size[1] ?? 1);
                $queryLower = mb_strtolower($query, 'UTF-8');
                $queryCompact = preg_replace('/\s+/u', '', $queryLower);
                foreach (preg_split('/\R/', $tsv) as $index => $line) {
                    if ($index === 0 || $line === '') continue;
                    $cols = str_getcsv($line, "\t");
                    if (count($cols) < 12) continue;
                    $text = trim((string)$cols[11]);
                    $textCompact = preg_replace('/\s+/u', '', mb_strtolower($text, 'UTF-8'));
                    $matched = $text !== '' && mb_stripos($textCompact, $queryCompact, 0, 'UTF-8') !== false;
                    if (!$matched && $text !== '' && mb_strlen($queryCompact, 'UTF-8') >= 2) {
                        $hits = 0;
                        foreach (preg_split('//u', $queryCompact, -1, PREG_SPLIT_NO_EMPTY) as $char) {
                            if (mb_strpos($textCompact, $char, 0, 'UTF-8') !== false) $hits++;
                        }
                        $matched = $hits >= (int)ceil(mb_strlen($queryCompact, 'UTF-8') * .6);
                    }
                    if ($matched) {
                        $boxes[] = ['x'=>(int)$cols[6] / $width * 100, 'y'=>(int)$cols[7] / $height * 100, 'w'=>(int)$cols[8] / $width * 100, 'h'=>(int)$cols[9] / $height * 100];
                    }
                }
                @unlink($png);
            }
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['boxes'=>$boxes], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (preg_match('#^pdf-info/([a-zA-Z0-9-]+)$#', trim((string)$url, '/'), $infoMatch)) {
            $stmt = $this->pdo->prepare("SELECT pdf_path FROM projects WHERE slug = ?");
            $stmt->execute([$infoMatch[1]]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $root = dirname(__DIR__, 2);
            $pdf = $row && !empty($row['pdf_path']) ? realpath($root . str_replace('/', DIRECTORY_SEPARATOR, $row['pdf_path'])) : false;
            if (!$pdf || !is_file($pdf)) { http_response_code(404); exit; }
            $cmd = $this->previewTool('pdfinfo.exe', 'C:\\poppler\\Library\\bin\\pdfinfo.exe') . ' "' . str_replace('"', '', $pdf) . '" 2>NUL';
            $info = shell_exec($cmd) ?? '';
            $pages = 0;
            if (preg_match('/^Pages:\s*(\d+)/mi', $info, $m)) $pages = (int)$m[1];
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['pages' => $pages]);
            exit;
        }

        if (preg_match('#^pdf-page/([a-zA-Z0-9-]+)/([0-9]+)$#', trim((string)$url, '/'), $pageMatch)) {
            $slug = $pageMatch[1];
            $page = max(1, (int)$pageMatch[2]);
            $stmt = $this->pdo->prepare("SELECT pdf_path FROM projects WHERE slug = ?");
            $stmt->execute([$slug]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            $root = dirname(__DIR__, 2);
            $pdf = $row && !empty($row['pdf_path']) ? realpath($root . str_replace('/', DIRECTORY_SEPARATOR, $row['pdf_path'])) : false;
            $uploads = realpath($root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'projects');
            if (!$pdf || !$uploads || strpos(strtolower($pdf), strtolower($uploads . DIRECTORY_SEPARATOR)) !== 0 || !is_file($pdf)) {
                http_response_code(404); exit('ไม่พบไฟล์ PDF');
            }
            $cacheDir = $root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'pdf-preview';
            if (!is_dir($cacheDir)) @mkdir($cacheDir, 0777, true);
            $cache = $cacheDir . DIRECTORY_SEPARATOR . $slug . '_page_' . $page . '.png';
            if (!is_file($cache)) {
                $base = $cacheDir . DIRECTORY_SEPARATOR . $slug . '_page_' . $page;
                $cmd = $this->previewTool('pdftoppm.exe', 'C:\\poppler\\Library\\bin\\pdftoppm.exe') .
                    ' -png -f ' . $page . ' -l ' . $page . ' -r 120 -singlefile "' . str_replace('"', '', $pdf) . '" "' . str_replace('"', '', $base) . '" 2>NUL';
                shell_exec($cmd);
                $generated = $base . '.png';
                if (is_file($generated)) @rename($generated, $cache);
            }
            if (!is_file($cache)) { http_response_code(500); exit('สร้างภาพตัวอย่างไม่สำเร็จ'); }
            header('Content-Type: image/png');
            header('Cache-Control: public, max-age=86400');
            readfile($cache);
            exit;
        }

        // Serve project PDFs explicitly as inline content for the preview iframe.
        // This avoids browser/server download handlers from taking over the viewer.
        if (preg_match('#^pdf-preview/([a-zA-Z0-9-]+)$#', trim((string)$url, '/'), $pm)) {
            $stmt = $this->pdo->prepare("SELECT pdf_path, pdf_name FROM projects WHERE slug = ?");
            $stmt->execute([$pm[1]]);
            $pdf = $stmt->fetch(PDO::FETCH_ASSOC);
            $root = dirname(__DIR__, 2);
            $file = $pdf && !empty($pdf['pdf_path'])
                ? realpath($root . str_replace('/', DIRECTORY_SEPARATOR, $pdf['pdf_path']))
                : false;
            $uploads = realpath($root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'projects');
            if (!$file || !$uploads || strpos(strtolower($file), strtolower($uploads . DIRECTORY_SEPARATOR)) !== 0 || !is_file($file)) {
                http_response_code(404);
                exit('ไม่พบไฟล์ PDF');
            }
            // Return JSON rather than a PDF response. IDM/Chrome then cannot
            // classify the preview request as a downloadable document.
            $bytes = file_get_contents($file);
            if ($bytes === false) { http_response_code(500); exit('อ่านไฟล์ไม่สำเร็จ'); }
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store');
            echo json_encode(['data' => base64_encode($bytes)], JSON_UNESCAPED_SLASHES);
            header('X-Content-Type-Options: nosniff');
            exit;
        }

        // ===== REVIEW SUBMIT =====
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'submit_review') {
            $this->handleReview();
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_ocr_line') {
            if (!UserHelper::isLoggedIn()) { http_response_code(403); exit('กรุณาเข้าสู่ระบบ'); }
            $slug = preg_replace('/[^a-zA-Z0-9\-]/', '', (string)($_POST['slug'] ?? ''));
            $page = max(1, (int)($_POST['page'] ?? 0));
            $line = max(1, (int)($_POST['line'] ?? 0));
            $text = trim((string)($_POST['text'] ?? ''));
            $owner = $this->pdo->prepare('SELECT owner_id FROM projects WHERE slug = ?');
            $owner->execute([$slug]);
            $ownerId = $owner->fetchColumn();
            if (!$ownerId || (!UserHelper::isAdmin() && (string)$ownerId !== (string)($_SESSION['student_id'] ?? ''))) {
                http_response_code(403); exit('ไม่มีสิทธิ์แก้ไขข้อความ OCR');
            }
            $stmt = $this->pdo->prepare('UPDATE pdf_text_index SET line_text = ? WHERE project_slug = ? AND page_number = ? AND line_number = ? AND is_ocr = 1');
            $stmt->execute([$text, $slug, $page, $line]);
            $this->redirect('/projects/' . $slug . '?ocr_saved=1#ocr-review');
            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST'
            && isset($_POST['action'])
            && in_array($_POST['action'], ['like','dislike'])
            && UserHelper::isLoggedIn()
        ) {

            $slug = $_POST['slug'] ?? null;
            $type = $_POST['action'];
            $userId = $_SESSION['student_id'];

            if ($slug) {

                // ตรวจว่ามี reaction อยู่ไหม
                $stmt = $this->pdo->prepare("
                    SELECT type FROM project_reactions
                    WHERE project_slug = ? AND user_id = ?
                ");
                $stmt->execute([$slug, $userId]);
                $existing = $stmt->fetchColumn();

                if (!$existing) {
                    // ยังไม่เคยกด → insert
                    $stmt = $this->pdo->prepare("
                        INSERT INTO project_reactions
                        (project_slug, user_id, type, created_at)
                        VALUES (?, ?, ?, NOW())
                    ");
                    $stmt->execute([$slug, $userId, $type]);

                } elseif ($existing !== $type) {
                    // เคยกด แต่เปลี่ยนประเภท → update
                    $stmt = $this->pdo->prepare("
                        UPDATE project_reactions
                        SET type = ?, created_at = NOW()
                        WHERE project_slug = ? AND user_id = ?
                    ");
                    $stmt->execute([$type, $slug, $userId]);
                }

                $this->redirect('/projects/' . $slug);
                return;
            }
        }

        file_put_contents(__DIR__.'/debug.txt',
            "METHOD=" . ($_SERVER['REQUEST_METHOD'] ?? '') . "\n" .
            "URL_PARAM=" . $url . "\n" .
            "REQUEST_URI=" . ($_SERVER['REQUEST_URI'] ?? '') . "\n\n",
            FILE_APPEND
        );


        // ===== AJAX: get_majors =====
        if (isset($_GET['action']) && $_GET['action'] === 'get_majors') {
            header('Content-Type: application/json; charset=utf-8');
            $fid  = (int)($_GET['faculty_id'] ?? 0);
            $fname = trim($_GET['faculty_name'] ?? '');

            // รองรับทั้ง faculty_id และ faculty_name
            if (!$fid && $fname !== '') {
                $fs = $this->pdo->prepare("SELECT id FROM faculties WHERE name = ? LIMIT 1");
                $fs->execute([$fname]);
                $fid = (int)($fs->fetchColumn() ?: 0);
            }

            if (!$fid) { echo json_encode([]); exit; }
            $stmt = $this->pdo->prepare(
                "SELECT id, name FROM majors WHERE faculty_id = ? ORDER BY name"
            );
            $stmt->execute([$fid]);
            echo json_encode($stmt->fetchAll(PDO::FETCH_ASSOC));
            exit;
        }

        // ===== AJAX: get_teachers =====
        if (isset($_GET['action']) && $_GET['action'] === 'get_teachers') {
            header('Content-Type: application/json; charset=utf-8');
            $fid = (int)($_GET['faculty_id'] ?? 0);
            $mid = (int)($_GET['major_id']   ?? 0);
            $sql = "SELECT student_id, stdname, surname FROM users WHERE role = 'teacher'";
            $params = [];
            if ($fid) { $sql .= " AND faculty_id = ?"; $params[] = $fid; }
            if ($mid) { $sql .= " AND major_id = ?";   $params[] = $mid; }
            $sql .= " ORDER BY stdname";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            $out  = array_map(fn($u) => [
                'student_id' => $u['student_id'],
                'name'       => trim($u['stdname'] . ' ' . $u['surname']),
            ], $rows);
            echo json_encode($out);
            exit;
        }

        // ===== AJAX: get user by student_id =====
        if (isset($_GET['action']) && $_GET['action'] === 'get_user') {

            $studentId = trim($_GET['student_id'] ?? '');

            if ($studentId === '') {
                echo json_encode(['success' => false]);
                exit;
            }

            if (!$this->db) $this->initDb();

            $stmt = $this->db->prepare("
                SELECT stdname, surname 
                FROM users 
                WHERE student_id = ?
            ");

            $stmt->execute([$studentId]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);

            header('Content-Type: application/json');

            if ($user) {
                echo json_encode([
                    'success' => true,
                    'name' => $user['stdname'] . ' ' . $user['surname']
                ]);
            } else {
                echo json_encode(['success' => false]);
            }

            exit;
        }



        /* =============== Admin Logic =============== */
        if ($url === 'admin/users' && $_SERVER['REQUEST_METHOD'] === 'POST') {

            if (!UserHelper::isAdmin()) die('403');

            if (!$this->db) $this->initDb();

            $stmt = $this->db->prepare("
                UPDATE users
                SET role = ?
                WHERE student_id = ?
            ");

            $stmt->execute([
                $_POST['role'],
                $_POST['student_id']
            ]);

            $this->redirect('/admin/users');
        }


        /* ---------- CREATE (DB) ---------- */
        $uri  = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        $path = '/' . ltrim(str_replace($base, '', $uri), '/');

        $pdfPath = null;
        $pdfName = null;
        $pdfSize = 0;
        $advisor = trim($_POST['advisor_name'] ?? '');
        $faculty = trim($_POST['faculty'] ?? '');
        $major   = trim($_POST['major'] ?? '');
        $academicYear = trim($_POST['academic_year'] ?? '');
        $semester     = (int) ($_POST['semester'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $path === '/create-projects') {

            if (!isset($_SESSION['student_id']) || $_SESSION['student_id'] === '') {
                die('กรุณาเข้าสู่ระบบก่อน');
            }

            $title = trim($_POST['title'] ?? '');
            if ($title === '') die('กรุณาใส่ชื่อโปรเจกต์');

            $slug = $this->slugify($title);
            $desc = trim($_POST['description'] ?? '');
            $tags = array_filter(array_map('trim', explode(',', $_POST['tags'] ?? '')));
            $members = array_filter(array_map('trim', explode(',', $_POST['members'] ?? '')));

            $ownerId = (string) $_SESSION['student_id'];
            $userMap = $this->mapUserById();
            $ownerName = $userMap[$ownerId]
                ?? trim(($_SESSION['stdname'] ?? '') . ' ' . ($_SESSION['surname'] ?? ''));

            // ===== PDF Upload =====
            if (!empty($_FILES['pdf']) && ($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

                if ($_FILES['pdf']['error'] !== UPLOAD_ERR_OK) {
                    die('อัปโหลดไฟล์ผิดพลาด');
                }

                $tmp = $_FILES['pdf']['tmp_name'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $tmp);
                finfo_close($finfo);

                if ($mime !== 'application/pdf') die('อนุญาตเฉพาะไฟล์ PDF');
                if (($_FILES['pdf']['size'] ?? 0) > 20 * 1024 * 1024) die('ไฟล์ใหญ่เกิน 20MB');

                $uploads = dirname(__DIR__,2) . '/uploads/projects/';
                if (!is_dir($uploads)) mkdir($uploads, 0777, true);

                $filename = $slug . '.' . time() . '.pdf';
                $dest = $uploads . $filename;

                if (!move_uploaded_file($tmp, $dest)) die('บันทึกไฟล์ไม่สำเร็จ');
                @chmod($dest, 0644);

                $pdfPath = '/uploads/projects/' . $filename;
                $pdfName = $_FILES['pdf']['name'] ?? 'project.pdf';
                $pdfSize = $_FILES['pdf']['size'] ?? 0;
            }

            // ===== INSERT DB =====
                $stmt = $this->pdo->prepare("
                    INSERT INTO projects
                    (title, slug, description, advisor_name, faculty, major,
                    academic_year, semester,
                    owner_id, owner_name, members, tags,
                    pdf_path, pdf_name, pdf_size, created_at)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW())
                ");

                $stmt->execute([
                    $title,
                    $slug,
                    $desc,
                    $advisor,
                    $faculty,
                    $major,
                    $academicYear,
                    $semester,
                    $ownerId,
                    $ownerName,
                    json_encode($members, JSON_UNESCAPED_UNICODE),
                    json_encode($tags, JSON_UNESCAPED_UNICODE),
                    $pdfPath,
                    $pdfName,
                    $pdfSize
                ]);

                $this->saveProjectImages($slug);

                // ===== INDEX PDF =====
                if ($pdfPath) {
                    require_once dirname(__DIR__) . '/SearchPlugin/PdfIndexer.php';
                    $abs = dirname(__DIR__, 2) . $pdfPath;
                    PdfIndexer::index($this->pdo, $slug, $abs);
                }

            $this->redirect('/projects/' . $slug);
        }



        /* ---------- DELETE ---------- */
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
        $clean = '/' . ltrim(str_replace($base, '', $path), '/');

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $clean === '/delete-project') {

            if (session_status() === PHP_SESSION_NONE) session_start();
            if (empty($_SESSION['student_id'])) die('ต้องเข้าสู่ระบบ');

            $slug = preg_replace('/[^a-zA-Z0-9\-]/', '', $_POST['slug'] ?? '');
            if ($slug === '') die('ข้อมูลไม่ถูกต้อง');

            // --- ดึงจาก DB ---
            $stmt = $this->db->prepare("SELECT * FROM projects WHERE slug = ?");
            $stmt->execute([$slug]);
            $proj = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$proj) die('ไม่พบโปรเจค');
            if ($proj['owner_id'] != $_SESSION['student_id']) die('ไม่มีสิทธิ์ลบ');

            // ลบไฟล์ PDF
            if (!empty($proj['pdf_path'])) {
                $abs = dirname(__DIR__, 2) . $proj['pdf_path'];
                @unlink($abs);
            }

            $imgStmt = $this->db->prepare("SELECT image_path FROM project_images WHERE project_slug = ?");
            $imgStmt->execute([$slug]);
            foreach ($imgStmt->fetchAll(PDO::FETCH_COLUMN) as $imgPath) {
                @unlink(dirname(__DIR__, 2) . $imgPath);
            }

            // ลบ DB
            $del = $this->db->prepare("DELETE FROM projects WHERE slug = ?");
            $del->execute([$slug]);

            // redirect กลับ
            $redirect = $_POST['redirect'] ?? $this->basePath();
            header("Location: " . $redirect);
            exit;
        }



        /* ---------- EDIT (DB) ---------- */
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
        $clean = '/' . ltrim(str_replace($base, '', $path), '/');

        if ($_SERVER['REQUEST_METHOD'] === 'POST' && $clean === '/edit-projects') {

            if (session_status() === PHP_SESSION_NONE) session_start();
            if (empty($_SESSION['student_id'])) die('ต้องเข้าสู่ระบบ');

            if (!$this->db) $this->initDb();
            $pdo = $this->db;

            $slug = preg_replace('/[^a-zA-Z0-9\-]/', '', $_POST['slug'] ?? '');
            if ($slug === '') die('slug ว่าง');

            // โหลดโปรเจค
            $stmt = $pdo->prepare("SELECT * FROM projects WHERE slug = ?");
            $stmt->execute([$slug]);
            $proj = $stmt->fetch();

            if (!$proj) die('ไม่พบโปรเจกต์');

            // permission
            if (!UserHelper::isAdmin() && ($_SESSION['student_id'] ?? '') !== $proj['owner_id']) {
                die('ไม่มีสิทธิ์แก้ไข');
            }

            $title   = trim($_POST['title'] ?? $proj['title']);
            $desc    = trim($_POST['description'] ?? $proj['description']);
            $tagsCsv = trim($_POST['tags'] ?? '');
            $tags    = array_values(array_filter(array_map('trim', explode(',', $tagsCsv))));
            $members = array_values(array_filter(array_map('trim', explode(',', $_POST['members'] ?? ''))));
            $advisor = trim($_POST['advisor_name'] ?? $proj['advisor_name']);
            $faculty = trim($_POST['faculty'] ?? $proj['faculty']);
            $major   = trim($_POST['major'] ?? $proj['major']);
            $academicYear = trim($_POST['academic_year'] ?? '');
            $semester     = (int) ($_POST['semester'] ?? 0);

            // pdf เดิม
            $pdfPath = $proj['pdf_path'];
            $pdfName = $proj['pdf_name'];
            $pdfSize = $proj['pdf_size'];



            // ===== Replace PDF =====
            if (!empty($_FILES['pdf']) && ($_FILES['pdf']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {

                $err = $_FILES['pdf']['error'];
                if ($err !== UPLOAD_ERR_OK) die('อัปโหลดไฟล์ผิดพลาด');

                $tmp   = $_FILES['pdf']['tmp_name'];
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime  = finfo_file($finfo, $tmp);
                finfo_close($finfo);

                if ($mime !== 'application/pdf') die('อนุญาตเฉพาะ PDF');
                if (($_FILES['pdf']['size'] ?? 0) > 20 * 1024 * 1024) die('ไฟล์ใหญ่เกิน 20MB');

                $uploads = dirname(__DIR__,2) . '/uploads/projects/';
                if (!is_dir($uploads)) mkdir($uploads, 0777, true);

                if (!empty($pdfPath)) {
                    @unlink(dirname(__DIR__,2) . $pdfPath);
                }

                $filename = $slug . '.' . time() . '.pdf';
                $dest = $uploads . $filename;
                move_uploaded_file($tmp, $dest);

                $pdfPath = '/uploads/projects/' . $filename;
                $pdfName = $_FILES['pdf']['name'] ?? 'project.pdf';
                $pdfSize = $_FILES['pdf']['size'] ?? 0;
            }

            // ===== UPDATE =====
            $stmt = $pdo->prepare("
                UPDATE projects
                SET title = ?, description = ?, 
                    advisor_name = ?, faculty = ?, major = ?,academic_year = ?,
                    semester = ?,
                    tags = ?, members = ?, 
                    pdf_path = ?, pdf_name = ?, pdf_size = ?
                WHERE slug = ?
            ");

            $stmt->execute([
                $title,
                $desc,
                $advisor,
                $faculty,
                $major,
                $academicYear,
                $semester,
                json_encode($tags, JSON_UNESCAPED_UNICODE),
                json_encode($members, JSON_UNESCAPED_UNICODE),
                $pdfPath,
                $pdfName,
                $pdfSize,
                $slug
            ]);
            $this->saveProjectImages($slug);
                // ===== RE-INDEX PDF ถ้ามีการเปลี่ยนไฟล์ =====
                if (!empty($_FILES['pdf']['name'])) {
                    require_once dirname(__DIR__) . '/SearchPlugin/PdfIndexer.php';
                    $abs = dirname(__DIR__, 2) . $pdfPath;
                    PdfIndexer::index($pdo, $slug, $abs);
                }


            $this->redirect('/projects/' . $slug);
        }

    }

    /* =============== Page Rendering =============== */

    public function onPageRendering(&$templateName, array &$twigVariables)
    {

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            file_put_contents(__DIR__ . '/debug_post.txt', print_r([

                'post' => $_POST,
                'files' => $_FILES
            ], true));
        }


        $user = UserHelper::currentUser();

        // ✅ ส่งให้ twig ด้วยชื่อ user
        $twigVariables['user'] = $user;

        // (จะเก็บ current_user ไว้ด้วยก็ได้)
        $twigVariables['current_user'] = $user;

        $twigVariables['is_admin'] = UserHelper::isAdmin();


            $uri  = $_SERVER['REQUEST_URI'] ?? '';
            $path = parse_url($uri, PHP_URL_PATH);
            $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
            $cleanPath = '/' . ltrim(str_replace($base, '', $path), '/');

            if (strpos($cleanPath, '/admin') === 0) {
            // ===== ADMIN PANEL =====
            $twigVariables['meta']['title'] = 'Admin Panel';
            if (!UserHelper::isAdmin()) {
                http_response_code(403);
                die('403 Forbidden');
            }


            // ===== USERS =====
            if ($cleanPath === '/admin/users') {
                $twigVariables['meta']['title'] = 'Manage Users';
                $twigVariables['users'] = AdminPassive::loadUsers();
                $templateName = 'admin_users.twig';
                return;
            }

            // ===== PROJECTS =====
            if ($cleanPath === '/admin/projects') {
                $twigVariables['meta']['title'] = 'Manage Projects';
                $twigVariables['projects'] = AdminPassive::loadProjects();
                $templateName = 'admin_projects.twig';
                return;
            }


            // ===== DASHBOARD =====
            $templateName = 'admin.twig';
            return;
        }




        // debug ชั่วคราว (ลบออกภายหลังได้)
        $twigVariables['_debug_session'] = [
            'student_id' => $_SESSION['student_id'] ?? null,
            'stdname'    => $_SESSION['stdname'] ?? null,
            'surname'    => $_SESSION['surname'] ?? null,
        ];

        
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        /* ---------- โปรเจคแนะนำ สุ่มจากใน DB ---------- */

        $path = parse_url($uri, PHP_URL_PATH);
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');

        $cleanPath = '/' . ltrim(str_replace($base, '', $path), '/');


        if ($templateName === 'admin' || strpos($uri, '/admin/users') !== false) {
            $twigVariables['users'] = $this->loadUsers();
        }

        // รองรับทั้ง / และ /index
        if ($cleanPath === '/' || $cleanPath === '/index') {

            $dir = $this->projectsDir();
            $projects = [];

            foreach (glob($dir . '*.json') as $file) {
                $p = json_decode(file_get_contents($file), true);
                if (!empty($p) && is_array($p)) {
                    // กันข้อมูลเสีย
                    if (!isset($p['slug'])) {
                        $p['slug'] = basename($file, '.json');
                    }
                    $projects[] = $p;
                }
            }

            // มีแค่ 1 ก็ยังต้องโชว์
            if (count($projects) > 0) {
                shuffle($projects);
                $twigVariables['featured_projects'] = array_slice($projects, 0, 3);
            } else {
                $twigVariables['featured_projects'] = [];
            }
        }


            // === FEATURED PROJECTS FROM DB ===
                $stmt = $this->pdo->query("
                    SELECT slug, title, description 
                    FROM projects 
                    ORDER BY created_at DESC 
                    LIMIT 6
                ");

                $twigVariables['featured_projects'] = $stmt->fetchAll(PDO::FETCH_ASSOC);



               /* ---------- PATH SETUP ---------- */
            $path      = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
            $base      = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
            $cleanPath = '/' . ltrim(str_replace($base, '', $path), '/');

            /* =========================================================
            =====================  /projects  =======================
            ========================================================= */

            if (($templateName === 'projects' || preg_match('~/(projects)(/|$|\?)~', $uri))
                && strpos($cleanPath, '/users/') !== 0) {

                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                if (!$this->db) $this->initDb();
                $pdo = $this->db;

                /* =========================
                ===== GET SLUG ==========
                ========================= */

                $slug = '';
                // อ่าน slug จาก path เท่านั้น ไม่รวม query string เช่น ?highlight=...
                if (preg_match('/\/projects\/([^\/]+)/', $cleanPath, $m)) {
                    $slug = preg_replace('/[^a-zA-Z0-9\-]/', '', $m[1]);
                }

                /* =====================================================
                ====================== LIST =========================
                ===================================================== */

                if ($slug === '') {

                    $q        = trim($_GET['q'] ?? '');
                    $faculty  = trim($_GET['faculty'] ?? '');
                    $major    = trim($_GET['major'] ?? '');
                    $year     = trim($_GET['year'] ?? '');
                    $semester = trim($_GET['semester'] ?? '');
                    $sort     = $_GET['sort'] ?? '';

                    $projects = SearchEngine::projects($pdo, $q, [
                        'faculty' => $faculty,
                        'major' => $major,
                        'academic_year' => $year,
                        'semester' => $semester,
                    ], $sort);

                    foreach ($projects as &$p) {
                        $p['tags']    = $p['tags']    ? json_decode($p['tags'], true)    : [];
                        $p['members'] = $p['members'] ? json_decode($p['members'], true) : [];
                    }
                    unset($p);

                    $twigVariables['projects']     = $projects;
                    $twigVariables['search']       = compact('q', 'faculty', 'major', 'year', 'semester', 'sort');
                    $twigVariables['faculty_list'] = $this->getFacultyList(); // ✅ สำหรับ dropdown
                    $twigVariables['base_url']     = $this->basePath();       // ✅ สำหรับ AJAX

                    // ดึงปีที่มีอยู่จริงใน DB
                    $twigVariables['year_list'] = array_column(
                        $pdo->query("
                            SELECT DISTINCT academic_year
                            FROM projects
                            WHERE academic_year IS NOT NULL AND academic_year != ''
                            ORDER BY academic_year DESC
                        ")->fetchAll(PDO::FETCH_ASSOC),
                        'academic_year'
                    );

                    // FIX: หยุดที่นี่ — ไม่ให้ไหลลงไป detail block
                    return;
                }

                /* =====================================================
                ====================== DETAIL =======================
                ===================================================== */

                $stmt = $pdo->prepare("SELECT * FROM projects WHERE slug = ?");
                $stmt->execute([$slug]);
                $project = $stmt->fetch(PDO::FETCH_ASSOC);

                // FIX: เช็ค 404 ก่อนทำอย่างอื่น
                if (!$project) {
                    http_response_code(404);
                    return;
                }
                // Pico may mark extension routes as 404 before the plugin renders them.
                // A project found in MySQL is a valid detail page.
                http_response_code(200);

                /* ===== COUNT VIEW (1 user ต่อ 1 project) ===== */

                if (UserHelper::isLoggedIn()) {
                    $userId = $_SESSION['student_id'];

                    $stmt = $pdo->prepare("
                        INSERT IGNORE INTO project_views (project_slug, user_id)
                        VALUES (?, ?)
                    ");
                    $stmt->execute([$slug, $userId]);

                    if ($stmt->rowCount() > 0) {
                        $pdo->prepare("
                            UPDATE projects SET views = views + 1 WHERE slug = ?
                        ")->execute([$slug]);
                    }
                }

                /* ===== LIKE / DISLIKE COUNT ===== */

                $stmt = $pdo->prepare("
                    SELECT
                        SUM(type='like')    AS likes,
                        SUM(type='dislike') AS dislikes
                    FROM project_reactions
                    WHERE project_slug = ?
                ");
                $stmt->execute([$slug]);
                $counts = $stmt->fetch(PDO::FETCH_ASSOC);

                $twigVariables['likes']    = $counts['likes']    ?? 0;
                $twigVariables['dislikes'] = $counts['dislikes'] ?? 0;

                /* ===== USER REACTION ===== */

                $userReaction = null;
                if (UserHelper::isLoggedIn()) {
                    $stmt = $pdo->prepare("
                        SELECT type FROM project_reactions
                        WHERE project_slug = ? AND user_id = ?
                    ");
                    $stmt->execute([$slug, $_SESSION['student_id']]);
                    $userReaction = $stmt->fetchColumn();
                }
                $twigVariables['user_reaction'] = $userReaction;

                /* ===== AVG RATING ===== */

                $stmt = $pdo->prepare("
                    SELECT ROUND(AVG(rating), 1) FROM reviews WHERE project_slug = ?
                ");
                $stmt->execute([$slug]);
                $twigVariables['avg_rating'] = $stmt->fetchColumn();

                /* ===== REVIEWS ===== */

                $stmt = $pdo->prepare("
                    SELECT r.*, u.stdname, u.surname
                    FROM reviews r
                    JOIN users u ON r.teacher_id = u.student_id
                    WHERE r.project_slug = ?
                    ORDER BY r.created_at DESC
                ");
                $stmt->execute([$slug]);
                $twigVariables['reviews'] = $stmt->fetchAll(PDO::FETCH_ASSOC);

                /* ===== DECODE ===== */

                $project['tags']    = $project['tags']    ? json_decode($project['tags'], true)    : [];
                $project['members'] = $project['members'] ? json_decode($project['members'], true) : [];

                /* ===== PDF URL ===== */
                if (!empty($project['pdf_path'])) {
                    $project['pdf_url'] = $this->basePath() . $project['pdf_path'];
                    $project['pdf_preview_url'] = $this->basePath() . '/pdf-preview/' . rawurlencode($slug);
                }

                /* ===== VIEW / LIKE / DISLIKE (for detail display) ===== */
                $stmtStats = $pdo->prepare("
                    SELECT
                        (SELECT COUNT(*) FROM project_views v WHERE v.project_slug = ?) AS view_count,
                        (SELECT COUNT(*) FROM project_reactions r WHERE r.project_slug = ? AND r.type='like') AS like_count,
                        (SELECT COUNT(*) FROM project_reactions r WHERE r.project_slug = ? AND r.type='dislike') AS dislike_count
                ");
                $stmtStats->execute([$slug, $slug, $slug]);
                $stats = $stmtStats->fetch(PDO::FETCH_ASSOC);
                $project['view_count']   = $stats['view_count']   ?? 0;
                $project['like_count']   = $stats['like_count']   ?? 0;
                $project['dislike_count'] = $stats['dislike_count'] ?? 0;

                /* ===== CAN EDIT ===== */
                $currentUid = $_SESSION['student_id'] ?? null;
                $twigVariables['can_edit']   = $currentUid && (UserHelper::isAdmin() || $currentUid === $project['owner_id']);
                $twigVariables['student_id'] = $currentUid;
                $twigVariables['role']       = $_SESSION['role'] ?? null;

                /* ===== MEMBERS DISPLAY ===== */
                $membersDisplay = [];
                if (!empty($project['members'])) {
                    foreach ($project['members'] as $memberId) {
                        $stmtM = $pdo->prepare("SELECT stdname, surname FROM users WHERE student_id = ?");
                        $stmtM->execute([$memberId]);
                        $mu = $stmtM->fetch(PDO::FETCH_ASSOC);
                        $membersDisplay[] = [
                            'id'   => $memberId,
                            'name' => $mu ? trim($mu['stdname'] . ' ' . $mu['surname']) : $memberId,
                        ];
                    }
                }
                $twigVariables['members_display'] = $membersDisplay;

                // Images extracted from the PDF plus images uploaded for the portfolio.
                $imgStmt = $pdo->prepare("SELECT * FROM project_images
                    WHERE project_slug = ? ORDER BY page_number IS NULL, page_number, id");
                $imgStmt->execute([$slug]);
                $twigVariables['project_images'] = $imgStmt->fetchAll(PDO::FETCH_ASSOC);

                $ocrStmt = $pdo->prepare('SELECT page_number, line_number, line_text FROM pdf_text_index WHERE project_slug = ? AND is_ocr = 1 ORDER BY page_number, line_number LIMIT 500');
                $ocrStmt->execute([$slug]);
                $twigVariables['ocr_lines'] = $ocrStmt->fetchAll(PDO::FETCH_ASSOC);

                // Lightweight related-project list for the current MySQL installation.
                // It uses shared faculty/major/tags until an embedding provider is configured.
                $rel = $pdo->prepare("SELECT slug, title, description, faculty, major
                    FROM projects
                    WHERE slug <> ? AND (faculty = ? OR major = ? OR tags LIKE ?)
                    ORDER BY created_at DESC LIMIT 6");
                $rel->execute([$slug, $project['faculty'] ?? '', $project['major'] ?? '', '%' . ($project['major'] ?? '') . '%']);
                $twigVariables['related_projects'] = $rel->fetchAll(PDO::FETCH_ASSOC);

                /* ===== PAGE TITLE ===== */
                $twigVariables['meta']['title'] = $project['title'] ?? 'รายละเอียดโปรเจค';

                $twigVariables['project'] = $project;
                $templateName = 'project_detail.twig';

                return; // FIX: หยุดที่นี่เสมอ
            }

            /* ---------- USER PROFILE (DB) ---------- */

            if ($templateName === 'user-projects' || $cleanPath === '/my-projects' || preg_match('~^/users/([^/]+)(/projects)?$~', $cleanPath, $m)) {

                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                $targetId = ($templateName === 'user-projects' || $cleanPath === '/my-projects')
                    ? ($_SESSION['student_id'] ?? ($twigVariables['current_user']['student_id'] ?? ''))
                    : $m[1];

                if (!$this->db) $this->initDb();
                $pdo = $this->db;

                // FIX: โหลดข้อมูล user ด้วย ไม่แค่ project
                $stmt = $pdo->prepare("SELECT * FROM users WHERE student_id = ?");
                $stmt->execute([$targetId]);
                $profileUser = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$profileUser) {
                    http_response_code(404);
                    return;
                }

                $twigVariables['profile_user'] = $profileUser; // FIX: ส่ง user data ไป template ด้วย
                $twigVariables['student_id']   = $_SESSION['student_id'] ?? null;
                $twigVariables['is_owner']     =
                    isset($_SESSION['student_id'])
                    && $_SESSION['student_id'] === $targetId;

                if ($templateName === 'user-projects' || $cleanPath === '/my-projects' || !empty($m[2])) {
                    $stmt = $pdo->prepare("
                        SELECT * FROM projects
                        WHERE owner_id = ?
                        ORDER BY created_at DESC
                    ");
                    $stmt->execute([$targetId]);
                    $mine = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    foreach ($mine as &$p) {
                        $p['tags']    = $p['tags']    ? json_decode($p['tags'], true)    : [];
                        $p['members'] = $p['members'] ? json_decode($p['members'], true) : [];
                        if (!empty($p['pdf_path'])) {
                            $p['pdf_url'] = $this->basePath() . $p['pdf_path'];
                        }
                    }
                    unset($p);
                    $twigVariables['my_projects'] = $mine;
                    $templateName = 'user-projects.twig';
                } else {
                    $templateName = 'user.twig';
                }
                return;
            }

            /* ---------- EDIT FORM (DB) ---------- */

            // รองรับทั้ง /edit-projects?slug=xxx และ /edit-projects/xxx
            $editSlug = '';
            if ($cleanPath === '/edit-projects') {
                $editSlug = preg_replace('/[^a-zA-Z0-9\-]/', '', $_GET['slug'] ?? '');
            } elseif (preg_match('~^/edit-projects/([^/]+)$~', $cleanPath, $em)) {
                $editSlug = preg_replace('/[^a-zA-Z0-9\-]/', '', $em[1]);
            }

            if ($editSlug !== '') {

                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                if (empty($_SESSION['student_id'])) {
                    http_response_code(403);
                    die('กรุณาเข้าสู่ระบบ');
                }

                if (!$this->db) $this->initDb();
                $pdo = $this->db;

                $slug = $editSlug;

                $stmt = $pdo->prepare("SELECT * FROM projects WHERE slug = ?");
                $stmt->execute([$slug]);
                $p = $stmt->fetch(PDO::FETCH_ASSOC);

                if (!$p) die('ไม่พบโปรเจค');

                // permission check
                $uid = (string) $_SESSION['student_id'];
                if (!UserHelper::isAdmin() && $uid !== (string)$p['owner_id']) {
                    http_response_code(403);
                    die('ไม่มีสิทธิ์แก้ไขโปรเจคนี้');
                }

                $p['tags']    = $p['tags']    ? json_decode($p['tags'], true)    : [];
                $p['members'] = $p['members'] ? json_decode($p['members'], true) : [];

                if (!empty($p['pdf_path'])) {
                    $p['pdf_url'] = $this->basePath() . $p['pdf_path'];
                }

                $twigVariables['is_edit']     = true;
                $twigVariables['form_action'] = $this->basePath() . '/edit-projects';
                $twigVariables['project']     = $p;
                $twigVariables['faculty_list'] = $this->getFacultyList(); // ✅ เพิ่ม

                $templateName = 'edit-projects.twig';
                return;
            }

            /* ---------- CREATE FORM ---------- */
            if ($cleanPath === '/create-projects' && $_SERVER['REQUEST_METHOD'] === 'GET') {

                if (empty($_SESSION['student_id'])) {
                    $this->redirect('/login');
                    return;
                }

                $twigVariables['faculty_list'] = $this->getFacultyList(); // ✅
                $twigVariables['base_url']     = $this->basePath();
                $templateName = 'create.twig';
                return;
            }



        


    }
            
}
