<?php

namespace Tests\Feature;

use App\Enums\IslemTuru;
use App\Models\DefterDegisikligi;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\PozisyonAyari;
use App\Models\TemettuPlani;
use App\Models\User;
use App\Models\Varlik;
use App\Services\Aile\HaneYonetimi;
use App\Services\Portfoy\PortfoyHesabi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Hesap düzeyinde "genel toplama dahil" bayrağı (ör. okul adına tutulan hesap): kapalıyken hesap kendi sayfasında tam
 * çalışır; genel toplam, dağılım, performans, zekât, temettü toplamı, para takvimi ve Defter onu saymaz.
 */
class HesapToplamDisiTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private Hesap $evde;

    private Hesap $okul;

    private Varlik $gram;

    private Varlik $nakit;

    private Varlik $hisse;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->evde = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Evde', 'sira' => 1]);
        $this->okul = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Okul', 'sira' => 2]);
        $this->gram = $this->varlik('GRAM', 'altin', 3000);
        $this->nakit = $this->varlik('TRY-NAKIT', 'nakit', null, kaynak: 'sabit');
        $this->hisse = $this->varlik('THYAO', 'hisse', 100);
        $this->actingAs($this->ben);
        $this->islem($this->evde, $this->gram, 10, 2000);  // değer 30.000
        $this->islem($this->okul, $this->gram, 2, 2500);   // değer 6.000, maliyet 5.000
        $this->islem($this->okul, $this->nakit, 4000, 1);
    }

    private function islem(Hesap $hesap, Varlik $varlik, float $miktar, ?float $fiyat, IslemTuru $tur = IslemTuru::Alis, string $tarih = '2026-10-01', array $ek = []): Islem
    {
        return Islem::create([
            'user_id' => $hesap->user_id, 'hesap_id' => $hesap->id, 'varlik_id' => $varlik->id, 'tur' => $tur,
            'miktar' => $miktar, 'birim_fiyat' => $fiyat, 'komisyon' => 0, 'tarih' => $tarih, ...$ek,
        ]);
    }

    private function disariAl(bool $dahil = false)
    {
        return $this->putJson("/api/v1/hesaplar/{$this->okul->id}", ['ad' => 'Okul', 'tur' => 'araci_kurum', 'toplama_dahil' => $dahil]);
    }

    public function test_hesap_genel_toplamdan_cikar_kendi_toplami_ve_sayfasi_ayni_kalir(): void
    {
        $this->getJson('/api/v1/ozet')->assertOk()->assertJsonPath('toplam.deger', 40000)->assertJsonPath('hesaplar.1.toplama_dahil', true);
        $this->disariAl()->assertOk()->assertJsonPath('hesap.toplama_dahil', false);

        $ozet = $this->getJson('/api/v1/ozet')->assertOk()->assertJsonPath('toplam.deger', 30000)->assertJsonPath('toplam.maliyet', 20000);
        $this->assertSame(['altin'], collect($ozet->json('dagilim'))->pluck('tur')->all());
        $this->assertSame(10.0, (float) collect($ozet->json('varliklar'))->firstWhere('varlik.id', $this->gram->id)['miktar']);

        // Hesap listede kendi değeriyle durur
        $okul = collect($ozet->json('hesaplar'))->firstWhere('ad', 'Okul');
        $this->assertFalse($okul['toplama_dahil']);
        $this->assertSame([10000.0, 1000.0, 2], [(float) $okul['deger'], (float) $okul['kz'], $okul['varlik_sayisi']]);
        $this->assertCount(2, $okul['dagilim']);
        $satirlar = collect($ozet->json('pozisyonlar'))->where('hesap_id', $this->okul->id);
        $this->assertTrue($satirlar->every(fn (array $p): bool => ! $p['dahil'] && ! $p['hesap_dahil']));

        // Hesabın kendi sayfası ve kendi performansı tam çalışır
        $this->getJson("/api/v1/hesaplar/{$this->okul->id}")->assertOk()->assertJsonPath('hesap.deger', 10000)
            ->assertJsonPath('pozisyonlar.0.dahil', true)->assertJsonPath('pozisyonlar.1.dahil', true)->assertJsonCount(2, 'islemler');
        $son = fn (?int $id): float => (float) collect(app(PortfoyHesabi::class)->gecmis($this->ben, $id, now()->subDays(3), now()))->last()['deger'];
        $this->assertEqualsWithDelta(10000, $son($this->okul->id), 0.01);
        $this->assertEqualsWithDelta(30000, $son(null), 0.01);

        // Sonradan eklenen varlık da hariçtir; satır düzeyindeki "Hariç" işareti burada geçersizdir, hesap tam sayılır
        $this->islem($this->okul, $this->hisse, 10, 90);
        $this->putJson("/api/v1/hesaplar/{$this->okul->id}/pozisyonlar/{$this->nakit->id}", ['dahil' => false])->assertOk();
        $ozet = $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 30000);
        $this->assertSame(11000.0, (float) collect($ozet->json('hesaplar'))->firstWhere('ad', 'Okul')['deger']);

        // Geri açılınca yalnız satır düzeyinde hariç olan (nakit) dışarıda kalır
        $this->disariAl(true)->assertOk();
        $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 37000);
    }

    /** "Hariç" işaretli varlık / işlem toplam dışı hesaba geçince o hesabın kendi toplamında görünür */
    public function test_haric_isaretli_varlik_ve_islem_toplam_disi_hesapta_sayilir(): void
    {
        $this->disariAl()->assertOk();
        $deger = fn (): array => [
            (float) $this->getJson("/api/v1/hesaplar/{$this->okul->id}")->assertOk()->json('hesap.deger'),
            (float) collect($this->getJson('/api/v1/hesaplar')->assertOk()->json('hesaplar'))->firstWhere('ad', 'Okul')['deger'],
            (float) collect(app(PortfoyHesabi::class)->gecmis($this->ben, $this->okul->id, now()->subDays(3), now()))->last()['deger'],
        ];
        $this->assertSame([10000.0, 10000.0, 10000.0], $deger());
        $tasi = fn (Islem $i) => $this->postJson("/api/v1/islemler/{$i->id}/tasi", ['hedef_hesap_id' => $this->okul->id])->assertOk();

        // Satırı hariç: işlem taşınır, işaret taşınmaz
        $hisse = $this->islem($this->evde, $this->hisse, 10, 90);
        $this->putJson("/api/v1/hesaplar/{$this->evde->id}/pozisyonlar/{$this->hisse->id}", ['dahil' => false])->assertOk();
        $tasi($hisse);
        $this->assertSame([11000.0, 11000.0, 11000.0], $deger());

        // İşlemi hariç
        $altin = $this->islem($this->evde, $this->gram, 1, 2000, ek: ['dahil' => false]);
        $tasi($altin);
        $this->assertTrue($altin->fresh()->dahil);
        $this->assertSame([14000.0, 14000.0, 14000.0], $deger());

        // Satırı hariç varlık "Aktar" ile gelince de
        $fon = $this->varlik('FON', 'fon', 10);
        $this->islem($this->evde, $fon, 100, 8);
        $this->putJson("/api/v1/hesaplar/{$this->evde->id}/pozisyonlar/{$fon->id}", ['dahil' => false])->assertOk();
        $this->postJson("/api/v1/hesaplar/{$this->evde->id}/pozisyonlar/{$fon->id}/aktar", ['hedef_hesap_id' => $this->okul->id, 'miktar' => 100, 'tarih' => '2026-12-15'])->assertCreated();
        $this->assertSame([15000.0, 15000.0, 15000.0], $deger());

        // Bu düzeltmeden önce işaretiyle taşınmış kayıtlar da sayılır
        Islem::whereKey($altin->id)->update(['dahil' => false]);
        PozisyonAyari::create(['hesap_id' => $this->okul->id, 'varlik_id' => $fon->id, 'dahil' => false]);
        $this->assertSame([15000.0, 15000.0, 15000.0], $deger());
        $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 30000);
    }

    /** Toplam dışı işaretli alıştan kalan aktarılınca kaynaktaki çıkış da toplam dışıdır: kendi altınınızdan düşmez */
    public function test_haric_alistan_kalan_aktarilinca_kaynak_toplami_degismez(): void
    {
        $this->disariAl()->assertOk();
        $okulAltini = $this->islem($this->evde, $this->gram, 5, 2000, ek: ['dahil' => false]);
        $this->islem($this->evde, $this->gram, 12, 3000, IslemTuru::Satis, '2026-12-10', ['dahil' => false, 'bag_turu' => 'gun']);
        $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 30000);

        $this->postJson("/api/v1/islemler/{$okulAltini->id}/tasi", ['hedef_hesap_id' => $this->okul->id])->assertUnprocessable()->assertJsonPath('kalan', 3);
        $this->postJson("/api/v1/islemler/{$okulAltini->id}/tasi", ['hedef_hesap_id' => $this->okul->id, 'kalani' => true])->assertOk();
        $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 30000);
        $this->getJson("/api/v1/hesaplar/{$this->okul->id}")->assertJsonPath('hesap.deger', 19000);
    }

    public function test_zekat_hesabi_saymaz_ve_nedenini_soyler(): void
    {
        $this->assertSame(40000.0, (float) $this->postJson('/api/v1/aile/zekat/hesapla')->assertOk()->json('brut'));
        $this->disariAl()->assertOk();
        $r = $this->postJson('/api/v1/aile/zekat/hesapla')->assertOk();
        $this->assertSame(30000.0, (float) $r->json('brut'));
        $this->assertSame(['Hesap genel toplama dahil değil'], collect($r->json('kalemler'))->where('hesap_ad', 'Okul')->pluck('dislanma_nedeni')->unique()->values()->all());
    }

    public function test_temettu_toplami_para_takvimi_ve_defter_saymaz_rapor_yazar(): void
    {
        $this->islem($this->evde, $this->hisse, 10, 90);
        $this->islem($this->okul, $this->hisse, 100, 90);
        $this->islem($this->evde, $this->hisse, 50, null, IslemTuru::Temettu, '2026-12-02', ['bag_turu' => 'temettu']);
        $this->islem($this->okul, $this->hisse, 700, null, IslemTuru::Temettu, '2026-12-03', ['bag_turu' => 'temettu']);
        foreach ([$this->evde, $this->okul] as $h) {
            TemettuPlani::create(['user_id' => $this->ben->id, 'hesap_id' => $h->id, 'varlik_id' => $this->hisse->id, 'tarih' => '2026-12-20', 'hisse_basi' => 1, 'stopaj_yuzde' => 0, 'durum' => TemettuPlani::BEKLIYOR]);
        }
        $this->disariAl()->assertOk();

        // Kayıtlar listede durur, toplama yalnız dahil hesap girer
        $r = $this->getJson('/api/v1/temettu-planlari')->assertOk()->assertJsonCount(2, 'yatanlar')->assertJsonCount(2, 'bekleyenler');
        $this->assertSame([50.0, 10.0], [(float) $r->json('yatan_bu_yil'), (float) $r->json('toplam_net')]);

        $olaylar = collect($this->getJson('/api/v1/aile/para-takvimi?ay=2026-12')->assertOk()->json('olaylar'))->where('tur', 'temettu');
        $this->assertSame([10.0], $olaylar->pluck('tutar')->map(fn ($t): float => (float) $t)->values()->all());

        $defter = $this->getJson('/api/v1/aile/defter?donem=2026-12')->assertOk()->json('defter');
        $this->assertSame(50.0, (float) $defter['temettu']['toplam']);
        $kalemler = collect($defter['yatirim']['kalemler'])->pluck('son', 'kod')->map(fn ($m): float => (float) $m);
        $this->assertSame(10.0, $kalemler['GRAM']);
        $this->assertSame(10.0, $kalemler['THYAO']);
        $this->assertFalse($kalemler->has('TRY-NAKIT'));

        // Rapor işlemi atlamaz, yanında yazar
        $md = collect(explode("\n", (string) $this->get('/api/v1/aile/rapor/dosya?bicim=md&bas=2026-10&bit=2026-12')->assertOk()->getContent()));
        $satirlar = fn (string $hesap) => $md->filter(fn (string $s): bool => preg_match('/\|\s*'.$hesap.'\s*\|/u', $s) === 1);
        $this->assertCount(4, $satirlar('Okul')); // gram, nakit, hisse, temettü
        $this->assertTrue($satirlar('Okul')->every(fn (string $s): bool => str_contains($s, 'genel toplama dahil değil')));
        $this->assertCount(3, $satirlar('Evde'));
        $this->assertFalse($satirlar('Evde')->contains(fn (string $s): bool => str_contains($s, 'genel toplama dahil değil')));
    }

    public function test_kapanmis_aydaki_islemi_defter_degisikligi_sayilmaz(): void
    {
        config(['defter.izleme' => true]);
        $this->disariAl()->assertOk();
        $this->islem($this->okul, $this->hisse, 5, 90, tarih: '2026-11-10');
        $this->assertSame(0, DefterDegisikligi::count());
        $this->islem($this->evde, $this->hisse, 5, 90, tarih: '2026-11-10');
        $this->assertSame(1, DefterDegisikligi::count());
    }

    public function test_odeme_kaynaklari_hesabin_durumunu_bildirir(): void
    {
        $this->disariAl()->assertOk();
        $hesaplar = collect($this->getJson('/api/v1/aile/odeme-kaynaklari')->assertOk()->json('hesaplar'));
        $this->assertSame(['Evde' => true, 'Okul' => false], $hesaplar->pluck('toplama_dahil', 'ad')->all());
    }

    public function test_varsayilan_dahildir_eski_istek_ayari_degistirmez_ve_dogrulanir(): void
    {
        $this->postJson('/api/v1/hesaplar', ['ad' => 'Yeni', 'tur' => 'banka'])->assertCreated()->assertJsonPath('hesap.toplama_dahil', true);
        $this->postJson('/api/v1/hesaplar', ['ad' => 'Dernek', 'tur' => 'banka', 'toplama_dahil' => false])->assertCreated()->assertJsonPath('hesap.toplama_dahil', false);
        $this->disariAl()->assertOk();
        $this->putJson("/api/v1/hesaplar/{$this->okul->id}", ['ad' => 'Okul 2', 'tur' => 'araci_kurum'])->assertOk()->assertJsonPath('hesap.toplama_dahil', false);
        $this->putJson("/api/v1/hesaplar/{$this->okul->id}", ['ad' => 'Okul', 'tur' => 'araci_kurum', 'toplama_dahil' => 'belki'])->assertJsonValidationErrors('toplama_dahil');
    }

    public function test_es_ayni_toplami_gorur_baska_hane_degistiremez(): void
    {
        $es = User::factory()->create(['hane_id' => $this->ben->fresh()->hane_id]);
        $this->disariAl()->assertOk();
        $this->actingAs($es)->getJson('/api/v1/ozet')->assertOk()->assertJsonPath('toplam.deger', 30000);

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci);
        $this->disariAl(true)->assertForbidden();
        $this->assertFalse($this->okul->fresh()->toplama_dahil);
        $this->getJson('/api/v1/ozet')->assertOk()->assertJsonPath('toplam.deger', 0);
    }
}
