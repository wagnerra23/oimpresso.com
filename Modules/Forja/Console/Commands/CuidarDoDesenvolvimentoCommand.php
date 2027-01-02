<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands;

use App\Contracts\Tarefas\ProgramaInstalado;
use App\Support\Desenvolvimento\RecursosDoDesenvolvimento as Recursos;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Modules\Forja\Services\Desenvolvimento\Defeitos;
use Modules\Forja\Services\Desenvolvimento\Medidas;
use Modules\Forja\Services\Desenvolvimento\Novidades;
use Modules\Forja\Services\Desenvolvimento\PessoasDaEquipe;
use Modules\Forja\Services\Desenvolvimento\Versoes;
use Modules\Jana\Entities\Mcp\McpInboxNotification;
use Modules\Jana\Services\TaskRegistry\CorrecaoNoAr;
use RuntimeException;

/**
 * O que a equipe não precisa lembrar: o defeito que voltou, o prazo que estourou, a versão que subiu,
 * o resumo de segunda-feira e o rascunho das novidades da semana. Cada parte só roda com a chave dela
 * ligada; tudo desligado, não faz nada.
 */
class CuidarDoDesenvolvimentoCommand extends Command
{
    protected $signature = 'desenvolvimento:cuidar';

    protected $description = 'Defeitos que voltam, prazos, versão publicada e resumo da semana (só o que estiver ligado)';

    public function handle(Defeitos $defeitos, Versoes $versoes, Medidas $medidas, PessoasDaEquipe $pessoas, Novidades $novidades, CorrecaoNoAr $correcao): int
    {
        if (Recursos::ligado('versoes') && ($commit = Versoes::commitNoAr()) !== null) {
            $id = $versoes->registrarSozinha('online', $commit, CarbonImmutable::now());
            $this->line($id === null ? 'Versão: nada novo no ar.' : "Versão registrada: {$id}.");
        }
        if (Recursos::ligado('versoes')) {
            foreach (app(ProgramaInstalado::class)->versoes() as $empresa => $v) {
                $versoes->vista($empresa, 'instalado', $v['numero'], $v['visto_em']);
            }
        }
        if (Recursos::ligado('defeitos')) {
            $r = $defeitos->cuidar();
            $this->line("Defeitos: {$r['resolvidos']} resolvidos, {$r['voltaram']} voltaram, {$r['estouraram']} fora do prazo.");
        }
        if (Recursos::ligado('medidas') && now()->isMonday() && now()->hour >= 7
            && Cache::add('desenvolvimento:semana:' . now()->format('o-W'), true, now()->addDays(8))) {
            $frase = $medidas->semana()['frase'];
            foreach ($pessoas->todas()->where('dono', true) as $dono) {
                McpInboxNotification::notify(userId: $dono['id'], type: 'status_changed', body: $frase, payload: ['link' => '/forja/desenvolvimento/medidas']);
            }
            $this->line('Resumo da semana avisado.');
        }
        if (Recursos::ligado('novidades')) {
            try {
                if (($saiu = $novidades->tirarODesfeito($correcao)) !== null) {
                    $quais = implode(', ', array_map(static fn (int $pr): string => "#{$pr}", $saiu['prs']));
                    $this->avisarDonos($pessoas, "Saiu do ar depois de entrar no rascunho das novidades: {$quais}. " . ($saiu['vazio']
                        ? 'Não sobrou nada para contar, e o rascunho saiu da lista.' : 'Tirei as linhas dele; confira o texto antes de publicar.'));
                    $this->line("Novidades: {$quais} saiu do rascunho.");
                }
                // Só na segunda, e quantas vezes for preciso até ter o que contar: o rascunho aberto não se repete.
                if (now()->isMonday() && now()->hour >= 7 && $novidades->rascunharDaSemana($correcao) !== null) {
                    $this->avisarDonos($pessoas, 'As novidades da semana esperam o seu sim.');
                    $this->line('Novidades: rascunho da semana pronto.');
                }
            } catch (RuntimeException $e) {
                report($e);
                $this->error($e->getMessage());

                return self::FAILURE;
            }
        }

        return self::SUCCESS;
    }

    private function avisarDonos(PessoasDaEquipe $pessoas, string $frase): void
    {
        foreach ($pessoas->todas()->where('dono', true) as $dono) {
            McpInboxNotification::notify(userId: $dono['id'], type: 'status_changed', body: $frase, payload: ['link' => '/ia/unica']);
        }
    }
}
