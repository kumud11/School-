<?php
/**
 * Shared Ollama configuration & client helpers.
 *
 * Ollama is a fully local LLM runtime (no API keys, no data leaving the school
 * network). This file centralises:
 *   - the server endpoint
 *   - preferred model selection (with auto-detection of installed models)
 *   - robust JSON-mode generation (handles both /api/chat and /api/generate)
 *
 * Used by ai/generate_ollama.py (via config passed from api/v1/ai.php) and by
 * whiteboard/ollama_status.php.
 */

if (!defined('OLLAMA_HOST')) {
    // Allow override through an environment variable for non-default installs.
    define('OLLAMA_HOST', rtrim(getenv('OLLAMA_HOST') ?: 'http://localhost:11434', '/'));
}

/**
 * Models we prefer for lesson-plan / research reasoning, best first.
 * qwen3 and llama3.1 are the strongest generally-available small models.
 */
function ollamaPreferredModels() {
    return [
        'qwen3:8b',
        'qwen3:latest',
        'llama3.1:latest',
        'llama3.1:8b',
        'gemma4:latest',
        'gemma3:latest',
        'llama3:latest',
        'mistral:latest',
        'phi3:latest',
        'gemma2:latest',
        'codellama:7b',
    ];
}

/**
 * Low-level HTTP helper for the Ollama REST API.
 *
 * @return array{ok:bool, code:int, body:mixed, raw:string, error:string}
 */
function ollamaRequest($path, $payload = null, $timeout = 20) {
    $url = OLLAMA_HOST . $path;
    $ch = curl_init($url);
    $opts = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_TIMEOUT        => $timeout,
    ];
    if ($payload !== null) {
        $opts[CURLOPT_POST] = true;
        $opts[CURLOPT_POSTFIELDS] = json_encode($payload);
        $opts[CURLOPT_HTTPHEADER] = ['Content-Type: application/json'];
    }
    curl_setopt_array($ch, $opts);

    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    return [
        'ok'    => ($code >= 200 && $code < 300 && $raw !== false),
        'code'  => $code,
        'raw'   => (string)$raw,
        'body'  => json_decode((string)$raw, true),
        'error' => $err,
    ];
}

/**
 * List locally installed Ollama models (names only, embeddings excluded).
 */
function ollamaInstalledModels($timeout = 6) {
    $res = ollamaRequest('/api/tags', null, $timeout);
    if (!$res['ok'] || !is_array($res['body']) || empty($res['body']['models'])) {
        return [];
    }
    $names = [];
    foreach ($res['body']['models'] as $model) {
        $name = $model['name'] ?? ($model['model'] ?? '');
        if ($name === '') {
            continue;
        }
        // Skip pure embedding models – they cannot generate text.
        if (stripos($name, 'embed') !== false) {
            continue;
        }
        $names[] = $name;
    }
    return $names;
}

/**
 * Pick the best available generation model for lesson planning.
 * Falls back to the first installed model when none of the preferred ones
 * are present.
 */
function ollamaSelectModel($timeout = 6) {
    $installed = ollamaInstalledModels($timeout);
    if (!$installed) {
        return '';
    }

    // Exact match against the preference list.
    foreach (ollamaPreferredModels() as $preferred) {
        if (in_array($preferred, $installed, true)) {
            return $preferred;
        }
    }

    // Nearest match by family prefix (e.g. "qwen3:14b" matches "qwen3").
    foreach (ollamaPreferredModels() as $preferred) {
        $family = explode(':', $preferred)[0];
        foreach ($installed as $name) {
            if (stripos($name, $family) === 0) {
                return $name;
            }
        }
    }

    return $installed[0];
}

/**
 * Is the Ollama server reachable?
 */
function ollamaIsAvailable() {
    $res = ollamaRequest('/api/tags', null, 4);
    return $res['ok'];
}
