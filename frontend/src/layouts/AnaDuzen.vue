<script setup lang="ts">
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import HizliIslemler from '@/components/HizliIslemler.vue'
import KisiResmi from '@/components/KisiResmi.vue'
import SayfaBasinaDon from '@/components/SayfaBasinaDon.vue'
import GeriAlBildirimi from '@/components/GeriAlBildirimi.vue'
import UygulamaPenceresi from '@/components/UygulamaPenceresi.vue'
import { gecisYonu, sayfaAnahtari } from '@/composables/useSayfaYonu'
import { useOzelBaslik } from '@/composables/useSayfaBasligi'
import { useAuthStore } from '@/stores/auth'
import { tarihtenDonem } from '@/utils/donem'
import { bekleyenSurum, surumuDenetle, uygulamayiGuncelle } from '@/utils/surumDenetimi'

/** Ev ve Portföy sayfaları için ortak kabuk. Alan navigasyonu masaüstü rayında, telefonda alt çubuk + sayfa menüsündedir. */
const auth = useAuthStore()
const route = useRoute()
const router = useRouter()
const ozelBaslik = useOzelBaslik()

const NAV_GRUPLARI = [
  {
    etiket: 'HANE',
    sayfalar: [{ ad: 'aile', etiket: 'Bu ayın özeti', ikon: 'pi pi-home' }],
  },
  {
    etiket: 'BÜTÇE',
    sayfalar: [
      { ad: 'aile-gelir-gider', etiket: 'Gelir ve gider', ikon: 'pi pi-arrow-right-arrow-left' },
      { ad: 'aile-kartlar', etiket: 'Kartlar ve ekstreler', ikon: 'pi pi-credit-card' },
      { ad: 'aile-taksitler', etiket: 'Taksitler', ikon: 'pi pi-calendar-clock' },
      { ad: 'aile-faturalar', etiket: 'Faturalar', ikon: 'pi pi-file-check' },
      { ad: 'aile-borclar', etiket: 'Borç ve alacak', ikon: 'pi pi-users' },
      { ad: 'aile-tasarruf', etiket: 'Tasarruf', ikon: 'pi pi-money-bill' },
      { ad: 'aile-islemler', etiket: 'Kart hareketleri', ikon: 'pi pi-list' },
    ],
  },
  {
    etiket: 'PORTFÖY',
    sayfalar: [
      { ad: 'ozet', etiket: 'Portföy özeti', ikon: 'pi pi-chart-pie' },
      { ad: 'hesaplar', etiket: 'Hesaplar', ikon: 'pi pi-wallet' },
      { ad: 'islemler', etiket: 'Portföy işlemleri', ikon: 'pi pi-arrow-right-arrow-left' },
      { ad: 'temettu', etiket: 'Temettü', ikon: 'pi pi-sparkles' },
      { ad: 'izleme', etiket: 'İzleme listesi', ikon: 'pi pi-eye' },
    ],
  },
  {
    etiket: 'KAYITLAR',
    sayfalar: [
      { ad: 'aile-rapor', etiket: 'Raporlar', ikon: 'pi pi-file-export' },
      { ad: 'aile-defter', etiket: 'Aylık defter', ikon: 'pi pi-book' },
      { ad: 'aile-silinenler', etiket: 'Silinen kayıtlar', ikon: 'pi pi-history' },
      { ad: 'aile-ayarlar', etiket: 'Bütçe ayarları', ikon: 'pi pi-sliders-h' },
    ],
  },
] as const

const bolum = computed(() => route.meta.bolum)
const detay = computed(() => !!route.meta.geri)
const sayfaBasligiIceride = computed(() =>
  ['hesaplar', 'islemler', 'izleme', 'profil', 'yonetim'].includes(String(route.name ?? '')),
)
const sayfaOzelBasligi = computed(
  () =>
    route.meta.kendiBasligi ||
    ['varlik', 'aile-kart', 'aile-hesap-ekstresi'].includes(String(route.name ?? '')),
)
const alanBasligi = computed(() => {
  const ad = String(route.name ?? '')
  if (['aile-rapor', 'aile-defter', 'aile-silinenler', 'aile-ayarlar'].includes(ad))
    return 'Kayıtlar ve ayarlar'
  if (bolum.value === 'butce') return 'Hane bütçesi'
  if (bolum.value === 'yonetim') return 'Yönetim'
  if (bolum.value === 'profil') return 'Hesabım'

  return 'Yatırım portföyü'
})
/** Sayfa adı alanı; hane özeti ayrı bir kişisel portföy özetiyle karışmasın. */
const baslik = computed(() =>
  detay.value
    ? (ozelBaslik.value ?? route.meta.baslik ?? '')
    : route.name === 'aile'
      ? 'Bu ayın özeti'
      : (route.meta.baslik ?? 'Finans'),
)
/** Masaüstünde detay sayfasının üstündeki "‹ Hesaplar" bağlantısının adı */
const geriAdi = computed(() =>
  route.meta.geri ? (router.resolve({ name: route.meta.geri }).meta.baslik ?? 'Geri') : '',
)

function geriGit(): void {
  // Uygulama içinden gelindiyse aynı yere (kaydırma ve süzgeçler korunur); doğrudan açıldıysa üst sayfaya
  if (window.history.state?.back) router.back()
  else if (route.meta.geri) void router.push({ name: route.meta.geri })
}

function sayfaAktifMi(ad: string): boolean {
  const simdiki = String(route.name ?? '')
  if (ad === 'aile-kartlar') {
    return [
      'aile-kartlar',
      'aile-kart',
      'aile-ekstre',
      'aile-ekstreler',
      'aile-hesap-ekstresi',
    ].includes(simdiki)
  }
  if (ad === 'hesaplar') return ['hesaplar', 'hesap'].includes(simdiki)
  if (ad === 'izleme') return ['izleme', 'varlik'].includes(simdiki)
  if (ad === 'aile-defter') return simdiki === 'aile-defter'

  return simdiki === ad
}

/** Alt çubukta aynı anda tek sekme seçilidir: hesap sayfaları Portföy bölümünde olsa da "Hesaplar"ı yakar */
const altHesaplarAktif = computed(() => sayfaAktifMi('hesaplar'))
const altPortfoyAktif = computed(
  () => !altHesaplarAktif.value && (bolum.value === 'portfoy' || bolum.value === 'izleme'),
)
const menuBolumuAktif = computed(() => bolum.value === 'profil' || bolum.value === 'yonetim')

/**
 * Sayfa geçişi yönü: alt sekme sırasında sağa giderken +1 (yeni sayfa sağdan kayar), sola giderken −1, detaya inerken +1,
 * geri dönerken −1; yön bilinmiyorsa 0 (yalnız solma). Yeni sayfa çizilmeden önce hesaplanır (watch, flush pre).
 */
const yon = ref(0)
// Aynı sayfanın başka kaydına geçişte (ör. kart → kart) yönü gezinen verir: history.state.sayfaYonu (±1; yoksa 0)
let oncekiAd = route.name
watch(
  () => route.fullPath,
  () => {
    const yeni = route.name
    // Kendi geçişini yapan sayfada (hesap → hesap, sekme değişimi) sayfanın giriş sınıfı değişmez: değişirse animasyon
    // baştan oynar
    if (!(yeni === oncekiAd && route.meta.kayitGecisi)) {
      yon.value = gecisYonu(oncekiAd, yeni, route.meta.geri, window.history.state)
    }
    oncekiAd = yeni
  },
)
const girisSinifi = computed(() =>
  yon.value > 0 ? 'sayfa-giris-ileri' : yon.value < 0 ? 'sayfa-giris-geri' : 'sayfa-giris',
)

/** Hızlı işlemden kayıt yapılınca artar: açık sayfa yeniden kurulup güncel veriyi yükler */
const yenileme = ref(0)
const hizli = ref<InstanceType<typeof HizliIslemler> | null>(null)
const menuAcik = ref(false)
// Menü açılınca yeni sürüm sorulur; varsa "Uygulamayı güncelle"nin yanında rozet çıkar.
watch(menuAcik, (acik) => {
  if (acik) void surumuDenetle().catch(() => undefined)
})
const bugun = new Date()
const seciliTarih = ref(new Date(bugun.getFullYear(), bugun.getMonth(), bugun.getDate()))
const gorunenAy = ref(new Date(bugun.getFullYear(), bugun.getMonth(), 1))
const ayBasligi = computed(() =>
  new Intl.DateTimeFormat('tr-TR', { month: 'long', year: 'numeric' }).format(gorunenAy.value),
)
const haftaGunleri = ['Pt', 'Sa', 'Ça', 'Pe', 'Cu', 'Ct', 'Pz']
const takvimGunleri = computed(() => {
  const ilkGun = new Date(gorunenAy.value.getFullYear(), gorunenAy.value.getMonth(), 1)
  const pazartesiOfseti = (ilkGun.getDay() + 6) % 7
  const baslangic = new Date(ilkGun.getFullYear(), ilkGun.getMonth(), 1 - pazartesiOfseti)

  return Array.from({ length: 42 }, (_, sira) => {
    const tarih = new Date(
      baslangic.getFullYear(),
      baslangic.getMonth(),
      baslangic.getDate() + sira,
    )

    return {
      tarih,
      gun: tarih.getDate(),
      buAy: tarih.getMonth() === gorunenAy.value.getMonth(),
      bugun: ayniGun(tarih, bugun),
      secili: ayniGun(tarih, seciliTarih.value),
    }
  })
})

function ayniGun(a: Date, b: Date): boolean {
  return (
    a.getFullYear() === b.getFullYear() &&
    a.getMonth() === b.getMonth() &&
    a.getDate() === b.getDate()
  )
}

function ayiKaydir(adim: number): void {
  gorunenAy.value = new Date(gorunenAy.value.getFullYear(), gorunenAy.value.getMonth() + adim, 1)
}

async function cikis(): Promise<void> {
  menuAcik.value = false
  await auth.cikis()
  await router.push({ name: 'giris' })
}

/** Menü takviminde güne dokununca o günün ayının özeti açılır */
function gunSec(tarih: Date): void {
  seciliTarih.value = tarih
  menuAcik.value = false
  const ay = tarihtenDonem(tarih)
  // Adres zaten bu aydaysa (çarkla başka aya geçilmiş olabilir) gezinme olmaz: sayfa yeniden kurulur
  if (route.name === 'aile' && route.query.ay === ay) yenileme.value++
  else void router.push({ name: 'aile', query: { ay } })
}

function menudenGit(ad: string): void {
  menuAcik.value = false
  void router.push({ name: ad })
}
</script>

<template>
  <div class="finans-uygulama min-h-dvh">
    <header class="finans-ustbar pt-[env(safe-area-inset-top)]">
      <div class="finans-ustbar-ic">
        <button
          v-if="detay && !route.meta.kendiBasligi"
          type="button"
          class="finans-geri md:hidden"
          aria-label="Geri"
          data-test="ust-geri"
          @click="geriGit"
        >
          <i class="pi pi-arrow-left" />
        </button>
        <RouterLink :to="{ name: 'aile' }" class="finans-marka" aria-label="Finans, bütçe özeti">
          <span class="finans-marka-isaret"><img src="/favicon.svg" alt="" /></span>
          <span class="hidden sm:inline">Finans</span>
        </RouterLink>
        <div
          v-if="!sayfaOzelBasligi"
          class="finans-sayfa-kimligi"
          :class="{ 'md:hidden': sayfaBasligiIceride }"
        >
          <span>{{ alanBasligi }}</span>
          <h1 data-test="ust-baslik">{{ baslik }}</h1>
        </div>
        <div class="finans-ust-eylemler">
          <button
            type="button"
            class="finans-hizli-ekle hidden md:inline-flex"
            aria-haspopup="true"
            data-test="ust-hizli"
            @click="hizli?.ac($event)"
          >
            <i class="pi pi-plus" /> Yeni kayıt
          </button>
          <RouterLink
            :to="{ name: 'profil' }"
            class="finans-profil-kisa"
            aria-label="Profil"
            data-test="ust-profil"
          >
            <KisiResmi :ad="auth.kullanici?.ad_soyad ?? ''" :resim="auth.kullanici?.resim" />
            <span class="hidden lg:inline">{{ auth.kullanici?.ad_soyad }}</span>
          </RouterLink>
        </div>
      </div>
    </header>

    <div class="finans-calisma-alani">
      <aside class="finans-kenar-menu" aria-label="Uygulama bölümleri">
        <nav class="finans-nav-listesi" data-test="portfoy-sekmeleri">
          <section v-for="grup in NAV_GRUPLARI" :key="grup.etiket" class="finans-nav-grup">
            <h2>{{ grup.etiket }}</h2>
            <RouterLink
              v-for="sayfa in grup.sayfalar"
              :key="sayfa.ad"
              :to="{ name: sayfa.ad }"
              class="finans-nav-satiri"
              :class="{ 'finans-nav-secili': sayfaAktifMi(sayfa.ad) }"
              :aria-current="sayfaAktifMi(sayfa.ad) ? 'page' : undefined"
              :title="sayfa.etiket"
            >
              <i :class="sayfa.ikon" aria-hidden="true" />
              <span>{{ sayfa.etiket }}</span>
            </RouterLink>
          </section>
          <section v-if="auth.yonetici" class="finans-nav-grup">
            <h2>YÖNETİM</h2>
            <RouterLink
              :to="{ name: 'yonetim' }"
              class="finans-nav-satiri"
              :class="{ 'finans-nav-secili': bolum === 'yonetim' }"
              :aria-current="bolum === 'yonetim' ? 'page' : undefined"
            >
              <i class="pi pi-shield" aria-hidden="true" /><span>Yönetim</span>
            </RouterLink>
          </section>
        </nav>
        <RouterLink
          :to="{ name: 'profil' }"
          class="finans-kullanici-karti"
          :class="{ 'finans-kullanici-secili': bolum === 'profil' }"
          :aria-current="bolum === 'profil' ? 'page' : undefined"
        >
          <KisiResmi :ad="auth.kullanici?.ad_soyad ?? ''" :resim="auth.kullanici?.resim" />
          <span class="finans-kullanici-metni"
            ><b>{{ auth.kullanici?.ad_soyad }}</b
            ><small>Profil ve görünüm</small></span
          >
          <i class="pi pi-angle-right" aria-hidden="true" />
        </RouterLink>
      </aside>

      <main class="finans-icerik">
        <div class="finans-icerik-sinirli">
          <button
            v-if="detay && !route.meta.kendiBasligi"
            type="button"
            class="finans-detay-geri hidden md:inline-flex"
            :aria-label="geriAdi"
            @click="geriGit"
          >
            <i class="pi pi-arrow-left" /> {{ geriAdi }}
          </button>
          <RouterView v-slot="{ Component, route: r }">
            <component :is="Component" :key="sayfaAnahtari(r, yenileme)" :class="girisSinifi" />
          </RouterView>
        </div>
      </main>
    </div>

    <SayfaBasinaDon />
    <GeriAlBildirimi />
    <HizliIslemler v-if="auth.kullanici" ref="hizli" dugmesiz @kaydedildi="yenileme++" />

    <nav class="finans-mobil-alt-menu md:hidden" aria-label="Ana menü" data-test="alt-menu">
      <RouterLink
        :to="{ name: 'aile' }"
        :class="{ 'finans-alt-secili': bolum === 'butce' }"
        :aria-current="bolum === 'butce' ? 'page' : undefined"
      >
        <i class="pi pi-home" /><span>Bütçe</span>
      </RouterLink>
      <RouterLink
        :to="{ name: 'ozet' }"
        :class="{ 'finans-alt-secili': altPortfoyAktif }"
        :aria-current="altPortfoyAktif ? 'page' : undefined"
      >
        <i class="pi pi-chart-line" /><span>Portföy</span>
      </RouterLink>
      <button
        type="button"
        class="finans-alt-arti"
        aria-label="Hızlı işlem ekle"
        aria-haspopup="true"
        data-test="alt-hizli"
        @click="hizli?.ac($event)"
      >
        <i class="pi pi-plus" />
      </button>
      <RouterLink
        :to="{ name: 'hesaplar' }"
        :class="{ 'finans-alt-secili': altHesaplarAktif }"
        :aria-current="altHesaplarAktif ? 'page' : undefined"
      >
        <i class="pi pi-wallet" /><span>Hesaplar</span>
      </RouterLink>
      <button
        type="button"
        :class="{ 'finans-alt-secili': menuBolumuAktif }"
        aria-haspopup="dialog"
        data-test="alt-menu-ac"
        @click="menuAcik = true"
      >
        <i class="pi pi-bars" aria-hidden="true" /><span>Menü</span>
      </button>
    </nav>

    <UygulamaPenceresi v-model:visible="menuAcik" baslik="Tüm bölümler" :genislik="30">
      <div class="finans-mobil-menu" data-test="menu-penceresi">
        <section class="finans-takvim" aria-label="Takvim" data-test="menu-takvim">
          <header>
            <h2>Takvim</h2>
            <div class="flex items-center gap-1">
              <button type="button" aria-label="Önceki ay" @click="ayiKaydir(-1)">
                <i class="pi pi-angle-left" />
              </button>
              <p class="min-w-32 text-center text-sm font-bold text-surface-800">{{ ayBasligi }}</p>
              <button type="button" aria-label="Sonraki ay" @click="ayiKaydir(1)">
                <i class="pi pi-angle-right" />
              </button>
            </div>
          </header>
          <div class="grid grid-cols-7 text-center">
            <span
              v-for="(gun, i) in haftaGunleri"
              :key="i"
              class="pb-1.5 text-xs font-semibold text-surface-500"
              >{{ gun }}</span
            >
            <button
              v-for="(gun, i) in takvimGunleri"
              :key="i"
              type="button"
              class="finans-takvim-gunu"
              :class="{
                'finans-takvim-baska-ay': !gun.buAy,
                'finans-takvim-secili': gun.secili,
                'finans-takvim-bugun': gun.bugun && !gun.secili,
              }"
              :aria-label="`${new Intl.DateTimeFormat('tr-TR', { dateStyle: 'full' }).format(gun.tarih)}: ayın özetini aç`"
              :aria-pressed="gun.secili"
              @click="gunSec(gun.tarih)"
            >
              {{ gun.gun }}
            </button>
          </div>
        </section>
        <section v-for="grup in NAV_GRUPLARI" :key="grup.etiket" class="finans-mobil-menu-grup">
          <h2>{{ grup.etiket }}</h2>
          <button
            v-for="sayfa in grup.sayfalar"
            :key="sayfa.ad"
            type="button"
            :class="{ 'finans-nav-secili': sayfaAktifMi(sayfa.ad) }"
            @click="menudenGit(sayfa.ad)"
          >
            <i :class="sayfa.ikon" aria-hidden="true" /><span>{{ sayfa.etiket }}</span>
            <i class="pi pi-angle-right finans-menu-ok" aria-hidden="true" />
          </button>
        </section>
        <section v-if="auth.yonetici" class="finans-mobil-menu-grup">
          <h2>YÖNETİM</h2>
          <button
            type="button"
            :class="{ 'finans-nav-secili': bolum === 'yonetim' }"
            :aria-current="bolum === 'yonetim' ? 'page' : undefined"
            @click="menudenGit('yonetim')"
          >
            <i class="pi pi-shield" /><span>Yönetim</span>
            <i class="pi pi-angle-right finans-menu-ok" aria-hidden="true" />
          </button>
        </section>
        <section class="finans-mobil-menu-grup">
          <h2>HESAP</h2>
          <button
            type="button"
            :class="{ 'finans-nav-secili': bolum === 'profil' }"
            :aria-current="bolum === 'profil' ? 'page' : undefined"
            @click="menudenGit('profil')"
          >
            <i class="pi pi-user" /><span>Profil ve görünüm</span>
            <i class="pi pi-angle-right finans-menu-ok" aria-hidden="true" />
          </button>
          <button type="button" data-test="menu-guncelle" @click="uygulamayiGuncelle">
            <i class="pi pi-refresh" /><span>Uygulamayı güncelle</span>
            <span
              v-if="bekleyenSurum"
              class="ml-auto rounded-full bg-amber-100 px-2 py-0.5 text-xs font-semibold text-amber-800"
              data-test="menu-yeni-surum"
              >Yeni sürüm</span
            >
          </button>
        </section>
        <button type="button" class="finans-menu-cikis" data-test="menu-cikis" @click="cikis">
          <i class="pi pi-sign-out" /> Çıkış yap
        </button>
      </div>
    </UygulamaPenceresi>
  </div>
</template>
