<?php

namespace Tests\Feature;

use App\Models\Buku;
use App\Models\Kategori;
use App\Models\User;
use Database\Seeders\BukuSeeder;
use Database\Seeders\KategoriSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BukuModul10Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([KategoriSeeder::class, BukuSeeder::class]);
        $this->actingAs(User::factory()->admin()->create());
    }

    public function test_halaman_index_menampilkan_buku_seed_dan_kategori(): void
    {
        $response = $this->get('/buku');

        $response->assertStatus(200);
        $response->assertSee('Daftar Buku');
        $response->assertSee('BK001');
        $response->assertSee('Dasar PHP');
        $response->assertSee('BK002');
        $response->assertSee('Belajar Laravel');
        $response->assertSee('Pemrograman');
    }

    public function test_halaman_create_menampilkan_form_dan_pilihan_kategori(): void
    {
        $response = $this->get('/buku/create');

        $response->assertStatus(200);
        $response->assertSee('Tambah Buku');
        $response->assertSee('Pemrograman');
        $response->assertSee('Basis Data');
    }

    public function test_tambah_buku_valid_bk003(): void
    {
        $kategori = Kategori::where('nama', 'Basis Data')->firstOrFail();

        $response = $this->post('/buku', [
            'kode' => 'BK003',
            'judul' => 'Pengantar SQL',
            'kategori_id' => $kategori->id,
        ]);

        $response->assertRedirect('/buku');
        $response->assertSessionHas('status', 'Buku ditambahkan.');
        $this->assertDatabaseHas('bukus', [
            'kode' => 'BK003',
            'judul' => 'Pengantar SQL',
        ]);
    }

    public function test_validasi_kode_duplikat_dan_judul_kosong(): void
    {
        $kategori = Kategori::where('nama', 'Basis Data')->firstOrFail();

        // Kode BK001 sudah ada
        $responseDuplikat = $this->post('/buku', [
            'kode' => 'BK001',
            'judul' => 'Duplikat PHP',
            'kategori_id' => $kategori->id,
        ]);
        $responseDuplikat->assertSessionHasErrors(['kode']);

        // Judul kosong
        $responseKosong = $this->post('/buku', [
            'kode' => 'BK009',
            'judul' => '',
            'kategori_id' => $kategori->id,
        ]);
        $responseKosong->assertSessionHasErrors(['judul']);
    }

    public function test_halaman_edit_menampilkan_form_dengan_data_lama(): void
    {
        $buku = Buku::where('kode', 'BK001')->firstOrFail();

        $response = $this->get('/buku/'.$buku->id.'/edit');

        $response->assertStatus(200);
        $response->assertSee('Ubah Buku');
        $response->assertSee('BK001');
        $response->assertSee('Dasar PHP');
    }

    public function test_update_buku(): void
    {
        $buku = Buku::where('kode', 'BK001')->firstOrFail();
        $kategori = Kategori::where('nama', 'Pemrograman')->firstOrFail();

        $response = $this->put('/buku/'.$buku->id, [
            'kode' => 'BK001',
            'judul' => 'Dasar Pemrograman PHP Modern',
            'kategori_id' => $kategori->id,
        ]);

        $response->assertRedirect('/buku');
        $response->assertSessionHas('status', 'Buku diperbarui.');
        $this->assertDatabaseHas('bukus', [
            'id' => $buku->id,
            'kode' => 'BK001',
            'judul' => 'Dasar Pemrograman PHP Modern',
        ]);
    }

    public function test_delete_buku(): void
    {
        $buku = Buku::where('kode', 'BK001')->firstOrFail();

        $response = $this->delete('/buku/'.$buku->id);

        $response->assertRedirect('/buku');
        $response->assertSessionHas('status', 'Buku dihapus.');
        $this->assertDatabaseMissing('bukus', [
            'id' => $buku->id,
        ]);
    }
}
