<?php


// Keep OAuth credentials outside the repository. Set these in the web-server environment.
define('CLIENT_ID', getenv('PICO_GOOGLE_CLIENT_ID') ?: '');
define('CLIENT_SECRET', getenv('PICO_GOOGLE_CLIENT_SECRET') ?: '');
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';


class UserManager extends AbstractPicoPlugin
{
        const API_VERSION = 3;
    protected $enabled = true;
    private $dataFile;
    private $pdo;

    protected $profileUser = null;
    protected $isProfile = false;



    /** ===== Helpers ===== */
    private function basePath(): string
    {
        // รองรับกรณีติดตั้งใต้ซับโฟลเดอร์ เช่น /CMS หรือ /pico
        $scriptDir = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/\\');
        return ($scriptDir === '/' ? '' : $scriptDir);
    }

    private function redirect(string $path = '/'): void
    {
        // $path ต้องขึ้นต้นด้วย / เช่น '/login'
        header('Location: ' . $this->basePath() . $path);
        exit;
    }

    /** ===== Lifecycle ===== */
    public function onPluginsLoaded()
    {
        $this->dataFile = __DIR__ . '/data/users.json';

        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        // ✅ CONNECT DB
        $dsn = "mysql:host=127.0.0.1;port=3306;dbname=cms;charset=utf8mb4";
        $user = "root";
        $pass = "";

        $this->pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }



        public function onRequestUrl(&$url)
        {
            // ---------- GOOGLE ----------
            if ($url === 'google-login') {
                $this->googleLogin();
                return;
            }

            if ($url === 'google-callback') {
                $this->googleCallback();
                return;
            }

            // ---------- EDIT OWN PROFILE ----------
            if ($url === 'profile/edit') {
                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }
                if (empty($_SESSION['student_id'])) {
                    $this->redirect('/login');
                }

                if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
                    $stdname = trim($_POST['stdname'] ?? '');
                    $surname = trim($_POST['surname'] ?? '');
                    $email   = trim($_POST['email'] ?? '');
                    $phone   = trim($_POST['phone'] ?? '');
                    $address = trim($_POST['address'] ?? '');
                    $gender  = trim($_POST['gender'] ?? '');
                    $profileImage = '';
                    if (!empty($_FILES['profile_image']['tmp_name']) && is_uploaded_file($_FILES['profile_image']['tmp_name'])) {
                        $file = $_FILES['profile_image'];
                        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
                        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024 || !isset($allowed[$mime])) {
                            $_SESSION['profile_edit_error'] = 'รูปโปรไฟล์ต้องเป็น JPG, PNG หรือ WEBP และมีขนาดไม่เกิน 5 MB';
                            $url = 'profile-edit';
                            return;
                        }
                        $uploadDir = dirname(__DIR__, 2) . '/uploads/profile-images';
                        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                        $filename = $_SESSION['student_id'] . '-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                        if (!move_uploaded_file($file['tmp_name'], $uploadDir . '/' . $filename)) {
                            $_SESSION['profile_edit_error'] = 'ไม่สามารถบันทึกรูปโปรไฟล์ได้';
                            $url = 'profile-edit';
                            return;
                        }
                        $profileImage = '/uploads/profile-images/' . $filename;
                    }
                    $password = (string)($_POST['password'] ?? '');
                    $confirm  = (string)($_POST['confirm_password'] ?? '');
                    $id = (string)$_SESSION['student_id'];
                    $error = '';

                    if ($stdname === '' || $surname === '' || $email === '') {
                        $error = 'กรุณากรอกชื่อ นามสกุล และอีเมลให้ครบ';
                    } elseif ($phone !== '' && !preg_match('/^[0-9]{1,10}$/', $phone)) {
                        $error = 'เบอร์โทรต้องเป็นตัวเลขไม่เกิน 10 หลัก';
                    } elseif ($password !== '' && (strlen($password) < 8 || $password !== $confirm)) {
                        $error = 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และต้องตรงกัน';
                    } else {
                        $check = $this->pdo->prepare('SELECT 1 FROM users WHERE (email = ? OR phone = ?) AND student_id <> ? LIMIT 1');
                        $check->execute([$email, $phone, $id]);
                        if ($check->fetch()) {
                            $error = 'อีเมลหรือเบอร์โทรนี้ถูกใช้โดยบัญชีอื่นแล้ว';
                        }
                    }

                    if ($error !== '') {
                        $_SESSION['profile_edit_error'] = $error;
                    } else {
                        if ($password !== '') {
                            $sql = 'UPDATE users SET stdname=?, surname=?, email=?, phone=?, address=?, gender=?, password=?';
                            $params = [$stdname, $surname, $email, $phone, $address, $gender, password_hash($password, PASSWORD_DEFAULT)];
                        } else {
                            $sql = 'UPDATE users SET stdname=?, surname=?, email=?, phone=?, address=?, gender=?';
                            $params = [$stdname, $surname, $email, $phone, $address, $gender];
                        }
                        if ($profileImage !== '') { $sql .= ', profile_image=?'; $params[] = $profileImage; }
                        $sql .= ' WHERE student_id=?'; $params[] = $id;
                        $stmt = $this->pdo->prepare($sql);
                        $stmt->execute($params);
                        $_SESSION['stdname'] = $stdname;
                        $_SESSION['surname'] = $surname;
                        $_SESSION['profile_edit_success'] = 'บันทึกข้อมูลส่วนตัวเรียบร้อยแล้ว';
                    }
                }

                $url = 'profile-edit';
                return;
            }

            // ---------- USER PROFILE ----------
            if (preg_match('#^users/([0-9]+)(/projects)?$#', $url, $m)) {
                $studentId = $m[1];

                $dsn  = "mysql:host=localhost;dbname=cms;charset=utf8mb4";
                $user = "root";
                $pass = "";

                $pdo = new PDO($dsn, $user, $pass, [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]);

                $stmt = $pdo->prepare("SELECT * FROM users WHERE student_id=?");
                $stmt->execute([$studentId]);
                $u = $stmt->fetch();

                if (!$u) {
                    die('ไม่พบผู้ใช้');
                }

                $this->profileUser = $u;
                $this->isProfile   = true;

                $url = !empty($m[2]) ? 'user-projects' : 'user';
                return;
            }


            // ---------- POST ONLY ----------
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
                return;
            }

            $action    = $_POST['action'] ?? '';
            $studentId = trim($_POST['student_id'] ?? '');
            $stdname   = trim($_POST['stdname'] ?? '');
            $surname   = trim($_POST['surname'] ?? '');
            $gender = $_POST['gender'] ?? '';
            $email = trim($_POST['email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $password  = $_POST['password'] ?? '';
            $confirm   = $_POST['confirm_password'] ?? '';

            // ---------- LOGIN ----------
            if ($action === 'login') {

                $stmt = $this->pdo->prepare("SELECT * FROM users WHERE student_id = ?");
                $stmt->execute([$studentId]);
                $u = $stmt->fetch();

                if ($u && password_verify($password, $u['password'])) {

                    $_SESSION['student_id'] = $u['student_id'];
                    $_SESSION['stdname']    = $u['stdname'];
                    $_SESSION['surname']    = $u['surname'];
                    $_SESSION['role']       = $u['role'];

                    $this->redirect('/users/' . $u['student_id']);
                    exit;
                }

                // ❌ login fail
                $_SESSION['login_error'] = 'ID หรือรหัสผ่านไม่ถูกต้อง';
                $this->redirect('/login');
                exit;
            }

            // ---------- REGISTER ----------
            if ($action === 'register') {

                $error = null;

                // ===== Required Check =====
                if (!$studentId || !$email || !$phone || !$stdname || !$surname || !$password || !$confirm) {
                    $error = "กรอกข้อมูลไม่ครบ";
                }

                // ===== student_id validation =====
                elseif (!preg_match('/^[A-Za-z0-9]{8,}$/', $studentId)) {
                    $error = "รหัสนักศึกษาต้องอย่างน้อย 8 ตัว และเป็นภาษาอังกฤษหรือตัวเลขเท่านั้น";
                }

                // ===== password validation =====
                elseif (!preg_match('/^[A-Za-z0-9]{8,}$/', $password)) {
                    $error = "รหัสผ่านต้องอย่างน้อย 8 ตัว และเป็นภาษาอังกฤษหรือตัวเลขเท่านั้น";
                }

                // ===== password confirm =====
                elseif ($password !== $confirm) {
                    $error = "รหัสผ่านไม่ตรงกัน";
                }

                // ===== phone validation =====
                elseif (!preg_match('/^[0-9]{1,10}$/', $phone)) {
                    $error = "เบอร์โทรต้องเป็นตัวเลขไม่เกิน 10 หลัก";
                }

                // ===== Duplicate check =====
                else {
                    $check = $this->pdo->prepare("
                        SELECT 1 FROM users 
                        WHERE student_id=? OR email=? OR phone=?
                    ");
                    $check->execute([$studentId, $email, $phone]);

                    if ($check->fetch()) {
                        $error = "รหัสนักศึกษา Email หรือเบอร์โทร ถูกใช้แล้ว";
                    }
                }

                // ===== Insert =====
                $hash = password_hash($password, PASSWORD_DEFAULT);

                try {

                    $stmt = $this->pdo->prepare("
                        INSERT INTO users 
                        (student_id, email, phone, stdname, surname, gender, password, role, created_at)
                        VALUES (?, ?, ?, ?, ?, ?, ?, 'student', NOW())
                    ");

                    $stmt->execute([
                        $studentId,
                        $email,
                        $phone,
                        $stdname,
                        $surname,
                        $gender,
                        $hash
                    ]);

                } catch (PDOException $e) {

                    $_SESSION['register_error'] = "Email หรือข้อมูลถูกใช้แล้ว";
                    $this->redirect('/login');
                }

                $_SESSION['register_success'] = "สมัครสมาชิกสำเร็จ!";
                $this->redirect('/login');
            }

            // ---------- LOGOUT ----------
            if ($action === 'logout') {

                if (session_status() === PHP_SESSION_NONE) {
                    session_start();
                }

                $_SESSION = [];

                if (ini_get('session.use_cookies')) {
                    $params = session_get_cookie_params();
                    setcookie(session_name(), '', time() - 42000,
                        $params['path'],
                        $params['domain'],
                        $params['secure'],
                        $params['httponly']
                    );
                }

                session_destroy();

                header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
                header('Pragma: no-cache');

                $this->redirect('/');
            }
        }


    public function onPageRendering(&$templateName, array &$twigVariables)
    {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }

        if (isset($_SESSION['login_error'])) {
            $twigVariables['login_error'] = $_SESSION['login_error'];
            unset($_SESSION['login_error']); // 🔥 ลบตรงนี้แทน
        }

        if (isset($_SESSION['profile_edit_error'])) {
            $twigVariables['profile_edit_error'] = $_SESSION['profile_edit_error'];
            unset($_SESSION['profile_edit_error']);
        }
        if (isset($_SESSION['profile_edit_success'])) {
            $twigVariables['profile_edit_success'] = $_SESSION['profile_edit_success'];
            unset($_SESSION['profile_edit_success']);
        }

        // ===== CURRENT USER =====
        $currentUser = UserHelper::currentUser();

        $twigVariables['current_user'] = $currentUser;
        $twigVariables['is_logged_in'] = $currentUser !== null;

        if ($currentUser) {
            $twigVariables['student_id'] = $currentUser['student_id'];
            $twigVariables['stdname']    = $currentUser['stdname'];
            $twigVariables['surname']    = $currentUser['surname'];
            $twigVariables['full_name']  = trim($currentUser['stdname'] . ' ' . $currentUser['surname']);
            $twigVariables['role']       = $currentUser['role'] ?? 'student';
        } else {
            $twigVariables['student_id'] = null;
            $twigVariables['full_name']  = '';
            $twigVariables['role']       = null;
        }

        // ===== LOGIN FORM =====
        if ($templateName === 'login') {
            $twigVariables['form_action'] = $this->basePath() . '/login';
        }

        // ===== PROTECT CREATE PAGE =====
        $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
        $base = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
        $cleanPath = '/' . ltrim(str_replace($base, '', $path), '/');

        if ($cleanPath === '/create-project' && !$currentUser) {
            $_SESSION['next_url'] = $_SERVER['REQUEST_URI'] ?? ($this->basePath() . '/create-project');
            $this->redirect('/login');
        }

        // ===== GOOGLE REGISTER DATA =====
        if (!empty($_SESSION['google_register'])) {
            $twigVariables['google'] = $_SESSION['google_register'];
        }

        // ===== PROFILE PAGE =====
        if (!empty($this->isProfile)) {
            $twigVariables['profile_user'] = $this->profileUser;
        }

        $twigVariables['session'] = $_SESSION;

        unset($_SESSION['register_error']);
        unset($_SESSION['register_success']);
    }




    public static function canCreateProject(): bool
    {
        return isset($_SESSION['student_id'])
            && in_array($_SESSION['role'] ?? 'student', ['student', 'admin']);
    }

/////////////////////////////////// GOOGLE LOGIN ////////////////////////////////////////////////
private function googleLogin() {
    $clientId = '204202208106-jkeuuu3ell1h8n4o8h7popij3lse84jq.apps.googleusercontent.com';
    $redirect = 'http://localhost/CMS/google-callback';

    $url = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query([
        'client_id' => $clientId,
        'redirect_uri' => $redirect,
        'response_type' => 'code',
        'scope' => 'email profile',
        'access_type' => 'online',
        'prompt' => 'select_account'
    ]);

    header('Location: ' . $url);
    exit;
}


private function googleCallback()
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    if (!isset($_GET['code'])) {
        die('No code from Google');
    }

    $post = http_build_query([
        'code'          => $_GET['code'],
        'client_id'     => CLIENT_ID,
        'client_secret' => CLIENT_SECRET,
        'redirect_uri'  => 'http://localhost/CMS/google-callback',
        'grant_type'    => 'authorization_code',
    ]);

    $context = stream_context_create([
        'http' => [
            'method'  => 'POST',
            'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
            'content' => $post,
            'ignore_errors' => true
        ]
    ]);

    $response = file_get_contents('https://oauth2.googleapis.com/token', false, $context);
    if ($response === false) {
        die('Token request failed');
    }

    $token = json_decode($response, true);
    if (!isset($token['access_token'])) {
        exit('Token error');
    }

    $userinfo = file_get_contents(
        'https://www.googleapis.com/oauth2/v2/userinfo?access_token=' . $token['access_token']
    );

    $user = json_decode($userinfo, true);

    if (!isset($user['email'])) {
        exit('Userinfo error');
    }

    $email   = $user['email'];
    $stdname = $user['given_name'] ?? '';
    $surname = $user['family_name'] ?? '';

    // จำกัด domain
    if (!str_ends_with($email, '@mail.rmutk.ac.th')) {
        die('เฉพาะอีเมล RMUTK');
    }

    // 🔑 1. เช็คจาก EMAIL ก่อน
    $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = ?");
    $stmt->execute([$email]);
    $u = $stmt->fetch();

    if (!$u) {

        // ยังไม่มี account → สร้างใหม่
        $studentId = explode('@', $email)[0];
        $password = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

        $stmt = $this->pdo->prepare("
            INSERT INTO users (student_id, email, stdname, surname, password, role, created_at)
            VALUES (?, ?, ?, ?, ?, 'student', NOW())
        ");

        $stmt->execute([
            $studentId,
            $email,
            $stdname,
            $surname,
            $password
        ]);

        $stmt = $this->pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $u = $stmt->fetch();
    }

    // ✅ login account เดิม (ไม่ overwrite ข้อมูล)
    $_SESSION['student_id'] = $u['student_id'];
    $_SESSION['stdname']    = $u['stdname'];
    $_SESSION['surname']    = $u['surname'];
    $_SESSION['role']       = $u['role'];

    $this->redirect('/users/' . $u['student_id']);
    exit;
}



}
