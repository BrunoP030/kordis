<?php

namespace App\Services;

use App\Events\LeitosAtualizados;
use App\Events\NursingTaskUpdated;
use App\Models\Bed;
use App\Models\Categoria;
use App\Models\NursingTask;
use App\Models\Funcionario;
use App\Models\Prioridade;
use App\Models\User;
use App\Support\SimNao;
use App\Presenters\NursingTaskPresenter;
use Illuminate\Support\Collection;

class NursingTaskService
{
    private const RELACOES = ['prioridade', 'categoria', 'paciente', 'leito.sector.floor', 'responsavel'];

    public function __construct(
        private readonly NursingTaskPresenter $presenter,
        private readonly AvisoService $avisos,
    ) {}

    /**
     * @return array<string, Collection<int, NursingTask>> tasks agrupadas nas 3 colunas
     */
    public function listarPorStatus(?User $usuario = null): array
    {
        $tasks = NursingTask::query()
            ->with(self::RELACOES)
            // Equipe de limpeza só enxerga os cards de higienização.
            ->when($usuario?->apenasLimpeza(), fn ($q) => $q->higienizacao())
            ->orderBy('id')
            ->get()
            ->groupBy('status');

        return collect(NursingTask::STATUS)
            ->mapWithKeys(fn (string $status) => [$status => $tasks->get($status, collect())])
            ->all();
    }

    public function criar(array $dados): NursingTask
    {
        return $this->publicar(NursingTask::create($dados + ['status' => 'a_fazer']));
    }

    /** Edição completa (título, descrição, prioridade, categoria, vínculos e coluna). */
    public function atualizar(NursingTask $task, array $dados, ?User $usuario = null): NursingTask
    {
        $novoStatus = $dados['status'] ?? $task->status;
        unset($dados['status']);

        $task->update($dados);

        // Responsável escolhido no formulário prevalece sobre a atribuição automática de quem moveu o card.
        return $this->atualizarStatus($task, $novoStatus, $usuario, array_key_exists('responsavel_id', $dados));
    }

    /**
     * @param bool $responsavelDefinido true quando o responsável veio do formulário: não é sobrescrito
     *                                  pelo funcionário de quem mudou o status.
     */
    public function atualizarStatus(NursingTask $task, string $novoStatus, ?User $usuario = null, bool $responsavelDefinido = false): NursingTask
    {
        $mudou = $task->status !== $novoStatus;
        $atribuirAutomatico = $mudou && ! $responsavelDefinido && $usuario?->funcionario_id && $novoStatus !== 'a_fazer';

        $task->update([
            'status' => $novoStatus,
            'concluido_em' => $novoStatus === 'concluido' ? ($task->concluido_em ?? now()) : null,
        ] + ($atribuirAutomatico ? ['responsavel_id' => $usuario->funcionario_id] : []));

        // Limpeza concluída: o leito que aguardava higienização volta para "Vago".
        if ($mudou && $novoStatus === 'concluido' && $task->ehHigienizacao() && $task->leito_id) {
            $liberados = Bed::where('id', $task->leito_id)->where('status', 'limpeza')->update([
                'status' => 'disponivel', 'responsavel_id' => null, 'updated_at' => now(),
            ]);
            if ($liberados) {
                $this->avisos->higienizacaoConcluida(Bed::find($task->leito_id));
            }
            LeitosAtualizados::publicar(); // higienização concluída: o leito voltou a ficar vago
        }

        return $this->publicar($task);
    }

    /** Abre (na coluna "Pendente") a tarefa de higienização do leito, sem duplicar se já houver uma aberta. */
    public function abrirHigienizacao(Bed $leito): NursingTask
    {
        if ($aberta = $this->higienizacaoAberta($leito)) {
            return $aberta;
        }

        $tarefa = $this->criar([
                'titulo' => "Higienização {$leito->codigo}",
                'descricao' => 'Leito aguardando higienização',
                'prioridade_id' => Prioridade::where('nome', Prioridade::MEDIA)->value('id'),
                'categoria_id' => Categoria::idPorNome(Categoria::HIGIENIZACAO),
                'leito_id' => $leito->id,
                // Já nasce com a equipe de limpeza como responsável (inclusive quando vem do Centro Cirúrgico).
                'responsavel_id' => $this->responsavelDaLimpeza(),
        ]);
        $this->avisos->leitoAguardandoLimpeza($leito);

        return $tarefa;
    }

    /** Funcionário ativo da equipe de limpeza: o do usuário com perfil "limpeza" ou, na falta, o de cargo "limpeza". */
    private function responsavelDaLimpeza(): ?int
    {
        $doUsuario = User::role('limpeza')->whereNotNull('funcionario_id')
            ->whereHas('funcionario', fn ($q) => $q->where('ativo', SimNao::SIM))
            ->orderBy('id')->value('funcionario_id');

        return $doUsuario ?? Funcionario::query()
            ->where('ativo', SimNao::SIM)
            ->whereHas('cargo', fn ($q) => $q->where('nome', 'ilike', '%limpeza%'))
            ->orderBy('id')->value('id');
    }

    /** Remove a atividade e avisa as telas abertas para tirarem o card. */
    public function excluir(NursingTask $task): void
    {
        $task->load(self::RELACOES);
        $card = $this->presenter->paraCard($task) + ['Excluida' => true];
        $categoria = (string) $task->categoria?->nome;

        $task->delete();

        try {
            NursingTaskUpdated::dispatch($card, $categoria);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Leito liberado por outro caminho: encerra a tarefa de higienização que ficou aberta. */
    public function concluirHigienizacao(Bed $leito): void
    {
        if ($task = $this->higienizacaoAberta($leito)) {
            $this->atualizarStatus($task, 'concluido');
        }
    }

    private function higienizacaoAberta(Bed $leito): ?NursingTask
    {
        return NursingTask::query()
            ->higienizacao()
            ->where('leito_id', $leito->id)
            ->where('status', '!=', 'concluido')
            ->first();
    }

    private function publicar(NursingTask $task): NursingTask
    {
        $task->refresh()->load(self::RELACOES);

        // O dado já está salvo: se o WebSocket estiver fora, só registra o erro.
        try {
            NursingTaskUpdated::dispatch($this->presenter->paraCard($task), (string) $task->categoria?->nome);
        } catch (\Throwable $e) {
            report($e);
        }

        return $task;
    }
}
