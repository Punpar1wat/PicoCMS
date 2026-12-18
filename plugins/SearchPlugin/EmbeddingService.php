<?php

final class EmbeddingService
{
    public static function configured(): bool
    {
        return (bool)(getenv('PICO_EMBEDDING_ENDPOINT') ?: '');
    }

    public static function model(): string
    {
        return getenv('PICO_EMBEDDING_MODEL') ?: 'text-embedding-3-small';
    }

    public static function embed(string $text): ?array
    {
        $endpoint = getenv('PICO_EMBEDDING_ENDPOINT') ?: '';
        if ($endpoint === '' || !function_exists('curl_init')) return null;
        $payload = json_encode(['model' => self::model(), 'input' => $text], JSON_UNESCAPED_UNICODE);
        $headers = ['Content-Type: application/json'];
        if ($key = getenv('PICO_EMBEDDING_API_KEY')) $headers[] = 'Authorization: Bearer ' . $key;
        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $payload,
            CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20]);
        $raw = curl_exec($ch); curl_close($ch);
        $json = json_decode((string)$raw, true);
        $vector = $json['data'][0]['embedding'] ?? $json['embedding'] ?? null;
        return is_array($vector) ? array_map('floatval', $vector) : null;
    }

    public static function text(array $project): string
    {
        return trim(implode("\n", array_filter([$project['title'] ?? '', $project['description'] ?? ''])));
    }

    public static function save(PDO $pdo, string $slug, string $text, array $vector): void
    {
        $stmt = $pdo->prepare('INSERT INTO project_embeddings (project_slug,model,content_hash,embedding_json,created_at)
            VALUES (?,?,?,?,NOW()) ON DUPLICATE KEY UPDATE content_hash=VALUES(content_hash), embedding_json=VALUES(embedding_json), created_at=NOW()');
        $stmt->execute([$slug, self::model(), hash('sha256', $text), json_encode($vector),]);
    }

    public static function cosine(array $a, array $b): float
    {
        if (count($a) !== count($b) || !$a) return 0.0;
        $dot = $na = $nb = 0.0;
        foreach ($a as $i => $v) { $dot += $v * $b[$i]; $na += $v * $v; $nb += $b[$i] * $b[$i]; }
        return ($na && $nb) ? $dot / (sqrt($na) * sqrt($nb)) : 0.0;
    }
}
