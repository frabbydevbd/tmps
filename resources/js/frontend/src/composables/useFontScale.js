import { computed } from 'vue'
import { cookieRef } from '@layouts/stores/config'

export function useFontScale() {
  const cookieFontSize = cookieRef('themeFontSize', 100)
  const scale = computed(() => Number(cookieFontSize.value) / 100)

  // Returns a scaled px string — reactive when called inside computed()
  const scalePx = px => `${Math.round(px * scale.value)}px`

  return { scale, scalePx }
}
