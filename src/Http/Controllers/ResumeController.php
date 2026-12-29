<?php

namespace Forumwright\Http\Controllers;

use Forumwright\Models\DossierEntry;
use Forumwright\Models\DossierSkill;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Forumwright\Profiles\EntryRules;
use Forumwright\Profiles\ResumeChoices;
use Forumwright\Profiles\ResumeDesigns;
use Forumwright\Profiles\ResumeImport;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;

/**
 * Reading a resume into a professional profile, and making one from it. The member's browser does both (resources/js/resume).
 * A file never comes here: only what they picked from it does, and it's checked like anything somebody types. Nor do the
 * phone number and address for a resume they make: only its design, parts and order do.
 */
final class ResumeController
{
    public function __construct(private readonly Dossiers $dossiers) {}

    public function read(Request $request): View
    {
        $user = $this->member($request);
        $entries = DossierEntry::query()->where('user_id', $user->id)->get(['kind', 'title', 'org', 'starts_on', 'starts_year_only']);

        return view('forumwright::settings.resume-read', ['page' => [
            // What's on their profile already, so that nothing is offered twice.
            'has' => $entries->map(fn (DossierEntry $e) => ['kind' => $e->kind, 'title' => $e->title, 'org' => (string) $e->org, 'from' => (string) $e->starts_on?->format($e->starts_year_only ? 'Y' : 'Y-m')])->all(),
            'skills' => DossierSkill::query()->where('user_id', $user->id)->pluck('name')->all(),
            'listed' => $this->dossiers->customSkills() ? null : array_merge(...array_column($this->dossiers->catalogue(), 'skills'), ...[[]]),
            'most' => ['entries' => EntryRules::MAX_ENTRIES, 'skills' => EntryRules::MAX_SKILLS],
            'add' => route('forumwright.settings.resume.add'),
        ], 'visibility' => $this->dossiers->visibility($this->dossiers->find($user))]);
    }

    public function add(Request $request, ResumeImport $import): JsonResponse
    {
        $user = $this->member($request);
        $list = fn (string $name): array => is_array($request->json($name)) ? $request->json($name) : [];
        $done = $import->add($user, $list('entries'), $list('skills'), $list('visibility'));
        $request->session()->flash('status', trans_choice('forumwright::resume.added', $done['added'], ['count' => $done['added']]));

        return response()->json(['to' => route('forumwright.settings.dossier')]);
    }

    public function make(Request $request, ResumeDesigns $designs): View
    {
        $user = $this->maker($request);
        $dossier = $this->dossiers->find($user);
        $entries = DossierEntry::query()->where('user_id', $user->id)->orderBy('position')->orderBy('id')->get()->groupBy('kind');
        $of = fn (string $kind): Collection => collect($entries->get($kind)?->all() ?? []);
        $native = (string) __('forumwright::resume.native');
        $lines = fn (Collection $list) => $list->map(fn (DossierEntry $e) => ['id' => $e->id, 'title' => $e->title, 'org' => (string) $e->org, 'place' => (string) $e->location,
            'when' => Dossiers::dates($e), 'text' => (string) $e->description, 'url' => $e->url])->values()->all();
        [$earned, $more] = $designs->earnedBy($user);
        $profile = [
            'name' => $user->display_name, 'headline' => (string) $dossier->headline,
            'work' => $lines(Dossiers::newestFirst($of('work'))), 'education' => $lines(Dossiers::newestFirst($of('education'))),
            'earned' => $earned, 'certificates' => $lines($of('certificate')), 'links' => $lines($of('link')),
            'skills' => DossierSkill::query()->where('user_id', $user->id)->orderBy('position')->orderBy('id')->pluck('name')->all(),
            'languages' => $of('language')->map(fn (DossierEntry $e) => ['title' => $e->title, 'level' => $e->cefr === 'native' ? $native : (string) $e->cefr])->values()->all(),
        ];

        return view('forumwright::settings.resume-make', ['page' => [
            'profile' => $profile, 'chosen' => ResumeChoices::clean($dossier->resume ?? []), 'paper' => $this->dossiers->resumePaper(),
            'designs' => $designs->open(), 'colors' => $designs->colors(), 'more' => $more, 'color' => $designs->color(),
            'person' => ['name' => $user->display_name, 'email' => $user->email], 'me' => $user->id, 'save' => route('forumwright.settings.resume.keep'),
        ], 'empty' => $entries->isEmpty() && $profile['skills'] === [] && $profile['earned'] === [], 'reads' => $this->dossiers->canReadResumes($user)]);
    }

    public function keep(Request $request): Response
    {
        $this->dossiers->saveResume($this->maker($request), $request->json()->all());

        return response()->noContent();
    }

    private function member(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->dossiers->canReadResumes($user), 404);

        return $user;
    }

    private function maker(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $this->dossiers->canMakeResumes($user), 404);

        return $user;
    }
}
