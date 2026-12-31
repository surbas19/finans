<?php

namespace Tests\Feature;

use App\Enums\IslemTuru;
use App\Models\DuzenliGider;
use App\Models\Hane;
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
use Illuminate\Testing\TestResponse;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Girilmiş işlemi başka hesaba taşıma: kayıt aynen kalır, hesabı değişir; bağlı kayıtlar (temettü nakdi, BES tutarları,
 * aktarımın hedefi, Bütçe gideri / tasarrufu) birlikte gider; iki hesapta da satış kuralı tutar.
 */
class IslemTasimaTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private Hesap $ev;

    private Hesap $banka;

    private Hesap $okul;

    private Varlik $hisse;

    private Varlik $nakit;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        [$this->ev, $this->banka, $this->okul] = array_map(fn (string $ad): Hesap => Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => $ad]), ['Ev', 'Banka', 'Okul']);
        $this->hisse = $this->varlik('THYAO', 'hisse', 100);
        $this->nakit = $this->varlik('TRY-NAKIT', 'nakit', null, kaynak: 'sabit');
        $this->actingAs($this->ben);
    }

    private function islem(Hesap $hesap, float $miktar, ?float $fiyat = 90, IslemTuru $tur = IslemTuru::Alis, string $tarih = '2026-10-01', ?Varlik $varlik = null): Islem
    {
        return Islem::create([
            'user_id' => $this->ben->id, 'hesap_id' => $hesap->id, 'varlik_id' => ($varlik ?? $this->hisse)->id, 'tur' => $tur,
            'miktar' => $miktar, 'birim_fiyat' => $fiyat, 'komisyon' => 0, 'tarih' => $tarih, 'not' => 'Notum',
        ]);
    }

    private function tasi(Islem $islem, Hesap $hedef): TestResponse
    {
        return $this->postJson("/api/v1/islemler/{$islem->id}/tasi", ['hedef_hesap_id' => $hedef->id]);
    }

    private function adet(Hesap $hesap, ?Varlik $varlik = null): float
    {
        $p = collect(app(PortfoyHesabi::class)->hesapla($this->ben, $hesap->id)['pozisyonlar'])->firstWhere('varlik.id', ($varlik ?? $this->hisse)->id);

        return (float) ($p['miktar'] ?? 0);
    }

    public function test_alis_aynen_tasinir_toplam_degismez(): void
    {
        $i = $this->islem($this->ev, 10);
        $this->islem($this->ev, 5, 95, tarih: '2026-10-05');
        $once = app(PortfoyHesabi::class)->hesapla($this->ben)['toplam'];

        $this->tasi($i, $this->banka)->assertOk()->assertJsonPath('islem.hesap_id', $this->banka->id)->assertJsonPath('tasinan', 1)
            ->assertJsonPath('message', 'İşlem "Banka" hesabına taşındı.');

        $this->assertSame([5.0, 10.0], [$this->adet($this->ev), $this->adet($this->banka)]);
        $sonra = $i->fresh();
        $this->assertSame(['2026-10-01', 10.0, 90.0, 'Notum'], [$sonra->tarih->toDateString(), $sonra->miktar, $sonra->birim_fiyat, $sonra->not]);
        $this->assertSame(2, Islem::count());
        $this->assertEquals($once, app(PortfoyHesabi::class)->hesapla($this->ben)['toplam']);
    }

    public function test_satis_kurali_iki_hesapta_da_tutmali(): void
    {
        $alis = $this->islem($this->ev, 10);
        $satis = $this->islem($this->ev, 4, 110, IslemTuru::Satis, '2026-11-01');

        // Kaynakta satış elde olandan fazla kalır
        $this->tasi($alis, $this->banka)->assertJsonValidationErrors('hedef_hesap_id')
            ->assertJsonPath('errors.hedef_hesap_id.0', '"Ev" hesabındaki 01.11.2026 tarihli satış bu kayda dayanıyor; kayıt aynen taşınamaz.')
            ->assertJsonPath('kalan', 6);
        // Hedefte satılacak hisse yok
        $this->tasi($satis, $this->banka)->assertJsonPath('errors.hedef_hesap_id.0', '"Banka" hesabında o tarihte yeterli miktar yok (elde olan: 0).');
        $this->assertSame([6.0, 0.0], [$this->adet($this->ev), $this->adet($this->banka)]);

        $this->islem($this->banka, 4, 80);
        $this->tasi($satis, $this->banka)->assertOk();
        $this->assertSame([10.0, 0.0], [$this->adet($this->ev), $this->adet($this->banka)]);
        $this->tasi($alis, $this->ev)->assertJsonPath('errors.hedef_hesap_id.0', 'İşlem zaten bu hesapta.');
    }

    /** Evdeki altından güne verilmiş: alış aynen taşınamaz, elde duran miktar aktarılır (tasarruf kaydı ve güne verme durur) */
    public function test_bir_kismi_cikmis_alistan_kalan_aktarilir(): void
    {
        $this->okul->update(['toplama_dahil' => false]);
        $t = $this->postJson('/api/v1/aile/tasarruflar', ['hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'miktar' => 5, 'birim_fiyat' => 80, 'tarih' => '2026-11-01'])->assertCreated()->json('tasarruf.id');
        $alis = Islem::where('tur', 'alis')->firstOrFail();
        $verme = $this->islem($this->ev, 2, 100, IslemTuru::Satis, '2026-12-10');
        $verme->update(['bag_turu' => 'gun']);

        $this->tasi($alis, $this->okul)->assertUnprocessable()->assertJsonPath('kalan', 3)
            ->assertJsonPath('errors.hedef_hesap_id.0', '"Ev" hesabındaki 10.12.2026 tarihli güne verme bu kayda dayanıyor; kayıt aynen taşınamaz.');
        $this->assertSame([3.0, 0.0], [$this->adet($this->ev), $this->adet($this->okul)]);

        $kalani = fn (Hesap $h): TestResponse => $this->postJson("/api/v1/islemler/{$alis->id}/tasi", ['hedef_hesap_id' => $h->id, 'kalani' => true]);
        $kalani($this->okul)->assertOk()->assertJsonPath('message', '3 adet "Okul" hesabına aktarıldı.');
        $this->assertSame([0.0, 3.0], [$this->adet($this->ev), $this->adet($this->okul)]);
        $giris = Islem::where('hesap_id', $this->okul->id)->firstOrFail();
        $this->assertSame([80.0, '2026-12-15', 'aktarim'], [$giris->birim_fiyat, $giris->tarih->toDateString(), $giris->bag_turu]);
        $this->assertDatabaseHas('tasarruflar', ['id' => $t, 'hesap_id' => $this->ev->id, 'islem_id' => $alis->id]);

        // Elde bir şey kalmadı
        $this->tasi($alis, $this->banka)->assertUnprocessable()->assertJsonPath('kalan', null);
        $kalani($this->banka)->assertJsonValidationErrors('hedef_hesap_id');

        // Başka hane kalanı da aktaramaz
        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $yabanciHesap = Hesap::factory()->create(['user_id' => $yabanci->id]);
        $kalani($yabanciHesap)->assertJsonValidationErrors('hedef_hesap_id');
        $this->actingAs($yabanci);
        $kalani($yabanciHesap)->assertForbidden();
    }

    public function test_temettusu_olan_hissede_elde_olan_aktarilir(): void
    {
        $alis = $this->islem($this->ev, 10);
        $this->postJson('/api/v1/islemler', ['hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'tur' => 'temettu', 'miktar' => 90, 'komisyon' => 10, 'tarih' => '2026-12-01'])->assertCreated();

        $this->tasi($alis, $this->banka)->assertUnprocessable()->assertJsonPath('kalan', 10)
            ->assertJsonPath('errors.hedef_hesap_id.0', '"Ev" hesabındaki 01.12.2026 tarihli temettü bu kayda dayanıyor; kayıt aynen taşınamaz.');
        $this->postJson("/api/v1/islemler/{$alis->id}/tasi", ['hedef_hesap_id' => $this->banka->id, 'kalani' => true])->assertOk();
        $this->assertSame([0.0, 10.0], [$this->adet($this->ev), $this->adet($this->banka)]);
    }

    public function test_temettu_nakdiyle_ve_planiyla_birlikte_tasinir(): void
    {
        $this->islem($this->ev, 10);
        $this->postJson('/api/v1/islemler', ['hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'tur' => 'temettu', 'miktar' => 90, 'komisyon' => 10, 'tarih' => '2026-12-01'])->assertCreated();
        [$temettu, $para] = [Islem::where('tur', 'temettu')->firstOrFail(), Islem::where('varlik_id', $this->nakit->id)->firstOrFail()];
        $plan = TemettuPlani::create(['user_id' => $this->ben->id, 'hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'tarih' => '2026-12-01', 'hisse_basi' => 10, 'stopaj_yuzde' => 10, 'durum' => TemettuPlani::YATTI, 'islem_id' => $temettu->id]);

        $this->tasi($para, $this->banka)->assertJsonPath('errors.hedef_hesap_id.0', '"Banka" hesabında o tarihte bu hisse yok; önce hissenin alışını taşıyın.');
        $this->islem($this->banka, 3);
        $this->tasi($para, $this->banka)->assertOk()->assertJsonPath('tasinan', 2);
        $this->assertSame([$this->banka->id, $this->banka->id, $this->banka->id], [$temettu->fresh()->hesap_id, $para->fresh()->hesap_id, $plan->fresh()->hesap_id]);
        $this->assertSame(90.0, $this->adet($this->banka, $this->nakit));
    }

    public function test_bireysel_emeklilik_tutarlariyla_birlikte_tasinir_ve_aktarilir(): void
    {
        $bes = $this->varlik('BES', 'bes', null, kaynak: 'sabit');
        $this->islem($this->ev, 1000, 0.8, IslemTuru::Deger, '2026-10-01', $bes);
        $son = $this->islem($this->ev, 1200, 0.75, IslemTuru::Deger, '2026-11-01', $bes);

        $this->tasi($son, $this->banka)->assertOk()->assertJsonPath('tasinan', 2);
        $this->assertSame([0.0, 1200.0], [$this->adet($this->ev, $bes), $this->adet($this->banka, $bes)]);

        // "Aktar" da aynı yoldan: bölünmez, tamamı gider
        $aktar = fn (Hesap $k, Hesap $h, float $m): TestResponse => $this->postJson("/api/v1/hesaplar/{$k->id}/pozisyonlar/{$bes->id}/aktar", ['hedef_hesap_id' => $h->id, 'miktar' => $m, 'tarih' => '2026-12-15']);
        $aktar($this->banka, $this->okul, 500)->assertJsonValidationErrors('miktar');
        $aktar($this->banka, $this->okul, 1200)->assertCreated()->assertJsonPath('aktarim.kaynak_miktar', 1200);
        $this->assertSame([0.0, 1200.0], [$this->adet($this->banka, $bes), $this->adet($this->okul, $bes)]);

        // Hedefte bireysel emeklilik varsa tutarlar karışmaz
        $diger = $this->islem($this->ev, 300, 1, IslemTuru::Deger, '2026-12-01', $bes);
        $this->tasi($diger, $this->okul)->assertJsonValidationErrors('hedef_hesap_id');
        $this->assertSame(300.0, $this->adet($this->ev, $bes));
    }

    public function test_aktarimin_hedefi_degisir_cikisi_degismez(): void
    {
        $this->islem($this->ev, 10);
        $this->postJson("/api/v1/hesaplar/{$this->ev->id}/pozisyonlar/{$this->hisse->id}/aktar", ['hedef_hesap_id' => $this->banka->id, 'miktar' => 4, 'tarih' => '2026-12-01', 'not' => 'Kasaya'])->assertCreated();
        $giris = Islem::where('hesap_id', $this->banka->id)->firstOrFail();
        $cikis = Islem::where('tur', 'satis')->firstOrFail();

        $this->tasi($cikis, $this->okul)->assertJsonValidationErrors('hedef_hesap_id');
        $this->tasi($giris, $this->ev)->assertJsonValidationErrors('hedef_hesap_id');
        $this->tasi($giris, $this->okul)->assertOk();
        $this->assertSame([6.0, 0.0, 4.0], [$this->adet($this->ev), $this->adet($this->banka), $this->adet($this->okul)]);
        $this->assertSame(['Aktarım: Ev → Okul · Kasaya'], Islem::whereNotNull('aktarim_kodu')->pluck('not')->unique()->values()->all());
        // Silme hâlâ çifti birlikte siler
        $this->deleteJson("/api/v1/islemler/{$giris->id}")->assertOk();
        $this->assertSame(10.0, $this->adet($this->ev));
    }

    public function test_nakit_harcama_ve_tasarruf_butce_kaydiyla_tasinir(): void
    {
        $this->islem($this->ev, 1000, 1, varlik: $this->nakit);
        $this->islem($this->banka, 1000, 1, varlik: $this->nakit);
        $gider = $this->postJson('/api/v1/aile/duzenli-giderler', ['aciklama' => 'Berber', 'tutar' => 300, 'tarih' => '2026-12-10', 'donem' => '2026-12', 'odeme_yeri' => 'banka', 'hesap_id' => $this->banka->id])->assertCreated()->json('gider.id');
        $harcama = Islem::where('bag_turu', 'harcama')->firstOrFail();

        $this->tasi($harcama, $this->okul)->assertJsonValidationErrors('hedef_hesap_id'); // nakit yok
        $this->tasi($harcama, $this->ev)->assertOk();
        $this->assertSame([700.0, 1000.0], [$this->adet($this->ev, $this->nakit), $this->adet($this->banka, $this->nakit)]);
        $this->assertSame(['banka', $this->ev->id], [DuzenliGider::find($gider)->odeme_yeri, DuzenliGider::find($gider)->hesap_id]);

        // Hedef, ev nakdi olarak seçili hesapsa ödeme yeri "ev" olur
        Hane::whereKey($this->ben->fresh()->hane_id)->update(['ev_hesap_id' => $this->banka->id]);
        $this->tasi($harcama, $this->banka)->assertOk();
        $this->assertSame(['ev', $this->banka->id], [DuzenliGider::find($gider)->odeme_yeri, DuzenliGider::find($gider)->hesap_id]);
        // Bütçe'den silinince satış da gider
        $this->deleteJson("/api/v1/aile/duzenli-giderler/{$gider}")->assertOk();
        $this->assertSame(0, Islem::where('bag_turu', 'harcama')->count());

        $t = $this->postJson('/api/v1/aile/tasarruflar', ['hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'miktar' => 2, 'birim_fiyat' => 100, 'tarih' => '2026-12-11'])->assertCreated()->json('tasarruf.id');
        $alis = Islem::where('varlik_id', $this->hisse->id)->firstOrFail();
        $this->tasi($alis, $this->okul)->assertOk();
        $this->assertDatabaseHas('tasarruflar', ['id' => $t, 'hesap_id' => $this->okul->id, 'islem_id' => $alis->id]);
        // Portföy'den "Düzenle" ile hesap değişince de aynı
        $this->putJson("/api/v1/islemler/{$alis->id}", ['hesap_id' => $this->banka->id, 'varlik_id' => $this->hisse->id, 'tur' => 'alis', 'miktar' => 2, 'birim_fiyat' => 100, 'tarih' => '2026-12-11'])->assertOk();
        $this->assertDatabaseHas('tasarruflar', ['id' => $t, 'hesap_id' => $this->banka->id]);
    }

    public function test_toplamdan_cikarilmis_satir_yeni_hesapta_da_cikarilmis_sayilir(): void
    {
        $i = $this->islem($this->ev, 10);
        PozisyonAyari::create(['hesap_id' => $this->ev->id, 'varlik_id' => $this->hisse->id, 'dahil' => false]);
        $this->tasi($i, $this->banka)->assertOk();
        $this->getJson('/api/v1/ozet')->assertOk()->assertJsonPath('toplam.deger', 0)->assertJsonPath('pozisyonlar.0.dahil', false);

        // Hedefte o varlık zaten varsa onun ayarı geçerli kalır
        $j = $this->islem($this->ev, 3);
        $this->islem($this->okul, 1);
        $this->tasi($j, $this->okul)->assertOk();
        $this->getJson('/api/v1/ozet')->assertJsonPath('toplam.deger', 400);
    }

    public function test_es_tasiyabilir_baska_hane_tasiyamaz(): void
    {
        $i = $this->islem($this->ev, 10);
        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $yabanciHesap = Hesap::factory()->create(['user_id' => $yabanci->id]);

        $this->tasi($i, $yabanciHesap)->assertJsonValidationErrors('hedef_hesap_id');
        $this->actingAs($yabanci)->postJson("/api/v1/islemler/{$i->id}/tasi", ['hedef_hesap_id' => $yabanciHesap->id])->assertForbidden();
        $this->assertSame($this->ev->id, $i->fresh()->hesap_id);

        $es = User::factory()->create(['hane_id' => $this->ben->fresh()->hane_id]);
        $this->actingAs($es);
        $this->tasi($i, $this->banka)->assertOk();
    }
}
