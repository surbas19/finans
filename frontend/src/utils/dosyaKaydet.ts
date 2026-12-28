import { iosMu } from '@/utils/platform'

/**
 * Sunucudan alınan dosyayı cihaza verir. iPhone / iPad'de (ana ekrandan açılan uygulamada indirme yoktur) paylaş penceresi
 * açılır ("Dosyalar'a Kaydet"); öbür cihazlarda tarayıcı indirir.
 *
 * - `kaydedildi`: indirildi ya da paylaş penceresinde bir hedef seçildi
 * - `vazgecildi`: kullanıcı paylaş penceresini kapattı
 * - `dokunus`: dosya geç hazırlandığı için iOS yeni bir dokunuş istiyor; aynı dosyayla düğmeden yeniden çağrılır
 */
export type KayitSonucu = 'kaydedildi' | 'vazgecildi' | 'dokunus'

export async function dosyaKaydet(dosya: File): Promise<KayitSonucu> {
  const paylas = { files: [dosya] }
  if (iosMu(navigator.userAgent, navigator.maxTouchPoints) && navigator.canShare?.(paylas)) {
    try {
      await navigator.share(paylas)

      return 'kaydedildi'
    } catch (e) {
      const ad = e instanceof DOMException ? e.name : ''
      if (ad === 'AbortError') return 'vazgecildi'
      if (ad === 'NotAllowedError') return 'dokunus'
      // Paylaşılamadı: aşağıdaki indirme denenir
    }
  }

  const adres = URL.createObjectURL(dosya)
  const baglanti = document.createElement('a')
  baglanti.href = adres
  baglanti.download = dosya.name
  document.body.append(baglanti)
  baglanti.click()
  baglanti.remove()
  // Tarayıcı indirmeyi başlatana dek adres geçerli kalmalı
  setTimeout(() => URL.revokeObjectURL(adres), 60_000)

  return 'kaydedildi'
}
