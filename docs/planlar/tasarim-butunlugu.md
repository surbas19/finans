# Tasarım bütünlüğü (hesap detayı tasarım dili tüm uygulamaya)

İstek (2026-12-19): Özet'te hesaba dokununca yeni hesap detayı açılsın; detayda en üstte sağa / sola kaydırarak
hesaplar arasında gezinilsin; hesap detayındaki tasarım (beğenildi) bütün uygulamaya bütünlüklü uygulansın.
Yalnız ön yüz; arka uç / API / veritabanı / hesaplama değişmez.

Kullanıcı seçimleri (2026-12-19):
- Kapsam: **aşamalı, her aşama sonunda testler + yayın**.
- Özet: hesap seçme / üst kartı kaydırarak hesap değiştirme **kalkar**; Özet hep bütün hesaplar, hesap çipi detaya gider.
- Hesap detayında gezinme: **kaydırma + hesap şeridi** (Kart detayındaki şerit gibi; seçili koyu).
- Portföy / Bütçe alt sekmeleri: **hap sekmeler** (seçili koyu turkuaz), yapışkan, yana kayar.

## Tasarım dili (ortak parçalar)
- `koyu-kart` (main.css utility): koyu turkuaz degrade kahraman kartı, beyaz yazı (her bölümün üst özet kartı).
- `hap-sekme` / `hap-sekme-secili`: yuvarlak hap düğmeler; seçili koyu turkuaz degrade + gölge.
- `ikon-kutusu`: degrade zeminli yuvarlatılmış ikon karesi (renk CSS değişkeninden).
- `kart`: beyaz, 1.5rem köşe, yumuşak gölge (var olan); bölüm başlığı solda küçük ikonla.
- Liste satırı: solda ikon / logo dairesi, ad + alt yazı, sağda tutar + yüzde hapı, ›.
- İstatistik kartları: üstte renkli ikon, etiket (text-xs), değer (text-base kalın).
- Kurallar korunur: en küçük yazı 12 px, sabit hex yok, `bg-white` yok, koyu tema (`koyu-tema.css` üretimi), hareket
  `prefers-reduced-motion`'da kapalı. Defter kendi el yazısı ajanda görünümünü korur (kullanıcı seçimi 2026-11-22).

## Aşamalar
1. **Ortak parçalar + Portföy**: utility'ler; `AltSekmeler` hap; Özet (koyu üst kart, hesap çipleri → detay, eski
   hesap seçme / kaydırma kalkar), hesap detayında hesap şeridi + kaydırma (`useYanaKaydirma`, `router.replace` +
   `state.sayfaYonu`), Hesaplar, İşlemler, Varlık detayı, Temettü, İzleme. Testler, yayın.
2. **Bütçe ana ekranları**: Özet, Gelir / Gider, Kartlar, Kart detayı, Taksitler, İşlemler, Faturalar, Tasarruf,
   Borç / Alacak. Testler, yayın.
3. **Kalanlar**: Profil, Yönetim, Bütçe Ayarlar, Ekstreler / ekstre, Zekât, Silinenler, giriş sayfaları. Testler, yayın.

Her aşamada: 412 / 360 px ve koyu tema ekran görüntüsü, yatay taşma 0, tüm testler, CLAUDE.md güncellemesi.
