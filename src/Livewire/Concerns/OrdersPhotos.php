<?php

namespace Forumwright\Livewire\Concerns;

use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** The photos of a new post, in the order they'll have (resources/js/pictures.js). A photo is known by its temporary name. */
trait OrdersPhotos
{
    /** @var array<int, TemporaryUploadedFile> */
    public array $photos = [];

    public function removePhoto(string $name): void
    {
        $this->photos = array_values(array_filter($this->photos, fn (TemporaryUploadedFile $f) => $f->getFilename() !== $name));
    }

    /** @param array<mixed> $names one that isn't named (it finished uploading meanwhile) stays, after the rest */
    public function sortPhotos(array $names): void
    {
        $place = array_flip(array_filter($names, 'is_string'));
        $this->photos = array_values(collect($this->photos)->sortBy(fn (TemporaryUploadedFile $f) => $place[$f->getFilename()] ?? PHP_INT_MAX)->all());
    }
}
