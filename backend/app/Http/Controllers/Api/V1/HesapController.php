<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\HesapTuru;
use App\Http\Controllers\Controller;
use App\Models\Hesap;
use App\Models\Islem;
use App\Models\PozisyonAyari;
use App\Models\Varlik;
use App\Services\Portfoy\PortfoyHesabi;
use App\Services\Portfoy\PozisyonAktarimi;
use App\Services\Portfoy\TemettuPaylari;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class HesapController extends Controller
{
    public function __construct(private PortfoyHesabi $portfoy) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'hesaplar' => $this->portfoy->hesapla($request->user())['hesaplar'],
            'turler' => collect(HesapTuru::cases())->map(fn (HesapTuru $t): array => ['deger' => $t->value, 'etiket' => $t->etiket()]),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $veri = $this->dogrula($request, null);
        // Hanedeki hesaplar birlikte dizilir: yeni hesap hepsinin sonuna
        $hesap = $request->user()->hesaplar()->create([
            ...$veri,
            'sira' => (int) Hesap::erisilebilir($request->user())->max('sira') + 1,
        ]);

        return response()->json(['hesap' => $hesap->ozet(), 'message' => 'Hesap eklendi.'], 201);
    }

    /**
     * Hesabın varlıkları (pozisyonlar) ve işlem geçmişi.
     */
    public function show(Request $request, Hesap $hesap, TemettuPaylari $paylar): JsonResponse
    {
        Gate::authorize('view', $hesap);
        $portfoy = $this->portfoy->hesapla($request->user(), $hesap->id);
        $islemler = Islem::where('hesap_id', $hesap->id)->with('varlik')->orderByDesc('tarih')->orderByDesc('id')->get();
        $pay = $paylar->bul($islemler);

        return response()->json([
            'hesap' => $portfoy['hesaplar'][0],
            'pozisyonlar' => $portfoy['pozisyonlar'],
            'dagilim' => $portfoy['dagilim'],
            'islemler' => $islemler->map(fn (Islem $i): array => [...$i->ozet(), ...$pay[$i->id] ?? [], 'varlik' => $i->varlik->ozet(), 'hesap_dahil' => $hesap->toplama_dahil]),
        ]);
    }

    /**
     * Hesaptaki bir yatırım satırını (varlık) genel yatırım toplamına ve zekât hesabına dahil eder ya da çıkarır.
     * Dahil olmayanlar `pozisyon_ayarlari`nda satır olarak durur; dahil edilince satır silinir.
     */
    public function pozisyonDahil(Request $request, Hesap $hesap, Varlik $varlik): JsonResponse
    {
        Gate::authorize('update', $hesap);
        $veri = $request->validate(['dahil' => ['required', 'boolean']]);
        if (! Islem::where('hesap_id', $hesap->id)->where('varlik_id', $varlik->id)->exists()) {
            abort(422, 'Bu hesapta bu varlığa ait kayıt yok.');
        }
        if ($veri['dahil']) {
            PozisyonAyari::where('hesap_id', $hesap->id)->where('varlik_id', $varlik->id)->delete();
        } else {
            PozisyonAyari::updateOrCreate(['hesap_id' => $hesap->id, 'varlik_id' => $varlik->id], ['dahil' => false]);
        }

        return response()->json([
            'dahil' => (bool) $veri['dahil'],
            'message' => $veri['dahil'] ? 'Genel toplama eklendi.' : 'Genel toplamdan ve zekâttan çıkarıldı.',
        ]);
    }

    /**
     * Hesaptaki bir yatırımı (varlık) hanedeki başka bir hesaba aktarır: kaynakta satış, hedefte alış; maliyet taşınır.
     */
    public function pozisyonAktar(Request $request, Hesap $hesap, Varlik $varlik, PozisyonAktarimi $aktarim): JsonResponse
    {
        Gate::authorize('update', $hesap);
        $veri = $request->validate([
            'hedef_hesap_id' => ['required', 'integer', Rule::exists('hesaplar', 'id')->whereIn('user_id', $request->user()->haneKullaniciIdleri())],
            'miktar' => ['required', 'numeric', 'gt:0', 'max:1000000000000'],
            'tarih' => ['required', 'date', 'before_or_equal:today'],
            'not' => ['nullable', 'string', 'max:200'],
        ], [
            'tarih.before_or_equal' => 'İleri tarihli aktarım girilemez.',
        ], ['hedef_hesap_id' => 'hedef hesap', 'miktar' => 'miktar', 'tarih' => 'tarih']);
        $hedef = Hesap::findOrFail((int) $veri['hedef_hesap_id']);
        Gate::authorize('update', $hedef);

        $sonuc = $aktarim->aktar($request->user(), $hesap, $hedef, $varlik, (float) $veri['miktar'], Carbon::parse($veri['tarih']), $veri['not'] ?? null);

        return response()->json(['aktarim' => $sonuc, 'message' => $hesap->ad.' → '.$hedef->ad.' aktarıldı.'], 201);
    }

    public function update(Request $request, Hesap $hesap): JsonResponse
    {
        Gate::authorize('update', $hesap);
        $hesap->update($this->dogrula($request, $hesap));

        return response()->json(['hesap' => $hesap->ozet(), 'message' => 'Hesap güncellendi.']);
    }

    /**
     * Hesap işlemleriyle birlikte silinir (arayüz onay ister).
     */
    public function destroy(Hesap $hesap): JsonResponse
    {
        Gate::authorize('delete', $hesap);
        $hesap->delete();

        return response()->json(['message' => 'Hesap silindi.']);
    }

    public function sirala(Request $request): JsonResponse
    {
        $veri = $request->validate([
            'ids' => ['required', 'array', 'max:200'],
            'ids.*' => ['integer', 'distinct', Rule::exists('hesaplar', 'id')->whereIn('user_id', $request->user()->haneKullaniciIdleri())],
        ]);
        foreach ($veri['ids'] as $sira => $id) {
            Hesap::whereKey($id)->erisilebilir($request->user())->update(['sira' => $sira + 1]);
        }

        return response()->json(['message' => 'Sıra kaydedildi.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function dogrula(Request $request, ?Hesap $hesap): array
    {
        return $request->validate([
            'ad' => ['required', 'string', 'max:60', Rule::unique('hesaplar', 'ad')->where('user_id', $request->user()->id)->ignore($hesap?->id)],
            'tur' => ['required', Rule::enum(HesapTuru::class)],
            'renk' => ['nullable', 'string', 'max:20', 'regex:/^[a-z0-9#-]+$/i'],
            'not' => ['nullable', 'string', 'max:500'],
            'toplama_dahil' => ['sometimes', 'boolean'],
            'zekata_dahil' => ['sometimes', 'boolean'],
            'zekat_notu' => ['nullable', 'string', 'max:255'],
        ], ['ad.unique' => 'Bu adla bir hesabınız zaten var.'], ['ad' => 'hesap adı', 'tur' => 'hesap türü']);
    }
}
