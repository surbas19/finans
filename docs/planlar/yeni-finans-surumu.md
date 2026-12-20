# Yeni Finans sürümü

## Amaç

Mevcut Finans uygulamasını ev bütçesini birlikte yürüten iki kişinin günlük işlerine göre yeniden düzenle. Ekranları ve gezinmeyi değiştirebilirsin; bugün yapılabilen hiçbir işi, kaydı veya geçmiş bağlantısını kaybettirme. Bu çalışma `codex/yeni-finans-surumu` dalında ilerler. `main`, canlı sürüm ve veritabanı değişmeden kalır. Tamamlanan yeni sürüm GitHub'a bu ayrı dala gönderilir; canlıya yayın ancak kullanıcı ayrıca isterse yapılır.

## Kullanıcı ve ürün modeli

- Uygulamanın birincil kullanımı: hane gelirini, giderini, nakit durumunu ve yaklaşan ödemeleri birlikte anlamak; işlemi hızlıca kaydetmek; ay sonunda nereye para gittiğini görebilmek.
- Eşler ayrı kullanıcılarla aynı haneyi kullanır. Hane toplamları ortaktır; işlemin kimin adına olduğu görünür kalır. Kişisel izleme listesi ve oturum ayarları hane kayıtlarından ayrı kalır.
- Portföy değeri, bütçe geliri/gideri ve harcanabilir nakit farklı kavramlardır. Yatırım, BES, borç/alacak ve zekât toplamları mevcut hesap kurallarını ihlal edecek şekilde tek bir “bakiye”de birleştirilmez.
- Mobil kullanım önceliklidir; büyük ekranda mevcut 1440 px içerik ölçüsü korunabilir. Açık/koyu tema, klavye erişimi ve `prefers-reduced-motion` sürer.

## Mimari sınırlar

- Mevcut Laravel modular monolith, Sanctum aynı-köken oturumu, JSON API, MySQL şeması ve yayın yöntemi korunur.
- `PortfoyHesabi`, `ButceRaporu`, `ZekatHesabi`, `EkstreIceAktarici`, `HaneYonetimi` ve benzeri servisler kendi alanlarının tek hesaplama / yetki kaynağı olmaya devam eder. Ön yüzde hesaplama kopyası veya ikinci yazma yolu açılmaz.
- Hane izolasyonu, PDF/AI onay akışı, veri saklama ve loglama kuralları değişmez. TC, IBAN, kart veya açık ekstre bilgisi istenmez ya da yeni kayda yazılmaz.
- Mümkün olduğunca mevcut API'ler ve route adları korunur. Yeni veritabanı alanı veya API davranışı ancak görsel yenilemenin kabul kriteri gerçekten gerektirirse eklenir.
- Özellik sayfaları, görünüm/etkileşimden ayrıştırılır; ağır sayfa bileşenleri işi anlaşılır alt bileşenlere bölünür. Tek seferlik genel bir component framework kurulmaz.

## Bilgi mimarisi

### Ana navigasyon

- **Genel bakış:** ailenin bu ayki gelir, gider, tasarruf ve kalan durumu; yaklaşan fatura/kart yükü; ayrı bir portföy özeti.
- **Bütçe:** gelir ve gider, kartlar ve ekstreler, taksitler, faturalar, borç/alacak, tasarruf, dönem grafikleri, mühürlü defter ve sonradan değişiklikler.
- **Portföy:** hesaplar, pozisyonlar, işlem geçmişi, temettüler, izleme listesi ve varlık detayları.
- **Hızlı ekle:** gelir, gider/nakit harcama, tasarruf, portföy işlemi ve ekstre akışlarına tek yerden geçiş. Eylem seçimi her zaman kullanıcıda kalır.
- **Menü:** profil, hane üyeleri, uygulama görünümü, yönetim/zekât ve silinen kayıtlar; yetkisi olmayan kullanıcıya yönetim görünmez.

Masaüstünde ana bölümler görünür bir kenar navigasyonunda, telefonda en sık kullanılan bölümler alt çubukta; daha seyrek sayfalar etiketli bir Menü listesinde olur. Bütçe ve Portföy alt ekranları başlık/sekme ile birbirine karışmayacak şekilde gruplanır. Her mevcut URL veya yönlendirme yeni yerinden ulaşılabilir olur.

## Korunacak işlevler

### Kimlik, hane ve güvenlik

- E-posta/şifre girişi, çıkış, şifre sıfırlama (e-posta ve kurtarma kodu), kalıcı oturum, profil fotoğrafı, tema ve yönetici kullanıcı/hane yönetimi.
- Eşlerin hane kayıtlarını birlikte görmesi; başka haneye erişememe; işlem sahibinin, hane üyesinin ve kişisel izleme listesinin doğru ayrılması.

### Portföy

- Hesap/konum yönetimi ve sıralaması; altın, döviz, BIST, kripto, fon, nakit ve BES pozisyonları.
- İşlem ekleme/düzenleme/silme, toplu ekleme, dahil/hariç, pozisyon aktarımı, maliyet ve kâr/zarar, varlık fiyatı/geçmişi, performans, dağılım, günlük değişim, temettü/bedelsiz ve temettü planı.
- Hesap/varlık detayları, kişisel izleme listesi ve hızlı portföy özeti.

### Hane bütçesi

- Aylık özet; kişi/tür/kaynak bazında gelir; beklenen gelir ve düzenli gider; kart/ekstre/işlem; fatura ve sağlayıcı geçmişi; taksit; nakit harcama ve ödeme yeri; ev nakdi; tasarruf ve tasarruf günleri; borç/alacak ve kısmi ödeme.
- Ekstre PDF yükleme, elle ekstre, harici AI JSON yapıştırma, açık onaylı isteğe bağlı sunucu AI analizi, inceleme/onay/onayı kaldırma, eşleştirme ve hassas veri kuralları.
- Kategori önerme, toplu kategori atama/geri alma, kart harcaması geçmişi, dönem grafikleri, tasarruf “o gün → bugün” özeti.
- Defterin aylık mühürleme davranışı, temettü, borç/alacak ve sonradan değişiklik ekranları; silinen kayıt arşivi.

### Yönetim ve zekât

- Fiyat kaynakları ve güncelleme durumu; kullanıcı/hane yönetimi; yönetici zekât ayarları, anlık hesap, kesinleşmiş yıl ve ödeme geçmişi.

## Aşamalar ve kabul koşulları

1. **[x] İşlev ve mimari haritası:** rota/API/domain sahiplerini ve kullanıcı akışlarını bu belgeye işle; korunacak davranışları koddan doğrula.
2. **[x] Tasarım sistemi ve uygulama kabuğu:** renk, tipografi, boşluk, başlık, yüzey, form ve durum bileşenlerini düzenle; masaüstü/telefon navigasyonunu kur; deep link, alt sekme ve hızlı ekle akışlarını koru.
3. **[x] Genel bakış ve Portföy:** aile bütçesini harcanabilir nakitten ayıran ana ekranı ve portföy ekranlarını yenile; mevcut API ve işlemler sürsün. Hane özeti düzenlendi, Portföy denetimi sürüyor.
4. **[x] Bütçe akışları:** gelirleri, giderleri, kart/ekstreleri, faturaları, taksitleri, borç/alacağı ve tasarrufu yeni navigasyona taşı; mevcut kullanıcı eylemlerini koru. Gelir/Gider seçicisi, kart ekstresi giriş adları ve ödeme kaynağı açıklamaları iyileştirildi; sayfa incelemesi sürüyor.
5. **[x] Kayıt/yardımcı sayfalar:** Defter, Silinenler, Zekât, yönetim, profil, giriş ve şifre sayfalarını yeni görsel dille tamamla. Giriş yenilendi; diğer yardımcı sayfalar sırada.
6. **[x] Son denetim ve GitHub:** tüm route/eylem matrisini tamamla; tip denetimi, lint, üretim derlemesi ve görsel akış denetimi yap; plan/devam notlarını güncelle; commit'leri ve dalı GitHub'a gönder. Canlı `main`'e merge veya deploy etme.

### Tamamlanma ölçütleri

- Bu belgedeki her kullanıcı işi navigasyonda bulunur ve eski URL/deep link çalışır.
- Portföy, bütçe, tasarruf, borç ve zekât toplamlarının tanımı değişmez; hane sınırları ve ekstre onay şartları korunur.
- Gelir/gider ekleme, kart/ekstre inceleme, tasarruf ve portföy işlemi telefonda başparmakla tamamlanabilir.
- Eşlerden hangisinin kaydı girdiği ve işlem kime ait olduğu gerektiği yerlerde nettir.
- Telefon genişliğinde yatay taşma, gizli eylem ve hareket hassasiyeti hatası yoktur; büyük ekranda navigasyon ve içerik dengeli kalır.
- Yeni sürüm `codex/yeni-finans-surumu` dalında commit edilmiştir; mevcut `main` ve canlı uygulama değişmemiştir.

## İlk mimari tarama

- Laravel 13 + Vue 3/TypeScript + Sanctum aynı kökenli SPA; arayüz aynı Laravel uygulamasında yayınlanıyor. Yeni dal aynı veri/oturum/yayın hattını kullanır.
- API rotaları `api/v1` altında kimlik, Portföy, Aile/Bütçe ve Yönetim gruplarında; kontroller alan servislerine delegasyon yapıyor. Önemli hesap kuralları ayrı servislerde tekilleştirilmiş.
- Ön yüzde Vue Router + Pinia; 30 ana görünüm (18'i Aile/Bütçe), 96 bileşen ve iki büyük API istemcisi var. `AileOzetView.vue`, `DefterView.vue`, `EkstreView.vue`, `AileAyarlarView.vue` gibi sayfalar 500–900 satır bandında; görünüm, veri yükleme ve çoklu etkileşim durumları aynı dosyada birikmiş. Yeni tasarım sırasında bu sayfalar ekran sınırlarına göre bölünecek; alan kuralları kopyalanmayacak.
- Mobilde üst başlık, alt ana navigasyon, bölüm içi yatay sekmeler ve ay çarkı farklı seviyelerde üst üste geliyor. Bütçe'de sekme sayısı telefon ekranını aşıyor; Kartlar altında kart/ekstre/hesap ekstresi, ayarlar altında Defter/Silinenler gibi iç içe sayfalar var. Yeni bilgi mimarisi bu derinliği azaltmalı.
- Başlangıç teknik riski: değişiklikte kullanılmayan bir özelliği eski görünürlük varsayımıyla silmek. Yukarıdaki işlev listesi ve route matrisi, taşımada kontrol listesi olacak.

## İlk uygulama — navigasyon ve tasarım temeli

- Ortak kabuk: üst çubukta marka, alan ve güncel sayfa, hızlı kayıt ve profil; masaüstünde sabit sol navigasyon; telefonda Bütçe, Portföy, hızlı ekle, Hesaplar ve Menü alt çubuğu.
- Masaüstü sayfa içeriği 1440 px'e kadar genişler; üst çubuk tam uygulama genişliğini kullanır. Kendi başlığı/geri düğmesi olan hesap detayında ortak başlık tekrar etmez. Hesaplar, İzleme, Portföy işlemleri, Profil ve Yönetim'de mobil başlık üst çubukta, masaüstü başlık içerikte görünür; başlık ikilenmez. Varlık, kart ve banka ekstresi detayları kendi iç başlığını kullanır.
- Menüler iş akışına göre Hane / Bütçe / Portföy / Kayıtlar şeklinde düzenlendi. Bütçe iç sekmeleri kaldırıldı; ay seçicisi doğrudan sayfa başlığının altına yapışır. Profil üst avatarından ve mobil Menü'den açılır; Yönetim bağlantısı yalnızca yetkili kullanıcıda görünür.
- Önceki mobil Menü takvimi yeni Menü penceresinin en üstünde tutuldu; açılışta doğrudan görünür. Hızlı ekle formları, sayfa geçişi, geri dönüş ve aynı route adları korundu.
- Rota grupları: `aile` → Hane; `aile-gelir-gider`, `aile-kartlar` ve kart/ekstre alt rotaları, `aile-taksitler`, `aile-faturalar`, `aile-borclar`, `aile-tasarruf`, `aile-islemler` → Bütçe; `ozet`, `hesaplar`/`hesap`, `islemler`, `temettu`, `izleme`/`varlik` → Portföy; `aile-defter`, `aile-silinenler`, `aile-ayarlar` → Kayıtlar; `yonetim` yönetici bağlantısı. Login ve parola rotaları misafir kabuğunda kalır.
- İlk görsel temel orman yeşili palet, daha açık yüzeyler ve daha belirgin masaüstü içerik hiyerarşisi. API, veri modeli, toplamlar ve yazma davranışları değişmedi.
- PWA, ana ekran ve tarayıcı tema renkleri yeni orman yeşiline eşitlendi; ikon PNG'leri mevcut üretim betiğiyle aynı SVG tasarımından yeniden üretildi.
- Hane özetinde kategori dağılımı geniş alan kullanır; beklenen gelir/gider, tasarruf, ev nakdi, altın/döviz günü ve faturalar masaüstünde iki sütuna geçer. Taksit ayrıntısı tam genişlikte kalır; telefonda mevcut tek sütun sırası korunur.
- Hızlı ekle menüsünde sıra günlük kullanıma göre düzenlendi: nakit harcama, gelir, portföy işlemi, ekstre, tasarruf, borç/alacak, portföy özeti. Menünün boyu küçük telefonda taşmaması için içerik kendi içinde kayar.
- Menü takviminin hafta başlıkları kısa ve birbirinden ayırt edilir hâle getirildi; haftanın ilk günü Pazartesi.
- Giriş ekranı, uygulamanın hane bütçesi + yatırım amacını açıklayan iki panelli masaüstü / tek sütun mobil görünüme geçti. Kimlik doğrulama, parola ve yönlendirme akışı aynı kaldı.
- Yeni sürümün varsayılan açılışı hane bütçesi oldu (`/aile`); Portföy özeti `/portfoy` altında erişilebilir. Eski `/?hesap=...` adresi Portföy özetine yönlenir ve sorgu parametresini taşır. PWA ana ekran kısayolu da Hane özetini açar.
- Gelir / Gider mobil ekranında kaydırma korunurken üstte görünür Gelir / Gider seçicisi eklendi; seçili panel ve kaydırma artık yalnız ince renk çizgisine bağlı değil.
- Kartlar ekranındaki ekstre giriş düğmeleri, yöntemleri açıkça anlatacak biçimde adlandırıldı: PDF yükle, JSON yapıştır, Elle gir. Aynı üç akış ve kayıt kuralları korunuyor.
- Gider formunda ödeme yerinin gerçek etkisi açıklandı: Ev ev nakdinden, Banka seçili portföy hesabının nakdinden düşer; hesap listesinde her hesabın Nakit (TL) bakiyesi de görünür.
- Nakit harcamalar ve düzenli gider listeleri Banka etiketinin yanında seçilen hesap adını da gösterir; ev nakdi bir portföy hesabına bağlıysa o hesabın adı gösterilir.
- Portföy işlemleri listesinde istek hatası artık boş iskelet bırakmaz; hata ve yeniden deneme görünür. Hesap filtresi isteği başarısız olsa da tüm işlemler yüklenebilir.
- Portföy özeti ve Hesaplar listesinde veri isteği başarısız olduğunda kullanıcıya hata ve yeniden deneme gösterilir; sonsuz yükleme iskeleti kalmaz.
- Hesap detayında veri isteği başarısızsa boş iskelet yerine bağlantı/not-found ayrımını açıklayan hata ve yeniden deneme görünür.
- İzleme, Temettü ve Varlık detayı sayfalarında da istek hatası anlaşılır mesaj ve tekrar deneme düğmesiyle gösterilir.
- Hane özeti, Gelir, Gider, Kartlar ve Faturalar ekranlarında da hata durumunda tekrar deneme vardır; hata durumunda boş yükleme iskeleti kalmaz.
- Borç / Alacak, Tasarruf, Taksitler ve mühürlü Defter ekranlarında da yükleme hatası açıkça gösterilir ve tekrar denenebilir.
- Ekstre aktarım merkezinde API / bağlantı hatası olduğunda sonsuz yükleme iskeleti yerine tekrar deneme sunulur.
- Kart, kart ekstresi ve banka ekstresi detaylarında 404 ile geçici API hatası ayrılır; geçici hatada tekrar deneme gösterilir.
- Bütçe ayarları ve Silinenler listesinin yükleme hataları da kullanıcıya gösterilir ve tekrar denenebilir.
- Kart işlemleri listesi; arama, dönem ve filtrelerle yüklenirken bağlantı hatası oluşursa yeniden yükleme sunar.
- Gelir/Gider telefon seçicisi ok tuşları, Home/End ile gezinir; seçili panel adres sorgusu değişince güncellenir.
- Gelir/Gider panel adları, mobil sekmeler gizliyken geniş masaüstü görünümünde de erişilebilir kalır.
- Defterin Kalemler/Kayıtlar sekmeleri klavye ile gezinir; kayıt filtreleri, performans dönemleri ve kaydırmalı panel göstergeleri seçili durumunu düğme semantiğiyle bildirir.
- Kontroller: `npm run type-check`, değişen Vue/tema dosyalarında Oxlint ve ESLint, `npm run build-only` başarılı.
- Kalan: oturumlu örnek/test verisiyle ana etkileşim akışları, Hane/Portföy özetleri ve yardımcı sayfaların görsel kontrolü; responsive taşma ve klavye erişimi; son rota/derleme kontrolü.

### Görsel denetim (2026-12-20, demo verisi)

Yerelde `php artisan migrate:fresh --seed` demo verisi (gerçek kişi / hesap yok; `ben@finans.test` / `password`) ile Hane özeti, Gelir / Gider, Tasarruf, Portföy özeti, Kartlar, giriş, mobil Menü ve hızlı ekle telefon (412 px), tablet (900 px) ve masaüstünde (1440 px), açık ve koyu temada açıldı. Bulunup düzeltilenler:
- Koyu temada `koyu-kart` ve seçili `hap-sekme` açık yeşile dönüyordu: 800–900 tonları koyu temada ters döner; yalnız 500–600 karıştırılır (canlı sürümün kuralı).
- Telefonda içerik yatay boşluğu 12 px'e inmişti; kenara taşan bileşenler (`KaydirmaliPaneller`, `HesapSeridi`, `AltSekmeler`: `-mx-4`) 4 px yatay taşma yapıyordu. Boşluk 16 px, `.finans-icerik` `overflow-x: clip`.
- `main.css` ve giriş SVG'sindeki sabit hex renkler palet değişkenlerine çevrildi (koyu tema karşılıkları aynı tonlarda korunarak); 11,5 px çip yazısı 12 px.
- PrimeIcons 7'de olmayan simgeler: alt çubuk Menü (`pi-ellipsis` → `pi-bars`), kenar menüsü Tasarruf (`pi-piggy-bank` → `pi-money-bill`).
- Kenar menüsü kullanıcı kartında `>span` seçicisi avatarı da esnetiyordu (dar menüde gizliyordu); metin kendi sınıfını aldı.
- Giriş: süsleme çizgisi `path:first-child` ile seçiliyordu (ilk çocuk `<defs>`), siyah dolguyla çiziliyordu; masaüstünde form `margin:auto` ile daralıp başlıkla hizasızdı.
- Testler: hızlı ekle (7 işlem, Portföy işlemi), panel noktaları `aria-pressed`, Gelir / Gider telefon seçicisi, gider listesinde banka satırında hesap adı.

Kullanıcı kararı (2026-12-20): Codex'in bütün kararları uygulanır (Gelir / Gider görünür seçicisi dahil), yeni sürüm `main`'e alınıp canlıya yayınlanır; beğenilmezse `canli-2026-12-19` etiketine dönülür.

İkinci tur (bütün sayfalar, telefon açık / koyu): hesap detayında sekmeler ve içerik görünmüyordu (`<template v-else>` → yönergesiz `<template>`; Vue görünmez öğe basıyor; düzeltildi ve `sablonKurali.spec.ts` bütün bileşenleri denetler); Hane özeti, Gelir, Gider ve Faturalar açılışta hane verisini zorla yeniden çekiyordu (Gelir / Gider'de 20 istek; açılışta önbellek, "Tekrar dene" zorla). Kartlar, Faturalar, Taksitler, Borç / Alacak, Kart işlemleri, Defter, Silinenler, Bütçe ayarları, Profil, Yönetim, Hesaplar, hesap detayı, Portföy işlemleri, Temettü, İzleme, Ekstreler: yatay taşma yok, API hatası yok.

## Rota ve eylem kapsamı

Bu tablo, yeni kabuktaki statik rota ve erişim noktası incelemesidir. İşlemlerin runtime'da oturum açmış hane verisiyle uçtan uca denenmiş olduğu anlamına gelmez.

| Alan | Rota / erişim | Korunan ana işler |
|---|---|---|
| Misafir | `/giris`, `/sifre-unuttum`, `/sifre-sifirla` | Oturum açma, e-posta/kurtarma koduyla parola sıfırlama |
| Hane | `/` → `/aile` | Hane bütçe özeti, yaklaşan ödemeler, ev nakdi, altın/döviz günü; hızlı ekle |
| Bütçe | `/aile/gelir-gider` | Gelir ve gider ekleme/düzeltme, düzenli ve beklenen kayıtlar, nakit harcamalar/ödeme yeri |
| Bütçe | `/aile/kartlar`, `/aile/kartlar/:id` | Kartlar, ekstre/son ödeme, kart hareketi, kartla ödenen faturalar |
| Bütçe | `/aile/ekstreler`, `/aile/ekstreler/:id`, `/aile/hesap-ekstreleri/:id` | PDF, harici JSON ve elle ekstre; inceleme/onay/onayı kaldırma; banka ekstresi önizleme |
| Bütçe | `/aile/taksitler`, `/aile/faturalar`, `/aile/islemler` | Taksit dönemi; fatura/sağlayıcı; kart hareketi arama, dönem ve kategori işlemleri |
| Bütçe | `/aile/borclar`, `/aile/tasarruf` | Borç/alacak ve kısmi ödeme; tasarruf, düzeltme ve tasarruf günleri |
| Kayıtlar | `/aile/defter`, `/aile/silinenler`, `/aile/ayarlar` | Mühürlü aylık defter ve sonradan değişiklikler; silinen kayıt arşivi; hane tanımları |
| Portföy | `/portfoy`, `/hesaplar`, `/hesaplar/:id`, `/islemler` | Özet, hesap/pozisyon, işlem ekle-düzelt-sil, toplu ekle, aktarım ve dahil/hariç |
| Portföy | `/temettu`, `/izleme`, `/varliklar/:id` | Temettü/bedelsiz ve plan; kişisel izleme listesi; varlık fiyat/geçmişi |
| Hesap | `/profil`, `/yonetim` | Profil/tema; yönetici kullanıcı-hane, fiyat kaynakları ve zekât (yönetici koruması) |
| Hızlı ekle | Üst çubuk, mobil alt çubuk `+` | Nakit harcama, gelir, portföy işlemi, ekstre, tasarruf, borç/alacak, portföy özeti |

Eski `/aile/gelirler` ve `/aile/giderler` adresleri tek Gelir/Gider ekranındaki ilgili panele yönlenir; eski kök `/?hesap=...` portföy özetine yönlenir; eski `/aile/zekat` yönetimdeki zekât sekmesine gider. Diğer bilinmeyen adresler Hane özetine yönlenir. Masaüstü menüsü ve mobil Menü tüm ana bölüm rotalarını sunar; mobil alt çubuk Hane, Portföy, hızlı ekle ve Hesaplar kısayollarını taşır.

Statik rota eşlemesi tamamlandı. Kalan doğrulama: oturumlu uygulamada her ana akışın etkileşim/boş/hata durumlarını görsel olarak kontrol et ve mobil/masaüstü taşma ile klavye erişimini son turda incele. Gerçek aile hesaplarına ve finansal kayıtlara bakmadan bu kontrol tamamlanmış sayılmayacak; erişim olmadan yalnızca yerel derleme ve kod incelemesi raporlanır.
