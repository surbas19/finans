<?php

namespace Tests\Feature;

use App\Enums\EkstreDurumu;
use App\Enums\KartIslemDurumu;
use App\Enums\KartIslemTuru;
use App\Models\Ekstre;
use App\Models\HaneUyesi;
use App\Models\KartIslemi;
use App\Models\User;
use App\Services\Aile\HaneYonetimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Bütçe → Taksitler: ayın taksitleri (geçen aylardan kalan n ≥ 2 / bu ay yeni 1/N), gelecek ay; ekstresi olmayan ay
 * önceki ekstreden tahmin edilir; biten taksit gelecek aya geçmez; elle taksit satırı; hane izolasyonu.
 */
class TaksitTakibiTest extends TestCase
{
    use RefreshDatabase;

    private User $ben;

    private int $kart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->actingAs($this->ben);
        $this->kart = $this->kartEkle('Bonus');
    }

    private function kartEkle(string $ad): int
    {
        $banka = $this->postJson('/api/v1/aile/bankalar', ['ad' => 'Banka '.$ad])->assertCreated()->json('banka.id');
        $uye = HaneUyesi::where('user_id', $this->ben->id)->value('id');

        return $this->postJson('/api/v1/aile/kartlar', ['banka_id' => $banka, 'sahip_uye_id' => $uye, 'ad' => $ad, 'kesim_gunu' => 1, 'son_odeme_gunu' => 11])
            ->assertCreated()->json('kart.id');
    }

    /** Ayı (son ödeme ayı) `$ay` olan onaylı ekstre */
    private function ekstre(string $ay, ?int $kart = null): Ekstre
    {
        return Ekstre::create([
            'hane_id' => $this->ben->hane_id, 'kart_id' => $kart ?? $this->kart, 'durum' => EkstreDurumu::Onaylandi,
            'kesim_tarihi' => Carbon::parse($ay.'-01')->subMonth()->setDay(28)->toDateString(), 'son_odeme_tarihi' => $ay.'-11',
        ]);
    }

    private function satir(Ekstre $ekstre, string $aciklama, float $tutar, int $no, int $sayi, array $ek = []): KartIslemi
    {
        return KartIslemi::create([
            'hane_id' => $this->ben->hane_id, 'kart_id' => $ekstre->kart_id, 'ekstre_id' => $ekstre->id, 'durum' => KartIslemDurumu::Onayli,
            'islem_tarihi' => '2026-06-15', 'aciklama' => $aciklama, 'tutar' => $tutar, 'tur' => KartIslemTuru::Harcama,
            'taksit_no' => $no, 'taksit_sayisi' => $sayi, 'rapor_donemi' => $ekstre->ay(), ...$ek,
        ]);
    }

    public function test_devreden_yeni_ve_gelecek_ay(): void
    {
        $aralik = $this->ekstre('2026-12');
        $this->satir($aralik, 'TELEFON', 1250, 4, 12, ['taksit_kalan' => 10000]);
        $this->satir($aralik, 'BUZDOLABI', 2100, 9, 9);
        $this->satir($aralik, 'KOLTUK', 3250.5, 1, 6, ['taksit_toplam' => 19503]);
        // Taksitsiz harcama ve taksitli iade sayılmaz
        $this->satir($aralik, 'MARKET', 400, 1, 1);
        $this->satir($aralik, 'IADE', 100, 1, 3, ['tur' => KartIslemTuru::Iade]);

        $r = $this->getJson('/api/v1/aile/taksitler?ay=2026-12')->assertOk();
        $r->assertJsonPath('etiket', 'Aralık 2026')
            ->assertJsonPath('bu_ay.toplam', 6600.5)->assertJsonPath('bu_ay.adet', 3)->assertJsonPath('bu_ay.tahmini', false)
            ->assertJsonPath('bu_ay.biten_adet', 1)
            // Telefon kalan 10.000 (ekstreden) + koltuk 5 × 3.250,50 + buzdolabı 0
            ->assertJsonPath('bu_ay.kalan_borc', 26252.5)->assertJsonPath('bu_ay.kalan_tahmini', true)
            ->assertJsonPath('devreden.toplam', 3350)->assertJsonPath('devreden.adet', 2)
            ->assertJsonPath('yeni.toplam', 3250.5)->assertJsonPath('yeni.adet', 1)
            ->assertJsonPath('yeni.kalemler.0.aciklama', 'KOLTUK')->assertJsonPath('yeni.kalemler.0.toplam_borc', 19503)
            ->assertJsonPath('yeni.kalemler.0.toplam_tahmini', false);
        // Kalemler aya düşene göre büyükten küçüğe; biten taksit işaretli
        $this->assertSame(['BUZDOLABI', 'TELEFON'], array_column($r->json('devreden.kalemler'), 'aciklama'));
        $this->assertTrue($r->json('devreden.kalemler.0.son'));
        $this->assertFalse($r->json('devreden.kalemler.1.kalan_tahmini'));

        // Ocak ekstresi yok: Aralık'tan tahmin, buzdolabı (9/9) bitti
        $r->assertJsonPath('gelecek.donem', '2027-01')->assertJsonPath('gelecek.etiket', 'Ocak 2027')
            ->assertJsonPath('gelecek.toplam', 4500.5)->assertJsonPath('gelecek.adet', 2)->assertJsonPath('gelecek.tahmini', true);
        $gelecek = collect($r->json('gelecek.kalemler'))->keyBy('aciklama');
        $this->assertSame(5, $gelecek['TELEFON']['taksit_no']);
        $this->assertSame(2, $gelecek['KOLTUK']['taksit_no']);
        $this->assertTrue($gelecek['KOLTUK']['tahmini']);
        $this->assertSame(4, $gelecek['KOLTUK']['kalan_adet']);
    }

    public function test_ekstresi_yuklenmemis_ay_onceki_ekstreden_tahmin_edilir_yuklenince_gercek(): void
    {
        $ekim = $this->ekstre('2026-10');
        $this->satir($ekim, 'TATIL', 1000, 5, 6);
        $this->satir($ekim, 'LAPTOP', 2000, 6, 6);

        // Kasım ve Aralık ekstresi yok: Ekim'den 1 ve 2 ay ilerletilir
        $r = $this->getJson('/api/v1/aile/taksitler?ay=2026-11')->assertOk();
        $r->assertJsonPath('bu_ay.adet', 1)->assertJsonPath('bu_ay.tahmini', true)
            ->assertJsonPath('devreden.kalemler.0.aciklama', 'TATIL')->assertJsonPath('devreden.kalemler.0.taksit_no', 6)
            ->assertJsonPath('devreden.kalemler.0.son', true)
            ->assertJsonPath('gelecek.adet', 0)->assertJsonPath('gelecek.toplam', 0);

        // Kasım ekstresi yüklenince gerçek satırlar (tahmin değil)
        $kasim = $this->ekstre('2026-11');
        $this->satir($kasim, 'TATIL', 1000, 6, 6);
        $this->satir($kasim, 'YENI TV', 1500, 1, 3);
        $this->getJson('/api/v1/aile/taksitler?ay=2026-11')->assertOk()
            ->assertJsonPath('bu_ay.adet', 2)->assertJsonPath('bu_ay.tahmini', false)
            ->assertJsonPath('yeni.kalemler.0.aciklama', 'YENI TV')
            ->assertJsonPath('gelecek.adet', 1)->assertJsonPath('gelecek.kalemler.0.taksit_no', 2);

        // İlk ekstreden önceki ay boş
        $this->getJson('/api/v1/aile/taksitler?ay=2026-09')->assertOk()->assertJsonPath('bu_ay.adet', 0);
    }

    public function test_kartlar_ayri_ayri_ve_elle_taksit_satiri(): void
    {
        $world = $this->kartEkle('World');
        $this->satir($this->ekstre('2026-12'), 'TELEFON', 1000, 2, 3);
        // World'ün Aralık ekstresi yok, Kasım'dan tahmin
        $this->satir($this->ekstre('2026-11', $world), 'BISIKLET', 700, 1, 4);
        // Bonus'a ekstreye girmemiş elle taksit (Aralık ayına)
        $this->postJson('/api/v1/aile/kart-islemleri', [
            'kart_id' => $this->kart, 'islem_tarihi' => '2026-12-05', 'aciklama' => 'SAAT', 'tutar' => 300, 'tur' => 'harcama',
            'taksit_no' => 1, 'taksit_sayisi' => 2,
        ])->assertCreated();

        $r = $this->getJson('/api/v1/aile/taksitler?ay=2026-12')->assertOk();
        $bu = collect([...$r->json('devreden.kalemler'), ...$r->json('yeni.kalemler')])->keyBy('aciklama');
        $this->assertEqualsCanonicalizing(['TELEFON', 'BISIKLET', 'SAAT'], $bu->keys()->all());
        $this->assertSame(2, $bu['BISIKLET']['taksit_no']);
        $this->assertTrue($bu['BISIKLET']['tahmini']);
        $this->assertSame('World', $bu['BISIKLET']['kart_ad']);
        $this->assertFalse($bu['SAAT']['tahmini']);
        $r->assertJsonPath('bu_ay.toplam', 2000)->assertJsonPath('bu_ay.tahmini', true);

        // Ocak: telefon 3/3, bisiklet 3/4, saat 2/2 (hepsi tahmini)
        $gelecek = collect($r->json('gelecek.kalemler'))->keyBy('aciklama');
        $this->assertSame(3, $gelecek['TELEFON']['taksit_no']);
        $this->assertSame(3, $gelecek['BISIKLET']['taksit_no']);
        $this->assertSame(2, $gelecek['SAAT']['taksit_no']);
        $r->assertJsonPath('gelecek.toplam', 2000);
    }

    public function test_varsayilan_bu_ay_ve_gecersiz_ay(): void
    {
        $this->getJson('/api/v1/aile/taksitler')->assertOk()->assertJsonPath('donem', '2026-12');
        $this->getJson('/api/v1/aile/taksitler?ay=2026-13')->assertJsonValidationErrors('ay');
    }

    public function test_baska_hane_taksitleri_goremez(): void
    {
        $this->satir($this->ekstre('2026-12'), 'TELEFON', 1000, 2, 3);

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci);
        $this->getJson('/api/v1/aile/taksitler?ay=2026-12')->assertOk()
            ->assertJsonPath('bu_ay.adet', 0)->assertJsonPath('gelecek.adet', 0);

        // Hanesi olmayan kullanıcı da göremez
        $this->actingAs(User::factory()->create());
        $this->getJson('/api/v1/aile/taksitler?ay=2026-12')->assertOk()->assertJsonPath('bu_ay.adet', 0);
    }
}
