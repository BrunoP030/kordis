<script setup>
import { ref, reactive, computed } from 'vue'
import { DialogComponent as EjsDialog } from '@syncfusion/ej2-vue-popups'
import { DropDownListComponent as EjsDropdownlist } from '@syncfusion/ej2-vue-dropdowns'
import { TextBoxComponent as EjsTextbox } from '@syncfusion/ej2-vue-inputs'
import { ButtonComponent as EjsButton } from '@syncfusion/ej2-vue-buttons'
import { useAuthStore } from '../../stores/auth'
import { useUserPresenter } from '../../presenters/useUserPresenter'
import opcoesService from '../../services/opcoesService'

const auth = useAuthStore()
const { usuarios, perfis, carregando, erro, salvar, excluir } = useUserPresenter()

// ---------- Busca ----------
const busca = ref('')
const normalizar = (t) => String(t ?? '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase()
const usuariosFiltrados = computed(() => {
  const termo = normalizar(busca.value).trim()
  if (!termo) return usuarios.value
  return usuarios.value.filter((u) => [u.Nome, u.Email, u.Perfil, u.Funcionario, u.Cargo].some((c) => normalizar(c).includes(termo)))
})

// ---------- Modal criar / editar ----------
const dialogo = ref(null)
const enviando = ref(false)
const editandoId = ref(null)
const erros = reactive({})
const form = reactive({ name: '', email: '', password: '', perfil: null, funcionario_id: null, ativo: true })
const funcionarios = ref([])

// Funcionários ativos que ainda não têm usuário (o atual da edição continua na lista).
const funcionariosLivres = computed(() => {
  const usados = new Set(usuarios.value.filter((u) => u.Id !== editandoId.value).map((u) => u.FuncionarioId))
  return funcionarios.value.filter((f) => !usados.has(f.Id) || f.Id === form.funcionario_id)
})

async function abrirModal(usuario = null) {
  Object.keys(erros).forEach((k) => delete erros[k])
  editandoId.value = usuario?.Id ?? null
  Object.assign(form, {
    name: usuario?.Nome ?? '',
    email: usuario?.Email ?? '',
    password: '',
    perfil: usuario?.Perfil ?? null,
    funcionario_id: usuario?.FuncionarioId ?? null,
    ativo: usuario?.Ativo ?? true,
  })
  dialogo.value?.show()
  try {
    funcionarios.value = (await opcoesService.cadastros({ recarregar: true })).Funcionarios ?? []
  } catch {
    erros.geral = 'Não foi possível carregar a lista de funcionários.'
  }
}

function validar() {
  Object.keys(erros).forEach((k) => delete erros[k])
  if (!form.name.trim()) erros.name = 'Informe o nome do usuário.'
  if (!/^\S+@\S+\.\S+$/.test(form.email.trim())) erros.email = 'Informe um e-mail válido.'
  if (!form.perfil) erros.perfil = 'Selecione o perfil de acesso.'
  if (!editandoId.value && !form.password) erros.password = 'Informe uma senha para o novo usuário.'
  if (form.password && form.password.length < 8) erros.password = 'A senha deve ter pelo menos 8 caracteres.'
  return Object.keys(erros).length === 0
}

async function enviar() {
  if (!validar()) return
  enviando.value = true
  const dados = {
    name: form.name.trim(),
    email: form.email.trim(),
    perfil: form.perfil,
    funcionario_id: form.funcionario_id || null,
    ativo: form.ativo ? 1 : 0,
  }
  if (form.password) dados.password = form.password
  const r = await salvar(editandoId.value, dados)
  enviando.value = false
  if (r.ok) dialogo.value?.hide()
  else Object.assign(erros, r.erros)
}

// ---------- Exclusão ----------
const dlgExcluir = ref(null)
const aExcluir = ref(null)
const erroExcluir = ref('')
function pedirExclusao(usuario) {
  aExcluir.value = usuario
  erroExcluir.value = ''
  dlgExcluir.value?.show()
}
async function confirmarExclusao() {
  const r = await excluir(aExcluir.value.Id)
  if (r.ok) dlgExcluir.value?.hide()
  else erroExcluir.value = Object.values(r.erros)[0]
}
const ehVoce = (u) => u.Id === auth.usuario?.id
</script>

<template>
  <section class="painel">
    <header class="cabecalho">
      <h1 class="titulo">Usuários e perfis de acesso</h1>
      <ejs-button :is-primary="true" title="Cadastrar um novo usuário" @click="abrirModal()">
        <span class="material-icons">person_add</span> Novo usuário
      </ejs-button>
    </header>

    <label class="busca">
      <span class="material-icons busca-icone" aria-hidden="true">search</span>
      <input v-model="busca" class="busca-input" type="search" placeholder="Buscar por nome, e-mail, perfil ou cargo" aria-label="Buscar usuários" />
    </label>

    <p v-if="erro" class="erro" role="alert">{{ erro }}</p>
    <p v-if="carregando" class="vazio">Carregando usuários...</p>
    <p v-else-if="!usuariosFiltrados.length" class="vazio">Nenhum usuário encontrado.</p>

    <div v-if="usuariosFiltrados.length" class="tabela-wrap">
      <table class="tabela">
        <thead>
          <tr><th>Nome</th><th>E-mail</th><th>Perfil</th><th>Funcionário</th><th>Situação</th><th class="acoes-col">Ações</th></tr>
        </thead>
        <tbody>
          <tr v-for="u in usuariosFiltrados" :key="u.Id" :class="{ inativo: !u.Ativo }">
            <td><strong>{{ u.Nome }}</strong><span v-if="ehVoce(u)" class="voce">você</span></td>
            <td>{{ u.Email }}</td>
            <td><span class="selo-perfil">{{ u.Perfil ?? '—' }}</span></td>
            <td>{{ u.Funcionario ?? '—' }}<small v-if="u.Cargo"> · {{ u.Cargo }}</small></td>
            <td><span class="situacao" :class="u.Ativo ? 'situacao--ativo' : 'situacao--inativo'">{{ u.Ativo ? 'Ativo' : 'Inativo' }}</span></td>
            <td class="acoes-col">
              <button type="button" class="icone" title="Editar usuário" aria-label="Editar usuário" @click="abrirModal(u)">
                <span class="material-icons" aria-hidden="true">edit</span>
              </button>
              <button
                v-if="!ehVoce(u)"
                type="button"
                class="icone icone-perigo"
                title="Excluir usuário"
                aria-label="Excluir usuário"
                @click="pedirExclusao(u)"
              ><span class="material-icons" aria-hidden="true">delete</span></button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <ejs-dialog
      ref="dialogo"
      :header="editandoId ? 'Editar usuário' : 'Novo usuário'"
      width="480px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <form class="formulario" novalidate autocomplete="off" @submit.prevent="enviar">
        <p v-if="erros.geral" class="erro" role="alert">{{ erros.geral }}</p>

        <label class="campo">Nome *
          <ejs-textbox v-model="form.name" placeholder="Nome do usuário" />
          <span v-if="erros.name" class="campo-erro">{{ erros.name }}</span>
        </label>

        <label class="campo">E-mail (login) *
          <ejs-textbox v-model="form.email" type="email" placeholder="nome@hospital.com.br" />
          <span v-if="erros.email" class="campo-erro">{{ erros.email }}</span>
        </label>

        <label class="campo">{{ editandoId ? 'Nova senha (deixe em branco para manter)' : 'Senha *' }}
          <ejs-textbox v-model="form.password" type="password" placeholder="Mínimo de 8 caracteres" />
          <span v-if="erros.password" class="campo-erro">{{ erros.password }}</span>
        </label>

        <div class="linha">
          <label class="campo">Perfil de acesso *
            <ejs-dropdownlist v-model="form.perfil" :dataSource="perfis" placeholder="Selecione" />
            <span v-if="erros.perfil" class="campo-erro">{{ erros.perfil }}</span>
          </label>
          <label class="campo">Funcionário
            <ejs-dropdownlist
              v-model="form.funcionario_id"
              :dataSource="funcionariosLivres"
              :fields="{ text: 'Rotulo', value: 'Id' }"
              :allowFiltering="true"
              :showClearButton="true"
              placeholder="Nenhum"
            />
            <span v-if="erros.funcionario_id" class="campo-erro">{{ erros.funcionario_id }}</span>
          </label>
        </div>

        <label class="check">
          <input v-model="form.ativo" type="checkbox" :disabled="editandoId && editandoId === auth.usuario?.id" />
          Usuário ativo (pode entrar no sistema)
        </label>
        <span v-if="erros.ativo" class="campo-erro">{{ erros.ativo }}</span>

        <div class="acoes">
          <ejs-button type="button" @click="dialogo?.hide()">Cancelar</ejs-button>
          <ejs-button type="submit" :is-primary="true" :disabled="enviando">
            {{ enviando ? 'Salvando...' : editandoId ? 'Salvar alterações' : 'Criar usuário' }}
          </ejs-button>
        </div>
      </form>
    </ejs-dialog>

    <ejs-dialog
      ref="dlgExcluir"
      header="Excluir usuário"
      width="420px"
      :visible="false"
      :isModal="true"
      :showCloseIcon="true"
      :closeOnEscape="true"
    >
      <p>Excluir o usuário <strong>{{ aExcluir?.Nome }}</strong>? Ele perde o acesso imediatamente. Para apenas bloquear o acesso, edite e desmarque "Usuário ativo".</p>
      <p v-if="erroExcluir" class="erro" role="alert">{{ erroExcluir }}</p>
      <div class="acoes">
        <ejs-button type="button" @click="dlgExcluir?.hide()">Cancelar</ejs-button>
        <ejs-button type="button" :is-primary="true" @click="confirmarExclusao">Excluir</ejs-button>
      </div>
    </ejs-dialog>
  </section>
</template>

<style scoped>
.cabecalho { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; }
.titulo { margin: 0; font-size: 20px; color: var(--kordis-navy-900); }
.erro { color: var(--kordis-danger-text); }
.vazio { color: var(--kordis-text-secondary); }

.busca {
  display: flex; align-items: center; gap: 8px; max-width: 460px; margin-bottom: 16px; padding: 0 12px;
  background: #fff; border: 1px solid var(--kordis-border); border-radius: 999px; box-shadow: 0 1px 2px rgb(15 23 42 / 6%);
}
.busca:focus-within { border-color: var(--kordis-navy-800); box-shadow: 0 0 0 3px rgb(30 58 138 / 15%); }
.busca-icone { color: var(--kordis-text-secondary); font-size: 20px; }
.busca-input { flex: 1; min-width: 0; padding: 9px 0; font: inherit; font-size: 13px; background: none; border: 0; outline: none; }

.tabela-wrap { overflow-x: auto; background: #fff; border: 1px solid var(--kordis-border); border-radius: 12px; box-shadow: 0 1px 3px rgb(15 23 42 / 8%); }
.tabela { width: 100%; border-collapse: collapse; font-size: 13px; }
.tabela th { padding: 10px 14px; text-align: left; font-size: 12px; color: var(--kordis-text-secondary); background: var(--kordis-bg-sidebar); border-bottom: 1px solid var(--kordis-border); }
.tabela td { padding: 10px 14px; border-bottom: 1px solid var(--kordis-border); vertical-align: middle; }
.tabela tr:last-child td { border-bottom: 0; }
.tabela tr.inativo td { opacity: 0.6; }
.tabela small { color: var(--kordis-text-secondary); }
.acoes-col { width: 1%; white-space: nowrap; text-align: right; }

.voce { margin-left: 6px; padding: 1px 8px; font-size: 10.5px; font-weight: 700; color: #1d4ed8; background: #dbeafe; border-radius: 999px; }
.selo-perfil { padding: 2px 10px; font-size: 11.5px; font-weight: 700; color: var(--kordis-navy-800); background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 999px; }
.situacao { padding: 2px 10px; font-size: 11.5px; font-weight: 700; border-radius: 999px; }
.situacao--ativo { color: #047857; background: #d1fae5; }
.situacao--inativo { color: #475569; background: #e2e8f0; }

.icone { display: inline-flex; padding: 4px; color: var(--kordis-text-secondary); background: none; border: 0; border-radius: 6px; cursor: pointer; }
.icone:hover { color: var(--kordis-navy-800); background: var(--kordis-bg-sidebar); }
.icone-perigo:hover { color: #b91c1c; background: #fee2e2; }
.icone .material-icons { font-size: 19px; }

.formulario { display: flex; flex-direction: column; gap: 12px; }
.campo { display: flex; flex-direction: column; gap: 4px; flex: 1; font-size: 13px; color: var(--kordis-text-secondary); }
.campo-erro { color: var(--kordis-danger-text); font-size: 12px; }
.linha { display: flex; gap: 12px; }
.check { display: flex; align-items: center; gap: 8px; font-size: 13px; color: var(--kordis-text-primary); }
.acoes { display: flex; justify-content: flex-end; gap: 8px; }
</style>
