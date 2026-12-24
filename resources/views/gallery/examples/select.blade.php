<x-fw::field label="Course" name="course">
    <x-fw::select :options="['main' => 'Main course', 'starter' => 'Starter', 'dessert' => 'Dessert']" />
</x-fw::field>

<x-fw::field label="Notes" name="notes" help="Shown under the steps.">
    <x-fw::textarea rows="2" value="Rest it for ten minutes before you carve." />
</x-fw::field>
