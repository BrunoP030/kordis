<template>
  <div class="login">
    <div class="login__foto" aria-hidden="true"></div>
    <div class="login__faixa" aria-hidden="true"></div>
    <div class="login__faixa-detalhe" aria-hidden="true"></div>
    <div class="login__marca">
      <img class="login__simbolo" src="../../assets/brand/kordis-symbol.png" alt="" />
      <h1>Leitos, cirurgias e equipes em um só lugar.</h1>
      <p>Gestão hospitalar integrada, em tempo real e com alertas antes que a fila se forme.</p>
    </div>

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
    // 422 = credenciais recusadas; 429 = muitas tentativas; sem resposta = servidor fora do ar.
    const status = e.response?.status
    if (status === 422) erro.value = 'E-mail ou senha inválidos.'
    else if (status === 429) erro.value = e.response.data?.message ?? 'Muitas tentativas de login. Aguarde um minuto.'
    else erro.value = 'Não foi possível conectar ao servidor. Tente novamente em instantes.'
  } finally {
    carregando.value = false
  }
}
</script>

<style scoped>
.login {
  position: relative;
  display: flex;
  align-items: center;
  justify-content: flex-end;
  min-height: 100vh;
  padding: 2rem clamp(1.5rem, 9vw, 9rem);
  overflow: hidden;
  background: var(--kordis-bg-sidebar);
}
/* Foto do hospital bem apagada sobre toda a tela. */
.login__foto {
  position: absolute;
  inset: 0;
  background: url('../../assets/brand/login-hospital.webp') center / cover no-repeat;
  opacity: 0.13;
  filter: saturate(0.6);
}
/* Faixa azul com o corte diagonal do K, com a mesma foto por baixo. */
.login__faixa {
  position: absolute;
  inset: 0;
  background:
    linear-gradient(135deg, rgba(20, 36, 91, 0.96), rgba(30, 58, 138, 0.92) 60%, rgba(43, 163, 185, 0.85)),
    url('../../assets/brand/login-hospital.webp') center / cover no-repeat;
  clip-path: polygon(0 0, 58% 0, 40% 100%, 0 100%);
}
/* Traço em azul-turquesa acompanhando a diagonal, como a perna do K. */
.login__faixa-detalhe {
  position: absolute;
  inset: 0;
  background: var(--kordis-teal-500);
  clip-path: polygon(58% 0, 61.5% 0, 43.5% 100%, 40% 100%);
}
.login__marca {
  position: absolute;
  left: clamp(1.5rem, 6vw, 6rem);
  top: 50%;
  width: min(32vw, 440px);
  transform: translateY(-50%);
  color: var(--kordis-text-on-navy);
}
.login__simbolo {
  width: 72px;
  margin-bottom: 1.5rem;
  border-radius: 16px;
  box-shadow: 0 6px 20px rgba(0, 0, 0, 0.25);
}
.login__marca h1 {
  margin: 0 0 0.75rem;
  font-size: clamp(1.5rem, 2.4vw, 2.25rem);
  font-weight: 700;
  line-height: 1.2;
}
.login__marca p {
  margin: 0;
  font-size: 1rem;
  line-height: 1.5;
  opacity: 0.85;
}
.login__card {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 1.25rem;
  width: 380px;
  max-width: 100%;
  padding: 2rem;
  background: white;
  border-radius: 12px;
  box-shadow: 0 12px 40px rgba(20, 36, 91, 0.18);
}
@media (max-width: 900px) {
  .login { justify-content: center; padding: 1.5rem; }
  .login__faixa, .login__faixa-detalhe, .login__marca { display: none; }
  .login__foto { opacity: 0.2; }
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
