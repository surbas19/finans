# Genel toplama dahil olmayan hesap + gelir türü sırası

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

## Adımlar
- [ ] Arka uç + testler
- [ ] Ön yüz + testler
- [ ] Ekran denetimi, bütün testler, CLAUDE.md, ILERLEME
- [ ] Yayın (kullanıcı istedi), sonra bilgisayarı kapat
