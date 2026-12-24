<?php

namespace Forumwright\Courses;

/**
 * A lesson video's link, made into a safe player address: YouTube (no-cookie), Vimeo, Bunny Stream and Wistia only.
 * Anything else is refused when the lesson is saved, so a page never frames a site we don't know.
 */
final class Video
{
    public static function embed(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || ! preg_match('#^https?://#i', $url)) {
            return null;
        }
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $q);
        $id = '[A-Za-z0-9_-]';

        return match (true) {
            in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true) && isset($q['v']) && preg_match('/^'.$id.'{11}$/', (string) $q['v']) === 1 => 'https://www.youtube-nocookie.com/embed/'.$q['v'],
            in_array($host, ['youtube.com', 'www.youtube.com', 'youtube-nocookie.com', 'www.youtube-nocookie.com'], true) && preg_match('#^/(?:embed|shorts|live)/('.$id.'{11})#', $path, $m) === 1 => 'https://www.youtube-nocookie.com/embed/'.$m[1],
            $host === 'youtu.be' && preg_match('#^/('.$id.'{11})#', $path, $m) === 1 => 'https://www.youtube-nocookie.com/embed/'.$m[1],
            in_array($host, ['vimeo.com', 'www.vimeo.com', 'player.vimeo.com'], true) && preg_match('#/(\d{5,12})(?:/([0-9a-f]{6,20}))?#', $path, $m) === 1 => 'https://player.vimeo.com/video/'.$m[1].(isset($m[2]) ? '?h='.$m[2] : ''),
            in_array($host, ['iframe.mediadelivery.net', 'video.bunnycdn.com'], true) && preg_match('#/(?:embed|play)/(\d{1,10})/([0-9a-f-]{36})#', $path, $m) === 1 => 'https://iframe.mediadelivery.net/embed/'.$m[1].'/'.$m[2],
            (str_ends_with($host, '.wistia.com') || $host === 'fast.wistia.net') && preg_match('#/(?:medias|embed/iframe)/([a-z0-9]{10})#', $path, $m) === 1 => 'https://fast.wistia.net/embed/iframe/'.$m[1],
            default => null,
        };
    }
}
