<?php

class PdfIndexer
{
    private static ?string $ocrLang = null;
    public static function index(PDO $pdo, string $slug, string $absPath, bool $forceOcr = false): void
    {
        if (!is_file($absPath)) return;

        $pdo->prepare("DELETE FROM pdf_text_index WHERE project_slug = ?")
            ->execute([$slug]);

        $text  = self::extractWithPdftotext($absPath);
        $isOcr = false;

        if ($forceOcr || self::isImageOnly($text)) {
            $text  = self::extractWithOcr($absPath);
            $isOcr = true;
        }

        self::insertLines($pdo, $slug, $text, $isOcr);
        self::extractImages($pdo, $slug, $absPath);
    }

    /* ── Windows full paths ── */
    private static function q(string $path): string
    {
        return '"' . str_replace('"', '', $path) . '"';
    }
    private static function tool(string $name, string $legacy): string
    {
        $candidates = [$legacy];
        if (str_ends_with(strtolower($name), '.exe')) {
            $candidates = array_merge($candidates, glob(
                'C:/Users/*/AppData/Local/Microsoft/WinGet/Packages/' .
                'oschwartz10612.Poppler_Microsoft.Winget.Source_8wekyb3d8bbwe/' .
                'poppler-*/Library/bin/' . $name
            ) ?: []);
        }
        foreach ($candidates as $path) {
            if (is_file($path)) return self::q($path);
        }
        return self::q($legacy);
    }
    private static function pdftotext(): string { return self::tool('pdftotext.exe', 'C:\\poppler\\Library\\bin\\pdftotext.exe'); }
    private static function pdftoppm(): string { return self::tool('pdftoppm.exe', 'C:\\poppler\\Library\\bin\\pdftoppm.exe'); }
    private static function pdfimages(): string { return self::tool('pdfimages.exe', 'C:\\poppler\\Library\\bin\\pdfimages.exe'); }
    private static function tesseract(): string { return self::tool('tesseract.exe', 'C:\\Program Files\\Tesseract-OCR\\tesseract.exe'); }
    private static function imageMagick(): string
    {
        foreach (['C:\\Program Files\\ImageMagick-7.1.1-Q16-HDRI\\magick.exe', 'C:\\Program Files\\ImageMagick-7.1.0-Q16-HDRI\\magick.exe'] as $path) {
            if (is_file($path)) return self::q($path);
        }
        return 'magick';
    }

    /* ── pdftotext ── */
    private static function extractWithPdftotext(string $path): string
    {
        $cmd = self::pdftotext() . ' -layout -enc UTF-8 ' . self::q($path) . ' -';
        return shell_exec($cmd) ?? '';
    }

    private static function isImageOnly(string $text): bool
    {
        $pages = preg_split('/\f/', $text);
        $total = strlen(trim($text));
        $count = max(count($pages), 1);
        return ($total / $count) < 50;
    }

    /* ── Tesseract OCR ── */
    private static function extractWithOcr(string $pdfPath): string
    {
        $tmp    = sys_get_temp_dir();
        $prefix = $tmp . DIRECTORY_SEPARATOR . 'pico_ocr_' . uniqid() . '_page';

        shell_exec(self::pdftoppm() . ' -png -r 300 ' . self::q($pdfPath) . ' ' . self::q($prefix));

        $pngs = glob($prefix . '-*.png');
        if (empty($pngs)) return '';

        sort($pngs);

        $allText = '';
        foreach ($pngs as $png) {
            $prepared = self::preprocessImage($png);
            $outBase = $png . '_ocr';
            shell_exec(self::tesseract() . ' ' . self::q($prepared) . ' ' . self::q($outBase) . ' -l ' . self::ocrLanguage() . ' --oem 1 --psm 6' . self::tessdataArg() . ' 2>NUL');
            $txtFile = $outBase . '.txt';
            if (is_file($txtFile)) {
                $allText .= file_get_contents($txtFile) . "\f";
                @unlink($txtFile);
            }
            if ($prepared !== $png) @unlink($prepared);
            @unlink($png);
        }

        return $allText;
    }

    /* ── Insert ลง DB ── */
    private static function insertLines(PDO $pdo, string $slug, string $text, bool $isOcr): void
    {
        $pages = preg_split('/\f/', $text);

        $stmt = $pdo->prepare("
            INSERT INTO pdf_text_index
                (project_slug, page_number, line_number, line_text, is_ocr)
            VALUES (?, ?, ?, ?, ?)
        ");

        foreach ($pages as $pageIdx => $pageText) {
            $pageNo = $pageIdx + 1;
            $lines  = explode("\n", $pageText);

            foreach ($lines as $lineIdx => $line) {
                $line = trim($line);
                if ($line === '') continue;

                $stmt->execute([
                    $slug,
                    $pageNo,
                    $lineIdx + 1,
                    $line,
                    $isOcr ? 1 : 0,
                ]);
            }
        }
    }

    /**
     * Extract embedded PDF images, keep their source page, and OCR each image.
     * This is intentionally optional: if pdfimages is unavailable, normal PDF
     * text indexing still succeeds and the caller can retry after installing
     * Poppler.
     */
    private static function extractImages(PDO $pdo, string $slug, string $pdfPath): void
    {
        $root = dirname(__DIR__, 2);
        $dir  = $root . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'project-images';
        if (!is_dir($dir)) @mkdir($dir, 0777, true);

        $old = $pdo->prepare("SELECT image_path FROM project_images WHERE project_slug = ?");
        $old->execute([$slug]);
        foreach ($old->fetchAll(PDO::FETCH_COLUMN) as $path) {
            $abs = $root . str_replace('/', DIRECTORY_SEPARATOR, (string)$path);
            if (is_file($abs)) @unlink($abs);
        }
        $pdo->prepare("DELETE FROM project_images WHERE project_slug = ?")->execute([$slug]);

        $prefix = $dir . DIRECTORY_SEPARATOR . $slug . '_' . uniqid() . '_img';
        $list   = shell_exec(self::pdfimages() . ' -list ' . self::q($pdfPath) . ' 2>NUL') ?? '';
        $pages  = [];
        foreach (preg_split('/\R/', $list) as $line) {
            if (preg_match('/^\s*(\d+)\s+\d+\s+\w+\s+/', $line, $m)) {
                $pages[] = (int)$m[1];
            }
        }

        shell_exec(self::pdfimages() . ' -png ' . self::q($pdfPath) . ' ' . self::q($prefix) . ' 2>NUL');
        $files = glob($prefix . '-*') ?: [];
        sort($files, SORT_NATURAL);
        if (!$files) return;

        $insert = $pdo->prepare("INSERT INTO project_images
            (project_slug, image_path, image_name, page_number, ocr_text, caption)
            VALUES (?, ?, ?, ?, ?, ?)");

        foreach ($files as $i => $file) {
            if (!is_file($file)) continue;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            if (!in_array($ext, ['png', 'jpg', 'jpeg'], true)) { @unlink($file); continue; }
            $page = $pages[$i] ?? null;
            $name = $slug . '_image_' . ($i + 1) . '.' . $ext;
            $final = $dir . DIRECTORY_SEPARATOR . $name;
            @rename($file, $final);

            $ocr = self::ocrImage($final);
            $path = '/uploads/project-images/' . $name;
            $caption = $page ? 'ภาพจากหน้า ' . $page : 'ภาพจากเอกสาร PDF';
            $insert->execute([$slug, $path, $name, $page, $ocr, $caption]);
        }
    }

    private static function ocrImage(string $path): string
    {
        $prepared = self::preprocessImage($path);
        $out = $path . '_ocr';
        shell_exec(self::tesseract() . ' ' . self::q($prepared) . ' ' . self::q($out) . ' -l ' . self::ocrLanguage() . ' --oem 1 --psm 11' . self::tessdataArg() . ' 2>NUL');
        $txt = is_file($out . '.txt') ? (string)file_get_contents($out . '.txt') : '';
        if (is_file($out . '.txt')) @unlink($out . '.txt');
        if ($prepared !== $path) @unlink($prepared);
        return trim($txt);
    }

    private static function preprocessImage(string $path): string
    {
        $prepared = $path . '_prepared.png';
        shell_exec(self::imageMagick() . ' ' . self::q($path)
            . ' -colorspace Gray -contrast-stretch 0x12% -sharpen 0x1 '
            . self::q($prepared) . ' 2>NUL');
        return is_file($prepared) ? $prepared : $path;
    }

    private static function ocrLanguage(): string
    {
        if (self::$ocrLang !== null) return self::$ocrLang;
        $thai = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tessdata' . DIRECTORY_SEPARATOR . 'tha.traineddata';
        $langs = shell_exec(self::tesseract() . ' --list-langs' . self::tessdataArg() . ' 2>NUL') ?? '';
        self::$ocrLang = is_file($thai) || str_contains($langs, "\ntha\n") ? 'tha+eng' : 'eng';
        return self::$ocrLang;
    }

    private static function tessdataArg(): string
    {
        $dir = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'tessdata';
        return is_file($dir . DIRECTORY_SEPARATOR . 'eng.traineddata')
            ? ' --tessdata-dir ' . self::q($dir) : '';
    }

    public static function ensureIndexed(PDO $pdo, string $slug, string $absPath): void
    {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM pdf_text_index WHERE project_slug = ?");
        $stmt->execute([$slug]);
        if ((int)$stmt->fetchColumn() === 0) {
            self::index($pdo, $slug, $absPath);
        }
    }
}
