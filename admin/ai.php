<?php
// ─────────────────────────────────────────────
//  admin/ai.php  — All AI features backend
//  Place this file inside: blog-cms/admin/ai.php
// ─────────────────────────────────────────────
session_start();
require_once '../db.php';
requireUser();

header('Content-Type: application/json');

// ── Config ────────────────────────────────────
$NVIDIA_KEY = NVIDIA_API_KEY;
$TEXT_URL   = NVIDIA_TEXT_URL;
$IMG_URL    = NVIDIA_IMG_URL;
$TEXT_MODEL = NVIDIA_TEXT_MODEL;
$IMG_MODEL  = NVIDIA_IMG_MODEL;

// ── Shared curl helper ─────────────────────────
$NV_LAST_ERROR = '';
$NV_LAST_HTTP  = 0;
$NV_LAST_RAW   = '';

function nvChat(string $prompt, string $key, string $url, string $model, int $maxTokens = 300): string {
    global $NV_LAST_ERROR, $NV_LAST_HTTP, $NV_LAST_RAW;
    $NV_LAST_ERROR = '';
    $NV_LAST_HTTP  = 0;
    $NV_LAST_RAW   = '';
    $payload = [
        'model'      => $model,
        'max_tokens' => $maxTokens,
        'messages'   => [['role' => 'user', 'content' => $prompt]],
    ];
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $key,
            'Content-Type: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($payload),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $res = curl_exec($ch);
    $NV_LAST_HTTP = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if (curl_errno($ch)) {
        $NV_LAST_ERROR = 'cURL: ' . curl_error($ch);
        curl_close($ch);
        return '';
    }
    curl_close($ch);
    $NV_LAST_RAW = is_string($res) ? $res : '';
    if ($NV_LAST_HTTP >= 400) {
        $NV_LAST_ERROR = 'HTTP ' . $NV_LAST_HTTP;
        return '';
    }
    $data = json_decode($res, true);
    return $data['choices'][0]['message']['content'] ?? '';
}

// ── Title parsing helper ─────────────────────
function extractTitles(string $raw, int $limit = 5): array {
    $raw = trim($raw);

    // 1) Direct JSON
    $direct = json_decode($raw, true);
    if (is_array($direct)) {
        if (array_keys($direct) !== range(0, count($direct) - 1)) {
            if (isset($direct['titles']) && is_array($direct['titles'])) {
                return array_slice($direct['titles'], 0, $limit);
            }
        }
        return array_slice($direct, 0, $limit);
    }

    // 2) First '[' to last ']' block
    $start = strpos($raw, '[');
    $end   = strrpos($raw, ']');
    if ($start !== false && $end !== false && $end > $start) {
        $block  = substr($raw, $start, $end - $start + 1);
        $parsed = json_decode($block, true);
        if (is_array($parsed)) return array_slice($parsed, 0, $limit);
    }

    // 3) Fallback: split by lines or bullets
    $lines = preg_split('/\r?\n+/', $raw);
    $titles = [];
    foreach ($lines as $line) {
        $line = preg_replace('/^\s*([\-*]|\d+\.)\s*/', '', trim($line));
        $line = trim($line, " \t\n\r\0\x0B\"'");
        if ($line !== '') $titles[] = $line;
        if (count($titles) >= $limit) break;
    }

    return $titles;
}

// ── Route ──────────────────────────────────────
$action   = trim($_POST['action']   ?? '');
$content  = trim($_POST['content']  ?? '');
$title    = trim($_POST['title']    ?? '');
$category = trim($_POST['category'] ?? '');

switch ($action) {

    // ── 1. Title suggestions ────────────────────
    case 'titles':
        if (!$content) { echo json_encode(['error' => 'No content provided']); exit; }

        $prompt = <<<PROMPT
Generate 5 engaging, click-worthy blog post titles for the content below.
Return ONLY a valid JSON array of exactly 5 strings. No explanation, no markdown, no extra text.
Example: ["Title One", "Title Two", "Title Three", "Title Four", "Title Five"]

Content:
PROMPT . substr(strip_tags($content), 0, 800);

        $raw = nvChat($prompt, $NVIDIA_KEY, $TEXT_URL, $TEXT_MODEL, 300);
        if (!$raw && $GLOBALS['NV_LAST_ERROR']) {
            echo json_encode([
                'error' => 'AI request failed',
                'detail' => $GLOBALS['NV_LAST_ERROR'],
                'http' => $GLOBALS['NV_LAST_HTTP'],
                'response' => substr($GLOBALS['NV_LAST_RAW'] ?? '', 0, 500),
            ]);
            exit;
        }
        $titles = extractTitles($raw, 5);

        if (!is_array($titles) || count($titles) === 0) {
            $retryPrompt = <<<PROMPT
You are a world-class headline writer. Generate 5 blog post titles for the content below.
Rules:
- Short: 4 to 7 words maximum
- Punchy, bold, and memorable
- No clickbait, no questions, no "How to"
- Think NYT / The Atlantic style headlines
- Return ONLY a valid JSON array of 5 strings, nothing else

Example: ["The Quiet Power of Rest", "Sleep Is Your Superpower", "Why the Brain Craves Darkness", "The Science of Deep Sleep", "Rest More, Achieve More"]

Content:
PROMPT . substr(strip_tags($content), 0, 800);

            $raw2 = nvChat($retryPrompt, $NVIDIA_KEY, $TEXT_URL, $TEXT_MODEL, 200);
            if (!$raw2 && $GLOBALS['NV_LAST_ERROR']) {
                echo json_encode([
                    'error' => 'AI request failed',
                    'detail' => $GLOBALS['NV_LAST_ERROR'],
                    'http' => $GLOBALS['NV_LAST_HTTP'],
                    'response' => substr($GLOBALS['NV_LAST_RAW'] ?? '', 0, 500),
                ]);
                exit;
            }
            $titles = extractTitles($raw2, 5);

            if (!is_array($titles) || count($titles) === 0) {
                echo json_encode([
                    'error' => 'Could not parse titles',
                    'raw'   => $raw,
                    'raw2'  => $raw2,
                ]);
                exit;
            }
        }
        echo json_encode($titles);
        break;

    // ── 2. Excerpt / Summary ────────────────────
    case 'summary':
        if (!$content) { echo json_encode(['error' => 'No content provided']); exit; }

        $prompt = <<<PROMPT
You are a sharp editorial writer. Write a 1-sentence blog excerpt for this article.
Rules:
- Maximum 20 words
- Intriguing, bold, leaves the reader wanting more
- No fluff, no "In this article", no "This post"
- Return ONLY the sentence, nothing else

Article:
PROMPT . substr(strip_tags($content), 0, 1500);

        $summary = nvChat($prompt, $NVIDIA_KEY, $TEXT_URL, $TEXT_MODEL, 150);

        if (!$summary) {
            echo json_encode(['error' => 'Failed to generate summary']); exit;
        }
        echo json_encode(['summary' => trim($summary)]);
        break;

    // ── 3. Grammar correction ───────────────────
    case 'grammar':
        if (!$content) { echo json_encode(['error' => 'No text provided']); exit; }

        $prompt = <<<PROMPT
You are a professional editor. Fix grammar, spelling, punctuation, and awkward phrasing.
Rules:
- Keep the author's voice and tone intact
- Make sentences sharper and more direct where possible
- Remove filler words and redundancy
- Return ONLY the corrected text, nothing else

Text:
PROMPT . substr($content, 0, 1000);

        $fixed = nvChat($prompt, $NVIDIA_KEY, $TEXT_URL, $TEXT_MODEL, 500);

        if (!$fixed) {
            echo json_encode(['error' => 'Failed to fix grammar']); exit;
        }
        echo json_encode(['corrected' => trim($fixed)]);
        break;

    // ── 4. Cover image generation ───────────────
    case 'image':
        if (!$title) { echo json_encode(['error' => 'No title provided']); exit; }

        // Ask the text AI to write a visual scene description first
        $scenePrompt = "You are a creative director. Based on this blog post title and category, "
                     . "write a vivid, specific photography scene description for a cover image. "
                     . "Describe ONLY the visual scene (lighting, subject, mood, setting). "
                     . "No text, no logos, no titles in the image. Max 2 sentences.\n\n"
                     . "Title: {$title}\n"
                     . "Category: " . ($category ?: 'General') . "\n\n"
                     . "Scene description:";

        $imgPrompt = nvChat($scenePrompt, $NVIDIA_KEY, $TEXT_URL, $TEXT_MODEL, 120);
        if (!$imgPrompt) {
            $imgPrompt = "Cinematic editorial photograph, dramatic lighting, "
                       . "visually striking composition, photorealistic, 4K quality, "
                       . "no text, no watermarks.";
        }
        $imgPrompt .= " Photorealistic, high quality, dramatic lighting, no text, no watermarks, no titles.";

        $payload = [
            'prompt' => $imgPrompt,
        ];

        $ch = curl_init($IMG_URL);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $NVIDIA_KEY,
                'Content-Type: application/json',
            ],
            CURLOPT_POSTFIELDS     => json_encode($payload),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 60,
        ]);
        $res  = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        if (curl_errno($ch)) {
            $err = 'cURL: ' . curl_error($ch);
            curl_close($ch);
            echo json_encode(['error' => 'Image request failed', 'detail' => $err]);
            exit;
        }
        curl_close($ch);
        if ($http >= 400) {
            echo json_encode([
                'error' => 'Image request failed',
                'detail' => 'HTTP ' . $http,
                'http' => $http,
                'response' => substr((string)$res, 0, 500),
            ]);
            exit;
        }
        $data = json_decode($res, true);

        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        $name = 'ai_' . bin2hex(random_bytes(12)) . '.png';

        // NVIDIA genai endpoint returns artifacts[0].base64
        if (!empty($data['artifacts'][0]['base64'])) {
            file_put_contents($uploadDir . $name, base64_decode($data['artifacts'][0]['base64']));
            echo json_encode(['url' => imageUrl('uploads/' . $name)]);

        } else {
            echo json_encode([
                'error' => 'Image generation failed',
                'detail' => $data,
                'raw' => substr((string)$res, 0, 500),
            ]);
        }
        break;

    default:
        echo json_encode(['error' => 'Unknown action: ' . htmlspecialchars($action)]);
}