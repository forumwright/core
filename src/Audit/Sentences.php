<?php

namespace Forumwright\Audit;

use Forumwright\Access\Effect;
use Forumwright\Access\ResetSecondStep;
use Forumwright\Members\Zones;
use Forumwright\Moderation\ModQueue;
use Illuminate\Support\Str;

/**
 * What a line of the log says. {by}, {about} and the other names are filled in by Trail, which looks them up now.
 * Nothing about the site's settings has a value here: some of those pages are only the owner's.
 */
final class Sentences
{
    public const SAY = [
        'member.approve' => '{by} approved {about}.',
        'member.waits_again' => '{about} took the money back within a day of being let in for it, and waits for approval again.',
        'member.paid' => '{about} was let in, because they bought something.',
        'member.held' => '{about} has to be approved first.',
        'member.role_give' => '{by} gave {about} the {=role} role.',
        'member.role_take' => '{by} took the {=role} role from {about}.',
        'member.trust' => '{by} set the trust level of {about} to {=level}.',
        'member.suspend' => '{by} suspended {about}.',
        'member.unsuspend' => '{by} lifted the suspension of {about}.',
        'member.confirm_email' => '{by} marked the email address of {about} as confirmed.',
        'member.note' => '{by} wrote a note about {about}.',
        'member.email_again' => '{by} had emails to {about} started again.',
        'member.email_change' => '{by} changed the email address of {about}.',
        'member.sign_out' => '{by} signed {about} out everywhere.',
        'member.delete' => '{by} erased the account of {about}.',
        'member.handle_release' => '{by} freed up the handle of an erased account or the address of a deleted group.',
        'member.answers_delete' => '{by} deleted what {about} answered when joining.',
        'member.label_add' => '{by} gave {about} the label {=label}.',
        'member.label_remove' => '{by} took the label {=label} from {about}.',
        'member.connection_set' => '{by} connected {about} with {with} as {=label}.',
        'member.connection_remove' => '{by} removed the connection between {about} and {with}.',
        'member.payments_ended' => '{by} ended the subscriptions of {about}.',
        'user.authenticator_reset' => '{by} reset the two-factor sign-in of {about}.',
        'user.two_factor_on' => '{by} turned on two-factor sign-in.',
        'user.two_factor_off' => '{by} turned off two-factor sign-in.',
        'user.two_factor_move' => '{by} moved two-factor sign-in to a new phone.',
        'user.two_factor_codes' => '{by} made new recovery codes.',
        'user.two_factor_app' => '{by} added an authenticator app.',
        'user.two_factor_app_off' => '{by} removed their authenticator app.',
        'user.two_factor_passkey' => '{by} added a passkey.',
        'user.two_factor_passkey_off' => '{by} removed a passkey.',
        'user.passkey_refused' => 'The site refused a passkey of {about}.',
        'password.reset_link' => '{by} made a password reset link for {about}.',
        'outsider.block' => '{by} blocked {about}, who is on another network.',
        'outsider.unblock' => '{by} unblocked {about}, who is on another network.',
        'outsider.remove_all' => '{by} removed everything {about} sent from another network.',

        'role.granted' => '{by} gave {about} the {=role} role.',
        'role.create' => '{by} made the role {=name}.',
        'role.update' => '{by} changed the role {=name}.',
        'role.delete' => '{by} deleted the role {=name}.',
        'role.move' => '{by} moved the role {role} {direction} in the list.',
        'role.permission' => '{by} changed “{permission}” for {role}{in}.',

        'content.edit' => '{by} edited {thing}.',
        'content.hide' => '{by} hid {thing}.',
        'content.unhide' => '{by} made {thing} visible again.',
        'content.purge' => '{by} deleted {thing} for good.',
        'post.pin' => '{by} pinned {thing}.',
        'post.unpin' => '{by} unpinned {thing}.',
        'post.lock' => '{by} locked {thing}.',
        'post.unlock' => '{by} unlocked {thing}.',
        'discussion.move' => '{by} moved {thing} from {from} to {to}.',
        'mod.held' => 'The spam check held {thing} for review.',
        'mod.keep' => '{by} kept {thing}.',
        'mod.remove' => '{by} removed {thing}.',
        'mod.spam' => '{by} removed {thing} as spam.',
        'report.resolved' => '{by} closed a report about {thing}.',
        'report.dismissed' => '{by} dismissed a report about {thing}.',
        'message.delete' => '{by} deleted a private message from {about}.',

        'tag.permissions' => '{by} changed who can use the tag {place}.',
        'tag.delete' => '{by} deleted the tag {=name}.',
        'tag.deleted' => 'The tag {=name} is gone: everything in it has moved.',
        'group.create' => '{by} started the group {place}.',
        'group.delete' => '{by} deleted the group “{=name}”.',
        'group.update' => '{by} changed the group {place}.',
        'group.invite' => '{by} invited {about} to the group {place}.',
        'group.invite_back' => '{by} took back the invitation of {about} to the group {place}.',
        'group.link_on' => '{by} made an invitation link for the group {place}.',
        'group.link_change' => '{by} changed until when, or for how many, the invitation link of the group {place} works.',
        'group.link_off' => '{by} switched off the invitation link of the group {place}.',
        'group.members_invite' => '{by} let every member of the group {place} invite others.',
        'group.members_invite_off' => '{by} left inviting to those who run the group {place}.',
        'group.approve' => '{by} let {about} into the group {place}.',
        'group.role' => '{by} made {about} {grouprole} of the group {place}.',
        'group.decline' => '{by} turned down {about}, who asked to join the group {place}.',
        'group.remove' => '{by} removed {about} from the group {place}.',
        'group.allow_again' => '{by} allowed {about} to join the group {place} again.',
        'group.subscriptions_ended' => '{by} ended {#count} running subscriptions to the group {place}.',
        'course.create' => '{by} made the course {place}.',
        'course.publish' => '{by} published the course {place}.',
        'course.unpublish' => '{by} took the course {place} offline.',
        'course.access_given' => '{by} gave {about} access to the course {place}.',
        'course.access_removed' => '{by} ended the access of {about} to the course {place}.',
        'course.access_imported' => '{by} gave imported members access to the course {place}.',

        'course.access_restored' => '{by} gave {about} back their access to the course {place}.',
        'course.instructor_added' => '{by} made {about} an instructor of the course {place}.',
        'course.instructor_removed' => '{by} removed {about} as an instructor of the course {place}.',
        'course.delete' => '{by} deleted the course {=title}.',
        'course.title_removed' => '{by} had the title of a deleted course removed.',
        'course.included_with_group' => '{by} included the course {place} with the group {togroup}.',

        'kb.section_add' => '{by} made the section {place}.',
        'kb.section_edit' => '{by} changed the section {place}.',
        'kb.section_delete' => '{by} deleted the section {=name}.',
        'kb.publish' => '{by} published the article {place}.',
        'kb.confirm' => '{by} checked that the article {place} is still right.',
        'kb.take_down' => '{by} took the article {place} offline.',
        'kb.delete' => '{by} deleted the article {=title}.',

        'site.settings' => '{by} changed the site’s settings.',
        'site.joining' => '{by} changed who can create an account, or whether new members wait for approval.',
        'site.look' => '{by} changed how the site looks.',
        'site.theme' => '{by} changed the theme.',
        'site.css' => '{by} changed the site’s own CSS.',
        'site.federation_on' => '{by} turned on taking part in the fediverse.',
        'site.federation_off' => '{by} turned off taking part in the fediverse.',
        'site.federation' => '{by} changed the settings for other networks.',
        'site.servers' => '{by} changed which servers the community talks to.',
        'site.reactions' => '{by} changed the reactions.',
        'site.courses' => '{by} changed the settings for courses.',
        'site.profiles' => '{by} changed the settings for professional profiles.',
        'site.highlights_on' => '{by} turned highlights on.',
        'site.highlights_off' => '{by} turned highlights off.',
        'site.license' => '{by} saved a license for Forumwright Pro.',
        'site.license_removed' => '{by} removed the license for Forumwright Pro.',
        'site.cache' => '{by} cleared the cache and brought the database up to date.',
        'door.members' => '{by} closed the community to visitors.',
        'door.members_delete' => '{by} closed the community to visitors, and asked for the copies on other networks to be deleted.',
        'door.waiting' => '{by} closed the community until it opens.',
        'door.open' => '{by} opened the community to everybody.',
        'door.open_members' => '{by} opened the community for its members.',
        'door.leave_copies' => '{by} decided to leave the copies on other networks after all.',
        'door.show' => '{by} opened “{=title}” to strangers while the community is closed.',
        'door.hide' => '{by} closed “{=title}” to strangers again.',
        'door.early' => '{by} let {about} in before the opening.',
        'door.early_off' => '{by} has {about} wait for the opening like the others.',

        'passkeys.on' => '{by} turned on passkeys for members.',
        'passkeys.off' => '{by} turned off making new passkeys.',
        'joining.on' => '{by} turned on questions for people who join.',
        'joining.off' => '{by} turned off questions for people who join.',
        'joining.change' => '{by} changed the questions for people who join.',

        'mail.in' => '{by} set up the mailbox for replies by email.',
        'mail.replies_on' => '{by} turned replies by email on.',
        'mail.replies_off' => '{by} turned replies by email off.',
        'mail.starts' => '{by} chose the address for starting discussions by email.',
        'mail.starts_on' => '{by} turned starting discussions by email on.',
        'mail.starts_off' => '{by} turned starting discussions by email off.',
        'mail.setup' => '{by} set up how the site sends email.',
        'mail.server_settings' => '{by} went back to the server’s own email settings.',
        'backup.old_key_gone' => '{by} said that the old key for backups is gone.',
        'import.checked' => '{by} checked who can see imported tags.',
        'search.engine' => '{by} connected a search engine.',
        'search.database' => '{by} went back to searching in the database.',
        'search.rebuild' => '{by} had the search index built again.',
        'search.moved' => '{by} said that the search index belongs to this site now.',
        'search.copy' => '{by} said that this site is a copy and lets go of the other one’s search index.',
        'extension.install' => '{by} installed {extensions}.',
        'extension.update' => '{by} updated {extensions}.',
        'extension.remove' => '{by} removed {extensions}.',
        'extension.turn-on' => '{by} turned on {extensions}.',
        'extension.turn-off' => '{by} turned off {extensions}.',
        'extension.undo-last' => '{by} took back the last change to {extensions}.',
        'extension.rebuild' => '{by} had the extensions built again from a backup.',
        'extension.erase-data' => '{by} deleted what was left of {extensions}.',
        'extension.put-back' => '{by} tried to change {extensions}. It didn’t work, and everything was put back.',
        'embeds.never' => '{by} turned off cards from {=site}.',
        'embeds.again' => '{by} allowed cards from {=site} again.',

        'calls.on' => '{by} turned calls on.',
        'calls.off' => '{by} turned calls off.',
        'calls.relay' => '{by} set up the relay for calls.',
        'calls.no_relay' => '{by} removed the relay for calls.',
        'calls.hide_on' => '{by} hid the IP addresses of everyone on calls.',
        'calls.hide_off' => '{by} left it to members whether calls hide their IP address.',

        'menu.live' => '{by} put a new menu live.',
        'page.address' => '{by} gave the page {=title} the address {=address}.',
        'page.address_gone' => '{by} took the page {=title} off its own address.',
        'page.privacy' => '{by} let “Privacy” around the page {=title} lead to {=address}.',
        'page.published' => '{by} published the page {=title}.',
        'page.scheduled' => '{by} set when the page {=title} is published.',
        'page.unscheduled' => '{by} took back the date for the page {=title}.',
        'page.unpublished' => '{by} took the page {=title} offline.',
        'page.deleted' => '{by} deleted the page {=title}.',
        'page.previews_ended' => '{by} made the preview links of the page {=title} stop working.',

        'payments.connect' => '{by} connected Stripe.',
        'payments.disconnect' => '{by} disconnected Stripe.',
        'payments.webhook' => '{by} let the site look after its webhook at Stripe.',
        'payments.seen' => '{by} looked at a payment that belonged to nobody.',
        'payments.copy' => '{by} said that this site is a copy and let go of its Stripe key.',
        'payments.moved' => '{by} said that this site has moved and keeps its payments.',
        'payments.end_everyone' => '{by} ended everyone’s subscriptions.',
        'payments.account_closed' => '{by} said that the old Stripe account is closed.',
        'payments.refunds_go_on' => '{by} let refunds go on.',
        'payments.tax_on' => '{by} turned taxes on.',
        'payments.tax_off' => '{by} turned taxes off.',
        'product.create' => '{by} made a product.',
        'product.change' => '{by} changed the product {=name}.',
        'product.open' => '{by} put the product {=name} up for sale.',
        'product.pause' => '{by} paused the sale of the product {=name}.',
        'product.delete' => '{by} deleted the product {=name}.',
        'product.delivered' => '{by} said that the product {=name} is delivered.',
        'product.give_too' => '{by} gave what comes with the product {=name} to those who had bought it before.',
        'product.end_all' => '{by} ended all subscriptions to the product {=name}.',
        'product.refund_all' => '{by} refunded everyone who bought the product {=name}.',
        'purchase.refund' => '{by} refunded a purchase.',
        'purchase.paid_back' => '{by} noted that a purchase was paid back by hand.',
        'purchase.end' => '{by} ended a subscription.',
        'purchase.extra_year' => '{by} gave a buyer a year for free.',
        'purchase.extra_year_back' => '{by} took back a free year.',
        'purchase.is_fine' => '{by} looked at a purchase and said that it’s fine.',
        'purchase.link_sent' => '{by} sent a buyer the link to their purchase.',
        'purchase.link_copied' => '{by} copied the link to a purchase.',
        'purchase.export' => '{by} downloaded a list of buyers.',
        'code.create' => '{by} made the discount code {=code}.',
        'code.on' => '{by} turned the discount code {=code} on.',
        'code.off' => '{by} turned the discount code {=code} off.',

        'helper.on' => '{by} turned the AI helper on.',
        'helper.off' => '{by} turned the AI helper off.',
        'helper.limit' => '{by} changed what the AI helper may spend.',
        'helper.model' => '{by} chose another model for the AI helper.',
        'helper.key_new' => '{by} saved a new key for the AI helper.',
        'helper.key_test' => '{by} tested the AI helper’s key.',
        'helper.key_removed' => '{by} removed the AI helper’s key.',
        'helper.places' => '{by} changed where the AI helper answers.',
        'helper.discussions' => '{by} changed whether the AI helper learns from discussions.',
        'helper.outside' => '{by} changed whether the AI helper answers people on other networks.',
    ];

    /** For lines whose details went when the member was erased. */
    private const BLANK = [
        'member.role_give' => '{by} gave {about} a role.',
        'member.role_take' => '{by} took a role from {about}.',
        'member.trust' => '{by} changed the trust level of {about}.',
        'member.label_add' => '{by} gave {about} a label.',
        'member.label_remove' => '{by} took a label from {about}.',
        'member.connection_set' => '{by} connected {about} with another member.',
        'member.connection_remove' => '{by} removed a connection of {about}.',
        'role.granted' => '{by} gave {about} a role.',
    ];

    private const LEVELS = ['everyone' => 'everyone', 'members' => 'members', 'staff' => 'staff', 'admins' => 'admins only'];

    /** @param array<string, mixed> $d */
    public static function of(string $action, ?string $type, array $d): string
    {
        return match (true) {
            $d === [] && isset(self::BLANK[$action]) => self::BLANK[$action],
            $action === 'role.permission' => match (Effect::tryFrom((string) ($d['effect'] ?? ''))) {
                Effect::Allow => '{by} let {role} “{permission}”{in}.',
                Effect::Never => '{by} set “{permission}” to Never for {role}.',
                Effect::Block => '{by} blocked “{permission}” for {role}{in}.',
                default => '{by} set “{permission}” back to Not set for {role}{in}.',
            },
            $action === 'tag.delete' && isset($d['to_name']) => (int) ($d['discussions'] ?? 0) === 1
                ? '{by} deleted the tag {=name} and moved its one discussion to {=to_name}.' : '{by} deleted the tag {=name} and moved its {#discussions} discussions to {=to_name}.',
            $action === 'group.subscriptions_ended' && (int) ($d['count'] ?? 0) === 1 => '{by} ended one running subscription to the group {place}.',
            $type === 'member' && $action === 'mod.keep' => '{by} approved {about}.',
            $type === 'member' && str_starts_with($action, 'mod.') => '{by} turned {about} down.',
            $type === 'profile' && str_starts_with($action, 'mod.') => '{by} closed a report about the profile of {about}.',
            isset(self::SAY[$action]) => self::SAY[$action],
            default => '{by}: {unknown}.',
        };
    }

    /**
     * The smaller words under it, or null.
     *
     * @param  array<string, mixed>  $d
     */
    public static function more(string $action, array $d): ?string
    {
        $text = fn (string $key): string => is_scalar($d[$key] ?? null) ? trim((string) $d[$key]) : '';
        $quote = fn (string $key): ?string => $text($key) === '' ? null : '“'.$text($key).'”';
        if (! isset(self::SAY[$action])) {
            return self::from($action); // never its details: we don't know what an extension keeps there
        }
        $more = match (true) {
            $action === 'member.approve' => $quote('note'),
            $action === 'member.role_give' => $text('expires_at') === '' ? null : 'Until '.Zones::atSite($text('expires_at'))?->isoFormat('LL'),
            $action === 'member.trust' => empty($d['locked']) ? null : 'Locked: it no longer goes up or down by itself',
            $action === 'member.suspend', $action === 'content.hide' => $quote('reason'),
            $action === 'message.delete', $action === 'purchase.extra_year' => $quote('why'),
            $action === 'user.authenticator_reset' => $text('via') === 'file' ? 'With the file '.ResetSecondStep::FILE.' in the storage folder' : null,
            $action === 'user.passkey_refused' => 'Its counter went backward: it may have been copied',
            $action === 'report.resolved', $action === 'report.dismissed' => $quote('resolution'),
            $action === 'mod.keep' => $quote('note'), // older lines have a reason: whatever the list started at
            str_starts_with($action, 'mod.') => implode(' · ', array_filter([in_array($text('reason'), ModQueue::REASONS, true) ? __('forumwright::moderation.reason_'.$text('reason')) : null, $quote('note')])),
            $action === 'tag.permissions' => isset($d['follows']) ? 'It goes by the tag it’s in' : implode(' · ', array_filter(array_map(
                fn (string $what, string $label): ?string => isset(self::LEVELS[$text($what)]) ? $label.': '.self::LEVELS[$text($what)] : null, ['see', 'start', 'reply'], ['See', 'Start', 'Reply']))),
            $action === 'group.remove' => empty($d['kept_out']) ? null : 'Kept out until someone allows it again',
            str_starts_with($action, 'extension.') => self::versions($d),
            $action === 'page.scheduled' => $text('at') === '' ? null : Zones::atSite($text('at'))?->isoFormat('LLL'),
            $action === 'kb.publish' => $text('version') === '' ? null : 'Version '.$text('version'),
            $action === 'kb.section_add', $action === 'kb.section_edit' => isset(self::LEVELS[$text('read')]) ? 'Can read it: '.self::LEVELS[$text('read')] : null,
            $action === 'course.access_imported' => trans_choice('{1}One member|[0,*]:n members', (int) $text('count'), ['n' => number_format((int) $text('count'))]),
            default => null,
        };

        return $more === '' ? null : $more;
    }

    /**
     * The extensions a change was about: their names and versions, nothing else of what's kept about it.
     *
     * @param  array<string, mixed>  $d
     * @return list<array{name: string, from: string, to: string}>
     */
    public static function extensions(array $d): array
    {
        $text = fn (mixed $v): string => is_scalar($v) ? trim((string) $v) : '';

        return array_values(array_map(fn (array $c): array => ['name' => $text($c['name'] ?? '') ?: 'An extension', 'from' => $text($c['from'] ?? ''), 'to' => $text($c['to'] ?? '')],
            array_filter(is_array($d['changed'] ?? null) ? $d['changed'] : [], is_array(...))));
    }

    /** @param array<string, mixed> $d */
    private static function versions(array $d): string
    {
        $all = self::extensions($d);

        return implode(' · ', array_filter(array_map(fn (array $c): string => trim((count($all) > 1 ? $c['name'].' ' : '').implode(' → ', array_unique(array_filter([$c['from'], $c['to']])))), $all)));
    }

    /** "acme_polls.poll_closed" => "Poll closed" */
    public static function unknown(string $action): string
    {
        return self::words(str_contains($action, '.') ? Str::after($action, '.') : $action);
    }

    private static function from(string $action): ?string
    {
        return str_contains($action, '.') ? 'From “'.self::words(Str::before($action, '.')).'”' : null;
    }

    private static function words(string $name): string
    {
        return Str::ucfirst(Str::lower(trim((string) preg_replace('/[^\pL\pN]+/u', ' ', Str::snake($name, ' ')))));
    }
}
