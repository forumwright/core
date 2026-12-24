<x-fw::tabs label="Recipe" :items="['ingredients' => 'Ingredients', 'steps' => 'Steps', 'comments' => ['label' => 'Comments', 'count' => 12]]">
    <x-slot:ingredients>One chicken, two lemons, a handful of thyme.</x-slot:ingredients>
    <x-slot:steps>Rub it with lemon, then roast for an hour.</x-slot:steps>
    <x-slot:comments>Maya: made this on Sunday, everyone wanted more.</x-slot:comments>
</x-fw::tabs>
