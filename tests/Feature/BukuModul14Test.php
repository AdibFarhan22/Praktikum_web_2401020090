<?php

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

test('pencarian judul menemukan BK002 dengan kontrol sesuai peran', function (string $role): void {
    $user = User::factory()->create(['role' => $role]);

    $response = $this->actingAs($user)->get('/buku?cari=Laravel')
        ->assertOk()
        ->assertSee('value="Laravel"', false)
        ->assertSee('BK002')
        ->assertDontSee('BK001');

    if ($role === 'admin') {
        $response->assertSee('Tambah Buku')->assertSee('<th>Aksi</th>', false)
            ->assertSee('Ubah')->assertSee('Hapus');
    } else {
        $response->assertDontSee('Tambah Buku')->assertDontSee('<th>Aksi</th>', false)
            ->assertDontSee('Ubah')->assertDontSee('Hapus');
    }
})->with(['admin', 'pembaca']);

test('filter kategori dan kombinasi judul menyaring hasil serta mempertahankan pilihan', function (): void {
    $pemrograman = Kategori::where('nama', 'Pemrograman')->firstOrFail();
    $basisData = Kategori::where('nama', 'Basis Data')->firstOrFail();
    Buku::create(['kode' => 'BK003', 'judul' => 'Basis Data Laravel', 'kategori_id' => $basisData->id]);

    $this->actingAs(User::factory()->create());

    $this->get('/buku?kategori_id='.$pemrograman->id)->assertOk()
        ->assertSee('value="'.$pemrograman->id.'" selected', false)
        ->assertSeeInOrder(['BK001', 'BK002'])->assertDontSee('BK003');

    $this->get('/buku?cari=Laravel&kategori_id='.$pemrograman->id)->assertOk()
        ->assertSee('BK002')->assertDontSee('BK001')->assertDontSee('BK003');
});

test('filter kosong mengembalikan semua hasil dan pencarian tanpa kecocokan menampilkan pesan', function (): void {
    $this->actingAs(User::factory()->create());

    $this->get('/buku?cari=&kategori_id=')->assertOk()
        ->assertSeeInOrder(['BK001', 'BK002']);

    $this->get('/buku?cari=TidakAda')->assertOk()
        ->assertSee('Buku tidak ditemukan.')
        ->assertDontSee('BK001')->assertDontSee('BK002');
});

test('pencarian karakter HTML ditampilkan sebagai teks', function (): void {
    $this->actingAs(User::factory()->create())->get('/buku?cari=%3Cb%3E')
        ->assertOk()
        ->assertSee('value="&lt;b&gt;"', false)
        ->assertDontSee('value="<b>"', false)
        ->assertSee('Buku tidak ditemukan.');
});

test('filter tidak valid kembali ke daftar dengan pesan meskipun tanpa referer', function (): void {
    $response = $this->actingAs(User::factory()->create())
        ->get('/buku?cari='.str_repeat('a', 101).'&kategori_id=99999')
        ->assertRedirect('/buku')
        ->assertSessionHasErrors(['cari', 'kategori_id']);

    $sessionCookie = $response->getCookie(config('session.cookie'));

    $this->withCookie($sessionCookie->getName(), $sessionCookie->getValue())
        ->get('/buku')->assertOk()
        ->assertSee('Kata kunci maksimal 100 karakter.')
        ->assertSee('Kategori yang dipilih tidak ditemukan.')
        ->assertSeeInOrder(['BK001', 'BK002']);
});
