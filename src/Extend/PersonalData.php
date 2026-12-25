<?php

namespace Forumwright\Extend;

use Closure;
use Forumwright\Extensions\Extension;
use Forumwright\Privacy\PersonalData as Data;
use Forumwright\Support\WhenMade;
use Illuminate\Contracts\Foundation\Application;

/**
 * What an extension stores about members, and what erasing an account does with it:
 *
 * (new PersonalData)->declare(fn (Data $d) => $d
 *     ->table('badge_user', ['user_id' => Data::DELETE, 'given_by' => Data::CLEAR])
 *     ->notAbout('The badges themselves.', 'badges')
 *     ->user(['favorite_badge' => [null]])
 *     ->inDownload('badges/', 'badge_user', 'users.favorite_badge'))
 *
 * inDownload says where it is in the member's own download (add your file by listening to Members\ExportingAccount, in a
 * folder with your own name); notInDownload(why, tables…) says why it isn't there.
 *
 * Forumwright's own test suite and `php artisan forumwright:personal-data` name any table that has no answer yet.
 */
final class PersonalData extends BaseExtender
{
    /** @var list<Closure(Data): mixed> */
    private array $declare = [];

    /** @param Closure(Data): mixed $declare */
    public function declare(Closure $declare): self
    {
        $this->declare[] = $declare;

        return $this;
    }

    public function sayTo(Data $data): Data
    {
        foreach ($this->declare as $declare) {
            $declare($data);
        }

        return $data;
    }

    public function register(Application $app, Extension $extension): void
    {
        WhenMade::tell($app, Data::class, fn (Data $d) => $this->sayTo($d));
    }
}
