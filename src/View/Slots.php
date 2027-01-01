<?php

namespace Forumwright\View;

use Closure;
use Forumwright\Door\Door;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\Factory;
use Illuminate\Database\RecordsNotFoundException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\HtmlString;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Named places in core's views where extensions add markup ("profile.after", "layout.head" …).
 * Each item renders on its own: one that throws is skipped and logged, and the page still renders. With APP_DEBUG on, a note says so there.
 */
final class Slots
{
    /** Every place there is. A test keeps this list and the views together. */
    public const NAMES = [
        'article.after', 'article.tools', 'chat.actions', 'course.access', 'course.band', 'course.builder.tabs', 'course.buy', 'course.finished',
        'course.stats', 'courses.after', 'discussion.card.badges', 'group.locked', 'group.manage', 'home.after_intro',
        'knowledge.home.after', 'layout.footer', 'layout.head', 'layout.header.end', 'layout.header.start', 'layout.menu',
        'legal.privacy.after', 'lesson.aside', 'lesson.bar', 'lesson.outline.top', 'own.footer', 'own.footer.line', 'own.head', 'profile.after', 'profile.certificates',
        'profile.tabs', 'profile.under_head', 'resume.read', 'search.box', 'search.top', 'settings.erase.goes', 'settings.erase.stays',
        'settings.notifications.top', 'settings.tabs', 'thread.tools', 'thread.top', 'words.menu',
    ];

    /** @var array<string, list<array{view: string|Closure, priority: int, owner: string}>> */
    private array $items = [];

    public function __construct(private readonly Factory $views, private readonly LoggerInterface $log) {}

    public function add(string $slot, string|Closure $view, int $priority = 0, string $owner = 'core'): void
    {
        if ($owner !== 'core' && ! in_array($slot, self::NAMES, true) && ! str_contains($slot, '::') && config('app.debug')) {
            $this->log->warning("{$owner} adds something to \"{$slot}\", and there is no such place, so nobody sees it. A place of your own has your name and :: in front.");
        }
        $this->items[$slot][] = ['view' => $view, 'priority' => $priority, 'owner' => $owner];
    }

    public function has(string $slot): bool
    {
        return ($this->items[$slot] ?? []) !== [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  bool  $whole  it's what the page is about, a group's tab say: its "not found" is the page's. A part beside other things can't say that for all of them.
     */
    public function render(string $slot, array $data = [], bool $whole = false): Htmlable
    {
        $items = $this->items[$slot] ?? [];
        // What extensions add is from inside. Only where something is bought, strangers need it: on a page the owner opened for that.
        if ($items === [] || ($slot !== 'course.buy' && app(Door::class)->outside())) {
            return new HtmlString('');
        }
        usort($items, static fn (array $a, array $b) => $b['priority'] <=> $a['priority']);
        $html = '';
        foreach ($items as $item) {
            $page = $this->opened();
            try {
                $out = $item['view'] instanceof Closure
                    ? ($item['view'])($data)
                    : new HtmlString($this->views->make($item['view'], $data)->render()); // a Blade view escapes its own output
                $html .= $out instanceof Htmlable ? $out->toHtml() : e((string) $out);
            } catch (Throwable $e) {
                $this->opened($page);
                if ($whole && self::isAnswer($e)) {
                    throw $e;
                }
                $this->log->error("Slot {$slot} item from {$item['owner']} failed: ".$e->getMessage(), ['exception' => $e]);
                $html .= Broken::note($slot, $item['owner'], $e);
            }
        }

        return new HtmlString($html);
    }

    /** abort(404), findOrFail() and a redirect are an answer, not a fault. abort(500) is one. */
    private static function isAnswer(Throwable $e): bool
    {
        return $e instanceof RecordsNotFoundException || $e instanceof HttpResponseException || ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500);
    }

    /**
     * What the page around has open: its sections, stacks, components and loops. When a view throws, Laravel throws all of that
     * away, the page's too, which then can't end what it began. So it's kept before each item, and put back when one fails.
     *
     * @param  array<string, mixed>|null  $back
     * @return array<string, mixed>
     */
    private function opened(?array $back = null): array
    {
        return Closure::bind(function () use ($back): array {
            foreach ($back ?? [] as $what => $was) {
                $this->{$what} = $was;
            }

            return get_object_vars($this);
        }, $this->views, $this->views::class)();
    }
}
