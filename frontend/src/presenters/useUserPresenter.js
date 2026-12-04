import { ref, onMounted } from 'vue'
import userService from '../services/userService'

// Converte erros de validação do Laravel em { campo: 'mensagem' }.
function extrairErros(e, padrao) {
  const erros = {}
  for (const [campo, msgs] of Object.entries(e.response?.data?.errors ?? {})) erros[campo] = msgs[0]
  if (!Object.keys(erros).length) erros.geral = e.response?.data?.message ?? padrao
  return erros
}

export function useUserPresenter() {
  const usuarios = ref([])
  const perfis = ref([])
  const carregando = ref(false)
  const erro = ref(null)

  async function carregar() {
    carregando.value = true
    erro.value = null
    try {
      const [lista, listaPerfis] = await Promise.all([userService.listar(), userService.perfis()])
      usuarios.value = lista
      perfis.value = listaPerfis
    } catch (e) {
      erro.value = e.response?.data?.message ?? 'Não foi possível carregar os usuários.'
    } finally {
      carregando.value = false
    }
  }

  // Cada operação retorna { ok: true } ou { ok: false, erros: { campo: 'mensagem' } }.
  async function salvar(id, dados) {
    try {
      const usuario = id ? await userService.atualizar(id, dados) : await userService.criar(dados)
      usuarios.value = id
        ? usuarios.value.map((u) => (u.Id === id ? usuario : u))
        : [...usuarios.value, usuario].sort((a, b) => a.Nome.localeCompare(b.Nome, 'pt-BR'))
      return { ok: true }
    } catch (e) {
      return { ok: false, erros: extrairErros(e, 'Não foi possível salvar o usuário.') }
    }
  }

  async function excluir(id) {
    try {
      await userService.excluir(id)
      usuarios.value = usuarios.value.filter((u) => u.Id !== id)
      return { ok: true }
    } catch (e) {
      return { ok: false, erros: extrairErros(e, 'Não foi possível excluir o usuário.') }
    }
  }

  onMounted(carregar)

  return { usuarios, perfis, carregando, erro, salvar, excluir }
}
