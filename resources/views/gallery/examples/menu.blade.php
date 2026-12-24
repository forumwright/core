<x-fw::menu label="Recipe" :items="[
    ['label' => 'Edit', 'icon' => 'edit', 'href' => '#edit'],
    ['label' => 'Copy link', 'icon' => 'link'],
    ['label' => 'Save for later', 'icon' => 'bookmark'],
    ['label' => 'Delete', 'icon' => 'trash', 'tone' => 'danger', 'wire:click' => 'delete(7)'],
]" />
