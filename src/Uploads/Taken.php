<?php

namespace Forumwright\Uploads;

use Forumwright\Http\Middleware\UploadAllowance;
use Forumwright\Models\User;
use Illuminate\Support\Facades\Cache;

/**
 * What an extension's own component takes from members beside pictures (Extend\Uploads). When a member begins an upload in such a
 * component, that's noted for them for a few minutes, and UploadAllowance asks for it before the address for uploads keeps the file.
 */
final class Taken
{
    /** How long the note about a begun upload lasts, in seconds: as long as Livewire's address for it. */
    private const SECONDS = 300;

    /** @var array<class-string, array{kinds: list<string>, mb: int}> */
    private array $by = [];

    /**
     * @param  class-string  $component
     * @param  list<string>  $kinds  file endings: pdf, docx
     */
    public function add(string $component, array $kinds, int $mb): void
    {
        $kinds = array_values(array_unique(array_filter(array_map(fn (string $k): string => strtolower(ltrim(trim($k), '.')), $kinds), fn (string $k): bool => preg_match('/^[a-z0-9]{1,10}$/', $k) === 1)));
        if ($kinds !== []) {
            $this->by[$component] = ['kinds' => $kinds, 'mb' => max(1, min($mb, UploadAllowance::HANDOUT_MB))];
        }
    }

    /** A member begins an upload in this component. */
    public function begun(object $component, ?User $user): void
    {
        $takes = $this->by[$component::class] ?? null;
        if ($takes !== null && $user !== null) {
            Cache::put('uploads:takes:'.$user->id, $takes, self::SECONDS);
        }
    }

    /** @return array{kinds: list<string>, mb: int}|null */
    public function from(User $user): ?array
    {
        return $this->by === [] ? null : Cache::get('uploads:takes:'.$user->id);
    }
}
