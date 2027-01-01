<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Courses\Courses;
use Forumwright\Forum\PostAccess;
use Forumwright\Groups\GroupAccess;
use Forumwright\Groups\Posting;
use Forumwright\Http\Controllers\Concerns\ShowsThreads;
use Forumwright\Models\Group;
use Forumwright\Models\Post;
use Forumwright\Models\PostImage;
use Forumwright\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A thread (or a short post) in a group, with its replies, two levels deep, and the plain-form actions on it. */
final class PostController extends Controller
{
    use ShowsThreads;

    public function show(Request $request, Group $group, string $post, PostAccess $access, GroupAccess $groups): View|RedirectResponse
    {
        $p = $this->find($group, (int) strtok($post, '-'));
        // A lesson's questions are read on the lesson.
        $asks = $request->user() instanceof User ? $request->user() : null;
        if ($group->course_id !== null && $access->canView($asks, $p) && ($lesson = $p->courseLesson()) !== null && $lesson->course !== null) {
            abort_unless(app(Courses::class)->threadOpens($asks, $p), 404); // the lesson's address has its title, and it may be a draft again

            return redirect()->to($lesson->url($lesson->course).'#questions');
        }
        $p->load(['author:id,handle,display_name,avatar_path,trust_level,created_at', 'images']);
        $viewer = $request->user() instanceof User ? $request->user() : null;

        return $this->threadPage($request, $p, $access, ['group' => $group, 'isPublic' => $groups->canView(null, $group), 'isMember' => $groups->isMember($viewer, $group)]);
    }

    public function reply(Request $request, Group $group, int $post, Posting $posting): RedirectResponse
    {
        return $this->replyTo($request, $this->find($group, $post), $posting);
    }

    public function act(Request $request, Group $group, int $post, Posting $posting): RedirectResponse
    {
        return $this->actOn($request, $this->find($group, $post), $posting);
    }

    public function image(Request $request, Group $group, int $image, PostAccess $access, GroupAccess $groups): StreamedResponse
    {
        $img = PostImage::query()->findOrFail($image);

        return $this->picture($request, $this->find($group, $img->post_id), $img, $access, ! $groups->canView(null, $group));
    }

    /** The post, only in the group the address names. */
    private function find(Group $group, int $id): Post
    {
        $p = Post::query()->where('group_id', $group->id)->findOrFail($id);
        $p->setRelation('group', $group);

        return $p;
    }
}
