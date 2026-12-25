<?php

namespace Forumwright\Livewire;

use Illuminate\Validation\ValidationException;
use Livewire\WithFileUploads;

/** Uploads that say what may be wrong when a file never arrives, instead of Livewire's "The avatar failed to upload." */
trait TakesUploads
{
    use WithFileUploads {
        _uploadErrored as private livewireUploadErrored;
    }

    /**
     * Called by Livewire's script. Without errors of its own: larger than PHP takes, a full disk, or the connection.
     *
     * @param  string  $name
     * @param  string|null  $errorsInJson
     * @param  bool  $isMultiple
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple): void
    {
        if ($errorsInJson !== null) {
            $this->livewireUploadErrored($name, $errorsInJson, $isMultiple);
        }
        $this->dispatch('upload:errored', name: $name)->self();
        throw ValidationException::withMessages([$name => __('forumwright::ui.upload_failed')]);
    }
}
