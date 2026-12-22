<?php

namespace Tests\Feature;

use App\Models\Publication;
use App\Models\PublicationTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeletePublicationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_delete_a_draft(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $publication = Publication::factory()->create(['status' => 'draft']);
        $target = PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => 'facebook', 'status' => 'pending']);

        $this->actingAs($admin)->get(route('composer.edit', $publication))->assertOk()->assertSee('delete-publication');
        $this->actingAs($admin)->delete(route('composer.destroy', $publication))->assertRedirect(route('contents.index'));

        $this->assertModelMissing($publication);
        $this->assertModelMissing($target);
    }

    public function test_published_publication_cannot_be_deleted(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $publication = Publication::factory()->create(['status' => 'published']);
        PublicationTarget::factory()->create(['publication_id' => $publication->id, 'channel' => 'facebook', 'status' => 'published']);

        $this->actingAs($admin)->delete(route('composer.destroy', $publication))->assertRedirect(route('composer.edit', $publication));

        $this->assertModelExists($publication);
    }
}
