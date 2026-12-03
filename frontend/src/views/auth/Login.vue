<template>
  <div class="login">
    <form class="login__card" @submit.prevent="entrar">
      <img class="login__logo" src="../../assets/brand/kordis-logo.png" alt="Kordis" />
      <ejs-textbox v-model="email" placeholder="E-mail" floatLabelType="Auto" type="email" />
      <ejs-textbox v-model="senha" placeholder="Senha" floatLabelType="Auto" type="password" />
      <p v-if="erro" class="login__erro">{{ erro }}</p>
      <ejs-button :is-primary="true" type="submit" :disabled="carregando">
        {{ carregando ? 'Entrando...' : 'Entrar' }}
      </ejs-button>

      <div v-if="mostrarAtalhos" class="login__atalhos" aria-label="Acesso rápido para demonstração">
        <span class="login__atalhos-titulo">Entrar como (demonstração)</span>
        <div class="login__atalhos-lista">
          <button
            v-for="a in ATALHOS"
            :key="a.email"
            type="button"
            class="login__atalho"
            :disabled="carregando"
            :title="`Entrar como ${a.rotulo}`"
            @click="entrarComo(a)"
          >
            <span class="material-icons" aria-hidden="true">{{ a.icone }}</span>
            {{ a.rotulo }}
          </button>
        </div>
      </div>
    </form>
  </div>
</template>

<script setup>
import { ref } from 'vue'
import { useRouter, useRoute } from 'vue-router'
import { TextBoxComponent as EjsTextbox } from '@syncfusion/ej2-vue-inputs'
import { ButtonComponent as EjsButton } from '@syncfusion/ej2-vue-buttons'
import { useAuthStore } from '../../stores/auth'

const email = ref('')
const senha = ref('')
const erro = ref(null)
const carregando = ref(false)

// Atalhos de demonstração: só em desenvolvimento (ou com VITE_DEMO_LOGIN=true no build), pois expõem credenciais.
const SENHA_DEMO = 'password'
const ATALHOS = [
  { rotulo: 'Admin', email: 'admin@kordis.com.br', icone: 'admin_panel_settings' },
  { rotulo: 'Enfermeiro', email: 'enfermeiro@kordis.com.br', icone: 'medical_information' },
  { rotulo: 'Médico', email: 'medico@kordis.com.br', icone: 'medical_services' },
  { rotulo: 'Limpeza', email: 'limpeza@kordis.com.br', icone: 'cleaning_services' },
]
const mostrarAtalhos = import.meta.env.DEV || import.meta.env.VITE_DEMO_LOGIN === 'true'

const authStore = useAuthStore()
const router = useRouter()
const route = useRoute()

function entrarComo(atalho) {
  email.value = atalho.email
  senha.value = SENHA_DEMO
  return entrar()
}

async function entrar() {
  erro.value = null
  if (!email.value.trim() || !senha.value) {
    erro.value = 'Informe o e-mail e a senha.'
    return
  }
  carregando.value = true
  try {
    await authStore.login(email.value.trim(), senha.value)
    router.push(route.query.redirect ?? { name: 'inicio' })
  } catch (e) {
    // 422 = credenciais recusadas; sem resposta = servidor fora do ar.
    erro.value = e.response?.status === 422
      ? 'E-mail ou senha inválidos.'
      : 'Não foi possível conectar ao servidor. Tente novamente em instantes.'
  } finally {
    carregando.value = false
  }
}
</script>

<style scoped>
.login {
  display: flex;
  align-items: center;
  justify-content: center;
  height: 100vh;
  background: var(--kordis-bg-sidebar);
}
.login__card {
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  width: 380px;
  padding: 2rem;
  background: white;
  border-radius: 12px;
  box-shadow: 0 2px 12px rgba(20, 36, 91, 0.1);
}
.login__logo {
  height: 32px;
  object-fit: contain;
  margin: 0 auto 0.5rem;
}
.login__atalhos {
  display: flex;
  flex-direction: column;
  gap: 0.5rem;
  padding-top: 1rem;
  border-top: 1px solid var(--kordis-border);
}
.login__atalhos-titulo {
  font-size: 0.7rem;
  font-weight: 700;
  letter-spacing: 0.04em;
  text-transform: uppercase;
  color: var(--kordis-text-secondary);
}
.login__atalhos-lista {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 0.5rem;
}
.login__atalho {
  display: flex;
  min-width: 0;
  text-align: left;
  align-items: center;
  gap: 0.35rem;
  padding: 0.45rem 0.5rem;
  font: inherit;
  font-size: 0.75rem;
  font-weight: 600;
  color: var(--kordis-navy-800);
  background: var(--kordis-bg-sidebar);
  border: 1px solid var(--kordis-border);
  border-radius: 8px;
  cursor: pointer;
}
.login__atalho:hover:not(:disabled) { background: #dbeafe; }
.login__atalho:disabled { opacity: 0.6; cursor: progress; }
.login__atalho .material-icons { font-size: 1.1rem; }
.login__erro {
  color: var(--kordis-danger-text);
  font-size: 0.875rem;
}
</style>
