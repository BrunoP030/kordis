<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BedController;
use App\Http\Controllers\Api\CadastroController;
use App\Http\Controllers\Api\ClinicalRecordController;
use App\Http\Controllers\Api\EstruturaController;
use App\Http\Controllers\Api\InicioController;
use App\Http\Controllers\Api\NursingTaskController;
use App\Http\Controllers\Api\OpcoesController;
use App\Http\Controllers\Api\PatientController;
use App\Http\Controllers\Api\SairController;
use App\Http\Controllers\Api\SurgicalBookingController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

Route::middleware(['auth:sanctum', 'ativo'])->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);

    // Sininho: avisos do próprio usuário.
    Route::get('/notificacoes', [\App\Http\Controllers\Api\NotificacaoController::class, 'index']);
    Route::post('/notificacoes/lidas', [\App\Http\Controllers\Api\NotificacaoController::class, 'marcarTodas']);
    Route::post('/notificacoes/{id}/lida', [\App\Http\Controllers\Api\NotificacaoController::class, 'marcarLida'])->whereUuid('id');

    // Listas de apoio para os seletores (prioridades, categorias, especialidades, tipos de prontuário, leitos).
    Route::get('/opcoes', [OpcoesController::class, 'index']);
    Route::get('/opcoes/pacientes', [OpcoesController::class, 'pacientes'])->middleware('permission:leitos.gerenciar|tarefas.criar|centro-cirurgico.gerenciar');
    // Tela "Cadastro": CRUD genérico dos cadastros de apoio (ver App\Cadastros\RegistroCadastros).
    Route::middleware('permission:cadastros.gerenciar')->prefix('cadastros')->group(function () {
        Route::get('/', [CadastroController::class, 'definicoes']);
        Route::get('/{recurso}', [CadastroController::class, 'index']);
        Route::get('/{recurso}/opcoes', [CadastroController::class, 'opcoes']);
        Route::post('/{recurso}', [CadastroController::class, 'store']);
        Route::put('/{recurso}/{id}', [CadastroController::class, 'update']);
        Route::delete('/{recurso}/{id}', [CadastroController::class, 'destroy']);
    });

    // Estrutura física (Andares, Setores, Leitos): mesmo CRUD da tela Cadastro, com rotas dedicadas.
    Route::middleware('permission:cadastros.gerenciar')->group(function () {
        foreach (['floors' => 'andares', 'sectors' => 'setores', 'beds' => 'leitos'] as $caminho => $recurso) {
            if ($caminho !== 'beds') {
                Route::get("/{$caminho}", [EstruturaController::class, 'index'])->defaults('recurso', $recurso);
            }
            Route::post("/{$caminho}", [EstruturaController::class, 'store'])->defaults('recurso', $recurso);
            Route::put("/{$caminho}/{id}", [EstruturaController::class, 'update'])->whereNumber('id')->defaults('recurso', $recurso);
            Route::delete("/{$caminho}/{id}", [EstruturaController::class, 'destroy'])->whereNumber('id')->defaults('recurso', $recurso);
        }
    });

    // Cadastro de usuários e perfis de acesso (só Administrador, via permissão usuarios.gerenciar).
    Route::middleware('permission:usuarios.gerenciar')->prefix('users')->group(function () {
        Route::get('/', [UserController::class, 'index']);
        Route::get('/perfis', [UserController::class, 'perfis']);
        // auditar: criação, alteração (inclusive perfil e senha) e exclusão de usuários.
        Route::post('/', [UserController::class, 'store'])->middleware('auditar:usuario');
        Route::put('/{user}', [UserController::class, 'update'])->middleware('auditar:usuario,user');
        Route::delete('/{user}', [UserController::class, 'destroy'])->middleware('auditar:usuario,user');
    });

    // S.A.I.R.: análise de gargalos por andar e setor (qualquer usuário autenticado).
    Route::get('/sair/status', [SairController::class, 'status']);

    // Tela de Início: próximos compromissos (conforme o perfil) e ocupação geral.
    Route::get('/inicio', [InicioController::class, 'index']);

    Route::get('/patients', [PatientController::class, 'index'])->middleware('permission:pacientes.visualizar');
    // auditar: registra quem abriu os dados do paciente (as gravações são auditadas pelo AuditoriaObserver).
    Route::get('/patients/{patient}', [PatientController::class, 'show'])->middleware(['permission:pacientes.visualizar', 'auditar:paciente,patient']);
    Route::post('/patients', [PatientController::class, 'store'])->middleware('permission:pacientes.criar');
    Route::put('/patients/{patient}', [PatientController::class, 'update'])->middleware('permission:pacientes.editar');
    Route::delete('/patients/{patient}', [PatientController::class, 'destroy'])->middleware('permission:pacientes.excluir');

    Route::get('/surgical-bookings', [SurgicalBookingController::class, 'index'])->middleware('permission:centro-cirurgico.visualizar');
    Route::delete('/surgical-bookings/{surgicalBooking}', [SurgicalBookingController::class, 'destroy'])->middleware('permission:centro-cirurgico.excluir');
    Route::get('/surgical-rooms', [SurgicalBookingController::class, 'salas'])->middleware('permission:centro-cirurgico.visualizar');
    Route::middleware('permission:centro-cirurgico.gerenciar')->group(function () {
        Route::post('/surgical-bookings', [SurgicalBookingController::class, 'store']);
        Route::put('/surgical-bookings/{surgicalBooking}', [SurgicalBookingController::class, 'update']);
        Route::post('/surgical-bookings/{surgicalBooking}/iniciar', [SurgicalBookingController::class, 'iniciar']);
        Route::post('/surgical-bookings/{surgicalBooking}/finalizar', [SurgicalBookingController::class, 'finalizar']);
        Route::post('/surgical-bookings/{surgicalBooking}/liberar-sala', [SurgicalBookingController::class, 'liberarSala']);
        Route::post('/surgical-bookings/{surgicalBooking}/cancelar', [SurgicalBookingController::class, 'cancelar']);
        Route::post('/surgical-rooms', [SurgicalBookingController::class, 'storeSala']);
        Route::put('/surgical-rooms/{surgicalRoom}', [SurgicalBookingController::class, 'updateSala']);
    });

    Route::get('/beds', [BedController::class, 'index'])->middleware('permission:leitos.visualizar');
    Route::put('/beds/{bed}/status', [BedController::class, 'atualizarStatus'])->middleware('permission:leitos.gerenciar');

    Route::get('/nursing-tasks', [NursingTaskController::class, 'index'])->middleware('permission:dashboard.visualizar');
    Route::post('/nursing-tasks', [NursingTaskController::class, 'store'])->middleware('permission:tarefas.criar');
    Route::put('/nursing-tasks/{nursingTask}', [NursingTaskController::class, 'update'])->middleware('permission:tarefas.criar');
    Route::delete('/nursing-tasks/{nursingTask}', [NursingTaskController::class, 'destroy'])->middleware('permission:tarefas.excluir');
    Route::put('/nursing-tasks/{nursingTask}/status', [NursingTaskController::class, 'atualizarStatus'])->middleware('permission:dashboard.visualizar');

    Route::get('/clinical-records/patients', [ClinicalRecordController::class, 'pacientes'])->middleware('permission:prontuarios.visualizar');
    Route::get('/patients/{patient}/clinical-records', [ClinicalRecordController::class, 'index'])->middleware(['permission:prontuarios.visualizar', 'auditar:prontuario,patient']);
    Route::put('/clinical-records/{clinicalRecord}', [ClinicalRecordController::class, 'update'])->middleware('permission:prontuarios.editar');
    Route::delete('/clinical-records/{clinicalRecord}', [ClinicalRecordController::class, 'destroy'])->middleware('permission:prontuarios.excluir');
    Route::post('/patients/{patient}/clinical-records', [ClinicalRecordController::class, 'store'])->middleware('permission:prontuarios.criar');
});
