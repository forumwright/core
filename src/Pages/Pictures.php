<?php

namespace Forumwright\Pages;

use Forumwright\Groups\PostImages;
use Forumwright\Members\Pictures as Uploads;
use Forumwright\Models\Page;
use Forumwright\Models\PagePicture;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pictures on built pages: uploads, re-encoded in up to three widths, and the drawings every site comes with. A stored
 * picture is {pic: 12} or {art: "dawn"}, its words for screen readers, and which part must stay in view. It may bring
 * other versions of itself: {pic: 12, dark: {pic: 13}, phone: {pic: 14, x: 50, y: 0}, phone_dark: {pic: 15}}. The one for
 * phones has its own shape, so it may have its own part that stays in view; the dark ones share it with theirs.
 */
final class Pictures
{
    public const ART = [
        'dawn' => [1800, 1012], 'lake' => [1200, 900], 'alpine' => [1200, 900], 'camp' => [1200, 900], 'forest' => [1200, 900], 'galaxy' => [1800, 1125], 'cluster' => [700, 700], 'whirl' => [700, 700], 'mosaic' => [1920, 960],
        'synth' => [1200, 960], 'garden' => [1360, 1000], 'nightmap' => [1400, 880], 'tile-rows' => [640, 320], 'tile-beet' => [640, 320], 'tile-tulip' => [640, 320], 'tile-leaf' => [640, 320],
        'face-1' => [480, 480], 'face-2' => [480, 480], 'face-3' => [480, 480], 'face-4' => [480, 480],
    ];

    /** The ones the editor offers; the others come with the finished pages. */
    public const OFFERED = ['dawn', 'lake', 'alpine', 'camp', 'forest', 'galaxy', 'cluster', 'whirl', 'mosaic'];

    private const WIDTHS = [2000, 1280, 640];

    /** Other versions of a picture, and where they're shown: the first that fits. */
    private const VERSIONS = ['phone_dark' => self::PHONE.' and '.self::DARK, 'phone' => self::PHONE, 'dark' => self::DARK];

    private const PHONE = '(max-width: 640px)';

    private const DARK = '(prefers-color-scheme: dark)';

    /** Unused uploads stay this long: someone may be undoing. */
    private const KEEP_DAYS = 14;

    /** @var array<int, PagePicture|null> */
    private array $known = [];

    /** @return array<string, mixed>|null */
    public static function clean(mixed $v): ?array
    {
        if (! is_array($v) || ($which = self::which($v)) === null) {
            return null;
        }
        $at = fn (array $of, string $k): int => is_numeric($of[$k] ?? null) ? max(0, min(100, (int) $of[$k])) : 50;
        $versions = array_filter(array_map(fn (string $k): ?array => self::which($v[$k] ?? null), array_combine(array_keys(self::VERSIONS), array_keys(self::VERSIONS))));
        if (isset($versions['phone']) && isset($v['phone']['x'], $v['phone']['y'])) {
            $versions['phone'] += ['x' => $at($v['phone'], 'x'), 'y' => $at($v['phone'], 'y')];
        }

        return $which + ['alt' => is_string($v['alt'] ?? null) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v['alt'])), 0, 200) : '', 'x' => $at($v, 'x'), 'y' => $at($v, 'y')] + $versions;
    }

    /** @return array{art: string}|array{pic: int}|null */
    private static function which(mixed $v): ?array
    {
        return match (true) {
            ! is_array($v) => null,
            is_string($v['art'] ?? null) && isset(self::ART[$v['art']]) => ['art' => $v['art']],
            is_numeric($v['pic'] ?? null) && (int) $v['pic'] > 0 => ['pic' => (int) $v['pic']],
            default => null,
        };
    }

    /**
     * Every uploaded picture somewhere in these values.
     *
     * @return list<int>
     */
    public static function idsIn(mixed $values): array
    {
        $ids = [];
        if (is_array($values)) {
            array_walk_recursive($values, function (mixed $v, int|string $k) use (&$ids): void {
                if ($k === 'pic' && is_int($v)) {
                    $ids[$v] = $v;
                }
            });
        }

        return array_values($ids);
    }

    /** Reads them all at once, so a page with twenty pictures asks as often as a page with one. */
    public function prime(mixed $values): void
    {
        $missing = array_values(array_diff(self::idsIn($values), array_keys($this->known)));
        if ($missing !== []) {
            $this->known += PagePicture::query()->whereIn('id', $missing)->get()->keyBy('id')->all() + array_fill_keys($missing, null);
        }
    }

    /**
     * @param  array<string, mixed>|null  $v
     * @return array{urls: array<int, string>, avif?: array<int, string>, width: int, height: int}|null its addresses by width, smallest first
     */
    public function find(?array $v): ?array
    {
        if (isset($v['art'], self::ART[$v['art']])) {
            [$w, $h] = self::ART[$v['art']];

            return ['urls' => array_map(fn (int $side): string => self::local(asset('brand/art/'.$v['art'].'-'.$side.'.webp')), $w > 640 ? [640 => 640, $w => $w] : [$w => $w]), 'width' => $w, 'height' => $h];
        }
        if (! isset($v['pic'])) {
            return null;
        }
        $this->prime($v);
        $p = $this->known[(int) $v['pic']] ?? null;

        return $p === null ? null : ['urls' => array_map(self::local(...), $p->urls()), 'width' => $p->width, 'height' => $p->height] + ($p->avif ? ['avif' => array_map(self::local(...), $p->urls('avif'))] : []);
    }

    /** An address on this site without its host, so a drawing holds wherever the site is reached. */
    public static function local(string $url): string
    {
        foreach ([rtrim((string) config('app.url'), '/'), rtrim(url('/'), '/')] as $root) {
            if ($root !== '' && str_starts_with($url, $root.'/')) {
                return (string) parse_url($root, PHP_URL_PATH).substr($url, strlen($root));
            }
        }

        return $url;
    }

    /**
     * The <img>, or nothing when there's no picture.
     *
     * @param  array<string, mixed>|null  $v
     * @param  string  $sizes  how wide it's shown, for the browser to pick a file
     * @param  bool  $first  it's at the top of the page: load it at once
     */
    public function img(?array $v, string $sizes = '100vw', bool $first = false): HtmlString
    {
        $p = $this->find($v);
        if ($p === null) {
            return new HtmlString('');
        }
        $set = fn (array $urls): string => e(implode(', ', array_map(fn (int $w, string $u): string => $u.' '.$w.'w', array_keys($urls), $urls)));
        $src = $p['urls'][1280] ?? end($p['urls']);

        $img = '<img src="'.e($src).'" srcset="'.$set($p['urls']).'" sizes="'.e($sizes).'" width="'.$p['width'].'" height="'.$p['height'].'" alt="'.e((string) ($v['alt'] ?? '')).'"'
            .' style="object-position:'.(int) ($v['x'] ?? 50).'% '.(int) ($v['y'] ?? 50).'%'.(isset($v['phone']['x'], $v['phone']['y']) ? ';--phone:'.(int) $v['phone']['x'].'% '.(int) $v['phone']['y'].'%' : '').'"'.($first ? ' fetchpriority="high"' : ' loading="lazy"').' decoding="async">';

        // The versions first, each with its own shape, and in front of each the smaller kind for browsers that know it. The box
        // around them doesn't count in the layout (pages.css).
        $sources = '';
        $source = fn (array $urls, string $more): string => '<source'.$more.' srcset="'.$set($urls).'" sizes="'.e($sizes).'">';
        foreach (self::VERSIONS as $k => $media) {
            if (($other = $this->find($v[$k] ?? null)) !== null) {
                $more = (str_contains($k, 'dark') ? ' data-dark="'.($k === 'dark' ? '' : self::PHONE).'"' : '').' media="'.$media.'" width="'.$other['width'].'" height="'.$other['height'].'"';
                $sources .= (isset($other['avif']) ? $source($other['avif'], $more.' type="image/avif"') : '').$source($other['urls'], $more);
            }
        }
        $sources .= isset($p['avif']) ? $source($p['avif'], ' type="image/avif"') : '';

        return new HtmlString($sources === '' ? $img : '<picture>'.$sources.$img.'</picture>');
    }

    /** On a page that is always light or always dark, whatever the device says, the pictures go along. */
    public static function always(string $html, ?string $scheme): string
    {
        return $scheme === null || ! str_contains($html, '<source data-dark=') ? $html : (string) preg_replace_callback('~<source data-dark="([^"]*)" media="[^"]*"([^>]*)>~',
            fn (array $m): string => $scheme !== 'dark' ? '' : '<source'.($m[1] === '' ? '' : ' media="'.$m[1].'"').$m[2].'>', $html);
    }

    /**
     * The first picture everyone sees on a page: what a shared link shows when nothing was picked.
     *
     * @param  list<array<string, mixed>>  $blocks
     * @return array<string, mixed>|null
     */
    public static function firstIn(array $blocks): ?array
    {
        foreach ($blocks as $b) {
            $found = null;
            if (empty($b['hidden']) && empty($b['who'])) {
                $found = self::firstOf([$b['design'] ?? [], $b['c'] ?? []]);
            }
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * @param  array<int|string, mixed>  $in
     * @return array<string, mixed>|null
     */
    private static function firstOf(array $in): ?array
    {
        foreach (['art' => is_string(...), 'pic' => is_int(...)] as $k => $right) {
            if (isset($in[$k]) && $right($in[$k])) {
                return [$k => $in[$k]] + (is_string($in['alt'] ?? null) && $in['alt'] !== '' ? ['alt' => $in['alt']] : []);
            }
        }
        foreach ($in as $v) {
            if (is_array($v) && ($found = self::firstOf($v)) !== null) {
                return $found;
            }
        }

        return null;
    }

    public function upload(Page $page, UploadedFile $file): PagePicture
    {
        $path = 'pages/'.Str::lower(Str::random(32));
        $disk = Storage::disk('public');
        $sizes = [];
        $avif = [];
        foreach (self::WIDTHS as $side) {
            $img = PostImages::encode($file, 'picture', $side, count($avif) === count($sizes)); // all of its sizes, or none
            $first ??= $img;
            if (! isset($sizes[$img['width']])) { // a small picture has only its own size
                try {
                    Uploads::keep('public', $path.'-'.$img['width'].'.'.$img['ext'], $img['bytes'], 'picture');
                } catch (ValidationException $e) {
                    $disk->delete(array_map(fn (int $w): string => $path.'-'.$w.'.'.$first['ext'], $sizes));
                    throw $e;
                }
                $sizes[$img['width']] = $img['width'];
                $avif += isset($img['avif']) ? [$path.'-'.$img['width'].'.avif' => $img['avif']] : [];
            }
        }
        ksort($sizes);
        $avif = count($avif) === count($sizes) ? $avif : [];
        foreach ($avif as $name => $bytes) {
            if (! $disk->put($name, $bytes)) { // a full disk: the page has its WebP
                $disk->delete(array_keys($avif));
                $avif = [];
                break;
            }
        }

        return PagePicture::query()->create(['page_id' => $page->id, 'path' => $path, 'ext' => $first['ext'], 'widths' => implode(',', $sizes), 'width' => $first['width'], 'height' => $first['height'], 'avif' => $avif !== []]);
    }

    /** Uploads no draft, live page or kept version uses any more go after two weeks: a hundred looked at a day. */
    public function sweep(int $limit = 100): int
    {
        $old = PagePicture::query()->where('created_at', '<', now()->subDays(self::KEEP_DAYS));
        if (! (clone $old)->exists()) {
            return 0;
        }
        $used = [];
        foreach (['pages', 'page_versions'] as $table) {
            foreach (DB::table($table)->whereNotNull('pictures')->pluck('pictures') as $json) {
                $used += array_fill_keys(array_filter((array) json_decode((string) $json, true), 'is_int'), true);
            }
        }
        $used += array_fill_keys(DB::table('pages')->whereNotNull('share_picture')->pluck('share_picture')->map(fn ($id): int => (int) $id)->all(), true); // it isn't in any block
        foreach (Page::query()->whereNotNull('waiting')->get(['id', 'waiting']) as $page) {
            $used[(int) ($page->waiting['share_picture'] ?? 0)] = true; // chosen for a version that's set for later
        }
        $gone = 0;
        foreach ($old->orderBy('id')->lazyById(200) as $p) {
            if (isset($used[$p->id])) {
                continue;
            }
            Storage::disk('public')->delete($p->allFiles());
            $p->delete();
            if (++$gone >= $limit) {
                break;
            }
        }

        return $gone;
    }
}
