<x-forumwright::admin.hero :hero="new \Forumwright\Admin\Hero(
    area: 'content',
    icon: \Forumwright\View\Icons::svg('recipes:pot', 28),
    title: 'Recipes your members share',
    line: 'New ones go live right away. One is waiting for you to look at it.',
    chip: ['wait', 'Needs you'],
    rings: [
        ['v' => \Forumwright\Admin\Hero::short(1284), 't' => 'recipes', 'c' => 'ok'],
        ['v' => 1, 't' => 'to look at', 'c' => 'wait'],
    ],
)">
    <button type="button" class="fh-do">Look at it</button>
</x-forumwright::admin.hero>
