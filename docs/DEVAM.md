# Devam noktası (yarım işler)

> Kural: CLAUDE.md → "Kaldığın yeri kaydet". Oturum başında `git pull`'dan sonra burayı oku; dolu bir iş varsa oradan devam et.

## Yayın bekleyenler
Yayın bekleyen yok. Canlı sürüm: `43df8ba` (işlem özeti kartı, 2026-12-19).

## Yeni Finans sürümü ([plan](planlar/yeni-finans-surumu.md))

- Dal: `codex/yeni-finans-surumu` (canlı `main`'den ayrı).
- Durum: Navigasyon/görsel temel, giriş ekranı ve Hane özetinin ilk geniş ekran düzenlemesi uygulandı. Varsayılan açılış Hane özeti (`/aile`), Portföy özeti `/portfoy`; eski `/?hesap=...` bağlantısı korunuyor. Hane / Bütçe / Portföy / Kayıtlar masaüstü menüsü, mobil alt gezinme + Menü takvimi, günlük kayıtlara öncelik veren hızlı ekle menüsü ve bütçe iç sekmesiz düzen hazır. Gelir / Gider mobil seçicisi, anlaşılır kart ekstre düğmeleri, ödeme kaynağı bakiyeleri, gider listelerinde hesap adı ve ana liste ekranlarında hata/yeniden deneme durumları eklendi. API/domain hesaplamaları değiştirilmedi; hane verisi incelenmedi.
- Yapılanlar: `main` güncel tutuldu; yeni dal açıldı. Tüm ana işlevler için koruma listesi plana yazıldı. Rota/eylem kapsamı tablo hâline getirildi; masaüstü ve mobil menüye erişim, hızlı ekle ve eski adres yönlendirmeleri statik olarak eşlendi. Gelir/Gider sekmeleri klavye oklarıyla gezinilebilir; URL paneliyle senkron kalır ve paneller kendi erişilebilir etiketlerini taşır. Defter sekmeleri de klavyeyle gezinir; filtreler, performans dönemleri ve kaydırmalı panel noktaları doğru seçili düğme durumlarını bildirir. Gezinme, Hane özeti, giriş ekranı, hızlı portföy işlemi, takvim, başlık davranışı ve PWA/ikon paleti GitHub'a gönderildi; son kod commit'i `15be55a`, ilerleme kaydı commit'i `e980f17`. Giriş ekranı masaüstü ve 390 px mobil görünümde kontrol edildi. Hane bütçesi varsayılan açılışa alındı; Portföy özeti `/portfoy` rotasına taşındı, eski kök hesap sorgusu ve PWA başlangıç adresi eşlendi. Kart işlemleri, borç/alacak, tasarruf, taksit, mühürlü defter, ekstre merkezi, bütçe ayarları ve Silinenler'de yükleme hatalarına tekrar dene eklendi; ekstre/kart detayları 404 ile geçici hata durumunu ayırıyor. TypeScript, Oxlint, ESLint ve üretim derlemesi başarılı.
- Sıradaki adım: Erişim bulunan oturumda (gerçek finans verisini açmadan mümkünse örnek/test hesabıyla) ekran etkileşimlerini ve responsive/klavye erişimini kontrol et; eksik kalan genel bakış ve yardımcı sayfa görsel iyileştirmelerini yap; son branch derlemesini doğrula.
- Gerekli kontroller: `cd frontend && npm run type-check`; ilgili Vue dosyaları için Oxlint/ESLint; `npm run build-only`.
- Yayın: yalnızca bu dala commit/push; `main`'e merge ve canlı deploy yok.

## Ekstre profilleri ([planlar/ekstre-profilleri.md](planlar/ekstre-profilleri.md))
İstek: Garanti BBVA ve Yapı Kredi ekstreleri 0 satır okuyor (tarih ay adıyla, CP1254 karakterler, banka etiketleri). Plan: normalizasyon → banka tanıma → banka profilleri → mutabakat → teşhis; ayrıca fatura dönemi = kesim ayı, asgari = borç × kart oranı (varsayılan %40).

- [x] 1. `MetinNormalizer` (kod sayfası, ay adları) + genel profilde `+` alacak / puan sütunu
- [x] 2. `BankaTanici` + Garanti / Yapı Kredi / Enpara profilleri
- [x] 3. Fatura dönemi = kesim ayı; asgari = borç × `kartlar.asgari_oran` (migration, kart formu)
- [x] 4. `EkstreMutabakati` + migration (`banka_profili`, `denetim`, `kalan_taksit`, `taksit_kalan`) + inceleme şeridi
- [x] 5. `EkstreTeshisi` + "0 satır — neden?" kutusu
- [x] 6. Tüm testler, CLAUDE.md, ILERLEME, bu kaydı sil, yayın

- [x] 7. Yayın: canlıda `b37ad94` (2026-11-14; 4 migration çalıştı; testler arka uç 114, ön yüz 68)

**Sıradaki adım:** canlıda Garanti / Yapı Kredi ekstrelerini yeniden yükleyip deneme; AI için canlı `.env`'e `OPENAI_API_KEY` (isteğe bağlı; yoksa kapalı). Sonra bu kaydı sil, ILERLEME'ye satır. Açık: bonusSureyya.pdf mutabakatı 1.305,73 TL tutmuyor (Garanti "-" ekli bonus satırları; PDF ile satır satır karşılaştırılmalı).

Gerçek PDF'ler yalnızca bu bilgisayarda (`C:\Users\surbas\Downloads`: Garanti `bonusSureyya.pdf`, Yapı Kredi `Kredi_Karti_Hesap_Ozeti_…20261015…pdf`, Enpara `10.11.2026 tarihli Enpara…pdf`); doğrulama betiği scratchpad'de (`e2e/ekstre-altin.php`), depoya girmez. Komutlar: `cd backend && php artisan migrate && php artisan test`; `cd frontend && npm run type-check && npm run lint && npx vitest run`.
