<?php

namespace Tests\Feature;

use App\Models\Comic;
use App\Models\ComicPlaylist;
use App\Models\Shelf;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/cv-api-' . uniqid();
        File::ensureDirectoryExists("$this->dir/pdfs");
        File::ensureDirectoryExists("$this->dir/thumbs");
        config(['comics.base_dir' => "$this->dir/pdfs", 'comics.thumb_dir' => "$this->dir/thumbs"]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function comic(array $attributes = []): Comic
    {
        static $n = 0;
        $n++;
        file_put_contents("$this->dir/pdfs/api_$n.pdf", "%PDF-1.4 fake $n");

        return Comic::create([
            'title' => "Issue $n", 'filename' => "api_$n.pdf", 'path' => "api_$n.pdf", 'is_approved' => true, 'pages_count' => 10, ...$attributes,
        ]);
    }

    private function as(User $user): self
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($user->createToken('phone')->plainTextToken);
    }

    public function test_signing_in_gives_a_token_that_signing_out_ends(): void
    {
        $user = User::factory()->create();
        $this->postJson('/api/v1/session', ['email' => $user->email, 'password' => 'wrong', 'device' => 'phone'])->assertStatus(422)->assertJsonStructure(['message']);
        $token = $this->postJson('/api/v1/session', ['email' => $user->email, 'password' => 'password', 'device' => 'phone'])
            ->assertCreated()->assertJsonPath('user.is_admin', false)->json('token');

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/session')->assertOk()->assertJsonPath('email', $user->email);
        $this->withToken($token)->deleteJson('/api/v1/session')->assertOk();
        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/session')->assertUnauthorized();
    }

    public function test_only_a_token_opens_the_api(): void
    {
        $this->get('/api/v1/home')->assertUnauthorized()->assertJsonStructure(['message']);
        $this->actingAs(User::factory()->create(), 'web');
        $this->getJson('/api/v1/home')->assertUnauthorized();
    }

    public function test_a_new_password_signs_apps_out(): void
    {
        $user = User::factory()->create();
        $user->createToken('phone');
        $user->update(['name' => 'Someone']);
        $this->assertSame(1, $user->tokens()->count());
        $user->update(['password' => 'another-password']);
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_every_reading_page_answers_with_plain_data(): void
    {
        $user = User::factory()->create();
        $shelf = Shelf::create(['name' => 'balarama', 'is_common' => true, 'is_hidden' => false]);
        $comic = $this->comic(['published_date' => '2026-11-21']);
        $comic->shelves()->attach($shelf);
        $hidden = $this->comic(['is_hidden' => true]);
        $this->as($user);

        $this->getJson('/api/v1/home')->assertOk()->assertJsonPath('latest.0.id', $comic->hash_id)->assertJsonPath('today.goal', 15)->assertJsonMissingPath('component');
        $this->getJson('/api/v1/library')->assertOk()->assertJsonPath('comics.data.0.id', $comic->hash_id)->assertJsonPath('comics.total', 1)->assertJsonStructure(['facets', 'shelves', 'categories']);
        $this->getJson('/api/v1/library?more=1&page=1')->assertOk()->assertJsonPath('data.0.id', $comic->hash_id);
        $this->getJson('/api/v1/calendar?month=11&year=2026')->assertOk()->assertJsonPath('comics.0.id', $comic->hash_id);
        $this->getJson('/api/v1/shelves')->assertOk()->assertJsonPath('shelves.0.name', 'Balarama');
        $this->getJson("/api/v1/shelves/$shelf->hash_id")->assertOk()->assertJsonPath('comics.data.0.id', $comic->hash_id);
        $this->getJson('/api/v1/search?q=issue')->assertOk()->assertJsonPath('total', 1);
        $this->getJson("/api/v1/comics/$comic->hash_id")->assertOk()->assertJsonPath('comic.title', $comic->title);
        $this->getJson('/api/v1/random')->assertOk()->assertJsonPath('id', $comic->hash_id);
        $this->getJson('/api/v1/reading-stats')->assertOk()->assertJsonPath('totals.opened', 0);
        $this->get("/api/v1/comics/$comic->hash_id/file")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->getJson("/api/v1/comics/$hidden->hash_id")->assertNotFound();
        $this->getJson("/api/v1/comics/$hidden->hash_id/file")->assertForbidden();
    }

    public function test_reading_bookmarks_and_lists(): void
    {
        $user = User::factory()->create();
        $comic = $this->comic();
        $url = "/api/v1/comics/$comic->hash_id";
        $this->as($user);

        $this->postJson("$url/sync-time", ['page' => 4, 'seconds' => 30])->assertOk();
        $this->getJson('/api/v1/home')->assertJsonPath('continueReading.0.progress.page', 4)->assertJsonPath('today.seconds', 30);
        $this->postJson("$url/read")->assertOk()->assertJson(['finished' => true]);
        $this->postJson("$url/save")->assertOk()->assertJson(['saved' => true]);
        $mark = $this->postJson("$url/bookmarks", ['page_number' => 2, 'note' => 'Here'])->assertOk()->json('bookmark.id');
        $this->deleteJson("$url/bookmarks/$mark")->assertOk();

        $list = $this->postJson('/api/v1/lists', ['name' => 'Trip'])->assertCreated()->json('id');
        $this->postJson("/api/v1/lists/$list/comics", ['comic_id' => $comic->hash_id])->assertOk()->assertJson(['has' => true]);
        $this->postJson("/api/v1/lists/$list/reorder", ['order' => [$comic->hash_id]])->assertOk();
        $this->patchJson("/api/v1/lists/$list", ['name' => 'Train'])->assertOk()->assertJson(['message' => 'List updated.']);
        $this->getJson("/api/v1/lists/$list")->assertOk()->assertJsonPath('list.name', 'Train')->assertJsonPath('comics.0.id', $comic->hash_id);
        $this->putJson('/api/v1/profile/goal', ['daily_goal_minutes' => 30])->assertOk();
        $this->putJson('/api/v1/profile/goal', ['daily_goal_minutes' => 1])->assertStatus(422);
        $this->deleteJson("/api/v1/lists/$list")->assertOk();
        $this->assertNull(ComicPlaylist::find($list));

        $this->as(User::factory()->create());
        $other = ComicPlaylist::create(['user_id' => $user->id, 'name' => 'Private']);
        $this->getJson("/api/v1/lists/$other->id")->assertForbidden();
    }

    public function test_managing_is_for_admins(): void
    {
        $comic = $this->comic(['is_approved' => false]);
        $this->as(User::factory()->create());
        $this->getJson('/api/v1/admin/comics')->assertForbidden();
        $this->deleteJson("/api/v1/admin/comics/$comic->hash_id")->assertForbidden();

        $this->as(User::factory()->create(['is_admin' => true]));
        $this->getJson('/api/v1/admin/comics?approval=pending')->assertOk()->assertJsonPath('counts.pending', 1)->assertJsonPath('comics.data.0.id', $comic->id);
        $this->postJson("/api/v1/admin/comics/$comic->hash_id/approve")->assertOk()->assertJson(['message' => 'Comic approved.']);
        $this->postJson("/api/v1/admin/comics/$comic->hash_id/generate-ai")->assertStatus(422)->assertJson(['message' => 'AI is disabled.']);
        // The refusal before must not colour the next answer.
        $this->deleteJson("/api/v1/admin/comics/$comic->hash_id")->assertOk()->assertJson(['message' => 'Comic moved to trash.']);
        $this->postJson("/api/v1/admin/comics/$comic->id/restore")->assertOk();

        $pdf = "%PDF-1.4 from the phone";
        $this->post('/api/v1/admin/comics/upload/chunk', ['upload_id' => 'phone-12345678', 'index' => 0, 'chunk' => UploadedFile::fake()->createWithContent('c', $pdf)])->assertOk()->assertJson(['received' => strlen($pdf)]);
        $this->postJson('/api/v1/admin/comics/upload', ['upload_id' => 'phone-12345678', 'filename' => 'balarama_05_12_2026.pdf', 'size' => strlen($pdf)])->assertCreated();
    }
}
