<?php

namespace Tests\Feature;

use App\Enums\EkstreDurumu;
use App\Enums\KartIslemDurumu;
use App\Enums\KartIslemTuru;
use App\Models\DuzenliGider;
use App\Models\Ekstre;
use App\Models\Fatura;
use App\Models\FaturaTuru;
use App\Models\Gelir;
use App\Models\GelirTuru;
use App\Models\GiderKaynagi;
use App\Models\HaneUyesi;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\KartIslemi;
use App\Models\SilinenKaydi;
use App\Models\User;
use App\Models\ZekatOdemesi;
use App\Services\Aile\HaneYonetimi;
use App\Services\Rapor\IslemRaporu;
use App\Support\Pdf\YaziTipi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Smalot\PdfParser\Parser;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Raporlar: bütün modüllerin işlem dökümü (satır atlanmaz), dönem işlem tarihine göre, toplamlar çift saymaz; PDF ve MD
 * aynı kayıtları taşır, Türkçe harfler okunur; hane izolasyonu.
 */
class RaporTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private int $uye;

    private int $kart;

    private Hesap $hesap;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-13 10:00:00');
        $this->ben = User::factory()->create(['ad' => 'Deniz']);
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->ben->hane->update(['ad' => 'Örnek hane']);
        $this->actingAs($this->ben);
        $this->uye = HaneUyesi::where('user_id', $this->ben->id)->value('id');
        $banka = $this->postJson('/api/v1/aile/bankalar', ['ad' => 'Banka'])->json('banka.id');
        $this->kart = $this->postJson('/api/v1/aile/kartlar', ['banka_id' => $banka, 'sahip_uye_id' => $this->uye, 'ad' => 'Mavi kart', 'kesim_gunu' => 1, 'son_odeme_gunu' => 11])->json('kart.id');
        $this->hesap = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Yatırım hesabım']);
    }

    /** @param  array<string, mixed>  $ek */
    private function kartSatiri(string $aciklama, float $tutar, string $tarih = '2026-11-05', array $ek = []): KartIslemi
    {
        return KartIslemi::create([
            'hane_id' => $this->ben->hane_id, 'kart_id' => $this->kart, 'durum' => KartIslemDurumu::Onayli, 'islem_tarihi' => $tarih,
            'aciklama' => $aciklama, 'tutar' => $tutar, 'tur' => KartIslemTuru::Harcama, 'rapor_donemi' => substr($tarih, 0, 7), ...$ek,
        ]);
    }

    private function gelir(string $aciklama, float $tutar, string $tarih = '2026-11-01'): void
    {
        Gelir::create([
            'hane_id' => $this->ben->hane_id, 'uye_id' => $this->uye, 'gelir_turu_id' => GelirTuru::hanenin($this->ben)->value('id'), 'duzen' => 'tek_seferlik',
            'aciklama' => $aciklama, 'tutar' => $tutar, 'para_birimi' => 'TRY', 'tl_tutar' => $tutar, 'tarih' => $tarih, 'donem' => substr($tarih, 0, 7), 'olusturan_id' => $this->ben->id,
        ]);
    }

    /** @param  array<string, mixed>  $ek */
    private function gider(string $aciklama, float $tutar, string $tarih = '2026-11-06', array $ek = []): DuzenliGider
    {
        return DuzenliGider::create(['hane_id' => $this->ben->hane_id, 'aciklama' => $aciklama, 'tutar' => $tutar, 'tarih' => $tarih, 'donem' => substr($tarih, 0, 7), 'olusturan_id' => $this->ben->id, ...$ek]);
    }

    /**
     * @param  array<string, mixed>  $rapor
     * @return array<string, mixed>
     */
    private function bolum(array $rapor, string $id): array
    {
        return collect($rapor['bolumler'])->firstWhere('id', $id) ?? $this->fail("Bölüm yok: {$id}");
    }

    /** @return array<string, mixed> */
    private function rapor(?string $bas = null, ?string $bit = null): array
    {
        return app(IslemRaporu::class)->olustur($this->ben->fresh(), $bas, $bit);
    }

    /** Her modülden en az bir kayıt */
    private function hepsiniEkle(): void
    {
        $this->gelir('Yaz ikramiyesi', 45000.5);
        $this->kartSatiri('ŞOK MARKET ÇARŞI', 1240.55, ek: ['taksit_no' => 2, 'taksit_sayisi' => 6]);
        Ekstre::create(['hane_id' => $this->ben->hane_id, 'kart_id' => $this->kart, 'durum' => EkstreDurumu::Onaylandi, 'kesim_tarihi' => '2026-11-01', 'son_odeme_tarihi' => '2026-11-11', 'donem_borcu' => '18420.00', 'asgari_odeme' => '7368.00']);
        $saglayici = $this->postJson('/api/v1/aile/saglayicilar', ['ad' => 'İSKİ', 'fatura_turu_id' => FaturaTuru::whereNull('hane_id')->where('ad', 'Su')->value('id'), 'desenler' => []])->assertCreated()->json('saglayici.id');
        $this->postJson('/api/v1/aile/faturalar', ['saglayici_id' => $saglayici, 'hizmet_donemi' => '2026-11', 'tutar' => 312.4, 'durum' => 'odendi', 'odeme_tarihi' => '2026-11-10'])->assertCreated();
        $kaynak = GiderKaynagi::create(['hane_id' => $this->ben->hane_id, 'uye_id' => $this->uye, 'ad' => 'Kreş', 'siklik' => 'aylik', 'beklenen_tutar' => 9000, 'gun' => 5, 'baslangic' => '2026-09-01', 'aktif' => true]);
        $this->gider('Kreş', 9000, ek: ['gider_kaynagi_id' => $kaynak->id]);
        $this->postJson('/api/v1/aile/ev-nakdi/hareketler', ['tur' => 'ekleme', 'tutar' => 5000, 'tarih' => '2026-11-02'])->assertCreated();
        $this->postJson('/api/v1/aile/duzenli-giderler', ['aciklama' => 'Pazar', 'tutar' => 850, 'tarih' => '2026-11-08', 'donem' => '2026-11', 'odeme_yeri' => 'ev'])->assertCreated();

        $altin = $this->varlik('GRAM', 'altin', 3000);
        $hisse = $this->varlik('THYAO', 'hisse', 300);
        $this->varlik('TL', 'nakit', null, kaynak: 'sabit');
        $this->postJson('/api/v1/aile/tasarruflar', ['hesap_id' => $this->hesap->id, 'varlik_id' => $altin->id, 'miktar' => 2, 'birim_fiyat' => 3000, 'tarih' => '2026-11-07'])->assertCreated();
        Islem::create(['user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $hisse->id, 'tur' => 'alis', 'miktar' => 100, 'birim_fiyat' => 280.25, 'komisyon' => 28, 'tarih' => '2026-11-03', 'not' => 'Halka arz değil']);
        $this->postJson('/api/v1/islemler', ['hesap_id' => $this->hesap->id, 'varlik_id' => $hisse->id, 'tur' => 'temettu', 'miktar' => 270, 'komisyon' => 30, 'tarih' => '2026-11-09'])->assertCreated();
        $borc = $this->postJson('/api/v1/aile/borclar', ['yon' => 'borc', 'kisi' => 'Ahmet', 'tutar' => 1000, 'tarih' => '2026-11-01'])->assertCreated()->json('borc.id');
        $this->postJson("/api/v1/aile/borclar/{$borc}/odemeleri", ['tutar' => 400, 'tarih' => '2026-11-12'])->assertCreated();
        ZekatOdemesi::create(['hane_id' => $this->ben->hane_id, 'uye_id' => $this->uye, 'tarih' => '2026-11-04', 'tutar' => 1500, 'alici' => 'Öğrenci bursu', 'olusturan_id' => $this->ben->id]);
        $silinecek = $this->gider('Yanlış kayıt', 75);
        $this->deleteJson("/api/v1/aile/duzenli-giderler/{$silinecek->id}")->assertOk();
    }

    public function test_her_modulun_islemi_raporda_vardir(): void
    {
        $this->hepsiniEkle();
        $r = $this->rapor('2026-11', '2026-11');

        $this->assertSame(['gelirler', 'kart', 'ekstreler', 'faturalar', 'duzenli', 'nakit', 'ev-nakdi', 'tasarruf', 'portfoy', 'temettu', 'borclar', 'zekat', 'silinenler'], array_column($r['bolumler'], 'id'));
        $this->assertSame('Kasım 2026', $r['donem']);
        $this->assertSame('finans-raporu-2026-11', $r['dosya']);

        $this->assertSame(['05.11.2026', 'ŞOK MARKET ÇARŞI', 'Kategorisiz', 'Mavi kart', '2/6', 'Deniz', '1.240,6'], $this->bolum($r, 'kart')['satirlar'][0]['h']);
        $this->assertSame(['10.11.2026', 'İSKİ, Su', 'Kasım 2026', '—', 'Kartsız', '312,4'], $this->bolum($r, 'faturalar')['satirlar'][0]['h']);
        $this->assertSame('Ev nakdi', $this->bolum($r, 'nakit')['satirlar'][0]['h'][3]);
        // Portföy: hisse alışı (notuyla), tasarruf alışı ve temettünün yattığı nakit ayrı adlarla
        $portfoy = $this->bolum($r, 'portfoy')['satirlar'];
        $this->assertSame(['Alış', 'Alış (tasarruf)', 'Temettü yattı'], array_map(fn (array $s): string => $s['h'][2], $portfoy));
        $this->assertSame(['100 adet', '280,25', '28', '28.025'], array_slice($portfoy[0]['h'], 5));
        $this->assertSame('Halka arz değil', $portfoy[0]['not']);
        $this->assertSame(['THYAO', 'Yatırım hesabım', '100', '3', '30', '270'], array_slice($this->bolum($r, 'temettu')['satirlar'][0]['h'], 2));
        // Borç ve ödemesi: kalan her harekette yürür
        $this->assertSame([['Borç alındı', '1.000', '1.000'], ['Borç ödemesi', '600', '400']], array_map(fn (array $s): array => array_slice($s['h'], 2), $this->bolum($r, 'borclar')['satirlar']));
        $this->assertTrue($this->bolum($r, 'silinenler')['satirlar'][0]['cizili']);

        $this->assertSame(45000.5, $r['gelir']);
        $this->assertSame(round(1240.55 + 312.4 + 9000 + 850, 2), $r['gider']);
        $this->assertSame(6000.0, $r['tasarruf']);
        $this->assertSame(array_sum(array_map(fn (array $b): int => count($b['satirlar']), $r['bolumler'])), $r['kayit']);
    }

    public function test_gider_iadeyi_duser_borc_odemesini_saymaz_kartla_odenen_faturayi_bir_kez_sayar(): void
    {
        $fatura = $this->kartSatiri('ISKI SU', 300);
        $this->kartSatiri('MARKET', 1000);
        $this->kartSatiri('MARKET IADE', 200, ek: ['tur' => KartIslemTuru::Iade]);
        $this->kartSatiri('ODEMENIZ ICIN TESEKKURLER', 5000, ek: ['tur' => KartIslemTuru::Odeme]);
        $this->kartSatiri('BEKLEYEN SATIR', 999, ek: ['durum' => KartIslemDurumu::Taslak]);
        $saglayici = $this->postJson('/api/v1/aile/saglayicilar', ['ad' => 'İSKİ', 'fatura_turu_id' => FaturaTuru::whereNull('hane_id')->where('ad', 'Su')->value('id'), 'desenler' => []])->json('saglayici.id');
        Fatura::create(['hane_id' => $this->ben->hane_id, 'saglayici_id' => $saglayici, 'fatura_turu_id' => FaturaTuru::where('ad', 'Su')->value('id'), 'hizmet_donemi' => '2026-11', 'tutar' => 300, 'durum' => 'odendi', 'odeme_tarihi' => '2026-11-05', 'kart_islemi_id' => $fatura->id, 'kaynak' => 'elle']);

        $r = $this->rapor('2026-11', '2026-11');
        $this->assertSame(1100.0, $r['gider']);
        $kart = $this->bolum($r, 'kart');
        $this->assertCount(4, $kart['satirlar']);
        $this->assertSame('1.100', $kart['toplam']['tutar']);
        $this->assertSame('-200', $kart['satirlar'][2]['h'][6]);
        $this->assertTrue($kart['satirlar'][3]['soluk']);
        $this->assertStringContainsString('İncelemeyi bekleyen 1 satır listede yok', $kart['aciklama']);
        $this->assertSame('Mavi kart', $this->bolum($r, 'faturalar')['satirlar'][0]['h'][4]);
        $this->assertStringContainsString('Kartla ödenen 1 fatura', $this->bolum($r, 'faturalar')['aciklama']);
    }

    public function test_donem_islem_tarihine_gore_suzulur_ay_yil_tumu(): void
    {
        $this->gelir('Ekim', 100, '2026-10-31');
        $this->gelir('Kasım', 200, '2026-11-01');
        $this->gelir('Geçen yıl', 400, '2025-12-31');
        $this->kartSatiri('TARIHSIZ', 50, '2026-11-05', ['islem_tarihi' => null]);

        $this->getJson('/api/v1/aile/rapor?bas=2026-11&bit=2026-11')->assertOk()
            ->assertJsonPath('donem', 'Kasım 2026')->assertJsonPath('gelir', 200)->assertJsonPath('gider', 50)->assertJsonPath('kayit', 2)
            ->assertJsonPath('bolumler.0', ['id' => 'gelirler', 'baslik' => 'Gelirler', 'aciklama' => null, 'kayit' => 1, 'toplam' => 200]);
        $this->getJson('/api/v1/aile/rapor?bas=2026-01&bit=2026-12')->assertJsonPath('donem', '2026 yılı')->assertJsonPath('gelir', 300);
        $this->getJson('/api/v1/aile/rapor')->assertJsonPath('donem', 'Bütün kayıtlar')->assertJsonPath('gelir', 700)->assertJsonPath('dosya', 'finans-raporu-tumu-2026-11-13');
        $this->getJson('/api/v1/aile/rapor?bas=2026-06&bit=2026-06')->assertJsonPath('kayit', 0)->assertJsonPath('bolumler', []);
    }

    public function test_dogrulama(): void
    {
        $this->getJson('/api/v1/aile/rapor?bas=2026-11')->assertJsonValidationErrors('bit');
        $this->getJson('/api/v1/aile/rapor?bit=2026-11')->assertJsonValidationErrors('bas');
        $this->getJson('/api/v1/aile/rapor?bas=2026-11&bit=2026-10')->assertJsonValidationErrors('bit');
        $this->getJson('/api/v1/aile/rapor?bas=2026-13&bit=2026-13')->assertJsonValidationErrors('bas');
        $this->getJson('/api/v1/aile/rapor/dosya')->assertJsonValidationErrors('bicim');
        $this->getJson('/api/v1/aile/rapor/dosya?bicim=xls')->assertJsonValidationErrors('bicim');
    }

    public function test_pdf_butun_satirlari_turkce_harflerle_tasir_ve_sayfalara_bolunur(): void
    {
        $this->hepsiniEkle();
        foreach (range(1, 90) as $i) {
            $this->kartSatiri("İŞYERİ ğüşöç {$i}.", 10 + $i, '2026-11-04');
        }
        $uzun = 'Uzun açıklamalı harcama kısaltılmadan alt satıra kırılır ve sonuna kadar okunur';
        $this->gider($uzun, 20);

        $yanit = $this->get('/api/v1/aile/rapor/dosya?bicim=pdf&bas=2026-11&bit=2026-11')->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'attachment; filename="finans-raporu-2026-11.pdf"');
        $this->assertStringContainsString('no-store', $yanit->headers->get('Cache-Control'));

        $sayfalar = (new Parser)->parseContent($yanit->getContent())->getPages();
        $this->assertGreaterThan(3, count($sayfalar));
        // Okuyucu boşlukları konumdan tahmin eder; karşılaştırma boşluksuz yapılır
        $bosluksuz = fn (string $m): string => (string) preg_replace('/\s+/u', '', $m);
        $metin = $bosluksuz(implode('', array_map(fn ($s): string => $s->getText(), $sayfalar)));
        foreach (range(1, 90) as $i) {
            $this->assertTrue(str_contains($metin, $bosluksuz("İŞYERİ ğüşöç {$i}.")), "satır {$i}");
        }
        foreach (['Örnek hane', '₺45.000,5', 'ŞOK MARKET ÇARŞI', 'İSKİ, Su', 'Kreş', 'Pazar', 'THYAO', 'Halka arz değil', 'Ahmet', 'Öğrenci bursu', 'Yanlış kayıt', $uzun, 'Kart hareketleri (devam)', 'Sayfa 1 / '.count($sayfalar)] as $beklenen) {
            $this->assertTrue(str_contains($metin, $bosluksuz($beklenen)), $beklenen);
        }
    }

    public function test_md_ayni_kayitlari_tablo_olarak_verir_ve_tabloyu_bozacak_karakterleri_kacirir(): void
    {
        $this->hepsiniEkle();
        $this->gider("Kasap | manav\nveresiye", 120);

        $yanit = $this->get('/api/v1/aile/rapor/dosya?bicim=md&bas=2026-11&bit=2026-11')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="finans-raporu-2026-11.md"');
        $this->assertSame('text/markdown; charset=UTF-8', $yanit->headers->get('Content-Type'));
        $md = $yanit->getContent();
        $this->assertStringStartsWith("# Bütün işlemler: Kasım 2026\n", $md);
        $this->assertStringContainsString('Kasap \| manav veresiye', $md);
        $this->assertStringContainsString('Alış (Halka arz değil)', $md);
        $this->assertStringContainsString('~~Yanlış kayıt', $md);

        // Her bölüm bir tablo; satır sayısı = kayıtlar + başlık + ayraç + (varsa) toplam
        foreach ($this->rapor('2026-11', '2026-11')['bolumler'] as $b) {
            $this->assertSame(1, preg_match('/^## '.preg_quote($b['baslik'], '/').'\n\n.*\n\n((?:\|.*\n)+)/mu', $md, $e), $b['baslik']);
            $this->assertSame(count($b['satirlar']) + 2 + ($b['toplam'] ? 1 : 0), substr_count($e[1], "\n"), $b['baslik']);
        }
    }

    public function test_yazi_tipi_turkce_harfleri_ve_lira_isaretini_tasir_bilinmeyeni_soru_isareti_yazar(): void
    {
        foreach (['Medium', 'Bold'] as $kalinlik) {
            $yazi = new YaziTipi('T', resource_path("yazi-tipleri/PlusJakartaSans-{$kalinlik}.ttf"));
            $soru = $yazi->kodla('?');
            foreach (mb_str_split('ğüşıöçĞÜŞİÖÇ₺·×—–âî%') as $harf) {
                $this->assertNotSame($soru, $yazi->kodla($harf), $harf);
            }
            $this->assertSame($soru, $yazi->kodla('😀'));
        }
    }

    public function test_baska_hane_goremez_ayni_haneden_es_gorur(): void
    {
        $this->hepsiniEkle();

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci)->getJson('/api/v1/aile/rapor')->assertOk()->assertJsonPath('kayit', 0)->assertJsonPath('gelir', 0)->assertJsonPath('gider', 0);
        $md = $this->get('/api/v1/aile/rapor/dosya?bicim=md')->assertOk()->getContent();
        foreach (['ŞOK MARKET', 'Kreş', 'Ahmet', 'THYAO', 'Yanlış kayıt', 'Örnek hane'] as $gizli) {
            $this->assertStringNotContainsString($gizli, $md);
        }

        $es = User::factory()->create(['hane_id' => $this->ben->hane_id]);
        $this->actingAs($es)->getJson('/api/v1/aile/rapor')->assertOk()->assertJsonPath('gelir', 45000.5)
            ->assertJsonPath('kayit', $this->rapor()['kayit']);
    }

    public function test_hane_kurulmadan_onceki_silinen_kaydi_yalniz_silen_gorur(): void
    {
        $es = User::factory()->create(['hane_id' => $this->ben->hane_id]);
        SilinenKaydi::create(['hane_id' => null, 'tur' => 'islem', 'kayit_id' => 1, 'baslik' => 'Eski alış', 'icerik' => [], 'silen_id' => $es->id, 'silen_ad' => 'Eş', 'silindi_at' => now()]);

        $this->assertSame([], $this->rapor()['bolumler']);
        $this->actingAs($es)->getJson('/api/v1/aile/rapor')->assertJsonPath('bolumler.0.id', 'silinenler');
    }
}
