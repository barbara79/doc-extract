<?php

namespace App\Policies;

use App\Models\Document;
use App\Models\User;
//check if the user can view and modify only their own documents
class DocumentPolicy
{
    public function view(User $user, Document $document): bool
    {
        return $user->id === $document->user_id;
    }

    public function update(User $user, Document $document): bool
    {
        return $user->id === $document->user_id;
    }

}
