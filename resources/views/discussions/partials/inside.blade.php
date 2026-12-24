{{-- Which tag this one is inside, before its name (that one goes in a bdi too: right to left, the arrow and the order turn round). $tags: the ones this person may see. --}}
@if ($t->parent_id && ($up = $tags->get($t->parent_id)))<span class="font-medium opacity-70"><bdi>{{ $up->name }}</bdi> ›</span> @endif
