# Raporlar: bölüm bölüm bütün işlemler (PDF / MD)

**İstek (2026-12-28):** "uygulamanın tüm modüllerine bak md uzantılı ya da pdf uzantılı raporlar oluştur"; ardından "ben tüm işlemlerin gözüktüğü raporlar istedim". 5 tasarımdan (https://claude.ai/artifact/B5rDbPuQaKvM6xb8g5iqvp) **2, "Bölüm bölüm"** seçildi.

## Kapsam
- Menü → Kayıtlar → **Raporlar** (`aile-rapor`, `RaporView`): dönem (Ay / Yıl / Tümü), dönemin toplamları, raporda hangi bölümden kaç kayıt var, "PDF indir" ve "MD indir".
- Her modül kendi tablosunda, satır atlanmadan: Gelirler, Kart hareketleri, Kart ekstreleri, Faturalar, Düzenli giderler, Nakit harcamalar, Ev nakdi hareketleri, Tasarruf, Portföy işlemleri, Temettüler, Borç ve alacak, Zekât ödemeleri, Silinenler. Kaydı olmayan bölüm yazılmaz.
- İzleme listesi, planlı temettü, profil ve kullanıcı yönetimi işlem olmadığı için yok.

## Kurallar
- **Dönem işlem tarihine göredir** (kart satırı işlem tarihi, gelir / gider ödendiği gün, fatura ödeme günü [ödenmediyse son ödeme, o da yoksa hizmet ayı], ekstre son ödeme ayı, silinen kayıt silindiği gün). Bütçe ekranı kartı ekstre ayına göre toplar; bu yüzden gider toplamı farklı çıkar ve raporun başında yazar. Bütçe toplamları değişmez, rapor yalnız okur.
- Gider = kart satırlarının gider etkisi (`ButceRaporu::giderEtkisi`: iade eksi; borç ödemesi, transfer, nakit avans, bonus 0) + kartsız ödenen fatura + düzenli gider + nakit harcama. Kartla ödenen fatura ikinci kez sayılmaz.
- Kart hareketinde yalnız onaylı satırlar; inceleme bekleyen satır sayısı bölüm açıklamasında yazar.
- Hane izolasyonu: aile kayıtları `hanenin`, portföy `Hesap::erisilebilir`, silinenler `SilinenKaydi::gorunur`.
- Dosya istek anında üretilir, sunucuda saklanmaz, içeriği loglanmaz, dış servise gitmez (`no-store`).

## Teknik
- `App\Services\Rapor\IslemRaporu` (veri, tek kaynak) → `RaporPdf` / `RaporMd` (biçim). `App\Support\Pdf\PdfBelgesi` + `YaziTipi`: paketsiz PDF yazıcı, gömülü Plus Jakarta Sans (OFL-1.1, `resources/yazi-tipleri`).
- Uçlar: `GET aile/rapor?bas=&bit=` (özet), `GET aile/rapor/dosya?bicim=pdf|md&bas=&bit=` (dosya). `bas` / `bit` YYYY-AA; ikisi de yoksa bütün kayıtlar.
- iPhone'da dosya paylaş penceresiyle kaydedilir, öbür cihazlarda indirilir.

## Adımlar
1. Arka uç: veri, PDF, MD, uçlar, testler (hane izolasyonu, toplamlar, her tür kayıt).
2. Ön yüz: sayfa, menü, indirme, testler.
3. Demo verisiyle PDF ve ekran denetimi, bütün testler, belgeler, yayın (kullanıcı onayıyla).
