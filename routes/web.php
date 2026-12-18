<?php

use App\Http\Controllers\Atendimento\AtendimentoController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Painel\AssistantController;
use App\Http\Controllers\Painel\BoletoController;
use App\Http\Controllers\Painel\InstagramController;
use App\Http\Controllers\Painel\OfferController;
use App\Http\Controllers\Painel\PainelController;
use App\Http\Controllers\Painel\PainelReportController;
use Illuminate\Support\Facades\Route;

// A raiz não tem página própria: quem está logado vai para o painel, quem não está vai para o login.
Route::get('/', fn () => redirect()->route(auth()->check() ? 'painel.index' : 'login'));

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');

    Route::get('/atendimento', [AtendimentoController::class, 'index'])->name('atendimento.index');
    Route::get('/atendimento/conversas', [AtendimentoController::class, 'list'])->name('atendimento.list');
    Route::get('/atendimento/chats/{chat}', [AtendimentoController::class, 'show'])->name('atendimento.chat');
    Route::get('/atendimento/chats/{chat}/mensagens', [AtendimentoController::class, 'messages'])->name('atendimento.messages');
    Route::post('/atendimento/chats/{chat}/mensagens', [AtendimentoController::class, 'storeMessage'])->name('atendimento.messages.store');
    Route::get('/atendimento/chats/{chat}/avatar', [AtendimentoController::class, 'avatar'])->name('atendimento.avatar');
    Route::get('/atendimento/chats/{chat}/figurinhas', [AtendimentoController::class, 'stickers'])->name('atendimento.stickers.index');
    Route::post('/atendimento/chats/{chat}/figurinhas', [AtendimentoController::class, 'sendSticker'])->name('atendimento.stickers.store');
    Route::get('/atendimento/figurinhas/{sticker}/imagem', [AtendimentoController::class, 'stickerImage'])->name('atendimento.stickers.image');
    Route::get('/atendimento/media/{media}', [AtendimentoController::class, 'media'])->name('atendimento.media');

    Route::get('/painel', [PainelController::class, 'index'])->name('painel.index');

    Route::get('/painel/ofertas', [OfferController::class, 'index'])->name('painel.ofertas');
    Route::post('/painel/ofertas', [OfferController::class, 'store'])->name('painel.ofertas.store');
    Route::post('/painel/ofertas/{offer}/preco', [OfferController::class, 'price'])->name('painel.ofertas.price');
    Route::post('/painel/ofertas/{offer}/confirmar', [OfferController::class, 'confirm'])->name('painel.ofertas.confirm');
    Route::post('/painel/ofertas/{offer}/pausar', [OfferController::class, 'pause'])->name('painel.ofertas.pause');

    Route::get('/painel/assistente', [AssistantController::class, 'index'])->name('painel.assistente');
    Route::post('/painel/assistente', [AssistantController::class, 'ask'])->name('painel.assistente.ask');
    Route::get('/painel/assistente/{run}', [AssistantController::class, 'show'])->name('painel.assistente.show');

    Route::get('/painel/agente/conversa', [AssistantController::class, 'conversation'])->name('painel.agente.conversation');
    Route::post('/painel/agente/perguntar', [AssistantController::class, 'askDrawer'])->name('painel.agente.ask');
    Route::post('/painel/agente/nova-conversa', [AssistantController::class, 'newConversation'])->name('painel.agente.new');

    Route::get('/painel/instagram', [InstagramController::class, 'index'])->name('painel.instagram');
    Route::post('/painel/instagram', [InstagramController::class, 'store'])->name('painel.instagram.store');
    Route::post('/painel/instagram/sincronizar', [InstagramController::class, 'sync'])->name('painel.instagram.sync');
    Route::post('/painel/instagram/{interest}/ajustar', [InstagramController::class, 'update'])->name('painel.instagram.update');
    Route::post('/painel/instagram/{interest}/sugerir', [InstagramController::class, 'suggest'])->name('painel.instagram.suggest');
    Route::post('/painel/instagram/{interest}/aprovar', [InstagramController::class, 'approve'])->name('painel.instagram.approve');
    Route::post('/painel/instagram/{interest}/enviada', [InstagramController::class, 'sent'])->name('painel.instagram.sent');
    Route::post('/painel/instagram/{interest}/descartar', [InstagramController::class, 'dismiss'])->name('painel.instagram.dismiss');
    Route::get('/painel/pecas', [PainelController::class, 'parts'])->name('painel.parts.index');
    Route::get('/painel/pecas/busca', [PainelController::class, 'partsSearch'])->name('painel.parts.search');
    Route::post('/painel/followups/{followup}/approve', [PainelController::class, 'approveFollowup'])->name('painel.followups.approve');
    Route::post('/painel/followups/{followup}/dismiss', [PainelController::class, 'dismissFollowup'])->name('painel.followups.dismiss');
    Route::post('/painel/followups/{followup}/unapprove', [PainelController::class, 'unapproveFollowup'])->name('painel.followups.unapprove');
    Route::post('/painel/leads/{lead}/won', [PainelController::class, 'markWon'])->name('painel.leads.won');
    Route::post('/painel/leads/{lead}/lost', [PainelController::class, 'markLost'])->name('painel.leads.lost');
    Route::post('/painel/leads/{lead}/delete', [PainelController::class, 'destroy'])->name('painel.leads.delete');
    Route::post('/painel/leads/{lead}/restore', [PainelController::class, 'restore'])->name('painel.leads.restore')->withTrashed();
    Route::post('/painel/leads/{lead}/category', [PainelController::class, 'setCategory'])->name('painel.leads.category');
    Route::get('/painel/boletos', [BoletoController::class, 'index'])->name('painel.boletos');
    Route::get('/painel/boletos/novos', [BoletoController::class, 'check'])->name('painel.boletos.check');
    Route::get('/painel/relatorio', [PainelReportController::class, 'index'])->name('painel.report');
    Route::get('/painel/relatorio/acoes', [PainelReportController::class, 'actionsSummary'])->name('painel.report.actions');
    Route::post('/painel/chats/{chat}/ignore', [PainelReportController::class, 'ignoreChat'])->name('painel.chats.ignore');
    Route::post('/painel/chats/{chat}/restore', [PainelReportController::class, 'restoreChat'])->name('painel.chats.restore');
});
