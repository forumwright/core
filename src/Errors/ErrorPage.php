<?php

namespace Forumwright\Errors;

use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Extensions\Extension;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Job;
use Forumwright\Forumwright;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\Support\HeaderNav;
use Forumwright\View\House;
use Forumwright\View\Icons;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * The page people get when something's wrong. Plain PHP with its own style inside, no Blade: it has to come when views can't be
 * compiled, styles are missing or the database is gone. The pages for 400 to 499 use the settings, which every request has read
 * by then, and ask the database nothing. From 500 on, only Face is read, and the language file.
 *
 * A site's own resources/views/errors/404.blade.php still wins. JSON gets Laravel's answers, as before.
 */
final class ErrorPage
{
    /** A part of an address that's a code, not words: 20 or more letters and digits in one, with a digit or a capital in it. */
    public const CODE = '~(?<=^|/)(?=[^/]*[0-9A-Z])[A-Za-z0-9]{20,}(?=/|$)~';

    /** @var array<int, string> what the house shows */
    private const HOUSE = [401 => 'key', 403 => 'rope', 404 => 'empty', 405 => 'letterbox', 419 => 'late', 429 => 'queue'];

    /**
     * Whether this visitor (null: nobody known) may see something from inside. Null while no community can be closed. The
     * closed community puts its question here: an address nothing on the site has never gets to its lock, only to this page.
     *
     * @var (\Closure(?User): bool)|null
     */
    public static ?\Closure $mayLookInside = null;

    /** @var array<string, string>|null */
    private static ?array $words = null;

    /** For the exception handler (Site): null leaves it to Laravel. */
    public static function answer(Throwable $e, Request $request): ?Response
    {
        try {
            if ($request->is('api/*') || $request->expectsJson() || $e instanceof AuthenticationException || $e instanceof ValidationException || $e instanceof HttpResponseException) {
                return null;
            }
            $http = $e instanceof HttpExceptionInterface;
            $code = $http ? $e->getStatusCode() : 500;
            // 503 has a view of its own (resources/site/errors): it knows about updates and backups.
            if ($code < 400 || $code === 503 || (! $http && config('app.debug')) || self::sitesOwn($code)) {
                return null;
            }
            $headers = $http ? $e->getHeaders() : [];
            // A robot, a picture, a script: nobody reads it, so it stays small. Livewire doesn't say, and shows it in a window.
            if (! str_contains((string) $request->headers->get('Accept'), 'text/html') && ! $request->hasHeader('X-Livewire')) {
                $title = Response::$statusTexts[$code] ?? 'Error';

                return new Response("<!DOCTYPE html><html lang=\"en\"><title>$title</title><p>$code $title</p></html>", $code, $headers);
            }

            return new Response($code >= 500 ? self::broken($code, $e, $request) : self::refused($code, $e, $request), $code, $headers);
        } catch (Throwable) {
            return null; // Laravel tries its own way, and at the very end there's resources/errors/last.php
        }
    }

    /** Whether the site brought a page of its own for this. */
    private static function sitesOwn(int $code): bool
    {
        foreach ((array) config('view.paths') as $path) {
            if ($path !== Forumwright::path('resources/site') && (is_file("$path/errors/$code.blade.php") || is_file($path.'/errors/'.intdiv($code, 100).'xx.blade.php'))) {
                return true;
            }
        }

        return false;
    }

    // ---- 400 to 499 ---------------------------------------------------------------------------------------------------------

    private static function refused(int $code, Throwable $e, Request $request): string
    {
        $theme = app(Theme::class);
        Face::keep(app(Settings::class));
        // Only somebody this request knows already: asking would cost a robot's every try a query. And never for 404, or a page
        // that's there and closed would look different from one that isn't there.
        $me = match ($code) {
            404 => null,
            419 => Auth::user(), // refused before anybody was asked for, and it decides what can be done with what they wrote
            default => self::known(),
        };
        $me = $me instanceof User ? $me : null;
        $admin = $request->is('admin', 'admin/*');
        $inside = self::$mayLookInside === null || (self::$mayLookInside)($me);
        $home = self::button(self::t('home'), url('/'));
        $signIn = Route::has('login') ? route('login') : url('/');
        $title = self::t("{$code}_title", self::t('4xx_title'));
        $help = $code !== 403 ? self::t("{$code}_help", self::t('4xx_help')) : ($me === null ? self::t('403_guest') : self::t('403_help', null, ['name' => $me->display_name]));
        $refresh = null;
        $more = '';
        $state = null;

        if (! $inside && $code !== 419 && $code !== 429) { // closed, and they aren't let in: the way to sign in, and not a word more
            $more = self::acts($code === 403 && $me !== null ? self::button(self::t('home'), url('/'), 'main') : self::button(__('forumwright::auth.sign_in'), $signIn, 'main'));

            return self::page($code, $title, $code === 404 ? self::t('404_closed') : $help, $more, [...Face::read(), 'head' => '', 'scheme' => $theme->forcedScheme(), 'refresh' => null]);
        }

        switch ($code) {
            case 401:
                $more = self::acts(self::button(__('forumwright::auth.sign_in'), $signIn, 'main'), $home);
                break;
            case 403:
                if ($admin && $me?->can('admin.access')) {
                    [$title, $help] = [self::t('403_admin'), self::t('403_admin_help')];
                    $more = self::acts(self::button(self::t('dashboard'), url('/admin'), 'main'), $home);
                    break;
                }
                $said = $e::class === HttpException::class && $e->getPrevious() === null ? trim($e->getMessage()) : '';
                $help = $said !== '' ? $said : $help; // ours: abort(403, __('…')) says more than we could
                $more = self::acts($me === null ? self::button(__('forumwright::auth.sign_in'), $signIn, 'main') : self::button(self::t('back'), self::back($request), 'main'), $home);
                break;
            case 404:
                if ($admin) {
                    $help = self::t('404_admin_help');
                    $more = self::acts(self::button(self::t('dashboard'), url('/admin'), 'main'), $home);
                    break;
                }
                $more = self::search($request).self::acts($home).'<p class="low">'.self::e(self::t('guest')).' <a href="'.self::e($signIn).'">'.self::e(__('forumwright::auth.sign_in')).'</a></p>';
                break;
            case 405:
                $more = self::acts(self::button(self::t('back'), self::back($request), 'main'), $home);
                break;
            case 419:
                [$kept, $more] = self::kept($request, $me, $signIn);
                $help = $kept ? self::t('419_kept') : $help;
                $state = $kept ? 'kept' : null;
                break;
            case 429:
                [$help, $more, $refresh] = self::wait($e, $request);
                $more .= self::acts($home);
                break;
            default:
                $said = $e::class === HttpException::class && $e->getPrevious() === null ? trim($e->getMessage()) : '';
                $help = $said !== '' ? $said : $help;
                $more = self::acts(self::button(self::t('back'), self::back($request), 'main'), $home);
        }

        if (! app(Settings::class)->wereRead()) { // the database is away: what we kept of the community, and no menu that leads to more errors
            return self::page($code, $title, $help, $more, [...Face::read(), 'head' => '', 'scheme' => null, 'refresh' => $refresh]);
        }
        $logo = $theme->values()['icon'] === null ? null : $theme->icon(180);
        $name = (string) app(Settings::class)->get('site.name', config('app.name'));

        return self::page($code, $title, $help, $more, [
            'name' => $name, 'color' => $theme->palette()['light']['accent'], 'logo' => $logo, 'dark' => $theme->shades()[400],
            'head' => $inside ? self::header($name, $theme, $logo, $me) : '', 'scheme' => $theme->forcedScheme(), 'refresh' => $refresh, 'state' => $state,
        ]);
    }

    private static function known(): ?User
    {
        $guard = Auth::guard('web');
        $me = $guard->hasUser() ? $guard->user() : null;

        return $me instanceof User ? $me : null;
    }

    /** The words out of the address, never out of what's there: a private page's title must not turn up here. */
    private static function search(Request $request): string
    {
        if (! Route::has('forumwright.search')) {
            return '';
        }

        return '<form class="se" action="'.self::e(route('forumwright.search')).'" role="search"><label for="q">'.self::e(self::t('search')).'</label><span>'.Icons::svg('search', 21)
            .'<input id="q" name="q" type="search" maxlength="120" value="'.self::e(self::words($request->path())).'"><button class="btn main">'.self::e(self::t('find')).'</button></span></form>';
    }

    public static function words(string $path): string
    {
        $parts = array_values(array_filter(explode('/', rawurldecode($path)), fn (string $p): bool => $p !== ''));
        if (! mb_check_encoding($path = implode('/', $parts), 'UTF-8') || preg_match('/\.[a-z0-9]{1,5}$/i', $path) || str_contains($path, '..')) {
            return ''; // a file somebody guessed
        }
        if (preg_match(self::CODE, $path)) {
            return ''; // a used link with a code in it: nobody searches for that, and it doesn't belong in the next address
        }
        if (count($parts) > 1 || in_array($parts[0] ?? '', ['d', 't', 'groups', 'courses', 'kb', 'search', 'buy'], true)) {
            array_shift($parts); // the part of the site it's in
        }
        $words = array_map(fn (string $p): string => (string) preg_replace('/^\d+(-|$)/', '', $p), array_slice($parts, -2));

        return Str::limit(trim((string) preg_replace('/[^\p{L}\p{M}\p{N}@]+/u', ' ', implode(' ', $words))), 60, '');
    }

    /** @return array{0: string, 1: string, 2: string|null} what it says, the clock, and when it opens by itself */
    private static function wait(Throwable $e, Request $request): array
    {
        $after = $e instanceof HttpExceptionInterface ? ($e->getHeaders()['Retry-After'] ?? null) : null;
        if (! is_numeric($after) || $after < 1) {
            return [self::t('429_soon'), '', null];
        }
        $after = (int) $after;
        $itself = $request->isMethod('GET'); // what a form sent isn't sent again behind anybody's back
        $refresh = $itself && $after <= 3600 ? (string) ($after + 1) : null;
        $note = $itself ? '<small>'.self::e(self::t('by_itself')).'</small>' : '';
        if ($after > 99) {
            return [self::t('429_soon'), '<p class="cn-t"><b>'.self::e(trans_choice('forumwright::errors.429_minutes', (int) ceil($after / 60))).'</b>'.$note.'</p>', $refresh];
        }

        // The numbers stand in a strip that moves up once a second: Safari doesn't redraw a CSS counter while it's animated.
        $strip = implode("\n", range($after, 0));
        $strip = str_starts_with((string) app()->getLocale(), 'ar') ? strtr($strip, ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']) : $strip;

        return [self::t('429_help'), '<div class="cn" style="--s:'.$after.'s;--n:'.$after.'"><span class="ring" aria-hidden="true"><b><i style="animation-timing-function:steps('.$after.')">'.$strip.'</i></b></span><p class="cn-t"><b class="a"><span class="sr">'.$after.'</span> '.self::e(self::t('seconds')).'</b><b class="z">'.self::e(self::t('ready')).'</b>'.$note.'</p></div>', $refresh];
    }

    /**
     * What was typed, back again. Only when the form was our own: a browser names the site a form came from, and another site
     * could otherwise have somebody send its words with one press.
     *
     * @return array{0: bool, 1: string}
     */
    private static function kept(Request $request, ?User $me, string $signIn): array
    {
        $reload = self::acts(self::button(self::t('back'), self::back($request), 'main'), self::button(self::t('home'), url('/')));
        $origin = (string) $request->headers->get('Origin');
        if ($request->isMethod('GET') || $request->headers->has('Sec-Fetch-Site') || $origin === '' || $origin !== $request->getSchemeAndHttpHost() || $request->hasHeader('X-Livewire')) {
            return [false, $reload];
        }
        $fields = [];
        foreach (explode('&', http_build_query(Arr::except($request->request->all(), ['_token']))) as $pair) {
            [$key, $value] = array_map(urldecode(...), explode('=', $pair, 2) + ['', '']);
            if ($key !== '') {
                $fields[$key] = $value;
            }
        }
        $secret = array_filter(array_keys($fields), fn (string|int $key): bool => preg_match('/pass|secret|token|code|key/i', (string) $key) === 1) !== [];
        // What a person wrote: not the form's own codes, such as the robot check's, which can be longer than the reply. A long link is written.
        $texts = array_filter(Arr::except($fields, ['fw_draft']), fn (string $v): bool => mb_strlen(trim(strip_tags($v))) > 2 && ! preg_match('~^(?!https?://)[A-Za-z0-9+/=_.:-]{40,}$~', $v));
        if ($secret || $texts === [] || count($fields) > 200 || strlen(implode('', $fields)) > 500_000) {
            return [false, $reload];
        }
        usort($texts, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        $plain = trim(html_entity_decode(strip_tags((string) preg_replace('~</(p|li|h\d|blockquote|div)>|<br\s*/?>~i', "\n", $texts[0])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $more = '<div class="kept"><label for="kept">'.self::e(self::t('kept')).'</label><textarea id="kept" rows="5" readonly>'.self::e($plain).'</textarea></div>';
        if ($me === null) {
            return [true, $more.'<p class="low">'.self::e(self::t('kept_guest')).'</p>'.self::acts(self::button(__('forumwright::auth.sign_in'), $signIn, 'main'))];
        }
        if ($request->allFiles() !== []) {
            return [true, $more.'<p class="low">'.self::e(self::t('kept_files')).'</p>'.$reload];
        }
        if ($request->hasSession()) {
            $request->session()->flashInput(Arr::except($request->request->all(), ['_token'])); // for "Change it first"
        }
        $hidden = '';
        foreach ([...$fields, '_token' => (string) csrf_token()] as $key => $value) {
            $hidden .= '<input type="hidden" name="'.self::e((string) $key).'" value="'.self::e($value).'">';
        }

        return [true, $more.'<form method="post" action="'.self::e($request->fullUrl()).'">'.$hidden.'<div class="acts"><button class="btn main">'.self::e(self::t('send')).'</button>'.self::button(self::t('change'), self::back($request)).'</div></form>'];
    }

    /** Where they came from, when that's here and not this very address. */
    private static function back(Request $request): string
    {
        $from = (string) $request->headers->get('Referer');
        $here = $request->getSchemeAndHttpHost();

        return str_starts_with($from, $here.'/') && ! ($request->isMethod('GET') && $from === $request->fullUrl()) ? $from : url('/');
    }

    /** The menu as a stranger would see it: the forum's own places, without asking who's reading, and nothing extensions add. */
    private static function header(string $name, Theme $theme, ?string $logo, ?User $me): string
    {
        $links = $phone = '';
        try {
            foreach (HeaderNav::forStrangers() as [$label, $url, $icon]) {
                $links .= '<a href="'.self::e($url).'">'.self::e($label).'</a>';
                $phone .= '<a href="'.self::e($url).'">'.Icons::orPlain($icon).'<span>'.self::e($label).'</span></a>';
            }
        } catch (Throwable) {
            // its routes aren't there: the page goes on without a menu
        }
        $brand = $theme->hasOwnLogo() ? '<img class="lt" src="'.self::e($theme->logo()).'" alt="'.self::e($name).'"><img class="dk" src="'.self::e($theme->logo(true)).'" alt="'.self::e($name).'">' : self::mark($name, $logo).'<bdi>'.self::e($name).'</bdi>';
        $face = $me === null ? '' : '<a class="me" href="'.self::e(route('forumwright.profile', $me->handle)).'" title="'.self::e($me->display_name).'">'.($me->avatarUrl() !== null ? '<img src="'.self::e($me->avatarUrl()).'" alt="'.self::e($me->display_name).'">' : '<span class="mk">'.self::e(self::letter($me->display_name)).'</span>').'</a>';

        // As in ui-boot.js, which isn't here: on a touch screen the first line takes the focus, or VoiceOver reads on behind the menu.
        $first = "this.open&&matchMedia('(pointer:coarse)').matches&&this.querySelector('a').focus({preventScroll:true})";

        return '<header><a class="sn" href="'.self::e(url('/')).'">'.$brand.'</a>'.($links === '' ? '' : '<nav aria-label="'.self::e(self::t('menu')).'">'.$links.'</nav>').$face
            .($links === '' ? '' : '<details class="mn" ontoggle="'.self::e($first).'"><summary aria-label="'.self::e(self::t('menu')).'">'.Icons::svg('list', 22).'</summary><div>'.$phone.'</div></details>').'</header>';
    }

    // ---- 500 and up ---------------------------------------------------------------------------------------------------------

    private static function broken(int $code, Throwable $e, Request $request): string
    {
        $face = Face::read();
        [$title, $help] = [self::t('500_title'), self::t('500_help')];
        $again = self::button(self::t('again'), $request->isMethod('GET') ? $request->fullUrl() : self::back($request), 'main');
        $number = '<b class="ref">'.Number::of($e).'</b>';
        $more = self::acts($again, self::button(self::t('home'), $request->getBaseUrl().'/')).'<p class="low">'.self::e(self::t('number')).' '.$number.'</p>';
        // Broken while it was starting by an extension that's noted down now: the next request goes without it.
        $refresh = ! app()->isBooted() && is_file(Job::crashFile(false)) && $request->isMethod('GET') ? '2' : null;
        try {
            [$title, $help, $more, $refresh] = self::forOwner($e, $request, $again, $number) ?? [$title, $help, $more, $refresh];
        } catch (Throwable) {
            // the owner gets what everybody gets
        }

        return self::page($code, $title, $help, $more, [...$face, 'head' => '', 'scheme' => null, 'refresh' => $refresh]);
    }

    /** @return array{0: string, 1: string, 2: string, 3: string|null}|null null for everybody else, or when it isn't known who's asking */
    private static function forOwner(Throwable $e, Request $request, string $again, string $number): ?array
    {
        $me = self::known();
        if ($me === null || ! BackupsAdmin::isOwner($me)) {
            return null;
        }
        $root = $e;
        while ($root->getPrevious() !== null) {
            $root = $root->getPrevious();
        }
        $ext = app(ExtensionManager::class)->culprit($e);
        $where = str_starts_with($root->getFile(), base_path().'/') ? substr($root->getFile(), strlen(base_path()) + 1) : $root->getFile();
        $log = '<details class="lg" open><summary>'.self::e(self::t('what')).'</summary><pre dir="ltr">'.self::e(self::blacked($root::class."\n".Str::limit($root->getMessage(), 600)."\n$where, line ".$root->getLine()."\n".now()->format('Y-m-d H:i:s').'  '.$request->method().' /'.ltrim($request->path(), '/')))
            .'</pre><p>'.self::e(self::t('log')).' <code>storage/logs</code>. '.$number.'</p></details>';
        $extensions = self::button(self::t('extensions'), url('/admin/extensions'));
        if (! $ext instanceof Extension) {
            return [self::t('owner_title'), self::t('owner_help'), $log.self::acts($again, $extensions), null];
        }
        $off = '<details class="xt"><summary><b>'.self::e($ext->name).'</b> <small>'.self::e($ext->version).'</small><span class="btn bad">'.self::e(self::t('turn_off')).'</span></summary><form method="post" action="'.self::e(route('forumwright.extensions.off', ['id' => $ext->id])).'">'
            .'<input type="hidden" name="_token" value="'.self::e($request->hasSession() ? (string) $request->session()->token() : '').'"><p>'.self::e(self::t('turn_off_sure')).'</p><button class="btn bad">'.self::e(self::t('turn_off_yes')).'</button></form></details>';

        return [self::t('extension_title', null, ['name' => $ext->name]), self::t('extension_help'), $off.$log.self::acts($again, $extensions), null];
    }

    /** What's in the site's settings files as a password or a key never gets onto a page. */
    private static function blacked(string $text): string
    {
        $secrets = [];
        $settings = config()->all();
        array_walk_recursive($settings, function (mixed $value, string|int $key) use (&$secrets): void {
            if (is_string($value) && strlen($value) >= 6 && preg_match('/pass|secret|key|token|dsn/i', (string) $key)) {
                $secrets[] = $value;
            }
        });

        return str_replace($secrets, '••••', $text);
    }

    // ---- the page itself ----------------------------------------------------------------------------------------------------

    /** For resources/site/errors/503.blade.php, which says more than an error can: $more is what it wrote. */
    public static function closed(string $tab, string $title, string $help, string $more, int $refresh): string
    {
        return self::page(503, $title, $help, $more, [...Face::read(), 'head' => '', 'scheme' => null, 'refresh' => (string) $refresh, 'tab' => $tab]);
    }

    /** @param array{name: string, color: string|null, logo: string|null, dark?: string, head: string, scheme: string|null, refresh: string|null, tab?: string, state?: string|null} $is */
    public static function page(int $code, string $title, string $help, string $more, array $is): string
    {
        $light = $is['color'] ?? House::GRAY;
        $dark = $is['dark'] ?? ($light === Theme::DEFAULT_ACCENT ? '#7aa2ff' : Theme::paletteOf($light)['dark']['accent']);
        $locale = str_replace('_', '-', (string) app()->getLocale());
        $rtl = in_array(strtok($locale, '-'), ['ar', 'he', 'fa', 'ur', 'ps', 'dv', 'yi'], true);
        $state = $is['state'] ?? self::HOUSE[$code] ?? ($code === 503 ? 'paint' : ($code >= 500 ? 'dark' : 'shut'));
        $brand = $is['head'] !== '' || $is['name'] === '' || $is['color'] === null ? '' : '<p class="sn">'.self::mark($is['name'], $is['logo']).'<bdi>'.self::e($is['name']).'</bdi></p>';
        $letter = $is['color'] === null ? null : ($is['logo'] ?? self::letter($is['name']));

        return '<!DOCTYPE html><html lang="'.self::e($locale).'" dir="'.($rtl ? 'rtl' : 'ltr').'"'.($is['scheme'] !== null ? ' data-theme="'.self::e($is['scheme']).'"' : '').'><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><base target="_top">'
            .($is['refresh'] !== null ? '<meta http-equiv="refresh" content="'.self::e($is['refresh']).'">' : '')
            .'<title>'.self::e(($is['tab'] ?? $title).($is['name'] !== '' ? ' · '.$is['name'] : '')).'</title><style>'.self::css($light, $dark).'</style></head><body>'.$is['head']
            .'<main class="'.($is['head'] === '' ? 'all' : '').'"><div class="pic">'.House::draw($state, $light, $letter).'</div><div class="say">'.$brand.'<p class="no">'.self::e(self::t('error', null, ['code' => (string) $code])).'</p><h1>'.self::e($title).'</h1><p class="sub">'.self::e($help).'</p>'.$more.'</div></main></body></html>';
    }

    private static function css(string $light, string $dark): string
    {
        $on = Theme::textOn($dark);
        $night = "--bg:#0f141c;--sf:#171e29;--tx:#e6eaf1;--mu:#a3adbd;--ln:#2a3443;--e2:#5b6677;--ac:$dark;--as:color-mix(in srgb,$dark 18%,#171e29);--on:$on;--bad:#ff8a80;--onb:#0b1220;color-scheme:dark";

        return ":root{--bg:#f6f7f9;--sf:#fff;--tx:#1c2330;--mu:#5a6474;--ln:#dde2ea;--e2:#c4ccd8;--ac:$light;--as:color-mix(in srgb,$light 10%,#fff);--on:#fff;--bad:#b42318;--onb:#fff;color-scheme:light}"
            .":root[data-theme=dark]{{$night}}@media(prefers-color-scheme:dark){:root:not([data-theme=light]){{$night}}}"
            .(string) file_get_contents(Forumwright::path('resources/errors/page.css'));
    }

    private static function mark(string $name, ?string $logo): string
    {
        return $logo !== null ? '<img class="mk" src="'.self::e($logo).'" alt="">' : '<span class="mk" aria-hidden="true">'.self::e(self::letter($name)).'</span>';
    }

    private static function letter(string $name): string
    {
        return mb_strtoupper(mb_substr(trim($name), 0, 1));
    }

    private static function acts(string ...$buttons): string
    {
        return '<div class="acts">'.implode('', $buttons).'</div>';
    }

    private static function button(string $label, string $to, string $look = ''): string
    {
        return '<a class="btn '.$look.'" href="'.self::e($to).'">'.self::e($label).'</a>';
    }

    /**
     * Our words in the visitor's language. Before the language files are known, straight from the English one.
     *
     * @param  array<string, string>  $with
     */
    public static function t(string $key, ?string $else = null, array $with = []): string
    {
        try {
            $full = 'forumwright::errors.'.$key;
            if (is_string($said = __($full, $with)) && $said !== $full) {
                return $said;
            }
        } catch (Throwable) {
            // no translator yet
        }
        self::$words ??= (array) require Forumwright::path('resources/lang/en/errors.php');
        $said = self::$words[$key] ?? $else ?? $key;

        return str_replace(array_map(fn ($k) => ':'.$k, array_keys($with)), array_values($with), $said);
    }

    private static function e(string $words): string
    {
        return htmlspecialchars($words, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
