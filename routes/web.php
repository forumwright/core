<?php

use Forumwright\Admin\Pages\BackupsAdmin;
use Forumwright\Backup\Backups;
use Forumwright\Federation\Bluesky;
use Forumwright\Federation\BlueskyStatus;
use Forumwright\Here\Connected;
use Forumwright\Here\HereController;
use Forumwright\Http\Controllers\AccountDataController;
use Forumwright\Http\Controllers\AppController;
use Forumwright\Http\Controllers\AuthController;
use Forumwright\Http\Controllers\CourseController;
use Forumwright\Http\Controllers\DiscussionController;
use Forumwright\Http\Controllers\DoorController;
use Forumwright\Http\Controllers\EmailController;
use Forumwright\Http\Controllers\EmbedController;
use Forumwright\Http\Controllers\FederationController;
use Forumwright\Http\Controllers\FirstLookController;
use Forumwright\Http\Controllers\GroupController;
use Forumwright\Http\Controllers\HomeController;
use Forumwright\Http\Controllers\InlineImageController;
use Forumwright\Http\Controllers\InviteController;
use Forumwright\Http\Controllers\KnowledgeController;
use Forumwright\Http\Controllers\LiveController;
use Forumwright\Http\Controllers\MailFaceController;
use Forumwright\Http\Controllers\MailInController;
use Forumwright\Http\Controllers\MailReportController;
use Forumwright\Http\Controllers\MentionController;
use Forumwright\Http\Controllers\MenuPictureController;
use Forumwright\Http\Controllers\MenuWebsiteController;
use Forumwright\Http\Controllers\MessageAttachmentController;
use Forumwright\Http\Controllers\ModerationController;
use Forumwright\Http\Controllers\MuteController;
use Forumwright\Http\Controllers\NetworksController;
use Forumwright\Http\Controllers\NotificationController;
use Forumwright\Http\Controllers\PageController;
use Forumwright\Http\Controllers\PageEditorController;
use Forumwright\Http\Controllers\PasskeyController;
use Forumwright\Http\Controllers\PollController;
use Forumwright\Http\Controllers\PostController;
use Forumwright\Http\Controllers\ProfileController;
use Forumwright\Http\Controllers\ReactionController;
use Forumwright\Http\Controllers\ResumeController;
use Forumwright\Http\Controllers\SearchController;
use Forumwright\Http\Controllers\SeoController;
use Forumwright\Http\Controllers\TimeZoneController;
use Forumwright\Http\Controllers\ToolkitController;
use Forumwright\Http\Controllers\TurnOffController;
use Forumwright\Http\Controllers\TwoFactorController;
use Forumwright\Http\Controllers\UnsubscribeController;
use Forumwright\Http\Controllers\VoteController;
use Forumwright\Http\Controllers\WaitingRepliesController;
use Forumwright\Http\Controllers\WelcomeController;
use Forumwright\Http\Middleware\ActivityPubNegotiation;
use Forumwright\Http\Middleware\FindPage;
use Forumwright\Http\Middleware\OnSiteAddress;
use Forumwright\Http\Middleware\SignedLink;
use Forumwright\Livewire\Auth;
use Forumwright\Livewire\ConnectionRequests;
use Forumwright\Livewire\Courses\CourseBuilder;
use Forumwright\Livewire\Courses\CourseStudents;
use Forumwright\Livewire\Courses\CreateCourse;
use Forumwright\Livewire\Discussions\StartDiscussion;
use Forumwright\Livewire\DossierEditor;
use Forumwright\Livewire\Groups\CreateGroup;
use Forumwright\Livewire\Messages;
use Forumwright\Livewire\NotificationSettings;
use Forumwright\Livewire\ProfileSettings;
use Forumwright\Livewire\WriteArticle;
use Forumwright\Models\User;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Every limit has a name (the third part): Laravel counts all unnamed ones of a member, or of a guest's address, together.
// Routes that share a name share one count on purpose.

// A page of this community on another address, connected by the owner, asks who is signed in here (Here\Connected stands in front). Without
// the "web" group: it starts a session, makes it longer and sets cookies, and all of that would be wrong here. EncryptCookies only reads.
Route::middleware([Connected::class, EncryptCookies::class])->group(function () {
    Route::get('/here', [HereController::class, 'header'])->name('forumwright.here');
    Route::get('/here/notes', [HereController::class, 'notes'])->name('forumwright.here.notes');
    Route::match(['post', 'options'], '/here/do', [HereController::class, 'act'])->name('forumwright.here.act');
});
Route::post('/here/out', [HereController::class, 'leave'])->middleware([Connected::class.':leave', 'web'])->withoutMiddleware(PreventRequestForgery::class)->name('forumwright.here.leave');

// Federation (ActivityPub): no sessions or CSRF (other servers have neither); signatures guard the inboxes.
Route::middleware(['throttle:600,1,federation', OnSiteAddress::class])->group(function () {
    Route::get('/.well-known/webfinger', [FederationController::class, 'webfinger'])->name('forumwright.fed.webfinger');
    Route::get('/.well-known/nodeinfo', [FederationController::class, 'nodeinfoLinks']);
    Route::get('/nodeinfo/2.1', [FederationController::class, 'nodeinfo'])->name('forumwright.fed.nodeinfo');
    Route::get('/ap/site', [FederationController::class, 'site'])->name('forumwright.fed.site');
    Route::get('/ap/users/{id}', [FederationController::class, 'user'])->whereNumber('id')->name('forumwright.fed.user');
    Route::get('/ap/groups/{id}', [FederationController::class, 'group'])->whereNumber('id')->name('forumwright.fed.group');
    Route::get('/ap/notes/{kind}/{id}', [FederationController::class, 'note'])->whereIn('kind', ['p', 'r', 'c', 'a'])->whereNumber('id')->name('forumwright.fed.note');
    Route::get('/ap/users/{id}/followers', fn (int $id) => app(FederationController::class)->followers('user', $id))->whereNumber('id');
    Route::get('/ap/groups/{id}/followers', fn (int $id) => app(FederationController::class)->followers('group', $id))->whereNumber('id');
    Route::get('/ap/users/{id}/outbox', fn (int $id) => app(FederationController::class)->outbox('user', $id))->whereNumber('id');
    Route::get('/ap/groups/{id}/outbox', fn (int $id) => app(FederationController::class)->outbox('group', $id))->whereNumber('id');
    Route::get('/ap/site/followers', fn () => app(FederationController::class)->followers('site', 0));
    Route::get('/ap/site/outbox', fn () => app(FederationController::class)->outbox('site', 0));
    Route::post('/ap/site/inbox', fn (Request $r) => app(FederationController::class)->inbox($r, 'site', 0))->name('forumwright.fed.inbox.site');
    Route::post('/ap/inbox', [FederationController::class, 'inbox'])->name('forumwright.fed.inbox');
    Route::post('/ap/users/{id}/inbox', fn (Request $r, int $id) => app(FederationController::class)->inbox($r, 'user', $id))->whereNumber('id')->name('forumwright.fed.inbox.user');
    Route::post('/ap/groups/{id}/inbox', fn (Request $r, int $id) => app(FederationController::class)->inbox($r, 'group', $id))->whereNumber('id')->name('forumwright.fed.inbox.group');
});

// Bounce and spam reports from the sending service. The token in the address is the proof, so no session or CSRF.
Route::get('/mail/face/{user}', MailFaceController::class)->whereNumber('user')->middleware('throttle:600,1,mail-faces')->name('forumwright.mail.face');
Route::post('/mail/reports/{service}/{token}', MailReportController::class)->whereIn('service', ['postmark', 'mailgun', 'ses', 'mailwright'])->where('token', '[A-Za-z0-9]{40}')->middleware('throttle:1200,1,mail-reports')->name('forumwright.mail.reports');

// Email that came in, handed over by the service. Same proof.
Route::post('/mail/in/{service}/{token}/{as?}', MailInController::class)->whereIn('service', ['postmark', 'mailgun', 'ses', 'mailwright'])->where('token', '[A-Za-z0-9]{40}')->where('as', 'mime')->middleware('throttle:1200,1,mail-in')->name('forumwright.mail.in');

Route::middleware('web')->group(function () {
    Route::get('/', HomeController::class)->name('forumwright.home');
    // The digest's unsubscribe: a signed link (GET shows the page) and the one-click POST mail apps send (RFC 8058).
    Route::get('/notifications/stop/{user}', [NotificationController::class, 'stopDigest'])->middleware(SignedLink::class)->whereNumber('user')->name('forumwright.notifications.stop');
    Route::post('/notifications/stop/{user}', [NotificationController::class, 'stopDigest'])->middleware(SignedLink::class)->whereNumber('user')->withoutMiddleware(PreventRequestForgery::class)->name('forumwright.notifications.stop.now');
    Route::get('/feed', [HomeController::class, 'feed'])->name('forumwright.feed');
    // The same for everyone, and fetched by browsers on their own: no session, so nothing in one is used up.
    Route::get('/manifest.webmanifest', [AppController::class, 'manifest'])->middleware(OnSiteAddress::class)->name('forumwright.manifest')->withoutMiddleware('web');
    Route::get('/sw', [AppController::class, 'worker'])->name('forumwright.sw')->withoutMiddleware('web');
    // The picture shared links show until the admin uploads one (no .png ending: nginx would look for a file).
    // ?v= only busts caches: whatever it says, the current picture is the one drawn and served.
    Route::get('/share-image', [AppController::class, 'shareImage'])->middleware('throttle:60,1,share-image')->name('forumwright.share-image')->withoutMiddleware('web');
    Route::get('/splash/{size}', [AppController::class, 'splash'])->where('size', '\d{3,4}x\d{3,4}(-dark)?')->name('forumwright.splash')->withoutMiddleware('web');
    Route::get('/offline', [AppController::class, 'offline'])->name('forumwright.offline')->withoutMiddleware('web');
    Route::post('/vote/{type}/{id}', [VoteController::class, 'toggle'])->whereIn('type', ['post', 'reply'])->whereNumber('id')->middleware('throttle:120,1,vote')->name('forumwright.vote');
    Route::post('/react/{type}/{id}', [ReactionController::class, 'react'])->whereIn('type', ['post', 'reply'])->whereNumber('id')->middleware('throttle:60,1,react')->name('forumwright.react');
    Route::get('/react/{type}/{id}', [ReactionController::class, 'who'])->whereIn('type', ['post', 'reply'])->whereNumber('id')->middleware('throttle:120,1,reacted')->name('forumwright.reacted');
    Route::get('/react/big', [ReactionController::class, 'big'])->middleware('throttle:60,1,react-big')->name('forumwright.react.big');
    // No rate limit: counting would cost more than answering. It's lighter than any page, and those have none either.
    Route::get('/live', [LiveController::class, 'pulse'])->name('forumwright.live'); // its session: QuietSession
    Route::get('/live/replies', [LiveController::class, 'replies'])->middleware('throttle:60,1,live-replies')->name('forumwright.live.replies');
    Route::get('/lp/{id}/{token}', [InlineImageController::class, 'preview'])->whereNumber('id')->where('token', '[A-Za-z0-9]{24}')->name('forumwright.link-preview');
    Route::get('/i/{id}/{token}', [InlineImageController::class, 'show'])->whereNumber('id')->where('token', '[A-Za-z0-9]{24}')->name('forumwright.inline-image');
    // The owner turns off an extension right on the page it broke (Errors\ErrorPage).
    Route::post('/extensions/{id}/off', TurnOffController::class)->where('id', '[A-Za-z0-9_.\/-]+')->middleware('throttle:20,1,extension-off')->name('forumwright.extensions.off');
    Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1,search')->name('forumwright.search');

    Route::middleware('guest')->group(function () {
        Route::livewire('/login', Auth\Login::class)->name('login');
        Route::post('/login/passkey/ask', [PasskeyController::class, 'ask'])->middleware('throttle:60,1,passkey-ask')->name('forumwright.passkey.ask');
        Route::post('/login/passkey', [PasskeyController::class, 'signIn'])->middleware('throttle:20,1,passkey')->name('forumwright.passkey.sign-in');
        Route::livewire('/register', Auth\Register::class)->name('register');
        Route::livewire('/forgot-password', Auth\ForgotPassword::class)->name('password.request');
        Route::livewire('/reset-password/{token}', Auth\ResetPassword::class)->middleware('throttle:20,1,password-reset')->name('password.reset'); // opening one looks the address up
    });

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/email/verify', [AuthController::class, 'verifyNotice'])->name('verification.notice');
        Route::get('/email/verify/{id}/{hash}', [AuthController::class, 'verify'])
            ->middleware([SignedLink::class, 'throttle:6,1,email-verify'])->name('verification.verify');
        Route::post('/email/verification-notification', [AuthController::class, 'resend'])
            ->middleware('throttle:3,1,email-verify-send')->name('verification.send');
        // Open to people who haven't confirmed yet: a mistyped address is exactly who needs it.
        // Changing the address or the password and erasing the account all ask for the password: one count, so guesses add up.
        Route::get('/settings/email', [EmailController::class, 'show'])->name('forumwright.settings.email');
        Route::post('/settings/email', [EmailController::class, 'store'])->middleware('throttle:6,1,password-check')->name('forumwright.settings.email.store');
        Route::post('/settings/password', [EmailController::class, 'password'])->middleware('throttle:6,1,password-check')->name('forumwright.settings.password.store');
        Route::post('/settings/email/cancel', [EmailController::class, 'cancel'])->name('forumwright.settings.email.cancel');
        Route::post('/settings/email/again', [EmailController::class, 'again'])->middleware('throttle:6,1,settings-email-again')->name('forumwright.settings.email.again');
        Route::get('/settings/email/confirm/{id}/{hash}', [EmailController::class, 'confirm'])->middleware([SignedLink::class, 'throttle:10,1,settings-email-confirm'])->whereNumber('id')->name('forumwright.settings.email.confirm');
        // Each asks for the password too, so it counts with the others that do; the code has a count of its own (TwoFactor).
        Route::get('/settings/two-factor', [TwoFactorController::class, 'show'])->name('forumwright.settings.two-factor');
        Route::post('/settings/two-factor/move', [TwoFactorController::class, 'move'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,two-factor-move'])->name('forumwright.settings.two-factor.move');
        Route::post('/settings/two-factor/new-codes', [TwoFactorController::class, 'newCodes'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,two-factor-codes'])->name('forumwright.settings.two-factor.new-codes');
        Route::post('/settings/two-factor/turn-off', [TwoFactorController::class, 'turnOff'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,two-factor-off'])->name('forumwright.settings.two-factor.turn-off');
        Route::post('/settings/two-factor/turn-on', [TwoFactorController::class, 'turnOn'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,two-factor-on'])->name('forumwright.settings.two-factor.turn-on');
        Route::get('/settings/two-factor/phone', [TwoFactorController::class, 'phone'])->name('forumwright.settings.two-factor.phone');
        Route::post('/settings/two-factor/phone', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1,two-factor-confirm')->name('forumwright.settings.two-factor.confirm');
        Route::post('/settings/two-factor/app/remove', [TwoFactorController::class, 'removeApp'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,two-factor-app-off'])->name('forumwright.settings.two-factor.app-off');
        Route::post('/settings/two-factor/ask', [TwoFactorController::class, 'askPasskey'])->middleware('throttle:20,1,passkey-prove')->name('forumwright.settings.two-factor.ask');
        Route::post('/settings/two-factor/passkeys', [TwoFactorController::class, 'addPasskey'])->middleware(['throttle:6,1,password-check', 'throttle:6,1,passkey-add'])->name('forumwright.settings.two-factor.passkey');
        Route::get('/settings/two-factor/passkeys/new', [TwoFactorController::class, 'newPasskey'])->name('forumwright.settings.two-factor.passkey-new');
        Route::post('/settings/two-factor/passkeys/new', [TwoFactorController::class, 'savePasskey'])->middleware('throttle:10,1,passkey-save')->name('forumwright.settings.two-factor.passkey-save');
        Route::post('/settings/two-factor/passkeys/{passkey}/name', [TwoFactorController::class, 'renamePasskey'])->whereNumber('passkey')->middleware('throttle:20,1,passkey-name')->name('forumwright.settings.two-factor.passkey-name');
        Route::post('/settings/two-factor/passkeys/{passkey}/remove', [TwoFactorController::class, 'removePasskey'])->whereNumber('passkey')->middleware(['throttle:6,1,password-check', 'throttle:6,1,passkey-remove'])->name('forumwright.settings.two-factor.passkey-remove');
        Route::post('/settings/two-factor/cancel', [TwoFactorController::class, 'cancel'])->name('forumwright.settings.two-factor.cancel');
        Route::get('/settings/two-factor/recovery-codes', [TwoFactorController::class, 'saving'])->name('forumwright.settings.two-factor.saving');
        Route::post('/settings/two-factor/saved', [TwoFactorController::class, 'saved'])->name('forumwright.settings.two-factor.saved');
        Route::post('/networks/answer', [NetworksController::class, 'answer'])->middleware('throttle:30,1,networks-answer')->name('forumwright.networks.answer');
        Route::post('/networks/people/{id}', [NetworksController::class, 'person'])->whereNumber('id')->middleware('throttle:60,1,networks-person')->name('forumwright.networks.person');
        Route::get('/replies/waiting', [WaitingRepliesController::class, 'index'])->name('forumwright.replies.waiting');
        Route::post('/replies/accepted', [WaitingRepliesController::class, 'stopAccepting'])->middleware('throttle:30,1,replies-accepted')->name('forumwright.replies.accepted');
        Route::post('/replies/waiting/{id}', [WaitingRepliesController::class, 'decide'])->whereNumber('id')->middleware('throttle:30,1,replies-waiting')->name('forumwright.replies.waiting.decide');
        Route::livewire('/settings/profile', ProfileSettings::class)->middleware('verified')->name('forumwright.settings.profile');
        Route::get('/settings/dossier/read', [ResumeController::class, 'read'])->middleware('verified')->name('forumwright.settings.resume');
        Route::post('/settings/dossier/read', [ResumeController::class, 'add'])->middleware(['verified', 'throttle:6,1,resume-add'])->name('forumwright.settings.resume.add');
        Route::get('/settings/dossier/resume', [ResumeController::class, 'make'])->middleware('verified')->name('forumwright.settings.resume.make');
        Route::post('/settings/dossier/resume', [ResumeController::class, 'keep'])->middleware(['verified', 'throttle:60,1,resume-keep'])->name('forumwright.settings.resume.keep');
        Route::livewire('/settings/dossier', DossierEditor::class)->middleware('verified')->name('forumwright.settings.dossier');
        Route::livewire('/settings/notifications', NotificationSettings::class)->middleware('verified')->name('forumwright.settings.notifications');
        // Where their browser is: nothing on the page waits for it.
        Route::get('/settings/time-zone', [TimeZoneController::class, 'ask'])->middleware('throttle:60,1,settings-time-zone-ask')->name('forumwright.settings.time-zone');
        Route::post('/settings/time-zone', [TimeZoneController::class, 'store'])->middleware('throttle:20,1,settings-time-zone')->name('forumwright.settings.time-zone.store');
        Route::livewire('/connections', ConnectionRequests::class)->middleware('verified')->name('forumwright.connections');
        Route::post('/welcome', WelcomeController::class)->middleware(['verified', 'throttle:30,1,welcome'])->name('forumwright.welcome');
        Route::get('/moderation', [ModerationController::class, 'index'])->name('forumwright.moderation');
        Route::post('/moderation/decide', [ModerationController::class, 'decide'])->middleware('throttle:120,1,moderation')->name('forumwright.moderation.decide');
        Route::post('/settings/bluesky', function (Request $request, Bluesky $bluesky, BlueskyStatus $status) {
            if ($request->boolean('again')) {
                return redirect()->route('forumwright.settings.profile')->with('status', $status->startOver($request->user()) ? __('forumwright::members.bluesky_asked_again') : null);
            }
            $bluesky->set($request->user(), $request->boolean('on'));

            return redirect()->route('forumwright.settings.profile')->with('status', __($request->boolean('on') ? 'forumwright::members.bluesky_started' : 'forumwright::members.bluesky_stopped'));
        })->middleware('throttle:6,1,settings-bluesky')->name('forumwright.settings.bluesky');
        Route::get('/settings/muted', [MuteController::class, 'index'])->name('forumwright.settings.muted');
        Route::post('/mutes', [MuteController::class, 'store'])->middleware('throttle:60,1,mutes')->name('forumwright.mutes.store');
        Route::post('/mutes/remove', [MuteController::class, 'destroy'])->middleware('throttle:60,1,mutes')->name('forumwright.mutes.destroy');
        Route::get('/settings/data', [AccountDataController::class, 'show'])->name('forumwright.settings.data');
        Route::post('/settings/data/export', [AccountDataController::class, 'export'])->middleware('throttle:6,1,data-export')->name('forumwright.settings.data.export');
        Route::get('/settings/data/download', [AccountDataController::class, 'download'])->middleware('throttle:20,1,data-download')->name('forumwright.settings.data.download');
        Route::post('/settings/data/erase', [AccountDataController::class, 'erase'])->middleware('throttle:5,1,password-check')->name('forumwright.settings.data.erase');
        Route::middleware('verified')->group(function () {
            Route::livewire('/messages', Messages::class)->name('forumwright.messages');
            Route::get('/notifications', [NotificationController::class, 'index'])->name('forumwright.notifications');
            Route::get('/notifications/latest', [NotificationController::class, 'latest'])->middleware('throttle:60,1,notifications-latest')->name('forumwright.notifications.latest');
            // The buttons share one count: tidying up a long list is one thing being done.
            Route::middleware('throttle:120,1,notifications')->whereNumber('id')->group(function () {
                Route::post('/notifications/read', [NotificationController::class, 'readAll'])->name('forumwright.notifications.read');
                Route::delete('/notifications', [NotificationController::class, 'destroyAll'])->name('forumwright.notifications.clear');
                Route::post('/notifications/{id}/read', [NotificationController::class, 'read'])->name('forumwright.notifications.read-one');
                Route::post('/notifications/{id}/undo', [NotificationController::class, 'undo'])->name('forumwright.notifications.undo');
                Route::delete('/notifications/{id}', [NotificationController::class, 'destroy'])->name('forumwright.notifications.delete');
            });
            Route::post('/first-look', FirstLookController::class)->middleware('throttle:60,1,first-look')->name('forumwright.first-look');
            Route::post('/uploads/picture', [InlineImageController::class, 'store'])->middleware('throttle:30,1,uploads-picture')->name('forumwright.uploads.picture');
            Route::post('/embeds/look', [EmbedController::class, 'look'])->middleware('throttle:40,1,embeds-look')->name('forumwright.embeds.look');
            Route::post('/embeds/never', [EmbedController::class, 'never'])->middleware('throttle:30,1,embeds-never')->name('forumwright.embeds.never');
            Route::get('/mentions/suggest', [MentionController::class, 'suggest'])->middleware('throttle:120,1,mentions')->name('forumwright.mentions.suggest');
            Route::livewire('/messages/new', Messages::class)->name('forumwright.messages.new');
            Route::livewire('/messages/{conversation}', Messages::class)->whereNumber('conversation')->name('forumwright.messages.show');
            // No file extension in the path: web servers would try to serve it from disk.
            Route::get('/messages/pictures/{message}', MessageAttachmentController::class)->whereNumber('message')->name('forumwright.messages.attachment');
        });
    });

    // One-click unsubscribe from message emails: signed links, no sign-in needed. GET shows a button
    // (mail scanners open links); POST does it (the button, and mail apps' RFC 8058 one-click).
    Route::get('/unsubscribe/messages/{user:id}', [UnsubscribeController::class, 'show'])->middleware(SignedLink::class)->whereNumber('user')->name('forumwright.unsubscribe.messages');
    Route::post('/unsubscribe/messages/{user:id}', [UnsubscribeController::class, 'store'])->middleware(SignedLink::class)->whereNumber('user')->withoutMiddleware(PreventRequestForgery::class)->name('forumwright.unsubscribe.messages.now');

    Route::get('/robots.txt', [SeoController::class, 'robots'])->middleware(OnSiteAddress::class)->name('forumwright.robots');
    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->middleware(OnSiteAddress::class)->name('forumwright.sitemap');
    Route::get('/what-visitors-see', DoorController::class)->middleware('auth')->name('forumwright.door.preview');
    Route::view('/privacy', 'forumwright::legal.privacy')->name('forumwright.privacy');

    // Groups, with search-friendly addresses: /groups/street and /groups/street/12-how-hard-can-i-push-hp5.
    // The number keeps a link working when the title changes; a wrong or old slug 301s to the right one.
    // The open forum: discussions under tags. Short addresses for sharing and search: /d/12-title, /t/support.
    Route::get('/discussions', [DiscussionController::class, 'index'])->name('forumwright.discussions');
    Route::get('/t/{tag}/feed', [DiscussionController::class, 'feed'])->middleware(OnSiteAddress::class)->where('tag', '[a-z0-9-]+')->middleware('throttle:60,1,tag-feed')->name('forumwright.tags.feed');
    Route::get('/t/{tag}', [DiscussionController::class, 'index'])->where('tag', '[a-z0-9-]+')->name('forumwright.tags.show');
    Route::get('/d/pictures/{image}', [DiscussionController::class, 'image'])->whereNumber('image')->name('forumwright.discussions.image');
    Route::get('/d/{post}', [DiscussionController::class, 'show'])->where('post', '[0-9]+(-[a-z0-9-]*)?')->middleware(ActivityPubNegotiation::class)->name('forumwright.discussions.show');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::livewire('/discussions/new', StartDiscussion::class)->name('forumwright.discussions.create');
        Route::post('/d/{post}/replies', [DiscussionController::class, 'reply'])->whereNumber('post')->name('forumwright.discussions.reply');
        Route::post('/d/{post}/act', [DiscussionController::class, 'act'])->whereNumber('post')->name('forumwright.discussions.act');
        Route::post('/polls/{poll}/vote', [PollController::class, 'vote'])->whereNumber('poll')->middleware('throttle:60,1,poll-vote')->name('forumwright.polls.vote');
        Route::post('/polls/{poll}/end', [PollController::class, 'end'])->whereNumber('poll')->name('forumwright.polls.end');
        Route::post('/t/{tag}/follow', [DiscussionController::class, 'follow'])->where('tag', '[a-z0-9-]+')->name('forumwright.tags.follow');
    });
    // Courses: /courses, /courses/film-basics, /courses/film-basics/learn/12-agitation. The builder and the
    // students page are instructors' own (Livewire); no address ends in a file extension (servers would serve it from disk).
    Route::get('/courses', [CourseController::class, 'index'])->name('forumwright.courses');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::livewire('/courses/new', CreateCourse::class)->name('forumwright.courses.create');
        Route::livewire('/courses/{course}/build', CourseBuilder::class)->where('course', '[a-z0-9-]+')->name('forumwright.courses.build');
        Route::livewire('/courses/{course}/students', CourseStudents::class)->where('course', '[a-z0-9-]+')->name('forumwright.courses.students');
        Route::post('/courses/{course}/enroll', [CourseController::class, 'enroll'])->where('course', '[a-z0-9-]+')->middleware('throttle:20,1,course-enroll')->name('forumwright.courses.enroll');
        Route::post('/courses/{course}/lessons/{lesson}/complete', [CourseController::class, 'complete'])->whereNumber('lesson')->middleware('throttle:120,1,course-complete')->name('forumwright.courses.complete');
        Route::post('/courses/{course}/lessons/{lesson}/watched', [CourseController::class, 'watched'])->whereNumber('lesson')->middleware('throttle:120,1,course-watched')->name('forumwright.courses.watched');
        Route::post('/courses/{course}/lessons/{lesson}/questions', [CourseController::class, 'ask'])->whereNumber('lesson')->middleware('throttle:30,1,course-ask')->name('forumwright.courses.ask');
    });
    Route::get('/courses/{course}', [CourseController::class, 'show'])->where('course', '[a-z0-9-]+')->name('forumwright.courses.show');
    Route::get('/courses/{course}/learn/{lesson}', [CourseController::class, 'lesson'])->where(['course' => '[a-z0-9-]+', 'lesson' => '[0-9]+(-[a-z0-9-]*)?'])->name('forumwright.courses.lesson');
    Route::get('/courses/{course}/lessons/{lesson}/video', [CourseController::class, 'video'])->whereNumber('lesson')->middleware('throttle:600,1,course-video')->name('forumwright.courses.video');
    Route::get('/courses/{course}/files/{file}', [CourseController::class, 'file'])->whereNumber('file')->middleware('throttle:60,1,course-file')->name('forumwright.courses.file');

    // Knowledge base: /kb, /kb/email, /kb/42-restore-a-backup. A section's address never starts with a digit.
    Route::get('/kb', [KnowledgeController::class, 'index'])->name('forumwright.kb');
    Route::get('/kb/search', [KnowledgeController::class, 'suggest'])->middleware('throttle:120,1,kb-suggest')->name('forumwright.kb.suggest');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::livewire('/kb/write', WriteArticle::class)->name('forumwright.kb.write');
        Route::livewire('/kb/write/{id}', WriteArticle::class)->whereNumber('id')->name('forumwright.kb.edit');
        Route::post('/kb/{article}/confirm', [KnowledgeController::class, 'confirm'])->whereNumber('article')->name('forumwright.kb.confirm');
    });
    Route::post('/kb/{article}/helpful', [KnowledgeController::class, 'helpful'])->whereNumber('article')->middleware('throttle:30,1,kb-helpful')->name('forumwright.kb.helpful');
    Route::get('/kb/{article}', [KnowledgeController::class, 'show'])->where('article', '[0-9]+(-[a-z0-9-]*)?')->name('forumwright.kb.article');
    Route::get('/kb/{section}', [KnowledgeController::class, 'section'])->where('section', '[a-z][a-z0-9-]*')->name('forumwright.kb.section');

    Route::get('/groups', [GroupController::class, 'index'])->name('forumwright.groups');
    Route::middleware(['auth', 'verified'])->group(function () {
        Route::livewire('/groups/new', CreateGroup::class)->name('forumwright.groups.create');
        Route::post('/groups/{group}/{post}/replies', [PostController::class, 'reply'])->whereNumber('post')->name('forumwright.posts.reply');
        Route::post('/groups/{group}/{post}/act', [PostController::class, 'act'])->whereNumber('post')->name('forumwright.posts.act');
    });
    // A group's link, and the answer to an invitation. Opening one is counted by itself: it's how somebody would guess.
    Route::get('/i/{code}', [InviteController::class, 'show'])->middleware('throttle:30,1,group-invite')->name('forumwright.invite');
    Route::post('/i/{code}', [InviteController::class, 'join'])->middleware(['auth', 'verified', 'throttle:20,1,group-invite-answer'])->name('forumwright.invite.join');
    Route::post('/groups/{group}/invitation', [InviteController::class, 'answer'])->middleware(['auth', 'verified', 'throttle:20,1,group-invite-answer'])->name('forumwright.groups.answer');
    Route::get('/groups/{group}', [GroupController::class, 'show'])->where('group', '[a-z0-9-]+')->name('forumwright.groups.show');
    Route::get('/groups/{group}/pictures/{image}', [PostController::class, 'image'])->whereNumber('image')->name('forumwright.posts.image');
    Route::get('/groups/{group}/{post}', [PostController::class, 'show'])->where('post', '[0-9]+(-[a-z0-9-]*)?')->name('forumwright.posts.show');

    // A backup, for the owner who asked for it: a signed link from Admin → Backups, good for 10 minutes.
    Route::get('/backups/{name}/download', function (string $name, Backups $backups) {
        $me = request()->user();
        abort_unless($me instanceof User && BackupsAdmin::isOwner($me), 403);
        try {
            $path = $backups->path($name);
        } catch (RuntimeException) {
            abort(404);
        }

        return response()->download($path, $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    })->where('name', 'forumwright-[0-9]{8}-[0-9]{6}-[a-z0-9-]+\.zip')->middleware(['auth', 'signed'])->name('forumwright.backups.download');
    Route::get('/toolkit', ToolkitController::class)->middleware('auth')->name('forumwright.toolkit');
    Route::get('/@{handle}', [ProfileController::class, 'show'])->where('handle', '[A-Za-z0-9_]{1,30}')->middleware(ActivityPubNegotiation::class)->name('forumwright.profile');
    Route::get('/@{handle}/followers', [ProfileController::class, 'followers'])->where('handle', '[A-Za-z0-9_]{1,30}')->name('forumwright.profile.followers');
    Route::get('/@{handle}/following', [ProfileController::class, 'following'])->where('handle', '[A-Za-z0-9_]{1,30}')->name('forumwright.profile.following');
    Route::get('/@{handle}/connections/{label?}', [ProfileController::class, 'connections'])->where(['handle' => '[A-Za-z0-9_]{1,30}', 'label' => '[a-z0-9-]{1,40}'])->name('forumwright.profile.connections');

    // The menu builder's picture of the header (Admin → Appearance → Menu).
    Route::get('/admin/appearance/menu/picture', MenuPictureController::class)->middleware(['auth', 'can:settings.manage'])->name('forumwright.menu.picture');
    Route::get('/admin/appearance/menu/website', MenuWebsiteController::class)->middleware(['auth', 'can:settings.manage', 'throttle:30,1,menu-website'])->name('forumwright.menu.website');

    // The page builder: the editor, and a draft's signed preview link.
    // Each limit names its own counter: without a name they'd share one per person, and typing would use up Publish.
    Route::middleware(['auth', 'can:pages.manage'])->controller(PageEditorController::class)->prefix('/pages')->whereNumber(['page', 'version'])->group(function () {
        Route::get('/{page}/edit', 'edit')->name('forumwright.pages.edit');
        Route::get('/{page}/canvas', 'canvas')->name('forumwright.pages.canvas');
        Route::get('/{page}/shelf', 'shelf')->middleware('throttle:60,1,pages-shelf')->name('forumwright.pages.shelf');
        Route::post('/{page}/draw', 'draw')->middleware('throttle:300,1,pages-draw')->name('forumwright.pages.draw');
        Route::put('/{page}', 'save')->middleware('throttle:120,1,pages-save')->name('forumwright.pages.save');
        Route::post('/{page}/editing', 'editing')->name('forumwright.pages.editing');
        Route::post('/{page}/publish', 'publish')->middleware('throttle:30,1,pages-publish')->name('forumwright.pages.publish');
        Route::post('/{page}/end-previews', 'endPreviews')->name('forumwright.pages.end-previews');
        Route::post('/{page}/unschedule', 'unschedule')->name('forumwright.pages.unschedule');
        Route::post('/{page}/unpublish', 'unpublish')->name('forumwright.pages.unpublish');
        Route::post('/{page}/pictures', 'picture')->middleware('throttle:60,1,pages-pictures')->name('forumwright.pages.picture');
        Route::get('/{page}/versions', 'versions')->name('forumwright.pages.versions');
        Route::post('/{page}/versions/{version}/restore', 'restore')->name('forumwright.pages.restore');
        Route::get('/choices/{of}', 'choices')->whereIn('of', ['tag', 'group', 'course', 'member'])->name('forumwright.pages.choices');
    });
    Route::get('/pages/{page}/preview', [PageController::class, 'preview'])->whereNumber('page')->middleware('signed')->name('forumwright.pages.preview');
});

// A built page's address. Last, and only what nothing else answers: FindPage says so before a session starts.
Route::get('/{builtPage}', [PageController::class, 'show'])->where('builtPage', '[a-z0-9][a-z0-9-]{0,79}')->middleware([FindPage::class, 'web'])->fallback()->name('forumwright.pages.show');
