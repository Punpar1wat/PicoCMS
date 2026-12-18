<?php

/** Shared project search: exact, fuzzy, synonym and hybrid ranking. */
final class SearchEngine
{
    private const BUILTIN = [
        'ocr' => ['ocr', 'สแกนข้อความ', 'อ่านข้อความ', 'tesseract'],
        'tesseract' => ['ocr', 'สแกนข้อความ', 'อ่านข้อความ', 'tesseract'],
        'database' => ['database', 'ฐานข้อมูล', 'mysql', 'ฐานข้อมูลเชิงสัมพันธ์'],
        'mysql' => ['mysql', 'database', 'ฐานข้อมูล'],
        'ai' => ['ai', 'ปัญญาประดิษฐ์', 'machine learning', 'อัจฉริยะ'],
        'ปัญญาประดิษฐ์' => ['ai', 'ปัญญาประดิษฐ์', 'machine learning'],
        'ค้นหา' => ['ค้นหา', 'search', 'สืบค้น', 'retrieval'],
    ];

    public static function projects(PDO $pdo, string $q, array $filters, string $sort = ''): array
    {
        $where = [];
        $params = [];
        foreach (['faculty', 'major', 'academic_year', 'semester'] as $key) {
            if (($filters[$key] ?? '') !== '') { $where[] = "p.$key = ?"; $params[] = $filters[$key]; }
        }
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmt = $pdo->prepare("SELECT p.*, (SELECT COUNT(*) FROM project_views v WHERE v.project_slug=p.slug) view_count,
            (SELECT COUNT(*) FROM project_reactions r WHERE r.project_slug=p.slug AND r.type='like') like_count,
            (SELECT COUNT(*) FROM project_reactions r WHERE r.project_slug=p.slug AND r.type='dislike') dislike_count
            FROM projects p $whereSql");
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if ($q === '') return self::sort($rows, $sort);

        $terms = self::terms($q, $pdo);
        $queryVector = EmbeddingService::configured() ? EmbeddingService::embed($q) : null;
        foreach ($rows as &$row) {
            $hay = implode(' ', [$row['title'] ?? '', $row['description'] ?? '', $row['faculty'] ?? '', $row['major'] ?? '', $row['tags'] ?? '']);
            $row['_score'] = self::score($hay, $terms, $q);
            $row['_semantic_score'] = 0.0;
            if ($queryVector) {
                $ev = $pdo->prepare('SELECT embedding_json FROM project_embeddings WHERE project_slug=? AND model=?');
                $ev->execute([$row['slug'], EmbeddingService::model()]);
                $stored = json_decode((string)$ev->fetchColumn(), true);
                if (is_array($stored)) {
                    $semantic = max(0, EmbeddingService::cosine($queryVector, $stored));
                    $row['_semantic_score'] = round($semantic * 100, 1);
                    $row['_score'] += $semantic * 100;
                }
            }
        }
        unset($row);
        $rows = array_values(array_filter($rows, static fn($r) => $r['_score'] > 0));
        usort($rows, static fn($a, $b) => ($b['_score'] <=> $a['_score']) ?: strcmp((string)$b['created_at'], (string)$a['created_at']));
        foreach ($rows as &$row) {
            if ($row['_semantic_score'] > 0) $row['semantic_score'] = $row['_semantic_score'];
            unset($row['_score'], $row['_semantic_score']);
        }
        return $rows;
    }

    /** Query variants used by PDF/OCR hybrid search. */
    public static function variants(PDO $pdo, string $q): array
    {
        return array_values(array_unique(array_filter(array_merge([$q], self::terms($q, $pdo)))));
    }

    private static function terms(string $q, PDO $pdo): array
    {
        $terms = preg_split('/\s+/u', mb_strtolower(trim($q), 'UTF-8'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        try {
            $stmt = $pdo->prepare('SELECT term, related_terms FROM search_synonyms WHERE term = ? OR related_terms LIKE ?');
            foreach ($terms as $term) {
                $stmt->execute([$term, '%"' . $term . '"%']);
                foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
                    $terms = array_merge($terms, [$row['term']], json_decode($row['related_terms'], true) ?: []);
                }
            }
        } catch (Throwable $e) { /* migration not imported yet: built-ins remain usable */ }
        foreach ($terms as $term) if (isset(self::BUILTIN[$term])) $terms = array_merge($terms, self::BUILTIN[$term]);
        return array_values(array_unique(array_filter(array_map(static fn($v) => trim((string)$v), $terms))));
    }

    private static function score(string $haystack, array $terms, string $query): float
    {
        $hay = mb_strtolower($haystack, 'UTF-8');
        $q = mb_strtolower($query, 'UTF-8');
        $score = str_contains($hay, $q) ? 100 : 0;
        foreach ($terms as $term) {
            if ($term === '') continue;
            if (str_contains($hay, mb_strtolower($term, 'UTF-8'))) { $score += ($term === $q ? 50 : 20); continue; }
            $words = preg_split('/\s+/u', $hay, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            foreach ($words as $word) {
                similar_text($term, $word, $percent);
                if ($percent >= 72 || (mb_strlen($term, 'UTF-8') >= 4 && levenshtein($term, $word) <= 2)) { $score += 8; break; }
            }
        }
        return $score;
    }

    private static function sort(array $rows, string $sort): array
    {
        if ($sort === 'views') usort($rows, static fn($a,$b) => ((int)$b['view_count']) <=> ((int)$a['view_count']));
        elseif ($sort === 'likes') usort($rows, static fn($a,$b) => ((int)$b['like_count']) <=> ((int)$a['like_count']));
        else usort($rows, static fn($a,$b) => strcmp((string)$b['created_at'], (string)$a['created_at']));
        return $rows;
    }
}
