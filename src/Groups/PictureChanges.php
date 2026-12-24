<?php

namespace Forumwright\Groups;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * What the edit form asks of a post's pictures: their order ("12" is one the post has, "new0" the first upload), the ones
 * to take off and the ones to add. Only a wish: PostImages::change() looks at what the post really has.
 */
final readonly class PictureChanges
{
    /**
     * @param  list<string>  $order
     * @param  list<int>  $remove
     * @param  list<UploadedFile>  $added
     */
    public function __construct(public array $order = [], public array $remove = [], public array $added = []) {}

    /** Null when the form didn't have the pictures in it: then they stay as they are. */
    public static function from(Request $request): ?self
    {
        if (! $request->has('pictures')) {
            return null;
        }
        $data = $request->validate([
            'order' => ['array', 'max:50'], 'order.*' => ['string', 'max:20'],
            'remove' => ['array', 'max:50'], 'remove.*' => ['integer'],
            'first' => ['nullable', 'string', 'max:20'], // without JavaScript: this one goes first
            'photos' => ['array', 'max:'.PostImages::MAX_PER_POST],
            'photos.*' => ['image', 'max:12288'],
        ]);
        $first = array_filter([(string) ($data['first'] ?? '')]);

        return new self(
            array_values(array_unique([...$first, ...array_values($data['order'] ?? [])])),
            array_map('intval', array_values($data['remove'] ?? [])),
            array_values($data['photos'] ?? []),
        );
    }
}
