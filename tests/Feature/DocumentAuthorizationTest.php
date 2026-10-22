<?php

namespace Tests\Feature;

use App\Models\Document;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DocumentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private function createDocument(User $owner): Document
    {
        return Document::create([
            'user_id' => $owner->id,
            'original_filename' => 'invoice.pdf',
            'file_path' => 'documents/invoice.pdf',
            'document_type' => 'invoice',
            'status' => 'validated',
        ]);
    }

    public function test_owner_can_view_their_document(): void
    {
        $owner = User::factory()->create();
        $document = $this->createDocument($owner);

        $this->actingAs($owner)
            ->get(route('documents.show', $document))
            ->assertOk();
    }

    public function test_user_cannot_view_another_users_document(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $document = $this->createDocument($owner);

        $this->actingAs($otherUser)
            ->get(route('documents.show', $document))
            ->assertForbidden();
    }
}