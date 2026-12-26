<?php

namespace Tests\Feature;

use App\Jobs\MakePageAudioJob;
use App\Models\Comic;
use App\Models\User;
use App\Services\PageAudio;
use App\Services\PageText;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PageAudioTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/cv-audio-' . uniqid();
        foreach (['pdfs', 'thumbs', 'voices'] as $folder) {
            File::ensureDirectoryExists("$this->dir/$folder");
        }
        File::put("$this->dir/piper", "#!/bin/sh\n");
        chmod("$this->dir/piper", 0755);
        File::put("$this->dir/voices/ml.onnx", '');
        File::put("$this->dir/voices/en.onnx", '');
        config([
            'comics.base_dir' => "$this->dir/pdfs", 'comics.thumb_dir' => "$this->dir/thumbs",
            'comics.audio.dir' => "$this->dir/audio", 'comics.audio.piper' => "$this->dir/piper",
            'comics.audio.voice_dir' => "$this->dir/voices", 'comics.audio.voices' => ['ml' => 'ml', 'en' => 'en'],
        ]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function comic(array $attributes = []): Comic
    {
        File::put("$this->dir/pdfs/a.pdf", '%PDF-1.4 fake');

        return Comic::create(['title' => 'A', 'filename' => 'a.pdf', 'path' => 'a.pdf', 'is_approved' => true, 'pages_count' => 3, ...$attributes]);
    }

    public function test_a_page_is_made_once_then_served(): void
    {
        Queue::fake();
        $comic = $this->comic();
        $url = route('comics.audio', [$comic, 2]);
        $this->actingAs(User::factory()->create());

        $this->postJson($url)->assertOk()->assertExactJson(['status' => 'working', 'url' => null]);
        $this->postJson($url)->assertJsonPath('status', 'working');
        Queue::assertPushed(MakePageAudioJob::class, 1);

        File::ensureDirectoryExists(PageAudio::directory($comic));
        File::put(app(PageAudio::class)->path($comic, 2), 'sound');
        $file = $this->postJson($url)->assertJsonPath('status', 'ready')->json('url');
        $this->get($file)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
        $this->get($file, ['Range' => 'bytes=0-1'])->assertStatus(206);
    }

    public function test_pages_without_words_are_remembered_as_silent(): void
    {
        $this->mock(PageText::class)->shouldReceive('read')->once()->andReturn('');
        $comic = $this->comic();
        $this->actingAs(User::factory()->create());

        $this->postJson(route('comics.audio', [$comic, 1]))->assertJsonPath('status', 'silent');
        $this->postJson(route('comics.audio', [$comic, 1]))->assertJsonPath('status', 'silent');
    }

    public function test_a_failed_page_says_so(): void
    {
        Queue::fake();
        $comic = $this->comic();
        (new MakePageAudioJob($comic, 1))->failed();

        $this->actingAs(User::factory()->create())->postJson(route('comics.audio', [$comic, 1]))->assertJsonPath('status', 'failed');
        Queue::assertNothingPushed();
    }

    public function test_listening_follows_who_may_read(): void
    {
        Queue::fake();
        $comic = $this->comic(['is_personal' => true, 'user_id' => User::factory()->create()->id]);
        $this->postJson(route('comics.audio', [$comic, 1]))->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->postJson(route('comics.audio', [$comic, 1]))->assertNotFound();
        $this->get(route('comics.audio.file', [$comic, 1]))->assertNotFound();

        $comic->update(['is_personal' => false]);
        $this->postJson(route('comics.audio', [$comic, 4]))->assertNotFound();
        $this->postJson(route('comics.audio', [$comic, 0]))->assertNotFound();
        Queue::assertNothingPushed();
    }

    public function test_the_button_needs_piper_and_a_signed_in_reader(): void
    {
        $comic = $this->comic();
        $can = fn(bool $yes) => $this->get(route('comics.show', $comic))->assertInertia(fn($page) => $page->where('canListen', $yes));
        $can(false);
        $this->actingAs(User::factory()->create());
        $can(true);
        File::delete("$this->dir/voices/ml.onnx");
        $can(false);
        $this->postJson(route('comics.audio', [$comic, 1]))->assertStatus(503);
    }

    public function test_apps_get_an_address_their_token_opens(): void
    {
        $comic = $this->comic();
        File::ensureDirectoryExists(PageAudio::directory($comic));
        File::put(app(PageAudio::class)->path($comic, 1), 'sound');
        $this->withToken(User::factory()->create()->createToken('phone')->plainTextToken);

        $url = $this->postJson("/api/v1/comics/{$comic->hash_id}/audio/1")->assertJsonPath('status', 'ready')->json('url');
        $this->assertStringStartsWith('/api/v1/', $url);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'audio/mpeg');
    }

    public function test_deleting_files_takes_the_audio_too(): void
    {
        $comic = $this->comic();
        File::ensureDirectoryExists(PageAudio::directory($comic));
        $this->assertTrue($comic->deleteFiles());
        $this->assertDirectoryDoesNotExist(PageAudio::directory($comic));
    }

    /** @param array<array{string, int, int, int}> $words word, left, top, confidence */
    private function tsv(array $words): string
    {
        return implode("\n", array_map(fn($w) => implode("\t", [5, 1, 1, 1, intdiv($w[2], 50) + 1, 1, $w[1], $w[2], 100, 30, $w[3], $w[0]]), $words));
    }

    public function test_columns_are_read_one_after_the_other(): void
    {
        $this->assertSame('അവൻ വന്നു രാജാവ് പോയി', (new PageText)->fromTsv($this->tsv([
            ["അവന്\u{200D}", 0, 0, 90], ['രാജാവ്', 300, 0, 90], ['വന്നു', 0, 50, 90], ['പോയി', 300, 50, 90],
        ])));
    }

    public function test_misread_lettering_is_not_read_aloud(): void
    {
        $text = new PageText;
        $this->assertSame('', $text->fromTsv($this->tsv([['ചറമമ', 0, 0, 20], ['ഇറച്ചി', 0, 50, 90], ['വറര്', 0, 100, 30]])));
        $this->assertSame('അമ്മ വന്നു', $text->fromTsv($this->tsv([['അമ്മ', 0, 0, 90], ['Gerda', 110, 0, 50], ['വന്നു', 0, 50, 90]])));
    }

    public function test_words_split_over_lines_are_joined(): void
    {
        $text = new PageText;
        $this->assertSame('കൊട്ടാരത്തിൽ എത്തണം', $text->join(['കൊട്ടാര', 'ത്തിൽ എത്തണം', '12']));
        $this->assertSame('something else', $text->join(['some-', 'thing', 'else']));
    }

    public function test_scrambled_stored_text_is_not_trusted(): void
    {
        $text = new PageText;
        $this->assertTrue($text->isTrustworthy('The king gave a seed to every child in the land, and it was time to go home.'));
        $this->assertTrue($text->isTrustworthy(str_repeat('അവൻ വിത്ത് കുഴിച്ചിട്ടു. ', 4)));
        $this->assertFalse($text->isTrustworthy(str_repeat('നി്ᨲൾ അ�ോകെ സഹോ ', 6)));
        $this->assertFalse($text->isTrustworthy(str_repeat('AXv hnPbnsb XocpampnIpw ', 4)));
    }
}
