<x-fw::table label="Recipes" :rows="$recipes" :columns="[
    'title' => 'Recipe',
    'author' => ['label' => 'By', 'cell' => fn ($recipe) => view('forumwright::gallery.author', $recipe)],
    'state' => ['label' => 'State', 'cell' => fn ($recipe) => view('forumwright::gallery.state', $recipe)],
    'views' => ['label' => 'Views', 'number' => true, 'cell' => fn ($recipe) => number_format($recipe['views'])],
]" />
