# Hesap detay ekranı: referans görsele göre yeniden tasarım

İstek (2026-12-19): hesap detayı (`/hesaplar/:id`, `HesapDetayView`) referans görseldeki gibi; **yalnız ön yüz**
(arka uç, API, veritabanı, hesap algoritmaları değişmez). Veriler mevcut uçlardan: `GET hesaplar/{id}` (hesap,
pozisyonlar, dağılım, işlemler), `GET ozet/gecmis?aralik=T&hesap_id=` (performans), `GET ozet` (genel toplam →
hesap payı), `GET temettu-planlari` (Temettü sekmesi, hesaba süzülür).

## Ekran (yukarıdan aşağı)
1. **Üst başlık** (sayfanın kendi başlığı; telefonda genel üst çubuk bu sayfada gizlenir, `meta.kendiBasligi`):
   ← geri, hesap ikonu (hesap renginde), ad, alt satırda hesap türü (+ başkasınınsa sahibi), ⋮ menü (Hesabı
   düzenle, İşlem ekle, Nakit, Toplu ekle / BES'te Tutarı güncelle, Hesabı sil). Hesap numarası tutulmadığı
   (kişisel veri kuralı) ve bildirim özelliği olmadığı için ikisi yok.
2. **Hesap değeri kartı** (koyu petrol yeşili, `color-mix` ile iki temada koyu): "Hesap Değeri" + göz (gizle /
   göster, localStorage), büyük değer, günlük değişim hapı (tutar + %), "Son 7 Gün" yüzdesi ve sağda eğri (son 7
   günün dönem K/Z'si / 7 gün önceki değer; eğri son 31 gün).
3. **Sekmeler** (hap düğmeler, yatay kayar): Özet · Varlıklar · Hareketler · Temettü · Analiz (`?sekme=`).
   - Özet: En değerli 6 varlık → Varlık dağılımı + Performans (geniş ekranda yan yana) → 4 istatistik kartı.
   - Varlıklar: mevcut `VarlikAkordiyonu` (dahil / hariç, aktar) + işlem düğmeleri ve boş durumlar.
   - Hareketler: mevcut `IslemListesi` (düzenle / sil).
   - Temettü: hesabın temettü planları (`TemettuKarti`) + alınan temettü işlemleri.
   - Analiz: mevcut `PerformansGrafigi` (K/Z ayrıntılı) + `DagilimKarti`.
4. **En değerli 6 varlık**: tür ayırmadan güncel TL değerine göre ilk 6 (değeri olanlar); başlıkta ilk 6'nın
   toplamı ve hesaba oranı, "tümü" oku (Varlıklar sekmesi). Satır: sıra rozeti (1 altın, 2 gümüş, 3 bronz, sonra
   gri), logo / görsel, kod + açıklama (altında ayar / gram bilgisi), miktar + birim, paya göre çubuk, değer,
   yüzde hapı, ›  (varlık detayı).
5. **Logolar** (`VarlikLogosu`): hisse → `src/assets/logolar/{KOD}.svg|png` (yerel dosya, dış istek yok), yoksa
   nötr baş harf dairesi; altın türleri, gümüş, döviz, nakit, BES, fon, kripto için çizilmiş simgeler.
6. **Varlık dağılımı**: halka (ortada hesap değeri) + Hisse / Altın / Döviz / Nakit / Diğer (fon, kripto, BES
   Diğer'de): renk, tutar, yüzde.
7. **Performans**: başlıkta dönem seçici, çizgi grafik (Chart.js), altında 1A / 3A / 1Y / Tümü ve dönem getirisi
   (dönem K/Z / dönem başı değer).
8. **İstatistik kartları**: Maliyet, Gerçekleşen K/Z, Hesap payı (hesap değeri / genel toplam), Günlük değişim.

Telefonda min. yazı 12 px kuralı korunur; dağılım / performans ve istatistik kartları dar ekranda alta iner.
Alt menü uygulamanın mevcut menüsüdür (Portföy · Bütçe · + · İzleme · Menü): Bütçe ve Menü kaybolmasın diye
referanstaki "Hesaplar / Takip Listesi / Raporlar" adlarına çevrilmez. Koyu tema uyumlu, sabit hex yok.

## Adımlar
1. Logolar (`src/assets/logolar`), `utils/varlikGorunumu.ts` (sıralama, kategori, alt yazı) + birim testi
2. Bileşenler (`components/hesap/*`) ve `HesapDetayView` yeniden düzeni, `AnaDuzen` `kendiBasligi`
3. Testler (yeni + mevcut), yerelde 412 px ekran görüntüsü ile referans karşılaştırması, düzeltmeler
4. CLAUDE.md, ILERLEME, DEVAM; commit + push
