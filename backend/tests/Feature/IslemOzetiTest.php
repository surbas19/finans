<?php

namespace Tests\Feature;

use App\Enums\IslemTuru;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\User;
use App\Models\Varlik;
use App\Services\Aile\HaneYonetimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * İşlem özeti kartı (`GET islemler/{islem}/ozet`): o gün → bugün farkı, satışta gerçekleşen K/Z, not, hane izolasyonu.
 */
class IslemOzetiTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private Hesap $hesap;

    private Varlik $gram;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->hesap = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Kasa']);
        $this->gram = $this->varlik('GRAM', 'altin', 3000);
        $this->actingAs($this->ben);
    }

    /**
     * @param  array<string, mixed>  $ek
     */
    private function islem(IslemTuru $tur, float $miktar, ?float $fiyat, string $tarih, array $ek = []): Islem
    {
        return Islem::create([
            'user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->gram->id,
            'tur' => $tur, 'miktar' => $miktar, 'birim_fiyat' => $fiyat, 'komisyon' => 0, 'tarih' => $tarih, ...$ek,
        ]);
    }

    public function test_alista_maliyet_bugunku_degerle_karsilastirilir_not_doner(): void
    {
        $kar = $this->islem(IslemTuru::Alis, 10, 2800, '2026-10-01', ['komisyon' => 20, 'not' => 'Bayram parası']);
        $this->getJson("/api/v1/islemler/{$kar->id}/ozet")->assertOk()
            ->assertJsonPath('karsilastirilir', true)
            ->assertJsonPath('o_gun', 28020)
            ->assertJsonPath('bugun', 30000)
            ->assertJsonPath('fark', 1980)
            ->assertJsonPath('fark_yuzde', 7.07)
            ->assertJsonPath('guncel_fiyat', 3000)
            ->assertJsonPath('gerceklesen', null)
            ->assertJsonPath('islem.not', 'Bayram parası')
            ->assertJsonPath('islem.no', 'İ-'.$kar->id)
            ->assertJsonPath('islem.hesap_ad', 'Kasa')
            ->assertJsonPath('islem.varlik.kod', 'GRAM');

        $zarar = $this->islem(IslemTuru::Alis, 10, 3200, '2026-10-02');
        $this->getJson("/api/v1/islemler/{$zarar->id}/ozet")->assertOk()
            ->assertJsonPath('o_gun', 32000)
            ->assertJsonPath('fark', -2000)
            ->assertJsonPath('fark_yuzde', -6.25);
    }

    public function test_satista_eline_gecen_bugunku_degerle_ve_gerceklesen_ortalama_maliyetle(): void
    {
        $this->islem(IslemTuru::Alis, 10, 2000, '2026-09-01');
        $this->islem(IslemTuru::Alis, 10, 2500, '2026-09-10'); // ortalama 2.250
        $satis = $this->islem(IslemTuru::Satis, 5, 2800, '2026-10-01', ['komisyon' => 10]);
        // Satıştan sonraki alış önceki ortalamayı değiştirmez
        $this->islem(IslemTuru::Alis, 5, 9000, '2026-11-01');

        $this->getJson("/api/v1/islemler/{$satis->id}/ozet")->assertOk()
            ->assertJsonPath('o_gun', 13990)       // 5 × 2.800 − 10
            ->assertJsonPath('bugun', 15000)       // 5 × 3.000
            ->assertJsonPath('fark', 1010)         // satıştan sonra fiyat yükseldi
            ->assertJsonPath('gerceklesen.ortalama_maliyet', 2250)
            ->assertJsonPath('gerceklesen.tutar', 2740)  // 13.990 − 5 × 2.250
            ->assertJsonPath('gerceklesen.yuzde', 24.36)
            ->assertJsonPath('gerceklesen.eksik', false);
    }

    public function test_haric_alis_satisin_maliyetine_girmez(): void
    {
        $this->islem(IslemTuru::Alis, 10, 2000, '2026-09-01');
        $this->islem(IslemTuru::Alis, 10, 4000, '2026-09-05', ['dahil' => false]);
        $satis = $this->islem(IslemTuru::Satis, 5, 2800, '2026-10-01');

        $this->getJson("/api/v1/islemler/{$satis->id}/ozet")->assertOk()
            ->assertJsonPath('gerceklesen.ortalama_maliyet', 2000)
            ->assertJsonPath('gerceklesen.tutar', 4000);
    }

    public function test_maliyeti_bilinmeyen_satista_gerceklesen_eksik(): void
    {
        $this->islem(IslemTuru::Mevcut, 10, null, '2026-09-01');
        $satis = $this->islem(IslemTuru::Satis, 5, 2800, '2026-10-01');

        $this->getJson("/api/v1/islemler/{$satis->id}/ozet")->assertOk()
            ->assertJsonPath('fark', 1000)
            ->assertJsonPath('gerceklesen.ortalama_maliyet', null)
            ->assertJsonPath('gerceklesen.eksik', true);
    }

    public function test_usd_fiyatli_varlik_kurla_tlye_cevrilir(): void
    {
        $this->varlik('USD', 'doviz', 40);
        $ons = $this->varlik('ONS', 'altin', 100, 'USD');
        $alis = Islem::create([
            'user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $ons->id,
            'tur' => IslemTuru::Alis, 'miktar' => 2, 'birim_fiyat' => 3500, 'komisyon' => 0, 'tarih' => '2026-10-01',
        ]);

        $this->getJson("/api/v1/islemler/{$alis->id}/ozet")->assertOk()
            ->assertJsonPath('guncel_fiyat', 4000)
            ->assertJsonPath('bugun', 8000)
            ->assertJsonPath('fark', 1000);
    }

    public function test_fiyati_bilinmeyen_ve_nakit_islemde_fark_yok(): void
    {
        $mevcut = $this->islem(IslemTuru::Mevcut, 3, null, '2026-09-01');
        $this->getJson("/api/v1/islemler/{$mevcut->id}/ozet")->assertOk()
            ->assertJsonPath('karsilastirilir', true)
            ->assertJsonPath('o_gun', null)
            ->assertJsonPath('bugun', 9000)
            ->assertJsonPath('fark', null);

        $tl = $this->varlik('TL', 'nakit', null);
        $nakit = Islem::create([
            'user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $tl->id,
            'tur' => IslemTuru::Alis, 'miktar' => 500, 'birim_fiyat' => 1, 'komisyon' => 0, 'tarih' => '2026-10-01',
        ]);
        $this->getJson("/api/v1/islemler/{$nakit->id}/ozet")->assertOk()
            ->assertJsonPath('karsilastirilir', false)
            ->assertJsonPath('fark', null)
            ->assertJsonPath('bugun', null);
    }

    public function test_baska_hane_goremez_ayni_hane_gorur(): void
    {
        $alis = $this->islem(IslemTuru::Alis, 1, 2800, '2026-10-01');

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci)->getJson("/api/v1/islemler/{$alis->id}/ozet")->assertForbidden();

        $es = User::factory()->create(['hane_id' => $this->ben->fresh()->hane_id]);
        $this->actingAs($es)->getJson("/api/v1/islemler/{$alis->id}/ozet")->assertOk()->assertJsonPath('fark', 200);
    }
}
