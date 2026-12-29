<?php

namespace Forumwright\Admin\Resources\Reports;

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Forumwright\Access\AuditLog;
use Forumwright\Admin\Resources\Members\MembersResource;
use Forumwright\Admin\Resources\Reports\Pages\ManageReports;
use Forumwright\Content\RichText;
use Forumwright\Messaging\Messenger;
use Forumwright\Models\Message;
use Forumwright\Models\Post;
use Forumwright\Models\Reply;
use Forumwright\Models\Report;
use Forumwright\Models\User;
use Forumwright\Moderation\ModQueue;
use Illuminate\Database\Eloquent\Builder;

/** Reports from members. A moderator sees the reported post, or the reported message and the few before it, nothing more of the conversation. */
final class ReportsResource extends Resource
{
    protected static ?string $model = Report::class;

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedFlag;

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $modelLabel = 'report';

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        $me = auth()->user();

        return $me instanceof User && ModQueue::reportTypes($me) !== [];
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::open()->count();

        return $n > 0 ? (string) $n : null;
    }

    /** @return Builder<Report> the open ones this moderator may see */
    public static function open(): Builder
    {
        return Report::query()->where('status', 'open')->tap(app(ModQueue::class)->seenBy(self::me()));
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->tap(app(ModQueue::class)->seenBy(self::me()))->with(['reporter:id,handle,display_name', 'subjectUser:id,handle,display_name', 'message:id,conversation_id,user_id,body,attachment_path,deleted_at', 'invite:id,note', 'post:id,title,body,group_id', 'post.group:id,slug', 'reply:id,post_id,body', 'reply.post:id,title,group_id', 'reply.post.group:id,slug']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('reason')->badge()->formatStateUsing(fn (string $state) => __('forumwright::messages.reason_'.$state))
                    ->color(fn (string $state) => $state === 'harassment' ? 'danger' : ($state === 'spam' ? 'warning' : 'gray')),
                TextColumn::make('message_text')->label('Reported')->wrap()->limit(220)
                    ->getStateUsing(fn (Report $r) => match (true) {
                        $r->subject_type === 'user' => 'Their profile (@'.($r->subjectUser->handle ?? '?').')',
                        ($post = $r->reportedPost()) !== null => RichText::plain($post->body) ?: ($post instanceof Post ? (string) $post->title : '[picture]'),
                        in_array($r->subject_type, ['post', 'reply'], true) => 'The '.$r->subject_type.' is gone.',
                        $r->subject_type === 'invite' => $r->reportedInvite()->note ?? 'The words in the invitation are gone.',
                        ($message = $r->reportedMessage()) === null => 'The message is gone.',
                        $message->deleted_at !== null => 'Message deleted',
                        $message->body === '' => '[picture]',
                        default => $message->body,
                    })
                    ->description(fn (Report $r) => $r->note ? 'Note: '.$r->note : null),
                TextColumn::make('subjectUser.display_name')->label('Member reported')->description(fn (Report $r) => $r->subjectUser ? '@'.$r->subjectUser->handle : null),
                TextColumn::make('reporter.display_name')->label('Reported by'),
                TextColumn::make('status')->badge()->color(fn (string $state) => $state === 'open' ? 'danger' : 'success'),
                TextColumn::make('created_at')->label('When')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['open' => 'Open', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed'])->default('open'),
            ])
            ->recordActions([
                Action::make('delete_message')->label('Delete message')->icon(Heroicon::OutlinedTrash)->color('danger')
                    ->visible(fn (Report $r) => $r->status === 'open' && $r->subject_type === 'message')
                    ->schema([TextInput::make('why')->label('Why (kept in the log)')->required()->maxLength(255)])
                    ->action(function (Report $r, array $data) {
                        $message = $r->subject_type === 'message' ? Message::query()->find($r->subject_id) : null;
                        if ($message) {
                            app(Messenger::class)->moderatorDelete(self::me(), $message, (string) $data['why']);
                        }
                        self::close($r, 'resolved', 'Message deleted: '.$data['why']);
                        Notification::make()->title('Message deleted.')->success()->send();
                    }),
                Action::make('open_post')->label(fn (Report $r) => $r->subject_type === 'reply' ? 'Open reply' : 'Open post')->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->visible(fn (Report $r) => self::link($r) !== null)->url(fn (Report $r) => self::link($r), shouldOpenInNewTab: true),
                Action::make('context')->label('See context')->icon(Heroicon::OutlinedChatBubbleLeftRight)
                    ->visible(fn (Report $r) => $r->reportedMessage() !== null)
                    ->modalHeading('The reported message and the ones just before it')
                    ->modalContent(fn (Report $r) => view('forumwright::admin.columns.report-context', ['report' => $r, 'context' => app(Messenger::class)->reportContext($r->reportedMessage() ?? abort(404))]))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Close'),
                Action::make('dismiss')->label('Nothing wrong')->icon(Heroicon::OutlinedCheck)
                    ->visible(fn (Report $r) => $r->status === 'open')->requiresConfirmation()
                    ->action(fn (Report $r) => self::close($r, 'dismissed', 'No action needed')),
                Action::make('member')->label('Open member')->icon(Heroicon::OutlinedUser)
                    ->visible(fn (Report $r) => $r->subject_user_id !== null)
                    ->url(fn (Report $r) => $r->subjectUser ? MembersResource::getUrl('view', ['record' => $r->subjectUser]) : null),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageReports::route('/')];
    }

    public static function canCreate(): bool
    {
        return false;
    }

    private static function link(Report $r): ?string
    {
        $subject = $r->reportedPost();

        return $subject instanceof Reply ? ($subject->post ? $subject->post->url().'#r'.$subject->id : null) : $subject?->url();
    }

    private static function close(Report $report, string $status, string $resolution): void
    {
        $report->forceFill(['status' => $status, 'resolved_by' => self::me()->id, 'resolution' => mb_substr($resolution, 0, 255)])->save();
        app(AuditLog::class)->record(self::me(), 'report.'.$status, 'report', $report->id, ['resolution' => $resolution]);
    }

    private static function me(): User
    {
        $me = auth()->user();
        abort_unless($me instanceof User, 403);

        return $me;
    }
}
