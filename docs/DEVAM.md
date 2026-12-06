# Devam noktası (yarım işler)

> Kural: CLAUDE.md → "Kaldığın yeri kaydet". Oturum başında `git pull`'dan sonra burayı oku; dolu bir iş varsa oradan devam et.

## Defter Bento görünümü ([plan](planlar/defter-bento.md))

- Durum: Uygulama sürüyor; `git pull --ff-only` yükseltilmiş izinle başarılı.
- Yapılanlar: API'de `defter.ozet.gelir`, `gider`, `tasarruf`, `kalan` alanları mevcut; tasarım yalnız ön yüzde uygulanacak.
- Sıradaki adım: `DefterView.vue`'de Bento görünümünü kur, tip denetimi / lint, commit + push, canlıya yayınla ve kurulum günlüğünü doğrula.
- Gerekli komutlar: `cd frontend && npm run type-check && npm run lint`; `bash backend/deploy/yayinla.sh`.
- Sınır: Defter verisi salt okunur; API ve hesap kurallarını değiştirme.

## Defter'de Nakit ve BES ([plan](planlar/defter-nakit-bes.md))

- Durum: `4683010` commit'i `origin/main`'de; canlı yayın FTP sunucusunun yanıt zaman aşımı nedeniyle başlayamadı (iki deneme).
- Yapılanlar: Nakit ve BES 1 TL birim fiyatla aylık kalemlere eklendi; Nakit giriş/çıkış, BES değer kaydı olarak gösteriliyor. PHP lint, type-check ve üretim derlemesi başarılı.
- Sıradaki adım: FTP bağlantısı yanıt verdiğinde `bash backend/deploy/yayinla.sh` çalıştır; başarılı olunca bu kaydı kaldırıp ILERLEME'ye tamamlanma satırı ekle.
- Gerekli komutlar: `bash backend/deploy/yayinla.sh`.
- Sınır: mühürlenmiş geçmiş ayları değiştirme.

## Yayın bekleyenler
Yayın bekleyen yok. Canlıda `ba8fef3` (masaüstü tam genişlik düzeni).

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
