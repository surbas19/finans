<?php

namespace Tests\Feature;

use App\Enums\EkstreDurumu;
use App\Models\Borc;
use App\Models\Ekstre;
use App\Models\Fatura;
use App\Models\Fiyat;
use App\Models\HaneUyesi;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\User;
use App\Services\Aile\HaneYonetimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Para takvimi (ana sayfa "Ay saati"): bütün kaynaklardan günü belli olaylar, durumları, önümüzdeki 10 günün toplamı;
 * hiçbir şey yazmaz, başka hane göremez.
 */
class ParaTakvimiTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private int $banka;

    private int $uye;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-23 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->actingAs($this->ben);
        $this->banka = $this->postJson('/api/v1/aile/bankalar', ['ad' => 'Garanti'])->json('banka.id');
        $this->uye = HaneUyesi::where('user_id', $this->ben->id)->value('id');
    }

    private function kart(string $ad): int
    {
        return $this->postJson('/api/v1/aile/kartlar', ['banka_id' => $this->banka, 'sahip_uye_id' => $this->uye, 'ad' => $ad])->assertCreated()->json('kart.id');
    }

    private function ekstre(int $kart, string $sonOdeme, float $borc, bool $odendi = false, EkstreDurumu $durum = EkstreDurumu::Onaylandi): Ekstre
    {
        return Ekstre::create(['hane_id' => $this->ben->hane_id, 'kart_id' => $kart, 'durum' => $durum, 'son_odeme_tarihi' => $sonOdeme, 'donem_borcu' => $borc, 'asgari_odeme' => $borc / 5, 'odendi' => $odendi]);
    }

    private function fatura(string $ad, string $sonOdeme, float $tutar, string $durum = 'bekliyor'): int
    {
        $tur = $this->getJson('/api/v1/aile/fatura-turleri')->json('turler.0.id');
        $saglayici = $this->postJson('/api/v1/aile/saglayicilar', ['ad' => $ad, 'fatura_turu_id' => $tur])->assertCreated()->json('saglayici.id');

        return $this->postJson('/api/v1/aile/faturalar', ['saglayici_id' => $saglayici, 'hizmet_donemi' => '2026-12', 'tutar' => $tutar, 'son_odeme_tarihi' => $sonOdeme, 'durum' => $durum, 'odeme_tarihi' => $durum === 'odendi' ? '2026-12-10' : null])->assertCreated()->json('fatura.id');
    }

    /** @return array<string, array<string, mixed>> anahtar => olay */
    private function olaylar(TestResponse $r, string $yol = 'olaylar'): array
    {
        return collect($r->assertOk()->json($yol))->keyBy('anahtar')->all();
    }

    private function takvim(string $ay = '2026-12'): TestResponse
    {
        return $this->getJson("/api/v1/aile/para-takvimi?ay={$ay}");
    }

    public function test_kart_borcu_ve_fatura_gunlerinde_durumuyla_gorunur(): void
    {
        $bonus = $this->ekstre($this->kart('Bonus'), '2026-12-20', 18420);
        $axess = $this->ekstre($this->kart('Axess Kart'), '2026-12-26', 9480.55);
        $odenen = $this->ekstre($this->kart('World'), '2026-12-05', 300, odendi: true);
        $this->ekstre($this->kart('Taslak'), '2026-12-28', 50, durum: EkstreDurumu::Taslak);
        $this->ekstre($this->kart('Borcsuz'), '2026-12-28', 0);
        $bekleyen = $this->fatura('Enerjisa', '2026-12-24', 910);
        $odenmis = $this->fatura('ISKI', '2026-12-12', 400, 'odendi');

        $r = $this->takvim();
        $r->assertJsonPath('donem', '2026-12')->assertJsonPath('bugun', '2026-12-23');
        $o = $this->olaylar($r);
        $this->assertCount(5, $o);
        $this->assertSame(['Bonus kart borcu', 'cikar', 'gecikti', -3], [$o["ekstre-{$bonus->id}"]['ad'], $o["ekstre-{$bonus->id}"]['yon'], $o["ekstre-{$bonus->id}"]['durum'], $o["ekstre-{$bonus->id}"]['gun_farki']]);
        $this->assertSame('Axess Kart borcu', $o["ekstre-{$axess->id}"]['ad']);
        $this->assertEquals(1896.11, $o["ekstre-{$axess->id}"]['kayit']['asgari_odeme']);
        $this->assertSame('tamam', $o["ekstre-{$odenen->id}"]['durum']);
        $this->assertSame(['Enerjisa faturası', 'bekliyor'], [$o["fatura-{$bekleyen}"]['ad'], $o["fatura-{$bekleyen}"]['durum']]);
        $this->assertSame('Enerjisa', $o["fatura-{$bekleyen}"]['kayit']['saglayici_ad']);
        $this->assertSame('tamam', $o["fatura-{$odenmis}"]['durum']);

        // Gecikenler ayrı; önümüzdeki 10 günde yalnız açık olanlar, toplam kuruşla
        $this->assertSame(["ekstre-{$bonus->id}"], array_keys($this->olaylar($r, 'gecikenler')));
        $this->assertSame(["fatura-{$bekleyen}", "ekstre-{$axess->id}"], array_keys($this->olaylar($r, 'yaklasan.olaylar')));
        $this->assertEquals(10390.55, $r->json('yaklasan.cikacak'));
        $this->assertEquals(0, $r->json('yaklasan.girecek'));

        // Yapılan iş (ödendi) olayı tamamlar, gecikenlerden düşürür
        $this->putJson("/api/v1/aile/ekstreler/{$bonus->id}", ['odendi' => true])->assertOk();
        $r = $this->takvim();
        $this->assertSame('tamam', $this->olaylar($r)["ekstre-{$bonus->id}"]['durum']);
        $this->assertSame([], $r->json('gecikenler'));
    }

    public function test_yeni_ekstresi_gelen_kartin_eski_borcu_gecikmis_sayilmaz(): void
    {
        $kart = $this->kart('Bonus');
        $eski = $this->ekstre($kart, '2026-11-20', 5000);
        $yeni = $this->ekstre($kart, '2026-12-20', 8000);

        $this->assertSame('gecti', $this->olaylar($this->takvim('2026-11'))["ekstre-{$eski->id}"]['durum']);
        $this->assertSame(["ekstre-{$yeni->id}"], array_keys($this->olaylar($this->takvim(), 'gecikenler')));

        // Yeni ekstre incelemedeyse (taslak) eski borç gerçekten gecikmiştir
        $yeni->update(['durum' => EkstreDurumu::Taslak]);
        $this->assertSame(["ekstre-{$eski->id}"], array_keys($this->olaylar($this->takvim(), 'gecikenler')));
    }

    public function test_beklenen_gelir_ve_gider_girilince_tamam_olur(): void
    {
        $tur = $this->getJson('/api/v1/aile/gelir-turleri')->json('turler.0.id');
        $kaynak = fn (array $a): int => $this->postJson('/api/v1/aile/gelir-kaynaklari', ['uye_id' => $this->uye, 'gelir_turu_id' => $tur, 'duzen' => 'duzenli', 'siklik' => 'aylik', 'para_birimi' => 'TRY', 'baslangic' => '2026-12-01', ...$a])->assertCreated()->json('kaynak.id');
        $kira = $kaynak(['ad' => 'Kira geliri', 'beklenen_tutar' => 25000, 'gun' => 28]);
        $dolar = $this->varlik('USD', 'doviz', null);
        $doviz = $kaynak(['ad' => 'Dolar geliri', 'beklenen_tutar' => 100, 'para_birimi' => 'USD', 'gun' => 31]);
        $kaynak(['ad' => 'Günsüz', 'beklenen_tutar' => 10, 'gun' => null]);
        $bakici = $this->postJson('/api/v1/aile/gider-kaynaklari', ['ad' => 'Bakıcı', 'siklik' => 'aylik', 'beklenen_tutar' => 14000, 'gun' => 5, 'baslangic' => '2026-12-01'])->assertCreated()->json('kaynak.id');

        $r = $this->takvim();
        $o = $this->olaylar($r);
        $this->assertCount(3, $o);
        $this->assertSame(['girer', 'bekliyor', '2026-12-28', 25000], [$o["gelir-{$kira}-2026-12"]['yon'], $o["gelir-{$kira}-2026-12"]['durum'], $o["gelir-{$kira}-2026-12"]['tarih'], $o["gelir-{$kira}-2026-12"]['tutar']]);
        // Kuru bilinmeyen döviz geliri TL gibi gösterilmez, toplamda tutarı belirsiz sayılır; kur gelince yaklaşık
        $this->assertNull($o["gelir-{$doviz}-2026-12"]['tutar']);
        $this->assertSame('gecikti', $o["gider-{$bakici}-2026-12"]['durum']);
        $this->assertEquals([25000, 1], [$r->json('yaklasan.girecek'), $r->json('yaklasan.tutarsiz')]);
        $this->assertSame($kira, $o["gelir-{$kira}-2026-12"]['kayit']['kaynak']['id']);
        Fiyat::create(['varlik_id' => $dolar->id, 'fiyat' => 45.5, 'kaynak' => 'elle', 'zaman' => now()]);
        $r = $this->takvim();
        $this->assertEquals([4550, true], [$this->olaylar($r)["gelir-{$doviz}-2026-12"]['tutar'], $this->olaylar($r)["gelir-{$doviz}-2026-12"]['tahmini']]);
        $this->assertEquals([29550, 0], [$r->json('yaklasan.girecek'), $r->json('yaklasan.tutarsiz')]);

        $gider = $this->postJson('/api/v1/aile/duzenli-giderler', ['gider_kaynagi_id' => $bakici, 'aciklama' => 'Bakıcı', 'tutar' => 14500, 'tarih' => '2026-12-06', 'donem' => '2026-12'])->assertCreated()->json('gider.id');
        // Kaynaksız nakit harcama olay değildir
        $this->postJson('/api/v1/aile/duzenli-giderler', ['aciklama' => 'Pazar', 'tutar' => 90, 'tarih' => '2026-12-06', 'donem' => '2026-12'])->assertCreated();
        $r = $this->takvim();
        $o = $this->olaylar($r);
        $this->assertCount(3, $o);
        $this->assertSame(['tamam', '2026-12-06', 14500], [$o["gider-k{$gider}"]['durum'], $o["gider-k{$gider}"]['tarih'], $o["gider-k{$gider}"]['tutar']]);
        $this->assertSame([], $r->json('gecikenler'));
        // Takvim toplamlara karışmaz: gider yalnız gerçekleşenler
        $this->getJson('/api/v1/aile/ozet?ay=2026-12')->assertJsonPath('gider.toplam', 14590)->assertJsonPath('gelir.toplam', 0);
    }

    public function test_borc_alacak_altin_gunu_ve_temettu(): void
    {
        $borc = $this->postJson('/api/v1/aile/borclar', ['yon' => 'borc', 'kisi' => 'Ali', 'tutar' => 5000, 'tarih' => '2026-10-01', 'vade' => '2027-01-01'])->assertCreated()->json('borc.id');
        $this->postJson("/api/v1/aile/borclar/{$borc}/odemeleri", ['tutar' => 1500, 'tarih' => '2026-12-01'])->assertSuccessful();
        $alacak = $this->postJson('/api/v1/aile/borclar', ['yon' => 'alacak', 'kisi' => 'Veli', 'tutar' => 700, 'tarih' => '2026-10-01', 'vade' => '2026-11-10'])->assertCreated()->json('borc.id');

        $hesap = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Evde']);
        $altin = $this->varlik('GRAM', 'altin', 3000);
        $gun = $this->postJson('/api/v1/aile/tasarruf-gunleri', ['ad' => 'Mahalle günü', 'hesap_id' => $hesap->id, 'varlik_id' => $altin->id, 'miktar' => 2, 'ay_gunu' => 28, 'baslangic' => '2026-12-01', 'ay_sayisi' => 2, 'bizde_ay' => '2027-01'])->assertCreated()->json('gun.id');

        $hisse = $this->varlik('THYAO', 'hisse', 300);
        Islem::create(['user_id' => $this->ben->id, 'hesap_id' => $hesap->id, 'varlik_id' => $hisse->id, 'tur' => 'alis', 'miktar' => 100, 'birim_fiyat' => 100, 'komisyon' => 0, 'tarih' => '2026-01-10']);
        $plan = $this->postJson('/api/v1/temettu-planlari', ['hesap_id' => $hesap->id, 'varlik_id' => $hisse->id, 'tarih' => '2027-01-02', 'hisse_basi' => 10, 'stopaj_yuzde' => 10])->assertCreated()->json('plan.id');

        $r = $this->takvim();
        $yaklasan = $this->olaylar($r, 'yaklasan.olaylar');
        $this->assertSame(["gun-{$gun}-2026-12", "borc-{$borc}", "temettu-{$plan}"], array_keys($yaklasan));
        $this->assertEquals([6000, true], [$yaklasan["gun-{$gun}-2026-12"]['tutar'], $yaklasan["gun-{$gun}-2026-12"]['tahmini']]);
        $this->assertEquals([3500, 'Borç: Ali', 'cikar'], [$yaklasan["borc-{$borc}"]['tutar'], $yaklasan["borc-{$borc}"]['ad'], $yaklasan["borc-{$borc}"]['yon']]);
        $this->assertEquals([900, 'THYAO temettüsü', 'girer'], [$yaklasan["temettu-{$plan}"]['tutar'], $yaklasan["temettu-{$plan}"]['ad'], $yaklasan["temettu-{$plan}"]['yon']]);
        $this->assertEquals([9500, 900], [$r->json('yaklasan.cikacak'), $r->json('yaklasan.girecek')]);
        // Vadesi geçen alacak ne kadar eski olursa olsun gecikenlerde
        $this->assertSame(["alacak-{$alacak}"], array_keys($this->olaylar($r, 'gecikenler')));
        // Sıranın bizde olduğu ay (Ocak) alım beklenmez
        $this->assertSame(["borc-{$borc}", "temettu-{$plan}"], array_keys($this->olaylar($this->takvim('2027-01'))));

        // Borç kapanınca ve temettü yatınca tamam
        $this->postJson("/api/v1/aile/borclar/{$borc}/odemeleri", ['tutar' => 3500, 'tarih' => '2026-12-23'])->assertSuccessful();
        $this->varlik('TL', 'nakit', null, kaynak: 'sabit');
        $this->postJson("/api/v1/temettu-planlari/{$plan}/yatti", ['net' => 880])->assertOk();
        $ocak = $this->olaylar($this->takvim('2027-01'));
        $this->assertEquals(['tamam', 5000], [$ocak["borc-{$borc}"]['durum'], $ocak["borc-{$borc}"]['tutar']]);
        $this->assertEquals(['tamam', 880], [$ocak["temettu-{$plan}"]['durum'], $ocak["temettu-{$plan}"]['tutar']]);
    }

    public function test_baska_hane_goremez_ve_uc_hicbir_sey_yazmaz(): void
    {
        $this->ekstre($this->kart('Bonus'), '2026-12-24', 100);
        $this->fatura('Enerjisa', '2026-12-24', 910);
        $this->postJson('/api/v1/aile/borclar', ['yon' => 'borc', 'kisi' => 'Ali', 'tutar' => 50, 'tarih' => '2026-10-01', 'vade' => '2026-12-25'])->assertCreated();
        $this->assertCount(3, $this->takvim()->json('olaylar'));
        $this->assertSame([1, 1, 1], [Ekstre::count(), Fatura::count(), Borc::count()]);

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci);
        $this->takvim()->assertOk()->assertJsonCount(0, 'olaylar')->assertJsonCount(0, 'gecikenler')->assertJsonCount(0, 'yaklasan.olaylar');
        $this->takvim('2026-13')->assertStatus(422)->assertJsonValidationErrors('ay');
    }
}
