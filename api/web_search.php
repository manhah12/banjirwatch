<?php
/**
 * BanjirWatch Live Web Search API — Gemini Google Search Grounding Primary + Live Multi-Source Fallback
 * - Primary: Gemini REST API (`gemini-2.5-flash` with `tools: [{ google_search: {} }]`)
 * - Automatic keyless fallback (DuckDuckGo HTML + Google News RSS + Wikipedia) when `gemini_api_key` is unset
 */

require_once __DIR__ . '/../config.php';

if (!function_exists('bw_search_web')) {
    function bw_http_get(string $url, int $timeout = 8): ?string
    {
        if (!function_exists('curl_init')) {
            $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'BanjirWatchMY/1.0']]);
            $raw = @file_get_contents($url, false, $ctx);
            return is_string($raw) ? $raw : null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => [
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $code < 200 || $code >= 400) {
            return null;
        }
        return $raw;
    }

    function bw_gemini_google_search(string $query, string $apiKey, string $model = 'gemini-2.5-flash'): array
    {
        if (!function_exists('curl_init')) {
            return ['ok' => false, 'error' => 'Server cURL extension unavailable'];
        }
        $endpoint = 'https://generativelanguage.googleapis.com/v1beta/models/'
            . rawurlencode($model) . ':generateContent?key=' . rawurlencode($apiKey);

        $body = [
            'contents' => [
                [
                    'parts' => [
                        [
                            'text' => "Search Google for up-to-date information on: {$query}\nProvide a concise, factual 3-5 sentence summary with exact dates, numbers, and key facts.",
                        ],
                    ],
                ],
            ],
            'tools' => [
                ['google_search' => new stdClass()],
            ],
        ];

        $ch = curl_init($endpoint);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 18,
            CURLOPT_CONNECTTIMEOUT => 6,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $code < 200 || $code >= 300) {
            $decodedErr = is_string($raw) ? json_decode($raw, true) : null;
            return [
                'ok'    => false,
                'error' => $decodedErr['error']['message'] ?? ($err !== '' ? $err : "Gemini Search HTTP {$code}"),
            ];
        }

        $data = json_decode($raw, true);
        $cand = $data['candidates'][0] ?? null;
        if (!is_array($cand)) {
            return ['ok' => false, 'error' => 'Gemini returned no candidate'];
        }

        $parts = $cand['content']['parts'] ?? [];
        $answer = '';
        foreach ($parts as $p) {
            if (isset($p['text'])) {
                $answer .= (string)$p['text'];
            }
        }
        $answer = trim($answer);

        $meta = $cand['groundingMetadata'] ?? [];
        $sources = [];
        $seen = [];
        foreach ($meta['groundingChunks'] ?? [] as $chunk) {
            $web = $chunk['web'] ?? null;
            if (!is_array($web) || empty($web['uri'])) continue;
            $u = (string)$web['uri'];
            if (isset($seen[$u])) continue;
            $seen[$u] = true;
            $sources[] = [
                'title'   => trim((string)($web['title'] ?? 'Web Source')),
                'url'     => $u,
                'snippet' => '',
                'kind'    => 'google',
            ];
            if (count($sources) >= 6) break;
        }

        return [
            'ok'                => true,
            'engine'            => 'gemini_google_search',
            'gemini_configured' => true,
            'query'             => $query,
            'search_queries'    => $meta['webSearchQueries'] ?? [$query],
            'answer'            => $answer,
            'sources'           => $sources,
        ];
    }

    function bw_ddg_url_decode(string $href): string
    {
        $href = html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        if (str_starts_with($href, '//')) {
            $href = 'https:' . $href;
        }
        $qs = parse_url($href, PHP_URL_QUERY);
        if (is_string($qs)) {
            parse_str($qs, $params);
            if (!empty($params['uddg'])) {
                return (string)$params['uddg'];
            }
        }
        return $href;
    }

    function bw_search_web(string $query, int $limit = 6): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['ok' => false, 'error' => 'Empty web search query', 'sources' => []];
        }

        // 1. Primary: Gemini Google Search Grounding API (whenever GEMINI_API_KEY is configured!)
        $geminiKey = app_config('gemini_api_key', '');
        $geminiModel = app_config('gemini_model', 'gemini-2.5-flash');
        $geminiError = '';
        if ($geminiKey !== '' && $geminiKey !== 'YOUR_GEMINI_API_KEY_HERE') {
            $gem = bw_gemini_google_search($q, $geminiKey, $geminiModel);
            if (!empty($gem['ok'])) {
                return $gem;
            }
            $geminiError = (string)($gem['error'] ?? 'Gemini Search unavailable');
        }

        // 2. Keyless Multi-Source Live Web Search (DuckDuckGo HTML + Google News RSS + Wikipedia)
        $sources = [];
        $seenUrls = [];
        $summaryParts = [];

        // 2a. DuckDuckGo HTML organic web results
        $ddgHtml = bw_http_get('https://html.duckduckgo.com/html/?q=' . rawurlencode($q), 8);
        if (is_string($ddgHtml) && $ddgHtml !== '') {
            if (preg_match_all('/<a[^>]+class="[^"]*result__a[^"]*"[^>]+href="([^"]+)"[^>]*>(.*?)<\/a>/is', $ddgHtml, $links, PREG_SET_ORDER)) {
                preg_match_all('/<a[^>]+class="[^"]*result__snippet[^"]*"[^>]*>(.*?)<\/a>|<div[^>]+class="[^"]*result__snippet[^"]*"[^>]*>(.*?)<\/div>/is', $ddgHtml, $snips);
                foreach (array_slice($links, 0, $limit) as $idx => $m) {
                    $url = bw_ddg_url_decode($m[1]);
                    if (!preg_match('/^https?:\/\//i', $url) || isset($seenUrls[$url])) continue;
                    $seenUrls[$url] = true;
                    $title = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    $rawSnip = ($snips[1][$idx] ?? '') !== '' ? $snips[1][$idx] : ($snips[2][$idx] ?? '');
                    $snippet = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($rawSnip), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                    if ($title === '') continue;
                    $sources[] = [
                        'title'   => mb_substr($title, 0, 140),
                        'url'     => $url,
                        'snippet' => mb_substr($snippet, 0, 240),
                        'kind'    => 'web',
                    ];
                    if ($snippet !== '' && count($summaryParts) < 3) {
                        $summaryParts[] = "{$title}: {$snippet}";
                    }
                }
            }
        }

        // 2b. Google News RSS for fresh real-time news & Malaysian headlines
        if (count($sources) < $limit && function_exists('simplexml_load_string')) {
            $rssXml = bw_http_get('https://news.google.com/rss/search?q=' . rawurlencode($q) . '&hl=en-MY&gl=MY&ceid=MY:en', 6);
            if (is_string($rssXml) && $rssXml !== '') {
                libxml_use_internal_errors(true);
                $xml = @simplexml_load_string($rssXml);
                libxml_clear_errors();
                if ($xml && isset($xml->channel->item)) {
                    $addedNews = 0;
                    foreach ($xml->channel->item as $item) {
                        $u = trim((string)$item->link);
                        $t = trim((string)$item->title);
                        if ($u === '' || $t === '' || isset($seenUrls[$u])) continue;
                        $seenUrls[$u] = true;
                        $pub = trim((string)$item->pubDate);
                        $sources[] = [
                            'title'   => mb_substr($t, 0, 140),
                            'url'     => $u,
                            'snippet' => $pub !== '' ? "Published: {$pub}" : 'Google News',
                            'kind'    => 'news',
                        ];
                        if (count($summaryParts) < 4) {
                            $summaryParts[] = "News: {$t}" . ($pub !== '' ? " ({$pub})" : '');
                        }
                        $addedNews++;
                        if ($addedNews >= 3 || count($sources) >= $limit) break;
                    }
                }
            }
        }

        // 2c. Wikipedia quick factual lookup (great for general knowledge, places, concepts)
        if (count($sources) < $limit) {
            $wikiRaw = bw_http_get('https://en.wikipedia.org/w/api.php?action=opensearch&search=' . rawurlencode($q) . '&limit=2&namespace=0&format=json', 5);
            $wiki = is_string($wikiRaw) ? json_decode($wikiRaw, true) : null;
            if (is_array($wiki) && !empty($wiki[1][0]) && !empty($wiki[3][0])) {
                $wTitle = (string)$wiki[1][0];
                $wUrl   = (string)$wiki[3][0];
                $wDesc  = (string)($wiki[2][0] ?? '');
                if (!isset($seenUrls[$wUrl])) {
                    $seenUrls[$wUrl] = true;
                    // Grab crisp 2-sentence extract
                    $extRaw = bw_http_get('https://en.wikipedia.org/api/rest_v1/page/summary/' . rawurlencode(str_replace(' ', '_', $wTitle)), 5);
                    $extJson = is_string($extRaw) ? json_decode($extRaw, true) : null;
                    $extract = is_array($extJson) && !empty($extJson['extract']) ? mb_substr((string)$extJson['extract'], 0, 280) : $wDesc;
                    $sources[] = [
                        'title'   => $wTitle . ' — Wikipedia',
                        'url'     => $wUrl,
                        'snippet' => $extract,
                        'kind'    => 'wiki',
                    ];
                    if ($extract !== '') {
                        $summaryParts[] = "{$wTitle}: {$extract}";
                    }
                }
            }
        }

        if (empty($sources)) {
            return [
                'ok'                => false,
                'engine'            => 'live_web_fallback',
                'gemini_configured' => $geminiKey !== '' && $geminiKey !== 'YOUR_GEMINI_API_KEY_HERE',
                'gemini_error'      => $geminiError,
                'query'             => $q,
                'error'             => 'Could not retrieve live web results right now.',
                'sources'           => [],
            ];
        }

        return [
            'ok'                => true,
            'engine'            => 'live_web_fallback',
            'gemini_configured' => $geminiKey !== '' && $geminiKey !== 'YOUR_GEMINI_API_KEY_HERE',
            'gemini_note'       => $geminiError !== '' ? $geminiError : 'Ready for Gemini Search API once gemini_api_key is added in config.local.php',
            'query'             => $q,
            'answer'            => implode("\n", $summaryParts),
            'sources'           => array_slice($sources, 0, $limit),
        ];
    }
}

if (basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'web_search.php') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim((string)($_GET['q'] ?? ''));
    echo json_encode(bw_search_web($q, 6), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
