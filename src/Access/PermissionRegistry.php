<?php

namespace Forumwright\Access;

/**
 * Every permission the site knows, written as a sentence an owner understands. Core registers its own;
 * extensions add theirs with Extend\Permission. A permission nobody registered can't be stored or checked,
 * so a typo fails loudly instead of quietly denying.
 */
final class PermissionRegistry
{
    /** @var array<string, array{key: string, label: string, help: string, section: string, scoped: bool, owner: string}> */
    private array $permissions = [];

    /** @var array<string, int> section => sort order */
    private array $sections = [];

    public function __construct()
    {
        $this->section('Taking part', 10)->section('Their own content', 20)->section('Looking after others', 30)->section('Running the site', 40);

        $this->add('forum.view', 'See groups and threads', 'Private groups still ask for their own membership.', 'Taking part', true);
        $this->add('post.create', 'Start threads and reply', 'Includes reacting and voting.', 'Taking part', true);
        $this->add('post.links', 'Post links', 'Links from new accounts are the most common spam.', 'Taking part', true);
        $this->add('upload.create', 'Upload pictures and files', 'How large a picture may be is fixed: at most 12 MB in a post, 8 MB in a private message.', 'Taking part', true);
        $this->add('message.send', 'Send private messages', 'Members can still turn messages off for themselves.', 'Taking part');
        $this->add('member.follow', 'Follow members', 'Following shows someone’s posts in your home feed.', 'Taking part');
        $this->add('member.connect', 'Connect with members', 'Ask someone to be a friend, colleague or another label from Admin → Connections; they accept or decline.', 'Taking part');
        $this->add('discussion.start', 'Start discussions', 'In the open forum, under the tags they may post in. Replies use “Start threads and reply”.', 'Taking part', true);
        $this->add('group.create', 'Start groups', 'They become the group’s owner and can choose its moderators.', 'Taking part');
        $this->add('course.create', 'Create courses', 'They become the course’s instructor and can add other instructors.', 'Taking part');
        $this->add('post.edit_own', 'Edit and delete their own posts', 'Edits after 24 hours show an “edited” note.', 'Their own content', true);
        $this->add('post.report', 'Report posts to moderators', 'Profiles and private messages can always be reported.', 'Their own content', true);
        $this->add('profile.edit', 'Change their own profile', 'Name, picture, bio and links.', 'Their own content');
        $this->add('resume.use', 'Use a resume', 'Read one into their professional profile, and make one from it. Only for those who may change their own profile.', 'Their own content');
        $this->add('moderate.posts', 'Approve, hide and move posts', 'Every action is logged with who did it and why.', 'Looking after others', true);
        $this->add('moderate.members', 'Approve, warn and suspend members', 'Never anyone at or above their own place in the role list.', 'Looking after others');
        $this->add('pages.manage', 'Build pages', 'The home page, and any other page with Forumwright Pro: write, publish and take down.', 'Running the site');
        $this->add('roles.manage', 'Give and take roles', 'Only roles below their own highest role.', 'Running the site');
        $this->add('kb.write', 'Write articles', 'In the knowledge base: every article in the sections they can read.', 'Running the site');
        $this->add('kb.manage', 'Manage the knowledge base', 'Its sections and settings, what readers said, and deleting articles. They can read every section, also the ones for admins.', 'Running the site');
        $this->add('admin.access', 'Open the admin', 'Admins must use an authenticator app to sign in.', 'Running the site');
        $this->add('settings.manage', 'Change the site’s settings', 'Site, Appearance, tags, extensions, networks and the other settings pages. Backups, Updates, Import and Payments stay with the owner.', 'Running the site');
    }

    public function section(string $name, int $order): self
    {
        $this->sections[$name] = $order;

        return $this;
    }

    /** @param bool $scoped whether it can be changed per place (group), not only site-wide */
    public function add(string $key, string $label, string $help, string $section, bool $scoped = false, string $owner = 'core'): self
    {
        if (! preg_match('/^[a-z][a-z0-9_]*(\.[a-z0-9_]+)+$/', $key)) {
            throw new \InvalidArgumentException("Permission keys look like area.action (lowercase): {$key}");
        }
        $this->permissions[$key] = compact('key', 'label', 'help', 'section', 'scoped', 'owner');
        $this->sections[$section] ??= 100;

        return $this;
    }

    public function has(string $key): bool
    {
        return isset($this->permissions[$key]);
    }

    /** @return array{key: string, label: string, help: string, section: string, scoped: bool, owner: string} */
    public function get(string $key): array
    {
        return $this->permissions[$key] ?? throw new \InvalidArgumentException("Unknown permission {$key}.");
    }

    /** @return array<string, list<array{key: string, label: string, help: string, section: string, scoped: bool, owner: string}>> */
    public function bySection(): array
    {
        $out = [];
        foreach ($this->permissions as $p) {
            $out[$p['section']][] = $p;
        }
        uksort($out, fn ($a, $b) => ($this->sections[$a] ?? 100) <=> ($this->sections[$b] ?? 100));

        return $out;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->permissions);
    }
}
