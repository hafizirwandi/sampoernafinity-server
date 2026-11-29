<?php

namespace Database\Seeders;

use App\Models\Feature;
use App\Models\OverlayTemplate;
use App\Models\Package;
use Illuminate\Database\Seeder;

class OverlayTemplateSeeder extends Seeder
{
    /**
     * Style catalog for the desktop overlays. The visual design of each key
     * lives in the desktop app (electron/overlay-page/goal.html); this table
     * only decides names, order, and free vs. Pro — editable in Admin.
     */
    public function run(): void
    {
        $likeStyles = [
            ['like-01', 'Classic Bar', 'Bar progres miring bergaya klasik.'],
            ['like-02', 'Neon Glow', 'Garis neon menyala dengan efek glow.'],
            ['like-03', 'Glass Card', 'Kartu kaca buram dengan bar tipis.'],
            ['like-04', 'Heart Fill', 'Hati besar yang terisi sesuai progres.'],
            ['like-05', 'Circle Ring', 'Cincin progres melingkar.'],
            ['like-06', 'Minimal Line', 'Teks bersih dengan garis tipis.'],
            ['like-07', 'Arcade Pixel', 'Bar bergaya game retro 8-bit.'],
            ['like-08', 'Sunset Gradient', 'Gradasi oranye-merah muda yang hangat.'],
            ['like-09', 'Battery', 'Indikator baterai yang terisi.'],
            ['like-10', 'Ticker Badge', 'Lencana ringkas dengan angka besar.'],
        ];

        $shareStyles = [
            ['share-01', 'Rocket Launch', 'Roket melaju di lintasan menuju bendera target.'],
            ['share-02', 'Paper Plane', 'Pesawat kertas terbang di jalur putus-putus.'],
            ['share-03', 'Split Flap', 'Papan angka ala bandara.'],
            ['share-04', 'Megaphone Card', 'Kartu dengan ikon megafon dan bar vertikal.'],
            ['share-05', 'Speed Gauge', 'Speedometer setengah lingkaran.'],
            ['share-06', 'Tick Ruler', 'Pil progres dengan garis skala tiap 10%.'],
            ['share-07', 'Liquid Wave', 'Kotak yang terisi cairan bergelombang.'],
            ['share-08', 'Corner Ribbon', 'Pita miring dengan garis progres.'],
            ['share-09', 'Dot Trail', '10 titik besar yang menyala bertahap.'],
            ['share-10', 'Bold Outline', 'Persentase besar bergaris tepi tebal.'],
        ];

        $followStyles = [
            ['follow-01', 'Avatar Row', 'Barisan avatar yang terisi satu per satu.'],
            ['follow-02', 'Shield Badge', 'Lencana perisai dengan persentase.'],
            ['follow-03', 'Thermometer', 'Termometer yang naik sesuai progres.'],
            ['follow-04', 'Stair Steps', 'Anak tangga yang menyala bertahap.'],
            ['follow-05', 'Pulse Card', 'Kartu dengan ikon follow berdenyut.'],
            ['follow-06', 'Tower', 'Kolom vertikal tinggi yang terisi.'],
            ['follow-07', 'Retro TV', 'Layar CRT dengan garis scanline.'],
            ['follow-08', 'Ticket Stub', 'Tiket sobek dengan penghitung.'],
            ['follow-09', 'Star Rating', 'Lima bintang yang terisi.'],
            ['follow-10', 'Countdown', 'Sisa follow menuju target, angka besar.'],
        ];

        // Leaderboards: Top Pemberi Like and Top Pengirim Gift share the 10
        // layouts (each with its own icon/accent), keyed per widget so the
        // admin can price them independently.
        $boardLayouts = [
            ['Podium', 'Podium juara 1-2-3 dengan daftar di bawahnya.'],
            ['Clean List', 'Daftar rapi dengan avatar dan nilai.'],
            ['Glass Panel', 'Panel kaca buram dengan peringkat.'],
            ['Neon Ranks', 'Peringkat dengan garis neon menyala.'],
            ['Bar Race', 'Bar horizontal sepanjang nilai masing-masing.'],
            ['Trophy Cards', 'Kartu berjajar dengan piala emas-perak-perunggu.'],
            ['Arcade Scores', 'Papan skor game retro 8-bit.'],
            ['Ribbon Tags', 'Pita miring per peringkat.'],
            ['Ticker Row', 'Satu baris memanjang ala running text.'],
            ['Crown Spotlight', 'Juara 1 besar bermahkota, sisanya kecil.'],
        ];
        $likerStyles = [];
        $gifterStyles = [];
        foreach ($boardLayouts as $i => [$name, $description]) {
            $n = str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT);
            $likerStyles[] = ["likers-{$n}", $name, $description];
            $gifterStyles[] = ["gifters-{$n}", $name, $description];
        }

        $chatStyles = [
            ['chat-01', 'Classic Bubbles', 'Gelembung chat gelap dengan avatar.'],
            ['chat-02', 'Minimal Lines', 'Teks bersih tanpa latar, bayangan tipis.'],
            ['chat-03', 'Glass Cards', 'Kartu kaca buram per pesan.'],
            ['chat-04', 'Neon Chat', 'Nama berwarna neon menyala.'],
            ['chat-05', 'Messenger', 'Gelembung ala aplikasi pesan.'],
            ['chat-06', 'Terminal', 'Gaya terminal hijau monospace.'],
            ['chat-07', 'Pill Stream', 'Pil memanjang berwarna per pesan.'],
            ['chat-08', 'Comic', 'Balon komik dengan garis tebal.'],
            ['chat-09', 'Side Accent', 'Garis aksen merah di sisi kiri.'],
            ['chat-10', 'Big Highlight', 'Satu pesan terbaru tampil besar.'],
        ];

        $timerStyles = [
            ['timer-01', 'Digital Slab', 'Angka digital besar di panel gelap.'],
            ['timer-02', 'Neon Clock', 'Angka neon menyala.'],
            ['timer-03', 'Flip Clock', 'Kartu angka ala jam flip.'],
            ['timer-04', 'Glass Card', 'Kartu kaca dengan riwayat tambahan waktu.'],
            ['timer-05', 'Ring Countdown', 'Cincin yang menyusut seiring waktu.'],
            ['timer-06', 'Minimal Text', 'Teks waktu bersih dengan bayangan.'],
            ['timer-07', 'Arcade', 'Gaya game retro 8-bit.'],
            ['timer-08', 'Sunset Pill', 'Pil gradasi oranye-merah muda.'],
            ['timer-09', 'Hourglass', 'Jam pasir yang pasirnya berkurang.'],
            ['timer-10', 'Wide Banner', 'Banner lebar dengan label SUBATHON.'],
        ];

        $giftFxStyles = [
            ['giftfx-01', 'Pop Card', 'Kartu muncul dari bawah dengan gambar gift.'],
            ['giftfx-02', 'Neon Burst', 'Cahaya neon meledak di belakang gift.'],
            ['giftfx-03', 'Banner Slide', 'Banner meluncur dari kiri.'],
            ['giftfx-04', 'Big Center', 'Gift besar di tengah layar dengan pantulan.'],
            ['giftfx-05', 'Confetti', 'Hujan konfeti bersama kartu gift.'],
            ['giftfx-06', 'Minimal Toast', 'Notifikasi kecil yang ringkas.'],
            ['giftfx-07', 'Arcade', 'Tulisan NEW GIFT berkedip gaya retro.'],
            ['giftfx-08', 'Glass Bubble', 'Gelembung kaca bulat berisi gift.'],
            ['giftfx-09', 'Ribbon Drop', 'Pita turun dari atas.'],
            ['giftfx-10', 'Combo Spotlight', 'Sorotan dengan angka combo besar.'],
        ];

        $voteStyles = [
            ['vote-01', 'Classic Bars', 'Bar horizontal dengan persentase per pilihan.'],
            ['vote-02', 'Versus Split', 'Satu bar terbagi — cocok untuk duel 2 pilihan.'],
            ['vote-03', 'Glass Card', 'Kartu kaca dengan daftar pilihan.'],
            ['vote-04', 'Neon Bars', 'Bar neon menyala.'],
            ['vote-05', 'Columns', 'Grafik kolom vertikal.'],
            ['vote-06', 'Donut', 'Diagram donat dengan legenda.'],
            ['vote-07', 'Arcade', 'Papan skor game retro 8-bit.'],
            ['vote-08', 'Pill Chips', 'Pil berisi progres per pilihan.'],
            ['vote-09', 'Battle Cards', 'Kartu besar per pilihan dengan gambar gift.'],
            ['vote-10', 'Ticker Banner', 'Satu baris memanjang ala breaking news.'],
        ];

        $ttsStyles = [
            ['tts-01', 'Classic Card', 'Kartu gelap dengan ikon speaker.'],
            ['tts-02', 'Neon Glow', 'Teks neon menyala.'],
            ['tts-03', 'Glass', 'Kartu kaca buram.'],
            ['tts-04', 'Speech Bubble', 'Balon percakapan dengan avatar.'],
            ['tts-05', 'Movie Subtitle', 'Subtitle film di bagian bawah.'],
            ['tts-06', 'Karaoke', 'Kata menyala satu per satu saat dibacakan.'],
            ['tts-07', 'RPG Dialog', 'Kotak dialog game retro.'],
            ['tts-08', 'Gradient Pill', 'Pil gradasi oranye-merah muda.'],
            ['tts-09', 'Minimal Shadow', 'Teks polos dengan bayangan tebal.'],
            ['tts-10', 'News Lower Third', 'Lower-third ala berita TV.'],
        ];

        foreach ([
            'goal-like' => $likeStyles,
            'goal-share' => $shareStyles,
            'goal-follow' => $followStyles,
            'top-likers' => $likerStyles,
            'top-gifters' => $gifterStyles,
            'chat' => $chatStyles,
            'subathon' => $timerStyles,
            'gift-alert' => $giftFxStyles,
            'voting' => $voteStyles,
            'tts' => $ttsStyles,
        ] as $widget => $styles) {
            foreach ($styles as $index => [$key, $name, $description]) {
                OverlayTemplate::firstOrCreate(
                    ['widget' => $widget, 'key' => $key],
                    [
                        'name' => $name,
                        'description' => $description,
                        // Only the first style of each widget ships free; the admin can change this.
                        'is_free' => $index === 0,
                        'is_active' => true,
                        'sort_order' => $index,
                    ]
                );
            }
        }

        // Make the Pro feature part of the starter packages so a subscriber
        // can actually use Pro styles out of the box (adjustable in Admin → Paket).
        $feature = Feature::query()->where('key', OverlayTemplate::PRO_FEATURE)->first();
        if ($feature) {
            Package::query()->whereIn('slug', ['basic', 'pro'])->get()
                ->each(fn (Package $package) => $package->features()->syncWithoutDetaching([$feature->id]));
        }
    }
}
