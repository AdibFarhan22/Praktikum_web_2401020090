<?php

use App\Models\User;
use Database\Seeders\BukuSeeder;
use Database\Seeders\KategoriSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([KategoriSeeder::class, BukuSeeder::class]);
});

test('akses halaman buku tanpa login dialihkan ke halaman login', function (): void {
    $this->get('/buku')->assertRedirect('/login');
    $this->get('/buku/create')->assertRedirect('/login');
});

test('halaman login menampilkan form login dengan token csrf', function (): void {
    $response = $this->get('/login');

    $response->assertStatus(200);
    $response->assertSee('Login Praktikum');
    $response->assertSee('name="_token"', false);
    $response->assertSee('Masuk');
});

test('login dengan kata sandi salah menampilkan pesan generik dan mempertahankan email', function (): void {
    User::create([
        'name' => 'Mahasiswa Praktikum',
        'email' => 'mahasiswa@example.test',
        'password' => Hash::make('LatihanWeb123!'),
    ]);

    $response = $this->from('/login')->post('/login', [
        'email' => 'mahasiswa@example.test',
        'password' => 'KataSandiSalah!',
    ]);

    $response->assertRedirect('/login');
    $response->assertSessionHasErrors(['email' => 'Email atau kata sandi salah.']);
    $this->assertSame('mahasiswa@example.test', session()->getOldInput('email'));
    $this->assertNull(session()->getOldInput('password'));
    $this->assertGuest();
});

test('login dengan kredensial benar meregenerasi session dan membuka halaman buku', function (): void {
    $user = User::create([
        'name' => 'Mahasiswa Praktikum',
        'email' => 'mahasiswa@example.test',
        'password' => Hash::make('LatihanWeb123!'),
    ]);

    $this->get('/login');
    $sessionIdSebelumLogin = session()->getId();

    $response = $this->post('/login', [
        'email' => 'mahasiswa@example.test',
        'password' => 'LatihanWeb123!',
    ]);

    $response->assertRedirect('/buku');
    $this->assertAuthenticatedAs($user);
    $this->assertNotSame($sessionIdSebelumLogin, session()->getId());

    $halamanBuku = $this->get('/buku');
    $halamanBuku->assertStatus(200);
    $halamanBuku->assertSee('Masuk sebagai Mahasiswa Praktikum');
    $halamanBuku->assertSee('Keluar');
    $halamanBuku->assertSee('BK001');
    $halamanBuku->assertSee('BK002');
});

test('logout mengakhiri sesi meregenerasi token csrf dan memblokir akses buku', function (): void {
    $user = User::create([
        'name' => 'Mahasiswa Praktikum',
        'email' => 'mahasiswa@example.test',
        'password' => Hash::make('LatihanWeb123!'),
    ]);

    $this->post('/login', [
        'email' => 'mahasiswa@example.test',
        'password' => 'LatihanWeb123!',
    ]);

    $tokenSebelumLogout = session()->token();

    $logoutResponse = $this->post('/logout');

    $logoutResponse->assertRedirect('/login');
    $this->assertGuest();
    $this->assertNotSame($tokenSebelumLogout, session()->token());

    $this->get('/buku')->assertRedirect('/login');
});
