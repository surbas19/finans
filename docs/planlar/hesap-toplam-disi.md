# Genel toplama dahil olmayan hesap, gelir türü sırası, hesaplar arası taşıma

İstek (2026-12-31): "okul adına bir hesabım olsun ama hiçbir işleme dahil edilmesin" (önerilen anahtar onaylandı) ve "gelir türlerini kendim sıralayabileyim, en çok kullandığım ek ders en alta kalıyor".

## A. Hesap düzeyinde "Genel toplama dahil et"
- `hesaplar.toplama_dahil` (varsayılan açık; migration `2026_12_31_000100`), hesap formunda anahtar.
- Kapalıyken: hesap listede "Hariç" etiketiyle durur; **kendi** toplamı, kâr / zararı, hareketleri ve kendi sayfası aynen çalışır.
- Sayılmadığı yerler: Toplam Varlık, dağılım, varlık toplamları, performans, ana sayfa Birikimim, zekât, temettü "Bu yıl" ve bekleyen toplamı, Defter (yatırım, temettü, sonradan değişiklik), para takvimi. Sonradan eklenen varlık da hariçtir (kural hesapta).
- Raporlarda işlemleri durur, yanında "genel toplama dahil değil" yazar.
- Bütçe'ye karışmasın diye Tasarruf, gün, Banka ve ev nakdi hesap seçiminde görünmez (kayıtta zaten seçiliyse görünür).

## B. Gelir türü sırası
- Bütçe ayarları → Gelir türleri: tutamaktan sürükle ya da ↑ ↓; `PUT aile/gelir-turleri/sirala` (hanenin sırası).
- Bütün gelir formlarında aynı sıra; yeni gelirde ilk tür seçili gelir.

## C. Hesaplar arası taşıma
Ek istek (2026-12-31): "herhangi bir işlem veya varlık hesaplar arasında transfer edilebilsin."
- **İşlem:** işlem özetinde ve masaüstünde satır sonunda "Başka hesaba taşı" (`POST islemler/{islem}/tasi`, `IslemTasima`). Kayıt aynen kalır, yalnız hesabı değişir. Birlikte gidenler: temettü + nakdi, bütün bireysel emeklilik tutarları, aktarımda hedef taraf, nakit harcama / güne verilen / tasarruf alışında Bütçe kaydının hesabı.
- Taşınmayan: aktarımın çıkış satışı (silip yeniden aktarılır); iki hesaptan birinde satış elde olandan fazla kalıyorsa taşıma reddedilir ve nedeni yazar.
- **Varlık:** "Aktar" artık bireysel emeklilikte de var (bölünmez) ve Portföy özetindeki toplanmış listede de (kaynak hesap seçilir), varlık sayfasında tek hesapta da.

## Adımlar
- [x] Arka uç + testler
- [x] Ön yüz + testler
- [x] Ekran denetimi, bütün testler, CLAUDE.md, ILERLEME
- [x] Yayın: canlıda `63817da` (2026-12-31, 1 migration)
