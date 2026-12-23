# Uygulama geneli arayüz incelemesi (2026-12-23)

İstek: "uygulamayı baştan sona incele, benim ne yapmaya çalıştığımı anla, eksik fazla ne varsa söyle". Demo verisiyle 28 ekranın 25'i gezildi (hesap ekstresi ve şifre sayfaları hariç).

## 1. Hatalar (yapıldı, 2026-12-23)
- Defter koyu temada okunmuyordu: gelir / gider / fark ve ay sonu tutarı renkleri palet değişkenine geçti; Kayıtlar'da seçili süzgeç çipi görünür oldu.
- Varlıklarım: K/Z biliniyorken altına ayrıca "K/Z —" yazılıyordu.
- "Değer ve maliyet" ve varlık fiyat grafiğinde tarihler çakışıyordu: eksende kısa tarih (`eksenTarihi`: "22 Eyl"; bir yılı aşan aralıkta "Eyl 2026"), ipucunda tam tarih.
- Alt çubukta hesap sayfalarında "Portföy" ve "Hesaplar" birlikte yanıyordu: yalnız "Hesaplar".
- Menüdeki takvimde güne dokunmak bir şey yapmıyordu: o ayın özeti açılır (`/aile?ay=YYYY-AA`).

## 2. Öneriler (kullanıcı onaylarsa, sırayla)
1. **Para takvimi:** kart son ödemesi, fatura, beklenen gelir, temettü ve borç vadesi günleri takvimde renkli nokta; güne dokununca liste; ana sayfada "önümüzdeki 10 gün" şeridi.
2. **Yaşayan halka:** ana sayfanın kahramanı bütçe halkası (gider, tasarruf, kalan); boş kartlar gizli, sayfa kısa.
3. Kategori harcama sınırları ve hedef kumbaraları.
4. Portföy özetini sadeleştirmek (tek liste, tek grafik, net varlık).
5. "Ayın hikâyesi" (kapanan ayın defterinden).
6. Son ödeme bildirimi (Web Push).

Fazlalar: ana sayfada boş kartlar; portföyde aynı bilginin dört listesi; portföy işlem satırında iki tarih ve numara; kart detayında tutardan önce 7 düğme; Tasarruf ile Portföy işlemi formlarının benzerliği; menü ve sayfa adlarının farklı olması.
