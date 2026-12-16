<?php

/**
 * FacultyManager Plugin
 * - โหลด faculty_data จาก DB แทน hardcode
 * - ส่ง teachers_by_faculty ให้ Twig ใช้กรอง advisor
 * - AJAX endpoint: ?action=get_majors&faculty_id=X
 * - AJAX endpoint: ?action=get_teachers&faculty_id=X&major_id=Y
 */
class FacultyManager extends AbstractPicoPlugin
{
    const API_VERSION = 3;
    protected $enabled = true;

    private $pdo;

    /* ───────── DB ───────── */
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

    /* ───────── Lifecycle ───────── */
    public function onPluginsLoaded()
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }

    public function onRequestUrl(&$url)
    {
        $action = $_GET['action'] ?? '';

        /* ── AJAX: get_majors ── */
        if ($action === 'get_majors') {
            header('Content-Type: application/json');
            $fid = (int)($_GET['faculty_id'] ?? 0);
            if (!$fid) { echo json_encode([]); exit; }

            $stmt = $this->db()->prepare(
                "SELECT id, name FROM majors WHERE faculty_id = ? ORDER BY name"
            );
            $stmt->execute([$fid]);
            echo json_encode($stmt->fetchAll());
            exit;
        }

        /* ── AJAX: get_teachers (กรองตาม faculty + major) ── */
        if ($action === 'get_teachers') {
            header('Content-Type: application/json');
            $fid = (int)($_GET['faculty_id'] ?? 0);
            $mid = (int)($_GET['major_id']   ?? 0);

            $sql = "SELECT student_id, stdname, surname
                    FROM users
                    WHERE role = 'teacher'";
            $params = [];

            if ($fid) { $sql .= " AND faculty_id = ?"; $params[] = $fid; }
            if ($mid) { $sql .= " AND major_id = ?";   $params[] = $mid; }
            $sql .= " ORDER BY stdname";

            $stmt = $this->db()->prepare($sql);
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            // แปลงเป็น [{id, name}]
            $out = array_map(fn($u) => [
                'student_id' => $u['student_id'],
                'name'       => trim($u['stdname'] . ' ' . $u['surname']),
            ], $rows);

            echo json_encode($out);
            exit;
        }
    }

    public function onPageRendering(&$templateName, array &$twigVariables)
    {
        $pdo = $this->db();

        /* ── 1. faculty_data (array สำหรับ Twig dropdown เหมือนเดิม) ── */
        $faculties = $pdo->query(
            "SELECT id, name FROM faculties ORDER BY id"
        )->fetchAll();

        $majors = $pdo->query(
            "SELECT id, faculty_id, name FROM majors ORDER BY faculty_id, name"
        )->fetchAll();

        // จัดรูป: ['ชื่อคณะ' => ['สาขา1','สาขา2',...]]   ← เข้ากันได้กับ Twig เดิม
        $facultyData = [];
        $facultyById = [];
        foreach ($faculties as $f) {
            $facultyData[$f['name']] = [];
            $facultyById[$f['id']]   = $f['name'];
        }
        foreach ($majors as $m) {
            $fname = $facultyById[$m['faculty_id']] ?? null;
            if ($fname) $facultyData[$fname][] = $m['name'];
        }

        $twigVariables['faculty_data'] = $facultyData;

        /* ── 2. faculty_list (มี id ด้วย สำหรับ AJAX) ── */
        $twigVariables['faculty_list'] = $faculties;   // [{id, name}]

        /* ── 3. teachers_by_major (ใช้ใน create/edit form) ── */
        $stmt = $pdo->query(
            "SELECT u.student_id, u.stdname, u.surname,
                    f.id AS faculty_id, f.name AS faculty_name,
                    m.id AS major_id,   m.name AS major_name
             FROM users u
             LEFT JOIN faculties f ON f.id = u.faculty_id
             LEFT JOIN majors    m ON m.id = u.major_id
             WHERE u.role = 'teacher'
             ORDER BY f.id, m.id, u.stdname"
        );
        $teachers = $stmt->fetchAll();

        // จัดรูป: [faculty_id => [major_id => [{student_id, name}]]]
        $teacherMap = [];
        foreach ($teachers as $t) {
            $fid = $t['faculty_id'] ?? 0;
            $mid = $t['major_id']   ?? 0;
            $teacherMap[$fid][$mid][] = [
                'student_id' => $t['student_id'],
                'name'       => trim($t['stdname'] . ' ' . $t['surname']),
            ];
        }
        $twigVariables['teacher_map'] = $teacherMap;
    }
}