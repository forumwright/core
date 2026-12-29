<?php

namespace Forumwright\Profiles;

use Closure;
use Forumwright\Models\User;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * What others add to the page that makes a resume: designs beside Plain, and certificates a member earned here.
 *
 * A design is drawn in the browser. Its script is a module that exports `designs`: {its id: {fonts: [names], default: draw(sheet, resume,
 * {color})}}, drawn as in resources/js/resume/paper/plain.js, and `fonts`: {name: address of a TrueType file} for the ones it brings.
 * "inter-400" and "inter-700" are always there.
 *
 * @phpstan-type Earned array{no: string, title: string, org: string, name: string, when: string, day: string, url: ?string, qr: ?string, lock: ?string, fix: ?string}
 */
final class ResumeDesigns
{
    public const PLAIN = 'plain';

    /** As many certificates as fit on two or three pages. */
    public const EARNED = 24;

    /** Read well as a background of white words, and as words on white. */
    public const COLORS = ['teal' => '#0f6b66', 'blue' => '#2b59c3', 'plum' => '#7a2e5d', 'rust' => '#b4431f', 'green' => '#2f6b3a', 'slate' => '#30394f'];

    /** @var array<string, array{name: string, script: Closure(): string, picture: Closure(): string, on: Closure(): bool}> */
    private array $designs = [];

    /** @var list<array{of: Closure(User, int): list<Earned>, any: Closure(User): bool}> */
    private array $earned = [];

    public function __construct(private readonly Settings $settings, private readonly LoggerInterface $log) {}

    /**
     * @param  Closure(): string  $script  the module's address
     * @param  Closure(): string  $picture  one for the admin's page
     * @param  Closure(): bool  $on
     */
    public function add(string $id, string $name, Closure $script, Closure $picture, Closure $on): void
    {
        $this->designs[$id] = ['name' => $name, 'script' => $script, 'picture' => $picture, 'on' => $on];
    }

    /**
     * @param  Closure(User, int): list<Earned>  $of  the newest ones, at most so many. "url" with "qr" (the code's rows, 0 and 1, a comma between) when it can be checked;
     *                                                "lock" when having it on a resume fixes the name on it, and "fix" where that's corrected before
     * @param  Closure(User): bool  $any  whether they have one, for a page that only says so
     */
    public function earned(Closure $of, Closure $any): void
    {
        $this->earned[] = ['of' => $of, 'any' => $any];
    }

    /** @return array<string, array{name: string, picture: string}> what the owner can let members pick, beside Plain */
    public function all(): array
    {
        return array_map(fn (array $d) => ['name' => $d['name'], 'picture' => ($d['picture'])()], array_filter($this->designs, fn (array $d) => ($d['on'])()));
    }

    /** @return list<string> */
    public function off(): array
    {
        return array_values(array_filter((array) $this->settings->get('resume.designs_off', []), is_string(...)));
    }

    /** @return list<array{id: string, name: string, script: string}> what members pick from now */
    public function open(): array
    {
        $out = [];
        foreach (array_diff_key($this->designs, array_flip($this->off())) as $id => $d) {
            if (($d['on'])()) {
                $out[] = ['id' => $id, 'name' => $d['name'], 'script' => ($d['script'])()];
            }
        }

        return $out;
    }

    /** @return array<string, string> color => its name, the one to start with first */
    public function colors(): array
    {
        $names = [];
        foreach (self::COLORS as $name => $color) {
            $names[$color] = (string) __('forumwright::resume.colors.'.$name);
        }
        $first = $this->color();

        return [$first => $names[$first] ?? (string) __('forumwright::resume.colors.site')] + $names;
    }

    /** The color a resume starts with: one of ours, or the site's own, dark enough to read on paper. */
    public function color(): string
    {
        $picked = $this->settings->get('resume.color');

        return self::COLORS[is_string($picked) ? $picked : ''] ?? Theme::readableOn(app(Theme::class)->values()['accent'], '#ffffff');
    }

    /** @return array{list<Earned>, bool} the newest, and whether there are more */
    public function earnedBy(User $user): array
    {
        $out = [];
        foreach ($this->earned as ['of' => $of]) {
            try {
                array_push($out, ...$of($user, self::EARNED + 1));
            } catch (Throwable $e) { // a resume without it is still one
                $this->log->error('Earned certificates for a resume failed: '.$e->getMessage(), ['exception' => $e]);
            }
        }

        return [array_slice($out, 0, self::EARNED), count($out) > self::EARNED];
    }

    public function hasEarned(User $user): bool
    {
        foreach ($this->earned as ['any' => $any]) {
            if ($any($user)) {
                return true;
            }
        }

        return false;
    }
}
