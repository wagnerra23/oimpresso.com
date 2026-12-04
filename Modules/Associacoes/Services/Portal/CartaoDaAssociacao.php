<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Assembleia;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\MensalidadesDaAssociada;
use Modules\NucleoPaciente\Contracts\CartaoDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Cartão da associação no app do paciente (ADR 0488 D2 · US-NP-018 passo b; protótipo aprovado por [W] em
 * 2026-12-04, PR #11961: saúde primeiro, depois um cartão por origem). Registrado em
 * `nucleopaciente.portal_extensoes` pelo ServiceProvider do Associacoes.
 *
 * Mostra só dado da associação (camada 1, ADR 0457): carteirinha, mensalidade e a próxima assembleia
 * marcada para o portal. Nada de saúde. Some quando a pessoa não é associada ativa nesta empresa ou o
 * pacote da associação está desligado. A empresa vem do paciente, que veio do token assinado.
 */
class CartaoDaAssociacao implements CartaoDoPortal
{
    public function __construct(private readonly AssociacoesAcesso $acesso) {}

    public function cartao(Paciente $paciente, string $token): ?array
    {
        $biz = (int) $paciente->business_id;
        if (! $this->acesso->pacoteAtivo($biz)) {
            return null;
        }
        $associada = Associada::withoutGlobalScopes() // SUPERADMIN: app público; empresa do paciente, que vem do token assinado.
            ->where('business_id', $biz)
            ->where('contact_id', (int) $paciente->contact_id)
            ->where('situacao', 'ativa')
            ->with(['associacao' => fn ($q) => $q->withoutGlobalScopes()]) // SUPERADMIN: mesma empresa, filtrada acima.
            ->first();
        if ($associada === null) {
            return null;
        }
        $nome = (string) ($associada->associacao?->getAttribute('nome') ?? 'Sua associação');

        $mensal = app(MensalidadesDaAssociada::class)->situacoes($biz, [(int) $associada->contact_id])[(int) $associada->contact_id]
            ?? ['situacao' => 'sem_mensalidade', 'meses' => 0];
        $tela = '/associacoes/m/'.rawurlencode($token);
        $itens = [['rotulo' => 'Carteirinha', 'valor' => 'Ativa', 'tom' => 'pos', 'href' => $tela.'#assoc-carteirinha']];
        if ($mensal['situacao'] === 'atrasada') {
            $meses = (int) $mensal['meses'];
            $itens[] = ['rotulo' => 'Mensalidade', 'valor' => $meses === 1 ? '1 mês em aberto' : $meses.' meses em aberto', 'tom' => 'neg', 'href' => $tela.'#assoc-mensalidade'];
        } elseif ($mensal['situacao'] === 'em_dia') {
            $itens[] = ['rotulo' => 'Mensalidade', 'valor' => 'Em dia', 'tom' => 'pos', 'href' => $tela.'#assoc-mensalidade'];
        }

        $assembleia = Assembleia::withoutGlobalScopes() // SUPERADMIN: empresa explícita; só a marcada para o portal (US-ASSOC-032).
            ->where('business_id', $biz)
            ->where('associacao_id', (int) $associada->associacao_id)
            ->where('situacao', 'convocada')
            ->where('mostrar_no_portal', true)
            ->where('data', '>=', now()->startOfDay())
            ->orderBy('data')
            ->first();
        if ($assembleia !== null) {
            $itens[] = ['rotulo' => 'Assembleia · '.$assembleia->data->format('d/m, H\h'), 'valor' => null, 'tom' => null, 'href' => $tela.'#assoc-assembleia'];
        }
        $itens[] = ['rotulo' => 'Meus direitos', 'valor' => null, 'tom' => null, 'href' => $tela.'#secao-direitos'];
        $itens[] = ['rotulo' => 'Minha aposentadoria', 'valor' => null, 'tom' => null, 'href' => $tela.'/aposentadoria'];

        return [
            'chave' => 'associacao',
            'origem' => $nome.' · associação',
            'titulo' => $nome,
            'descricao' => 'Carteirinha, mensalidade e assembleia da sua associação.',
            'href' => $tela,
            'alerta' => $mensal['situacao'] === 'atrasada',
            'itens' => $itens,
        ];
    }
}
