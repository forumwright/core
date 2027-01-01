<?php

namespace Forumwright;

use ArrayObject;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Navigation\NavigationManager;
use Forumwright\Access\AccessResolver;
use Forumwright\Access\Approvals;
use Forumwright\Access\AuditLog;
use Forumwright\Access\HasPermissionScope;
use Forumwright\Access\LastOwner;
use Forumwright\Access\PasswordGuesses;
use Forumwright\Access\PermissionRegistry;
use Forumwright\Access\RoleEditor;
use Forumwright\Access\RulesChanged;
use Forumwright\Access\SecondStepTries;
use Forumwright\Access\SignedOutElsewhere;
use Forumwright\Access\StaffOnly;
use Forumwright\Access\TellLetIn;
use Forumwright\Access\TrustLevels;
use Forumwright\Access\TwoFactor;
use Forumwright\Access\WayIn;
use Forumwright\Admin\AdminRegistry;
use Forumwright\Admin\Bands;
use Forumwright\Admin\ByEmail;
use Forumwright\Admin\Navigation;
use Forumwright\Admin\News;
use Forumwright\Admin\SharePicture;
use Forumwright\Admin\Widgets\SiteOverview;
use Forumwright\App\ServiceWorker;
use Forumwright\Audit\OldLines;
use Forumwright\Backup\StaysClosed;
use Forumwright\Backup\TryAgainController;
use Forumwright\Console\CheckForUpdates;
use Forumwright\Console\ImportFlarum;
use Forumwright\Console\MakeOwner;
use Forumwright\Console\PromoteTrustLevels;
use Forumwright\Console\PruneSessions;
use Forumwright\Console\ResetAuthenticator;
use Forumwright\Console\Restore;
use Forumwright\Console\SendDigests;
use Forumwright\Content\InlineImages;
use Forumwright\Courses\CourseRemoval;
use Forumwright\Courses\OldCovers;
use Forumwright\Door\Door;
use Forumwright\Door\Lock;
use Forumwright\Door\NewAddresses;
use Forumwright\Door\Nowhere;
use Forumwright\Door\Opening;
use Forumwright\Door\Openings;
use Forumwright\Door\PublicFiles;
use Forumwright\Door\TellMembers;
use Forumwright\Embeds\Embeds;
use Forumwright\Embeds\Places;
use Forumwright\Errors\ErrorPage;
use Forumwright\Extensions\ExtensionManager;
use Forumwright\Extensions\Installs;
use Forumwright\Extensions\Job;
use Forumwright\Extensions\NextStep;
use Forumwright\Extensions\Remembered;
use Forumwright\Extensions\Sets;
use Forumwright\Extensions\Watch;
use Forumwright\Federation\BlueskyAnswers;
use Forumwright\Federation\BlueskyStatus;
use Forumwright\Federation\RecallPosts;
use Forumwright\Forum\PostAccess;
use Forumwright\Forum\TagAccess;
use Forumwright\Forum\TagMoves;
use Forumwright\Forum\TagPermissions;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\GroupRemoval;
use Forumwright\Groups\Invites;
use Forumwright\Groups\JoinGates;
use Forumwright\Groups\Posting;
use Forumwright\Groups\Tabs;
use Forumwright\Helper\Announced;
use Forumwright\Helper\Helper;
use Forumwright\Helper\Passage;
use Forumwright\Helper\Privacy as HelperPrivacy;
use Forumwright\Helper\Setup as HelperSetup;
use Forumwright\Here\Hint;
use Forumwright\Http\Middleware\AnswerOwnAddress;
use Forumwright\Http\Middleware\IndexingHeader;
use Forumwright\Http\Middleware\QuietSession;
use Forumwright\Http\Middleware\SafeHeaders;
use Forumwright\Http\Middleware\SafeModeCookie;
use Forumwright\Http\Middleware\TouchLastSeen;
use Forumwright\Http\Middleware\UploadAllowance;
use Forumwright\Http\Middleware\WaitForDatabase;
use Forumwright\Http\Middleware\WholeUploads;
use Forumwright\Install\Folders;
use Forumwright\Install\InstallController;
use Forumwright\Install\Installer;
use Forumwright\Install\SetupCode;
use Forumwright\Joining\Answers as JoiningAnswers;
use Forumwright\Knowledge\Articles;
use Forumwright\Knowledge\ArticleSearch;
use Forumwright\Knowledge\Sources;
use Forumwright\Links\LinkPreviews;
use Forumwright\Live\Live;
use Forumwright\Live\PulseExtras;
use Forumwright\Livewire as Components;
use Forumwright\Mail\AccountMail;
use Forumwright\Mail\Delivery;
use Forumwright\Mail\Faces;
use Forumwright\Mail\Inbound\Receiver;
use Forumwright\Mail\Mailers;
use Forumwright\Mail\MailSetup;
use Forumwright\Mail\MailwrightTransport;
use Forumwright\Mail\NoticeChannel;
use Forumwright\Mail\Owed;
use Forumwright\Mail\ReadableText;
use Forumwright\Members\AccountExport;
use Forumwright\Members\Connections;
use Forumwright\Members\ExportingAccount;
use Forumwright\Members\Follows;
use Forumwright\Members\Gifts\Gifts;
use Forumwright\Members\Mutes;
use Forumwright\Members\Payers;
use Forumwright\Menu\GroupNames;
use Forumwright\Menu\Menus;
use Forumwright\Menu\Things;
use Forumwright\Messaging\MessageKinds;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Tag;
use Forumwright\Models\User;
use Forumwright\Networks\Answers;
use Forumwright\Networks\Networks;
use Forumwright\Networks\Outsiders;
use Forumwright\Notifications\Kinds;
use Forumwright\Notifications\Notifier;
use Forumwright\Pages\BlockRegistry;
use Forumwright\Pages\Epoch;
use Forumwright\Pages\Pages;
use Forumwright\Pages\Pictures;
use Forumwright\Pages\Renderer;
use Forumwright\Privacy\CoreData;
use Forumwright\Privacy\Erasures;
use Forumwright\Privacy\PersonalData;
use Forumwright\Profiles\ResumeDesigns;
use Forumwright\Reactions\Reactions;
use Forumwright\Search\ArticlesChanged;
use Forumwright\Search\ArticleSource;
use Forumwright\Settings\Settings;
use Forumwright\Settings\Theme;
use Forumwright\Support\Fresh;
use Forumwright\Support\MissedTasks;
use Forumwright\Support\OpenFiles;
use Forumwright\Support\Pro;
use Forumwright\Support\Release;
use Forumwright\Support\SiteAddress;
use Forumwright\Support\SqliteConnection;
use Forumwright\Support\WhenMade;
use Forumwright\Update\FinishController;
use Forumwright\Update\LastStep;
use Forumwright\Uploads\Taken;
use Forumwright\View\Kit;
use Forumwright\View\Names;
use Forumwright\View\Slots;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\CommandStarting;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\FileBasedMaintenanceMode;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\PreventRequestsDuringMaintenance;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Mail\Markdown;
use Illuminate\Notifications\Channels\MailChannel;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Queue\Events\JobTimedOut;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Session\SessionManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;

/**
 * Boots the core, then the extensions. Extensions register in this provider's register() (after core's
 * bindings) and boot in its boot(), each one isolated by ExtensionManager.
 */
final class ForumwrightServiceProvider extends ServiceProvider
{
    public const SAFE_MODE_COOKIE = 'fw_safe_mode';

    public function register(): void
    {
        $this->app->singleton(StartSession::class, fn ($app) => new QuietSession($app->make(SessionManager::class), fn () => $app->make(CacheFactory::class)));
        $this->app->extend(MaintenanceMode::class, fn (MaintenanceMode $mode) => $mode instanceof FileBasedMaintenanceMode ? new StaysClosed : $mode);
        $this->mergeConfigFrom(Forumwright::path('config/forumwright.php'), 'forumwright');
        config(['view.paths' => [...(array) config('view.paths'), Forumwright::path('resources/site')]]); // the site's own error pages win over ours
        // The private folder (backups, attachments) never has a web address, whatever config/filesystems.php or a cached copy says.
        config(['filesystems.disks.local.serve' => false]);
        config(['auth.passwords.'.Opening::BROKER => ['table' => 'opening_tokens', 'expire' => Opening::DAYS * 1440, 'throttle' => 0] + (array) config('auth.passwords.users', ['provider' => 'users'])]);

        Connection::resolverFor('sqlite', fn (mixed $pdo, string $database, string $prefix, array $config): SqliteConnection => new SqliteConnection($pdo, $database, $prefix, $config));
        // An authenticator's code counts for the half minute it's shown and the one before and after, wherever one is asked for: the
        // sign-in, the admin's, a change in the settings. Filament's own four minutes each way are seventeen right answers at a time.
        $this->app->resolving(AppAuthentication::class, fn (AppAuthentication $app) => $app->codeWindow(TwoFactor::CODE_STEPS));
        $this->app->scoped('forumwright.thread-lessons', fn (): ArrayObject => new ArrayObject); // Courses::lessonForThread()
        $this->app->scoped(LinkPreviews::class);
        $this->app->scoped(ResumeDesigns::class);
        $this->app->scoped(Embeds::class);
        $this->app->singleton(Places::class);
        $this->app->scoped(Theme::class);
        $this->app->scoped(Mutes::class);
        $this->app->scoped(Reactions::class);
        $this->app->scoped(Connections::class, fn ($app) => new Connections($app['db']->connection(), $app->make(Settings::class), $app->make(Notifier::class)));
        $this->app->singleton(PulseExtras::class);
        $this->app->singleton(Networks::class, function ($app) {
            $networks = new Networks($app);
            $networks->add(BlueskyAnswers::class);

            return $networks;
        });
        $this->app->scoped(Answers::class);
        $this->app->singleton(MessageKinds::class);
        $this->app->singleton(JoinGates::class);
        $this->app->singleton(Payers::class);
        $this->app->singleton(Gifts::class);
        $this->app->singleton(CourseRemoval::class);
        $this->app->singleton(GroupRemoval::class);
        $this->app->scoped(Pro::class);
        $this->app->scoped(Watch::class);
        $this->app->singleton(ServiceWorker::class);
        $this->app->singleton(Settings::class, fn ($app) => new Settings($app['db']->connection()));
        $this->app->singleton(Slots::class, fn ($app) => new Slots($app['view'], $app['log']));
        $this->app->singleton(Names::class);
        $this->app->singleton(Tabs::class);
        $this->app->singleton(Bands::class);
        $this->app->singleton(Kinds::class);
        $this->app->singleton(Taken::class);
        $this->app->singleton(AdminRegistry::class);
        $this->app->singleton(MailSetup::class);
        $this->app->scoped(Faces::class);
        $this->app->singleton(PersonalData::class);
        WhenMade::tell($this->app, PersonalData::class, fn (PersonalData $d) => $this->app->make(Remembered::class)->sayFor($d));
        $this->app->extend(Markdown::class, fn (Markdown $m, $app) => new ReadableText($app->make('view'), ['paths' => [...(array) $app['config']->get('mail.markdown.paths', []), Forumwright::path('resources/views/mail-parts')]] + (array) $app['config']->get('mail.markdown', []))); // a site's own templates come first
        $this->app->singleton(Delivery::class, fn ($app) => new Delivery($app['db']->connection(), $app->make(Settings::class), $app->make(Repository::class)));
        $this->app->extend('mail.manager', fn ($manager, $app) => new Mailers($app));
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(AuditLog::class, fn ($app) => new AuditLog($app['db']->connection()));
        $this->app->singleton(AccessResolver::class, fn ($app) => new AccessResolver($app['db']->connection(), $app->make(PermissionRegistry::class)));
        $this->app->singleton(StaffOnly::class, fn (Application $app) => (new StaffOnly($app->make('db.connection')))->add('tag', array_values(TagPermissions::CHOICES))->add('kb_section', ['forum.view']));
        $this->app->singleton(RoleEditor::class);
        $this->app->singleton(BlockRegistry::class);
        $this->app->scoped(Pictures::class);
        $this->app->singleton(Epoch::class);
        $this->app->scoped(Renderer::class);
        $this->app->scoped(Pages::class);
        $this->app->scoped(Door::class);
        $this->app->singleton(Openings::class);
        $this->app->singleton(PublicFiles::class, function () {
            $files = new PublicFiles;
            foreach (['users' => 'avatar_path', 'groups' => 'banner_path', 'courses' => 'cover_path', 'dossier_entries' => 'image_path'] as $table => $column) {
                $files->add($table, $column);
            }
            $files->add('users', 'banner_path');
            $files->add('page_pictures', 'path', fn (object $p): array => array_map(fn (string $w): string => '-'.$w.'.'.$p->ext, explode(',', (string) $p->widths)));

            return $files;
        });
        $this->app->singleton(TrustLevels::class);
        $this->app->singleton(Approvals::class);
        $this->app->singleton(GroupAccess::class);
        $this->app->scoped(GroupNames::class);
        $this->app->singleton(TagAccess::class);
        $this->app->singleton(Articles::class);
        $this->app->bind(ArticleSource::class, ArticleSearch::class);
        $this->app->singleton(PostAccess::class);
        $this->app->singleton(Follows::class, fn ($app) => new Follows($app['db']->connection(), $app->make(Notifier::class)));
        $this->app->singleton(Notifier::class, fn ($app) => new Notifier($app['db']->connection(), $app->make(PostAccess::class), $app->make(Live::class)));
        $this->app->singleton(ExtensionManager::class, fn ($app) => new ExtensionManager(
            $app,
            $app->make(Settings::class),
            $app['log'],
            (string) $app['config']->get('forumwright.extensions_path'),
            $app->basePath('vendor/composer/installed.json'),
            $app->bootstrapPath('cache/forumwright-extensions.php'),
        ));

        // A fresh copy: an app key, file sessions, and nothing that needs the database until the installer is done.
        if (Installer::installing()) {
            Installer::prepare();

            return;
        }
        $extensions = $this->app->make(ExtensionManager::class);
        if ($this->safeModeRequested()) {
            $extensions->enterSafeMode();
        }
        $extensions->prepareFor($this->app->bound('request') ? $this->app->make('request') : null);
        $extensions->registerAll();
    }

    public function boot(): void
    {
        $this->app->scoped(NavigationManager::class, fn () => new Navigation); // here: Filament says what its own is while it registers
        if ($this->app->runningInConsole()) {
            $this->commands([Console\BeforeUpdate::class, Console\AfterUpdate::class]);
        } elseif (Release::composer() !== null) {
            Release::publish();
            if (! Installer::installing()) {
                $this->app->make(Kernel::class)->prependMiddleware(WaitForDatabase::class);
            }
        }
        if ($this->app->bound(Kernel::class)) {
            $this->app->make(Kernel::class)->prependMiddleware(SafeHeaders::class); // around everything, the setup and every error too
        }
        // The longest article we take (ArticleText::MAX) is sent twice while someone writes, up to 18 bytes a character.
        if (is_int($most = config('livewire.payload.max_size'))) {
            config(['livewire.payload.max_size' => max($most, 4 * 1024 * 1024)]);
        }

        if (Installer::installing()) {
            $this->loadMigrationsFrom(Forumwright::path('database/migrations'));
            $this->loadViewsFrom(Forumwright::path('resources/views'), 'forumwright');
            $this->app->make(Kernel::class)->pushMiddleware(Folders::class); // for every route, whoever added it
            Route::middleware(['web', SetupCode::class])->group(function () {
                Route::get('/install', [InstallController::class, 'show'])->name('forumwright.install');
                Route::post('/install/database', [InstallController::class, 'database'])->middleware('throttle:20,1,install-database')->name('forumwright.install.database');
                Route::post('/install/site', [InstallController::class, 'site'])->middleware('throttle:10,1,install-site')->name('forumwright.install.site');
                Route::post('/install/email', [InstallController::class, 'mail'])->middleware('throttle:12,1,install-email')->name('forumwright.install.mail');
                Route::post('/install/finish', [InstallController::class, 'finish'])->middleware('throttle:10,1,install-finish')->name('forumwright.install.finish');
                // No session check here: a browser without cookies has to get as far as the message that says so.
                Route::post('/install/code', fn () => redirect('/install'))->withoutMiddleware(PreventRequestForgery::class)->name('forumwright.install.code');
                Route::fallback(fn () => redirect('/install'));
            });

            return;
        }
        // Livewire's own upload limit has no name, so it would share its count with every other unnamed one (an extension's).
        config(['livewire.temporary_file_upload.middleware' => [...Arr::wrap(config('livewire.temporary_file_upload.middleware') ?: 'throttle:60,1,livewire-upload'), UploadAllowance::class, WholeUploads::class]]);
        // A member begins an upload in a component: what an extension said that component takes is theirs for the next minutes.
        \Livewire\on('call', function (mixed $component, mixed $method): void {
            if ($method === '_startUpload' && is_object($component)) {
                $this->app->make(Taken::class)->begun($component, Auth::user());
            }
        });

        Mail::extend('mailwright', fn (array $config) => new MailwrightTransport((string) ($config['endpoint'] ?? ''), (string) ($config['key'] ?? '')));

        $this->loadMigrationsFrom(Forumwright::path('database/migrations'));
        if (Live::enabled()) {
            // Joining a private live channel (a member's own, a private thread or group): signed in, checked, throttled.
            Broadcast::routes(['middleware' => ['web', 'auth', 'throttle:60,1,live-join']]);
            Live::channels();
        }
        $this->loadViewsFrom(Forumwright::path('resources/views'), 'forumwright');
        // Laravel's own email for passwords and addresses, signed with the community's name. A site's own version still wins.
        if (! is_dir(resource_path('views/vendor/notifications'))) {
            $this->app['view']->prependNamespace('notifications', Forumwright::path('resources/views/mail-parts/notifications'));
        }
        Blade::anonymousComponentPath(Forumwright::path('resources/views/toolkit'), Kit::PREFIX); // <x-fw::button>
        $this->loadTranslationsFrom(Forumwright::path('resources/lang'), 'forumwright');
        if (! $this->app->routesAreCached()) {
            $this->loadRoutesFrom(Forumwright::path('routes/web.php'));
        }
        LastStep::letThrough();
        TryAgainController::letThrough();
        // A change of extensions, step by step: its one-time token is the proof, so no session, CSRF or rate limit (those need
        // tables, and one of the steps can be putting the database back).
        PreventRequestsDuringMaintenance::except(Job::PATH);
        if (is_file(Job::marker())) {
            Job::noteVisitor($this->app->isDownForMaintenance(), $this->app->bound('request') ? $this->app->make('request') : null);
            $this->app->terminating(fn () => $this->app->make(Installs::class)->recover());
        }
        if (! $this->app->routesAreCached()) {
            // An update's last step: the one-time token is the proof, so no session or CSRF (the runner page calls it), and
            // no throttle: that counts in the database, which may be the very thing being put back.
            Route::post(TryAgainController::PATH, TryAgainController::class)->name('forumwright.restore.again');
            Route::post(LastStep::PATH, FinishController::class)->name('forumwright.update.finish');
            Route::post(Job::PATH, NextStep::class)->name('forumwright.extensions.next');
        }

        Livewire::component('forumwright.admin.by-email', ByEmail::class);
        Livewire::component('forumwright.admin.share-picture', SharePicture::class);
        Livewire::component('forumwright.follow-button', Components\FollowButton::class);
        Livewire::component('forumwright.connect-button', Components\ConnectButton::class);
        Livewire::component('forumwright.chat-dock', Components\ChatDock::class);
        Livewire::component('forumwright.profile-settings', Components\ProfileSettings::class);
        Livewire::component('forumwright.dossier-editor', Components\DossierEditor::class);
        Livewire::component('forumwright.notification-settings', Components\NotificationSettings::class);
        Livewire::component('forumwright.time-zone', Components\TimeZone::class);
        Livewire::component('forumwright.profile-actions', Components\ProfileActions::class);
        Livewire::component('forumwright.join-group', Components\Groups\JoinButton::class);
        Livewire::component('forumwright.group-invite', Components\Groups\InvitePeople::class);
        Livewire::component('forumwright.group-invitations', Components\Groups\Invitations::class);
        Livewire::component('forumwright.group-people', Components\Groups\GroupPeople::class);
        Livewire::component('forumwright.post-composer', Components\Groups\PostComposer::class);
        Livewire::component('forumwright.group-delete', Components\Groups\DeleteGroup::class);
        Livewire::component('forumwright.group-manage', Components\Groups\GroupManage::class);

        // Every registered permission is a Gate ability: $user->can('post.links'), @can('post.links', $group).
        // Guests too (the ?User type lets Laravel call it without a signed-in member).
        Gate::before(function (?User $user, string $ability, array $arguments = []) {
            $registry = $this->app->make(PermissionRegistry::class);
            if (! $registry->has($ability)) {
                return null;
            }
            $scope = ($arguments[0] ?? null) instanceof HasPermissionScope ? $arguments[0] : null;

            return $this->app->make(AccessResolver::class)->can($user, $ability, $scope);
        });

        Event::listen(Registered::class, function (Registered $event) {
            $approvals = $this->app->make(Approvals::class);
            if ($event->user instanceof User && $approvals->requiredForNewMembers()) {
                $approvals->hold($event->user, 'site requires approval');
            }
        });

        // A community always keeps an owner who can sign in, whoever suspends and whichever way.
        User::saving(function (User $u): void {
            if ($u->exists && $u->suspended_at !== null && $u->isDirty('suspended_at')) {
                $this->app->make(LastOwner::class)->stays($u);
            }
        });
        User::updated(TellLetIn::confirmed(...));

        // Fewer people can read something now: what the community posted about it on Bluesky may have to come down.
        User::updated(fn (User $u) => app(JoiningAnswers::class)->decided($u));
        User::updated(function (User $u): void {
            if ($u->wasChanged(['fed_share', 'suspended_at', 'anonymized_at'])) {
                RecallPosts::soon();
            }
        });
        Group::updated(function (Group $g): void {
            if ($g->wasChanged('visibility')) {
                RecallPosts::soon();
            }
        });
        Tag::updated(function (Tag $t): void {
            if ($t->wasChanged(['parent_id', 'own_permissions'])) {
                RecallPosts::soon();
            }
        });
        Group::deleted(fn () => RecallPosts::soon());
        Tag::deleted(fn () => RecallPosts::soon());
        // The same moments, and a post taken down or a member gone: built pages draw what they show again.
        $redraw = function (): void {
            $this->app->make(Renderer::class)->forget();
        };
        User::updated(function (User $u) use ($redraw): void {
            if ($u->wasChanged(['suspended_at', 'anonymized_at'])) {
                $redraw();
            }
        });
        Group::updated(function (Group $g) use ($redraw): void {
            if ($g->wasChanged('visibility')) {
                $redraw();
            }
        });
        Tag::updated(function (Tag $t) use ($redraw): void {
            if ($t->wasChanged(['parent_id', 'own_permissions'])) {
                $redraw();
            }
        });
        Post::updated(function (Post $p) use ($redraw): void {
            if (($p->wasChanged('hidden_at') && $p->hidden_at !== null) || $p->wasChanged(['main_tag_id', 'group_id'])) { // moved: maybe to where fewer people may look
                $redraw();
            }
        });
        foreach ([Group::class, Tag::class, Post::class] as $shown) {
            $shown::deleted($redraw);
        }

        // A menu's links keep the name, the address and who may open it: asked again when one of those changes. Without a
        // menu of one's own, or without a link to that kind of thing, nothing is asked.
        foreach (Things::TOLD as $thing => [$kind, $told]) {
            $again = fn () => rescue(fn () => $this->app->make(Menus::class)->refresh($kind)); // the change itself stands
            $thing::updated(fn (Model $m) => $m->wasChanged($told) ? $again() : null);
            $thing::deleted($again);
        }
        Event::listen(RulesChanged::class, fn () => rescue(fn () => $this->app->make(Menus::class)->refresh('tag', 'group', 'section')));

        // A post an article was made from is gone: the article's editor hears about it (no query on a site without articles).
        foreach ([Post::class, Reply::class] as $words) {
            $words::updated(function (Post|Reply $w): void {
                if ($w->wasChanged('hidden_at')) {
                    $this->app->make(Sources::class)->gone($w);
                }
            });
            $words::deleted(fn () => $this->app->make(Sources::class)->purged());
        }
        Event::listen(ExportingAccount::class, HelperPrivacy::class);
        // The AI helper: one setting is read, and nothing else when it's off.
        Event::listen(Announced::class, function (Announced $e): void {
            if ($this->app->make(HelperSetup::class)->on()) {
                rescue(fn () => $this->app->make(Helper::class)->posted($e->subject)); // whatever happens, the post stands
            }
        });
        // An answer goes with what it was made from: at once for a guide or a reply, within ten minutes for the rest (sweep).
        $gone = function (string $type, array $ids): void {
            if ($this->app->make(HelperSetup::class)->userId() !== null) {
                rescue(fn () => $this->app->make(Helper::class)->sources($type, $ids));
            }
        };
        Event::listen(ArticlesChanged::class, fn (ArticlesChanged $e) => $gone(Passage::ARTICLE, $e->ids));
        Reply::updated(fn (Reply $r) => $r->wasChanged('hidden_at') && $r->hidden_at !== null ? $gone(Passage::REPLY, [$r->id]) : null);
        Reply::deleted(fn (Reply $r) => $gone(Passage::REPLY, [$r->id]));

        // Every email, a notification's too: counted, and never to an address that stopped working.
        // A browser that signed in, or set the password from the email, isn't stopped by a stranger's guesses.
        foreach ([Login::class, PasswordReset::class] as $in) {
            Event::listen($in, function (Login|PasswordReset $e): void {
                if ($e->user instanceof User) {
                    Cookie::queue($this->app->make(PasswordGuesses::class)->remember($e->user));
                }
            });
        }
        // When this browser signed in, with "keep me signed in" too: a session from before "Sign out everywhere" is over.
        Event::listen(Login::class, fn () => $this->app->bound('session') ? session([WayIn::SINCE => now()->getTimestamp()]) : null);
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => $e->user instanceof User ? $this->app->make(Receiver::class)->stopAccepting($e->user) : null);
        Event::listen(PasswordReset::class, fn (PasswordReset $e) => $e->user instanceof User ? $this->app->make(SecondStepTries::class)->clear($e->user) : null); // whoever had the old one begins at nothing
        Event::listen(SignedOutElsewhere::class, fn (SignedOutElsewhere $e) => $this->app->make(Receiver::class)->stopAccepting($e->user));
        // Emails and background jobs link to the site's own address, whoever's request they start in.
        $this->app->bind(MailChannel::class, NoticeChannel::class);
        $this->app->make(Bands::class)->listen();
        VerifyEmail::createUrlUsing(fn (User $u): string => SiteAddress::signed('verification.verify', ['id' => $u->getKey(), 'hash' => sha1($u->getEmailForVerification())], now()->addMinutes((int) config('auth.verification.expire', 60))));
        ResetPassword::createUrlUsing(fn (User $u, string $token): string => route('password.reset', ['token' => $token, 'email' => $u->getEmailForPasswordReset()]));
        VerifyEmail::toMailUsing(fn (User $u, string $url): MailMessage => AccountMail::confirm($u, $url));
        ResetPassword::toMailUsing(fn (User $u, string $token): MailMessage => AccountMail::password($u, route('password.reset', ['token' => $token, 'email' => $u->getEmailForPasswordReset()])));
        Event::listen(JobProcessing::class, fn () => SiteAddress::start());
        Event::listen([JobProcessed::class, JobExceptionOccurred::class], fn () => SiteAddress::stop());
        Event::listen(MessageSending::class, fn (MessageSending $e) => $this->app->make(Delivery::class)->sending($e));
        Event::listen(MessageSent::class, fn (MessageSent $e) => $this->app->make(Delivery::class)->sent($e));

        // A job that hid posts is done, or stopped: built pages draw again.
        Event::listen([JobProcessed::class, JobExceptionOccurred::class, JobTimedOut::class], fn () => $this->app->make(Epoch::class)->write());

        // Long-running workers keep singletons between jobs: start each job from fresh roles, rules and settings.
        Event::listen(JobProcessing::class, function (JobProcessing $event) {
            Fresh::start($event->connectionName !== 'sync');
        });

        if ($this->app->runningInConsole()) {
            $this->commands([PromoteTrustLevels::class, PruneSessions::class, MakeOwner::class, Console\OpenDoor::class, ResetAuthenticator::class, Console\ResetLink::class, SendDigests::class, Console\SendOwed::class, ImportFlarum::class, CheckForUpdates::class, Console\Backup::class, Restore::class, Console\CollectMail::class, Console\CheckPersonalData::class, Console\HelperKey::class, Console\CheckLook::class]);
        }
        Event::listen(CommandStarting::class, function (CommandStarting $event) {
            if ($event->command === 'schedule:run') {
                MissedTasks::prepare($this->app->make(Schedule::class));
            }
        });
        // Files replaced by hand: the pages the version before prepared can be newer than the new version's files, and would stay in use.
        Event::listen(CommandFinished::class, function (CommandFinished $event) {
            if ($event->command === 'migrate' && $event->exitCode === 0) {
                Artisan::call('view:clear');
            }
        });
        WhenMade::tell($this->app, Schedule::class, function (Schedule $schedule) {
            // Only after a restore that stopped halfway: the site is closed, so try again from the same backup. No
            // withoutOverlapping (its lock is in the database); the restore has a lock of its own.
            $schedule->command('forumwright:restore --unfinished --force')->everyMinute()->evenInMaintenanceMode()->when(Restore::due(...));
            // Composer's scripts didn't run (--no-scripts, or no rights then): bring the database up to the code.
            $schedule->command('forumwright:after-update')->everyMinute()->evenInMaintenanceMode()->when(fn () => Release::unattended());
            // withoutOverlapping(minutes): a little more than its longest run. A run that was killed keeps the next ones out that long; without a number, for a day.
            $schedule->command('forumwright:trust-levels')->hourly()->withoutOverlapping(55);
            $schedule->command('forumwright:prune-sessions')->daily()->withoutOverlapping(120);
            $schedule->command('forumwright:check-updates')->dailyAt('04:'.str_pad((string) (crc32((string) config('app.url')) % 60), 2, '0', STR_PAD_LEFT))->withoutOverlapping(10);
            $schedule->command('forumwright:mail-owed')->everyMinute()->withoutOverlapping(5)->when(fn () => app(Owed::class)->waits()); // before the digests
            $schedule->command('forumwright:digests')->everyFiveMinutes()->withoutOverlapping(15);
            $schedule->command('forumwright:mail-in')->everyMinute()->withoutOverlapping(10);
            $schedule->call(fn () => app(Receiver::class)->prune())->daily()->name('forumwright-mail-in-prune')->withoutOverlapping(120);
            // Nightly backups at a quiet hour that differs per site, kept for a week (Admin → Backups changes both).
            $schedule->command('forumwright:backup --reason=nightly')->dailyAt('03:'.str_pad((string) (crc32('b'.config('app.url')) % 60), 2, '0', STR_PAD_LEFT))->withoutOverlapping(120);
            $schedule->call(fn () => app(AccountExport::class)->prune())->daily()->name('forumwright-export-prune')->withoutOverlapping(120);
            $schedule->call(fn () => app(Invites::class)->prune())->daily()->name('forumwright-group-invites')->withoutOverlapping(120);
            $schedule->call(fn () => app(JoiningAnswers::class)->prune(microtime(true) + 20))->daily()->name('forumwright-joining-answers')->withoutOverlapping(120);
            $schedule->call(fn () => app(InlineImages::class)->prune())->daily()->name('forumwright-inline-prune')->withoutOverlapping(120);
            $schedule->call(fn () => app(Posting::class)->refreshHot())->hourly()->name('forumwright-hot-rank')->withoutOverlapping(55);
            $schedule->call(fn () => app(Erasures::class)->due())->everyTenMinutes()->name('forumwright-erasures')->withoutOverlapping(5); // erased accounts with something left to remove
            $schedule->call(fn () => app(CourseRemoval::class)->run())->everyMinute()->name('forumwright-course-removal')->withoutOverlapping(5)->when(fn () => CourseRemoval::unfinished()->exists()); // what's left of deleted courses
            $schedule->call(fn () => app(GroupRemoval::class)->run())->everyMinute()->name('forumwright-group-removal')->withoutOverlapping(5)->when(fn () => GroupRemoval::hasWork()); // what's left of deleted groups
            $schedule->call(fn () => app(TagMoves::class)->run())->everyMinute()->name('forumwright-tag-moves')->withoutOverlapping(5)->when(fn () => Tag::query()->whereNotNull('moving_to')->exists()); // discussions leaving a tag that's being deleted
            $schedule->call(fn () => CoreData::emptyDeleted(microtime(true) + 20))->everyTenMinutes()->name('forumwright-deleted-posts')->withoutOverlapping(5)->when(fn () => CoreData::deletedLeft()); // once: what was deleted before titles and pictures went too
            $schedule->call(fn () => app(Pages::class)->tick())->everyMinute()->name('forumwright-pages')->withoutOverlapping(10)->when(fn () => app(Pages::class)->waits()); // a page whose date came
            $schedule->call(fn () => app(Pictures::class)->sweep())->daily()->name('forumwright-page-pictures')->withoutOverlapping(120);
            $schedule->call(fn () => OldLines::run(microtime(true) + 20))->everyMinute()->name('forumwright-audit-old-lines')->withoutOverlapping(5)->when(fn () => OldLines::left()); // once: the log from before it kept whom a line is about
            $schedule->call(fn () => OldCovers::run(microtime(true) + 20))->everyMinute()->name('forumwright-old-covers')->withoutOverlapping(5)->when(fn () => OldCovers::left()); // once: a cover's file said where the photo was taken
            // The dashboard shows whether the scheduler runs, and Forumwright's news.
            $schedule->call(fn () => Cache::forever(SiteOverview::BEAT, time()))->everyMinute()->name('forumwright-beat');
            // Shared hosting (no queue worker): the cron line runs the queue too, a minute at a time.
            if (config('forumwright.cron_queue')) {
                $schedule->command('queue:work --stop-when-empty --max-time=50 --tries=3')->everyMinute()->withoutOverlapping(15)->runInBackground();
            }
            $schedule->call(fn () => app(BlueskyStatus::class)->askAgain())->hourly()->name('forumwright-bluesky-ask')->withoutOverlapping(10);
            $schedule->job(TellMembers::class)->everyFiveMinutes()->name('forumwright-tell-members')->when(fn () => TellMembers::due());
            $schedule->job(NewAddresses::class)->everyFiveMinutes()->name('forumwright-door-files')->when(fn () => app(Settings::class)->get(NewAddresses::KEY) !== null); // the community closed, and some pictures still have their old address
            $schedule->call(fn () => RecallPosts::soon())->hourly()->name('forumwright-bluesky-recall')->withoutOverlapping(5);
            $schedule->call(fn () => app(Installs::class)->recover())->everyMinute()->evenInMaintenanceMode()->name('forumwright-extensions-recover');
            $schedule->call(fn () => app(Watch::class)->look(older: 0))->dailyAt('05:'.str_pad((string) (crc32('x'.config('app.url')) % 60), 2, '0', STR_PAD_LEFT))->name('forumwright-extensions-watch')->withoutOverlapping(10)->when(fn () => Sets::current() !== null);
            $schedule->call(fn () => app(Outsiders::class)->tidy())->hourly()->name('forumwright-outsiders')->withoutOverlapping(10); // people from other networks of whom nothing is left
            $schedule->call(fn () => app(OpenFiles::class)->checkWhenDue())->hourly()->name('forumwright-open-files')->withoutOverlapping(5);
            $schedule->call(fn () => app(News::class)->refresh())->hourly()->name('forumwright-news')->withoutOverlapping(10);
            $schedule->call(fn () => app(Helper::class)->sweep())->everyTenMinutes()->name('forumwright-helper')->withoutOverlapping(10)->when(fn () => app(HelperSetup::class)->userId() !== null);
        });

        // After every address of extensions and of the site itself, so it takes none away.
        $this->app->booted(function (): void {
            if (! $this->app->routesAreCached()) {
                // Filament's two download addresses are for exports and imports of its own kind. Forumwright has none, and no tables for them: nothing is there.
                foreach (['exports.download' => 'exports/{export}/download', 'imports.failed-rows.download' => 'imports/{import}/failed-rows/download'] as $name => $path) {
                    Route::get(config('filament.system_route_prefix', 'filament').'/'.$path, fn () => abort(404))->middleware([Nowhere::class, 'web'])->name('filament.'.$name);
                }
                Route::match(Nowhere::METHODS, '/{nowhere}', fn () => abort(404))->where('nowhere', '.*')->middleware([Nowhere::class, 'web'])->fallback()->name(Nowhere::NAME);
            }
        });
        // The error pages and the sign-in page ask whether somebody may see what's inside. A missing page is said to nobody in
        // particular: when the community is closed, whoever is signed in and let in still gets the page for members.
        ErrorPage::$mayLookInside = fn (?User $me): bool => app(Door::class)->lets($me ?? (Auth::guard('web')->hasUser() && ($known = Auth::guard('web')->user()) instanceof User ? $known : null));
        // A closed community: the lock goes on every address, before anything of it runs.
        Event::listen(RouteMatched::class, [Lock::class, 'hang']);
        $this->app->make(Kernel::class)->addToMiddlewarePriorityBefore(SubstituteBindings::class, Lock::class);
        // Through the HTTP kernel: it resets the router's groups when it starts, so a router-only push is lost.
        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', TouchLastSeen::class);
        // A session from before the password changed ends at its next page, wherever sessions are kept.
        $this->app->make(Kernel::class)->appendMiddlewareToGroup('web', AuthenticateSession::class);
        $this->app->make(Kernel::class)->prependMiddlewareToGroup('web', Hint::class); // for a page of ours on another address. Around the others: they may sign somebody out
        EncryptCookies::except(Hint::NAME); // a page's script looks whether it's there
        AuthenticateSession::redirectUsing(function (Request $request): string {
            $request->session()->flash('status', __('forumwright::members.password_out'));

            return route('login');
        });

        // Lazy loading is an N+1 waiting to happen: an error everywhere but production.
        Model::preventLazyLoading(! $this->app->isProduction());

        if ($this->app->runningInConsole()) {
            $this->publishes([Forumwright::path('config/forumwright.php') => config_path('forumwright.php')], 'forumwright-config');
        }

        if ($this->app->bound(Kernel::class)) {
            $this->app->make(Kernel::class)->pushMiddleware(IndexingHeader::class);
            $this->app->make(Kernel::class)->pushMiddleware(AnswerOwnAddress::class);
        }

        $extensions = $this->app->make(ExtensionManager::class);
        $asked = ! $this->app->runningInConsole() && $this->app->bound('request') && $this->app['request']->query->has('safe-mode');
        if (($extensions->inSafeMode() || $asked) && $this->app->bound(Kernel::class)) {
            $this->app->make(Kernel::class)->pushMiddleware(SafeModeCookie::class);
        }
        $extensions->bootAll();
    }

    /** The key that unlocks ?safe-mode for a browser: derived from APP_KEY, shown in Admin → Extensions. */
    public static function safeModeKey(): string
    {
        return substr(hash_hmac('sha256', 'forumwright-safe-mode', (string) config('app.key')), 0, 20);
    }

    private function safeModeRequested(): bool
    {
        if ($this->app['config']->get('forumwright.safe_mode')) {
            return true;
        }
        if ($this->app->runningInConsole() || ! $this->app->bound('request')) {
            return false;
        }
        $request = $this->app['request'];
        $given = (string) ($request->query('safe-mode') ?? $request->cookies->get(self::SAFE_MODE_COOKIE) ?? '');
        if ($given === 'off') {
            return false;
        }

        return $given !== '' && hash_equals(self::safeModeKey(), $given);
    }
}
