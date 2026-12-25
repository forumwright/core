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
 * picture is {pic: 12} or {art: "dawn"}, its words for screen readers, and which part must stay in view.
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

    /** Unused uploads stay this long: someone may be undoing. */
    private const KEEP_DAYS = 14;

    /** @var array<int, PagePicture|null> */
    private array $known = [];

    /** @return array<string, mixed>|null */
    public static function clean(mixed $v): ?array
    {
        if (! is_array($v)) {
            return null;
        }
        $which = match (true) {
            is_string($v['art'] ?? null) && isset(self::ART[$v['art']]) => ['art' => $v['art']],
            is_numeric($v['pic'] ?? null) && (int) $v['pic'] > 0 => ['pic' => (int) $v['pic']],
            default => null,
        };
        $at = fn (string $k): int => is_numeric($v[$k] ?? null) ? max(0, min(100, (int) $v[$k])) : 50;

        return $which === null ? null : $which + ['alt' => is_string($v['alt'] ?? null) ? mb_substr(trim((string) preg_replace('/\s+/u', ' ', $v['alt'])), 0, 200) : '', 'x' => $at('x'), 'y' => $at('y')];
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
     * @return array{urls: array<int, string>, width: int, height: int}|null its addresses by width, smallest first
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

        return $p === null ? null : ['urls' => array_map(self::local(...), $p->urls()), 'width' => $p->width, 'height' => $p->height];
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
        $set = implode(', ', array_map(fn (int $w, string $u): string => $u.' '.$w.'w', array_keys($p['urls']), $p['urls']));
        $src = $p['urls'][1280] ?? end($p['urls']);

        return new HtmlString('<img src="'.e($src).'" srcset="'.e($set).'" sizes="'.e($sizes).'" width="'.$p['width'].'" height="'.$p['height'].'" alt="'.e((string) ($v['alt'] ?? '')).'"'
            .' style="object-position:'.(int) ($v['x'] ?? 50).'% '.(int) ($v['y'] ?? 50).'%"'.($first ? ' fetchpriority="high"' : ' loading="lazy"').' decoding="async">');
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
                $in = [$b['design'] ?? [], $b['c'] ?? []];
                array_walk_recursive($in, function (mixed $v, int|string $k) use (&$found): void {
                    $found ??= ($k === 'art' && is_string($v)) || ($k === 'pic' && is_int($v)) ? [$k => $v] : null;
                });
            }
            if ($found !== null) {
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
        foreach (self::WIDTHS as $side) {
            $img = PostImages::encode($file, 'picture', $side);
            $first ??= $img;
            if (! isset($sizes[$img['width']])) { // a small picture has only its own size
                try {
                    Uploads::keep('public', $path.'-'.$img['width'].'.'.$img['ext'], $img['bytes'], 'picture');
                } catch (ValidationException $e) {
                    $disk->delete(array_map(fn (int $w): string => $path.'-'.$w.'.'.$first['ext'], $sizes));
                    throw $e;
                }
                $sizes[$img['width']] = $img['width'];
            }
        }
        ksort($sizes);

        return PagePicture::query()->create(['page_id' => $page->id, 'path' => $path, 'ext' => $first['ext'], 'widths' => implode(',', $sizes), 'width' => $first['width'], 'height' => $first['height']]);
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
            Storage::disk('public')->delete(array_values($p->files()));
            $p->delete();
            if (++$gone >= $limit) {
                break;
            }
        }

        return $gone;
    }
}
