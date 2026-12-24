<x-fw::button icon="plus" data-fw-open="add-recipe">Add a recipe</x-fw::button>

<x-fw::dialog id="add-recipe" title="Add a recipe">
    <form method="dialog" class="grid gap-4">
        <x-fw::field label="Recipe name" name="new-title"><x-fw::input required /></x-fw::field>
        <x-fw::field label="Cooking time" name="new-minutes" help="In minutes."><x-fw::input inputmode="numeric" /></x-fw::field>
        <x-fw::choice label="Who can see it" name="new-who" value="all" :options="['all' => 'Everyone', 'members' => 'Members only']" />
        <x-fw::button type="submit">Publish</x-fw::button>
    </form>
</x-fw::dialog>
