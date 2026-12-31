<?php

namespace Tests\Feature;

use App\Models\Media;
use App\Models\Song;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PartyTest extends TestCase
{
    use RefreshDatabase;

    private string $guest;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('public');
        config(['party.join_code' => 'abc', 'party.host_pin' => '4711', 'party.tv_token' => 'tv']);
        $this->guest = (string) Str::uuid();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(storage_path("app/private/uploads/{$this->guest}"));
        parent::tearDown();
    }

    private function guest(): static
    {
        return $this->withSession(['guest_id' => $this->guest]);
    }

    private function upload(string $bytes, ?string $id = null)
    {
        $id ??= (string) Str::uuid();
        $parts = str_split($bytes, 900 * 1024);
        foreach ($parts as $i => $part) {
            $this->guest()->call('POST', "/uploads/$id/$i", content: $part)->assertNoContent();
        }

        return $this->guest()->postJson("/uploads/$id/finish", ['chunks' => count($parts), 'guest' => 'Anna']);
    }

    private function jpeg(int $w = 1200, int $h = 800): string
    {
        $image = imagecreatetruecolor($w, $h);
        ob_start();
        imagejpeg($image);

        return ob_get_clean();
    }

    public function test_only_people_with_the_code_get_in(): void
    {
        $this->get('/')->assertForbidden();
        $this->getJson('/state')->assertForbidden();
        $this->get('/join/wrong')->assertNotFound();
        $this->get('/join/abc')->assertRedirect('/');
        $this->get('/')->assertOk();
    }

    public function test_an_unset_code_or_token_locks_the_door(): void
    {
        config(['party.join_code' => null, 'party.tv_token' => null, 'party.host_pin' => null]);
        $this->getJson('/api/tv/state', ['Authorization' => 'Bearer '])->assertForbidden();
        $this->post('/host', ['pin' => ''])->assertSessionHasErrors('pin');
    }

    public function test_photo_upload_reaches_the_tv(): void
    {
        $this->upload($this->jpeg())->assertCreated();
        $state = $this->getJson('/api/tv/state', ['Authorization' => 'Bearer tv'])->assertOk();
        $state->assertJsonPath('media.0.type', 'photo')->assertJsonPath('media.0.guest', 'Anna');
        $media = Media::sole();
        Storage::disk('public')->assertExists([$media->original_path, $media->display_path, $media->thumb_path]);
        $this->assertSame(480, getimagesize(Storage::disk('public')->path($media->thumb_path))[0]);
    }

    public function test_a_sideways_phone_photo_is_turned_upright(): void
    {
        // Minimal EXIF block with orientation 6.
        $exif = "Exif\0\0II*\0\x08\0\0\0\x01\0\x12\x01\x03\0\x01\0\0\0\x06\0\0\0\0\0\0\0";
        $jpeg = "\xFF\xD8\xFF\xE1".pack('n', strlen($exif) + 2).$exif.substr($this->jpeg(), 2);
        $this->upload($jpeg)->assertCreated();
        [$w, $h] = getimagesize(Storage::disk('public')->path(Media::sole()->display_path));
        $this->assertSame([800, 1200], [$w, $h]);
    }

    public function test_large_uploads_are_joined_in_order_and_retries_do_not_duplicate(): void
    {
        $bytes = $this->jpeg().random_bytes(2_500_000);
        $id = (string) Str::uuid();
        $this->upload($bytes, $id)->assertCreated();
        $this->guest()->postJson("/uploads/$id/finish", ['chunks' => 3])->assertOk();
        $this->assertSame(md5($bytes), md5(Storage::disk('public')->get(Media::sole()->original_path)));
    }

    public function test_bad_uploads_are_refused(): void
    {
        $this->upload('<?php echo 1;')->assertUnprocessable();
        $this->guest()->postJson('/uploads/'.Str::uuid().'/finish', ['chunks' => 2])->assertUnprocessable();
        $this->assertSame(0, Media::count());
    }

    public function test_zip_holds_visible_originals_only(): void
    {
        $this->upload($this->jpeg());
        $this->upload($this->jpeg());
        Media::first()->update(['hidden' => true]);
        $path = tempnam(sys_get_temp_dir(), 'zip');
        file_put_contents($path, $this->guest()->get('/photos.zip')->assertOk()->streamedContent());
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path, \ZipArchive::CHECKCONS));
        $this->assertSame(1, $zip->numFiles);
        $this->assertSame('0002-anna.jpg', $zip->getNameIndex(0));
        unlink($path);
    }

    private function searchable(int $count): void
    {
        Http::fake(['itunes.apple.com/*' => Http::response(['results' => array_map(
            fn ($i) => ['wrapperType' => 'track', 'kind' => 'song', 'trackId' => $i, 'trackName' => "Song $i", 'artistName' => 'Band', 'artworkUrl100' => 'https://a/100x100bb.jpg'],
            range(1, $count),
        )])]);
        $this->guest()->getJson('/songs/search?q=song')->assertOk()->assertJsonCount($count, 'songs');
    }

    public function test_guests_queue_songs_with_limits(): void
    {
        $this->searchable(5);
        foreach ([1, 2, 3] as $id) {
            $this->guest()->postJson('/songs', ['appleId' => "$id"])->assertCreated();
        }
        $this->guest()->postJson('/songs', ['appleId' => '4'])->assertUnprocessable();
        $this->withSession(['guest_id' => (string) Str::uuid()])->postJson('/songs', ['appleId' => '1'])->assertUnprocessable();
        $this->guest()->postJson('/songs', ['appleId' => '999'])->assertUnprocessable();
        $this->assertSame(3, Song::count());
    }

    public function test_tv_reports_and_host_skips(): void
    {
        $this->searchable(2);
        $this->guest()->postJson('/songs', ['appleId' => '1']);
        $this->guest()->postJson('/songs', ['appleId' => '2']);
        $tv = ['Authorization' => 'Bearer tv'];
        $this->postJson('/api/tv/songs/1', ['status' => 'playing'], $tv)->assertNoContent();
        $this->getJson('/api/tv/state', $tv)->assertJsonPath('songs.0.status', 'playing');

        $this->guest()->deleteJson('/host/songs/1')->assertForbidden();
        $this->withSession(['host' => true])->deleteJson('/host/songs/1')->assertOk();
        $this->postJson('/api/tv/songs/1', ['status' => 'playing'], $tv);
        $this->getJson('/api/tv/state', $tv)->assertJsonCount(1, 'songs')->assertJsonPath('songs.0.id', 2);
    }

    public function test_search_finds_albums_and_their_songs_can_be_queued(): void
    {
        $album = ['wrapperType' => 'collection', 'collectionId' => 77, 'collectionName' => 'Hits', 'artistName' => 'Band', 'trackCount' => 12, 'releaseDate' => '1992-09-21T07:00:00Z'];
        $track = ['wrapperType' => 'track', 'kind' => 'song', 'trackId' => 5, 'trackName' => 'Deep Cut', 'artistName' => 'Band'];
        Http::fake([
            'itunes.apple.com/search*' => Http::response(['results' => [$album, ['collectionId' => 78, 'trackCount' => 1] + $album]]),
            'itunes.apple.com/lookup*' => Http::response(['results' => [$album, $track]]),
        ]);
        $this->guest()->getJson('/songs/search?q=band')->assertOk()
            ->assertJsonCount(1, 'albums')->assertJsonPath('albums.0.id', '77')->assertJsonPath('albums.0.year', '1992');
        $this->guest()->getJson('/albums/77')->assertOk()->assertJsonCount(1)->assertJsonPath('0.title', 'Deep Cut');
        $this->guest()->postJson('/songs', ['appleId' => '5'])->assertCreated();
        $this->flushSession()->getJson('/albums/77')->assertForbidden();
    }
}
