<?php

class UserHelper {

    /**
     * ดึงข้อมูลผู้ใช้จาก session
     */
    public static function currentUser() {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['student_id'])) {
            return null;
        }

        $studentId = $_SESSION['student_id'];

        try {
            // CONNECT DB
            $dsn  = "mysql:host=127.0.0.1;port=3306;dbname=cms;charset=utf8mb4";
            $user = "root";
            $pass = "";

            $pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);

            $stmt = $pdo->prepare("SELECT * FROM users WHERE student_id = ?");
            $stmt->execute([$studentId]);
            $u = $stmt->fetch();

            // กันกรณีไม่เจอ user
            if (!$u || !is_array($u)) {
                return null;
            }

            $_SESSION['role'] = $u['role'] ?? 'student';

            return [
                'student_id' => (string)$studentId,
                'stdname'    => $u['stdname'] ?? '',
                'surname'    => $u['surname'] ?? '',
                'gender'     => $u['gender'] ?? 'other',
                'role'       => $u['role'] ?? 'student',
            ];

        } catch (Throwable $e) {
            return null;
        }
    }

    /**
     * ตรวจสอบว่ามีผู้ใช้ล็อกอินอยู่หรือไม่
     */
    public static function isLoggedIn(): bool {
        return self::currentUser() !== null;
    }

    /**
     * ตรวจสอบว่าเป็น admin หรือไม่
     */
    public static function isAdmin(): bool {
        $u = self::currentUser();
        return is_array($u) && ($u['role'] ?? '') === 'admin';
    }

    /**
     * ตรวจสอบว่าเป็น teacher หรือไม่
     */
    public static function isTeacher(): bool {
        $u = self::currentUser();
        return is_array($u) && ($u['role'] ?? '') === 'teacher';
    }

    /**
     * ตรวจสอบว่าเป็นเจ้าของโปรเจคหรือไม่
     */
    public static function isOwner(array $project): bool {
        if (session_status() !== PHP_SESSION_ACTIVE) {
            session_start();
        }

        if (empty($_SESSION['student_id'])) return false;

        return isset($project['owner_id'])
            && (string)$project['owner_id'] === (string)$_SESSION['student_id'];
    }

}
