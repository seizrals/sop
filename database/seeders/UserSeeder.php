<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    /**
     * Kata sandi awal untuk seluruh akun baru.
     * Disarankan setiap pengguna mengganti kata sandinya setelah login pertama.
     */
    public const DEFAULT_PASSWORD = 'SoperaBps2026';

    /**
     * Domain email resmi instansi.
     */
    public const EMAIL_DOMAIN = 'bps.go.id';

    /**
     * Akun contoh lama yang digantikan oleh akun resmi.
     *
     * @var array<int, string>
     */
    public const LEGACY_EMAILS = [
        'admin@sop-bps.local',
        'ketua.produksi@sop-bps.local',
        'anggota.social@sop-bps.local',
        'kepala@sop-bps.local',
        'ketua.ipds@sop-bps.local',
    ];

    /**
     * Daftar akun resmi pegawai BPS Kabupaten Gorontalo Utara.
     * Setiap akun memiliki `email` (<username>@bps.go.id) dan `username` biasa,
     * sehingga pengguna dapat login memakai salah satunya.
     *
     * @return array<int, array{name: string, username: string, email: string, nip: string|null, position: string, role: string, team: string|null}>
     */
    public static function accounts(): array
    {
        $domain = self::EMAIL_DOMAIN;

        return [
            ['name' => 'Depit Rudianto, S.ST, M.Ec.Dev.', 'username' => 'depit.rudianto', 'email' => "depit.rudianto@{$domain}", 'nip' => '198606302009121003', 'position' => 'Kepala BPS Kabupaten/Kota', 'role' => 'kepala', 'team' => null],
            ['name' => 'Azis Panigoro, S.E.', 'username' => 'azis.panigoro', 'email' => "azis.panigoro@{$domain}", 'nip' => '197910312011011006', 'position' => 'Kepala Subbagian Umum', 'role' => 'ketua_tim', 'team' => 'umum'],
            ['name' => 'Insih Mohune, S.P., M.Si.', 'username' => 'insih.mohune', 'email' => "insih.mohune@{$domain}", 'nip' => '198309242010032001', 'position' => 'Ketua Tim Sosial', 'role' => 'ketua_tim', 'team' => 'sosial'],
            ['name' => 'Munif Widodo, S.E.', 'username' => 'munif.widodo', 'email' => "munif.widodo@{$domain}", 'nip' => '198211092011011013', 'position' => 'Ketua Tim Distribusi', 'role' => 'ketua_tim', 'team' => 'distribusi'],
            ['name' => 'Safaruddin, S.Si.', 'username' => 'safaruddin', 'email' => "safaruddin@{$domain}", 'nip' => '198810082014031003', 'position' => 'Ketua Tim Produksi', 'role' => 'ketua_tim', 'team' => 'produksi'],
            ['name' => 'Intan Rosiana, SST', 'username' => 'intan.rosiana', 'email' => "intan.rosiana@{$domain}", 'nip' => '199503192017012001', 'position' => 'Ketua Tim Neraca', 'role' => 'ketua_tim', 'team' => 'neraca'],
            ['name' => 'Andrianto Saputra, SST', 'username' => 'andrianto.saputra', 'email' => "andrianto.saputra@{$domain}", 'nip' => '199507172018021001', 'position' => 'Ketua Tim IPDS', 'role' => 'ketua_tim', 'team' => 'ipds'],
            ['name' => 'Riswanto Desei, S.E.', 'username' => 'riswanto.desei', 'email' => "riswanto.desei@{$domain}", 'nip' => '198311022009111000', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Ainur Rosyidah, S.Tr.Stat.', 'username' => 'ainur.rosyidah', 'email' => "ainur.rosyidah@{$domain}", 'nip' => '199807272021042001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Dwi Elly Noviani, S.Tr.Stat.', 'username' => 'dwi.noviani', 'email' => "dwi.noviani@{$domain}", 'nip' => '199711162021042001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Choirul Ummah, S.Tr.Stat.', 'username' => 'choirul.ummah', 'email' => "choirul.ummah@{$domain}", 'nip' => '199808062022012001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Arianti Nur Faizah, S.Tr.Stat.', 'username' => 'arianti.faizah', 'email' => "arianti.faizah@{$domain}", 'nip' => '199809202022012001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Rahmat Molotolo, S.E.', 'username' => 'rahmat.molotolo', 'email' => "rahmat.molotolo@{$domain}", 'nip' => '198412202009011010', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Ahdiyaty Rahmi A. Suaib, S.Tr.Stat.', 'username' => 'ahdiyaty.suaib', 'email' => "ahdiyaty.suaib@{$domain}", 'nip' => '199909032023022001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Hansir Husa, A.Md.Stat.', 'username' => 'hansir.husa', 'email' => "hansir.husa@{$domain}", 'nip' => '199805142019121001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Aan, A.Md.Komp', 'username' => 'aan', 'email' => "aan@{$domain}", 'nip' => '199111202024211001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Hary Rhomadon, S.Tr.Stat.', 'username' => 'hary.rhomadon', 'email' => "hary.rhomadon@{$domain}", 'nip' => '200012132023101004', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Alfath Dias Farras, S.Tr.Stat.', 'username' => 'alfath.farras', 'email' => "alfath.farras@{$domain}", 'nip' => null, 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Muhammad Sabri Ekie, S.Tr.Stat.', 'username' => 'muhammad.ekie', 'email' => "muhammad.ekie@{$domain}", 'nip' => '200103102023101002', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Kinanthi Ilham Pradastika, S.Tr.Stat.', 'username' => 'kinanthi.pradastika', 'email' => "kinanthi.pradastika@{$domain}", 'nip' => '200202042024122001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Nabil Arbain, S.Tr.Stat.', 'username' => 'nabil.arbain', 'email' => "nabil.arbain@{$domain}", 'nip' => '200207192024121003', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Gusvia Choiri Nisa, S.Tr.Stat.', 'username' => 'gusvia.nisa', 'email' => "gusvia.nisa@{$domain}", 'nip' => '200208102024122001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Anita Ambarsari, S.Tr.Stat.', 'username' => 'anita.ambarsari', 'email' => "anita.ambarsari@{$domain}", 'nip' => '200210102024122001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Seizra Aulia Salsabila, S.Tr.Stat.', 'username' => 'seizra.salsabila', 'email' => "seizra.salsabila@{$domain}", 'nip' => '200210072026032001', 'position' => 'Admin', 'role' => 'admin', 'team' => null],
            ['name' => 'Ria Indriani, A.Md.Stat.', 'username' => 'ria.indriani', 'email' => "ria.indriani@{$domain}", 'nip' => '200206022026032000', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Mutiara Nur Tsani Helfiana, S.Tr.Stat.', 'username' => 'mutiara.helfiana', 'email' => "mutiara.helfiana@{$domain}", 'nip' => '200112022026032001', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Abdul Karim Frans', 'username' => 'abdul.frans', 'email' => "abdul.frans@{$domain}", 'nip' => '198110232025211028', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Herdi Tomayahu', 'username' => 'herdi.tomayahu', 'email' => "herdi.tomayahu@{$domain}", 'nip' => '199306092025211034', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Yakob Kuslin', 'username' => 'yakob.kuslin', 'email' => "yakob.kuslin@{$domain}", 'nip' => '198905102025211064', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
            ['name' => 'Bagas Suratno Putra', 'username' => 'bagas.putra', 'email' => "bagas.putra@{$domain}", 'nip' => '200110092025211008', 'position' => 'Anggota', 'role' => 'anggota_tim', 'team' => null],
        ];
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $teamIds = Team::query()->pluck('id', 'code');

        foreach (self::accounts() as $account) {
            $user = User::firstOrNew(['email' => $account['email']]);

            $user->fill([
                'name' => $account['name'],
                'username' => $account['username'],
                'nip' => $account['nip'],
                'position' => $account['position'],
                'role' => $account['role'],
                'team_id' => $account['team'] ? $teamIds->get($account['team']) : null,
                'is_active' => true,
            ]);

            // Kata sandi hanya diisi untuk akun baru agar tidak mengubah
            // kata sandi yang sudah diganti oleh pengguna saat seeder dijalankan ulang.
            if (! $user->exists) {
                $user->password = Hash::make(self::DEFAULT_PASSWORD);
            }

            $user->save();
        }

        // Hapus akun contoh lama yang sudah digantikan akun resmi.
        User::query()->whereIn('email', self::LEGACY_EMAILS)->delete();

        // Bersihkan sisa akun format lama yang memakai username sebagai email
        // (mis. depit.rudianto) agar tidak ada duplikat tanpa domain.
        $officialEmails = collect(self::accounts())->pluck('email')->all();
        User::query()
            ->whereNull('username')
            ->whereNotIn('email', $officialEmails)
            ->where('email', 'not like', '%@%')
            ->delete();
    }
}
