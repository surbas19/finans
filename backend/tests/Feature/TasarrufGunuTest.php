<?php

namespace Tests\Feature;

use App\Models\Hesap;
use App\Models\Islem;
use App\Models\Tasarruf;
use App\Models\TasarrufGunu;
use App\Models\User;
use App\Models\Varlik;
use App\Services\Aile\HaneYonetimi;
use App\Services\Portfoy\PortfoyHesabi;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;
use Tests\VarlikYardimcisi;

/**
 * Altın / döviz günü: her ay sabit miktar alım şablonu; alım kullanıcı onayıyla tasarruf kaydı olur (gun_id), kime
 * verildiği notta durur; başka hane göremez / değiştiremez.
 */
class TasarrufGunuTest extends TestCase
{
    use RefreshDatabase, VarlikYardimcisi;

    private User $ben;

    private Hesap $hesap;

    private Varlik $altin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-13 10:00:00');
        $this->ben = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($this->ben);
        $this->hesap = Hesap::factory()->create(['user_id' => $this->ben->id, 'ad' => 'Evde']);
        $this->altin = $this->varlik('GRAM', 'altin', 3000);
        $this->actingAs($this->ben);
    }

    private function gunEkle(array $alanlar = []): int
    {
        return $this->postJson('/api/v1/aile/tasarruf-gunleri', [
            'ad' => 'Mahalle altın günü', 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 5,
            'ay_gunu' => 10, 'baslangic' => '2026-09-01', 'ay_sayisi' => 6, ...$alanlar,
        ])->assertCreated()->json('gun.id');
    }

    public function test_gun_eklenir_ayda_bekler_alim_onaylaninca_yapildi_olur_ve_tasarrufa_yazilir(): void
    {
        $id = $this->gunEkle();
        $this->getJson('/api/v1/aile/tasarruf-gunleri?donem=2026-11')->assertOk()
            ->assertJsonPath('gunler.0.miktar', '5')->assertJsonPath('gunler.0.varlik_ad', 'GRAM adı')
            ->assertJsonPath('ay.0.durum', 'bekliyor')->assertJsonPath('ay.0.vadesi_geldi', true)->assertJsonPath('ay.0.tarih', '2026-11-10');

        $ozet = $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertOk();
        $ozet->assertJsonPath('gunler.0.durum', 'bekliyor')->assertJsonPath('tasarruf.toplam', 0);

        // Ay gelince kullanıcı onaylar; kime verildiği notta yazılı: başkasına verildiği için hiçbir hesaba yazılmaz
        $kayit = $this->postJson('/api/v1/aile/tasarruflar', [
            'varlik_id' => $this->altin->id, 'miktar' => 5, 'birim_fiyat' => 3000,
            'tarih' => '2026-11-10', 'gun_id' => $id, 'not' => 'Kasım: Ayşe teyzeye verildi',
        ])->assertCreated()->assertJsonPath('tasarruf.gun_id', $id)->assertJsonPath('tasarruf.gun_ad', 'Mahalle altın günü')
            ->assertJsonPath('tasarruf.tutar', 15000)->assertJsonPath('tasarruf.hesaba_eklendi', false)
            ->assertJsonPath('tasarruf.miktar', 5)->assertJsonPath('tasarruf.varlik_ad', 'GRAM adı')->assertJsonPath('uyari', null);
        $this->assertSame('Kasım: Ayşe teyzeye verildi', Tasarruf::find($kayit->json('tasarruf.id'))->not);
        $this->assertSame(0, Islem::count()); // portföye / hesaba hiçbir şey yazılmadı
        $this->assertSame(0.0, (float) app(PortfoyHesabi::class)->hesapla($this->ben)['toplam']['deger']);

        $this->getJson('/api/v1/aile/ozet?ay=2026-11')
            ->assertJsonPath('gunler.0.durum', 'yapildi')->assertJsonPath('gunler.0.vadesi_geldi', false)
            ->assertJsonPath('tasarruf.toplam', 15000)->assertJsonPath('tasarruf.kalemler.0.gun_ad', 'Mahalle altın günü');
    }

    public function test_gun_yalniz_suresi_icindeki_aylarda_gorunur(): void
    {
        $this->gunEkle(['baslangic' => '2026-09-01', 'ay_sayisi' => 2]); // Eylül, Ekim
        $this->getJson('/api/v1/aile/ozet?ay=2026-08')->assertJsonCount(0, 'gunler');
        $this->getJson('/api/v1/aile/ozet?ay=2026-09')->assertJsonCount(1, 'gunler');
        $this->getJson('/api/v1/aile/ozet?ay=2026-10')->assertJsonCount(1, 'gunler');
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonCount(0, 'gunler');
        // Süresiz gün
        $this->gunEkle(['ad' => 'Süresiz', 'ay_sayisi' => null]);
        $this->getJson('/api/v1/aile/ozet?ay=2027-03')->assertJsonCount(1, 'gunler')->assertJsonPath('gunler.0.gun.ad', 'Süresiz');
    }

    public function test_ayni_gun_icin_ikinci_alim_uyarir_gun_silinince_kayit_kalir(): void
    {
        $id = $this->gunEkle();
        $govde = ['hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 5, 'birim_fiyat' => 3000, 'tarih' => '2026-11-10', 'gun_id' => $id];
        $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertCreated();
        $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertCreated()->assertJsonPath('uyari', fn ($u): bool => is_string($u) && str_contains($u, 'zaten'));

        $this->deleteJson("/api/v1/aile/tasarruf-gunleri/{$id}")->assertOk();
        $this->assertSame(0, TasarrufGunu::count());
        $this->assertSame(2, Tasarruf::count());
        $this->assertNull(Tasarruf::first()->gun_id);
    }

    public function test_dogrulama_ay_gunu_miktar_bes_ve_baska_hanenin_hesabi(): void
    {
        $temel = ['ad' => 'Gün', 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 5, 'ay_gunu' => 10, 'baslangic' => '2026-11-01'];
        $this->postJson('/api/v1/aile/tasarruf-gunleri', [...$temel, 'ay_gunu' => 31])->assertStatus(422)->assertJsonValidationErrors('ay_gunu');
        $this->postJson('/api/v1/aile/tasarruf-gunleri', [...$temel, 'miktar' => 0])->assertStatus(422)->assertJsonValidationErrors('miktar');
        $bes = $this->varlik('BES1', 'bes', null);
        $this->postJson('/api/v1/aile/tasarruf-gunleri', [...$temel, 'varlik_id' => $bes->id])->assertStatus(422)->assertJsonValidationErrors('varlik_id');

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $yabanciHesap = Hesap::factory()->create(['user_id' => $yabanci->id]);
        $this->postJson('/api/v1/aile/tasarruf-gunleri', [...$temel, 'hesap_id' => $yabanciHesap->id])->assertStatus(422)->assertJsonValidationErrors('hesap_id');
    }

    public function test_baska_hane_gunu_goremez_degistiremez_ve_alimina_baglayamaz(): void
    {
        $id = $this->gunEkle();

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $yabanciHesap = Hesap::factory()->create(['user_id' => $yabanci->id]);
        $this->actingAs($yabanci);
        $this->getJson('/api/v1/aile/tasarruf-gunleri?donem=2026-11')->assertOk()->assertJsonCount(0, 'gunler')->assertJsonCount(0, 'ay');
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonCount(0, 'gunler');
        $this->putJson("/api/v1/aile/tasarruf-gunleri/{$id}", ['ad' => 'x', 'hesap_id' => $yabanciHesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'ay_gunu' => 1, 'baslangic' => '2026-11-01'])->assertForbidden();
        $this->deleteJson("/api/v1/aile/tasarruf-gunleri/{$id}")->assertForbidden();
        // Başka hanenin gününe tasarruf bağlanamaz
        $this->postJson('/api/v1/aile/tasarruflar', [
            'hesap_id' => $yabanciHesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'birim_fiyat' => 3000, 'tarih' => '2026-11-10', 'gun_id' => $id,
        ])->assertStatus(422)->assertJsonValidationErrors('gun_id');
        $this->assertSame(1, TasarrufGunu::count());
    }

    public function test_bizde_ay_alim_beklenmez_sira_bizde_gorunur_ve_sure_icinde_olmali(): void
    {
        $this->gunEkle(['baslangic' => '2026-09-01', 'ay_sayisi' => 6, 'bizde_ay' => '2026-11']);

        $this->getJson('/api/v1/aile/ozet?ay=2026-10')->assertJsonPath('gunler.0.durum', 'bekliyor')->assertJsonPath('gunler.0.vadesi_geldi', true);
        // Sıra bizde: alım beklenmez, vadesi gelmiş sayılmaz
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertOk()
            ->assertJsonPath('gunler.0.durum', 'sira_bizde')->assertJsonPath('gunler.0.vadesi_geldi', false)
            ->assertJsonPath('gunler.0.gun.bizde_ay', '2026-11');

        // Aralık dışı ay reddedilir (başlangıçtan önce / süreden sonra)
        $this->postJson('/api/v1/aile/tasarruf-gunleri', ['ad' => 'x', 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'ay_gunu' => 5, 'baslangic' => '2026-09-01', 'ay_sayisi' => 2, 'bizde_ay' => '2026-12'])
            ->assertStatus(422)->assertJsonValidationErrors('bizde_ay');
        $this->postJson('/api/v1/aile/tasarruf-gunleri', ['ad' => 'x', 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'ay_gunu' => 5, 'baslangic' => '2026-09-01', 'bizde_ay' => '2026-08'])
            ->assertStatus(422)->assertJsonValidationErrors('bizde_ay');
        $this->postJson('/api/v1/aile/tasarruf-gunleri', ['ad' => 'x', 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'ay_gunu' => 5, 'baslangic' => '2026-09-01', 'bizde_ay' => 'kasım'])
            ->assertStatus(422)->assertJsonValidationErrors('bizde_ay');

        // Sıra bizde olan ay yine de alım girilirse yapıldı sayılır (engellenmez)
        $id = Tasarruf::count() === 0 ? TasarrufGunu::value('id') : 0;
        $this->postJson('/api/v1/aile/tasarruflar', ['hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'birim_fiyat' => 3000, 'tarih' => '2026-11-10', 'gun_id' => $id])->assertCreated();
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('gunler.0.durum', 'yapildi');
    }

    public function test_notsuz_gun_alimi_hesaba_yazilir_notlu_olmayan_gun_disi_alimda_hesap_zorunlu_verilen_alim_silinir(): void
    {
        $id = $this->gunEkle();
        $govde = ['varlik_id' => $this->altin->id, 'miktar' => 2, 'birim_fiyat' => 3000, 'tarih' => '2026-11-10'];

        // Not boş → hesaba alış yazılır (önceki davranış); hesap zorunlu
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'gun_id' => $id])->assertStatus(422)->assertJsonValidationErrors('hesap_id');
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'gun_id' => $id, 'hesap_id' => $this->hesap->id])
            ->assertCreated()->assertJsonPath('tasarruf.hesaba_eklendi', true)->assertJsonPath('tasarruf.miktar', 2);
        $this->assertSame(1, Islem::count());
        // Not dolu ama gün yok → normal tasarruf: hesap gerekir, hesaba yazılır
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'not' => 'hediye'])->assertStatus(422)->assertJsonValidationErrors('hesap_id');

        // Verilen alım: aylık tasarruf toplamında, hesapta yok; silince yalnız satır gider
        $v = $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'gun_id' => $id, 'not' => 'Ayşe teyze'])->assertCreated()->json('tasarruf.id');
        $this->assertSame(1, Islem::count());
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('tasarruf.toplam', 12000)->assertJsonCount(2, 'tasarruf.kalemler');
        $this->deleteJson("/api/v1/aile/tasarruflar/{$v}")->assertOk();
        $this->assertSame(1, Islem::count());
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('tasarruf.toplam', 6000);
    }

    public function test_baska_hane_verilen_alimi_goremez_silemez(): void
    {
        $id = $this->gunEkle();
        $v = $this->postJson('/api/v1/aile/tasarruflar', ['varlik_id' => $this->altin->id, 'miktar' => 1, 'birim_fiyat' => 3000, 'tarih' => '2026-11-10', 'gun_id' => $id, 'not' => 'x'])->json('tasarruf.id');
        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci)->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('tasarruf.toplam', 0);
        $this->deleteJson("/api/v1/aile/tasarruflar/{$v}")->assertForbidden();
    }

    private function evdeAltin(float $miktar, ?float $fiyat = 2000, string $tarih = '2026-10-01'): Islem
    {
        return Islem::create(['user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id,
            'tur' => $fiyat === null ? 'mevcut' : 'alis', 'miktar' => $miktar, 'birim_fiyat' => $fiyat, 'komisyon' => 0, 'tarih' => $tarih]);
    }

    /** @return array<string, mixed> */
    private function eldeki(): array
    {
        return app(PortfoyHesabi::class)->hesapla($this->ben)['pozisyonlar']->firstWhere('varlik.kod', 'GRAM') ?? ['miktar' => 0];
    }

    public function test_evdeki_altindan_verilir_hesaptan_cikar_butce_ve_gerceklesen_degismez_gun_yapildi(): void
    {
        $id = $this->gunEkle();
        $this->evdeAltin(8);
        $this->evdeAltin(4, null);

        $kayit = $this->postJson('/api/v1/aile/tasarruflar', [
            'elden' => true, 'gun_id' => $id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 3, 'tarih' => '2026-11-13', 'not' => 'Ayşe teyze',
        ])->assertCreated()->assertJsonPath('tasarruf.elden', true)->assertJsonPath('tasarruf.hesaba_eklendi', false)
            ->assertJsonPath('tasarruf.tutar', 0)->assertJsonPath('tasarruf.elden_deger', 9000)->assertJsonPath('tasarruf.hesap_ad', 'Evde')
            ->json('tasarruf');

        $eldeki = $this->eldeki();
        $this->assertEquals(9, $eldeki['miktar']);
        // Ortalama maliyet aynı; satış değil: gerçekleşen kâr / zarar yok, eksik de sayılmaz
        $this->assertEquals(2000, $eldeki['ortalama_maliyet']);
        $this->assertNull($eldeki['gerceklesen_kz']);
        $this->assertFalse($eldeki['gerceklesen_kz_eksik']);

        // Bütçeden para çıkmadı, gün yapıldı; Ay saatinde tutar yok
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('tasarruf.toplam', 0)->assertJsonPath('kalan', 0)
            ->assertJsonPath('gunler.0.durum', 'yapildi')->assertJsonPath('gunler.0.elden', true)->assertJsonPath('tasarruf.kalemler.0.not', 'Ayşe teyze');
        $olay = collect($this->getJson('/api/v1/aile/para-takvimi?ay=2026-11')->assertOk()->json('olaylar'))->firstWhere('tur', 'gun');
        $this->assertSame('tamam', $olay['durum']);
        $this->assertNull($olay['tutar']);
        $ay = collect($this->getJson('/api/v1/aile/tasarruf-ozeti?yil=2026')->assertOk()->json('aylar'))->firstWhere('donem', '2026-11');
        $this->assertNull($ay['deger']);
        $this->getJson("/api/v1/aile/tasarruflar/{$kayit['id']}/ozet")->assertOk()->assertJsonPath('karsilastirilir', false);

        // Çıkış Portföy'den düzenlenmez / silinmez; tasarruf silinince altın hesaba döner
        $this->getJson("/api/v1/islemler/{$kayit['islem_id']}/ozet")->assertOk()->assertJsonPath('karsilastirilir', false)->assertJsonPath('islem.bag_turu', 'gun');
        $this->deleteJson("/api/v1/islemler/{$kayit['islem_id']}")->assertStatus(422);
        $this->putJson("/api/v1/islemler/{$kayit['islem_id']}", ['hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'tur' => 'satis', 'miktar' => 1, 'tarih' => '2026-11-13'])->assertStatus(422);
        $this->deleteJson("/api/v1/aile/tasarruflar/{$kayit['id']}")->assertOk();
        $this->assertEquals(12, $this->eldeki()['miktar']);
        $this->getJson('/api/v1/aile/ozet?ay=2026-11')->assertJsonPath('gunler.0.durum', 'bekliyor');
    }

    public function test_evdekinden_verme_dogrulanir_yetmeyen_miktar_gunsuz_nakit_ve_sonraki_satis(): void
    {
        $id = $this->gunEkle();
        $this->evdeAltin(5);
        $govde = ['elden' => true, 'gun_id' => $id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 5, 'tarih' => '2026-11-10'];

        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'miktar' => 6])->assertStatus(422)->assertJsonValidationErrors('miktar');
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'tarih' => '2026-09-15'])->assertStatus(422)->assertJsonValidationErrors('miktar');
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'gun_id' => null])->assertStatus(422)->assertJsonValidationErrors('gun_id');
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'hesap_id' => null, 'not' => 'Ayşe'])->assertStatus(422)->assertJsonValidationErrors('hesap_id');
        $nakit = $this->varlik('TL', 'nakit', null, kaynak: 'sabit');
        $this->postJson('/api/v1/aile/tasarruflar', [...$govde, 'varlik_id' => $nakit->id])->assertStatus(422)->assertJsonValidationErrors('varlik_id');
        // Sonraki tarihli satış elde olandan fazla kalır
        Islem::create(['user_id' => $this->ben->id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'tur' => 'satis', 'miktar' => 2, 'birim_fiyat' => 3000, 'komisyon' => 0, 'tarih' => '2026-11-12']);
        $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertStatus(422)->assertJsonValidationErrors('miktar');

        $this->assertSame(0, Tasarruf::count());
        $this->assertSame(2, Islem::count());
    }

    public function test_evdekinden_verilen_duzeltilir_yeni_alima_ve_geri_cevrilir(): void
    {
        $id = $this->gunEkle();
        $this->evdeAltin(5);
        $govde = ['elden' => true, 'gun_id' => $id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 5, 'tarih' => '2026-11-10'];
        $t = $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertCreated()->json('tasarruf.id');

        // Kendi çıkardığı miktar geri sayılır: 5'ten 4'e
        $this->putJson("/api/v1/aile/tasarruflar/{$t}", [...$govde, 'miktar' => 4])->assertOk()->assertJsonPath('tasarruf.miktar', 4);
        $this->assertEquals(1, $this->eldeki()['miktar']);

        // Yeni alındı: hesaba alış, bütçede tutar
        $this->putJson("/api/v1/aile/tasarruflar/{$t}", [...$govde, 'elden' => false, 'miktar' => 2, 'birim_fiyat' => 3000])->assertOk()
            ->assertJsonPath('tasarruf.elden', false)->assertJsonPath('tasarruf.hesaba_eklendi', true)->assertJsonPath('tasarruf.tutar', 6000);
        $this->assertEquals(7, $this->eldeki()['miktar']);

        // Yeniden evdekinden: alış kalkar, çıkış yazılır
        $this->putJson("/api/v1/aile/tasarruflar/{$t}", [...$govde, 'miktar' => 2])->assertOk()->assertJsonPath('tasarruf.tutar', 0);
        $this->assertEquals(3, $this->eldeki()['miktar']);
        $this->assertSame(1, Tasarruf::count());
        $this->assertSame(2, Islem::count());

        // Gün silinse de kayıt düzeltilir
        $this->deleteJson("/api/v1/aile/tasarruf-gunleri/{$id}")->assertOk();
        $this->putJson("/api/v1/aile/tasarruflar/{$t}", [...$govde, 'gun_id' => null, 'miktar' => 1])->assertOk();
        $this->assertEquals(4, $this->eldeki()['miktar']);
    }

    public function test_baska_hane_evdekinden_veremez_goremez_degistiremez(): void
    {
        $id = $this->gunEkle();
        $this->evdeAltin(5);
        $govde = ['elden' => true, 'gun_id' => $id, 'hesap_id' => $this->hesap->id, 'varlik_id' => $this->altin->id, 'miktar' => 1, 'tarih' => '2026-11-10'];
        $t = $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertCreated()->json('tasarruf.id');

        $yabanci = User::factory()->create();
        app(HaneYonetimi::class)->hazirla($yabanci);
        $this->actingAs($yabanci);
        $this->postJson('/api/v1/aile/tasarruflar', $govde)->assertStatus(422)->assertJsonValidationErrors(['gun_id', 'hesap_id']);
        $this->putJson("/api/v1/aile/tasarruflar/{$t}", $govde)->assertForbidden();
        $this->getJson("/api/v1/aile/tasarruflar/{$t}/ozet")->assertForbidden();
        $this->deleteJson("/api/v1/aile/tasarruflar/{$t}")->assertForbidden();
        $this->assertEquals(4, $this->eldeki()['miktar']);
    }
}
