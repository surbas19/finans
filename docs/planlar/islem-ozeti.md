# İşlem özeti kartı ("O gün → bugün")

Kullanıcı seçimi 2026-12-19: artifact'taki 5 tasarımdan **3 · O gün → bugün**; ek olarak işlem notu da kartta görünür.

## İstek
Portföy işlem listesinde (İşlemler, hesap detayı → Hareketler, varlık detayı; tek bileşen `IslemListesi`) bir işleme
dokununca düzenleme yerine özet kartı açılır. Kartta şimdiki değere göre fark yeşil (kâr) / kırmızı (zarar), işlem notu,
düzenleme için ayrı ✎ simgesi.

## Hesap (arka uç, tek yer)
`GET islemler/{islem}/ozet` (`IslemOzeti` servisi; hane kuralı: hesaba erişemeyen 403):
- Alış / elde olan (birim fiyatlı, fiyatlı varlık): **o gün** = miktar × birim + komisyon (maliyet), **bugün** = miktar × güncel TL fiyatı;
  fark = bugün − o gün (kâr yeşil).
- Satış: **o gün** = miktar × birim − komisyon (eline geçen), **bugün olsaydı** = miktar × güncel; fark = bugün − o gün
  (pozitif = satıştan sonra fiyat yükseldi → kırmızı "satmasaydınız"); **gerçekleşen K/Z**: aynı hesap + varlığın dahil
  işlemleri `Pozisyon` ile bu satışa kadar oynatılır (satıştan önceki ortalama maliyet, gerçekleşen artışı; maliyeti
  bilinmeyen kısım varsa "eksik").
- Fiyatı / birim fiyatı bilinmeyen, nakit, BES, temettü, bedelsiz: fark yok (null), kart yalnız bilgi gösterir.
- USD fiyatlı varlık güncel fiyatı USD/TRY ile TL'ye (`PortfoyHesabi::tlFiyat`).

## Ön yüz
`IslemOzetiDialog` (`UygulamaPenceresi`, telefonda alt sayfa): başlık (logo, kod, tür, İ-no, tarih, hesap) + ✎ Düzenle
(aktarım / temettü eşleşik kaydında ✎ yerine Sil), "O gün → Bugün" iki kutu + fark şeridi, satışta gerçekleşen kâr kartı,
**Not** bölümü (boşsa "Not eklenmemiş"). `IslemListesi` satırına dokununca bu açılır (telefon + masaüstü); masaüstündeki
✎ / 🗑 düğmeleri kalır.

## Adımlar
1. Arka uç servis + uç + testler (alış kâr / zarar, satış gerçekleşen + satmasaydınız, USD, fiyatsız, başka hane 403)
2. Ön yüz pencere + liste bağlantısı + testler
3. Tüm testler, CLAUDE.md, ILERLEME, yayın

## Ek: tasarruf kalemleri (2026-12-19)
Kullanıcı: "Tasarruf kısmındaki işlemlere niye uygulamadın, özet kısmında da işlemler var".
- Arka uç: `IslemOzeti::karsilastir(varlik, miktar, oGun)` ayrıldı; `TasarrufOzeti` (bağlı alış varsa ondan, verilen alımda tasarrufun tutarından); `GET aile/tasarruflar/{tasarruf}/ozet` (`hane-kaydi`); `TasarrufOzetiTest`.
- Ön yüz: ortak `OGunBugunKarti` + `OzetNotu`; `TasarrufOzetiDialog`; `TasarrufKalemi` dokununca `ac` olayı; Bütçe Özet ve Tasarruf sekmesinde özet → ✎ Düzenle → `TasarrufFormu`.
