<x-fw::button look="ghost" data-fw-open="delete-recipe">Ask before deleting</x-fw::button>

<x-fw::dialog id="delete-recipe" title="Delete this recipe?">
    Its 12 comments go too. You can undo this for 30 days.
    <x-slot:actions>
        <x-fw::button look="quiet" data-fw-dismiss>Keep it</x-fw::button>
        <x-fw::button look="danger" data-fw-dismiss>Delete</x-fw::button>
    </x-slot:actions>
</x-fw::dialog>
