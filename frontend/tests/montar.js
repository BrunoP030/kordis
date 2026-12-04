import { createApp, defineComponent, h } from 'vue'
import { createPinia, setActivePinia } from 'pinia'

// Monta um composable dentro de um componente mínimo, para os hooks onMounted/onUnmounted rodarem.
export function montarPresenter(usar) {
  const pinia = createPinia()
  setActivePinia(pinia)
  let resultado
  const app = createApp(defineComponent({
    setup() {
      resultado = usar()
      return () => h('div')
    },
  }))
  app.use(pinia)
  app.mount(document.createElement('div'))
  return { presenter: resultado, desmontar: () => app.unmount() }
}

export const aguardar = () => new Promise((r) => setTimeout(r, 0))
