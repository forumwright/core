<?php

namespace Forumwright\Livewire;

use Forumwright\Members\Handle;
use Forumwright\Models\Dossier;
use Forumwright\Models\DossierEntry;
use Forumwright\Models\DossierSkill;
use Forumwright\Models\User;
use Forumwright\Profiles\Dossiers;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Editing a professional profile (Dossiers): a member's own, or anyone's for staff who look after members
 * (?member=handle). Each part saves on its own; every change is checked on the server, whatever the form sent.
 */
#[Layout('forumwright::layouts.app')]
#[Title('Your professional profile')]
final class DossierEditor extends Component
{
    use WithFileUploads;

    private const MAX_ENTRIES = 30;

    private const MAX_SKILLS = 40;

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
        $this->form = ['title' => '', 'org' => '', 'location' => '', 'starts_on' => '', 'ends_on' => '', 'current' => false,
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
            'starts_on' => $e->starts_on?->format('Y-m') ?? '', 'ends_on' => $e->ends_on?->format('Y-m') ?? '',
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
        $month = ['nullable', 'date_format:Y-m'];
        $url = ['nullable', 'string', 'max:500', 'regex:~^https?://[^\s]+$~i'];
        $rules = match ($kind) {
            'work', 'education' => ['form.title' => ['required', 'string', 'max:120'], 'form.org' => ['nullable', 'string', 'max:120'],
                'form.location' => ['nullable', 'string', 'max:80'], 'form.starts_on' => ['required', 'date_format:Y-m'], 'form.ends_on' => $month,
                'form.description' => ['nullable', 'string', 'max:1000']],
            'certificate' => ['form.title' => ['required', 'string', 'max:120'], 'form.org' => ['nullable', 'string', 'max:120'],
                'form.starts_on' => $month, 'form.url' => $url, 'picture' => ['nullable', 'image', 'max:4096']],
            'language' => ['form.title' => ['required', 'string', 'max:60'], 'form.cefr' => ['required', Rule::in(Dossiers::CEFR)]],
            default => ['form.url' => ['required', ...array_slice($url, 1)], 'form.title' => ['nullable', 'string', 'max:60'],
                'form.visibility' => ['required', Rule::in(Dossiers::VISIBILITY)]],
        };
        $this->validate($rules, ['form.url.regex' => __('forumwright::dossier.bad_url'), 'form.url.required' => __('forumwright::dossier.bad_url')]);

        $starts = ($this->form['starts_on'] ?? '') !== '' ? Carbon::createFromFormat('Y-m-d', $this->form['starts_on'].'-01') : null;
        $ends = in_array($kind, ['work', 'education'], true) && empty($this->form['current']) && ($this->form['ends_on'] ?? '') !== ''
            ? Carbon::createFromFormat('Y-m-d', $this->form['ends_on'].'-01') : null;
        if ($starts && $ends && $ends->lt($starts)) {
            throw ValidationException::withMessages(['form.ends_on' => __('forumwright::dossier.end_before_start')]);
        }

        $entry = $this->editingId ? DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->findOrFail($this->editingId) : null;
        if ($entry === null && DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->count() >= self::MAX_ENTRIES) {
            throw ValidationException::withMessages(['form.title' => __('forumwright::dossier.limit', ['max' => self::MAX_ENTRIES])]);
        }
        $attrs = [
            'title' => trim((string) ($this->form['title'] ?? '')),
            'org' => in_array($kind, ['work', 'education', 'certificate'], true) ? (trim((string) $this->form['org']) ?: null) : null,
            'location' => in_array($kind, ['work', 'education'], true) ? (trim((string) $this->form['location']) ?: null) : null,
            'starts_on' => in_array($kind, ['work', 'education', 'certificate'], true) ? $starts : null,
            'ends_on' => $ends,
            'description' => in_array($kind, ['work', 'education'], true) ? (trim((string) $this->form['description']) ?: null) : null,
            'url' => in_array($kind, ['certificate', 'link'], true) ? (trim((string) $this->form['url']) ?: null) : null,
            'cefr' => $kind === 'language' ? $this->form['cefr'] : null,
            'visibility' => $kind === 'link' ? $this->form['visibility'] : null,
        ];
        if ($kind === 'certificate' && $this->picture !== null) {
            if ($entry?->image_path) {
                Storage::disk('public')->delete($entry->image_path);
            }
            $attrs['image_path'] = $dossiers->storeImage($owner, $this->picture);
        }
        if ($entry === null) {
            $attrs += ['user_id' => $owner->id, 'kind' => $kind,
                'position' => (int) DossierEntry::query()->where('user_id', $owner->id)->where('kind', $kind)->max('position') + 1];
            DossierEntry::query()->create($attrs);
        } else {
            $entry->update($attrs);
        }
        $this->saved = $kind;
        $this->cancel();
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
        if (DossierSkill::query()->where('user_id', $owner->id)->count() >= self::MAX_SKILLS) {
            throw ValidationException::withMessages(['skillPick' => __('forumwright::dossier.limit', ['max' => self::MAX_SKILLS])]);
        }
        DossierSkill::query()->updateOrCreate(['user_id' => $owner->id, 'name' => $name], [
            'category' => $category, 'level' => $this->skillLevel,
            'position' => (int) DossierSkill::query()->where('user_id', $owner->id)->max('position') + 1,
        ]);
        $this->reset('skillPick', 'skillCustom', 'skillCategory');
        $this->saved = 'skills';
    }

    public function setLevel(int $id, int $level): void
    {
        DossierSkill::query()->where('user_id', $this->owner()->id)->whereKey($id)->update(['level' => max(0, min(100, $level))]);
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
        $order = fn ($c) => $c->sortByDesc(fn (DossierEntry $e) => [$e->ends_on === null ? 1 : 0, $e->ends_on?->getTimestamp() ?? PHP_INT_MAX, $e->starts_on?->getTimestamp() ?? 0])->values();

        return view('forumwright::livewire.dossier-editor', [
            'owner' => $owner,
            'isSelf' => auth()->id() === $owner->id,
            'work' => $order($entries['work'] ?? collect()),
            'education' => $order($entries['education'] ?? collect()),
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
