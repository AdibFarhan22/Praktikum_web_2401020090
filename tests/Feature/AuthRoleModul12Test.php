<?php

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\User;
use Database\Seeders\BukuSeeder;
use Database\Seeders\KategoriSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([KategoriSeeder::class, BukuSeeder::class]);
});

test('pengguna baru default memiliki role pembaca dan gate kelola-buku hanya untuk admin', function (): void {
    $admin = User::factory()->admin()->create();
    $pembaca = User::factory()->create();

    expect($pembaca->role)->toBe('pembaca');
    expect($admin->can('kelola-buku'))->toBeTrue();
    expect($pembaca->can('kelola-buku'))->toBeFalse();
});

test('admin login melihat daftar buku lengkap dengan tautan tambah dan kolom aksi', function (): void {
    $admin = User::create([
        'name' => 'Mahasiswa Praktikum',
        'email' => 'mahasiswa@example.test',
        'password' => Hash::make('LatihanWeb123!'),
    ]);
    $admin->role = 'admin';
    $admin->save();

    $this->post('/login', [
        'email' => 'mahasiswa@example.test',
        'password' => 'LatihanWeb123!',
    ])->assertRedirect('/buku');

    $response = $this->get('/buku');

    $response->assertStatus(200);
    $response->assertSee('Masuk sebagai Mahasiswa Praktikum (admin)');
    $response->assertSee('Tambah Buku');
    $response->assertSee('Aksi');
    $response->assertSee('Ubah');
    $response->assertSee('Hapus');
});

test('pembaca login melihat daftar buku tanpa tautan tambah maupun kolom aksi', function (): void {
    $pembaca = User::create([
        'name' => 'Pembaca Uji',
        'email' => 'pembaca@example.test',
        'password' => Hash::make('BacaWeb123!'),
    ]);
    $pembaca->role = 'pembaca';
    $pembaca->save();

    $this->post('/login', [
        'email' => 'pembaca@example.test',
        'password' => 'BacaWeb123!',
    ])->assertRedirect('/buku');

    $response = $this->get('/buku');

    $response->assertStatus(200);
    $response->assertSee('Masuk sebagai Pembaca Uji (pembaca)');
    $response->assertSee('BK001');
    $response->assertSee('BK002');
    $response->assertDontSee('Tambah Buku');
    $response->assertDontSee('<th>Aksi</th>', false);
    $response->assertDontSee('Ubah');
    $response->assertDontSee('Hapus');
});

test('pembaca ditolak 403 saat mengakses seluruh route tulis buku dan data tidak berubah', function (): void {
    $pembaca = User::factory()->create();
    $buku = Buku::where('kode', 'BK001')->firstOrFail();
    $kategori = Kategori::firstOrFail();
    $jumlahAwal = Buku::count();

    $this->actingAs($pembaca);

    $this->get('/buku/create')->assertForbidden();
    $this->post('/buku', [
        'kode' => 'BK999',
        'judul' => 'Percobaan Pembaca',
        'kategori_id' => $kategori->id,
    ])->assertForbidden();
    $this->get('/buku/'.$buku->id.'/edit')->assertForbidden();
    $this->put('/buku/'.$buku->id, [
        'kode' => 'BK001',
        'judul' => 'Diubah Pembaca',
        'kategori_id' => $kategori->id,
    ])->assertForbidden();
    $this->delete('/buku/'.$buku->id)->assertForbidden();

    expect(Buku::count())->toBe($jumlahAwal);
    $this->assertDatabaseHas('bukus', [
        'id' => $buku->id,
        'judul' => 'Dasar PHP',
    ]);
});

test('tamu tanpa login dialihkan ke halaman login pada seluruh route buku', function (): void {
    $buku = Buku::where('kode', 'BK001')->firstOrFail();

    $this->get('/buku')->assertRedirect('/login');
    $this->get('/buku/create')->assertRedirect('/login');
    $this->post('/buku', [])->assertRedirect('/login');
    $this->get('/buku/'.$buku->id.'/edit')->assertRedirect('/login');
    $this->put('/buku/'.$buku->id, [])->assertRedirect('/login');
    $this->delete('/buku/'.$buku->id)->assertRedirect('/login');
});

test('admin ditolak validasi saat mengirim kode duplikat atau kategori tidak valid', function (): void {
    $admin = User::factory()->admin()->create();
    $kategori = Kategori::firstOrFail();

    $this->actingAs($admin);

    $this->from('/buku/create')->post('/buku', [
        'kode' => 'BK001',
        'judul' => 'Kode Duplikat',
        'kategori_id' => $kategori->id,
    ])->assertSessionHasErrors(['kode']);

    $this->from('/buku/create')->post('/buku', [
        'kode' => 'BK008',
        'judul' => 'Kategori Tidak Ada',
        'kategori_id' => 99999,
    ])->assertSessionHasErrors(['kategori_id']);
});

test('judul berisi tag html di-escape oleh blade dan tidak dirender sebagai html mentah', function (): void {
    $admin = User::factory()->admin()->create();
    $pembaca = User::factory()->create();
    $kategori = Kategori::firstOrFail();

    $this->actingAs($admin)->post('/buku', [
        'kode' => 'BK010',
        'judul' => '<b>Uji</b>',
        'kategori_id' => $kategori->id,
    ])->assertRedirect('/buku');

    $this->assertDatabaseHas('bukus', [
        'kode' => 'BK010',
        'judul' => '<b>Uji</b>',
    ]);

    $response = $this->actingAs($pembaca)->get('/buku');
    $response->assertStatus(200);
    $response->assertSee('<b>Uji</b>');
    $response->assertDontSee('<b>Uji</b>', false);
});

test('pembaca tetap mendapat 403 pada id buku yang tidak ada sehingga tidak membocorkan keberadaan data', function (): void {
    $pembaca = User::factory()->create();
    $admin = User::factory()->admin()->create();

    $this->actingAs($pembaca)->get('/buku/9999/edit')->assertForbidden();
    $this->actingAs($pembaca)->put('/buku/9999', [])->assertForbidden();
    $this->actingAs($pembaca)->delete('/buku/9999')->assertForbidden();

    $this->actingAs($admin)->get('/buku/9999/edit')->assertNotFound();
});
