<x-fw::tabs label="Recipe" :items="['ingredients' => 'Ingredients', 'steps' => 'Steps', 'comments' => ['label' => 'Comments', 'count' => 12]]">
    <x-slot:ingredients>One chicken, two lemons, a handful of thyme.</x-slot:ingredients>
    <x-slot:steps>Rub it with lemon, then roast for an hour.</x-slot:steps>
    <x-slot:comments>Maya: made this on Sunday, everyone wanted more.</x-slot:comments>
</x-fw::tabs>

<x-fw::tabs label="Kitchen" current="soups" class="mt-6" :items="[
    'starters' => ['label' => 'Starters', 'href' => '#starters'], 'soups' => ['label' => 'Soups', 'href' => '#soups'],
    'salads' => ['label' => 'Salads', 'href' => '#salads'], 'bread' => ['label' => 'Bread and pastry', 'href' => '#bread'],
    'vegetables' => ['label' => 'Vegetables', 'href' => '#vegetables'], 'fish' => ['label' => 'Fish and seafood', 'href' => '#fish'],
    'grill' => ['label' => 'From the grill', 'href' => '#grill'], 'desserts' => ['label' => 'Desserts', 'href' => '#desserts'],
    'drinks' => ['label' => 'Drinks', 'href' => '#drinks', 'count' => 4],
]" />
