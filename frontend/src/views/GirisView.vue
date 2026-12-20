<script setup lang="ts">
import { ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import Button from 'primevue/button'
import InputText from 'primevue/inputtext'
import Message from 'primevue/message'
import Password from 'primevue/password'
import FormAlani from '@/components/FormAlani.vue'
import { dogrulamaHatalari, hataMesaji } from '@/api/http'
import { useAuthStore } from '@/stores/auth'

const auth = useAuthStore()
const route = useRoute()
const router = useRouter()

const email = ref('')
const sifre = ref('')
const hata = ref('')
const gonderiliyor = ref(false)

async function giris(): Promise<void> {
  hata.value = ''
  gonderiliyor.value = true
  try {
    await auth.giris(email.value, sifre.value)
    const geri =
      typeof route.query.geri === 'string' && route.query.geri.startsWith('/')
        ? route.query.geri
        : '/'
    await router.replace(geri)
  } catch (e) {
    hata.value = Object.values(dogrulamaHatalari(e))[0] ?? hataMesaji(e)
  } finally {
    gonderiliyor.value = false
  }
}
</script>

<template>
  <div class="finans-giris">
    <div class="finans-giris-kart kart">
      <section class="finans-giris-tanitim">
        <span class="finans-giris-logo"><img src="/favicon.svg" alt="" /></span>
        <p class="finans-giris-ust-yazi">HANE FİNANSI</p>
        <h1>Finans</h1>
        <p class="finans-giris-aciklama">
          Ailenizin bütçesi ve yatırımları, anlaşılır tek bir görünümde.
        </p>
        <div class="finans-giris-ozellikler" aria-label="Uygulama bölümleri">
          <span><i class="pi pi-home" aria-hidden="true" /> Bütçe</span>
          <span><i class="pi pi-chart-line" aria-hidden="true" /> Portföy</span>
          <span><i class="pi pi-users" aria-hidden="true" /> Hane</span>
        </div>
        <svg class="finans-giris-deseni" viewBox="0 0 340 120" aria-hidden="true">
          <defs>
            <linearGradient id="finansGirisAlan" x1="0" y1="0" x2="0" y2="1">
              <stop offset="0%" class="finans-giris-durak" />
              <stop offset="100%" class="finans-giris-durak" stop-opacity="0" />
            </linearGradient>
          </defs>
          <path
            class="finans-giris-desen-cizgi"
            d="M0 96 45 82l37 12 43-43 35 14 40-37 35 18 45-34 40 11"
          />
          <path
            class="finans-giris-desen-alani"
            d="M0 96 45 82l37 12 43-43 35 14 40-37 35 18 45-34 40 11v107H0Z"
          />
        </svg>
      </section>
      <section class="finans-giris-form-alani">
        <div class="finans-giris-form-baslik">
          <h2>Tekrar hoş geldiniz</h2>
          <p>E-posta ve şifrenizle devam edin.</p>
        </div>
        <form class="flex flex-col gap-4" @submit.prevent="giris">
          <FormAlani etiket="E-posta" for="email">
            <InputText
              id="email"
              v-model="email"
              type="email"
              autocomplete="username"
              inputmode="email"
              autofocus
            />
          </FormAlani>
          <FormAlani etiket="Şifre" for="sifre">
            <Password
              v-model="sifre"
              input-id="sifre"
              :feedback="false"
              toggle-mask
              autocomplete="current-password"
              fluid
            />
          </FormAlani>
          <RouterLink
            :to="{ name: 'sifre-unuttum' }"
            class="-mt-2 self-end text-sm font-semibold text-primary-600 hover:text-primary-700"
            data-test="sifre-unuttum"
            >Şifremi unuttum</RouterLink
          >
          <Message v-if="hata" severity="error" size="small">{{ hata }}</Message>
          <Button
            type="submit"
            label="Giriş yap"
            icon="pi pi-sign-in"
            :loading="gonderiliyor"
            :disabled="!email || !sifre"
          />
        </form>
      </section>
    </div>
  </div>
</template>
