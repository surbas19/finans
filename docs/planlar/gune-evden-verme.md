# Güne evdeki altından verme

İstek (2026-12-28): "evdeki altınlardan güne transfer edebileyim, gün için böyle bir seçenek olsun."

## Davranış
- Altın / döviz gününün o ayki alımı iki yoldan girilir: **Yeni aldım** (bugüne kadarki gibi) ya da **Evdeki altından** (döviz gününde "Evdeki dövizden"). Seçim, gün satırındaki düğmeyle ya da açılan formun üstündeki iki düğmeyle yapılır.
- Evdekinden verince: seçilen hesaptan miktar çıkar, gün o ay yapılmış sayılır, **bütçeden para çıkmaz** (tasarruf toplamı ve kalan değişmez). Satış değildir: gerçekleşen kâr / zarar değişmez, miktar maliyetiyle birlikte çıkar.
- Günün türündeki bütün varlıklar listelenir (gram günü çeyrekle verilebilir); aynı varlık ve günün hesabı önce gelir. Miktar elde olanı aşamaz.
- Kayıt silinince miktar hesaba geri döner; "Yeni aldım"a çevrilebilir. Portföy'den düzenlenmez / silinmez.

## Veri
- `tasarruflar.elden` (migration `2026_12_28_000100`), `tutar_tl = 0`, `hesap_id` çıktığı hesap, `islem_id` çıkış.
- Çıkış `islemler`'de satış satırı + `bag_turu = gun` (`App\Services\Aile\GuneVerme`), `birim_fiyat` = o günkü değer (yalnız bilgi).

## Adımlar
- [x] Arka uç + testler
- [x] Ön yüz (`GuneVermeAlani`, `TasarrufFormu` seçimi, listeler, özetler, Ay saati) + testler
- [x] Ekran denetimi, bütün testler, CLAUDE.md, ILERLEME
- [x] Yayın (2026-12-28, `909727f`)
