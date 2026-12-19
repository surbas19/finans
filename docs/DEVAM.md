# Devam noktası (yarım işler)

> Kural: CLAUDE.md → "Kaldığın yeri kaydet". Oturum başında `git pull`'dan sonra burayı oku; dolu bir iş varsa oradan devam et.

## Yayın bekleyenler
Yayın bekleyen yok. Canlı sürüm: `e10516e` (Portföy tasarım bütünlüğü, 2026-12-19); 2. aşama + sayı biçimi yayında olunca güncellenir.

## Tasarım bütünlüğü ([planlar/tasarim-butunlugu.md](planlar/tasarim-butunlugu.md))
İstek: Özet'te hesaba dokununca yeni hesap detayı; detayda kaydırarak hesaplar arası gezinme; hesap detayı tasarım dili tüm uygulamaya (yalnız ön yüz).

- [x] 1. Ortak parçalar + Portföy (AltSekmeler hap, Özet, hesap şeridi + kaydırma, Hesaplar, İşlemler, Varlık detayı, Temettü, İzleme) → yayın
- [x] 2. Bütçe ana ekranları (üst özet kartları `koyu-kart`) + sayı biçimi (TL / yüzde en çok 1 hane, kullanıcı isteği) → yayın
- [ ] 3. Kalanlar (Profil, Yönetim, Ayarlar, Ekstre, Zekât, Silinenler, giriş) → yayın

**Sıradaki adım:** 3. aşama (Profil, Yönetim, Bütçe Ayarlar, Ekstreler / ekstre, Zekât, Silinenler, giriş); ortak parçalar `main.css` (`koyu-kart`, `hap-sekme`, `ikon-kutusu`) ve `components/hesap/*` (`HesapListesi`, `DegisimHapi`, `VarlikLogosu`). Ekran görüntüsü: scratchpad `pw/ekran.mjs` (playwright-core + Edge); yerelde MySQL (Laragon mysqld --standalone), `php artisan serve --port=8001`, `npm run dev -- --port 5174`.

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
