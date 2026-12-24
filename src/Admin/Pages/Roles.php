<?php

namespace Forumwright\Admin\Pages;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Effect;
use Forumwright\Access\PermissionRegistry;
use Forumwright\Access\RoleEditor;
use Forumwright\Federation\SentNotes;
use Forumwright\Models\Role;
use Forumwright\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Roles and permissions: the ordered role list on the left, one role's permissions as sentences on the right. */
final class Roles extends Page
{
    protected string $view = 'forumwright::admin.roles';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static ?string $navigationLabel = 'Roles and permissions';

    protected static ?string $title = 'Roles and permissions';

    protected static ?string $slug = 'roles';

    protected static ?int $navigationSort = 2;

    public ?int $roleId = null;

    public bool $creating = false;

    /** @var array{name: string, color: string, description: string, trust_min: int|string|null, trust_max: int|string|null, show_on_profile: bool} */
    public array $form = ['name' => '', 'color' => '#2b59c3', 'description' => '', 'trust_min' => null, 'trust_max' => null, 'show_on_profile' => true];

    public static function canAccess(): bool
    {
        $me = auth()->user();

        return $me instanceof User && app(AccessResolver::class)->can($me, 'roles.manage');
    }

    public function mount(): void
    {
        $this->roleId = app(AccessResolver::class)->roles()->first(fn (Role $r) => $r->key === 'member')->id
            ?? app(AccessResolver::class)->roles()->first()->id ?? null;
        $this->fillForm();
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('check')->label('Check someone’s access')->color('gray')->icon(Heroicon::OutlinedMagnifyingGlass)->url(AccessChecker::getUrl())];
    }

    public function select(int $id): void
    {
        $this->roleId = $id;
        $this->creating = false;
        $this->resetErrorBag();
        $this->fillForm();
    }

    public function setPermission(string $permission, string $state): void
    {
        $effect = match ($state) {
            'allow' => Effect::Allow, 'never' => Effect::Never, default => null
        };
        $this->guard(fn () => app(RoleEditor::class)->setEffect($this->me(), $this->role(), $permission, $effect), quiet: true);
    }

    public function move(int $id, int $direction): void
    {
        $role = Role::query()->findOrFail($id);
        $this->guard(fn () => app(RoleEditor::class)->move($this->me(), $role, $direction), quiet: true);
    }

    public function startCreate(): void
    {
        $this->creating = true;
        $this->resetErrorBag();
        $this->form = ['name' => '', 'color' => '#0e9f6e', 'description' => '', 'trust_min' => null, 'trust_max' => null, 'show_on_profile' => true];
    }

    public function save(): void
    {
        $data = $this->validate([
            'form.name' => ['required', 'string', 'max:60'],
            'form.color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'form.description' => ['nullable', 'string', 'max:255'],
            'form.trust_min' => ['nullable', 'integer', 'between:0,4'],
            'form.trust_max' => ['nullable', 'integer', 'between:0,4', 'gte:form.trust_min'],
            'form.show_on_profile' => ['boolean'],
        ], [], ['form.name' => 'name', 'form.color' => 'color', 'form.trust_max' => 'highest level'])['form'];
        $data['trust_min'] = $data['trust_min'] === null || $data['trust_min'] === '' ? null : (int) $data['trust_min'];
        $data['trust_max'] = $data['trust_max'] === null || $data['trust_max'] === '' ? null : (int) $data['trust_max'];

        if ($this->creating) {
            $this->guard(function () use ($data) {
                $role = app(RoleEditor::class)->create($this->me(), $data);
                $this->roleId = $role->id;
                $this->creating = false;
            });
        } else {
            $this->guard(fn () => app(RoleEditor::class)->update($this->me(), $this->role(), $data));
        }
        $this->fillForm();
    }

    public function delete(): void
    {
        $this->guard(function () {
            app(RoleEditor::class)->delete($this->me(), $this->role());
            $this->roleId = app(AccessResolver::class)->roles()->first()?->id;
        });
        $this->fillForm();
    }

    protected function getViewData(): array
    {
        $access = app(AccessResolver::class);
        $registry = app(PermissionRegistry::class);
        $me = $this->me();
        $roles = $access->roles();
        $role = $this->creating ? null : $roles->firstWhere('id', $this->roleId);
        $myRank = $access->rank($me);
        $isOwner = $access->rolesFor($me)->contains(fn (Role $r) => $r->grants_all);

        // Member counts in three queries, whatever the number of roles.
        $assigned = DB::table('role_user')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->groupBy('role_id')->selectRaw('role_id, count(*) as n')->pluck('n', 'role_id');
        $byTrust = DB::table('users')->whereNull('anonymized_at')->whereNull('fed_remote_actor_id')->groupBy('trust_level')->selectRaw('trust_level, count(*) as n')->pluck('n', 'trust_level');
        $pending = DB::table('users')->whereNotNull('awaiting_approval_at')->whereNull('anonymized_at')->count();

        $list = $roles->map(function (Role $r) use ($assigned, $byTrust, $pending, $myRank, $isOwner) {
            $count = match ($r->auto) {
                Role::AUTO_TRUST => $byTrust->filter(fn ($n, $lvl) => $lvl >= (int) $r->trust_min && ($r->trust_max === null || $lvl <= $r->trust_max))->sum(),
                Role::AUTO_PENDING => $pending,
                Role::AUTO_GUEST => null,
                default => (int) ($assigned[$r->id] ?? 0),
            };
            $editable = $isOwner || $r->position > $myRank;

            return ['role' => $r, 'count' => $count === null ? '—' : number_format((int) $count), 'editable' => $editable];
        });

        $rules = $role ? DB::table('role_permissions')->where('role_id', $role->id)->where('scope', '')->pluck('effect', 'permission') : collect();
        $editable = $role !== null && ! $role->grants_all && ($isOwner || $role->position > $myRank);
        $sections = [];
        $can = [];
        $never = [];
        foreach ($registry->bySection() as $section => $permissions) {
            foreach ($permissions as $p) {
                $state = $role?->grants_all ? 'allow' : (string) ($rules[$p['key']] ?? 'unset');
                $sections[$section][] = $p + ['state' => $state, 'mine' => $isOwner || $access->mayGive($me, $p['key'])];
                if ($state === 'allow') {
                    $can[] = mb_strtolower($p['label']);
                } elseif ($state === 'never') {
                    $never[] = mb_strtolower($p['label']);
                }
            }
        }
        $summary = '';
        if ($role) {
            $summary = $role->grants_all
                ? __('forumwright::access.summary_owner', ['role' => $role->name])
                : ($can === [] ? __('forumwright::access.summary_nothing', ['role' => $role->name]) : __('forumwright::access.summary_can', ['role' => $role->name, 'list' => self::listing($can)]));
            if ($never !== []) {
                $summary .= ' '.__('forumwright::access.summary_never', ['list' => self::listing($never)]);
            }
        }

        return ['deletable' => $editable && ($isOwner || $access->beyond($me, $role, taking: true) === []),
            'rangeable' => $editable && ($isOwner || [...$access->beyond($me, $role), ...$access->beyond($me, $role, taking: true)] === []),
            'list' => $list, 'role' => $role, 'sections' => $sections, 'editable' => $editable, 'summary' => $summary, 'creating' => $this->creating,
            // Guests stop seeing the forum: everything that went out to other servers is taken back.
            'elsewhere' => $role?->auto === Role::AUTO_GUEST && ($rules['forum.view'] ?? '') === 'allow' ? app(SentNotes::class)->count() : 0];
    }

    /**
     * "a, b and c"
     *
     * @param  list<string>  $items
     */
    private static function listing(array $items): string
    {
        return count($items) < 2 ? implode('', $items) : implode(', ', array_slice($items, 0, -1)).' '.__('forumwright::access.and').' '.end($items);
    }

    private function fillForm(): void
    {
        $role = $this->roleId ? Role::query()->find($this->roleId) : null;
        if ($role) {
            $this->form = ['name' => $role->name, 'color' => $role->color, 'description' => (string) $role->description, 'trust_min' => $role->trust_min, 'trust_max' => $role->trust_max, 'show_on_profile' => $role->show_on_profile];
        }
    }

    private function role(): Role
    {
        return Role::query()->findOrFail($this->roleId);
    }

    private function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }

    private function guard(\Closure $do, bool $quiet = false): void
    {
        try {
            $do();
            if (! $quiet) {
                Notification::make()->title(__('forumwright::ui.saved'))->success()->send();
            }
        } catch (AuthorizationException $e) {
            Notification::make()->title(__('forumwright::access.not_allowed'))->body($e->getMessage())->danger()->send();
        } catch (ValidationException $e) {
            Notification::make()->title(__('forumwright::access.not_allowed'))->body(collect($e->errors())->flatten()->first())->danger()->send();
        }
    }
}
