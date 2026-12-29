<div class="grid gap-6">
    <x-forumwright::admin.hero :hero="new \Forumwright\Admin\Hero(area: 'content', icon: \Forumwright\View\Icons::svg('book', 28), title: 'Recipes your members share', line: 'New ones go live right away.',
        chip: ['ok', 'On'], rings: [['v' => 12, 't' => 'on a page', 'c' => 'ok']])" />
    <x-fw::card title="What people see">
        <div class="grid gap-4">
            <x-fw::field label="Recipes on a page" name="per-page" help="From 5 to 50."><x-fw::input value="12" inputmode="numeric" /></x-fw::field>
            <x-fw::switch label="Show photos in the list" name="photos" checked />
        </div>
    </x-fw::card>
    <div><x-fw::button>Save</x-fw::button></div>
</div>
