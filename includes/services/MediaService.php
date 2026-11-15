<?php
/**
 * MediaService: Link/hashtag/mention formatting, URL extraction,
 * OpenGraph parsing, and SSRF-safe fetchLinkMeta() helper.
 */

function hashtagify(string $text, string $root_path = ''): string {
    $safe = htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
    // Convert #hashtag to links
    $safe = preg_replace_callback('/#(\w+)/u', function($m) use ($root_path) {
        $tag = htmlspecialchars($m[1]);
        return '<a href="' . $root_path . 'search/?q=%23' . urlencode($m[1]) . '&type=posts" class="hashtag-link">#' . $tag . '</a>';
    }, $safe);
    // Convert @mention to links
    $safe = preg_replace_callback('/@(\w+)/u', function($m) use ($root_path) {
        $u = htmlspecialchars($m[1]);
        return '<a href="' . $root_path . 'profile/' . urlencode($m[1]) . '" class="mention-link">@' . $u . '</a>';
    }, $safe);
    return $safe;
}

function extractFirstUrl(string $text): string {
    if (!preg_match('/https?:\/\/[^\s<>"\']+/i', $text, $m)) return '';
    $url = rtrim($m[0], ".,;:!?)]}>");
    if (!filter_var($url, FILTER_VALIDATE_URL)) return '';
    return $url;
}

function parseOpenGraph(string $html, string $property): string {
    if (!preg_match_all('/<meta\s[^>]*>/is', $html, $tags)) return '';
    foreach ($tags[0] as $tag) {
        if (stripos($tag, $property) === false) continue;
        if (preg_match('/content\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m)) {
            $val = trim(isset($m[2]) ? $m[2] : $m[3]);
            if ($val !== '') return html_entity_decode($val, ENT_QUOTES, 'UTF-8');
        }
    }
    return '';
}

function isPublicIpAddress(string $ip): bool {
    if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
        return false;
    }
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
        // Also reject CGNAT 100.64.0.0/10 and multicast/reserved 224.0.0.0+
        $long = ip2long($ip);
        if ($long === false) {
            return false;
        }
        $u = (int)sprintf('%u', $long);
        if ($u >= 0x64400000 && $u <= 0x647FFFFF) {
            return false;
        }
        if ($u >= 0xE0000000) {
            return false;
        }
    } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return false;
        }
        $hex = bin2hex($packed);
        // Reject IPv4-mapped ::ffff:0:0/96 if the embedded IPv4 is non-public
        if (str_starts_with($hex, '00000000000000000000ffff')) {
            $v4 = @inet_ntop(substr($packed, 12, 4));
            return is_string($v4) && isPublicIpAddress($v4);
        }
        // Reject link-local fe80::/10, ULA fc00::/7, multicast ff00::/8
        $firstWord = hexdec(substr($hex, 0, 4));
        if (($firstWord & 0xFFC0) === 0xFE80 || ($firstWord & 0xFE00) === 0xFC00 || ($firstWord & 0xFF00) === 0xFF00) {
            return false;
        }
    }
    return true;
}

function validatePublicHttpUrl(string $url): ?array {
    $parts = parse_url(trim($url));
    if (!is_array($parts)) {
        return null;
    }
    $scheme = strtolower((string)($parts['scheme'] ?? ''));
    if (!in_array($scheme, ['http', 'https'], true)) {
        return null;
    }
    if (isset($parts['user']) || isset($parts['pass'])) {
        return null;
    }
    $host = trim((string)($parts['host'] ?? ''), "[] \t\r\n");
    if ($host === '') {
        return null;
    }
    $lowerHost = strtolower($host);
    if ($lowerHost === 'localhost' || str_ends_with($lowerHost, '.localhost') || str_ends_with($lowerHost, '.local') || str_ends_with($lowerHost, '.internal')) {
        return null;
    }
    $port = isset($parts['port']) ? (int)$parts['port'] : ($scheme === 'https' ? 443 : 80);
    if ($port <= 0 || $port > 65535) {
        return null;
    }

    $ips = [];
    if (filter_var($host, FILTER_VALIDATE_IP)) {
        if (!isPublicIpAddress($host)) {
            return null;
        }
        $ips[] = $host;
    } else {
        $v4 = @gethostbynamel($host);
        if (is_array($v4)) {
            foreach ($v4 as $ip) {
                $ips[] = $ip;
            }
        }
        if (function_exists('dns_get_record')) {
            $records = @dns_get_record($host, DNS_A | DNS_AAAA);
            if (is_array($records)) {
                foreach ($records as $rec) {
                    if (!empty($rec['ip'])) {
                        $ips[] = $rec['ip'];
                    } elseif (!empty($rec['ipv6'])) {
                        $ips[] = $rec['ipv6'];
                    }
                }
            }
        }
        $ips = array_values(array_unique($ips));
        if (empty($ips)) {
            return null;
        }
        foreach ($ips as $ip) {
            if (!isPublicIpAddress($ip)) {
                return null;
            }
        }
    }

    return [
        'url' => trim($url),
        'scheme' => $scheme,
        'host' => $host,
        'port' => $port,
        'ips' => $ips,
    ];
}

function resolveRedirectTargetUrl(string $currentUrl, string $location): string {
    $location = trim($location);
    if ($location === '') {
        return '';
    }
    if (preg_match('~^https?://~i', $location)) {
        return $location;
    }
    $base = parse_url($currentUrl);
    if (!is_array($base) || empty($base['scheme']) || empty($base['host'])) {
        return '';
    }
    $scheme = $base['scheme'];
    $host = $base['host'];
    $port = isset($base['port']) ? ':' . (int)$base['port'] : '';
    if (str_starts_with($location, '//')) {
        return $scheme . ':' . $location;
    }
    if (str_starts_with($location, '/')) {
        return $scheme . '://' . $host . $port . $location;
    }
    $basePath = (string)($base['path'] ?? '/');
    $dir = preg_replace('~/[^/]*$~', '/', $basePath);
    return $scheme . '://' . $host . $port . $dir . $location;
}

function fetchLinkMeta(string $url): array {
    $meta = ['url' => $url, 'title' => '', 'description' => '', 'image' => ''];
    if (!preg_match('~^https?://~i', $url)) return $meta;

    $html = '';
    $currentUrl = $url;
    $maxHops = 2;

    if (function_exists('curl_init')) {
        for ($hop = 0; $hop <= $maxHops; $hop++) {
            $validated = validatePublicHttpUrl($currentUrl);
            if ($validated === null) {
                return $meta;
            }

            $pinnedIp = null;
            $ipResolve = CURL_IPRESOLVE_WHATEVER;
            foreach ($validated['ips'] as $candidateIp) {
                if (filter_var($candidateIp, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    $pinnedIp = $candidateIp;
                    $ipResolve = CURL_IPRESOLVE_V4;
                    break;
                }
            }
            if ($pinnedIp === null && !empty($validated['ips'])) {
                $pinnedIp = $validated['ips'][0];
                $ipResolve = CURL_IPRESOLVE_V6;
            }

            $ch = curl_init($currentUrl);
            $opts = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_CONNECTTIMEOUT => 3,
                CURLOPT_TIMEOUT        => 6,
                CURLOPT_USERAGENT      => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36',
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
                CURLOPT_HEADER         => true,
            ];
            if ($pinnedIp !== null && !filter_var($validated['host'], FILTER_VALIDATE_IP)) {
                $resolveIp = str_contains($pinnedIp, ':') ? '[' . $pinnedIp . ']' : $pinnedIp;
                $opts[CURLOPT_RESOLVE] = [$validated['host'] . ':' . $validated['port'] . ':' . $resolveIp];
                $opts[CURLOPT_IPRESOLVE] = $ipResolve;
            }
            curl_setopt_array($ch, $opts);
            $raw = curl_exec($ch);
            $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $headerSize = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            curl_close($ch);

            if (!is_string($raw) || $raw === '') {
                break;
            }

            $headerStr = substr($raw, 0, $headerSize);
            $bodyStr = substr($raw, $headerSize);

            if (in_array($httpCode, [301, 302, 303, 307, 308], true)) {
                if ($hop >= $maxHops) {
                    return $meta;
                }
                if (preg_match('/^Location:\s*(.+)$/mi', $headerStr, $locMatch)) {
                    $nextUrl = resolveRedirectTargetUrl($currentUrl, trim($locMatch[1]));
                    if ($nextUrl === '') {
                        return $meta;
                    }
                    $currentUrl = $nextUrl;
                    continue;
                }
                return $meta;
            }

            $html = $bodyStr;
            break;
        }
    } elseif (ini_get('allow_url_fopen')) {
        if (validatePublicHttpUrl($url) === null) {
            return $meta;
        }
        $ctx = stream_context_create(
            ['http' => ['timeout' => 5, 'follow_location' => 0, 'user_agent' => 'Mozilla/5.0 (compatible; PostquilyBot/1.0)', 'header' => "Accept: text/html"]],
            ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]
        );
        $html = (string)@file_get_contents($url, false, $ctx);
    }

    if ($html === '') return $meta;
    $html = substr($html, 0, 300000);

    $meta['title'] = parseOpenGraph($html, 'og:title');
    if ($meta['title'] === '') $meta['title'] = parseOpenGraph($html, 'twitter:title');
    if ($meta['title'] === '' && preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $m)) {
        $meta['title'] = trim(html_entity_decode(strip_tags($m[1]), ENT_QUOTES, 'UTF-8'));
    }

    $meta['description'] = parseOpenGraph($html, 'og:description');
    if ($meta['description'] === '') $meta['description'] = parseOpenGraph($html, 'twitter:description');
    if ($meta['description'] === '' && preg_match('/<meta[^>]+name=["\']description["\'][^>]+content=["\'](.*?)["\']/is', $html, $m)) {
        $meta['description'] = trim(html_entity_decode($m[1], ENT_QUOTES, 'UTF-8'));
    }

    $meta['image'] = parseOpenGraph($html, 'og:image');
    if ($meta['image'] === '') $meta['image'] = parseOpenGraph($html, 'twitter:image');
    if ($meta['image'] !== '') {
        if (preg_match('~^//~', $meta['image'])) {
            $meta['image'] = (parse_url($currentUrl, PHP_URL_SCHEME) ?: 'https') . ':' . $meta['image'];
        } elseif (preg_match('~^/~', $meta['image'])) {
            $host = (parse_url($currentUrl, PHP_URL_SCHEME) ?: 'https') . '://' . (parse_url($currentUrl, PHP_URL_HOST) ?: '');
            $meta['image'] = $host . $meta['image'];
        } elseif (!preg_match('~^https?://~i', $meta['image'])) {
            $meta['image'] = '';
        }
    }

    $meta['title']       = function_exists('mb_substr') ? mb_substr($meta['title'], 0, 200) : substr($meta['title'], 0, 200);
    $meta['description'] = function_exists('mb_substr') ? mb_substr($meta['description'], 0, 300) : substr($meta['description'], 0, 300);

    return $meta;
}

function removeUrlFromText(string $text): string {
    return preg_replace('/\s*https?:\/\/[^\s<>"\']+\s*/i', ' ', $text, 1);
}
