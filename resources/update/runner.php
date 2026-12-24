<?php

// Forumwright update runner: plain PHP, no framework, so it works whatever state the new code is in.
// Written to public/ for one update by Forumwright\Update\Updater, removed when the update ends.
declare(strict_types=1);

$stateFile = __FW_STATE_FILE__;
$state = is_file($stateFile) ? json_decode((string) file_get_contents($stateFile), true) : null;
$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
if (! is_array($state) || $token === '' || ! hash_equals((string) ($state['token'] ?? ''), hash('sha256', $token))) {
    // The same words for an update that has ended and for a wrong address: this page is open to anyone.
    http_response_code(404);
    header('Cache-Control: no-store');
    exit('<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Nothing to do here</title><style>:root{color-scheme:light dark}body{margin:0 auto;max-width:34rem;padding:2rem;font:16px/1.6 system-ui,sans-serif}h1{font-size:1.5rem;line-height:1.25}</style></head><body><h1>Nothing to do here</h1><p>No update is waiting at this address. To see how the last one ended and which version runs, look in Admin → Updates.</p></body></html>');
}

function fw_save(array $state, string $file): void
{
    // Whole or not at all: on a full disk the state stays as it was.
    $text = (string) json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    if (@file_put_contents($file.'.new', $text) !== strlen($text) || ! @rename($file.'.new', $file)) {
        @unlink($file.'.new');
        throw new RuntimeException('Couldn’t write the update’s state: is the disk full?');
    }
}

/** The update changed the database, and nothing says it's back yet (the same as Updater::databaseIsOut()). */
function fw_database_out(array $s): bool
{
    return ! empty($s['migrating']) && ($s['db_backup'] ?? '') !== '' && empty($s['db_restored']);
}

function fw_there(string $path): bool
{
    return file_exists($path) || is_link($path);
}

/** Never over something that's there: what this would write over may be the only copy. */
function fw_move(string $from, string $to, bool $over = false): void
{
    if (! fw_there($from)) {
        return;
    }
    if (! $over && fw_there($to)) {
        throw new RuntimeException('Couldn’t move '.basename($from).': there’s one in '.basename(dirname($to)).'/ already.');
    }
    if (! is_dir(dirname($to))) {
        mkdir(dirname($to), 0775, true);
    }
    if (! @rename($from, $to)) {
        throw new RuntimeException('Couldn’t move '.basename($from).' (check the web server can write to the site’s folder).');
    }
}

function fw_copy(string $from, string $to): void
{
    if (is_link($from)) {
        @symlink((string) readlink($from), $to);
    } elseif (is_dir($from)) {
        @mkdir($to, 0775, true);
        foreach (scandir($from) ?: [] as $f) {
            if ($f !== '.' && $f !== '..') {
                fw_copy($from.'/'.$f, $to.'/'.$f);
            }
        }
    } else {
        @copy($from, $to);
    }
}

/**
 * What a version made ready for itself. Pages above all: the next version's may be older files, and then the pages made from
 * the other version's would stay in use. Never throws, as the files have changed places by now: says whether all of it went.
 */
function fw_forget(string $base): bool
{
    $views = $base.'/storage/framework/views';
    try {
        array_map(static fn ($f) => @unlink($f), glob($base.'/bootstrap/cache/*.php') ?: []);
        if (is_dir($views)) {
            // CATCH_GET_CHILD: a folder that can't be read is passed over.
            $all = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($views, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST, RecursiveIteratorIterator::CATCH_GET_CHILD);
            foreach ($all as $f) {
                if ($f->isDir() && ! $f->isLink()) {
                    @rmdir($f->getPathname());
                } elseif ($f->getFilename() !== '.gitignore') {
                    @unlink($f->getPathname());
                }
            }
        }
    } catch (Throwable) {
        // What's left is counted below.
    }
    clearstatcache();

    return (glob($base.'/bootstrap/cache/*.php') ?: []) === []
        && (! is_dir($views) || array_diff(@scandir($views) ?: ['?'], ['.', '..', '.gitignore']) === []);
}

// Where a file is says how far a swap or its way back got, whatever the state file says (a full disk, or PHP stopped halfway):
//   not begun          its item is in new/ and in the site
//   the swap did it    the old one is in backup/, new/ has none
//   the way back did it  the new one is in failed/, backup/ has none
// So each step can be asked again and goes on from where it was.

/** The swap began: some of the old files aren't in place. */
function fw_moved(array $s): bool
{
    foreach ($s['items'] as $item) {
        if (! fw_there($s['new'].'/'.$item) || (fw_there($s['backup'].'/'.$item) && ! fw_there($s['base'].'/'.$item))) {
            return true;
        }
    }

    return false;
}

/** The way back began: some of the new files aren't in place. */
function fw_going_back(array $s): bool
{
    foreach ($s['items'] ?? [] as $item) {
        if (fw_there($s['failed'].'/'.$item) && (! fw_there($s['backup'].'/'.$item) || ! fw_there($s['base'].'/'.$item))) {
            return true;
        }
    }

    return false;
}

/** Something is still in the backup: the way back isn't done. */
function fw_left(array $s): bool
{
    return array_filter($s['items'], static fn ($item) => fw_there($s['backup'].'/'.$item)) !== [];
}

/** An uploads folder in public/ (a folder, not a link) goes along with the public/ that's in place. */
function fw_uploads(string $from, string $to): void
{
    if (is_dir($from.'/storage') && ! is_link($from.'/storage') && is_dir($to) && ! fw_there($to.'/storage')) {
        fw_move($from.'/storage', $to.'/storage');
    }
}

/** The old code goes to the backup, the new code into place. If it throws, fw_unswap() puts the old files back. */
function fw_swap(array $s): void
{
    $base = $s['base'];
    // Files people added to public/ (a favicon, a verification file), this page and the uploads link come along.
    $newPublic = $s['new'].'/public';
    foreach (scandir($base.'/public') ?: [] as $f) {
        $uploads = $f === 'storage' && ! is_link($base.'/public/storage'); // moved below, never copied: it can be huge
        if ($f !== '.' && $f !== '..' && $f !== 'build' && ! $uploads && ! fw_there($newPublic.'/'.$f)) {
            fw_copy($base.'/public/'.$f, $newPublic.'/'.$f);
        }
    }
    foreach ($s['items'] as $item) {
        fw_move($base.'/'.$item, $s['backup'].'/'.$item);
        fw_move($s['new'].'/'.$item, $base.'/'.$item);
        if ($item === 'public') {
            fw_uploads($s['backup'].'/public', $base.'/public');
        }
    }
}

/** The old files back in place after a swap that didn't get to its end. Returns only when they all are. */
function fw_unswap(array $s): void
{
    foreach (array_reverse($s['items']) as $item) {
        if (! fw_there($s['new'].'/'.$item)) {
            fw_move($s['base'].'/'.$item, $s['new'].'/'.$item);
        }
        if (! fw_there($s['base'].'/'.$item)) {
            fw_move($s['backup'].'/'.$item, $s['base'].'/'.$item);
        }
        if ($item === 'public') {
            fw_uploads($s['new'].'/public', $s['base'].'/public');
        }
    }
    if (fw_moved($s)) {
        throw new RuntimeException('Not every file is back in its place.');
    }
}

/** The backup back into place; whatever was there goes to failed/. Returns only when all of it is. */
function fw_restore(array $s): void
{
    $base = $s['base'];
    if (is_dir($s['backup'].'/public')) { // this page stays within reach, whatever happens next
        @copy(__FILE__, $s['backup'].'/public/'.basename(__FILE__));
    }
    foreach (array_reverse($s['items']) as $item) {
        if (fw_there($s['backup'].'/'.$item)) {
            fw_move($base.'/'.$item, $s['failed'].'/'.$item);
            fw_move($s['backup'].'/'.$item, $base.'/'.$item);
        }
        if ($item === 'public') {
            fw_uploads($s['failed'].'/public', $base.'/public');
        }
    }
}

/** An undo that didn't get to its end: the version that was running back in place. Returns only when all of it is. */
function fw_unrestore(array $s): void
{
    if (fw_there($s['failed'].'/public')) {
        fw_uploads($s['base'].'/public', $s['failed'].'/public');
    }
    foreach ($s['items'] as $item) {
        if (! fw_there($s['failed'].'/'.$item)) {
            continue;
        }
        if (! fw_there($s['backup'].'/'.$item)) {
            fw_move($s['base'].'/'.$item, $s['backup'].'/'.$item);
        }
        if (! fw_there($s['base'].'/'.$item)) {
            fw_move($s['failed'].'/'.$item, $s['base'].'/'.$item);
        }
    }
    if (fw_going_back($s)) {
        throw new RuntimeException('Not every file is back in its place.');
    }
}

/** Maintenance on: Updater made its files, and only this puts them where the site looks for them. */
function fw_down(array $s, string $dir): void
{
    foreach (['maintenance.php', 'down'] as $f) {
        fw_move($dir.'/'.$f, $s['base'].'/storage/framework/'.$f, over: true);
    }
    if (! is_file($s['base'].'/storage/framework/down')) {
        throw new RuntimeException('The site couldn’t be closed first. Start again from Admin → Updates.');
    }
    fw_wait($s, 120, false);
    sleep(2); // pages that were loading already finish on the files they started with
}

/**
 * While the files change places, and until PHP has forgotten the old ones, a page would run half of each version. So for that
 * long visitors get the maintenance page from here, without any of the site's code. $opens: then the site opens by itself, with
 * the next visit, also when nobody has this page open anymore.
 */
function fw_wait(array $s, int $seconds, bool $opens): void
{
    $to = $s['base'].'/storage/framework';
    if (! is_file($to.'/down')) {
        return;
    }
    $page = (string) @file_get_contents($s['base'].'/storage/app/private/updates/closed.html');
    if ($page === '') {
        $page = '<!doctype html><html lang="en"><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><meta http-equiv="refresh" content="5"><title>Updating, back in a moment</title><body style="font:16px/1.5 system-ui,sans-serif;text-align:center;padding:30vh 24px"><h1 style="font-size:20px">Updating, back in a moment</h1><p>This page reloads by itself.</p></body></html>';
    }
    // The words and the times are in a file of their own: PHP may still have an earlier maintenance.php in memory.
    $put = static function (string $file, string $text): void {
        if (@file_put_contents($file.'.new', $text) === strlen($text)) {
            @rename($file.'.new', $file); // whole: visitors read it all the time
        } else {
            @unlink($file.'.new');
        }
    };
    $put($to.'/fw-wait.json', (string) json_encode(['until' => time() + $seconds, 'opens' => $opens, 'page' => $page], JSON_INVALID_UTF8_SUBSTITUTE));
    $rest = (string) @file_get_contents($to.'/maintenance.php');
    if (str_contains($rest, 'fw-wait.json')) {
        return;
    }
    $guard = <<<'PHP'
<?php
$fw = is_file(__DIR__.'/down') ? json_decode((string) @file_get_contents(__DIR__.'/fw-wait.json'), true) : null;
if (is_array($fw) && time() < $fw['until'] && ! str_ends_with((string) strtok($_SERVER['REQUEST_URI'] ?? '', '?'), '/forumwright/update/finish')) {
    http_response_code(503);
    header('Retry-After: 5');
    header('Cache-Control: no-store');
    if (str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'json')) {
        header('Content-Type: application/json');
        exit('{"message":"Service Unavailable"}');
    }
    header('Content-Type: text/html; charset=utf-8');
    exit($fw['page']);
}
if (is_array($fw) && $fw['opens'] && time() >= $fw['until']) {
    @unlink(__DIR__.'/down');
    @unlink(__DIR__.'/fw-wait.json');
}
unset($fw);
?>
PHP;
    $put($to.'/maintenance.php', $guard."\n".$rest);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate($to.'/maintenance.php', true);
    }
}

function fw_up(array $s): void
{
    @unlink($s['base'].'/storage/framework/down');
    @unlink($s['base'].'/storage/framework/maintenance.php');
    @unlink($s['base'].'/storage/framework/fw-wait.json');
}

/** The previous version is back: open the site, at once or when PHP has forgotten the other one. Says how many seconds that takes. */
function fw_open(array $s): int
{
    $wait = fw_fresh();
    if ($wait > 0) {
        fw_wait($s, $wait, true);
    } else {
        fw_up($s);
    }

    return $wait;
}

/**
 * PHP keeps compiled code in memory, so right after a swap it can still run the old files. Forget them; where the host
 * doesn't allow that, say how many seconds it takes until PHP looks at the files again.
 */
function fw_fresh(): int
{
    if (! filter_var(ini_get('opcache.enable'), FILTER_VALIDATE_BOOLEAN) || (function_exists('opcache_reset') && @opcache_reset())) {
        return 0;
    }

    return min(60, (int) ini_get('opcache.revalidate_freq')) + 1;
}

$action = (string) ($_POST['action'] ?? '');
if ($action === 'state') { // is the last step still at work, though nobody could wait for its answer?
    header('Content-Type: application/json');
    clearstatcache();
    exit(json_encode(['ok' => true, 'status' => $state['status'], 'failed' => $state['finish_failed'] ?? null, 'quiet' => time() - (int) filemtime($stateFile)]));
}
if ($action !== '') {
    header('Content-Type: application/json');
    $answer = static function (array $data, int $code = 200): never {
        http_response_code($code);
        exit(json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
    };
    // One at a time: a second tab, or a reload, would take files on the move for an update that was cut off.
    // Some network disks have no locks at all: only "would block" means that someone else is at work.
    $lock = @fopen(dirname($stateFile).'/runner.lock', 'c');
    $others = 0;
    if ($lock === false || (! @flock($lock, LOCK_EX | LOCK_NB, $others) && $others === 1)) {
        $answer(['ok' => false, 'busy' => true, 'message' => $lock === false ? 'Couldn’t write to storage/app/private/updates: is the disk full?' : 'This step is already at work. Wait a minute, then reload this page.'], 409);
    }
    clearstatcache();
    $now = json_decode((string) file_get_contents($stateFile), true); // the one before may just have finished
    $state = is_array($now) && ($now['token'] ?? null) === $state['token'] ? $now : ['status' => 'over'] + $state;
    $status = $state['status'];
    $wait = 0;
    $clean = true;
    // The site is open again: from here on nothing may close it or say it failed because a note couldn't be written.
    $end = static function (array $new) use (&$state, &$clean, $stateFile): bool {
        $state = ['token' => null] + $new + ($clean ? [] : ['pages_left' => true]) + $state;
        try {
            fw_save($state, $stateFile);
        } catch (Throwable) {
            return false;
        }

        return true;
    };
    // The files are half and half and can't be put right from here: closed until this page is asked again.
    $stuck = static function (string $why) use (&$state, $answer): never {
        fw_wait($state, 31536000, false);
        $answer(['ok' => false, 'stuck' => true, 'message' => $why.' The site stays closed, and nothing is lost. Put that right, then reload this page: it goes on from there.'], 500);
    };
    $note = static fn (bool $clean): ?string => $clean ? null : 'Some prepared pages of the other version couldn’t be removed. If a page shows an error, delete everything inside storage/framework/views (not the folder itself).';

    if ($action === 'swap' && $status === 'ready') {
        try {
            if (fw_moved($state)) {
                throw new RuntimeException('The update was cut off halfway, so the previous files were put back.');
            }
            fw_down($state, dirname($stateFile));
            fw_swap($state);
            $clean = fw_forget($state['base']);
            // This page has to be reachable in the new public/ for the next steps.
            @copy(__FILE__, $state['base'].'/public/'.basename(__FILE__));
            fw_save(['status' => 'swapped'] + ($clean ? [] : ['pages_left' => true]) + $state, $stateFile);
        } catch (Throwable $e) {
            try {
                fw_unswap($state);
            } catch (Throwable $e2) {
                $stuck($e->getMessage().' Putting the previous files back didn’t work either: '.$e2->getMessage());
            }
            $clean = fw_forget($state['base']);
            $wait = fw_open($state);
            $end(['status' => 'failed', 'error' => $e->getMessage()]);
            $answer(['ok' => false, 'wait' => $wait, 'note' => $note($clean), 'message' => $e->getMessage().' Nothing was changed.'], 500);
        }
        $answer(['ok' => true, 'wait' => fw_fresh(), 'note' => $note($clean)]);
    }
    if ($action === 'rollback' && $status === 'swapped' && fw_database_out($state)) {
        // The old version on a half-filled database would look fine and be missing people's posts: stay closed.
        $answer(['ok' => false, 'closed' => true, 'backup' => $state['db_backup'], 'reason' => $state['db_restore_failed'] ?? null,
            'message' => 'The database isn’t back yet, so the site stays closed. Nothing is lost: it’s all in the backup '.$state['db_backup'].'. If the disk is full, make some room, then reload this page to try again.'], 409);
    }
    if (($action === 'rollback' && $status === 'swapped') || ($action === 'undo' && $status === 'undo')) {
        try {
            if ($action === 'undo' && fw_left($state)) { // or it was all done, and only the note of it couldn't be written
                fw_down($state, dirname($stateFile));
            }
            fw_restore($state);
        } catch (Throwable $e) {
            if ($action === 'rollback') {
                $stuck($e->getMessage()); // the new version doesn't work: there's only one way to go
            }
            try {
                fw_unrestore($state);
            } catch (Throwable $e2) {
                $stuck($e->getMessage().' Putting '.($state['to'] ?? 'the newer version').' back didn’t work either: '.$e2->getMessage());
            }
            $clean = fw_forget($state['base']);
            $wait = fw_open($state);
            $end(['status' => 'done', 'undo_failed' => $e->getMessage()]);
            $answer(['ok' => false, 'wait' => $wait, 'note' => $note($clean), 'message' => $e->getMessage().' Nothing was changed.'], 500);
        }
        $clean = fw_forget($state['base']);
        $wait = fw_open($state);
        if ($end($action === 'undo' ? ['status' => 'undone'] : ['status' => 'rolled_back', 'error' => mb_substr((string) ($_POST['why'] ?? 'The new version didn’t start.'), 0, 500)])) {
            // Also the page an earlier update wrote, which came back with the old public/.
            foreach ([__FILE__, ...(glob($state['base'].'/public/fw-update-*.php') ?: [])] as $f) {
                @unlink($f);
            }
        }
        $answer(['ok' => true, 'wait' => $wait, 'note' => $note($clean)]);
    }
    $answer(['ok' => false, 'message' => 'That step isn’t waiting. Look in Admin → Updates.'], 409);
}

$undo = $state['status'] === 'undo';
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES);
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">
<title><?= $undo ? 'Undoing the update' : 'Updating Forumwright' ?></title>
<style>
:root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --text: #1c2330; --muted: #5a6474; --line: #dde2ea; --accent: #2b59c3; --on: #fff; --ok: #14713d; --bad: #b42318; }
@media (prefers-color-scheme: dark) { :root { --bg: #0f141c; --card: #171e29; --text: #e6eaf1; --muted: #9aa4b5; --line: #2a3443; --accent: #7aa2ff; --on: #0d1424; --ok: #6fdc9b; --bad: #ff8a80; } }
* { box-sizing: border-box; }
body { margin: 0; font: 16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; background: var(--bg); color: var(--text); }
.hero { background: linear-gradient(135deg, #0d1b3d, #1b3a80 60%, #2b59c3); color: #fff; padding: 40px 20px 80px; }
.wrap { max-width: 560px; margin: 0 auto; }
h1 { margin: 0 0 4px; font-size: 28px; line-height: 1.2; }
.hero p { margin: 0; opacity: .85; }
.card { background: var(--card); border: 1px solid var(--line); border-radius: 18px; padding: 24px; margin: -56px auto 24px; max-width: 560px; width: calc(100% - 32px); box-shadow: 0 18px 40px -20px rgb(13 27 61 / .5); }
ol { list-style: none; padding: 0; margin: 0; display: grid; gap: 12px; }
li { display: grid; grid-template-columns: 22px 1fr; gap: 10px; align-items: start; color: var(--muted); }
li.now, li.ok, li.bad { color: var(--text); }
.dot { width: 20px; height: 20px; border-radius: 50%; border: 2px solid var(--line); margin-top: 2px; display: grid; place-items: center; font-size: 12px; font-weight: 900; color: var(--on); }
li.now .dot { border-color: var(--accent); border-top-color: transparent; animation: spin .8s linear infinite; }
li.ok .dot { background: var(--ok); border-color: var(--ok); }
li.bad .dot { background: var(--bad); border-color: var(--bad); }
@keyframes spin { to { transform: rotate(360deg); } }
@media (prefers-reduced-motion: reduce) { li.now .dot { animation: none; border-top-color: var(--accent); } }
.msg { margin-top: 18px; font-weight: 600; }
.msg.bad { color: var(--bad); }
.closed { margin-top: 18px; padding: 16px; border-radius: 14px; border: 1px solid color-mix(in srgb, var(--bad) 40%, transparent); background: color-mix(in srgb, var(--bad) 8%, transparent); }
.closed h2 { margin: 0 0 6px; font-size: 18px; color: var(--bad); }
.closed p { margin: 0 0 10px; }
.closed .btn { margin-top: 4px; }
.closed code { overflow-wrap: anywhere; font-size: 14px; }
.closed .why { color: var(--muted); font-size: 14px; overflow-wrap: anywhere; }
.btn { font: inherit; border: 0; cursor: pointer; display: inline-flex; align-items: center; min-height: 44px; padding: 0 20px; border-radius: 999px; background: var(--accent); color: var(--on); font-weight: 800; text-decoration: none; margin-top: 18px; }
[hidden] { display: none !important; }
</style>
</head>
<body>
<div class="hero"><div class="wrap">
    <h1><?= $undo ? 'Undoing the update' : 'Updating to '.$e($state['to']) ?></h1>
    <p><?= $undo ? 'Putting '.$e($state['from']).' back.' : 'From '.$e($state['from']).'. Keep this page open: it takes a moment.' ?></p>
</div></div>
<main class="card">
    <ol id="steps">
        <?php if ($undo) { ?>
            <li data-step="undo"><span class="dot"></span><span>Putting the previous version back</span></li>
        <?php } else { ?>
            <li class="ok"><span class="dot">✓</span><span>Downloaded and checked the signed release</span></li>
            <li data-step="swap"><span class="dot"></span><span>Putting the new files in place (the old ones are kept)</span></li>
            <li data-step="finish"><span class="dot"></span><span>Updating the database and checking the site</span></li>
        <?php } ?>
    </ol>
    <p class="msg" id="msg" role="status"></p>
    <section class="closed" id="closed" role="alert" hidden>
        <h2>The site is closed for now</h2>
        <p>The update didn’t work, and the database couldn’t be put back yet. The site stays closed so nobody sees or changes half of it.</p>
        <p>Nothing is lost. Everything from before the update is in this backup: <code id="backup"></code></p>
        <p>If the disk or the database is full, make some room first. Then try again: it always starts from that same backup.</p>
        <p class="why" id="why" hidden></p>
        <button type="button" class="btn" id="again">Try again</button>
    </section>
    <a class="btn" id="back" href="<?= $e(rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? '/'), '/')) ?>/admin/updates" hidden>Back to Updates</a>
</main>
<script>
(() => {
    const token = <?= json_encode($token) ?>;
    const here = location.pathname;
    const base = here.replace(/\/[^/]*$/, '');
    const step = (name, cls) => { const li = document.querySelector(`[data-step="${name}"]`); if (li) { li.className = cls; li.querySelector('.dot').textContent = cls === 'ok' ? '✓' : (cls === 'bad' ? '!' : ''); } };
    const say = (text, bad) => { const m = document.getElementById('msg'); m.textContent = text; m.className = bad ? 'msg bad' : 'msg'; document.getElementById('back').hidden = false; };
    let note = '';
    // What it says itself is true. Without an answer nobody knows how far it got: the page finds out when it's asked again.
    const told = (e) => e.told ? `${e.message}${note}` : 'No answer came from the server. Reload this page: it goes on from where it was, or puts everything back.';
    const post = async (url, body) => {
        const r = await fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Accept': 'application/json' }, body: new URLSearchParams({ token, ...body }) });
        let data = null; try { data = await r.json(); } catch {}
        if (!data) { const e = new Error(r.ok ? 'it answered with an error page' : `it answered with error ${r.status}`); e.silent = r.ok || [408, 502, 503, 504, 520, 522, 524].includes(r.status); e.status = r.status; throw e; }
        if (data.note) note = ` ${data.note}`;
        if (!r.ok || data.ok !== true) throw Object.assign(new Error(data.message || (r.ok ? 'it answered with an error page' : `it answered with error ${r.status}`)), { told: true, closed: data.closed, backup: data.backup, reason: data.reason, busy: data.busy });
        if (data.wait) await new Promise((go) => setTimeout(go, data.wait * 1000));
        return data;
    };
    (async () => {
        <?php if ($undo) { ?>
        step('undo', 'now');
        try { await post(here, { action: 'undo' }); await fetch(`${base}/`).catch(() => {}); /* opens the site if it had to wait */ step('undo', 'ok'); say(`The previous version is back.${note}`); }
        catch (e) { step('undo', 'bad'); say(told(e), true); }
        <?php } else { ?>
        <?php if ($state['status'] === 'swapped') { /* reloaded, or opened again later: on with the last step */ ?>
        step('swap', 'ok');
        <?php } else { ?>
        step('swap', 'now');
        try { await post(here, { action: 'swap' }); step('swap', 'ok'); }
        catch (e) { step('swap', 'bad'); say(told(e), true); return; }
        <?php } ?>
        // No answer from the site itself: a proxy may have stopped waiting while the database is still at work. Only once
        // that has been quiet for five minutes is the old version put back.
        const patient = async (e) => {
            if (!e.silent && !e.busy && !(e instanceof TypeError)) throw e;
            for (;;) {
                await new Promise((go) => setTimeout(go, 3000));
                let now = null; try { now = await post(here, { action: 'state' }); } catch (gone) {
                    if (gone.status === 404) return { version: <?= json_encode((string) ($state['to'] ?? '')) ?> }; // done: the last step takes this page away
                    continue;
                }
                if (now.failed) throw new Error(now.failed);
                if (now.status !== 'swapped' || now.quiet > 300) throw e;
            }
        };
        const closed = document.getElementById('closed');
        const last = async () => {
          closed.hidden = true;
          step('finish', 'now');
          try {
            <?php if ($state['status'] === 'swapped' && fw_going_back($state)) { /* the files are half and half: only back */ ?>
            throw new Error('it was cut off on the way back');
            <?php } ?>
            const done = await post(`${base}/forumwright/update/finish`, {}).catch(patient);
            step('finish', 'ok'); say(`Forumwright ${done.version} is running.${note}`);
          } catch (e) {
            step('finish', 'bad');
            try { await post(here, { action: 'rollback', why: e.message }); await fetch(`${base}/`).catch(() => {}); say(`The new version didn’t start (${e.message.replace(/\.$/, '')}), so the previous version was put back. Your site is running as before.${note}`, true); }
            catch (e2) {
                if (e2.closed) {
                    document.getElementById('backup').textContent = e2.backup;
                    const why = document.getElementById('why'); why.hidden = !e2.reason; why.textContent = e2.reason ? `What went wrong: ${e2.reason}` : '';
                    closed.hidden = false;
                } else say(`The new version didn’t start, and putting the old one back failed too. ${told(e2)}`, true);
            }
          }
        };
        document.getElementById('again').addEventListener('click', last);
        await last();
        <?php } ?>
    })();
})();
</script>
</body>
</html>
