<?php

declare(strict_types=1);

namespace App\Jobs\Acesso;

use App\Backup\ExportacaoEmpresa\ExportadorDaEmpresa;
use App\Notifications\AvisoDaLojaNotification;
use App\Services\Acesso\CopiaDosDados;
use App\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Gera o zip da empresa em segundo plano. Recebe a empresa explícita: aqui não há sessão (ADR 0093). */
final class GerarCopiaDosDados implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 1800;

    public int $tries = 1;

    public function __construct(public readonly int $businessId, public readonly string $id) {}

    public function handle(ExportadorDaEmpresa $exportador): void
    {
        $pedido = DB::table('acesso_exportacoes')->where('id', $this->id)->where('business_id', $this->businessId)->where('situacao', 'fazendo');
        if (! $pedido->exists()) {
            return;
        }
        $disco = CopiaDosDados::disco();
        $caminho = CopiaDosDados::caminho($this->businessId, $this->id);
        $disco->makeDirectory(dirname($caminho));
        $exportador->exportar($this->businessId, $disco->path($caminho));
        $pedido->update(['situacao' => 'pronta', 'tamanho' => $disco->size($caminho), 'vence_em' => now()->addHours(max(1, (int) config('backup.exportacao_empresa.horas_validade'))), 'updated_at' => now()]);
        $this->avisar('A cópia dos dados da empresa está pronta em Segurança, na aba Meus dados.');
    }

    private function avisar(string $mensagem): void
    {
        $quem = User::query()->where('business_id', $this->businessId)->find(DB::table('acesso_exportacoes')->where('id', $this->id)->value('user_id'));
        $quem?->notify(new AvisoDaLojaNotification($mensagem, '/seguranca?aba=dados', now()->toDateString()));
    }

    public function failed(?\Throwable $e): void
    {
        CopiaDosDados::disco()->delete(CopiaDosDados::caminho($this->businessId, $this->id));
        DB::table('acesso_exportacoes')->where('id', $this->id)->update(['situacao' => 'falhou', 'updated_at' => now()]);
        $this->avisar('A cópia dos dados da empresa não deu certo. Peça de novo em Segurança.');
    }
}
