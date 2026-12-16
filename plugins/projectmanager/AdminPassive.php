<?php

class AdminPassive
{
    public static function loadUsers(): array
    {
        try {
            $pdo = new PDO(
                "mysql:host=localhost;dbname=cms;charset=utf8mb4",
                "root",
                "",
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );

            $stmt = $pdo->query("SELECT * FROM users ORDER BY student_id ASC");
            return $stmt->fetchAll();

        } catch (Exception $e) {
            return [];
        }
    }


    public static function loadProjects(): array
    {
        try {
            $pdo = new PDO(
                "mysql:host=localhost;dbname=cms;charset=utf8mb4",
                "root",
                "",
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );

            $stmt = $pdo->query("
                SELECT 
                    p.id,
                    p.title,
                    p.slug,
                    p.owner_id,
                    p.created_at,
                    u.stdname,
                    u.surname
                FROM projects p
                LEFT JOIN users u 
                    ON p.owner_id = u.student_id
                ORDER BY p.created_at DESC
            ");

            return $stmt->fetchAll();

        } catch (Exception $e) {
            return [];
        }
    }





    public static function handle(string $path, ProjectManager $pm, array &$twig, string &$template)

    
    {
        if (!UserHelper::isAdmin()) {
            http_response_code(403);
            die('403 Forbidden');
        }

        if ($path === '/admin/users') {
            $twig['users'] = self::loadUsers();
            $template = 'admin_users.twig';
            return;
        }
        
        $projectsDir = $pm->projectsDir();
        if ($path === '/admin/projects') {
            $twig['projects'] = self::loadProjects();
            $template = 'admin_projects.twig';
            return;
        }

        // Dashboard
        $users    = self::loadUsers();
        $projects = self::loadProjects();

        $twig['user_count']    = count($users);
        $twig['project_count'] = count($projects);
        $twig['users']        = $users;
        $twig['projects']     = $projects;

        $template = 'admin.twig';
    }
}
