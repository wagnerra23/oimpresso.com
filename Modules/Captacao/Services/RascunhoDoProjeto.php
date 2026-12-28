<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use App\Contracts\Ia\LimiteDeIa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Plataforma\IaSemResposta;
use App\Support\Privacy\TextoSemPessoas;
use App\User;
use DomainException;
use Modules\Captacao\Ai\Agents\RascunhoDoProjetoAgent;
use Modules\Captacao\Entities\PlanoItem;
use Modules\Captacao\Entities\Projeto;

/** Rascunho de uma parte do projeto, para a diretoria revisar e copiar. Não grava nada no projeto. */
final class RascunhoDoProjeto
{
    public const PARTES = ['justificativa' => 'Justificativa', 'publico' => 'Público e como será atendido', 'metodologia' => 'Como vai funcionar', 'resultados' => 'Resultados esperados e como medir'];

    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly TextoSemPessoas $limpeza) {}

    public function escrever(Projeto $p, User $autor, string $parte, string $dados): string
    {
        $biz = (int) $p->business_id;
        $this->funcoes->exigir($biz, 'captacao', 'ia_projeto');
        if (! isset(self::PARTES[$parte]) || mb_strlen(trim($dados)) < 20) {
            throw new DomainException('Escolha a parte e conte em poucas linhas o que a associação faz e para quem.');
        }
        $agente = new RascunhoDoProjetoAgent;
        if (! in_array($agente->provider() ?? (string) config('ai.default'), (array) config('captacao.ia.provedores_sem_treino', []), true)) {
            throw new DomainException('A IA configurada não está na lista das que não usam o conteúdo para treino.');
        }
        $itens = PlanoItem::query()->where('business_id', $biz)->where('projeto_id', $p->id)->whereNull('removido_em')->orderBy('numero')->get()->map(fn ($i) => $i->numero.'. '.$i->descricao.($i->meta ? ' (meta: '.$i->meta.')' : ''))->implode("\n");
        $pedido = 'Parte pedida: '.self::PARTES[$parte]."\n<dados>\nTítulo: {$p->titulo}\nObjetivo: {$p->objetivo}\nPlano de trabalho:\n{$itens}\nContado pela associação:\n".trim($dados)."\n</dados>\n\nEscreva o rascunho seguindo as regras.";
        $limpo = $this->limpeza->limpar($pedido, $this->limpeza->doCadastro($biz, $pedido));
        $r = app(LimiteDeIa::class)->usar($biz, 'captacao.ia_projeto', fn () => IaSemResposta::avisar(fn () => $agente->prompt($limpo)), (int) $autor->id);
        $t = trim((string) ($r['texto'] ?? ''));

        return $t !== '' ? $t : throw new DomainException('Não saiu um rascunho agora. Tente de novo em alguns minutos.');
    }
}
