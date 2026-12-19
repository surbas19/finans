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
  <div class="flex min-h-dvh items-center justify-center px-4 py-10">
    <div class="kart w-full max-w-sm overflow-hidden p-6 sm:p-8">
      <div
        class="koyu-kart !rounded-none -mx-6 -mt-6 mb-6 flex flex-col items-center gap-2 px-6 py-7 text-center sm:-mx-8 sm:-mt-8"
      >
        <span class="rounded-2xl bg-white/15 p-2 ring-1 ring-white/25"
          ><img src="/favicon.svg" alt="" class="h-12 w-12"
        /></span>
        <h1 class="text-2xl font-extrabold">Finans</h1>
        <p class="text-sm text-white/80">Altın, döviz, hisse ve kripto takibi</p>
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
    </div>
  </div>
</template>
