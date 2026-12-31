import { nextTick, ref } from 'vue'

/**
 * Listeyi elle sıralama (tek yer): tutamaktan sürükleme (parmak / fare), klavyede ↑ ↓ ve adım düğmeleri. `sira` ekranda
 * görünen kimlik sırasıdır; her değişiklik bitince `kaydet` çağrılır. Satır öğeleri `ogeler` ref'ine bağlanır.
 */
export function useSiraTasima(kaydet: () => unknown) {
  const sira = ref<number[]>([])
  const suruklenen = ref<number | null>(null)
  const ogeler = ref<HTMLElement[]>([])

  function tasi(id: number, yeniYer: number): void {
    const liste = sira.value.filter((x) => x !== id)
    liste.splice(Math.max(0, Math.min(yeniYer, liste.length)), 0, id)
    sira.value = liste
  }

  function tutamakBas(olay: PointerEvent, id: number): void {
    suruklenen.value = id
    ;(olay.currentTarget as HTMLElement | null)?.setPointerCapture?.(olay.pointerId)
  }
  function tutamakKaydir(olay: PointerEvent): void {
    if (suruklenen.value === null) return
    // Parmağın altındaki yer: ortası parmağın altında kalan ilk öğenin yeri
    const yer = ogeler.value.findIndex((el) => {
      const k = el.getBoundingClientRect()
      return olay.clientY < k.top + k.height / 2
    })
    const hedef = yer < 0 ? sira.value.length - 1 : yer
    if (sira.value.indexOf(suruklenen.value) !== hedef) tasi(suruklenen.value, hedef)
  }
  function tutamakBirak(): void {
    if (suruklenen.value === null) return
    suruklenen.value = null
    void kaydet()
  }

  /** Bir yer yukarı (-1) / aşağı (+1); liste sonunda bir şey yapmaz. Odak basılan düğmede kalır. */
  function adim(olay: Event, id: number, fark: -1 | 1): void {
    const yer = sira.value.indexOf(id)
    const hedef = yer + fark
    if (yer < 0 || hedef < 0 || hedef >= sira.value.length) return
    const dugme = olay.currentTarget as HTMLElement | null
    tasi(id, hedef)
    void nextTick(() => dugme?.focus?.())
    void kaydet()
  }
  function klavye(olay: KeyboardEvent, id: number): void {
    const fark = olay.key === 'ArrowUp' ? -1 : olay.key === 'ArrowDown' ? 1 : null
    if (fark === null) return
    olay.preventDefault()
    adim(olay, id, fark)
  }

  return { sira, suruklenen, ogeler, tutamakBas, tutamakKaydir, tutamakBirak, adim, klavye }
}
