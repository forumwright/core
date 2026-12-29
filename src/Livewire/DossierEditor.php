<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Handle;
use Forumwright\Models\Dossier;
use Forumwright\Models\DossierEntry;
use Forumwright\Models\DossierSkill;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Forumwright\Profiles\EntryRules;
use Forumwright\Profiles\ResumeDesigns;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Editing a professional profile (Dossiers): a member's own, or anyone's for staff who look after members
 * (?member=handle). Each part saves on its own; every change is checked on the server, whatever the form sent.
 */
#[Layout('forumwright::layouts.app')]
#[Title('Your professional profile')]
final class DossierEditor extends Component
{
    use TakesUploads;

    #[Url(as: 'member')]
    public string $member = '';

    #[Locked]
    public int $ownerId = 0;

    public string $headline = '';

    public string $current_role = '';

    /** @var list<string> */
    public array $open_to = [];

    /** @var array<string, string> */
    public array $visibility = [];

    /** The entry being added or edited: kind is set when the form is open. */
    public string $formKind = '';

    #[Locked]
    public int $editingId = 0;

    /** @var array<string, mixed> */
    public array $form = [];

    /** @var TemporaryUploadedFile|null */
    public $picture = null;

    public string $skillPick = '';

    public string $skillCustom = '';

    public string $skillCategory = '';

    public int $skillLevel = 70;

    public bool $skillSays = true;

    public string $saved = '';

    public function mount(Dossiers $dossiers): void
    {
        abort_unless($dossiers->enabled(), 404, __('forumwright::dossier.disabled'));
        $viewer = auth()->user();
        abort_unless($viewer instanceof User, 403);
        $owner = $this->member === '' ? $viewer : User::query()->where('handle', Handle::normalize($this->member))->first();
        abort_if($owner === null || $owner->anonymized_at !== null, 404);
        abort_unless($dossiers->canEdit($viewer, $owner), 403);
        $this->ownerId = $owner->id;
        $d = $dossiers->find($owner);
        $this->headline = (string) $d->headline;
        $this->current_role = (string) $d->current_role;
        $this->open_to = $d->open_to ?? [];
        $this->visibility = $dossiers->visibility($d);
    }

    private function owner(): User
    {
        $owner = User::query()->findOrFail($this->ownerId);
        abort_unless(app(Dossiers::class)->canEdit(auth()->user(), $owner), 403);

        return $owner;
    }

    public function saveAbout(Dossiers $dossiers): void
    {
        $owner = $this->owner();
        $this->validate([
            'headline' => ['nullable', 'string', 'max:120'],
            'current_role' => ['nullable', 'string', 'max:120'],
            'open_to' => ['array'],
            'open_to.*' => ['string', Rule::in(array_keys($dossiers->openToOptions()))],
            'visibility' => ['array'],
            'visibility.*' => ['string', Rule::in(Dossiers::VISIBILITY)],
        ]);
        $vis = [];
        foreach (Dossiers::SECTIONS as $s) {
            $vis[$s] = in_array($this->visibility[$s] ?? 'everyone', Dossiers::VISIBILITY, true) ? $this->visibility[$s] : 'everyone';
        }
        Dossier::query()->updateOrCreate(['user_id' => $owner->id], [
            'headline' => trim($this->headline) ?: null,
            'current_role' => trim($this->current_role) ?: null,
            'open_to' => array_values(array_unique($this->open_to)),
            'visibility' => $vis,
        ]);
        $this->saved = 'about';
    }

    public function startAdd(string $kind): void
    {
        abort_unless(in_array($kind, DossierEntry::KINDS, true), 422);
        $this->resetErrorBag();
        $this->formKind = $kind;
        $this->editingId = 0;
        $this->picture = null;
        $this->form = ['title' => '', 'org' => '', 'location' => '', 'starts_month' => '', 'starts_year' => '', 'ends_month' => '', 'ends_year' => '', 'current' => false,
            'description' => '', 'url' => '', 'cefr' => 'B2', 'visibility' => 'everyone'];
    }

    public function edit(int $id): void
    {
        $e = DossierEntry::query()->where('user_id', $this->owner()->id)->findOrFail($id);
        $this->resetErrorBag();
        $this->formKind = $e->kind;
        $this->editingId = $e->id;
        $this->picture = null;
        $this->form = ['title' => $e->title, 'org' => (string) $e->org, 'location' => (string) $e->location,
            'starts_month' => $e->starts_year_only ? '' : (string) $e->starts_on?->format('m'), 'starts_year' => (string) $e->starts_on?->format('Y'),
            'ends_month' => $e->ends_year_only ? '' : (string) $e->ends_on?->format('m'), 'ends_year' => (string) $e->ends_on?->format('Y'),
            'current' => $e->starts_on !== null && $e->ends_on === null, 'description' => (string) $e->description,
            'url' => (string) $e->url, 'cefr' => $e->cefr ?: 'B2', 'visibility' => $e->visibility ?: 'everyone'];
    }

    public function cancel(): void
    {
        $this->formKind = '';
        $this->editingId = 0;
        $this->picture = null;
        $this->resetErrorBag();
    }

    public function saveEntry(Dossiers $dossiers): void
    {
        $owner = $this->owner();
        $kind = $this->formKind;
        abort_unless(in_array($kind, DossierEntry::KINDS, true), 422);
        if ($kind === 'certificate') {
            $this->validate(['picture' => ['nullable', 'image', 'max:4096']]);
        }
        try {
            $attrs = EntryRules::check($kind, ['starts' => $this->date('starts'), 'ends' => empty($this->form['current']) ? $this->date('ends') : null] + $this->form);
        } catch (ValidationException $e) {
            $field = ['starts' => 'starts_year', 'ends' => 'ends_year'];
            throw ValidationException::withMessages(collect($e->errors())->mapWithKeys(fn (array $said, string $name) => ['form.'.($field[$name] ?? $name) => $said])->all());
        }

        $entry = $this->editingId ? DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->findOrFail($this->editingId) : null;
        if ($entry === null && ($has = DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->count()) >= EntryRules::MAX_ENTRIES) {
            throw ValidationException::withMessages(['form.title' => EntryRules::full($kind, $has)]);
        }
        if ($kind === 'certificate' && $this->picture !== null) {
            if ($entry?->image_path) {
                Storage::disk('public')->delete($entry->image_path);
            }
            $attrs['image_path'] = $dossiers->storeImage($owner, $this->picture);
        }
        if ($entry === null) {
            $attrs += ['user_id' => $owner->id,
                'position' => (int) DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->max('position') + 1];
            DossierEntry::query()->create($attrs);
        } else {
            $entry->update($attrs);
        }
        $this->saved = $kind;
        $this->cancel();
    }

    /** "2013-05", "2013", or what isn't a date, for the check to say so. A month alone isn't one. */
    private function date(string $which): ?string
    {
        $part = fn (string $name) => is_string($this->form["{$which}_{$name}"] ?? null) || is_int($this->form["{$which}_{$name}"] ?? null) ? trim((string) $this->form["{$which}_{$name}"]) : '';
        [$year, $month] = [$part('year'), $part('month')];

        return $year === '' && $month === '' ? null : $year.($month === '' ? '' : '-'.$month);
    }

    public function removeEntry(int $id): void
    {
        $e = DossierEntry::query()->where('user_id', $this->owner()->id)->findOrFail($id);
        if ($e->image_path) {
            Storage::disk('public')->delete($e->image_path);
        }
        $e->delete();
    }

    public function move(int $id, int $dir): void
    {
        $owner = $this->owner();
        $e = DossierEntry::query()->where('user_id', $owner->id)->findOrFail($id);
        $this->swap(DossierEntry::query()->where('user_id', $owner->id)->where('kind', $e->kind)->orderBy('position')->orderBy('id')->get(), $e->id, $dir);
    }

    public function addSkill(Dossiers $dossiers): void
    {
        $owner = $this->owner();
        $this->validate(['skillLevel' => ['integer', 'min:0', 'max:100'], 'skillCustom' => ['nullable', 'string', 'max:60'], 'skillCategory' => ['nullable', 'string', 'max:60']]);
        $name = '';
        $category = null;
        if (trim($this->skillCustom) !== '' && $dossiers->customSkills()) {
            $name = trim($this->skillCustom);
            $category = trim($this->skillCategory) ?: null;
        } elseif ($this->skillPick !== '') {
            [$cat, $skill] = array_pad(explode('|', $this->skillPick, 2), 2, '');
            foreach ($dossiers->catalogue() as $row) {
                if ($row['category'] === $cat && in_array($skill, $row['skills'], true)) {
                    [$name, $category] = [$skill, $cat];
                }
            }
        }
        if ($name === '') {
            throw ValidationException::withMessages(['skillPick' => __('forumwright::dossier.not_in_catalogue')]);
        }
        // One that's there already only gets its level, also on a full profile.
        if (($has = DossierSkill::query()->where('user_id', $owner->id)->where('name', '!=', $name)->count()) >= EntryRules::MAX_SKILLS) {
            throw ValidationException::withMessages(['skillPick' => EntryRules::full('skills', $has)]);
        }
        DossierSkill::query()->updateOrCreate(['user_id' => $owner->id, 'name' => $name], [
            'category' => $category, 'level' => $this->skillSays ? $this->skillLevel : null,
            'position' => (int) DossierSkill::query()->where('user_id', $owner->id)->max('position') + 1,
        ]);
        $this->reset('skillPick', 'skillCustom', 'skillCategory');
        $this->saved = 'skills';
    }

    public function setLevel(int $id, ?int $level): void
    {
        DossierSkill::query()->where('user_id', $this->owner()->id)->whereKey($id)->update(['level' => $level === null ? null : max(0, min(100, $level))]);
    }

    public function removeSkill(int $id): void
    {
        DossierSkill::query()->where('user_id', $this->owner()->id)->whereKey($id)->delete();
    }

    public function moveSkill(int $id, int $dir): void
    {
        $this->swap(DossierSkill::query()->where('user_id', $this->owner()->id)->orderBy('position')->orderBy('id')->get(), $id, $dir);
    }

    /** @param iterable<int, DossierEntry|DossierSkill> $rows */
    private function swap(iterable $rows, int $id, int $dir): void
    {
        $rows = collect($rows)->values();
        $i = $rows->search(fn ($r) => $r->id === $id);
        $j = $i === false ? false : $i + ($dir < 0 ? -1 : 1);
        if ($i === false || $j < 0 || $j >= $rows->count()) {
            return;
        }
        $rows->each(fn ($r, $n) => $r->position = $n);
        [$rows[$i]->position, $rows[$j]->position] = [$rows[$j]->position, $rows[$i]->position];
        $rows->each(fn ($r) => $r->isDirty('position') && $r->save());
    }

    public function render(Dossiers $dossiers): View
    {
        $owner = $this->owner();
        $entries = DossierEntry::query()->where('user_id', $owner->id)->orderBy('position')->orderBy('id')->get()->groupBy('kind');

        return view('forumwright::livewire.dossier-editor', [
            'owner' => $owner,
            'isSelf' => auth()->id() === $owner->id,
            'readsResumes' => auth()->id() === $owner->id && $dossiers->canReadResumes($owner),
            'makesResumes' => $makes = auth()->id() === $owner->id && $dossiers->canMakeResumes($owner),
            'earned' => $makes && app(ResumeDesigns::class)->hasEarned($owner),
            'work' => Dossiers::newestFirst($entries['work'] ?? collect()),
            'education' => Dossiers::newestFirst($entries['education'] ?? collect()),
            'certificates' => $entries['certificate'] ?? collect(),
            'languages' => $entries['language'] ?? collect(),
            'links' => $entries['link'] ?? collect(),
            'skills' => DossierSkill::query()->where('user_id', $owner->id)->orderBy('position')->orderBy('id')->get(),
            'openOptions' => $dossiers->openToOptions(),
            'catalogue' => $dossiers->catalogue(),
            'customSkills' => $dossiers->customSkills(),
        ]);
    }
}
