<x-forumwright::admin.hero :hero="$hero">
    @if ($action?->isVisible())<button type="button" class="fh-do" wire:click="mountAction('{{ $action->getName() }}')" wire:loading.attr="disabled" wire:target="mountAction">{{ $action->getLabel() }}</button>@endif
</x-forumwright::admin.hero>
