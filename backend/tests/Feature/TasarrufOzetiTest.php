<?php

namespace Tests\Feature;

use App\Models\Hesap;
use App\Models\Tasarruf;
use App\Models\User;
use App\Services\Aile\HaneYonetimi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Tasarruf özeti kartı (`GET aile/tasarruflar/{tasarruf}/ozet`): hesaba eklenen alımda bağlı alıştan, başkasına
 * verilen alımda tasarrufun tutar / miktarından o gün → bugün farkı; not; hane izolasyonu.
 */
class TasarrufOzetiTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private Hesap $hesap;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-19 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->hesap = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Evde']);
        $this->actingAs($this->ben);
    }

    public function test_hesaba_eklenen_alimda_maliyet_bugunku_degerle_karsilastirilir(): void
    {
        $altin = $this->varlik('GRAM', 'altin', 3000);
        $id = $this->postJson('/api/v1/aile/tasarruflar', [
            'hesap_id' => $this->hesap->id, 'varlik_id' => $altin->id, 'miktar' => 2, 'birim_fiyat' => 2800, 'komisyon' => 10,
            'tarih' => '2026-11-10', 'not' => 'Doğum günü',
        ])->assertCreated()->json('tasarruf.id');

        $this->getJson("/api/v1/aile/tasarruflar/{$id}/ozet")->assertOk()
            ->assertJsonPath('tasarruf.no', 'T-'.$id)
            ->assertJsonPath('tasarruf.not', 'Doğum günü')
            ->assertJsonPath('tasarruf.hesap_ad', 'Evde')
            ->assertJsonPath('karsilastirilir', true)
            ->assertJsonPath('o_gun', 5610)    // 2 × 2.800 + 10
            ->assertJsonPath('bugun', 6000)
            ->assertJsonPath('fark', 390)
            ->assertJsonPath('fark_yuzde', 6.95)
            ->assertJsonMissingPath('gerceklesen');
    }

    public function test_baskasina_verilen_alimda_tasarruf_tutari_ile_karsilastirilir_zarar(): void
    {
        $altin = $this->varlik('CEYREK', 'altin', 5000);
        $t = Tasarruf::create([
            'hane_id' => $this->ben->hane_id, 'varlik_id' => $altin->id, 'miktar' => 1, 'tarih' => '2026-11-01',
            'donem' => '2026-11', 'tutar_tl' => '5200.00', 'not' => 'Ayşe\'ye', 'olusturan_id' => $this->ben->id,
        ]);

        $this->getJson("/api/v1/aile/tasarruflar/{$t->id}/ozet")->assertOk()
            ->assertJsonPath('tasarruf.hesaba_eklendi', false)
            ->assertJsonPath('o_gun', 5200)
            ->assertJsonPath('bugun', 5000)
            ->assertJsonPath('fark', -200);
    }

    public function test_nakit_tasarrufta_fark_yok(): void
    {
        $nakit = $this->varlik('TL', 'nakit', null);
        $id = $this->postJson('/api/v1/aile/tasarruflar', ['hesap_id' => $this->hesap->id, 'varlik_id' => $nakit->id, 'miktar' => 5000, 'tarih' => '2026-11-12'])
            ->assertCreated()->json('tasarruf.id');

        $this->getJson("/api/v1/aile/tasarruflar/{$id}/ozet")->assertOk()
            ->assertJsonPath('karsilastirilir', false)
            ->assertJsonPath('fark', null)
            ->assertJsonPath('tasarruf.tutar', 5000);
    }

    public function test_baska_hane_goremez(): void
    {
        $altin = $this->varlik('GRAM', 'altin', 3000);
        $id = $this->postJson('/api/v1/aile/tasarruflar', [
            'hesap_id' => $this->hesap->id, 'varlik_id' => $altin->id, 'miktar' => 1, 'birim_fiyat' => 2800, 'tarih' => '2026-11-10',
        ])->assertCreated()->json('tasarruf.id');

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci)->getJson("/api/v1/aile/tasarruflar/{$id}/ozet")->assertForbidden();
    }
}
