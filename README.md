# Kordis — Sistema Operacional Hospitalar

Monorepo: **Laravel 11 (API/webservice)** + **PostgreSQL** + **Vue 3 + Syncfusion EJ2**, com tempo real via **Laravel Reverb / Echo** e padrão **MVP**.

```
kordis/
├── backend/     → Laravel: TODA a lógica de negócio (webservice puro, só JSON)
├── frontend/    → Vue 3 + EJ2: só interface, consome o backend via /api
├── docs/        → documentação complementar (ex.: infraestrutura de produção)
└── README.md
```

## Módulos

| Módulo | Rota | Permissão | O que faz |
|---|---|---|---|
| Início | `/` | autenticado | Próximos compromissos conforme o perfil, ocupação geral e análise da S.A.I.R. |
| Painel | `/painel` | `dashboard.visualizar` | Fluxo de atividades da enfermagem em Kanban (Pendente / Em andamento / Concluído), com categorias e prioridade. Busca, filtro por andar e tempo real. O Administrador pode excluir atividades. |
| Centro Cirúrgico | `/centro-cirurgico` | `centro-cirurgico.visualizar` | Agenda e painel das salas cirúrgicas: agendar (com leito de origem e de destino), editar, iniciar, finalizar, liberar sala e cancelar. O Administrador pode excluir agendamentos. Tempo real. |
| Leitos | `/leitos` | `leitos.visualizar` | Acompanhamento de leitos (vago / ocupado / higienização / cirurgia) com busca e filtros por andar e setor, troca de status e a situação da cirurgia ligada a cada leito. |
| Cadastro | `/cadastros` | `cadastros.gerenciar` | Grid com inserir, editar e excluir dos cadastros de apoio: cargos, funcionários, especialidades, prioridades, categorias, tipos de prontuário, alergias, pacientes e alergias dos pacientes. Campos FK viram combobox só com registros ativos; campos 0/1 viram Sim/Não (padrão Sim). |
| Prontuários | `/prontuarios` | `prontuarios.visualizar` | Busca de pacientes (só consulta o servidor quando há texto digitado) e histórico clínico em linha do tempo, com filtro por tipo. **Novo Registro** (`prontuarios.criar`) registra evolução, prescrição, exame, procedimento ou alta; quem tem `prontuarios.editar` corrige um registro pelo botão de edição (a linha do tempo mostra "editado"); o Administrador (`prontuarios.excluir`) pode excluir registros. |
| Usuários | `/usuarios` | `usuarios.gerenciar` | Cadastro de logins pela interface: nome, e-mail, senha, perfis, funcionário vinculado e ativo/inativo. Usuário inativo não entra e perde a sessão na próxima requisição; não é possível excluir ou desativar a si mesmo. |

> O módulo de Chat Interno foi removido do escopo e não será implementado por enquanto.

### Centro Cirúrgico ↔ Leitos

Uma cirurgia pode ter **leito de origem** (de onde o paciente sai) e **leito de destino** (pós-operatório). A tela de Leitos mostra isso em cada card:

- origem: "Vai para cirurgia às 18:00" → "Paciente em cirurgia";
- destino: "Reservado para pós-operatório", "Aguardando paciente da cirurgia".

Ao **finalizar** a cirurgia, o paciente passa para o leito de destino e o de origem vai para higienização (o que abre a atividade no Painel). Sem destino, o paciente volta ao mesmo leito. Se o destino for ocupado antes disso, a finalização é bloqueada com aviso. A agenda guarda só o identificador reduzido do paciente (iniciais + prontuário), por LGPD.

### S.A.I.R. (previsão de gargalos)

Analisa a operação por andar e setor (ocupação e ocupação projetada, higienização atrasada, tarefas pendentes, cirurgias atrasadas, leitos reservados, pós-operatório sem leito de destino, altas previstas) e mostra o resultado no semáforo da barra superior e na tela Início.

- Com `ANTHROPIC_API_KEY` configurada, usa o modelo **Claude Haiku 5.5** (`claude-haiku-5-5`) pela API da Anthropic. Sem chave, desligada ou se a API falhar, um motor de regras local devolve o mesmo formato de resposta.
- **LGPD:** só contagens e percentuais agregados por andar/setor saem do servidor, por uma lista fechada de campos (`SairAiService::sanitizarEntrada`). Nunca vão nome, iniciais, prontuário, CPF, leito ligado a paciente ou procedimento.
- Economia: a IA só é chamada se as regras locais veem algum problema; a resposta fica em cache (`SAIR_AI_CACHE_TTL`) e há no máximo uma chamada por intervalo (`SAIR_AI_INTERVALO_MIN`).

### Tempo real

Eventos transmitidos por broadcasting (Reverb) e consumidos no frontend por `services/echo.js`:

- `NursingTaskUpdated` → canais `tarefas` e `tarefas.higienizacao`
- `SurgicalBookingUpdated` → canal `centro-cirurgico`
- `LeitosAtualizados` → canal `leitos` (`leitos.atualizados`): aviso sem dados de paciente; a tela de Leitos recarrega a lista pelo endpoint autenticado. Disparado ao trocar o status do leito, concluir higienização, publicar/excluir cirurgia e alterar andares, setores ou leitos no Cadastro. A tela ainda consulta o servidor a cada 60 s como reserva.

A autorização dos canais está em `backend/routes/channels.php`. O perfil `limpeza` só recebe os cards de higienização.

### Notificações (sininho)

Avisos na barra superior, sem dados de paciente. Quem fez a ação não é avisado dela.

| Aviso | Quem recebe |
|---|---|
| Leito aguardando higienização | perfil `limpeza` |
| Higienização concluída | perfil `enfermeiro` |
| Cirurgia agendada, alterada ou cancelada | quem tem `centro-cirurgico.gerenciar` |

O envio passa pelo job `EnviarAviso`. Por padrão roda na própria requisição (`NOTIFICACOES_FILA=sync`). Com `database` ou `sqs`, é preciso manter `php artisan queue:work` ligado.

### Auditoria (LGPD)

Registra **quem** fez **o quê**, em **qual registro**, **quando** e **de onde** (IP e navegador).

O destino é escolhido em `AUDITORIA_DESTINO`:

| Valor | Onde grava | Observação |
|---|---|---|
| `arquivo` (**padrão**) | `storage/logs/auditoria-AAAA-MM-DD.log` (JSON), enviado ao CloudWatch em produção | Nada vai para o banco: sem carga extra e o backup não cresce |
| `banco` | Tabela `auditoria` | Permite consultar por SQL / montar tela no sistema |
| `ambos` | Os dois | |

A tabela `auditoria` é criada pela migration mesmo no modo `arquivo` (fica vazia), para poder trocar de modo sem deploy de código. Ela só aceita inserção: uma trigger do PostgreSQL recusa `UPDATE`, `DELETE` e `TRUNCATE`.

| Ação | Como é capturada |
|---|---|
| Abrir os dados de um paciente ou o histórico clínico | middleware `auditar` nas rotas `GET /patients/{id}` e `GET /patients/{id}/clinical-records` |
| Criar, alterar ou excluir paciente, prontuário ou alergia do paciente (em qualquer tela, inclusive Cadastro) | `AuditoriaObserver` nos models `Patient`, `ClinicalRecord` e `PacienteAlergia` |
| Criar, alterar ou excluir usuário | middleware `auditar` nas rotas de `/users` |
| Login, senha errada, login bloqueado e logout | `AuthController` |

- **Sem conteúdo clínico:** em alterações, só os **nomes** dos campos (`detalhes.campos`), nunca os valores. Senhas nunca são gravadas.
- **Só ações de usuários logados:** seeders e comandos de manutenção não geram registros.
- **Acesso negado não conta como visualização:** só respostas de sucesso são auditadas.
- **Falha na auditoria não derruba o atendimento:** o erro vai para o log do Laravel.
- Os arquivos `auditoria-*.log` ficam `LOG_AUDITORIA_DAYS` dias no servidor (padrão 90); o histórico longo fica no CloudWatch.
- Nos testes, `phpunit.xml` usa `AUDITORIA_DESTINO=banco` para consultar os registros sem criar arquivos.

Para auditar outra rota: `->middleware('auditar:<recurso>,<parametro-da-rota>')`. A ação sai do método HTTP (GET = visualizou, POST = criou, PUT/PATCH = alterou, DELETE = excluiu).

### Perfis e permissões

Definidos em `backend/database/seeders/RolesAndPermissionsSeeder.php` (Spatie Permission):

| Perfil | Acesso |
|---|---|
| Administrador | Todas as permissões; é o único com as de exclusão (`tarefas.excluir`, `centro-cirurgico.excluir`, `prontuarios.excluir`) |
| medico | Dashboard, prontuários (ver/criar/editar), centro cirúrgico completo |
| enfermeiro | Dashboard, criar tarefas, leitos completo, centro cirúrgico (leitura), prontuários (leitura) |
| limpeza | Dashboard (só higienização) e leitos (leitura) |

O frontend esconde itens de menu e bloqueia rotas conforme as permissões (`stores/auth.js`, `meta.permissao` no router).

## API (resumo)

Autenticação via Laravel Sanctum. Todas as rotas abaixo exigem `auth:sanctum` e a permissão indicada em `backend/routes/api.php`.

| Método | Endpoint | Descrição |
|---|---|---|
| POST | `/api/login`, `/api/logout` · GET `/api/me` | Sessão e usuário logado |
| GET/POST/PUT/DELETE | `/api/patients[/{id}]` | CRUD de pacientes |
| GET | `/api/clinical-records/patients` | Pacientes para o módulo de prontuários; só retorna com `busca` de 2+ letras |
| GET/POST | `/api/patients/{id}/clinical-records` | Histórico e criação de registros clínicos |
| GET/POST/PUT | `/api/surgical-bookings[/{id}]` | Agenda cirúrgica (aceita `leito_id` e `leito_destino_id`) |
| DELETE | `/api/surgical-bookings/{id}` | Exclui o agendamento (`centro-cirurgico.excluir`) |
| POST | `/api/surgical-bookings/{id}/iniciar \| finalizar \| liberar-sala \| cancelar` | Ciclo da cirurgia |
| GET/POST/PUT | `/api/surgical-rooms[/{id}]` | Salas cirúrgicas |
| GET · PUT | `/api/beds` · `/api/beds/{id}/status` | Leitos |
| GET/POST · PUT · DELETE | `/api/nursing-tasks` · `/api/nursing-tasks/{id}[/status]` | Tarefas de enfermagem; a exclusão exige `tarefas.excluir` |
| PUT | `/api/clinical-records/{id}` | Edita um registro clínico (`prontuarios.editar`) |
| DELETE | `/api/clinical-records/{id}` | Exclui um registro clínico (`prontuarios.excluir`) |
| GET/POST/PUT/DELETE · GET | `/api/users[/{id}]` · `/api/users/perfis` | Usuários e perfis disponíveis (`usuarios.gerenciar`) |
| GET | `/api/sair/status` | Análise da S.A.I.R. (qualquer usuário autenticado) |
| GET | `/api/inicio` | Dados da tela Início |
| GET/POST/PUT/DELETE | `/api/floors`, `/api/sectors`, `/api/beds` | Andares, setores e leitos (`cadastros.gerenciar`) |
| GET | `/api/opcoes` | Cadastros de apoio para os seletores: prioridades, categorias, especialidades, tipos de prontuário, andares, funcionários (ativos) e leitos |
| GET · GET/POST · PUT/DELETE | `/api/cadastros` · `/api/cadastros/{recurso}` · `/api/cadastros/{recurso}/{id}` | Definições e CRUD da tela Cadastro (`cadastros.gerenciar`); `/api/cadastros/{recurso}/opcoes` lista só os ativos |
| GET | `/api/opcoes/pacientes` | Pacientes para os seletores de leito e tarefa (`leitos.gerenciar` ou `tarefas.criar`) |

## Banco de dados

PostgreSQL, tabelas em português. As tabelas internas do Laravel (`users`, `sessions`, `cache`, `jobs`, `migrations`) e as do Spatie (`roles`, `permissions`…) mantêm o nome original.

### Convenção dos campos "0 ou 1"

Campos de sim/não são `smallint` com restrição `CHECK (campo IN (0, 1))`:

> **0 = Não · 1 = Sim**

| Tabela | Campo | Significado |
|---|---|---|
| `pacientes` | `alergias` | Paciente possui alergia (detalhes em `paciente_alergias`) |
| `salas_cirurgicas` | `status` | Sala ativa |
| `tipos_prontuario` | `status` | Tipo disponível para novos registros |
| `users` | `ativo` | Usuário ativo |
| `funcionarios` | `ativo` | Funcionário ativo |
| `cargos` | `ativo` | Cargo ativo |

A convenção também fica gravada no comentário de cada coluna (`COMMENT ON COLUMN`). No código, use `App\Support\SimNao` (`SimNao::NAO`, `SimNao::SIM`) em vez de números soltos.

### Relacionamentos

| Tabela | Coluna | Referencia |
|---|---|---|
| `leitos` | `paciente_id` | `pacientes.id` |
| `leitos` | `responsavel_id` | `users.id` (quem mandou para limpeza) |
| `paciente_alergias` | `paciente_id` · `alergia_id` | `pacientes.id` · `alergias.id` |
| `prontuarios` | `paciente_id` · `tipo_prontuario_id` · `autor_id` | `pacientes.id` · `tipos_prontuario.id` · `users.id` |
| `salas_cirurgicas` | `especialidade_id` | `especialidades.id` |
| `agendamentos_cirurgicos` | `surgical_room_id` | `salas_cirurgicas.id` |
| `agendamentos_cirurgicos` | `leito_id` · `leito_destino_id` | `leitos.id` (origem · destino do pós-operatório) |
| `tarefas_enfermagem` | `prioridade_id` · `categoria_id` | `prioridades.id` · `categorias.id` |
| `tarefas_enfermagem` | `leito_id` · `paciente_id` · `responsavel_id` | `leitos.id` · `pacientes.id` · `funcionarios.id` |
| `users` | `funcionario_id` | `funcionarios.id` (dados da pessoa: CPF, registro profissional etc.) |
| `funcionarios` | `cargo_id` | `cargos.cargo_id` |

`paciente_alergias.gravidade` aceita `leve`, `moderada` ou `grave`, e `status` aceita `ativa`, `descartada` ou `em_investigacao`.

## Arquitetura (MVP)

**Backend** — `Request` (validação) → `Controller` (fino) → `Service` (regra de negócio) → `Model` → `Presenter` (formata o JSON de saída). Eventos em `app/Events`.

**Frontend** — `View` (`.vue`, só renderização) → `Presenter` (composable `use*Presenter.js`, estado e ações da tela) → `Service` (`services/*.js`, chamadas HTTP via axios).

```
backend/app/{Http/Controllers/Api, Http/Requests, Services, Presenters, Models, Events}
frontend/src/{views, presenters, services, stores, components/layout, config, router}
```

## Dados de exemplo (seeders)

`php artisan migrate --seed` cria:

- 4 usuários de demonstração (senha `password`), cada um com seu funcionário, cargo e perfil: `admin@kordis.com.br` (Administrador), `enfermeiro@kordis.com.br` (Enfermeiro Chefe), `medico@kordis.com.br` (Médico Cirurgião) e `limpeza@kordis.com.br` (Equipe de Limpeza)
- Perfis e permissões
- 5 pacientes fictícios, com alergias e um registro clínico de exemplo cada (`PatientSeeder`)
- Leitos, três deles ocupados por pacientes cadastrados (`BedSeeder`)
- Tarefas de enfermagem (`NursingTaskSeeder`)

Os cadastros de apoio (prioridades, categorias, tipos de prontuário) são preenchidos pelas próprias migrations.

Os seeders são idempotentes (`updateOrCreate` / `firstOrCreate`) e podem ser rodados individualmente, ex.: `php artisan db:seed --class=PatientSeeder`.

## Produção (AWS)

O Kordis roda em um servidor Amazon EC2 com Nginx, PHP-FPM, PostgreSQL e Reverb. Servidor, deploy (`~/atualizar.sh`), segurança, monitoramento no CloudWatch e backups estão descritos em [docs/INFRAESTRUTURA.md](docs/INFRAESTRUTURA.md).

## Setup local

### Pré-requisitos
PHP 8.2+, Composer, Node 18+, PostgreSQL.

### Banco
```sql
CREATE DATABASE kordis_db;
```

### Backend
```bash
cd backend
composer install
cp .env.example .env     # ajuste as credenciais do banco e as chaves REVERB_*
                         # opcional: ANTHROPIC_API_KEY para a S.A.I.R. usar o Claude
php artisan key:generate
php artisan migrate --seed
php artisan serve        # http://localhost:8000
```

Em terminais separados, para o tempo real e as filas (`QUEUE_CONNECTION=database`):
```bash
php artisan reverb:start   # WebSocket em localhost:8080
php artisan queue:work
```

**S.A.I.R. com IA:** crie uma chave em console.anthropic.com (a API é cobrada à parte de qualquer assinatura do claude.ai) e coloque em `ANTHROPIC_API_KEY` no `.env`. As demais variáveis (`SAIR_AI_*`) já vêm com o padrão no `.env.example`. No Windows, o PHP precisa de um bundle de certificados para falar com a API: baixe `cacert.pem` (curl.se/ca/cacert.pem) e aponte `curl.cainfo` e `openssl.cafile` para ele no `php.ini`. Nunca versione o `.env`.

### Testes

**Backend** (PHPUnit; usa um banco PostgreSQL separado, `kordis_test`, recriado a cada teste):
```bash
createdb kordis_test      # uma vez; usuário e senha são os mesmos do .env
cd backend
php vendor/bin/phpunit
```
A IA é simulada (`Http::fake`) e o broadcast é desligado, então nada sai da máquina.

**Frontend** (Vitest + jsdom):
```bash
cd frontend
npm test
```

### Frontend
```bash
cd frontend
npm install
cp .env.example .env
# preencha VITE_SYNCFUSION_LICENSE_KEY (licença community ou comercial)
# e VITE_REVERB_APP_KEY (mesmo valor de REVERB_APP_KEY do backend)
npm run dev              # http://localhost:5173
```

**Syncfusion:** o projeto usa a **v35** (todos os pacotes `@syncfusion/*` na mesma major). A chave de licença é amarrada à versão: precisa ser gerada para **35.x** em https://www.syncfusion.com/account/downloads. Uma chave de outra versão mostra o aviso "license key is invalid". Ao subir a major, gere uma chave nova. O tema (`tailwind`) vem do pacote `@syncfusion/ej2-tailwind-theme`, importado por componente em `src/style.css`.

## Marca e interface

| Token CSS | Cor | Uso |
|---|---|---|
| `--kordis-navy-900` | `#14245B` | títulos principais, tinta da logo |
| `--kordis-navy-800` | `#1E3A8A` | topbar, botões primários |
| `--kordis-teal-500` | `#2BA3B9` | destaque (símbolo K), avatar |
| `--kordis-bg-sidebar` | `#F1F5F9` | fundo do menu lateral |
| `--kordis-danger` / `--kordis-danger-text` | `#F6627B` / `#D93A54` | alertas |

Definidos em `frontend/src/style.css`. **Sempre use as variáveis, nunca hex direto** em componentes novos.

- Assets da marca em `frontend/src/assets/brand/` (`kordis-logo.png`, `kordis-symbol.png`).
- Ícones: [Material Icons](https://fonts.google.com/icons?icon.set=Material+Icons), carregados via `<link>` no `index.html`. Uso: `<span class="material-icons">dashboard</span>`.
- Layout: `components/layout/AppSidebar.vue` (menu retrátil, estado em `stores/ui.js`), `AppTopbar.vue` e `AppShell.vue`.

## ⭐ Como adicionar um novo módulo/menu

1. **View:** `frontend/src/views/<modulo>/<Nome>Painel.vue`
2. **Rota:** em `frontend/src/router/index.js`, com `meta: { permissao: '<modulo>.visualizar' }`
3. **Permissão:** em `RolesAndPermissionsSeeder.php`, inclua no array `$permissoes` e nos perfis que devem acessar; rode o seeder.
4. **Menu:** em `frontend/src/config/navigation.js` (`label`, `icon`, `routeName`, `permission`). A sidebar mostra o item só para quem tem a permissão.

Se houver backend: `Migration` → `Model` → `Request` → `Service` → `Presenter` → `Controller` → rota em `routes/api.php` com `->middleware('permission:...')`. No frontend: `Service` + `Presenter` (composable) + View.
