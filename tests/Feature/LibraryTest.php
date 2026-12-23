<?php

namespace Tests\Feature;

use App\Jobs\SuggestComicTitleJob;
use App\Models\Comic;
use App\Models\ComicPlaylist;
use App\Models\ReadingLog;
use App\Models\Setting;
use App\Models\Shelf;
use App\Models\User;
use App\Services\AIService;
use App\Services\ShelfCatalog;
use App\Services\TitleFormatter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class LibraryTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/cv-test-' . uniqid();
        File::ensureDirectoryExists("$this->dir/pdfs");
        File::ensureDirectoryExists("$this->dir/thumbs");
        config(['comics.base_dir' => "$this->dir/pdfs", 'comics.thumb_dir' => "$this->dir/thumbs"]);
        config(['inertia.testing.ensure_pages_exist' => false]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function comic(array $attributes = [], bool $file = false): Comic
    {
        static $n = 0;
        $n++;
        $comic = Comic::create([
            'title' => "Issue $n", 'filename' => "issue_$n.pdf", 'path' => "issue_$n.pdf",
            'is_approved' => true, 'pages_count' => 10, ...$attributes,
        ]);
        if ($file) {
            file_put_contents("$this->dir/pdfs/{$comic->path}", "%PDF-1.4 fake $n");
        }

        return $comic;
    }

    private function shelf(string $name, array $attributes = []): Shelf
    {
        return Shelf::create(['name' => $name, 'is_hidden' => false, 'is_common' => true, ...$attributes]);
    }

    private function admin(): User
    {
        Role::findOrCreate('admin');
        $user = User::factory()->create(['is_admin' => true]);
        $user->assignRole('admin');

        return $user;
    }

    public function test_public_pages_render_for_guests(): void
    {
        $shelf = $this->shelf('balarama');
        $comic = $this->comic(['published_date' => '2026-06-27']);
        $comic->shelves()->attach($shelf);

        foreach (['/', '/library', '/shelves', '/calendar', '/offline', '/login', '/register',
            "/comics/{$comic->hash_id}", "/comics/{$comic->hash_id}/quick", "/shelves/{$shelf->hash_id}", '/search?q=issue', '/search'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_calendar_lists_only_years_that_have_issues(): void
    {
        $shelf = Shelf::create(['name' => 'Vanitha']);
        $this->comic(['published_date' => '2019-03-01'])->shelves()->attach($shelf);
        $this->comic(['published_date' => '2024-01-01']);
        $this->comic(['published_date' => '2024-12-31']);
        $this->comic(['published_date' => null]);
        $this->comic(['published_date' => '1017-01-08']); // a typo the calendar cannot open
        $this->comic(['published_date' => '2011-05-05', 'is_hidden' => true]);

        $this->get('/calendar?month=6&year=2015')->assertOk()
            ->assertInertia(fn($page) => $page->where('year', 2015)->where('years', [2024, 2019]));
        $this->get("/calendar?shelf={$shelf->hash_id}")->assertOk()
            ->assertInertia(fn($page) => $page->where('years', [2019]));
    }

    public function test_signed_in_pages_render(): void
    {
        $this->actingAs(User::factory()->create());
        $this->comic();
        foreach (['/', '/library', '/library?status=history', '/library?status=reading', '/library?status=completed',
            '/library?status=unread&sort=popular', '/library?sort=title', '/profile', '/reading-stats', '/lists'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_admin_pages_render(): void
    {
        $this->actingAs($this->admin());
        $this->comic(['visual_hash' => 'ffffffffffffffff:10']);
        $this->comic(['visual_hash' => 'fffffffffffffffe:10']);
        foreach (['/dashboard', '/admin/comics', '/admin/comics?approval=trash', '/admin/comics?approval=pending&q=issue', '/admin/users',
            '/admin/shelves', '/admin/categories', '/admin/roles', '/admin/settings', '/admin/ai-logs',
            '/admin/ai-playground', '/admin/logs'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/duplicates')->assertInertia(fn(Assert $p) => $p->has('paginatedData.data', 1));
    }

    public function test_hidden_comics_are_not_reachable_by_others(): void
    {
        $hidden = $this->comic(['is_hidden' => true], file: true);
        $pending = $this->comic(['is_approved' => false], file: true);
        $secretShelf = $this->shelf('secret', ['is_hidden' => true]);
        $shelved = $this->comic([], file: true);
        $shelved->shelves()->attach($secretShelf);
        $public = $this->comic([], file: true);

        foreach ([null, User::factory()->create()] as $user) {
            if ($user) $this->actingAs($user);
            foreach ([$hidden, $pending, $shelved] as $comic) {
                $this->get("/comics/{$comic->hash_id}")->assertNotFound();
                $this->get("/comics/{$comic->hash_id}/quick")->assertNotFound();
                $this->get("/comics/{$comic->hash_id}/serve")->assertForbidden();
            }
            $this->get("/comics/{$public->hash_id}/serve")->assertOk();
            $this->get("/shelves/{$secretShelf->hash_id}")->assertNotFound();
        }

        $this->actingAs($this->admin())->get("/comics/{$hidden->hash_id}/serve")->assertOk();
    }

    public function test_hidden_things_are_not_listed_for_anyone(): void
    {
        $adults = $this->shelf('adults', ['is_hidden' => true]);
        $nested = $this->shelf('nested', ['parent_id' => $adults->id]);
        $deep = $this->shelf('deep', ['parent_id' => $nested->id]);
        $open = $this->shelf('open');
        $admin = $this->admin();
        $reader = User::factory()->create();

        $date = ['published_date' => '2020-05-05'];
        $secret = [];
        foreach ([$adults, $nested, $deep] as $shelf) {
            $secret[] = $comic = $this->comic(['title' => 'Secret issue', ...$date], file: true);
            $comic->shelves()->attach($shelf);
        }
        // Owned by the reader, shared with them and on their own shelf: still hidden.
        $secret[] = $owned = $this->comic(['title' => 'Secret issue', 'user_id' => $reader->id, 'is_hidden' => true, ...$date], file: true);
        $owned->sharedWith()->attach($reader);
        $secret[] = $kept = $this->comic(['title' => 'Secret issue', ...$date], file: true);
        $kept->shelves()->attach([$adults->id, $this->shelf('mine', ['is_common' => false, 'user_id' => $reader->id])->id]);
        $reader->readComics()->attach($kept->id, ['last_read_page' => 3]);
        // Also filed somewhere public, so it stays.
        $both = $this->comic(['title' => 'Open issue', ...$date], file: true);
        $both->shelves()->attach([$adults->id, $open->id]);

        foreach ([null, $reader, $admin] as $user) {
            if ($user) $this->actingAs($user);
            $this->getJson('/library')->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $both->hash_id);
            $this->getJson('/search?q=secret')->assertJsonPath('total', 0);
            $this->getJson('/search?q=nested')->assertJsonCount(0, 'shelves');
            $this->get('/calendar?year=2020&month=5')->assertInertia(fn($p) => $p->has('comics', 1)->has('magazines', 1));
            $this->get('/shelves')->assertInertia(fn($p) => $p->has('shelves', 1)->where('shelves.0.id', $open->hash_id));
            foreach ([$adults, $nested, $deep] as $shelf) {
                $this->get("/shelves/{$shelf->hash_id}")->assertNotFound();
            }
            foreach ($user === $admin ? [] : $secret as $comic) {
                $this->get("/comics/{$comic->hash_id}")->assertNotFound();
                $this->get("/comics/{$comic->hash_id}/serve")->assertForbidden();
            }
            if ($user === $reader) {
                $this->get(route('reading-stats'))->assertInertia(fn($p) => $p->has('history', 0)->where('totals.opened', 1));
            }
        }

        // Admins manage them in the admin area and can open them from there.
        $this->get("/admin/comics?shelf={$nested->id}")->assertInertia(fn($p) => $p->has('comics.data', 1));
        $this->get("/comics/{$secret[1]->hash_id}")->assertOk();
    }

    public function test_share_link_works_without_an_account(): void
    {
        $comic = $this->comic(['is_hidden' => true], file: true);
        $this->get(parse_url($comic->share_url, PHP_URL_PATH))->assertOk();
        $this->get('/s/garbage')->assertNotFound();
    }

    public function test_missing_pdf_is_a_404_without_leaking_the_path(): void
    {
        $comic = $this->comic();
        $this->get("/comics/{$comic->hash_id}/serve")->assertNotFound()->assertDontSee($this->dir);
    }

    public function test_the_dashboard_is_for_admins_only(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')->assertRedirect('/');
        $this->get('/admin/comics')->assertForbidden();
    }

    public function test_reading_progress_and_time_are_recorded(): void
    {
        $user = User::factory()->create();
        $comic = $this->comic();
        $sync = fn($page, $seconds) => $this->actingAs($user)
            ->postJson("/comics/{$comic->hash_id}/sync-time", ['page' => $page, 'seconds' => $seconds])->assertOk();

        $sync(3, 20);
        $sync(5, 40);
        $sync(5, 999999); // a laptop that slept is not reading
        $this->assertSame(1, ReadingLog::count());
        $this->assertSame(360, (int) ReadingLog::first()->seconds_spent);
        $this->get('/')->assertInertia(fn(Assert $p) => $p
            ->where('continueReading.0.progress.percent', 50)->where('today.streak', 1)->where('today.seconds', 360));

        $sync(10, 5);
        $this->get('/')->assertInertia(fn(Assert $p) => $p->has('continueReading', 0));
        $this->get('/library?status=completed')->assertInertia(fn(Assert $p) => $p->has('comics.data', 1));
    }

    public function test_mark_finished_toggles(): void
    {
        $user = User::factory()->create();
        $comic = $this->comic();
        $this->actingAs($user)->postJson("/comics/{$comic->hash_id}/read")->assertJson(['finished' => true]);
        $this->postJson("/comics/{$comic->hash_id}/read")->assertJson(['finished' => false]);
        $this->get('/library?status=unread')->assertInertia(fn(Assert $p) => $p->has('comics.data', 1));
    }

    public function test_read_later_and_lists(): void
    {
        $user = User::factory()->create();
        [$a, $b] = [$this->comic(), $this->comic()];
        $this->actingAs($user);

        $this->postJson("/comics/{$a->hash_id}/save")->assertJson(['saved' => true]);
        $this->postJson("/comics/{$b->hash_id}/save")->assertJson(['saved' => true]);
        $list = ComicPlaylist::readLater($user);
        $this->post("/lists/{$list->id}/reorder", ['order' => [$b->hash_id, $a->hash_id]]);
        $this->assertSame([$b->id, $a->id], $list->comics()->pluck('comics.id')->all());
        $this->postJson("/comics/{$a->hash_id}/save")->assertJson(['saved' => false]);

        $hidden = $this->comic(['is_hidden' => true]);
        $this->postJson("/lists/{$list->id}/comics", ['comic_id' => $hidden->hash_id])->assertNotFound();
        $this->actingAs(User::factory()->create())->get("/lists/{$list->id}")->assertForbidden();
    }

    public function test_library_pages_as_json_for_infinite_scroll(): void
    {
        for ($i = 0; $i < 35; $i++) $this->comic();
        $this->getJson('/library?page=2')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('total', 35);
    }

    public function test_search_matches_every_word_and_treats_wildcards_literally(): void
    {
        $this->comic(['title' => 'Balarama special 2024']);
        $this->comic(['title' => 'Balarama 2025']);
        $this->getJson('/search?q=' . urlencode('2024 balarama'))->assertJsonPath('total', 1);
        $this->getJson('/search?q=' . urlencode('%%'))->assertJsonPath('total', 0);
    }

    public function test_shelf_catalog_counts_descendants_once_and_respects_visibility(): void
    {
        $root = $this->shelf('comics');
        $child = $this->shelf('dc-week', ['parent_id' => $root->id]);
        $both = $this->comic(['thumbnail' => 'old.jpg', 'published_date' => '2020-01-01']);
        $both->shelves()->attach([$root->id, $child->id]);
        $this->comic(['thumbnail' => 'new.jpg', 'published_date' => '2026-01-01'])->shelves()->attach($child);
        $this->comic(['is_hidden' => true])->shelves()->attach($child);

        DB::enableQueryLog();
        $tree = (new ShelfCatalog(null))->tree();
        $this->assertCount(5, DB::getQueryLog());
        $this->assertSame(2, $tree[0]['count']);
        $this->assertSame('/thumbs/new.jpg', $tree[0]['cover']);
        $this->assertSame('Dc Week', $tree[0]['children'][0]['name']);
    }

    public function test_impossible_dates_do_not_roll_over(): void
    {
        $date = fn($name) => Comic::parseDateFromFilename($name)?->toDateString();
        $this->assertSame('2026-05-16', $date('Grihalakshmi - May 16-31, 2026.pdf'));
        $this->assertSame('2026-06-27', $date('balarama_27_06_2026.pdf'));
        $this->assertSame('2023-06-28', $date('2023-06-28.pdf'));
        $this->assertSame('2021-02-20', $date('20 February 2021'));
        $this->assertSame('2024-04-12', $date('April 12 2024'));
        $this->assertSame('2024-04-01', $date('april 2024'));
        $this->assertNull($date('balabhumi_november_17_1017.pdf'));
        $this->assertNull($date('no date'));
    }

    public function test_sync_keeps_trashed_comics_trashed_and_edited_titles_edited(): void
    {
        $edited = $this->comic(['title' => 'My better title'], file: true);
        $trashed = $this->comic([], file: true);
        $trashed->delete();

        $this->artisan('app:sync-comics', ['--skip-visual-hash' => true])->assertSuccessful();
        $this->assertSame('My better title', $edited->refresh()->title);
        $this->assertSoftDeleted($trashed);

        // A file that vanishes and returns brings its comic back.
        rename("$this->dir/pdfs/{$edited->path}", "$this->dir/away.pdf");
        $this->artisan('app:sync-comics', ['--skip-visual-hash' => true])->assertSuccessful();
        $this->assertSoftDeleted($edited);
        rename("$this->dir/away.pdf", "$this->dir/pdfs/{$edited->path}");
        $this->artisan('app:sync-comics', ['--skip-visual-hash' => true])->assertSuccessful();
        $this->assertNotSoftDeleted($edited);
    }

    public function test_sync_refuses_to_empty_the_library_when_the_drive_is_missing(): void
    {
        $comic = $this->comic();
        $this->artisan('app:sync-comics')->assertFailed();
        $this->assertNotSoftDeleted($comic);
    }

    public function test_bulk_permanent_delete_removes_files_but_keeps_shared_covers(): void
    {
        $this->actingAs($this->admin());
        touch("$this->dir/thumbs/cover.jpg");
        $original = $this->comic(['thumbnail' => 'cover.jpg'], file: true);
        $copy = $this->comic(['thumbnail' => 'cover.jpg'], file: true);
        $copy->delete();

        $this->delete('/admin/comics/bulk-force-delete', ['ids' => [$copy->id]])->assertRedirect();
        $this->assertDatabaseMissing('comics', ['id' => $copy->id]);
        $this->assertFileDoesNotExist("$this->dir/pdfs/{$copy->path}");
        $this->assertFileExists("$this->dir/thumbs/cover.jpg");
        $this->assertFileExists("$this->dir/pdfs/{$original->path}");
    }

    public function test_chunked_upload_assembles_and_never_overwrites(): void
    {
        $this->actingAs($this->admin());
        $body = '%PDF-1.4 ' . str_repeat('x', 3000);
        file_put_contents("$this->dir/pdfs/new_27_06_2026.pdf", 'existing');

        foreach (str_split($body, 1000) as $i => $chunk) {
            $this->post('/admin/comics/upload/chunk', [
                'upload_id' => 'abcdef12-3456', 'index' => $i,
                'chunk' => UploadedFile::fake()->createWithContent('blob', $chunk),
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $this->postJson('/admin/comics/upload', [
            'upload_id' => 'abcdef12-3456', 'filename' => 'new_27_06_2026.pdf', 'size' => strlen($body),
        ])->assertCreated();

        $this->assertSame('existing', file_get_contents("$this->dir/pdfs/new_27_06_2026.pdf"));
        $this->assertSame($body, file_get_contents("$this->dir/pdfs/new_27_06_2026 (2).pdf"));
        $this->assertSame('2026-06-27', Comic::first()->published_date->toDateString());

        $this->postJson('/admin/comics/upload', ['upload_id' => 'abcdef12-3456', 'filename' => '../evil.pdf', 'size' => 1])->assertUnprocessable();
    }

    public function test_shelves_cannot_be_nested_inside_themselves(): void
    {
        $this->actingAs($this->admin());
        $a = $this->shelf('a');
        $b = $this->shelf('b', ['parent_id' => $a->id]);
        $this->post("/admin/shelves/{$a->id}", ['name' => 'A', 'parent_id' => $b->id, 'is_hidden' => false])
            ->assertSessionHas('error');
        $this->assertNull($a->refresh()->parent_id);
    }

    public function test_the_ai_key_never_reaches_the_browser_and_blank_keeps_it(): void
    {
        $this->actingAs($this->admin());
        Setting::set('ai_api_key', 'sk-secret');
        $this->get('/admin/settings')->assertDontSee('sk-secret');
        $this->post('/admin/settings', ['ai_enabled' => '1', 'ai_provider' => 'openai', 'ai_api_key' => '']);
        $this->assertSame('sk-secret', Setting::get('ai_api_key'));
    }

    public function test_titles_are_written_from_file_names(): void
    {
        $sure = [
            'vanitha_21_11_2026.pdf' => 'Vanitha 21 November 2026',
            'balarama_auguest_31_2024.pdf' => 'Balarama 31 August 2024',
            'beano_13th_november_2021.pdf' => 'Beano 13 November 2021',
            'beano.23.october.2023.pdf' => 'Beano 23 October 2023',
            'Malayala_Manorama_2026-08-09.pdf' => 'Malayala Manorama 9 August 2026',
            'balabhumi_december_2018.pdf' => 'Balabhumi December 2018',
            'balarama_December_10_2022__1.pdf' => 'Balarama 10 December 2022 (1)',
            'vanitha_30_08_2025_part2_from_110.pdf' => 'Vanitha 30 August 2025 (part 2 from 110)',
            'balabhumi_january_02_2026_no_first_page.pdf' => 'Balabhumi 2 January 2026 (no first page)',
            'arogyam_02_02_2026.pdf.pdf' => 'Arogyam 2 February 2026',
            'Balabhumi - May 16-31, 2026.pdf' => 'Balabhumi 16–31 May 2026',
            'Star Wars - Jar Jar 001 (2026) (Digital) (Kileko-Empire).pdf' => 'Star Wars - Jar Jar 001 (2026)',
            'Fall of the House of Slaughter 001 (of 004) (2026) (Boom! Studios) (f).pdf' => 'Fall of the House of Slaughter 001 (of 004) (2026)',
            'Lands Unknown - The Skinless Man 01 (of 02) (2026) (digital).pdf' => 'Lands Unknown - The Skinless Man 01 (of 02) (2026)',
            'Trading-Volatility-Colin-Bennet.pdf' => 'Trading Volatility Colin Bennet',
            'Spider-Man.pdf' => 'Spider-Man',
            'wbalarama_birbal.pdf' => 'Balarama Birbal',
            'wbalarama_December_01 (1).pdf' => 'Balarama December 01 (1)',
            'amarchitrakatha_unknown_in_search_of_sita.pdf' => 'Amarchitrakatha - In Search of Sita',
            'tales_of_maryada_rama_unknown_the_fairest_judge_of_all.pdf' => 'Tales of Maryada Rama - The Fairest Judge of All',
            'balabhumi_cotober_11_2024.pdf' => 'Balabhumi 11 October 2024',
            'balabhumi_april_10_2020.pdf' => 'Balabhumi 10 April 2020',
            'balarama_auguest_09_2024.pdf' => 'Balarama 9 August 2024',
            'vanitha_01_12_2025.pdf' => 'Vanitha 1 December 2025',
            'kumbhakarna_unknown_unknown.pdf' => 'Kumbhakarna',
            'beano_2023_october.pdf' => 'Beano October 2023',
            'storytime_04_2024.pdf' => 'Storytime April 2024',
            'storytime_2023_03.pdf' => 'Storytime March 2023',
            'poompatta_krishna_240915_175252.pdf' => 'Poompatta Krishna',
            '51 001 (2026) (Digital) (Pyrate-DCP).pdf' => '51 001 (2026)',
            'A Queen_s Necklace.pdf' => "A Queen's Necklace",
            '2_states_the_story_of_my_marriage.pdf' => '2 States the Story of My Marriage',
            'Swamp Thing 1989 002 (2026) (Digital) (Pyrate-DCP).pdf' => 'Swamp Thing 1989 002 (2026)',
            'Day Trading For Dummies 2008.pdf' => 'Day Trading For Dummies 2008',
        ];
        foreach ($sure as $file => $title) {
            $this->assertSame(['title' => $title, 'sure' => true], TitleFormatter::format($file), $file);
        }
        $this->assertSame('Kuttikalude Dhipika November 2018 (62 11)', TitleFormatter::format('Kuttikalude_Dhipika_2018_November_62_11.pdf')['title']);
        foreach (['content.pdf', '20260101123456.pdf', 'balabhumi_november_17_1017.pdf', 'balabhumi_29_2024.pdf', 'The_Handbook_2024_2.pdf', 'Kuttikalude_Dhipika_2018_November_62_11.pdf'] as $file) {
            $this->assertFalse(TitleFormatter::format($file)['sure'], $file);
        }
    }

    public function test_fixing_titles_previews_first_keeps_typed_titles_and_can_be_undone(): void
    {
        $auto = $this->comic(['title' => 'vanitha 21 11 2026', 'filename' => 'vanitha_21_11_2026.pdf']);
        $typed = $this->comic(['title' => 'My favourite', 'filename' => 'balarama_21_11_2026.pdf']);

        // Written by the first version of the rules, so newer rules may replace it.
        $this->assertTrue(TitleFormatter::isAutomatic('Wbalarama Birbal', 'wbalarama_birbal.pdf'));
        $this->artisan('comics:fix-titles')->assertSuccessful();
        $this->assertSame('vanitha 21 11 2026', $auto->refresh()->title);

        $before = glob(storage_path('app/title-backup-*.json'));
        $this->artisan('comics:fix-titles --apply')->assertSuccessful();
        $this->assertSame('Vanitha 21 November 2026', $auto->refresh()->title);
        $this->assertSame('My favourite', $typed->refresh()->title);

        $backup = array_values(array_diff(glob(storage_path('app/title-backup-*.json')), $before));
        $this->assertCount(1, $backup);
        $this->artisan('comics:fix-titles', ['--undo' => $backup[0]])->assertSuccessful();
        File::delete($backup[0]);
        $this->assertSame('vanitha 21 11 2026', $auto->refresh()->title);
    }

    public function test_omniroute_takes_over_when_the_main_ai_fails(): void
    {
        foreach (['ai_enabled' => '1', 'ai_provider' => 'openai', 'ai_api_key' => 'main', 'ai_fallback_enabled' => '1', 'ai_fallback_api_key' => 'omni'] as $k => $v) {
            Setting::set($k, $v);
        }
        $reply = fn(array $json) => Http::response(['choices' => [['message' => ['content' => json_encode($json)]]]]);
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/*' => Http::response(['error' => 'quota'], 429),
            '127.0.0.1:20128/*' => Http::sequence([
                $reply(['summary' => 'From OmniRoute', 'rating' => 4, 'tags' => ['Fun']]),
                $reply(['title' => 'Balabhumi 2024']),
                $reply(['title' => 'Balabhumi 29 1999']),
            ]),
        ]);

        $this->assertSame('From OmniRoute', app(AIService::class)->generateMetadata('text')['summary']);
        Http::assertSent(fn($r) => $r->url() === 'http://127.0.0.1:20128/v1/chat/completions' && $r->hasHeader('Authorization', 'Bearer omni') && $r['model'] === 'auto');

        $comic = $this->comic(['title' => 'balabhumi 29 2024', 'filename' => 'balabhumi_29_2024.pdf']);
        SuggestComicTitleJob::dispatchIfUnsure($comic);
        $this->assertSame('Balabhumi 2024', $comic->refresh()->title);

        // A number that is not in the file name is made up.
        $this->assertNull(app(AIService::class)->suggestTitle('balabhumi_29_2024.pdf'));

        $typed = $this->comic(['title' => 'Typed by hand', 'filename' => 'content.pdf']);
        SuggestComicTitleJob::dispatchIfUnsure($typed);
        $this->assertSame('Typed by hand', $typed->refresh()->title);
        Http::assertSentCount(6);
    }

    public function test_the_playground_uses_the_fallback_too(): void
    {
        $this->actingAs($this->admin());
        Setting::set('ai_fallback_enabled', '1');
        Http::preventStrayRequests();
        Http::fake([
            'api.openai.com/*' => Http::failedConnection(),
            '127.0.0.1:20128/*' => Http::response(['choices' => [['message' => ['content' => 'Hello']]]]),
        ]);

        // No main key at all, a main provider that is down, and one without tool support.
        $this->postJson(route('admin.ai-playground.query'), ['prompt' => 'hi'])->assertOk()->assertJson(['answer' => 'Hello']);
        Setting::set('ai_api_key', 'main');
        $this->postJson(route('admin.ai-playground.query'), ['prompt' => 'hi'])->assertOk()->assertJson(['answer' => 'Hello']);
        Setting::set('ai_provider', 'gemini');
        $this->postJson(route('admin.ai-playground.query'), ['prompt' => 'hi'])->assertOk()->assertJson(['answer' => 'Hello']);
        Setting::set('ai_fallback_enabled', '0');
        $this->postJson(route('admin.ai-playground.query'), ['prompt' => 'hi'])->assertStatus(400);
    }

    public function test_changing_ai_provider_never_reuses_the_old_key(): void
    {
        $this->actingAs($this->admin());
        Setting::set('ai_api_key', 'sk-secret');
        Setting::set('ai_fallback_api_key', 'omni-secret');
        $this->get('/admin/settings')->assertDontSee('omni-secret');
        $this->post('/admin/settings', ['ai_enabled' => '1', 'ai_provider' => 'omniroute', 'ai_api_key' => '********'])->assertSessionHasNoErrors();
        $this->assertSame('', (string) Setting::get('ai_api_key'));
        $this->assertSame('omni-secret', Setting::get('ai_fallback_api_key'));
    }

    public function test_sign_ups_can_be_closed(): void
    {
        Setting::set('registration_open', '0');
        $this->get('/register')->assertRedirect('/login');
        $this->post('/register', [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertForbidden();
    }

    public function test_admins_cannot_demote_themselves(): void
    {
        Role::findOrCreate('viewer');
        $admin = $this->admin();
        $this->actingAs($admin)->post("/admin/users/{$admin->id}/role", ['role' => 'viewer'])->assertSessionHas('error');
        $this->assertTrue($admin->refresh()->isAdmin());
    }

    public function test_every_page_a_controller_renders_exists(): void
    {
        $missing = [];
        foreach (File::allFiles(app_path('Http/Controllers')) as $file) {
            preg_match_all("/Inertia::render\('([^']+)'/", $file->getContents(), $m);
            foreach ($m[1] as $page) {
                if (!is_file(resource_path("js/Pages/$page.jsx"))) {
                    $missing[] = $page;
                }
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_tags_are_a_list_even_when_stored_double_encoded(): void
    {
        $comic = $this->comic(['tags' => ['Action', 'ഹാസ്യം']]);
        $this->assertSame(['Action', 'ഹാസ്യം'], $comic->fresh()->tags);

        DB::table('comics')->where('id', $comic->id)->update(['tags' => json_encode(json_encode(['Old', 'Row']))]);
        $this->assertSame(['Old', 'Row'], $comic->fresh()->tags);
    }
}
