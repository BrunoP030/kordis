<script setup>
// Tela de aviso de página inteira (acesso negado, página não encontrada).
defineProps({
  icone: { type: String, required: true },
  titulo: { type: String, required: true },
  mensagem: { type: String, required: true },
})
</script>

<template>
  <section class="aviso">
    <span class="material-icons aviso-icone" aria-hidden="true">{{ icone }}</span>
    <h1 class="aviso-titulo">{{ titulo }}</h1>
    <p class="aviso-mensagem">{{ mensagem }}</p>
    <RouterLink :to="{ name: 'inicio' }" class="e-btn e-primary aviso-botao">
      <span class="material-icons" aria-hidden="true">home</span> Ir para o início
    </RouterLink>
  </section>
</template>

<style scoped>
.aviso {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 8px;
  max-width: 480px;
  margin: 4rem auto 0;
  padding: 0 16px;
  text-align: center;
}
.aviso-icone {
  display: flex;
  align-items: center;
  justify-content: center;
  width: 64px;
  height: 64px;
  margin-bottom: 8px;
  font-size: 34px;
  color: var(--kordis-navy-800);
  background: var(--kordis-bg-sidebar);
  border-radius: 50%;
}
.aviso-titulo { margin: 0; font-size: 22px; color: var(--kordis-navy-900); }
.aviso-mensagem { margin: 0 0 12px; font-size: 14px; color: var(--kordis-text-secondary); }
.aviso-botao { display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
.aviso-botao .material-icons { font-size: 18px; }
</style>
